<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../services/ScheduleService.php';

require_role('Doctor');
$u = current_user();

$stDoc = db()->prepare("SELECT id FROM doctors WHERE user_id = ?");
$stDoc->execute([$u['id']]);
$doctor = $stDoc->fetch(PDO::FETCH_ASSOC);

if (!$doctor) {
    exit('Tài khoản chưa được liên kết hồ sơ Bác sĩ.');
}

$docId = (int)$doctor['id'];
$scheduleService = new ScheduleService(db());

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'register_schedule') {
            $date        = trim($_POST['work_date'] ?? '');
            $start       = trim($_POST['start_time'] ?? '');
            $end         = trim($_POST['end_time'] ?? '');
            $shift       = trim($_POST['shift'] ?? 'Sáng');
            $times = ['Sáng'=>['08:00','12:00'],'Chiều'=>['13:30','17:30'],'Tối'=>['17:30','21:00']];
            if (!isset($times[$shift])) throw new RuntimeException('Ca làm không hợp lệ.');
            [$start,$end] = $times[$shift];
            $maxPatients = (int)($_POST['max_patients'] ?? 8);

            $id = $scheduleService->registerSchedule($docId, $date, $start, $end, $shift, $maxPatients);
            flash("Đã gửi đăng ký lịch làm việc ngày " . format_date($date) . " ($start - $end). Trạng thái hiện tại: Chờ Admin phê duyệt.", "success");
            redirect('schedule.php');
        } elseif ($action === 'register_overtime') {
            $date        = trim($_POST['work_date'] ?? '');
            $start       = trim($_POST['start_time'] ?? '');
            $end         = trim($_POST['end_time'] ?? '');
            $reason      = trim($_POST['reason'] ?? '');
            $maxPatients = (int)($_POST['max_patients'] ?? 6);

            $id = $scheduleService->registerOvertime($docId, $date, $start, $end, $reason, $maxPatients);
            flash("Đã gửi yêu cầu tăng ca ngày " . format_date($date) . " ($start - $end) lên Quản trị viên.", "success");
            redirect('schedule.php');
        }
    } catch (Throwable $e) {
        $error = $e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage();
    }
}

