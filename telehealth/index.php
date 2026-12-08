<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Admin','Doctor','Patient');
$u = current_user();

if ($u['role'] === 'Admin') {
    // Admin có thể giám sát các phiên telehealth
    $st = db()->query("
        SELECT a.id, a.status, s.start_at,s.end_at, t.room_code, t.status AS session_status,
               u_pat.full_name AS patient_name, u_doc.full_name AS doctor_name
        FROM appointments a
        JOIN appointment_slots s ON s.id = a.slot_id
        JOIN users u_pat ON u_pat.id = a.patient_id
        JOIN doctors d ON d.id = a.doctor_id
        JOIN users u_doc ON u_doc.id = d.user_id
        LEFT JOIN telehealth_sessions t ON t.appointment_id = a.id
        WHERE a.appointment_type = 'Online'
        ORDER BY s.start_at DESC
    ");
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    admin_layout_start('Giám sát Telehealth', 'appointments');
} elseif ($u['role'] === 'Doctor') {
    $st = db()->prepare("
        SELECT a.id, a.status, s.start_at,s.end_at, t.room_code, t.status AS session_status,
               u_pat.full_name AS patient_name
        FROM appointments a
        JOIN appointment_slots s ON s.id = a.slot_id
        JOIN users u_pat ON u_pat.id = a.patient_id
        JOIN doctors d ON d.id = a.doctor_id
        LEFT JOIN telehealth_sessions t ON t.appointment_id = a.id
        WHERE d.user_id = ? AND a.appointment_type = 'Online'
        ORDER BY s.start_at DESC
    ");
    $st->execute([$u['id']]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    doctor_layout_start('Phòng khám Telehealth', 'telehealth');
} else {
    // Patient
    $st = db()->prepare("
        SELECT a.id, a.status, s.start_at,s.end_at, t.room_code, t.status AS session_status,
               u_doc.full_name AS doctor_name, d.title AS doctor_title
        FROM appointments a
        JOIN appointment_slots s ON s.id = a.slot_id
        JOIN doctors d ON d.id = a.doctor_id
        JOIN users u_doc ON u_doc.id = d.user_id
        LEFT JOIN telehealth_sessions t ON t.appointment_id = a.id
        WHERE a.patient_id = ? AND a.appointment_type = 'Online'
        ORDER BY s.start_at DESC
    ");
    $st->execute([$u['id']]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    page_header('Khám bệnh từ xa Telehealth', 'telehealth');
}
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Phòng khám Trực tuyến Telehealth</h1>
        <p class="muted">Theo dõi lịch tư vấn từ xa và tham gia phòng khi đủ điều kiện.</p>
    </div>
</div>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:70px;">Mã lịch</th>
                    <th>Thời gian khám</th>
                    <th><?= $u['role'] === 'Doctor' ? 'Bệnh nhân' : 'Bác sĩ phụ trách' ?></th>
                    <th>Trạng thái lịch</th>
                    <th>Phiên kết nối</th>
                    <th>Mã phòng an toàn</th>
                    <th style="text-align:right;">Tham gia phòng khám</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows): ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><b>#<?= $r['id'] ?></b></td>
                            <td>
                                <b><?= format_date($r['start_at']) ?></b>
                                <div class="muted small"><?= format_time($r['start_at']) ?></div>
                            </td>
                            <td>
                                <b><?= e($u['role'] === 'Doctor' ? $r['patient_name'] : ($r['doctor_title'] . ' ' . $r['doctor_name'])) ?></b>
                            </td>
                            <td><?= status_badge($r['status']) ?></td>
                            <td>
                                <span class="pill" style="font-size:11px;"><?= e($r['status'] === 'Pending' ? 'Chờ xác nhận' : ($r['status'] === 'Completed' ? 'Đã kết thúc' : (in_array($r['status'], ['Cancelled','Rejected','NoShow'], true) ? 'Đã đóng' : 'Chờ vào phòng'))) ?></span>
                            </td>
                            <td>
                                <code><?= e($r['status'] === 'Confirmed' ? ($r['room_code'] ?? 'Chưa tạo') : '—') ?></code>
                            </td>
                            <td style="text-align:right;">
                                <?php if ($u['role']!=='Admin' && $r['room_code'] && $r['status']==='Confirmed' && !in_array($r['session_status'],['Completed','Cancelled'],true) && strtotime($r['end_at'])>time()): ?>
                                    <a href="room.php?code=<?= urlencode($r['room_code']) ?>" class="btn btn-sm" style="background:var(--accent); border-color:var(--accent);">
                                        📹 Vào phòng khám
                                    </a>
                                <?php elseif ($r['status'] === 'Completed'): ?>
                                    <span class="muted small">Phiên đã kết thúc</span>
                                <?php else: ?>
                                    <span class="muted small">Chưa mở</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <div class="empty-state-icon">📹</div>
                                <h3>Không có lịch khám trực tuyến nào</h3>
                                <p>Bạn chưa có lịch hẹn Telehealth nào được đăng ký. Hãy đặt khám và chọn hình thức Khám trực tuyến Telehealth.</p>
                                <?php if ($u['role'] === 'Patient'): ?>
                                    <a href="../doctors.php" class="btn">Tìm bác sĩ khám Telehealth</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php 
if ($u['role'] === 'Admin') {
    admin_layout_end();
} elseif ($u['role'] === 'Doctor') {
    doctor_layout_end();
} else {
    page_footer();
}
?>
