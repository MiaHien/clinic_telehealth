<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Admin');

$actionFilter = trim($_GET['action'] ?? '');
$q = trim($_GET['q'] ?? '');

$sql = "
    SELECT l.*, u.full_name, u.email, u.role
    FROM audit_logs l
    LEFT JOIN users u ON u.id = l.user_id
    WHERE 1=1
";
$params = [];
foreach(['from'=>'>=','to'=>'<='] as $key=>$op){$v=$_GET[$key]??'';if(is_string($v)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)){ $sql.=' AND DATE(l.created_at) '.$op.' ?';$params[]=$v; }}
$result=$_GET['result']??'';if(in_array($result,['Success','Failed'],true)){$sql.=' AND l.result=?';$params[]=$result;}

if ($actionFilter !== '') {
    $sql .= " AND l.action = ?";
    $params[] = $actionFilter;
}
if ($q !== '') {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR l.action LIKE ? OR l.entity_type LIKE ?)";
    $term = '%' . $q . '%';
    $params[] = $term; $params[] = $term; $params[] = $term; $params[] = $term;
}

$sql .= " ORDER BY l.created_at DESC, l.id DESC";
$st = db()->prepare($sql);
$st->execute($params);
$logs = $st->fetchAll(PDO::FETCH_ASSOC);

// Danh sách các action độc nhất
$actions = db()->query("SELECT DISTINCT action FROM audit_logs ORDER BY action ASC")->fetchAll(PDO::FETCH_COLUMN);

admin_layout_start('Nhật ký hệ thống (Audit Log)', 'audit');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Nhật ký Truy vết Hệ thống (Audit Log)</h1>
        <p class="muted">Ghi nhận minh bạch mọi hành vi quan trọng (duyệt lịch, đăng nhập, đặt khám, tạo bệnh án). Nhật ký chỉ đọc, không cho phép sửa/xóa từ giao diện.</p>
    </div>
</div>

<form method="get" action="audit.php" class="filter-bar"><label>Từ ngày<input type="date" name="from" value="<?=e($_GET['from']??'')?>" onchange="this.form.submit()"></label><label>Đến ngày<input type="date" name="to" value="<?=e($_GET['to']??'')?>" onchange="this.form.submit()"></label><label>Kết quả<select name="result" onchange="this.form.submit()"><option value="">Tất cả</option><option value="Success" <?=$result==='Success'?'selected':''?>>Thành công</option><option value="Failed" <?=$result==='Failed'?'selected':''?>>Thất bại</option></select></label>
    <div class="filter-group">
        <label>Lọc theo hành động</label>
        <select name="action" onchange="this.form.submit()">
            <option value="">Tất cả hành động</option>
            <?php foreach ($actions as $act): ?>
                <option value="<?= e($act) ?>" <?= $actionFilter === $act ? 'selected' : '' ?>><?= e($act) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="filter-group" style="flex:2;">
        <label>Tìm kiếm (Người thực hiện, Email, Đối tượng)</label>
        <input type="text" name="q" placeholder="Nhập tên người thực hiện, đối tượng..." value="<?= e($q) ?>">
    </div>

    <div style="display:flex; gap:8px;">
        <button type="submit" class="btn btn-light">Lọc</button>
        <?php if ($actionFilter !== '' || $q !== ''): ?>
            <a href="audit.php" class="btn btn-light">Đặt lại</a>
        <?php endif; ?>
    </div>
</form>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:70px;">ID</th>
                    <th>Thời gian</th>
                    <th>Người thực hiện</th>
                    <th>Vai trò</th>
                    <th>Hành động (Action)</th>
                    <th>Đối tượng liên quan</th>
                    <th>Địa chỉ IP</th>
                    <th>Chi tiết bổ sung (Payload)</th>
                    <th>Kết quả</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($logs): ?>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td><b>#<?= $l['id'] ?></b></td>
                            <td><small><?= format_datetime($l['created_at']) ?></small></td>
                            <td>
                                <b><?= e($l['full_name'] ?? 'Hệ thống (System)') ?></b>
                                <?php if ($l['email']): ?>
                                    <div class="muted small"><?= e($l['email']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="pill" style="font-size:11px;"><?= e($l['role'] ?: 'System') ?></span>
                            </td>
                            <td>
                                <code><?= e($l['action']) ?></code>
                            </td>
                            <td>
                                <b><?= e($l['entity_type']) ?></b>
                                <?php if ($l['entity_id']): ?>
                                    #<?= e((string)$l['entity_id']) ?>
                                <?php endif; ?>
                            </td>
                            <td><small class="muted"><?= e($l['ip_address'] ?? '127.0.0.1') ?></small></td>
                            <td>
                                <?php if ($l['details']): ?>
                                    <pre style="margin:0; font-size:11px; max-width:280px; overflow:auto; background:#f8fafc; padding:4px 8px; border-radius:6px;"><?= e($l['details']) ?></pre>
                                <?php else: ?>
                                    <span class="muted small">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge <?= $l['result'] === 'Success' ? 'badge-approved' : 'badge-rejected' ?>">
                                    <?= e($l['result']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <p class="muted">Không có bản ghi nhật ký nào theo điều kiện lọc.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php admin_layout_end(); ?>
