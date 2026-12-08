<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Doctor','Patient','Admin');
$u = current_user();

if ($u['role'] === 'Admin') {
    redirect('../admin/records.php');
}

if ($u['role'] === 'Patient') {
    $st = db()->prepare("
        SELECT mr.*, doc.full_name AS doctor_name, d.title AS doctor_title, sp.name AS specialty_name,
               (SELECT id FROM prescriptions WHERE medical_record_id = mr.id LIMIT 1) AS prescription_id
        FROM medical_records mr
        JOIN users doc ON doc.id = mr.doctor_user_id
        JOIN doctors d ON d.user_id = doc.id
        JOIN specialties sp ON sp.id = d.specialty_id
        WHERE mr.patient_id = ? AND mr.status IN ('Completed','Locked')
        ORDER BY mr.visit_at DESC
    ");
    $st->execute([$u['id']]);
} else {
    // Doctor
    $st = db()->prepare("
        SELECT mr.*, pat.full_name AS patient_name, pat.phone AS patient_phone,
               (SELECT id FROM prescriptions WHERE medical_record_id = mr.id LIMIT 1) AS prescription_id
        FROM medical_records mr
        JOIN users pat ON pat.id = mr.patient_id
        WHERE mr.doctor_user_id = ?
        ORDER BY mr.visit_at DESC
    ");
    $st->execute([$u['id']]);
}

$rows = array_map(fn($r)=>record_fields($r),$st->fetchAll(PDO::FETCH_ASSOC));
foreach ($rows as $row) audit_log((int)$u['id'], 'READ_RECORD', 'MedicalRecord', (int)$row['id']);

if ($u['role'] === 'Doctor') {
    doctor_layout_start('Hồ sơ bệnh án phụ trách', 'records');
} else {
    page_header('Hồ sơ khám bệnh của tôi', 'records');
}
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1><?= $u['role'] === 'Doctor' ? 'Hồ sơ bệnh án phụ trách' : 'Hồ sơ khám bệnh của tôi' ?></h1>
        <p class="muted">Hồ sơ y tế được bảo mật nghiêm ngặt và chỉ hiển thị trong phạm vi tài khoản được cấp quyền.</p>
    </div>
</div>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Ngày khám</th>
                    <th><?= $u['role'] === 'Doctor' ? 'Bệnh nhân' : 'Bác sĩ khám' ?></th>
                    <th>Triệu chứng</th>
                    <th>Chẩn đoán bệnh</th>
                    <th>Lời dặn / Ghi chú</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows): ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><b>#<?= $r['id'] ?></b></td>
                            <td><b><?= format_datetime($r['visit_at']) ?></b></td>
                            <td>
                                <?php if ($u['role'] === 'Doctor'): ?>
                                    <b><?= e($r['patient_name']) ?></b>
                                    <div class="muted small"><?= e($r['patient_phone'] ?: '—') ?></div>
                                <?php else: ?>
                                    <b><?= e($r['doctor_title']) ?> <?= e($r['doctor_name']) ?></b>
                                    <div class="muted small"><?= e($r['specialty_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="small"><?= e($r['symptoms'] ?: '—') ?></span></td>
                            <td><b style="color:var(--dark);"><?= e($r['diagnosis']) ?></b></td>
                            <td><span class="small"><?= e($r['notes'] ?: '—') ?></span></td>
                            <td><?= status_badge($r['status']) ?></td>
                            <td style="text-align:right;">
                                <div style="display:flex; justify-content:flex-end; gap:6px;">
                                    <a class="btn btn-light btn-sm" href="detail.php?appointment_id=<?=(int)$r['appointment_id']?>">Chi tiết</a>
                                    <?php if ($r['prescription_id']): ?>
                                        <a href="../prescriptions/detail.php?id=<?= $r['prescription_id'] ?>" class="btn btn-light btn-sm" target="_blank" rel="noopener noreferrer">
                                            💊 Đơn thuốc
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($u['role'] === 'Doctor' && $r['status'] === 'Draft'): ?>
                                        <a href="../doctor/examine.php?appointment_id=<?= $r['appointment_id'] ?>" class="btn btn-sm">
                                            Cập nhật
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <div class="empty-state-icon">📋</div>
                                <h3>Chưa có hồ sơ khám bệnh nào</h3>
                                <p>Hồ sơ sẽ hiển thị tại đây sau khi bác sĩ hoàn thành thăm khám và chẩn đoán.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php 
if ($u['role'] === 'Doctor') {
    doctor_layout_end();
} else {
    page_footer();
}
?>
