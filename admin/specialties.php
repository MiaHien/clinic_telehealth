<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Admin');
$admin = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_specialty') {
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');

        if ($name === '') {
            flash('Tên chuyên khoa không được để trống.', 'error');
        } else {
            try {
                $st = db()->prepare("INSERT INTO specialties (name, description, is_active) VALUES (?, ?, 1)");
                $st->execute([$name, $desc]);
                $spId = (int)db()->lastInsertId();

                audit_log((int)$admin['id'], 'CREATE_SPECIALTY', 'Specialty', $spId, 'Success', ['name' => $name]);
                flash("Đã thêm chuyên khoa: $name.", "success");
                redirect('specialties.php');
            } catch (Throwable $e) {
                flash($e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage(), 'error');
            }
        }
    } elseif ($action === 'toggle_active') {
        $spId = (int)($_POST['specialty_id'] ?? 0);
        $cur = (int)($_POST['is_active'] ?? 1);
        $new = $cur === 1 ? 0 : 1;

        $st = db()->prepare("UPDATE specialties SET is_active = ? WHERE id = ?");
        $st->execute([$new, $spId]);

        audit_log((int)$admin['id'], 'TOGGLE_SPECIALTY', 'Specialty', $spId, 'Success', ['is_active' => $new]);
        flash("Đã cập nhật trạng thái chuyên khoa.", "success");
        redirect('specialties.php');
    }
}

$specialties = db()->query("
    SELECT s.*, 
           (SELECT COUNT(*) FROM doctors WHERE specialty_id = s.id AND is_active = 1) AS doctors_count
    FROM specialties s
    ORDER BY s.id ASC
")->fetchAll(PDO::FETCH_ASSOC);

admin_layout_start('Quản lý Chuyên khoa', 'specialties');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Quản lý Danh mục Chuyên khoa</h1>
        <p class="muted">Thiết lập các chuyên khoa lâm sàng, danh mục bác sĩ trực thuộc.</p>
    </div>
    <button type="button" class="btn" onclick="openAddSpecialtyModal()">✚ Thêm Chuyên khoa mới</button>
</div>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Tên chuyên khoa</th>
                    <th>Mô tả chuyên môn</th>
                    <th>Số bác sĩ phụ trách</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($specialties as $s): ?>
                    <tr style="<?= $s['is_active'] ? '' : 'opacity:0.6; background:#f8fafc;' ?>">
                        <td><b>#<?= $s['id'] ?></b></td>
                        <td><b><?= e($s['name']) ?></b></td>
                        <td><?= e($s['description'] ?: '—') ?></td>
                        <td><b><?= $s['doctors_count'] ?></b> bác sĩ</td>
                        <td>
                            <span class="status-badge <?= $s['is_active'] ? 'badge-approved' : 'badge-rejected' ?>">
                                <?= $s['is_active'] ? 'Hoạt động' : 'Tạm tắt' ?>
                            </span>
                        </td>
                        <td style="text-align:right;">
                            <form method="post" action="specialties.php" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="specialty_id" value="<?= $s['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= $s['is_active'] ?>">
                                <button type="submit" class="btn btn-sm <?= $s['is_active'] ? 'btn-light' : 'btn-success' ?>">
                                    <?= $s['is_active'] ? 'Tắt' : 'Bật' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL THÊM CHUYÊN KHOA -->
<div id="addSpecialtyModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Thêm Chuyên khoa mới</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closeAddSpecialtyModal()" style="padding:4px 8px;">✕</button>
        </div>
        <form method="post" action="specialties.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_specialty">

            <div class="modal-body">
                <label>
                    Tên chuyên khoa <span class="req">*</span>
                    <input name="name" placeholder="Ví dụ: Răng Hàm Mặt, Nhãn khoa..." required>
                </label>
                <label>
                    Mô tả chức năng & phạm vi điều trị
                    <textarea name="description" rows="3" placeholder="Mô tả phạm vi khám và chẩn đoán..."></textarea>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeAddSpecialtyModal()">Đóng</button>
                <button type="submit" class="btn">Thêm chuyên khoa</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddSpecialtyModal() { document.getElementById('addSpecialtyModal').classList.add('active'); }
function closeAddSpecialtyModal() { document.getElementById('addSpecialtyModal').classList.remove('active'); }
</script>

<?php admin_layout_end(); ?>
