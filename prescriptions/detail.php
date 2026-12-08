<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';require_once __DIR__.'/../includes/barcode.php';

require_login();
$u = current_user();

$presId = (int)($_GET['id'] ?? 0);

$st = db()->prepare("
    SELECT p.*, mr.revisit_date, mr.status AS record_status, mr.diagnosis, mr.treatment_plan, mr.notes AS record_notes,
           pat.full_name AS patient_name, pat.phone AS patient_phone,
           pt.cccd, pt.address, pt.dob, pt.gender,
           doc.full_name AS doctor_name, d.title AS doctor_title, d.qualification, sp.name AS specialty_name
    FROM prescriptions p
    JOIN medical_records mr ON mr.id = p.medical_record_id
    JOIN users pat ON pat.id = p.patient_id
    LEFT JOIN patients pt ON pt.user_id = pat.id
    JOIN users doc ON doc.id = p.doctor_user_id
    JOIN doctors d ON d.user_id = doc.id
    JOIN specialties sp ON sp.id = d.specialty_id
    WHERE p.id = ?
");
$st->execute([$presId]);
$prescription = $st->fetch(PDO::FETCH_ASSOC);

if (!$prescription) {
    exit('Không tìm thấy đơn thuốc.');
}

// Kiểm tra quyền truy cập (RBAC)
if ($u['role'] === 'Admin' || ($u['role'] === 'Patient' && ((int)$prescription['patient_id'] !== (int)$u['id'] || !in_array($prescription['record_status'], ['Completed','Locked'], true)))) {
    http_response_code(403);
    exit('Bạn không có quyền truy cập đơn thuốc của người khác.');
}
if ($u['role'] === 'Doctor' && (int)$prescription['doctor_user_id'] !== (int)$u['id']) {
    http_response_code(403);
    exit('Bác sĩ chỉ có quyền xem đơn thuốc do chính mình kê.');
}

if(!in_array($u['role'], ['Doctor','Patient'],true)){http_response_code(403);exit;}
$prescription=record_fields($prescription,['diagnosis','treatment_plan','record_notes']);
// Lấy danh sách thuốc
$stItems = db()->prepare("SELECT * FROM prescription_items WHERE prescription_id = ? ORDER BY id ASC");
$stItems->execute([$presId]);
$items = $stItems->fetchAll(PDO::FETCH_ASSOC);

audit_log((int)$u['id'], 'READ_PRESCRIPTION', 'Prescription', $presId);
$embedded = $u['role']==='Doctor' && ($_GET['embed'] ?? '') === '1';
if($embedded){require_once __DIR__.'/../includes/telehealth_embed.php';telehealth_embed_start('Chi tiết đơn thuốc #'.$presId);}elseif($u['role']==='Doctor')doctor_layout_start('Chi tiết đơn thuốc #'.$presId,'prescriptions');else page_header('Chi tiết đơn thuốc #'.$presId,'prescriptions');
?>

<div style="max-width:800px; margin:0 auto;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;" class="no-print">
        <?php if(!$embedded):?><a href="index.php" class="btn btn-light btn-sm">← Quay lại danh sách đơn thuốc</a><?php endif;?>
        <button type="button" class="btn btn-sm" onclick="window.print()">🖨️ In đơn thuốc</button>
    </div>

    <!-- TỜ ĐƠN THUỐC -->
    <div class="card prescription-paper" style="padding:36px; border:1px solid #cbd5e1; background:white;">
        <!-- HEADER PHÒNG KHÁM -->
        <div style="display:flex; justify-content:space-between; align-items:flex-start; border-bottom:2px solid var(--line); padding-bottom:18px; margin-bottom:20px;">
            <div>
                <div class="rx-brand"><img class="clinic-logo" src="<?=e(APP_URL)?>/assets/img/clinic-care.svg" alt="Clinic Care"><h2 style="margin:0; font-size:20px; color:var(--primary);">PHÒNG KHÁM ĐA KHOA<br><span style="white-space:nowrap">CLINIC CARE</span></h2></div>
                <div class="muted small"><?= e(get_setting('clinic_address', 'Số 123 Đường Sức Khỏe, Quận 10, TP.HCM')) ?></div>
                <div class="muted small">Hotline: <?= e(get_setting('clinic_hotline', '1900 6868')) ?></div>
            </div>
            <div style="text-align:right;">
                
                <?=barcode39(str_pad((string)$presId,10,'0',STR_PAD_LEFT))?><div class="muted small"><?=e(str_pad((string)$presId,10,'0',STR_PAD_LEFT))?></div>
                <div class="muted small">Ngày kê: <?= format_datetime($prescription['prescribed_at']) ?></div>
            </div>
        </div>

        <h1 class="rx-title">ĐƠN THUỐC</h1><!-- THÔNG TIN BỆNH NHÂN -->
        <div class="prescription-patient-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:12px; font-size:13.5px; margin-bottom:20px; padding:16px; border-radius:10px;">
            <div><b>Họ và tên bệnh nhân:</b> <strong><?= e($prescription['patient_name']) ?></strong></div>
            <div><b>Giới tính:</b> <?= $prescription['gender'] === 'Nam' ? '☑' : '☐' ?> Nam <?= $prescription['gender'] === 'Nữ' ? '☑' : '☐' ?> Nữ</div><div><b>Ngày sinh:</b> <?= format_date($prescription['dob']) ?></div>
            <div><b>Số điện thoại:</b> <?= e($prescription['patient_phone'] ?: '—') ?></div>
            <div><b>Mã định danh (CCCD):</b> <?= e($prescription['cccd'] ?: 'Chưa cập nhật') ?></div>
            <div style="grid-column:1 / -1;"><b>Địa chỉ:</b> <?= e($prescription['address'] ?: '—') ?></div>
            <div style="grid-column:1 / -1; border-top:1px dashed #cbd5e1; padding-top:8px;">
                <b>Chẩn đoán xác định:</b> <span style="font-weight:700; color:var(--dark);"><?= e($prescription['diagnosis']) ?></span>
            </div>
        </div>

        <!-- BẢNG DANH MỤC THUỐC -->
        <h3 style="font-size:15px; margin-bottom:10px;">Thuốc điều trị</h3>
        <div class="table-wrap" style="margin:0 0 20px; border:1px solid #cbd5e1;">
            <table>
                <thead>
                    <tr>
                        <th style="width:40px;">STT</th>
                        <th>Tên thuốc & hàm lượng</th>
                        <th>Liều dùng</th>
                        <th>Tần suất</th>
                        <th>Số lượng / Ngày</th>
                        <th>Hướng dẫn sử dụng</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items): ?>
                        <?php $idx = 1; foreach ($items as $item): ?>
                            <tr>
                                <td><b><?= $idx++ ?></b></td>
                                <td><b><?= e($item['medicine_name']) ?></b></td>
                                <td><?= e($item['dosage'] ?: '—') ?></td>
                                <td><?= e($item['frequency'] ?: '—') ?></td>
                                <td><?= e($item['duration'] ?: '—') ?></td>
                                <td><i><?= e($item['instructions'] ?: 'Theo chỉ dẫn') ?></i></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" style="text-align:center;" class="muted">Không có thuốc được chỉ định trong đơn này.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- LỜI DẶN BÁC SĨ -->
        <div style="margin-bottom:30px; font-size:13.5px;">
            <b>Lời dặn của bác sĩ:</b>
            <p style="margin-top:4px; font-style:italic;" class="muted">
                <?= e($prescription['notes'] ?: '—') ?>
            </p>
        </div>


        <!-- CHỮ KÝ BÁC SĨ -->
        <div style="display:flex; justify-content:space-between; align-items:flex-start; padding-top:10px;">
            <div class="muted small">
                <?php if ($prescription['revisit_date']): ?><p><b>Ngày tái khám:</b> <?= format_date($prescription['revisit_date']) ?></p><p style="margin-top:14px;font-style:italic">- Tái khám xin mang theo đơn thuốc này</p><?php endif; ?>
            </div>
            <div style="text-align:center; min-width:220px;">
                <div class="muted small">TPHCM, ngày <?= date('d', strtotime($prescription['prescribed_at'])) ?> tháng <?= date('m', strtotime($prescription['prescribed_at'])) ?> năm <?= date('Y', strtotime($prescription['prescribed_at'])) ?></div>
                <b style="display:block; margin:6px 0 40px;">Bác sĩ điều trị</b>
                <b style="color:var(--dark); font-size:15px;"><?= e($prescription['doctor_name']) ?></b>

            </div>
        </div>
        <div class="rx-print-notice">Bản kiểm thử – không có giá trị điều trị</div>
    </div>
</div>

<style>
.rx-print-notice{display:none}@media print{.rx-print-notice{display:block;text-align:center;font-size:10px;margin-top:12px}}
@page { size:A4; margin:15mm; @bottom-right { content: counter(page) "/" counter(pages); } }
@media print {
    .patient-sidebar,.sidebar,.theme-toggle {display:none!important;} .patient-layout {display:block!important;} .prescription-paper table {color:#172334!important;} tr {break-inside:avoid;} thead {display:table-header-group;}
    .topbar, footer, .no-print { display: none !important; }
    body { background: white !important; font-size: 12pt; }
    .card { border: none !important; box-shadow: none !important; padding: 0 !important; }
}

.prescription-paper { max-width: 100%; overflow: hidden; }
.prescription-patient-grid { max-width: 100%; }
@media (max-width: 760px) {
    .prescription-paper { padding: 22px !important; }
    .prescription-patient-grid { grid-template-columns: 1fr !important; }
    .rx-brand { align-items: flex-start; }
}
</style>

<?php if($embedded)telehealth_embed_end();elseif($u['role']==='Doctor')doctor_layout_end();else page_footer(); ?>
