<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/repositories/DoctorRepository.php';
require_once __DIR__ . '/services/AppointmentService.php';

if (!current_user()) {
    flash('Vui lòng đăng nhập tài khoản bệnh nhân để đặt lịch khám.', 'info');
    redirect('login.php?role=Patient&next=' . urlencode(current_relative_url()));
}
require_role('Patient');
$u = current_user();

$repo = new DoctorRepository(db());
// GET selects the day; POST must keep the submitted day and slot.
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$input = $isPost ? $_POST : $_GET;
$doctorId = (int)($input['doctor_id'] ?? 0);
$selectedSlotId = (int)($input['slot_id'] ?? 0);
$today = date('Y-m-d');
$rawDate = $input['date'] ?? ($isPost ? '' : $today);
$date = is_string($rawDate) ? trim($rawDate) : '';
$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
$validDate = $parsedDate !== false && $parsedDate->format('Y-m-d') === $date && $date >= $today;
if (!$validDate && !$isPost) $date = $today;

$doctor = $repo->find($doctorId);
if (!$doctor) {
    flash('Không tìm thấy thông tin bác sĩ hoặc bác sĩ đang tạm ngưng tiếp nhận bệnh nhân.', 'error');
    redirect('doctors.php');
}

// Lấy danh sách dịch vụ y tế để chọn bảng giá
$stSrv = db()->query("SELECT id, name, code, price, duration_minutes, applicable_to FROM services WHERE is_active = 1 ORDER BY price ASC");
$services = []; // Giá theo bác sĩ; chưa có mapping dịch vụ/chuyên khoa.

$error = '';
$appointmentType = 'Direct';
$reason = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $slotId          = (int)($_POST['slot_id'] ?? 0);
    $serviceId = 0; // Không chấp nhận giá dịch vụ tùy ý từ biểu mẫu.
    $validSlots = $validDate ? array_column($repo->slots($doctorId, $date), 'id') : [];
    if (!in_array($slotId, array_map('intval', $validSlots), true)) $slotId = 0;
    $appointmentType = trim($_POST['appointment_type'] ?? 'Direct');
    $reason          = trim($_POST['reason'] ?? '');

    if (!$validDate) {
        $error = 'Ngày khám không hợp lệ hoặc đã qua. Vui lòng chọn lại ngày khám.';
        $date = $today;
    } elseif ($slotId <= 0) {
        $error = 'Vui lòng chọn một khung giờ khám còn trống.';
    } else {
        try {
            $service = new AppointmentService(db());
            $appointmentId = $service->book(
                (int)$u['id'],
                $slotId,
                $appointmentType,
                $serviceId > 0 ? $serviceId : null,
                $reason
            );

            flash("Yêu cầu đặt lịch khám #$appointmentId đã được gửi thành công! Bạn có thể theo dõi tiến trình phê duyệt tại danh sách lịch hẹn.", "success");
            redirect('appointments.php');
        } catch (Throwable $e) {
            $error = $e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage();
        }
    }
}

// Lấy danh sách khung giờ trống (chỉ những lịch đã được Admin duyệt)
$slots = $repo->slots($doctorId, $date);

page_header('Đặt lịch khám bệnh');
?>

