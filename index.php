<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$root = rtrim(APP_URL, '/');
$u = current_user();

// Nếu người dùng đã đăng nhập rồi, đưa họ về đúng khu vực.
if ($u) {
    if ($u['role'] === 'Doctor') redirect('doctor/index.php');

    if ($u['role'] === 'Admin') redirect('admin/index.php');
    redirect('home.php');
}
?>
<!doctype html>
<html lang="vi">
<head><script>try{document.documentElement.dataset.theme=localStorage.getItem("clinic-theme")==="dark"?"dark":"light"}catch(e){}</script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chào mừng · ClinicCare</title>
    <link rel="stylesheet" href="<?= e($root) ?>/assets/css/main.css">
<script defer src="<?= e($root) ?>/assets/js/ui.js"></script></head>
<body class="portal-body">
<div class="portal-shell">
    <div class="portal-logo">
        <img class="clinic-logo" src="<?=e($root)?>/assets/img/clinic-care.svg" alt="Clinic Care">
        <div>
            <strong>ClinicCare</strong>
            <span>Phòng khám & Telehealth</span>
        </div>
    </div>

    <div class="portal-grid">
        <a class="portal-card portal-card-patient" href="<?= e($root) ?>/home.php">
            <div class="portal-photo portal-photo-patient">
                <div class="portal-illustration">🧑‍🤝‍🧑</div>
            </div>
            <div class="portal-content">
                <span class="portal-kicker">Người bệnh & Cộng đồng</span>
                <h1>Người bệnh</h1>
                <p>Xem chuyên khoa, đội ngũ bác sĩ, dịch vụ và thông tin phòng khám trước khi đăng nhập.</p>
                <span class="portal-cta">Truy cập trang người bệnh →</span>
            </div>
        </a>

        <a class="portal-card portal-card-doctor" href="<?= e($root) ?>/login.php?role=Staff">
            <div class="portal-photo portal-photo-doctor">
                <div class="portal-illustration">🩺</div>
            </div>
            <div class="portal-content">
                <span class="portal-kicker">Cổng nội bộ</span>
                <h1>Nhân viên y tế</h1>
                <p>Đăng nhập để thực hiện công việc theo quyền hạn được cấp.</p>
                <span class="portal-cta">Đăng nhập →</span>
            </div>
        </a>
    </div>

    <div class="portal-footnote">
        <span>Clinic Care · Phòng khám đa khoa</span>
        
    </div>
</div>
</body>
</html>
