<?php
declare(strict_types=1);

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never {
    header('Location: ' . $path);
    exit;
}

function safe_next_path(?string $next, string $default = 'home.php'): string {
    $next = trim((string)$next);
    if ($next === '') return $default;

    // Chỉ cho phép đường dẫn nội bộ tương đối, không cho URL ngoài hoặc header injection.
    if (preg_match('/[\r\n]/', $next) || str_contains($next, '\\') || str_contains($next, '://') || str_starts_with($next, '//')) {
        return $default;
    }

    $parts = parse_url($next);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return $default;
    }

    $path = ltrim($parts['path'] ?? '', '/');
    if ($path === '' || str_contains($path, '..')) return $default;

    $result = $path;
    if (!empty($parts['query'])) $result .= '?' . $parts['query'];
    return $result;
}

function current_relative_url(): string {
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $root = rtrim(APP_URL, '/');
    if ($root !== '' && str_starts_with($uri, $root . '/')) {
        $uri = substr($uri, strlen($root) + 1);
    } else {
        $uri = ltrim($uri, '/');
    }
    return safe_next_path($uri, 'home.php');
}

function flash(string $message, string $type = 'info'): void {
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array {
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// Định dạng & Kiểm tra dữ liệu Việt Nam
function validate_phone(string $phone): bool {
    // 10 chữ số, bắt đầu bằng 03, 05, 07, 08, 09
    return (bool)preg_match('/^(03|05|07|08|09)\d{8}$/', trim($phone));
}

function validate_cccd(string $cccd): bool {
    // 12 chữ số
    return (bool)preg_match('/^\d{12}$/', trim($cccd));
}

function format_currency(float|int|string $amount): string {
    return number_format((float)$amount, 0, ',', '.') . 'đ';
}

function format_date(?string $date): string {
    if (!$date) return '—';
    $ts = strtotime($date);
    return $ts ? date('d/m/Y', $ts) : $date;
}

function format_time(?string $time): string {
    if (!$time) return '—';
    $ts = strtotime($time);
    return $ts ? date('H:i', $ts) : $time;
}

function format_datetime(?string $datetime): string {
    if (!$datetime) return '—';
    $ts = strtotime($datetime);
    return $ts ? date('H:i · d/m/Y', $ts) : $datetime;
}

// Hiển thị huy hiệu trạng thái chuẩn y tế
function status_badge(string $status): string {
    $map = [
        // Lịch làm việc & Tăng ca
        'Pending'   => ['class' => 'badge-pending',   'label' => 'Chờ duyệt'],
        'Approved'  => ['class' => 'badge-approved',  'label' => 'Đã duyệt'],
        'Rejected'  => ['class' => 'badge-rejected',  'label' => 'Từ chối'],
        'Cancelled' => ['class' => 'badge-cancelled', 'label' => 'Đã hủy'],

        // Lịch khám (Appointments)
        'Confirmed' => ['class' => 'badge-confirmed', 'label' => 'Đã xác nhận'],
        'Completed' => ['class' => 'badge-completed', 'label' => 'Hoàn thành'],
        'NoShow'    => ['class' => 'badge-noshow',    'label' => 'Vắng mặt'],

        // Hồ sơ bệnh án
        'Draft'     => ['class' => 'badge-draft',     'label' => 'Bản nháp'],
        'Locked'    => ['class' => 'badge-locked',    'label' => 'Đã khóa'],

        // Khác
        'Active'    => ['class' => 'badge-confirmed', 'label' => 'Đã kê'],
        'active'    => ['class' => 'badge-approved',  'label' => 'Hoạt động'],
        'inactive'  => ['class' => 'badge-cancelled', 'label' => 'Tạm khóa'],
        'locked'    => ['class' => 'badge-rejected',  'label' => 'Đã khóa'],
        'Direct'    => ['class' => 'badge-direct',    'label' => 'Khám trực tiếp'],
        'Online'    => ['class' => 'badge-online',    'label' => 'Khám từ xa Telehealth'],
    ];

    $info = $map[$status] ?? ['class' => 'badge-default', 'label' => $status];
    return '<span class="status-badge ' . e($info['class']) . '">' . e($info['label']) . '</span>';
}

// Ghi nhật ký Audit Log
function audit_log(?int $userId, string $action, string $entityType, ?int $entityId = null, string $result = 'Success', array $details = []): void {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $json = !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;
        $st = db()->prepare("INSERT INTO audit_logs (user_id, action, entity_type, entity_id, result, ip_address, details) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $st->execute([$userId, $action, $entityType, $entityId, $result, $ip, $json]);
    } catch (Throwable) {
        // Không ngắt luồng người dùng nếu audit log ghi lỗi tạm thời
    }
}

// Gửi thông báo trong hệ thống + ghi nhận giả lập Email
function send_notification(int $userId, string $subject, string $message, ?int $appointmentId = null, string $channel = 'System'): void {
    try {
        $st = db()->prepare("INSERT INTO notifications (user_id, appointment_id, channel, status, is_read, subject, message, sent_at) VALUES (?, ?, 'System', 'Sent', 0, ?, ?, NOW())");
        $st->execute([$userId, $appointmentId, $subject, $message]);
        if (getenv('MAIL_ENABLED') === '1') {
            $st=db()->prepare("INSERT INTO notifications(user_id,appointment_id,channel,status,is_read,subject,message) VALUES (?,?,'Email','Pending',1,?,?)");
            $st->execute([$userId,$appointmentId,'ClinicCare — Thông báo mới','Bạn có thông báo mới trong tài khoản ClinicCare. Vui lòng đăng nhập để xem chi tiết.']);
        }
    } catch (Throwable $e) { error_log('Notification queue failed'); }
}

// Đếm thông báo chưa đọc của người dùng hiện tại
function unread_notifications_count(int $userId): int {
    try {
        $st = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0 AND channel='System'");
        $st->execute([$userId]);
        return (int)$st->fetchColumn();
    } catch (Throwable) {
        return 0;
    }
}

// Lấy cấu hình hệ thống
function get_setting(string $key, string $default = ''): string {
    try {
        $st = db()->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
        $st->execute([$key]);
        $val = $st->fetchColumn();
        return $val !== false ? (string)$val : $default;
    } catch (Throwable) {
        return $default;
    }
}