<div style="max-width:1120px; margin:0 auto;">
    <div style="margin-bottom:20px;">
        <a href="doctors.php?date=<?= urlencode($date) ?>" class="btn btn-light btn-sm" style="margin-bottom:12px;">← Quay lại danh sách bác sĩ</a>
        <h1>Xác nhận đặt lịch khám</h1>
        <p class="muted">Kiểm tra thông tin bác sĩ, thời gian và chi phí trước khi xác nhận.</p>
    </div>

    <?php if ($error): ?>
        <div class="alert error">
            <span>⚠️</span>
            <div><?= e($error) ?></div>
        </div>
    <?php endif; ?>

    <div style="display:grid; grid-template-columns:minmax(0,1.35fr) minmax(280px,1fr); gap:24px; align-items:start;">
        <!-- BIỂU MẪU ĐẶT LỊCH -->
        <div class="card">
            <div class="card-header">
                <span class="card-title">1. Chọn thông tin đặt khám</span>
            </div>

            <!-- Form chọn ngày xem khung giờ -->
            <form method="get" action="book.php" style="margin-bottom:18px;">
                <input type="hidden" name="doctor_id" value="<?= $doctorId ?>">
                <label>
                    Ngày khám mong muốn
                    <div style="display:flex; gap:8px;">
                        <input type="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($date) ?>" onchange="this.form.submit()">
                        <button type="submit" class="btn btn-light btn-sm">Đổi ngày</button>
                    </div>
                </label>
            </form>

            <form method="post" action="book.php">
                <?= csrf_field() ?>
                <input type="hidden" name="doctor_id" value="<?= $doctorId ?>">
                <input type="hidden" name="date" value="<?= e($date) ?>">

                <label>
                    Khung giờ khám còn trống ngày <?= format_date($date) ?> <span class="req">*</span>
                    <?php if ($slots): ?>
                        <select name="slot_id" required id="slot_selector">
                            <option value="">-- Chọn một khung giờ --</option>
                            <?php foreach ($slots as $s): ?>
                                <option data-fee="<?= round($doctor['consultation_fee'] * ($s['overtime_id'] ? 1.25 : 1)) ?>" value="<?= $s['id'] ?>" <?= ($selectedSlotId === (int)$s['id']) ? 'selected' : '' ?>>
                                    <?= format_time($s['start_at']) ?> – <?= format_time($s['end_at']) ?> (<?= e($s['slot_kind']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <div class="alert warning" style="margin:4px 0 0;">
                            <span>ℹ️</span>
                            <div>Bác sĩ không còn khung giờ trống nào vào ngày <?= format_date($date) ?>. Hãy chọn ngày khác ở trên.</div>
                        </div>
                    <?php endif; ?>
                </label>

                <div class="two-cols">
                    <label>
                        Hình thức khám bệnh <span class="req">*</span>
                        <select name="appointment_type" id="ap_type" >
                            <option value="Direct" <?= $appointmentType === 'Direct' ? 'selected' : '' ?>>Khám trực tiếp tại phòng khám</option>
                            <option value="Online" <?= $appointmentType === 'Online' ? 'selected' : '' ?>>Khám trực tuyến từ xa qua Telehealth</option>
                        </select>
                    </label>

                    <label>
                        Phí khám theo bác sĩ
                        <div id="slot_fee" class="muted">Chọn khung giờ để xem phí khám.</div>
                    </label>
                </div>

                <label>
                    Lý do khám bệnh & Triệu chứng ban đầu
                    <textarea name="reason" rows="4" maxlength="1000" placeholder="Mô tả ngắn gọn cảm giác khó chịu, thời gian khởi phát hoặc kết quả xét nghiệm đã có (nếu có)..."><?= e($reason) ?></textarea>
                </label>

                <div style="background:#f8fafc; border:1px solid var(--line); border-radius:12px; padding:16px; margin:8px 0; display:flex; justify-content:space-between; align-items:center;">
                    <div>
                        <span class="muted small" style="display:block;">Chi phí dự kiến:</span>
                        <b id="price_display" style="font-size:20px; color:var(--primary);"><?= format_currency($doctor['consultation_fee']) ?></b>
                    </div>
                    <span class="muted small">Thanh toán khi xác nhận khám</span>
                </div>

                <button type="submit" class="btn btn-lg" style="width:100%;" <?= empty($slots) ? 'disabled style="opacity:0.6; cursor:not-allowed;"' : '' ?>>
                    Xác nhận gửi yêu cầu đặt lịch
                </button>
            </form>
        </div>

        <!-- THÔNG TIN BÁC SĨ PHỤ TRÁCH -->
        <div>
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Bác sĩ phụ trách</span>
                </div>
                <div style="display:flex; align-items:center; gap:12px; margin-bottom:14px;">
                    <div class="doc-avatar-large" style="width:50px; height:50px; font-size:22px;"> <?= $doctor['gender']==='Nữ'?'👩‍⚕️':'👨‍⚕️' ?></div>
                    <div>
                        <span class="pill" style="font-size:11px; margin-bottom:4px;"><?= e($doctor['title']) ?></span>
                        <h3 style="margin:0; font-size:16px;"><?= e($doctor['full_name']) ?></h3>
                        <span class="muted small"><?= e($doctor['specialty']) ?></span>
                    </div>
                </div>

                <div style="border-top:1px solid var(--line-subtle); padding-top:12px; font-size:13px; display:flex; flex-direction:column; gap:8px;">
                    <div><b>Kinh nghiệm:</b> <?= e((string)$doctor['experience_years']) ?> năm công tác</div>
                    <div><b>Học vị:</b> <?= e($doctor['qualification'] ?: 'Bác sĩ chuyên khoa') ?></div>
                    <div><b>Phí khám cơ bản:</b> <?= format_currency($doctor['consultation_fee']) ?></div>
                    <?php if ($doctor['work_email']): ?>
                        <div><b>Email liên hệ:</b> <?= e($doctor['work_email']) ?></div>
                    <?php endif; ?>
                </div>

                
            </div>
        </div>
    </div>
</div>

<script>
function updateEstimatedPrice() {
    const sel = document.getElementById('slot_selector');
    const price = sel?.selectedOptions[0]?.dataset.fee || <?= (float)$doctor['consultation_fee'] ?>;
    const text=new Intl.NumberFormat('vi-VN').format(price)+'đ';document.getElementById('price_display').textContent=text;document.getElementById('slot_fee').textContent=text;
}

document.getElementById("slot_selector")?.addEventListener("change",updateEstimatedPrice);updateEstimatedPrice();
</script>

<?php page_footer(); ?>
