<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../services/AppointmentService.php';

require_role('Admin');
$admin = current_user();
$appointmentService = new AppointmentService(db());

$statusFilter = trim($_GET['status'] ?? 'all');
$dateFilter = trim($_GET['date'] ?? '');
$docFilter = (int)($_GET['doctor_id'] ?? 0);
$q = trim($_GET['q'] ?? '');

// Xử lý các thao tác Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
 if($action==='reject_all'){ $reason=trim($_POST['rejection_reason']??'');if($reason===''||strlen($reason)>600){flash('Nhập lý do từ chối.','error');redirect('appointments.php');} $table='appointments';$method='reject';$service=$appointmentService;$jobs=db()->query("SELECT id FROM $table WHERE status='Pending'")->fetchAll(PDO::FETCH_COLUMN);$ok=0;$bad=0;foreach($jobs as $id){try{$service->$method((int)$id,(int)$admin['id'],$reason);$ok++;}catch(Throwable $e){$bad++;}}flash("Đã từ chối $ok; lỗi $bad.",$bad?'warning':'success');redirect('appointments.php');}

    if ($action==='approve_all') { $jobs=db()->query("SELECT id FROM appointments WHERE status='Pending' AND slot_id IN (SELECT id FROM appointment_slots WHERE start_at>NOW())")->fetchAll(PDO::FETCH_COLUMN); $method='confirm';  $ok=0;$bad=0;foreach($jobs as $id){try{$appointmentService->$method((int)$id,(int)$admin['id']);$ok++;}catch(Throwable $e){$bad++;}} flash("Đã duyệt $ok yêu cầu; $bad yêu cầu không hợp lệ hoặc lỗi.",$bad?'warning':'success');redirect('appointments.php'); }
    $apId = (int)($_POST['appointment_id'] ?? 0);

    try {
        if ($action === 'confirm') {
            $appointmentService->confirm($apId, (int)$admin['id']);
            flash("Đã phê duyệt và xác nhận thành công lịch khám #$apId.", "success");
            redirect("appointments.php?status=$statusFilter");
        } elseif ($action === 'reject') {
            $reason = trim($_POST['rejection_reason'] ?? 'Không đáp ứng điều kiện tiếp nhận');
            $appointmentService->reject($apId, (int)$admin['id'], $reason);
            flash("Đã từ chối lịch khám #$apId và giải phóng khung giờ.", "info");
            redirect("appointments.php?status=$statusFilter");
        } elseif ($action === 'cancel') {
            $reason = trim($_POST['cancellation_reason'] ?? 'Quản trị viên hủy theo yêu cầu phòng khám');
            $appointmentService->cancel($apId, (int)$admin['id'], $reason);
            flash("Đã hủy lịch khám #$apId.", "info");
            redirect("appointments.php?status=$statusFilter");
        }
    } catch (Throwable $e) {
        flash($e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage(), 'error');
    }
}

