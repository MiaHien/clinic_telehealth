<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Admin');

// Thống kê nhanh KPIs
$pendingSchedules = (int)db()->query("SELECT COUNT(*) FROM doctor_schedules WHERE status = 'Pending'")->fetchColumn();
$pendingOvertime = (int)db()->query("SELECT COUNT(*) FROM overtime_requests WHERE status = 'Pending'")->fetchColumn();
$pendingAppointments = (int)db()->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn();
$todayAppointments = (int)db()->query("SELECT COUNT(*) FROM appointments a JOIN appointment_slots s ON s.id = a.slot_id WHERE DATE(s.start_at) = CURRENT_DATE()")->fetchColumn();
$activeDoctors = (int)db()->query("SELECT COUNT(*) FROM doctors WHERE is_active = 1")->fetchColumn();
$totalPatients = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'Patient'")->fetchColumn();
$totalRevenue = (float)db()->query("SELECT COALESCE(SUM(price), 0) FROM appointments WHERE status = 'Completed'")->fetchColumn();

// Lịch hẹn hôm nay
$stToday = db()->query("
    SELECT a.id, a.appointment_type, a.status, a.price,
           s.start_at, s.end_at, u_pat.full_name AS patient_name, u_doc.full_name AS doctor_name,
           sp.name AS specialty_name
    FROM appointments a
    JOIN appointment_slots s ON s.id = a.slot_id
    JOIN users u_pat ON u_pat.id = a.patient_id
    JOIN doctors d ON d.id = a.doctor_id
    JOIN users u_doc ON u_doc.id = d.user_id
    JOIN specialties sp ON sp.id = d.specialty_id
    WHERE DATE(s.start_at) = CURRENT_DATE()
    ORDER BY s.start_at ASC

");
$todayRows = $stToday->fetchAll(PDO::FETCH_ASSOC);

// Nhật ký audit logs gần đây
$logs = db()->query("
    SELECT l.*, u.full_name 
    FROM audit_logs l 
    LEFT JOIN users u ON u.id = l.user_id 
    ORDER BY l.created_at DESC,l.id DESC 
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

admin_layout_start('Tổng quan Quản trị', 'dashboard');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:24px;">
    <div>
        <h1>Trung tâm điều hành Quản trị</h1>
        <p class="muted">Kiểm soát phê duyệt lịch làm việc, lịch tăng ca, lịch hẹn và giám sát vận hành phòng khám.</p>
    </div>
    <div style="display:flex; gap:10px;">
        <a href="schedules.php" class="btn btn-sm">📅 Duyệt lịch bác sĩ</a>
        <a href="appointments.php" class="btn btn-sm btn-outline">🩺 Duyệt đặt khám</a>
    </div>
</div>

<!-- CẢNH BÁO CÁC MỤC CHỜ PHÊ DUYỆT -->
<?php if ($pendingSchedules + $pendingOvertime + $pendingAppointments > 0): ?>
    <div class="alert warning" style="margin-bottom:24px; padding:16px 20px;">
        <span style="font-size:20px;">⏳</span>
        <div style="flex:1;">
            <b style="color:#78350f; font-size:15px; display:block; margin-bottom:4px;">Có nghiệp vụ đang chờ Quản trị viên phê duyệt:</b>
            <div style="display:flex; gap:20px; flex-wrap:wrap; font-size:13px;">
                <?php if ($pendingSchedules > 0): ?>
                    <span>• Lịch làm việc bác sĩ: <b><?= $pendingSchedules ?></b> yêu cầu</span>
                <?php endif; ?>
                <?php if ($pendingOvertime > 0): ?>
                    <span>• Đăng ký tăng ca ngoài giờ: <b><?= $pendingOvertime ?></b> yêu cầu</span>
                <?php endif; ?>
                <?php if ($pendingAppointments > 0): ?>
                    <span>• Yêu cầu đặt khám của bệnh nhân: <b><?= $pendingAppointments ?></b> lịch</span>
                <?php endif; ?>
            </div>
        </div>
        <div style="display:flex; gap:8px;">
            <?php if($pendingSchedules+$pendingOvertime): ?><a href="schedules.php" class="btn btn-sm btn-warning">Duyệt ca làm</a><?php endif; ?> <?php if($pendingAppointments): ?><a href="appointments.php" class="btn btn-sm btn-warning">Duyệt lịch khám</a><?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- KPI STATS CARDS -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon warning">📅</div>
        <div class="stat-info">
            <span class="stat-label">Lịch bác sĩ chờ duyệt</span>
            <span class="stat-value"><?= $pendingSchedules + $pendingOvertime ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon primary">🩺</div>
        <div class="stat-info">
            <span class="stat-label">Lịch khám chờ duyệt</span>
            <span class="stat-value"><?= $pendingAppointments ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon info">⏰</div>
        <div class="stat-info">
            <span class="stat-label">Lịch khám hôm nay</span>
            <span class="stat-value"><?= $todayAppointments ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon success">👨‍⚕️</div>
        <div class="stat-info">
            <span class="stat-label">Bác sĩ hoạt động</span>
            <span class="stat-value"><?= $activeDoctors ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon primary">🧑‍🤝‍🧑</div>
        <div class="stat-info">
            <span class="stat-label">Tổng bệnh nhân</span>
            <span class="stat-value"><?= $totalPatients ?></span>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon success">💰</div>
        <div class="stat-info">
            <span class="stat-label">Giá trị dịch vụ hoàn thành</span>
            <span class="stat-value" style="font-size:20px;"><?= format_currency($totalRevenue) ?></span>
        </div>
    </div>
</div>

<!-- LỊCH KHÁM HÔM NAY -->
<div class="card" style="padding:0; overflow:hidden; margin-bottom:28px;">
    <div style="padding:16px 20px; background:#f8fafc; border-bottom:1px solid var(--line); display:flex; justify-content:space-between; align-items:center;">
        <div>
            <b style="color:var(--dark);">Lịch khám trong ngày hôm nay (<?= format_date(date('Y-m-d')) ?>)</b>
            <span class="muted small">(<?= count($todayRows) ?> ca khám)</span>
        </div>
        <a href="appointments.php" class="btn btn-light btn-sm">Xem tất cả lịch →</a>
    </div>

    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Thời gian</th>
                    <th>Bệnh nhân</th>
                    <th>Bác sĩ</th>
                    <th>Chuyên khoa</th>
                    <th>Hình thức</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($todayRows): ?>
                    <?php foreach ($todayRows as $r): ?>
                        <tr>
                            <td><b>#<?= $r['id'] ?></b></td>
                            <td><b><?= format_time($r['start_at']) ?> – <?= format_time($r['end_at']) ?></b></td>
                            <td><?= e($r['patient_name']) ?></td>
                            <td><?= e($r['doctor_name']) ?></td>
                            <td><?= e($r['specialty_name']) ?></td>
                            <td><?= status_badge($r['appointment_type']) ?></td>
                            <td><?= status_badge($r['status']) ?></td>
                            <td style="text-align:right;">
                                <a href="appointments.php" class="btn btn-light btn-sm">Chi tiết</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty-state" style="padding:28px;">
                                <p class="muted">Hôm nay chưa có ca khám nào được đặt.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- NHẬT KÝ THAO TÁC AUDIT TRAIL -->
<div class="card" style="padding:0; overflow:hidden;">
    <div style="padding:16px 20px; background:#f8fafc; border-bottom:1px solid var(--line); display:flex; justify-content:space-between; align-items:center;">
        <div>
            <b style="color:var(--dark);">Nhật ký hệ thống & Thao tác gần nhất (Audit Trail)</b>
            <span class="muted small">Lưu vết mọi hành động nhạy cảm</span>
        </div>
        <a href="audit.php" class="btn btn-light btn-sm">Xem toàn bộ nhật ký →</a>
    </div>

    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th>Thời gian</th>
                    <th>Người thực hiện</th>
                    <th>Hành động</th>
                    <th>Đối tượng</th>
                    <th>IP</th>
                    <th>Kết quả</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td><small><?= format_datetime($l['created_at']) ?></small></td>
                        <td><b><?= e($l['full_name'] ?? 'Hệ thống') ?></b></td>
                        <td><code><?= e($l['action']) ?></code></td>
                        <td><?= e($l['entity_type']) ?> #<?= e((string)$l['entity_id']) ?></td>
                        <td><small class="muted"><?= e($l['ip_address'] ?? '127.0.0.1') ?></small></td>
                        <td>
                            <span class="status-badge <?= $l['result'] === 'Success' ? 'badge-approved' : 'badge-rejected' ?>">
                                <?= e($l['result']) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php admin_layout_end(); ?>
