<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Admin');
$admin = current_user();

$q = trim($_GET['q'] ?? '');

// Khóa hoặc mở khóa tài khoản bệnh nhân
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $userId = (int)($_POST['user_id'] ?? 0);
    $curStatus = $_POST['status'] ?? 'active';
    $newStatus = $curStatus === 'active' ? 'locked' : 'active';

    $st = db()->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'Patient'");
    $st->execute([$newStatus, $userId]);

    audit_log((int)$admin['id'], 'TOGGLE_PATIENT_STATUS', 'User', $userId, 'Success', ['status' => $newStatus]);
    flash("Đã cập nhật trạng thái tài khoản bệnh nhân.", "success");
    redirect('patients.php');
}

$sql = "
    SELECT u.id AS user_id, u.full_name, u.email, u.phone AS user_phone, u.status, u.created_at,
           p.cccd, p.phone AS patient_phone, p.address, p.dob, p.gender, p.insurance_code,
           p.blood_type, p.medical_history, p.emergency_contact,
           (SELECT COUNT(*) FROM appointments WHERE patient_id = u.id) AS total_appointments
    FROM users u
    LEFT JOIN patients p ON p.user_id = u.id
    WHERE u.role = 'Patient'
";
$params = [];
if ($q !== '') {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR p.cccd LIKE ?)";
    $term = '%' . $q . '%';
    $params = [$term, $term, $term, $term];
}
$sql .= " ORDER BY u.id DESC";
$st = db()->prepare($sql);
$st->execute($params);
$patients = $st->fetchAll(PDO::FETCH_ASSOC);

admin_layout_start('Quản lý Bệnh nhân', 'patients');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Quản lý Hồ sơ Bệnh nhân</h1>
        <p class="muted">Quản lý tài khoản, định danh CCCD (12 số), tiền sử bệnh án và trạng thái truy cập.</p>
    </div>
</div>

<!-- TÌM KIẾM -->
<form method="get" action="patients.php" class="filter-bar">
    <div class="filter-group" style="flex:2;">
        <label>Tìm kiếm bệnh nhân (Tên, Email, SĐT, CCCD)</label>
        <input type="text" name="q" placeholder="Nhập tên, số điện thoại hoặc mã định danh CCCD..." value="<?= e($q) ?>">
    </div>
    <div style="display:flex; gap:8px;">
        <button type="submit" class="btn btn-light">Tìm kiếm</button>
        <?php if ($q !== ''): ?>
            <a href="patients.php" class="btn btn-light">Đặt lại</a>
        <?php endif; ?>
    </div>
</form>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">ID</th>
                    <th>Họ và tên bệnh nhân</th>
                    <th>Số CCCD (12 số)</th>
                    <th>Số điện thoại</th>
                    <th>Email</th>
                    <th>Ngày sinh & Giới tính</th>
                    <th>Nhóm máu</th>
                    <th>Số lần khám</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($patients): ?>
                    <?php foreach ($patients as $p): ?>
                        <tr>
                            <td><b>#<?= $p['user_id'] ?></b></td>
                            <td>
                                <b><?= e($p['full_name']) ?></b>
                                <?php if ($p['address']): ?>
                                    <div class="muted small"><?= e($p['address']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['cccd']): ?>
                                    <code style="background:#f1f5f9; padding:2px 6px; border-radius:4px;"><?= e($p['cccd']) ?></code>
                                <?php else: ?>
                                    <span class="muted small">Chưa cập nhật</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($p['user_phone'] ?: ($p['patient_phone'] ?: '—')) ?></td>
                            <td><?= e($p['email']) ?></td>
                            <td>
                                <?= format_date($p['dob']) ?>
                                <span class="muted small">(<?= e($p['gender'] ?: 'Khác') ?>)</span>
                            </td>
                            <td>
                                <span class="pill" style="font-size:11px;"><?= e($p['blood_type'] ?: '—') ?></span>
                            </td>
                            <td><b><?= $p['total_appointments'] ?></b> ca</td>
                            <td><?= status_badge($p['status']) ?></td>
                            <td style="text-align:right;">
                                <div style="display:flex; justify-content:flex-end; gap:6px;">
                                    <button type="button" class="btn btn-light btn-sm" onclick='viewPatient(<?= json_encode($p, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>)'>
                                        Xem hồ sơ
                                    </button>
                                    <form method="post" action="patients.php" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= $p['user_id'] ?>">
                                        <input type="hidden" name="status" value="<?= $p['status'] ?>">
                                        <button type="submit" class="btn btn-sm <?= $p['status'] === 'active' ? 'btn-danger' : 'btn-success' ?>">
                                            <?= $p['status'] === 'active' ? 'Khóa' : 'Mở' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10">
                            <div class="empty-state">
                                <p class="muted">Không tìm thấy bệnh nhân nào theo từ khóa tìm kiếm.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL XEM CHI TIẾT HỒ SƠ BỆNH NHÂN -->
<div id="patientModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Chi tiết hồ sơ y tế bệnh nhân</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closePatientModal()" style="padding:4px 8px;">✕</button>
        </div>
        <div class="modal-body" id="patientModalContent" style="font-size:13.5px; display:flex; flex-direction:column; gap:10px;">
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-light" onclick="closePatientModal()">Đóng</button>
        </div>
    </div>
</div>

<script>
function viewPatient(data) {
    let html = `
        <div><b>Họ và tên:</b> ${data.full_name} (#${data.user_id})</div>
        <div><b>Email:</b> ${data.email}</div>
        <div><b>Số điện thoại:</b> ${data.user_phone || data.patient_phone || 'Chưa cập nhật'}</div>
        <div><b>Số CCCD (12 số):</b> ${data.cccd || 'Chưa cập nhật'}</div>
        <div><b>Mã thẻ BHYT:</b> ${data.insurance_code || 'Chưa có'}</div>
        <div><b>Ngày sinh:</b> ${data.dob || '—'} (Giới tính: ${data.gender || 'Khác'})</div>
        <div><b>Nhóm máu:</b> ${data.blood_type || 'Chưa xác định'}</div>
        <div><b>Địa chỉ thường trú:</b> ${data.address || 'Chưa cập nhật'}</div>
        <div style="margin-top:6px; padding:10px; background:#fff0f0; border-radius:8px; border:1px solid #fee2e2;">
            <b>Tiền sử bệnh án & Dị ứng:</b><br>
            ${data.medical_history || 'Không có tiền sử dị ứng hoặc bệnh mãn tính ghi nhận.'}
        </div>
        <div style="margin-top:4px;"><b>Người liên hệ khẩn cấp:</b> ${data.emergency_contact || 'Chưa cập nhật'}</div>
    `;
    document.getElementById('patientModalContent').innerHTML = html;
    document.getElementById('patientModal').classList.add('active');
}
function closePatientModal() {
    document.getElementById('patientModal').classList.remove('active');
}
</script>

<?php admin_layout_end(); ?>