// Bác sĩ để lọc
$doctors = db()->query("
    SELECT d.id, u.full_name, s.name AS specialty
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    JOIN specialties s ON s.id = d.specialty_id
    WHERE d.is_active = 1
    ORDER BY u.full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Danh sách lịch hẹn
$sql = "
    SELECT a.*, s.start_at, s.end_at,
           u_pat.full_name AS patient_name, u_pat.phone AS patient_phone, p.cccd AS patient_cccd,
           u_doc.full_name AS doctor_name, d.title AS doctor_title, sp.name AS specialty_name,
           srv.name AS service_name, t.room_code
    FROM appointments a
    JOIN appointment_slots s ON s.id = a.slot_id
    JOIN users u_pat ON u_pat.id = a.patient_id
    LEFT JOIN patients p ON p.user_id = u_pat.id
    JOIN doctors d ON d.id = a.doctor_id
    JOIN users u_doc ON u_doc.id = d.user_id
    JOIN specialties sp ON sp.id = d.specialty_id
    LEFT JOIN services srv ON srv.id = a.service_id
    LEFT JOIN telehealth_sessions t ON t.appointment_id = a.id
    WHERE 1=1
";
$params = [];

if ($statusFilter !== 'all') {
    $sql .= " AND a.status = ?";
    $params[] = $statusFilter;
}
if ($dateFilter !== '') {
    $sql .= " AND DATE(s.start_at) = ?";
    $params[] = $dateFilter;
}
if ($docFilter > 0) {
    $sql .= " AND a.doctor_id = ?";
    $params[] = $docFilter;
}
if ($q !== '') {
    $sql .= " AND (u_pat.full_name LIKE ? OR u_pat.phone LIKE ? OR p.cccd LIKE ? OR u_doc.full_name LIKE ?)";
    $term = '%' . $q . '%';
    $params[] = $term; $params[] = $term; $params[] = $term; $params[] = $term;
}

$sql .= " ORDER BY (a.status = 'Pending') DESC, s.start_at DESC";
$st = db()->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

admin_layout_start('Duyệt & Quản lý Lịch khám', 'appointments');
?>
<form method="post" action="appointments.php" onsubmit="return confirm('Duyệt tất cả yêu cầu đang chờ trong nhóm này, không giới hạn theo bộ lọc?')" style="margin:12px 0"><?=csrf_field()?><input type="hidden" name="action" value="approve_all"><button class="btn">Duyệt tất cả yêu cầu hợp lệ</button></form><form method="post" action="appointments.php" onsubmit="return confirm('Từ chối mọi yêu cầu Pending trong nhóm, kể cả ngoài bộ lọc?')" class="filter-bar"><?=csrf_field()?><input type="hidden" name="action" value="reject_all"><label>Lý do từ chối<input name="rejection_reason" required maxlength="200"></label><button class="btn btn-danger">Từ chối tất cả</button></form>


<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Duyệt & Quản lý Lịch khám</h1>
        <p class="muted">Kiểm soát yêu cầu đặt khám của bệnh nhân, xác nhận lịch và hỗ trợ hủy/từ chối lịch.</p>
    </div>
</div>

<!-- BỘ LỌC TÌM KIẾM -->
<form method="get" action="appointments.php" class="filter-bar">
    <div class="filter-group">
        <label>Trạng thái lịch</label>
        <select name="status" onchange="this.form.submit()">
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Tất cả trạng thái</option>
            <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>⏳ Chờ duyệt (Pending)</option>
            <option value="Confirmed" <?= $statusFilter === 'Confirmed' ? 'selected' : '' ?>>✓ Đã xác nhận (Confirmed)</option>
            <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>🎉 Hoàn thành (Completed)</option>
            <option value="Cancelled" <?= $statusFilter === 'Cancelled' ? 'selected' : '' ?>>Đã hủy (Cancelled)</option>
            <option value="Rejected" <?= $statusFilter === 'Rejected' ? 'selected' : '' ?>>Đã từ chối (Rejected)</option>
        </select>
    </div>

    <div class="filter-group">
        <label>Ngày khám</label>
        <input type="date" name="date" value="<?= e($dateFilter) ?>" onchange="this.form.submit()">
    </div>

    <div class="filter-group">
        <label>Bác sĩ phụ trách</label>
        <select name="doctor_id" onchange="this.form.submit()">
            <option value="0">Tất cả bác sĩ</option>
            <?php foreach ($doctors as $d): ?>
                <option value="<?= $d['id'] ?>" <?= $docFilter === (int)$d['id'] ? 'selected' : '' ?>>
                    <?= e($d['full_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="filter-group" style="flex:2;">
        <label>Tìm bệnh nhân (Tên, SĐT, CCCD)</label>
        <input type="text" name="q" placeholder="Nhập tên, số điện thoại hoặc CCCD..." value="<?= e($q) ?>">
    </div>

    <div style="display:flex; gap:8px;">
        <button type="submit" class="btn btn-light">Lọc</button>
        <?php if ($statusFilter !== 'all' || $dateFilter !== '' || $docFilter > 0 || $q !== ''): ?>
            <a href="appointments.php" class="btn btn-light">Đặt lại</a>
        <?php endif; ?>
    </div>
</form>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Bệnh nhân</th>
                    <th>Bác sĩ & Chuyên khoa</th>
                    <th>Ngày giờ khám</th>
                    <th>Dịch vụ & Giá</th>
                    <th>Hình thức</th>
                    <th>Trạng thái</th>
                    <th>Lý do đặt khám</th>
                    <th style="text-align:right;">Hành động quản trị</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows): ?>
                    <?php foreach ($rows as $r): ?>
                        <tr style="<?= $r['status'] === 'Pending' ? 'background:#fffdf5;' : '' ?>">
                            <td><b>#<?= $r['id'] ?></b></td>
                            <td>
                                <b><?= e($r['patient_name']) ?></b>
                                <div class="muted small">
                                    SĐT: <?= e($r['patient_phone'] ?: '—') ?>
                                    <?php if ($r['patient_cccd']): ?>
                                        <br>CCCD: <?= e($r['patient_cccd']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <b><?= e($r['doctor_title']) ?> <?= e($r['doctor_name']) ?></b>
                                <div class="muted small"><?= e($r['specialty_name']) ?></div>
                            </td>
                            <td>
                                <b><?= format_date($r['start_at']) ?></b>
                                <div class="muted small"><?= format_time($r['start_at']) ?> – <?= format_time($r['end_at']) ?></div>
                            </td>
                            <td>
                                <div><?= e($r['service_name'] ?: 'Khám cơ bản') ?></div>
                                <b style="color:var(--primary); font-size:13px;"><?= format_currency($r['price']) ?></b>
                            </td>
                            <td>
                                <?= status_badge($r['appointment_type']) ?>
                                <?php if ($r['appointment_type'] === 'Online' && $r['room_code']): ?>
                                    <div style="margin-top:4px;">
                                        <a href="../telehealth/room.php?code=<?= urlencode($r['room_code']) ?>" target="_blank" class="small" style="color:var(--accent); font-weight:700;">
                                            📹 Mở phòng
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= status_badge($r['status']) ?>
                                <?php if ($r['rejection_reason']): ?>
                                    <div class="muted small" style="color:var(--danger); margin-top:4px;">Từ chối: <?= e($r['rejection_reason']) ?></div>
                                <?php endif; ?>
                                <?php if ($r['cancellation_reason']): ?>
                                    <div class="muted small" style="margin-top:4px;">Hủy: <?= e($r['cancellation_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="small"><?= e($r['reason'] ?: '—') ?></span>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:flex; justify-content:flex-end; gap:6px; flex-wrap:wrap;">
                                    <?php if ($r['status'] === 'Pending'): ?>
                                        <form method="post" action="appointments.php" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="confirm">
                                            <input type="hidden" name="appointment_id" value="<?= $r['id'] ?>">
                                            <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('Xác nhận phê duyệt lịch khám này?');">
                                                ✓ Xác nhận
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-danger btn-sm" onclick="openApRejectModal(<?= $r['id'] ?>, '<?= e($r['patient_name']) ?>')">
                                            ✕ Từ chối
                                        </button>
                                    <?php elseif ($r['status'] === 'Confirmed'): ?>
                                        <button type="button" class="btn btn-light btn-sm" style="color:var(--danger);" onclick="openApCancelModal(<?= $r['id'] ?>, '<?= e($r['patient_name']) ?>')">
                                            Hủy lịch
                                        </button>
                                    <?php else: ?>
                                        <span class="muted small">Đã đóng</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <p class="muted">Không có lịch khám nào theo bộ lọc.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL TỪ CHỐI LỊCH KHÁM -->
<div id="apRejectModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Từ chối yêu cầu đặt khám</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closeApRejectModal()" style="padding:4px 8px;">✕</button>
        </div>
        <form method="post" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="appointment_id" id="modal_reject_ap_id" value="0">

            <div class="modal-body">
                <p id="modal_reject_info" style="font-weight:600; margin-bottom:12px;"></p>
                <label>
                    Lý do từ chối (bệnh nhân sẽ nhận được thông báo này) <span class="req">*</span>
                    <textarea name="rejection_reason" rows="3" required placeholder="Ví dụ: Bác sĩ có ca phẫu thuật khẩn cấp hoặc khung giờ không phù hợp..."></textarea>
                </label>
                <div class="muted small" style="margin-top:8px;">
                    ℹ️ Khung giờ khám này sẽ tự động được mở lại trên hệ thống cho bệnh nhân khác.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeApRejectModal()">Hủy</button>
                <button type="submit" class="btn btn-danger">Xác nhận từ chối</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL HỦY LỊCH KHÁM ĐÃ XÁC NHẬN -->
<div id="apCancelModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Hủy lịch khám đã xác nhận</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closeApCancelModal()" style="padding:4px 8px;">✕</button>
        </div>
        <form method="post" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="appointment_id" id="modal_cancel_ap_id" value="0">

            <div class="modal-body">
                <p id="modal_cancel_info" style="font-weight:600; margin-bottom:12px;"></p>
                <label>
                    Lý do hủy lịch <span class="req">*</span>
                    <textarea name="cancellation_reason" rows="3" required placeholder="Vui lòng nêu rõ lý do hủy lịch..."></textarea>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeApCancelModal()">Đóng</button>
                <button type="submit" class="btn btn-danger">Xác nhận hủy</button>
            </div>
        </form>
    </div>
</div>

<script>
function openApRejectModal(id, patName) {
    document.getElementById('modal_reject_ap_id').value = id;
    document.getElementById('modal_reject_info').textContent = 'Từ chối lịch khám #' + id + ' của bệnh nhân ' + patName;
    document.getElementById('apRejectModal').classList.add('active');
}
function closeApRejectModal() {
    document.getElementById('apRejectModal').classList.remove('active');
}
function openApCancelModal(id, patName) {
    document.getElementById('modal_cancel_ap_id').value = id;
    document.getElementById('modal_cancel_info').textContent = 'Hủy lịch khám #' + id + ' của bệnh nhân ' + patName;
    document.getElementById('apCancelModal').classList.add('active');
}
function closeApCancelModal() {
    document.getElementById('apCancelModal').classList.remove('active');
}
</script>

<?php admin_layout_end(); ?>