// Danh sách lịch làm việc của bác sĩ này
$stSch = db()->prepare("
    SELECT sch.*, u_app.full_name AS approver_name,
           (SELECT COUNT(*) FROM appointment_slots WHERE schedule_id = sch.id) AS total_slots,
           (SELECT COUNT(*) FROM appointment_slots WHERE schedule_id = sch.id AND status = 'Booked') AS booked_slots
    FROM doctor_schedules sch
    LEFT JOIN users u_app ON u_app.id = sch.approved_by
    WHERE sch.doctor_id = ?
    ORDER BY sch.work_date DESC, sch.start_time DESC
    LIMIT 60
");
$stSch->execute([$docId]);
$schedules = $stSch->fetchAll(PDO::FETCH_ASSOC);

// Danh sách yêu cầu tăng ca của bác sĩ này
$stOt = db()->prepare("
    SELECT ot.*, u_app.full_name AS approver_name,
           (SELECT COUNT(*) FROM appointment_slots WHERE overtime_id = ot.id) AS total_slots,
           (SELECT COUNT(*) FROM appointment_slots WHERE overtime_id = ot.id AND status = 'Booked') AS booked_slots
    FROM overtime_requests ot
    LEFT JOIN users u_app ON u_app.id = ot.approved_by
    WHERE ot.doctor_id = ?
    ORDER BY ot.work_date DESC, ot.start_time DESC
    LIMIT 40
");
$stOt->execute([$docId]);
$overtimes = $stOt->fetchAll(PDO::FETCH_ASSOC);

doctor_layout_start('Đăng ký Lịch làm việc & Tăng ca', 'schedule');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Quản lý Lịch làm việc & Đăng ký tăng ca</h1>
        <p class="muted">Đăng ký ca trực định kỳ hoặc tăng ca ngoài giờ. Hệ thống tự động kiểm tra trùng lịch và gửi yêu cầu tới Quản trị viên phê duyệt.</p>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert error">
        <span>⚠️</span>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>

<div class="two-cols" style="margin-bottom:28px; align-items:start;">
    <!-- BIỂU MẪU ĐĂNG KÝ LỊCH ĐỊNH KỲ -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">1. Đăng ký Lịch làm việc định kỳ</span>
        </div>
        <form method="post" action="schedule.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="register_schedule">

            <div class="two-cols">
                <label>
                    Ngày làm việc <span class="req">*</span>
                    <input type="date" name="work_date" min="<?= date('Y-m-d') ?>" required>
                </label>
                <label>
                    Ca làm việc <span class="req">*</span>
                    <select name="shift">
                        <option value="Sáng">Ca Sáng (08:00 - 12:00)</option>
                        <option value="Chiều">Ca Chiều (13:30 - 17:30)</option>
                        <option value="Tối">Ca Tối (17:30 - 21:00)</option>
                    </select>
                </label>
            </div>



            <label>
                Số lượng bệnh nhân dự kiến tối đa
                <input type="number" name="max_patients" value="8" min="1" max="30">
            </label>

            <button type="submit" class="btn">Gửi đăng ký lịch làm việc</button>
        </form>
    </div>

    <!-- BIỂU MẪU ĐĂNG KÝ TĂNG CA NGOÀI GIỜ -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">2. Đăng ký Tăng ca ngoài giờ</span>
        </div>
        <form method="post" action="schedule.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="register_overtime">

            <label>
                Ngày tăng ca <span class="req">*</span>
                <input type="date" name="work_date" min="<?= date('Y-m-d') ?>" required>
            </label>

            <div class="two-cols">
                <label>
                    Giờ bắt đầu <span class="req">*</span>
                    <input type="time" name="start_time" value="18:00" required>
                </label>
                <label>
                    Giờ kết thúc <span class="req">*</span>
                    <input type="time" name="end_time" value="21:00" required>
                </label>
            </div>

            <label>
                Lý do tăng ca ngoài giờ <span class="req">*</span>
                <textarea name="reason" rows="2" placeholder="Ví dụ: Nhu cầu khám buổi tối tăng cao, hỗ trợ khám thêm bệnh nhân từ xa..." required></textarea>
            </label>

            <button type="submit" class="btn btn-warning">Gửi yêu cầu tăng ca</button>
        </form>
    </div>
</div>

<!-- BẢNG LỊCH ĐÃ ĐĂNG KÝ -->
<div class="card" style="padding:0; overflow:hidden; margin-bottom:28px;">
    <div style="padding:16px 20px; background:#f8fafc; border-bottom:1px solid var(--line);">
        <b style="color:var(--dark);">Danh sách Lịch làm việc định kỳ đã đăng ký</b>
    </div>
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Ngày khám</th>
                    <th>Ca trực</th>
                    <th>Thời gian</th>
                    <th>Số khung giờ (Slots)</th>
                    <th>Bệnh nhân đã đặt</th>
                    <th>Trạng thái duyệt</th>
                    <th>Phản hồi Quản trị viên</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($schedules): ?>
                    <?php foreach ($schedules as $s): ?>
                        <tr>
                            <td><b>#<?= $s['id'] ?></b></td>
                            <td><b><?= format_date($s['work_date']) ?></b></td>
                            <td><span class="pill" style="font-size:11px;"><?= e($s['shift']) ?></span></td>
                            <td><?= format_time($s['start_time']) ?> – <?= format_time($s['end_time']) ?></td>
                            <td><?= $s['total_slots'] ?> slots</td>
                            <td><b><?= $s['booked_slots'] ?></b> / <?= $s['max_patients'] ?></td>
                            <td><?= status_badge($s['status']) ?></td>
                            <td>
                                <?php if ($s['status'] === 'Approved'): ?>
                                    <small class="muted" style="color:var(--success);">✓ Đã phê duyệt mở slot</small>
                                <?php elseif ($s['status'] === 'Rejected'): ?>
                                    <small style="color:var(--danger);">✕ Từ chối: <?= e($s['rejection_reason'] ?: 'Không hợp lệ') ?></small>
                                <?php else: ?>
                                    <small class="muted">⏳ Đang chờ Admin xem xét</small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="8"><div class="empty-state"><p class="muted">Chưa có lịch làm việc nào được đăng ký.</p></div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- BẢNG YÊU CẦU TĂNG CA -->
<div class="card" style="padding:0; overflow:hidden;">
    <div style="padding:16px 20px; background:#f8fafc; border-bottom:1px solid var(--line);">
        <b style="color:var(--dark);">Danh sách Yêu cầu Tăng ca ngoài giờ</b>
    </div>
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Ngày tăng ca</th>
                    <th>Khung giờ</th>
                    <th>Lý do đăng ký</th>
                    <th>Số slot mở</th>
                    <th>Trạng thái duyệt</th>
                    <th>Phản hồi Quản trị viên</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($overtimes): ?>
                    <?php foreach ($overtimes as $ot): ?>
                        <tr>
                            <td><b>#<?= $ot['id'] ?></b></td>
                            <td><b><?= format_date($ot['work_date']) ?></b></td>
                            <td><b><?= format_time($ot['start_time']) ?> – <?= format_time($ot['end_time']) ?></b></td>
                            <td><span class="small"><?= e($ot['reason']) ?></span></td>
                            <td><?= $ot['total_slots'] ?> slots</td>
                            <td><?= status_badge($ot['status']) ?></td>
                            <td>
                                <?php if ($ot['status'] === 'Approved'): ?>
                                    <small style="color:var(--success);">✓ Đã mở slot ngoài giờ</small>
                                <?php elseif ($ot['status'] === 'Rejected'): ?>
                                    <small style="color:var(--danger);">✕ Từ chối: <?= e($ot['rejection_reason'] ?: '—') ?></small>
                                <?php else: ?>
                                    <small class="muted">⏳ Đang chờ Admin duyệt</small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="7"><div class="empty-state"><p class="muted">Chưa có yêu cầu tăng ca nào.</p></div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php doctor_layout_end(); ?>
