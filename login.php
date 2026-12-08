<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$error = '';
$email = '';
$requestedRole = $_GET['role'] ?? $_POST['role'] ?? '';
$requestedRole = in_array($requestedRole, ['Patient', 'Doctor', 'Admin', 'Staff'], true) ? $requestedRole : '';
$next = safe_next_path($_GET['next'] ?? $_POST['next'] ?? '', $requestedRole === 'Doctor' ? 'doctor/index.php' : 'home.php');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $attempts=array_values(array_filter($_SESSION['login_attempts']??[],fn($t)=>$t>time()-300));
    if(count($attempts)>=8){http_response_code(429);exit('Quá nhiều lần thử. Vui lòng thử lại sau 5 phút.');}
    $attempts[]=time();$_SESSION['login_attempts']=$attempts;

    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Vui lòng nhập đầy đủ Email và Mật khẩu.';
    } else {
        $st = db()->prepare("SELECT id, full_name, email, password_hash, role, status, phone, auth_version, auth_provider FROM users WHERE email = ? LIMIT 1");
        $st->execute([$email]);
        $user = $st->fetch(PDO::FETCH_ASSOC);

        if ($user && $user['auth_provider']==='local' && in_array($user['role'],['Admin','Doctor','Patient'],true) && $user['status'] === 'active' && password_verify($password, $user['password_hash'])) {
            if ($requestedRole !== '' && ($requestedRole === 'Staff' ? !in_array($user['role'], ['Admin','Doctor'], true) : $user['role'] !== $requestedRole)) {
                $error = in_array($requestedRole, ['Doctor','Staff','Admin'], true)
                    ? 'Đây là cổng nhân viên y tế. Vui lòng dùng tài khoản được cấp.'
                    : ($requestedRole === 'Patient'
                        ? 'Đây là cổng đăng nhập dành cho Bệnh nhân. Vui lòng dùng tài khoản Bệnh nhân.'
                        : 'Tài khoản không đúng vai trò đăng nhập.');
            } else {
                unset($_SESSION['login_attempts']);
                login_user($user);
                audit_log((int)$user['id'], 'LOGIN', 'User', (int)$user['id'], 'Success', ['role' => $user['role']]);

                if ($user['role'] === 'Admin') {
                    redirect('admin/index.php');
                } elseif ($user['role'] === 'Doctor') {
                    redirect($requestedRole === 'Doctor' ? safe_next_path($next, 'doctor/index.php') : 'doctor/index.php');
                } else {
                    redirect(safe_next_path($next, 'home.php'));
                }
            }
        } else {
            $userId = $user ? (int)$user['id'] : null;
            audit_log($userId, 'LOGIN_FAILED', 'User', $userId, 'Failed', ['email' => $email]);
            $error = 'Thông tin đăng nhập không chính xác hoặc tài khoản đã bị khóa.';
        }
    }
}

$loginTitle = 'Đăng nhập';
page_header($loginTitle);
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <div style="text-align:center; margin-bottom:20px;">
            <div class="brand-icon" style="margin:0 auto 12px; width:44px; height:44px; font-size:22px;"><?= $requestedRole === 'Doctor' ? '🩺' : '✚' ?></div>
            <h1><?= e($loginTitle) ?></h1>
            <p class="muted">
                <?= in_array($requestedRole, ['Doctor','Staff','Admin'], true)
                    ? 'Cổng dành cho nhân viên y tế.'
                    : 'Đăng nhập để đặt lịch, quản lý lịch hẹn và hồ sơ khám.' ?>
            </p>
        </div>

        <?php if ($error): ?>
            <div class="alert error"><span>⚠️</span><div><?= e($error) ?></div></div>
        <?php endif; ?>

        <form method="post" action="login.php">
            <?= csrf_field() ?>
            <input type="hidden" name="role" value="<?= e($requestedRole) ?>">
            <input type="hidden" name="next" value="<?= e($next) ?>">

            <label>
                Địa chỉ Email
                <input type="email" name="email" id="login_email" value="<?= e($email) ?>" placeholder="email@clinic.local" required autofocus>
            </label>

            <label>
                Mật khẩu
                <input type="password" name="password" id="login_password" placeholder="Nhập mật khẩu" required>
            </label>

            <button type="submit" class="btn btn-lg" style="width:100%; margin-top:6px;">
                <?= 'Đăng nhập' ?>
            </button>
        </form><p style="text-align:center"><a href="forgot.php">Quên mật khẩu / gửi lại kích hoạt</a></p>

        <?php if(getenv('OIDC_ENABLED')==='1' && $requestedRole!=='Admin'): ?><form method="post" action="oauth/start.php"><?=csrf_field()?><input type="hidden" name="intent" value="<?=in_array($requestedRole,['Doctor','Staff'],true)?'staff':'login'?>"><button class="btn btn-light" style="width:100%">Đăng nhập bằng Google</button></form><?php endif;?>
        <?php if (!in_array($requestedRole, ['Doctor','Staff','Admin'], true)): ?>
            <div style="margin-top:20px; text-align:center; font-size:13.5px;" class="muted">
                Chưa có tài khoản bệnh nhân?
                <a href="register.php?next=<?= urlencode($next) ?>" style="font-weight:700;">Đăng ký ngay</a>
            </div>
        <?php endif; ?>

        <div style="margin-top:16px; text-align:center; font-size:13px;">
            <a href="index.php">← Quay lại chọn vai trò</a>
            <?php if ($requestedRole === 'Doctor'): ?>
                <span class="muted"> · </span><a href="home.php">Trang người bệnh</a>
            <?php endif; ?>
        </div>

    </div>
</div>
<?php page_footer(); ?>
