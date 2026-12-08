<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Doctor');
$u = current_user();

$stDoc = db()->prepare("SELECT id,specialty_id FROM doctors WHERE user_id = ?");
$stDoc->execute([$u['id']]);
$doctor = $stDoc->fetch(PDO::FETCH_ASSOC);
$docId = (int)$doctor['id'];

$apId = (int)($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);
$embedded = ($_GET['embed'] ?? $_POST['embed'] ?? '') === '1';

// Lấy thông tin lịch hẹn và bệnh nhân
$stAp = db()->prepare("
    SELECT a.*, s.start_at, s.end_at,
           u_pat.id AS patient_user_id, u_pat.full_name AS patient_name, u_pat.phone AS patient_phone, u_pat.email AS patient_email,
           p.cccd, p.address, p.dob, p.gender, p.insurance_code, p.blood_type, p.medical_history, p.emergency_contact,
           srv.name AS service_name
    FROM appointments a
    JOIN appointment_slots s ON s.id = a.slot_id
    JOIN users u_pat ON u_pat.id = a.patient_id
    LEFT JOIN patients p ON p.user_id = u_pat.id
    LEFT JOIN services srv ON srv.id = a.service_id
    WHERE a.id = ? AND a.doctor_id = ?
");
$stAp->execute([$apId, $docId]);
$appointment = $stAp->fetch(PDO::FETCH_ASSOC);

if (!$appointment) {
    flash('Không tìm thấy lịch hẹn hoặc bạn không có quyền phụ trách ca khám này.', 'error');
    redirect('appointments.php');
}

$embedded = $embedded && $appointment['appointment_type'] === 'Online';
if ($embedded) require_once __DIR__.'/../includes/telehealth_embed.php';

// Kiểm tra xem đã có bệnh án chưa
$stRec = db()->prepare("SELECT * FROM medical_records WHERE appointment_id = ?");
$stRec->execute([$apId]);
$record = $stRec->fetch(PDO::FETCH_ASSOC); if($record)$record=record_fields($record);

// Kiểm tra xem đã có đơn thuốc chưa
$prescription = null;
$prescriptionItems = [];
if ($record) {
    $stPres = db()->prepare("SELECT * FROM prescriptions WHERE medical_record_id = ?");
    $stPres->execute([$record['id']]);
    $prescription = $stPres->fetch(PDO::FETCH_ASSOC);

    if ($prescription) {
        $stItems = db()->prepare("SELECT * FROM prescription_items WHERE prescription_id = ? ORDER BY id ASC");
        $stItems->execute([$prescription['id']]);
        $prescriptionItems = $stItems->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($appointment['status'] !== 'Confirmed' || ($record && $record['status'] !== 'Draft'))) {
    if ($embedded) {
        telehealth_embed_start('Bệnh án đã khóa');
        ?><div class="card"><h2>Ca khám không còn được chỉnh sửa.</h2>
        <?php if($record):?><p>Hồ sơ đã được lưu.</p><a class="btn btn-light" href="../medical-records/detail.php?appointment_id=<?=$apId?>" target="_blank" rel="noopener noreferrer">Xem hồ sơ đã lưu</a><?php endif;?>
        </div><?php telehealth_embed_end();exit;
    }
    flash('Ca khám không còn được chỉnh sửa.', 'info'); redirect('../medical-records/index.php');
}
if (date('Y-m-d', strtotime($appointment['start_at'])) !== date('Y-m-d')) { http_response_code(409); exit('Chỉ được khám vào ngày hẹn.'); }
$error = '';
$defaultRecordStatus = $appointment['appointment_type'] === 'Online' ? 'Draft' : 'Completed';

// Xử lý lưu hồ sơ khám & đơn thuốc
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($appointment['status'] !== 'Confirmed' || ($record && $record['status'] !== 'Draft')) { http_response_code(409); exit('Ca khám hoặc bệnh án đã khóa.'); }
    if ($prescription && ($prescription['status']!=='Active' || !empty($prescription['dispensed_at']))) {http_response_code(409);exit('Đơn thuốc đã khóa.');}
    if (!in_array($_POST['record_status'] ?? $defaultRecordStatus, ['Draft','Completed'], true)) { http_response_code(400); exit('Trạng thái không hợp lệ.'); }

    $symptoms      = trim($_POST['symptoms'] ?? '');
    $diagnosis     = trim($_POST['diagnosis'] ?? '');
    $treatmentPlan = trim($_POST['treatment_plan'] ?? '');
    $revisitDate   = !empty($_POST['revisit_date']) ? $_POST['revisit_date'] : null;
    $recordNotes   = trim($_POST['record_notes'] ?? '');
    $recordStatus  = $_POST['record_status'] ?? $defaultRecordStatus;
    $presNotes     = trim($_POST['prescription_notes'] ?? '');

    // Thu thập danh sách thuốc
    $medNames      = $_POST['medicine_name'] ?? [];
    $dosages       = $_POST['dosage'] ?? [];
    $frequencies   = $_POST['frequency'] ?? [];
    $durations     = $_POST['duration'] ?? [];
    $instructions  = $_POST['instructions'] ?? [];

    if ($diagnosis === '') {
        $error = 'Vui lòng nhập chẩn đoán bệnh trước khi lưu hồ sơ.';
    } else {
        try {
            db()->beginTransaction();
            $lock=db()->prepare("SELECT status FROM appointments WHERE id=? FOR UPDATE"); $lock->execute([$apId]);
            if ($lock->fetchColumn() !== 'Confirmed') throw new RuntimeException('Ca khám không còn được phép chỉnh sửa.');
            $lock=db()->prepare("SELECT status FROM medical_records WHERE appointment_id=? FOR UPDATE"); $lock->execute([$apId]); $latest=$lock->fetchColumn();
            if ($latest !== false && ($latest !== 'Draft' || !$record)) throw new RuntimeException('Bệnh án đã thay đổi, vui lòng tải lại.');

            $isNewRecord = ($record === false || empty($record['id']));

            if ($isNewRecord) {
                // Tạo mới bệnh án
                $stInsRec = db()->prepare("
                    INSERT INTO medical_records (appointment_id, patient_id, doctor_user_id, visit_at, symptoms, diagnosis, treatment_plan, revisit_date, notes, status, created_at)
                    VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stInsRec->execute([
                    $apId,
                    $appointment['patient_user_id'],
                    $u['id'],
                    record_encrypt($symptoms),
                    record_encrypt($diagnosis),
                    record_encrypt($treatmentPlan),
                    $revisitDate,
                    record_encrypt($recordNotes),
                    $recordStatus
                ]);
                $recordId = (int)db()->lastInsertId();
                audit_log((int)$u['id'], 'CREATE_MEDICAL_RECORD', 'MedicalRecord', $recordId, 'Success', []);
            } else {
                // Cập nhật bệnh án đã có
                $recordId = (int)$record['id'];
                $stUpRec = db()->prepare("
                    UPDATE medical_records 
                    SET symptoms = ?, diagnosis = ?, treatment_plan = ?, revisit_date = ?, notes = ?, status = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stUpRec->execute([record_encrypt($symptoms), record_encrypt($diagnosis), record_encrypt($treatmentPlan), $revisitDate, record_encrypt($recordNotes), $recordStatus, $recordId]);
                audit_log((int)$u['id'], 'UPDATE_MEDICAL_RECORD', 'MedicalRecord', $recordId, 'Success', []);
            }

            // Xử lý đơn thuốc nếu có ít nhất 1 dòng thuốc
            $validMedCount = 0;
            foreach ($medNames as $m) {
                if (trim($m) !== '') $validMedCount++;
            }

            if ($validMedCount > 0) {
                if (!$prescription) {
                    $stInsPres = db()->prepare("
                        INSERT INTO prescriptions (medical_record_id, patient_id, doctor_user_id, prescribed_at, notes, status, created_at)
                        VALUES (?, ?, ?, NOW(), ?, 'Active', NOW())
                    ");
                    $stInsPres->execute([$recordId, $appointment['patient_user_id'], $u['id'], $presNotes]);
                    $presId = (int)db()->lastInsertId();
                } else {
                    $presId = (int)$prescription['id'];
                    $stUpPres = db()->prepare("UPDATE prescriptions SET notes = ?, updated_at = NOW() WHERE id = ?");
                    $stUpPres->execute([$presNotes, $presId]);

                    // Xóa các item cũ để thay mới
                    db()->prepare("DELETE FROM prescription_items WHERE prescription_id = ?")->execute([$presId]);
                }

                // Thêm các dòng thuốc
                $stItem = db()->prepare("
                    INSERT INTO prescription_items (prescription_id, medicine_name, dosage, frequency, duration, instructions)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                for ($i = 0; $i < count($medNames); $i++) {
                    $mName = trim($medNames[$i] ?? '');
                    if ($mName !== '') {
                        $stItem->execute([
                            $presId,
                            $mName,
                            trim($dosages[$i] ?? ''),
                            trim($frequencies[$i] ?? ''),
                            trim($durations[$i] ?? ''),
                            trim($instructions[$i] ?? '')
                        ]);
                    }
                }

                audit_log((int)$u['id'], 'CREATE_PRESCRIPTION', 'Prescription', $presId, 'Success', ['items_count' => $validMedCount]);
            }

            if($validMedCount===0 && $prescription){db()->prepare('DELETE FROM prescription_items WHERE prescription_id=?')->execute([$prescription['id']]);db()->prepare("UPDATE prescriptions SET status='Cancelled' WHERE id=?")->execute([$prescription['id']]);}
            // Nếu trạng thái là Completed -> Hoàn tất lịch hẹn
            if ($recordStatus === 'Completed') {
                db()->prepare("UPDATE prescriptions SET status='Completed' WHERE medical_record_id=? AND status='Active'")->execute([$recordId]);
                $stUpAp = db()->prepare("UPDATE appointments SET status = 'Completed', updated_at = NOW() WHERE id = ?");
                $stUpAp->execute([$apId]);
                db()->prepare("UPDATE telehealth_sessions SET status='Completed',ended_at=NOW() WHERE appointment_id=?")->execute([$apId]);

                // Thông báo tới bệnh nhân
                send_notification(
                    (int)$appointment['patient_user_id'],
                    "Đã có kết quả khám bệnh & đơn thuốc",
                    "Bác sĩ {$u['full_name']} đã hoàn tất chẩn đoán cho ca khám #$apId. Bạn có thể xem bệnh án và đơn thuốc trong tài khoản.",
                    $apId
                );
            }

            db()->commit();
            flash("Đã lưu thành công hồ sơ bệnh án và đơn thuốc!", "success");
            if ($embedded) redirect("examine.php?appointment_id=$apId&embed=1");
            redirect($recordStatus === 'Completed' ? "../medical-records/detail.php?appointment_id=$apId" : "examine.php?appointment_id=$apId");
        } catch (Throwable $e) {
            if (db()->inTransaction()) db()->rollBack();
            error_log('Examine transaction failed: '.get_class($e)); $error = 'Không thể lưu bệnh án. Kiểm tra RECORD_KEY, cấu hình Sodium và nhật ký Apache.';
        }
    }
}

if($embedded)telehealth_embed_start('Khám bệnh & Kê đơn thuốc');else doctor_layout_start('Khám bệnh & Kê đơn thuốc', 'appointments');
?>

<div style="max-width:960px; margin:0 auto;">
    <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
        <div>
            <?php if(!$embedded):?><a href="appointments.php" class="btn btn-light btn-sm" style="margin-bottom:8px;">← Quay lại danh sách bệnh nhân</a><?php endif;?>
            <h1>Khám bệnh & Kê đơn thuốc điện tử</h1>
            <p class="muted">Ca khám <b>#<?= $appointment['id'] ?></b> · Ngày giờ: <?= format_datetime($appointment['start_at']) ?> · Hình thức: <?= status_badge($appointment['appointment_type']) ?></p>
        </div>
        <div>
            <?php if (!$embedded && $appointment['appointment_type'] === 'Online' && $appointment['room_code']): ?>
                <a href="../telehealth/room.php?code=<?= urlencode($appointment['room_code']) ?>" target="_blank" class="btn" style="background:var(--accent); border-color:var(--accent);">
                    📹 Vào phòng Telehealth
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($prescription && $prescription['status'] !== 'Cancelled'): ?>
    <?php if($embedded):?>
    <details class="embedded-rx"><summary>Xem / in đơn thuốc đã lưu</summary>
        <iframe title="Đơn thuốc đã lưu" loading="lazy" src="../prescriptions/detail.php?id=<?=(int)$prescription['id']?>&amp;embed=1"></iframe>
    </details>
    <?php else:?>
    <p><a class="btn btn-light" href="../prescriptions/detail.php?id=<?=(int)$prescription['id']?>" target="_blank" rel="noopener noreferrer">Xem / in đơn thuốc đã lưu</a></p>
    <?php endif;?>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert error"><span>⚠️</span><div><?= e($error) ?></div></div>
    <?php endif; ?>

    <!-- THÔNG TIN ĐỊNH DANH BỆNH NHÂN -->
    <div class="card exam-identity" style="background:#f8fafc; border:1px solid #cbd5e1; margin-bottom:24px;">
        <div class="card-header" style="border-bottom-color:#cbd5e1;">
            <b style="color:var(--dark); font-size:15px;">🧑‍🤝‍🧑 Thông tin Bệnh nhân: <?= e($appointment['patient_name']) ?></b>
            <span class="muted small">Lý do đặt khám: <b><?= e($appointment['reason'] ?: 'Khám định kỳ') ?></b></span>
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px; font-size:13px;">
            <div><b>Số CCCD:</b> <?= e($appointment['cccd'] ?: 'Chưa cập nhật') ?></div>
            <div><b>Số điện thoại:</b> <?= e($appointment['patient_phone'] ?: '—') ?></div>
            <div><b>Ngày sinh / Tuổi:</b> <?= format_date($appointment['dob']) ?> (<?= e($appointment['gender'] ?: 'Khác') ?>)</div>
            <div><b>Mã thẻ BHYT:</b> <?= e($appointment['insurance_code'] ?: 'Không có') ?></div>
            <div><b>Nhóm máu:</b> <span class="pill" style="font-size:11px;"><?= e($appointment['blood_type'] ?: 'Chưa xác định') ?></span></div>
            <div><b>Địa chỉ:</b> <?= e($appointment['address'] ?: 'Chưa cập nhật') ?></div>
        </div>

        <?php if ($appointment['medical_history']): ?>
            <div style="margin-top:14px; padding:10px 14px; background:#fff0f0; border:1px solid #fecaca; border-radius:8px; color:#991b1b; font-size:13px;">
                <b>⚠️ Tiền sử bệnh lý & Dị ứng thuốc:</b> <?= e($appointment['medical_history']) ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- FORM KHÁM BỆNH & KÊ ĐƠN -->
    <form class="exam-form" method="post" action="examine.php">
        <?= csrf_field() ?>
        <input type="hidden" name="appointment_id" value="<?= $apId ?>">
        <?php if($embedded):?><input type="hidden" name="embed" value="1"><?php endif;?>

        <div class="card">
            <div class="card-header">
                <span class="card-title">1. Kết quả Khám lâm sàng & Chẩn đoán</span>
            </div>

            <label>
                Triệu chứng lâm sàng ghi nhận khi khám
                <textarea name="symptoms" rows="2" placeholder="Ví dụ: Đau tức ngực trái khi gắng sức, huyết áp đo 140/90 mmHg, nhịp tim đều 82 ck/phút..."><?= e($record['symptoms'] ?? '') ?></textarea>
            </label>

            <div class="two-cols">
                <label>
                    Chẩn đoán bệnh (Bắt buộc) <span class="req">*</span>
                    <input name="diagnosis" value="<?= e($record['diagnosis'] ?? '') ?>" placeholder="Ví dụ: Tăng huyết áp độ 1 (I10) / Rối loạn lipid máu" required>
                </label>
                <label>
                    Ngày hẹn tái khám (nếu có)
                    <input type="date" name="revisit_date" min="<?= date('Y-m-d') ?>" value="<?= e($record['revisit_date'] ?? '') ?>">
                </label>
            </div>

            <label>
                Phác đồ điều trị & Hướng xử trí
                <textarea name="treatment_plan" rows="2" placeholder="Ví dụ: Thay đổi lối sống, giảm muối, dùng thuốc đều hàng ngày, tập thể dục nhẹ nhàng..."><?= e($record['treatment_plan'] ?? '') ?></textarea>
            </label>

            <div class="two-cols">
                <label>
                    Lời dặn dò của bác sĩ
                    <input name="record_notes" value="<?= e($record['notes'] ?? '') ?>" placeholder="Uống nhiều nước, theo dõi huyết áp sáng tối...">
                </label>
                <label>
                    Trạng thái hồ sơ bệnh án
                    <select name="record_status" onchange="if(this.value==='Completed' &amp;&amp; !confirm('Hoàn tất sẽ đóng ca khám và phòng trực tuyến. Tiếp tục?')) this.value='Draft';">
                        <option value="Completed" <?= ($record['status'] ?? $defaultRecordStatus) === 'Completed' ? 'selected' : '' ?>>
                            ✓ Đã hoàn tất (Completed - Đóng ca khám & gửi thông báo)
                        </option>
                        <option value="Draft" <?= ($record['status'] ?? $defaultRecordStatus) === 'Draft' ? 'selected' : '' ?>>
                            📝 Bản nháp (Draft - Lưu tạm để chỉnh sửa sau)
                        </option>
                    </select>
                </label>
            </div>
        </div>

        <!-- BẢNG KÊ ĐƠN THUỐC -->
        <div class="card">
            <div class="card-header">
                <div>
                    <span class="card-title">2. Kê đơn thuốc</span>
                    <div class="muted small" style="margin-top:2px;">Nhập thông tin thuốc theo hồ sơ khám.</div>
                </div>
                <button type="button" class="btn btn-light btn-sm" onclick="addMedicineRow()">+ Thêm dòng thuốc</button>
            </div>

            <div class="table-wrap" style="margin:0 0 16px; border:1px solid var(--line);">
                <?php $catalog=[1=>['Paracetamol','Vitamin C'],2=>['Amlodipine','Bisoprolol'],3=>['Calamine','Cetirizine'],4=>['Paracetamol dạng hỗn dịch','Dung dịch bù nước điện giải'],5=>['Natri clorid 0,9% xịt mũi','Cetirizine'],6=>['Paracetamol','Diclofenac dạng gel'],7=>['Natri clorid 0,9% nhỏ mắt','Nước mắt nhân tạo'],8=>['Omeprazole','Simethicone']];?><p class="muted">Danh mục tra cứu tên thuốc, không phải đề xuất điều trị hoặc liều dùng.</p><datalist id="medicineCatalog"><?php foreach($catalog[(int)$doctor['specialty_id']]??[] as $name):?><option value="<?=e($name)?>"><?php endforeach;?></datalist><table id="medicineTable">
                    <thead>
                        <tr>
                            <th style="width:24%;">Tên thuốc / Biệt dược <span class="req">*</span></th>
                            <th style="width:16%;">Liều dùng</th>
                            <th style="width:16%;">Tần suất</th>
                            <th style="width:14%;">Thời gian</th>
                            <th>Hướng dẫn sử dụng</th>
                            <th style="width:50px; text-align:center;">Xóa</th>
                        </tr>
                    </thead>
                    <tbody id="medicineTbody">
                        <?php if ($prescriptionItems): ?>
                            <?php foreach ($prescriptionItems as $idx => $item): ?>
                                <tr>
                                    <td><input list="medicineCatalog" name="medicine_name[]" value="<?= e($item['medicine_name']) ?>" placeholder="Tên thuốc"></td>
                                    <td><input name="dosage[]" value="<?= e($item['dosage']) ?>" placeholder="Ví dụ: 1 viên/lần"></td>
                                    <td><input name="frequency[]" value="<?= e($item['frequency']) ?>" placeholder="Ví dụ: 2 lần/ngày"></td>
                                    <td><input name="duration[]" value="<?= e($item['duration']) ?>" placeholder="Ví dụ: 7 ngày"></td>
                                    <td><input name="instructions[]" value="<?= e($item['instructions']) ?>" placeholder="Uống sau khi ăn no sáng và tối"></td>
                                    <td style="text-align:center;">
                                        <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)" style="padding:4px 8px;">✕</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <!-- Mẫu dòng mặc định ban đầu -->
                            <tr>
                                <td><input list="medicineCatalog" name="medicine_name[]" placeholder="Ví dụ: Paracetamol 500mg"></td>
                                <td><input name="dosage[]" placeholder="1 viên/lần"></td>
                                <td><input name="frequency[]" placeholder="3 lần/ngày"></td>
                                <td><input name="duration[]" placeholder="5 ngày"></td>
                                <td><input name="instructions[]" placeholder="Uống sau khi ăn khi có đau hoặc sốt"></td>
                                <td style="text-align:center;">
                                    <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)" style="padding:4px 8px;">✕</button>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <label>
                Ghi chú đơn thuốc
                <input name="prescription_notes" value="<?= e($prescription['notes'] ?? '') ?>" placeholder="Kiêng khem, tái khám nếu có phản ứng bất thường...">
            </label>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:12px; margin-bottom:40px;">
            <?php if(!$embedded):?><a href="appointments.php" class="btn btn-light btn-lg">Hủy bỏ</a><?php endif;?>
            <button type="submit" class="btn btn-lg">💾 Lưu kết quả khám & Cập nhật bệnh án</button>
        </div>
    </form>
</div>

<script>
function addMedicineRow() {
    addPresetMedicine('', '', '', '', '');
}

function addPresetMedicine(name, dosage, freq, dur, instr) {
    const tbody = document.getElementById('medicineTbody');
    // Nếu dòng đầu tiên đang trống hoàn toàn, ghi đè lên dòng đó
    const firstRow = tbody.rows[0];
    if (name && firstRow && firstRow.querySelector('input[name="medicine_name[]"]').value.trim() === '') {
        firstRow.querySelector('input[name="medicine_name[]"]').value = name;
        firstRow.querySelector('input[name="dosage[]"]').value = dosage;
        firstRow.querySelector('input[name="frequency[]"]').value = freq;
        firstRow.querySelector('input[name="duration[]"]').value = dur;
        firstRow.querySelector('input[name="instructions[]"]').value = instr;
        return;
    }
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input list="medicineCatalog" name="medicine_name[]" value="${name}"></td>
        <td><input name="dosage[]" value="${dosage}"></td>
        <td><input name="frequency[]" value="${freq}"></td>
        <td><input name="duration[]" value="${dur}"></td>
        <td><input name="instructions[]" value="${instr}"></td>
        <td style="text-align:center;">
            <button type="button" class="btn btn-danger btn-sm" onclick="removeRow(this)" style="padding:4px 8px;">✕</button>
        </td>
    `;
    tbody.appendChild(tr);
}

function removeRow(btn) {
    const tbody = document.getElementById('medicineTbody');
    if (tbody.rows.length > 1) {
        btn.closest('tr').remove();
    } else {
        alert('Cần giữ lại ít nhất 1 dòng thuốc hoặc để trống tên thuốc nếu không kê.');
    }
}
</script>

<?php if($embedded)telehealth_embed_end();else doctor_layout_end(); ?>
