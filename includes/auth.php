<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    // Đặt tên session riêng biệt để không bị xung đột với các project khác trên localhost XAMPP
    session_name('CLINIC_V7_'.substr(hash('sha256',DB_NAME.'|'.APP_URL),0,12));
    session_set_cookie_params([
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS'])
    ]);
    session_start();
}

function current_user(): ?array {
    $u = $_SESSION['user'] ?? null;
    // Kiểm tra chặt chẽ: chỉ trả về nếu $u là mảng hợp lệ có id và role
    if (!is_array($u) || !isset($u['id'], $u['role']) || !in_array($u['role'],['Admin','Doctor','Patient'],true)) {
        return null;
    }
    static $checked = null;
    if ($checked !== (int)$u['id']) {
        $st = db()->prepare("SELECT status, role, auth_version FROM users WHERE id=?");
        $st->execute([$u['id']]); $fresh=$st->fetch();
        if (!$fresh || $fresh['status'] !== 'active' || $fresh['role'] !== $u['role'] || (int)$fresh['auth_version'] !== (int)($u['auth_version'] ?? 0)) { unset($_SESSION['user']); return null; }
        $checked=(int)$u['id'];
    }
    return $u;
}

function is_logged_in(): bool {
    return current_user() !== null;
}

function has_role(string ...$roles): bool {
    $u = current_user();
    if (!$u) return false;
    return in_array($u['role'] ?? '', $roles, true);
}

function require_login(): void {
    header("Cache-Control: no-store, private");
    if (!current_user()) {
        flash('Vui lòng đăng nhập để tiếp tục.', 'error');
        $root = rtrim(APP_URL, '/');
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $next = str_starts_with($uri, $root.'/') ? substr($uri, strlen($root)+1) : '';
        redirect($root . '/login.php?next='.rawurlencode(safe_next_path($next)));
    }
}

function require_role(string ...$roles): void {
    require_login();
    $u = current_user();
    if (!in_array($u['role'] ?? '', $roles, true)) {
        http_response_code(403);
        $root = rtrim(APP_URL, '/');
        echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Truy cập bị từ chối</title>';
        echo '<link rel="stylesheet" href="'.$root.'/assets/css/main.css"></head><body style="padding:40px;text-align:center;">';
        echo '<div class="auth-card"><h2>⛔ 403 - Quyền truy cập bị từ chối</h2>';
        echo '<p class="muted">Tài khoản vai trò <b>'.htmlspecialchars($u['role'] ?? 'Khách').'</b> không có quyền thao tác trên trang này.</p>';
        echo '<a class="btn" href="'.$root.'/home.php">Quay về trang chủ</a></div></body></html>';
        exit;
    }
}

function login_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'auth_version' => (int)($user['auth_version'] ?? 0),
        'id'        => (int)$user['id'],
        'full_name' => $user['full_name'],
        'email'     => $user['email'],
        'role'      => $user['role'],
        'phone'     => $user['phone'] ?? null
    ];
}

function logout_user(): void {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
}

// CSRF Security
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(419);
            exit('Lỗi bảo mật: Token CSRF không hợp lệ hoặc phiên làm việc đã hết hạn. Vui lòng tải lại trang.');
        }
    }
}
