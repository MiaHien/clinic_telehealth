<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Doctor','Patient','Admin');
$u = current_user();

if ($u['role'] === 'Admin') {
    redirect('../admin/records.php?tab=prescriptions');
}

if ($u['role'] === 'Patient') {
    $st = db()->prepare("
        SELECT p.*, mr.diagnosis, doc.full_name AS doctor_name, d.title AS doctor_title,
               (SELECT COUNT(*) FROM prescription_items WHERE prescription_id = p.id) AS items_count
        FROM prescriptions p
        JOIN medical_records mr ON mr.id = p.medical_record_id
        JOIN users doc ON doc.id = p.doctor_user_id
        JOIN doctors d ON d.user_id = doc.id
        WHERE p.patient_id = ? AND mr.status IN ('Completed','Locked')
        ORDER BY p.prescribed_at DESC
    ");
    $st->execute([$u['id']]);
} else {
    // Doctor
    $st = db()->prepare("
        SELECT p.*, mr.diagnosis, pat.full_name AS patient_name,
               (SELECT COUNT(*) FROM prescription_items WHERE prescription_id = p.id) AS items_count
        FROM prescriptions p
        JOIN medical_records mr ON mr.id = p.medical_record_id
        JOIN users pat ON pat.id = p.patient_id
        WHERE p.doctor_user_id = ?
        ORDER BY p.prescribed_at DESC
    ");
    $st->execute([$u['id']]);
}

$rows = array_map(fn($r)=>record_fields($r,['diagnosis']),$st->fetchAll(PDO::FETCH_ASSOC));

if ($u['role'] === 'Doctor') {
    doctor_layout_start('Đơn thuốc đã kê', 'prescriptions');
} else {
    page_header('Đơn thuốc điện tử của tôi', 'prescriptions');
}
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1><?= $u['role'] === 'Doctor' ? 'Đơn thuốc điện tử đã kê' : 'Đơn thuốc điện tử của tôi' ?></h1>
        <p class="muted">Đơn thuốc được cấp bởi bác sĩ chuyên khoa phụ trách, hiển thị đầy đủ tên thuốc, liều dùng và hướng dẫn.</p>
    </div>
</div>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Ngày kê</th>
                    <th><?= $u['role'] === 'Doctor' ? 'Bệnh nhân' : 'Bác sĩ kê' ?></th>
                    <th>Chẩn đoán bệnh</th>
                    <th>Số loại thuốc</th>
                    <th>Ghi chú / Lời dặn</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows): ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><b>#<?= $r['id'] ?></b></td>
                            <td><b><?= format_datetime($r['prescribed_at']) ?></b></td>
                            <td>
                                <b><?= e($u['role'] === 'Doctor' ? $r['patient_name'] : ($r['doctor_title'] . ' ' . $r['doctor_name'])) ?></b>
                            </td>
                            <td><b><?= e($r['diagnosis']) ?></b></td>
                            <td>
                                <span class="pill" style="font-size:11px;"><?= $r['items_count'] ?> loại thuốc</span>
                            </td>
                            <td><span class="small"><?= e($r['notes'] ?: 'Uống theo đơn') ?></span></td>
                            <td><?= ($r['status']==='Completed'?'<span class="status-badge badge-completed">Đã cấp phát</span>':($r['status']==='Active'?'<span class="status-badge badge-confirmed">Đã kê</span>':status_badge($r['status']))) ?></td>
                            <td style="text-align:right;">
                                <a href="detail.php?id=<?= $r['id'] ?>" class="btn btn-sm" target="_blank" rel="noopener noreferrer">
                                    Chi tiết
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <div class="empty-state-icon">💊</div>
                                <h3>Chưa có đơn thuốc nào</h3>
                                <p>Đơn thuốc sẽ xuất hiện tại đây khi bác sĩ hoàn tất quá trình khám và kê đơn.</p>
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
