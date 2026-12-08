<?php
declare(strict_types=1);

function page_header(string $title, string $activeNav = ''): void {
    $u = current_user();
    $flash = take_flash();
    if($u) audit_log((int)$u['id'],'VIEW_PAGE','Page',null,'Success',['page'=>basename($_SERVER['SCRIPT_NAME']??'')]);
    $root = rtrim(APP_URL, '/');
    $unreadCount = $u ? unread_notifications_count($u['id']) : 0;
?>
<!doctype html>
<html lang="vi">
<head><script>try{document.documentElement.dataset.theme=localStorage.getItem("clinic-theme")==="dark"?"dark":"light"}catch(e){}</script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e($root) ?>/assets/css/main.css?v=20261130-bg1">
<script defer src="<?= e($root) ?>/assets/js/ui.js?v=20261129-2"></script>
<script defer src="<?= e($root) ?>/assets/js/sidebar.js?v=1"></script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e($root) ?>/home.php">
        <img class="clinic-logo" src="<?= e($root) ?>/assets/img/clinic-care.svg" alt="Clinic Care">
        <span>ClinicCare</span>
    </a>
    
    <nav class="<?= $u && $u['role']==='Patient' ? 'patient-top-nav' : '' ?>">
        <a class="nav-link <?= $activeNav === 'home' ? 'active' : '' ?>" href="<?= e($root) ?>/home.php">Trang chủ</a>
        <a class="nav-link <?= $activeNav === 'doctors' ? 'active' : '' ?>" href="<?= e($root) ?>/doctors.php">Tìm bác sĩ & Đặt lịch</a>
        
        <?php if ($u && $u['role'] === 'Admin'): ?>
            <a class="nav-link <?= $activeNav === 'admin' ? 'active' : '' ?>" href="<?= e($root) ?>/admin/index.php" style="color:var(--primary); font-weight:700;">⚙️ Quản trị Admin</a>
        <?php endif; ?>

        <?php if ($u && $u['role'] === 'Doctor'): ?>
            <a class="nav-link <?= $activeNav === 'doctor' ? 'active' : '' ?>" href="<?= e($root) ?>/doctor/index.php" style="color:var(--accent); font-weight:700;">🩺 Bảng điều khiển Bác sĩ</a>
            <a class="nav-link <?= $activeNav === 'doctor_schedule' ? 'active' : '' ?>" href="<?= e($root) ?>/doctor/schedule.php">Lịch làm việc</a>
            <a class="nav-link <?= $activeNav === 'doctor_appointments' ? 'active' : '' ?>" href="<?= e($root) ?>/doctor/appointments.php">Lịch khám bệnh nhân</a>
        <?php endif; ?>

        <?php if ($u && $u['role'] === 'Patient'): ?>
            <a class="nav-link <?= $activeNav === 'appointments' ? 'active' : '' ?>" href="<?= e($root) ?>/appointments.php">Lịch hẹn của tôi</a>
            <a class="nav-link <?= $activeNav === 'records' ? 'active' : '' ?>" href="<?= e($root) ?>/medical-records/index.php">Hồ sơ khám</a>
            <a class="nav-link <?= $activeNav === 'prescriptions' ? 'active' : '' ?>" href="<?= e($root) ?>/prescriptions/index.php">Đơn thuốc</a>
            <a class="nav-link <?= $activeNav === 'telehealth' ? 'active' : '' ?>" href="<?= e($root) ?>/telehealth/index.php">Telehealth</a>
        <?php endif; ?>
    </nav>

    <div class="account-area">
        <?php if ($u): ?>
            <a href="<?= e($root) ?>/notifications/index.php" class="notif-badge-btn" title="Thông báo hệ thống">
                🔔
                <?php if ($unreadCount > 0): ?>
                    <span class="badge-count"><?= $unreadCount ?></span>
                <?php endif; ?>
            </a>
            <div class="user-pill">
                <div class="user-avatar-small"><?= mb_substr($u['full_name'], 0, 1) ?></div>
                <div class="user-meta">
                    <span class="user-name"><?= e($u['full_name']) ?></span>
                    <span class="user-role-tag"><?= e($u['role']) ?></span>
                </div>
            </div>
            <?php if ($u['role'] === 'Patient'): ?>
                <a href="<?= e($root) ?>/profile.php" class="btn btn-light btn-sm">Hồ sơ</a>
            <?php endif; ?>
            <a class="btn btn-light btn-sm" href="<?= e($root) ?>/logout.php">Đăng xuất</a>
        <?php else: ?>
            <a class="btn btn-light" href="<?= e($root) ?>/login.php?role=Patient">Đăng nhập</a>
            <a class="btn" href="<?= e($root) ?>/register.php">Đăng ký</a>
        <?php endif; ?>
    </div>
</header>

<?php if($u && $u['role']==='Patient'): ?><div class="patient-layout"><aside class="patient-sidebar no-print"><?php foreach(['home.php'=>'Trang chủ','doctors.php'=>'Tìm bác sĩ & Đặt lịch','appointments.php'=>'Lịch hẹn của tôi','medical-records/index.php'=>'Hồ sơ khám','prescriptions/index.php'=>'Đơn thuốc','telehealth/index.php'=>'Khám trực tuyến','notifications/index.php'=>'Thông báo','profile.php'=>'Hồ sơ cá nhân','forgot.php'=>'Đặt lại mật khẩu'] as $url=>$label):?><a class="sidebar-nav-item <?= str_ends_with($_SERVER['SCRIPT_NAME']??'','/'.$url)?'active':'' ?>" href="<?=e($root.'/'.$url)?>"><span class="icon"><?=e(["home.php"=>"🏠","doctors.php"=>"🩺","appointments.php"=>"📅","medical-records/index.php"=>"📋","prescriptions/index.php"=>"💊","telehealth/index.php"=>"📹","notifications/index.php"=>"🔔","profile.php"=>"👤","forgot.php"=>"🔑"][$url]??"•")?></span><?=e($label)?></a><?php endforeach;?></aside><?php endif; ?>
<main class="container">
    <?php if ($flash): ?>
        <div class="alert <?= e($flash['type']) ?>">
            <span><?= $flash['type'] === 'success' ? '✓' : ($flash['type'] === 'error' ? '⚠️' : 'ℹ️') ?></span>
            <div><?= e($flash['message']) ?></div>
        </div>
    <?php endif; ?>
<?php
}

