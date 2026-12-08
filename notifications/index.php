<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();
$u = current_user();

// Xử lý đánh dấu đã đọc
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_all_read') {
        $st = db()->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND channel = 'System'");
        $st->execute([$u['id']]);
        flash('Đã đánh dấu tất cả thông báo là đã đọc.', 'success');
        redirect('index.php');
    } elseif ($action === 'mark_read') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        $st = db()->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $st->execute([$notifId, $u['id']]);
        flash('Đã đánh dấu thông báo là đã đọc.', 'success');
        redirect('index.php');
    }
}

$st = db()->prepare("
    SELECT * FROM notifications 
    WHERE user_id = ? AND channel = 'System' 
    ORDER BY is_read ASC, id DESC 
    LIMIT 100
");
$st->execute([$u['id']]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

if ($u['role'] === 'Admin') {
    admin_layout_start('Hộp thông báo hệ thống', 'dashboard');
} elseif ($u['role'] === 'Doctor') {
    doctor_layout_start('Hộp thông báo của tôi', 'dashboard');
} else {
    page_header('Thông báo của tôi');
}
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Hộp thông báo hệ thống</h1>
        <p class="muted">Nhận thông báo cập nhật về trạng thái duyệt lịch, xác nhận ca khám, kê đơn thuốc và nhắc giờ hẹn.</p>
    </div>

    <?php if ($rows): ?>
        <form method="post" action="index.php" style="display:inline;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-light btn-sm">✓ Đánh dấu tất cả đã đọc</button>
        </form>
    <?php endif; ?>
</div>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:40px;"></th>
                    <th style="width:160px;">Thời gian</th>
                    <th>Tiêu đề thông báo</th>
                    <th>Nội dung chi tiết</th>
                    <th>Kênh gửi</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows): ?>
                    <?php foreach ($rows as $r): ?>
                        <tr style="<?= !$r['is_read'] ? 'background:#f0f9ff; font-weight:500;' : '' ?>">
                            <td style="text-align:center;">
                                <?= !$r['is_read'] ? '<span style="color:var(--primary); font-size:16px;">●</span>' : '<span style="color:#cbd5e1;">○</span>' ?>
                            </td>
                            <td><small><?= format_datetime($r['created_at']) ?></small></td>
                            <td>
                                <b><?= e($r['subject']) ?></b>
                            </td>
                            <td>
                                <span><?= e($r['message']) ?></span>
                            </td>
                            <td>
                                <span class="pill" style="font-size:11px;"><?= e($r['channel']) ?></span>
                            </td>
                            <td style="text-align:right;">
                                <?php if (!$r['is_read']): ?>
                                    <form method="post" action="index.php" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="notification_id" value="<?= $r['id'] ?>">
                                        <button type="submit" class="btn btn-light btn-sm" style="font-size:11px; padding:3px 8px;">
                                            Đã đọc
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted small">Đã xem</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <div class="empty-state-icon">🔔</div>
                                <h3>Hộp thông báo trống</h3>
                                <p>Bạn chưa có thông báo nào từ hệ thống.</p>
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
