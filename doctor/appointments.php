<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Doctor');
$u = current_user();

$stDoc = db()->prepare("SELECT id FROM doctors WHERE user_id = ?");
$stDoc->execute([$u['id']]);
$docId = (int)$stDoc->fetchColumn();

$statusFilter = trim($_GET['status'] ?? 'all');
$dateFilter = trim($_GET['date'] ?? '');
$q = trim($_GET['q'] ?? '');

$sql = "
    SELECT a.*, s.start_at, s.end_at,
           u_pat.full_name AS patient_name, u_pat.phone AS patient_phone,
           p.cccd AS patient_cccd, p.medical_history, p.blood_type,
           srv.name AS service_name, t.room_code
    FROM appointments a
    JOIN appointment_slots s ON s.id = a.slot_id
    JOIN users u_pat ON u_pat.id = a.patient_id
    LEFT JOIN patients p ON p.user_id = u_pat.id
    LEFT JOIN services srv ON srv.id = a.service_id
    LEFT JOIN telehealth_sessions t ON t.appointment_id = a.id
    WHERE a.doctor_id = ?
";
$params = [$docId];

if ($statusFilter !== 'all') {
    $sql .= " AND a.status = ?";
    $params[] = $statusFilter;
}
if ($dateFilter !== '') {
    $sql .= " AND DATE(s.start_at) = ?";
    $params[] = $dateFilter;
}
if ($q !== '') {
    $sql .= " AND (u_pat.full_name LIKE ? OR u_pat.phone LIKE ? OR p.cccd LIKE ?)";
    $term = '%' . $q . '%';
    $params[] = $term; $params[] = $term; $params[] = $term;
}

$sql .= " ORDER BY CASE WHEN s.start_at >= NOW() THEN 0 ELSE 1 END, CASE WHEN s.start_at >= NOW() THEN s.start_at END ASC, s.start_at DESC";
$st = db()->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

doctor_layout_start('Lịch khám bệnh nhân', 'appointments');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Danh sách Lịch khám bệnh nhân</h1>
        <p class="muted">Theo dõi danh sách bệnh nhân đã đăng ký, hồ sơ tiền sử và thực hiện thăm khám lâm sàng.</p>
    </div>
</div>

<!-- BỘ LỌC -->
<form method="get" action="appointments.php" class="filter-bar">
    <div class="filter-group">
        <label>Trạng thái</label>
        <select name="status" onchange="this.form.submit()">
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Tất cả trạng thái</option>
            <option value="Confirmed" <?= $statusFilter === 'Confirmed' ? 'selected' : '' ?>>✓ Đã xác nhận (Cần khám)</option>
            <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>⏳ Chờ Admin duyệt</option>
            <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>🎉 Đã hoàn thành</option>
            <option value="Cancelled" <?= $statusFilter === 'Cancelled' ? 'selected' : '' ?>>Đã hủy</option>
        </select>
    </div>

    <div class="filter-group">
        <label>Ngày khám</label>
        <input type="date" name="date" value="<?= e($dateFilter) ?>" onchange="this.form.submit()">
    </div>

    <div class="filter-group" style="flex:2;">
        <label>Tìm bệnh nhân (Tên, SĐT, CCCD)</label>
        <input type="text" name="q" placeholder="Nhập tên bệnh nhân, số điện thoại..." value="<?= e($q) ?>">
    </div>

    <div style="display:flex; gap:8px;">
        <button type="submit" class="btn btn-light">Lọc</button>
        <?php if ($statusFilter !== 'all' || $dateFilter !== '' || $q !== ''): ?>
            <a href="appointments.php" class="btn btn-light">Đặt lại</a>
        <?php endif; ?>
    </div>
</form>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Bệnh nhân</th>
                    <th>Số điện thoại & CCCD</th>
                    <th>Ngày giờ khám</th>
                    <th>Gói dịch vụ</th>
                    <th>Hình thức</th>
                    <th>Trạng thái</th>
                    <th>Lý do / Triệu chứng</th>
                    <th style="text-align:right;">Hành động khám</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows): ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><b>#<?= $r['id'] ?></b></td>
                            <td>
                                <b><?= e($r['patient_name']) ?></b>
                                <?php if ($r['blood_type']): ?>
                                    <span class="pill" style="font-size:10px;"><?= e($r['blood_type']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($r['patient_phone'] ?: '—') ?></div>
                                <?php if ($r['patient_cccd']): ?>
                                    <small class="muted">CCCD: <?= e($r['patient_cccd']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <b><?= format_date($r['start_at']) ?></b>
                                <div class="muted small"><?= format_time($r['start_at']) ?> – <?= format_time($r['end_at']) ?></div>
                            </td>
                            <td><?= e($r['service_name'] ?: 'Khám chuyên khoa') ?></td>
                            <td><?= status_badge($r['appointment_type']) ?></td>
                            <td><?= status_badge($r['status']) ?></td>
                            <td>
                                <div><?= e($r['reason'] ?: 'Khám định kỳ') ?></div>
                                <?php if ($r['medical_history']): ?>
                                    <small style="color:var(--danger); display:block;">⚠️ Tiền sử: <?= e($r['medical_history']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:flex; justify-content:flex-end; gap:6px;">
                                    <?php if ($r['appointment_type'] === 'Online' && in_array($r['status'], ['Confirmed'])): ?>
                                        <a href="../telehealth/room.php?code=<?= urlencode($r['room_code'] ?? '') ?>" class="btn btn-sm" style="background:var(--accent); border-color:var(--accent);">
                                            📹 Mở phòng
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($r['status']==='Confirmed' && date('Y-m-d',strtotime($r['start_at']))===date('Y-m-d')): ?>
                                        <a href="examine.php?appointment_id=<?= $r['id'] ?>" class="btn btn-sm">
                                            🩺 Bắt đầu khám
                                        </a>
                                    <?php elseif ($r['status'] === 'Completed'): ?>
                                        <a href="../medical-records/detail.php?appointment_id=<?= (int)$r['id'] ?>" class="btn btn-light btn-sm">
                                            Đã khám · Xem bệnh án
                                        </a>
                                    <?php else: ?>
                                        <span class="muted small"><?= $r['status']==='Confirmed'?(date('Y-m-d',strtotime($r['start_at']))>date('Y-m-d')?'Chưa đến ngày':'Quá ngày'):($r['status']==='Pending'?'Chờ xác nhận':(in_array($r['status'],['Cancelled','Rejected'])?'Đã hủy / từ chối':'Đã đóng')) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <p class="muted">Không có bệnh nhân nào trong danh sách theo bộ lọc.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php doctor_layout_end(); ?>