function page_footer(): void {
    $root = rtrim(APP_URL, '/');
?>
</main><?php if(has_role('Patient')):?></div><?php endif;?>
<footer>
    <div style="max-width:1220px; margin:0 auto; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <b>ClinicCare Outpatient & Telehealth System</b>
        </div>
        <div class="muted small">
            Phòng khám đa khoa
        </div>
    </div>
</footer>
</body>
</html>
<?php
}

// Layout dành riêng cho Admin (Có thanh Sidebar bên trái chuyên nghiệp)
function admin_layout_start(string $title, string $activeTab = 'dashboard'): void {
    require_role('Admin');
    $u = current_user();
    $flash = take_flash();
    if($u) audit_log((int)$u['id'],'VIEW_PAGE','Page',null,'Success',['page'=>basename($_SERVER['SCRIPT_NAME']??'')]);
    $root = rtrim(APP_URL, '/');
    $unreadCount = unread_notifications_count($u['id']);
    
    // Đếm các mục cần duyệt
    $pendingSchedules = (int)db()->query("SELECT COUNT(*) FROM doctor_schedules WHERE status = 'Pending'")->fetchColumn();
    $pendingOvertime = (int)db()->query("SELECT COUNT(*) FROM overtime_requests WHERE status = 'Pending'")->fetchColumn();
    $pendingAppointments = (int)db()->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn();
?>
<!doctype html>
<html lang="vi">
<head><script>try{document.documentElement.dataset.theme=localStorage.getItem("clinic-theme")==="dark"?"dark":"light"}catch(e){}</script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Quản trị ClinicCare</title>
    <link rel="stylesheet" href="<?= e($root) ?>/assets/css/main.css?v=20261130-bg1">
<script defer src="<?= e($root) ?>/assets/js/ui.js?v=20261129-2"></script>
<script defer src="<?= e($root) ?>/assets/js/sidebar.js?v=1"></script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e($root) ?>/admin/index.php">
        <img class="clinic-logo" src="<?= e($root) ?>/assets/img/clinic-care.svg" alt="Clinic Care">
        <span>ClinicCare <small style="font-size:12px; font-weight:700; color:var(--primary); background:var(--primary-light); padding:2px 8px; border-radius:6px; margin-left:6px;">ADMIN</small></span>
    </a>
    <div style="display:flex; align-items:center; gap:12px; margin-left:16px;">

    </div>
    <div class="account-area">
        <a href="<?= e($root) ?>/notifications/index.php" class="notif-badge-btn" title="Thông báo hệ thống">
            🔔
            <?php if ($unreadCount > 0): ?><span class="badge-count"><?= $unreadCount ?></span><?php endif; ?>
        </a>
        <div class="user-pill">
            <div class="user-avatar-small" style="background:var(--primary-dark);">AD</div>
            <div class="user-meta">
                <span class="user-name"><?= e($u['full_name']) ?></span>
                <span class="user-role-tag">Quản trị viên</span>
            </div>
        </div>
        <a class="btn btn-light btn-sm" href="<?= e($root) ?>/logout.php">Đăng xuất</a>
    </div>
</header>

<div class="app-layout">
    <aside class="sidebar">
        <div class="sidebar-heading">Trung tâm quản trị</div>
        <a href="<?= e($root) ?>/admin/index.php" class="sidebar-nav-item <?= $activeTab === 'dashboard' ? 'active' : '' ?>">
            <span class="icon">📊</span>
            <span>Tổng quan</span>
        </a>
        <a href="<?= e($root) ?>/admin/schedules.php" class="sidebar-nav-item <?= $activeTab === 'schedules' ? 'active' : '' ?>">
            <span class="icon">📅</span>
            <span>Duyệt Lịch & Tăng ca</span>
            <?php if ($pendingSchedules + $pendingOvertime > 0): ?>
                <span class="sidebar-badge"><?= $pendingSchedules + $pendingOvertime ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= e($root) ?>/admin/appointments.php" class="sidebar-nav-item <?= $activeTab === 'appointments' ? 'active' : '' ?>">
            <span class="icon">🩺</span>
            <span>Duyệt Lịch khám</span>
            <?php if ($pendingAppointments > 0): ?>
                <span class="sidebar-badge"><?= $pendingAppointments ?></span>
            <?php endif; ?>
        </a>

        <a class="sidebar-nav-item <?= $activeTab==='calendar'?'active':'' ?>" href="<?=e($root)?>/admin/calendar.php">▦ Lịch làm việc theo tuần</a><div class="sidebar-heading">Quản lý thực thể</div>
        <a href="<?= e($root) ?>/admin/doctors.php" class="sidebar-nav-item <?= $activeTab === 'doctors' ? 'active' : '' ?>">
            <span class="icon">👨‍⚕️</span>
            <span>Quản lý Bác sĩ</span>
        </a>
        <a href="<?= e($root) ?>/admin/patients.php" class="sidebar-nav-item <?= $activeTab === 'patients' ? 'active' : '' ?>">
            <span class="icon">🧑‍🤝‍🧑</span>
            <span>Quản lý Bệnh nhân</span>
        </a>
        <a href="<?= e($root) ?>/admin/specialties.php" class="sidebar-nav-item <?= $activeTab === 'specialties' ? 'active' : '' ?>">
            <span class="icon">📑</span>
            <span>Chuyên khoa</span>
        </a>
        <a href="<?= e($root) ?>/admin/services.php" class="sidebar-nav-item <?= $activeTab === 'services' ? 'active' : '' ?>">
            <span class="icon">💊</span>
            <span>Dịch vụ & Bảng giá</span>
        </a>

        <div class="sidebar-heading">Dữ liệu y tế & Giám sát</div>
        <a href="<?= e($root) ?>/admin/records.php" class="sidebar-nav-item <?= $activeTab === 'records' ? 'active' : '' ?>">
            <span class="icon">📋</span>
            <span>Bệnh án & Đơn thuốc</span>
        </a>
        <a href="<?= e($root) ?>/admin/reports.php" class="sidebar-nav-item <?= $activeTab === 'reports' ? 'active' : '' ?>">
            <span class="icon">📈</span>
            <span>Báo cáo & Thống kê</span>
        </a>
        <a href="<?= e($root) ?>/admin/audit.php" class="sidebar-nav-item <?= $activeTab === 'audit' ? 'active' : '' ?>">
            <span class="icon">🛡️</span>
            <span>Audit Log hệ thống</span>
        </a>
    </aside>

    <div class="content-area">
        <?php if ($flash): ?>
            <div class="alert <?= e($flash['type']) ?>">
                <span><?= $flash['type'] === 'success' ? '✓' : ($flash['type'] === 'error' ? '⚠️' : 'ℹ️') ?></span>
                <div><?= e($flash['message']) ?></div>
            </div>
        <?php endif; ?>
<?php
}

