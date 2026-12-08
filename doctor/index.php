<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Doctor');
$u = current_user();

// Lấy hồ sơ bác sĩ
$stDoc = db()->prepare("
    SELECT d.*, s.name AS specialty_name 
    FROM doctors d 
    JOIN specialties s ON s.id = d.specialty_id 
    WHERE d.user_id = ?
");
$stDoc->execute([$u['id']]);
$doctor = $stDoc->fetch(PDO::FETCH_ASSOC);

if (!$doctor) {
    exit('Tài khoản này chưa được liên kết với hồ sơ Bác sĩ.');
}

$docId = (int)$doctor['id'];
$day=$_GET['date']??date('Y-m-d'); if(!is_string($day)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)||date('Y-m-d',strtotime($day))!==$day)$day=date('Y-m-d');

// Thống kê nhanh
$todayCount = (int)db()->query("
    SELECT COUNT(*) FROM appointments a
    JOIN appointment_slots s ON s.id = a.slot_id
    WHERE a.doctor_id = {$docId} AND DATE(s.start_at) = CURRENT_DATE() AND a.status IN ('Confirmed', 'Pending')
")->fetchColumn();

$completedCount = (int)db()->query("
    SELECT COUNT(*) FROM appointments WHERE doctor_id = {$docId} AND status = 'Completed'
")->fetchColumn();

$pendingScheduleCount = (int)db()->query("
    SELECT (SELECT COUNT(*) FROM doctor_schedules WHERE doctor_id = {$docId} AND status = 'Pending') + (SELECT COUNT(*) FROM overtime_requests WHERE doctor_id = {$docId} AND status = 'Pending')
")->fetchColumn();

$prescriptionsCount = (int)db()->query("
    SELECT COUNT(*) FROM prescriptions WHERE doctor_user_id = {$u['id']}
")->fetchColumn();

// Ca khám hôm nay
$stToday = db()->prepare("
    SELECT a.id, a.appointment_type, a.status, a.reason,
           s.start_at, s.end_at, u_pat.full_name AS patient_name, u_pat.phone AS patient_phone,
           p.cccd AS patient_cccd, p.medical_history,
           t.room_code
    FROM appointments a
    JOIN appointment_slots s ON s.id = a.slot_id
    JOIN users u_pat ON u_pat.id = a.patient_id
    LEFT JOIN patients p ON p.user_id = u_pat.id
    LEFT JOIN telehealth_sessions t ON t.appointment_id = a.id
    WHERE a.doctor_id = ? AND DATE(s.start_at) = ?
    ORDER BY s.start_at ASC
");
$stToday->execute([$docId,$day]);
$todayAppointments = $stToday->fetchAll(PDO::FETCH_ASSOC);

doctor_layout_start('Bảng điều khiển Bác sĩ', 'dashboard');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:24px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Xin chào, <?= e($doctor['title']) ?> <?= e($u['full_name']) ?> 👋</h1>
        <p class="muted">Chuyên khoa: <b><?= e($doctor['specialty_name']) ?></b> · Hôm nay bạn có <b><?= $todayCount ?></b> bệnh nhân trong lịch khám.</p>
    </div>
    <div style="display:flex; gap:10px;">
        <a href="schedule.php" class="btn btn-sm">🗓️ Đăng ký Lịch làm việc</a>
        <a href="appointments.php" class="btn btn-sm btn-outline">👥 Danh sách bệnh nhân</a>
    </div>
</div>

<!-- STATS -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon primary">🩺</div>
        <div class="stat-info">
            <span class="stat-label">Lịch khám hôm nay</span>
            <span class="stat-value"><?= $todayCount ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon success">🎉</div>
        <div class="stat-info">
            <span class="stat-label">Ca khám hoàn thành</span>
            <span class="stat-value"><?= $completedCount ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon warning">⏳</div>
        <div class="stat-info">
            <span class="stat-label">Ca làm chờ duyệt</span>
            <span class="stat-value"><?= $pendingScheduleCount ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon info">💊</div>
        <div class="stat-info">
            <span class="stat-label">Đơn thuốc đã kê</span>
            <span class="stat-value"><?= $prescriptionsCount ?></span>
        </div>
    </div>
</div>

<form method="get" class="filter-bar"><a class="btn btn-light" href="?date=<?=date('Y-m-d')?>">Hôm nay</a><a class="btn btn-light" href="?date=<?=date('Y-m-d',strtotime('+1 day'))?>">Ngày mai</a><a class="btn btn-light" href="?date=<?=date('Y-m-d',strtotime($day.' -1 day'))?>">‹</a><a class="btn btn-light" href="?date=<?=date('Y-m-d',strtotime($day.' +1 day'))?>">›</a><label>Chọn ngày<input type="date" name="date" value="<?=e($day)?>" onchange="this.form.submit()"></label></form>
<div class="card" style="padding:0; overflow:hidden;">
    <div style="padding:16px 20px; background:#f8fafc; border-bottom:1px solid var(--line); display:flex; justify-content:space-between; align-items:center;">
        <div>
            <b style="color:var(--dark);">Danh sách lịch khám (<?= format_date($day) ?>)</b>
            <span class="muted small">(<?= count($todayAppointments) ?> ca)</span>
        </div>
        <a href="appointments.php" class="btn btn-light btn-sm">Tất cả lịch hẹn →</a>
    </div>

    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Thời gian</th>
                    <th>Bệnh nhân</th>
                    <th>Số điện thoại & CCCD</th>
                    <th>Hình thức</th>
                    <th>Trạng thái</th>
                    <th>Triệu chứng / Tiền sử</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($todayAppointments): ?>
                    <?php foreach ($todayAppointments as $a): ?>
                        <tr>
                            <td><b>#<?= $a['id'] ?></b></td>
                            <td>
                                <b style="color:var(--primary);"><?= format_time($a['start_at']) ?> – <?= format_time($a['end_at']) ?></b>
                            </td>
                            <td>
                                <b><?= e($a['patient_name']) ?></b>
                            </td>
                            <td>
                                <div><?= e($a['patient_phone'] ?: '—') ?></div>
                                <?php if ($a['patient_cccd']): ?>
                                    <small class="muted">CCCD: <?= e($a['patient_cccd']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= status_badge($a['appointment_type']) ?></td>
                            <td><?= status_badge($a['status']) ?></td>
                            <td>
                                <div><b>Lý do:</b> <?= e($a['reason'] ?: 'Khám định kỳ') ?></div>
                                <?php if ($a['medical_history']): ?>
                                    <small style="color:var(--danger);">⚠️ Tiền sử: <?= e($a['medical_history']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:flex; justify-content:flex-end; gap:6px;">
                                    <?php if ($a['appointment_type'] === 'Online' && $a['status'] === 'Confirmed'): ?>
                                        <a href="../telehealth/room.php?code=<?= urlencode($a['room_code'] ?? '') ?>" class="btn btn-sm" style="background:var(--accent); border-color:var(--accent);">
                                            📹 Mở phòng
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($a['status'] === 'Confirmed' && date('Y-m-d',strtotime($a['start_at']))===date('Y-m-d')): ?>
                                        <a href="examine.php?appointment_id=<?= $a['id'] ?>" class="btn btn-sm">
                                            🩺 Khám bệnh
                                        </a>
                                    <?php elseif ($a['status'] === 'Completed'): ?>
                                        <a href="../medical-records/index.php" class="btn btn-light btn-sm">
                                            Xem bệnh án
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
                                <div class="empty-state-icon">☕</div>
                                <h3>Không có lịch khám ngày đã chọn</h3>
                                <p>Hãy đăng ký thêm lịch làm việc hoặc ca tăng ca để phục vụ bệnh nhân.</p>
                                <a href="schedule.php" class="btn btn-sm">Đăng ký lịch ngay</a>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php doctor_layout_end(); ?>