function admin_layout_end(): void {
?>
    </div>
</div>
</body>
</html>
<?php
}

// Layout dành riêng cho Bác sĩ (Doctor Dashboard)
function doctor_layout_start(string $title, string $activeTab = 'dashboard'): void {
    require_role('Doctor');
    $u = current_user();
    $flash = take_flash();
    if($u) audit_log((int)$u['id'],'VIEW_PAGE','Page',null,'Success',['page'=>basename($_SERVER['SCRIPT_NAME']??'')]);
    $root = rtrim(APP_URL, '/');
    $unreadCount = unread_notifications_count($u['id']);

    // Lấy doctor id
    $st = db()->prepare("SELECT id FROM doctors WHERE user_id = ?");
    $st->execute([$u['id']]);
    $docId = (int)$st->fetchColumn();

    // Số lịch hẹn hôm nay cần khám
    $todayCount = (int)db()->query("
        SELECT COUNT(*) FROM appointments a
        JOIN appointment_slots s ON s.id = a.slot_id
        WHERE a.doctor_id = {$docId} AND DATE(s.start_at) = CURRENT_DATE() AND a.status IN ('Confirmed', 'Pending')
    ")->fetchColumn();
?>
<!doctype html>
<html lang="vi">
<head><script>try{document.documentElement.dataset.theme=localStorage.getItem("clinic-theme")==="dark"?"dark":"light"}catch(e){}</script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Cổng Bác sĩ ClinicCare</title>
    <link rel="stylesheet" href="<?= e($root) ?>/assets/css/main.css?v=20261130-bg1">
<script defer src="<?= e($root) ?>/assets/js/ui.js?v=20261129-2"></script>
<script defer src="<?= e($root) ?>/assets/js/sidebar.js?v=1"></script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e($root) ?>/doctor/index.php">
        <img class="clinic-logo" src="<?= e($root) ?>/assets/img/clinic-care.svg" alt="Clinic Care">
        <span>ClinicCare <small style="font-size:12px; font-weight:700; color:var(--accent); background:var(--accent-light); padding:2px 8px; border-radius:6px; margin-left:6px;">BÁC SĨ</small></span>
    </a>
    <div style="display:flex; align-items:center; gap:12px; margin-left:16px;">

    </div>
    <div class="account-area">
        <a href="<?= e($root) ?>/notifications/index.php" class="notif-badge-btn" title="Thông báo">
            🔔
            <?php if ($unreadCount > 0): ?><span class="badge-count"><?= $unreadCount ?></span><?php endif; ?>
        </a>
        <div class="user-pill">
            <div class="user-avatar-small" style="background:var(--accent);"><?= mb_substr($u['full_name'], 0, 1) ?></div>
            <div class="user-meta">
                <span class="user-name"><?= e($u['full_name']) ?></span>
                <span class="user-role-tag">Bác sĩ</span>
            </div>
        </div>
        <a class="btn btn-light btn-sm" href="<?= e($root) ?>/logout.php">Đăng xuất</a>
    </div>
</header>

<div class="app-layout">
    <aside class="sidebar">
        <div class="sidebar-heading">Nghiệp vụ bác sĩ</div>
        <a href="<?= e($root) ?>/doctor/kpi.php" class="sidebar-nav-item <?= $activeTab === 'kpi' ? 'active' : '' ?>"><span class="icon">📈</span><span>KPI cá nhân</span></a>
        <a href="<?= e($root) ?>/doctor/index.php" class="sidebar-nav-item <?= $activeTab === 'dashboard' ? 'active' : '' ?>">
            <span class="icon">📊</span>
            <span>Tổng quan lịch hôm nay</span>
        </a>
        <a href="<?= e($root) ?>/doctor/schedule.php" class="sidebar-nav-item <?= $activeTab === 'schedule' ? 'active' : '' ?>">
            <span class="icon">🗓️</span>
            <span>Đăng ký Lịch & Tăng ca</span>
        </a>
        <a href="<?= e($root) ?>/doctor/appointments.php" class="sidebar-nav-item <?= $activeTab === 'appointments' ? 'active' : '' ?>">
            <span class="icon">👥</span>
            <span>Lịch khám bệnh nhân</span>
            <?php if ($todayCount > 0): ?>
                <span class="sidebar-badge" style="background:var(--primary);"><?= $todayCount ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= e($root) ?>/telehealth/index.php" class="sidebar-nav-item <?= $activeTab === 'telehealth' ? 'active' : '' ?>">
            <span class="icon">📹</span>
            <span>Phòng khám Telehealth</span>
        </a>

        <div class="sidebar-heading">Hồ sơ y khoa</div>
        <a href="<?= e($root) ?>/medical-records/index.php" class="sidebar-nav-item <?= $activeTab === 'records' ? 'active' : '' ?>">
            <span class="icon">📋</span>
            <span>Hồ sơ bệnh án phụ trách</span>
        </a>
        <a href="<?= e($root) ?>/prescriptions/index.php" class="sidebar-nav-item <?= $activeTab === 'prescriptions' ? 'active' : '' ?>">
            <span class="icon">💊</span>
            <span>Đơn thuốc đã kê</span>
        </a>
        <a href="<?= e($root) ?>/doctor/profile.php" class="sidebar-nav-item <?= $activeTab === 'profile' ? 'active' : '' ?>">
            <span class="icon">👤</span>
            <span>Hồ sơ chuyên môn cá nhân</span>
        </a>
    </aside>

    <div class="content-area">
        <?php if ($flash): ?>
            <div class="alert <?= e($flash['type']) ?>">
                <span><?= $flash['type'] === 'success' ? '✓' : ($flash['type'] === 'error' ? '⚠️' : 'ℹ️') ?></span>
                <div><?= e($flash['message']) ?></div>
            </div>
        <?php endif; ?>
<?php
}

function doctor_layout_end(): void {
?>
    </div>
</div>
</body>
</html>
<?php
}
