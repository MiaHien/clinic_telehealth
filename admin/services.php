<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Admin');
$admin = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_service') {
        $name     = trim($_POST['name'] ?? '');
        $code     = strtoupper(trim($_POST['code'] ?? ''));
        $price    = (float)($_POST['price'] ?? 0);
        $duration = (int)($_POST['duration_minutes'] ?? 30);
        $app      = $_POST['applicable_to'] ?? 'All';
        $desc     = trim($_POST['description'] ?? '');

        if ($name === '' || $code === '' || $price < 0) {
            flash('Vui lòng nhập tên, mã dịch vụ và đơn giá hợp lệ.', 'error');
        } else {
            try {
                $st = db()->prepare("
                    INSERT INTO services (name, code, description, price, duration_minutes, applicable_to, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, 1)
                ");
                $st->execute([$name, $code, $desc, $price, $duration, $app]);
                $srvId = (int)db()->lastInsertId();

                audit_log((int)$admin['id'], 'CREATE_SERVICE', 'Service', $srvId, 'Success', ['code' => $code, 'price' => $price]);
                flash("Đã thêm thành công dịch vụ y tế: $name.", "success");
                redirect('services.php');
            } catch (Throwable $e) {
                flash($e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage(), 'error');
            }
        }
    } elseif ($action === 'update_price') {
        $srvId = (int)($_POST['service_id'] ?? 0);
        $price = (float)($_POST['price'] ?? 0);

        $st = db()->prepare("UPDATE services SET price = ? WHERE id = ?");
        $st->execute([$price, $srvId]);

        audit_log((int)$admin['id'], 'UPDATE_SERVICE_PRICE', 'Service', $srvId, 'Success', ['new_price' => $price]);
        flash("Đã cập nhật bảng giá dịch vụ.", "success");
        redirect('services.php');
    } elseif ($action === 'toggle_active') {
        $srvId = (int)($_POST['service_id'] ?? 0);
        $cur = (int)($_POST['is_active'] ?? 1);
        $new = $cur === 1 ? 0 : 1;

        $st = db()->prepare("UPDATE services SET is_active = ? WHERE id = ?");
        $st->execute([$new, $srvId]);

        audit_log((int)$admin['id'], 'TOGGLE_SERVICE', 'Service', $srvId, 'Success', ['is_active' => $new]);
        flash("Đã cập nhật trạng thái hoạt động của dịch vụ.", "success");
        redirect('services.php');
    }
}

$services = db()->query("
    SELECT s.*, 
           (SELECT COUNT(*) FROM appointments WHERE service_id = s.id) AS usage_count
    FROM services s
    ORDER BY s.is_active DESC, s.price ASC
")->fetchAll(PDO::FETCH_ASSOC);

admin_layout_start('Quản lý Dịch vụ & Bảng giá', 'services');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Quản lý Dịch vụ & Bảng giá</h1>
        <p class="muted">Admin được thêm, chỉnh sửa đơn giá niêm yết, thời lượng và kích hoạt các gói khám y tế.</p>
    </div>
    <button type="button" class="btn" onclick="openAddServiceModal()">✚ Thêm Dịch vụ mới</button>
</div>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Tên dịch vụ</th>
                    <th>Mã định danh</th>
                    <th>Thời lượng</th>
                    <th>Áp dụng cho</th>
                    <th>Đơn giá niêm yết</th>
                    <th>Lượt sử dụng</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Hành động</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($services as $srv): ?>
                    <tr style="<?= $srv['is_active'] ? '' : 'opacity:0.6; background:#f8fafc;' ?>">
                        <td><b>#<?= $srv['id'] ?></b></td>
                        <td>
                            <b><?= e($srv['name']) ?></b>
                            <div class="muted small"><?= e($srv['description'] ?: 'Khám theo quy chuẩn phòng khám') ?></div>
                        </td>
                        <td><code><?= e($srv['code']) ?></code></td>
                        <td><?= e((string)$srv['duration_minutes']) ?> phút</td>
                        <td><?= status_badge($srv['applicable_to'] === 'All' ? 'Direct' : $srv['applicable_to']) ?></td>
                        <td>
                            <b style="color:var(--primary); font-size:15px;"><?= format_currency($srv['price']) ?></b>
                        </td>
                        <td><b><?= $srv['usage_count'] ?></b> ca</td>
                        <td>
                            <span class="status-badge <?= $srv['is_active'] ? 'badge-approved' : 'badge-rejected' ?>">
                                <?= $srv['is_active'] ? 'Kích hoạt' : 'Tạm tắt' ?>
                            </span>
                        </td>
                        <td style="text-align:right;">
                            <div style="display:flex; justify-content:flex-end; gap:6px;">
                                <button type="button" class="btn btn-light btn-sm" onclick="openEditPriceModal(<?= $srv['id'] ?>, '<?= e($srv['name']) ?>', <?= $srv['price'] ?>)">
                                    Sửa giá
                                </button>
                                <form method="post" action="services.php" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="service_id" value="<?= $srv['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= $srv['is_active'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $srv['is_active'] ? 'btn-light' : 'btn-success' ?>">
                                        <?= $srv['is_active'] ? 'Tắt' : 'Bật' ?>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL THÊM DỊCH VỤ -->
<div id="addServiceModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Thêm Dịch vụ y tế mới</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closeAddServiceModal()" style="padding:4px 8px;">✕</button>
        </div>
        <form method="post" action="services.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_service">

            <div class="modal-body">
                <label>
                    Tên dịch vụ khám <span class="req">*</span>
                    <input name="name" placeholder="Ví dụ: Khám Tai Mũi Họng chuyên sâu" required>
                </label>

                <div class="two-cols">
                    <label>
                        Mã dịch vụ (duy nhất) <span class="req">*</span>
                        <input name="code" placeholder="SRV_ENT_01" required>
                    </label>
                    <label>
                        Đơn giá niêm yết (VNĐ) <span class="req">*</span>
                        <input type="number" name="price" value="200000" step="10000" required>
                    </label>
                </div>

                <div class="two-cols">
                    <label>
                        Thời lượng mỗi ca (phút)
                        <input type="number" name="duration_minutes" value="30" min="15" max="120" step="5">
                    </label>
                    <label>
                        Áp dụng cho hình thức
                        <select name="applicable_to">
                            <option value="All">Tất cả (Trực tiếp & Telehealth)</option>
                            <option value="Direct">Chỉ Khám trực tiếp</option>
                            <option value="Online">Chỉ Khám Telehealth từ xa</option>
                        </select>
                    </label>
                </div>

                <label>
                    Mô tả phạm vi khám
                    <textarea name="description" rows="2" placeholder="Ghi chú nội dung thăm khám, chỉ định kèm theo..."></textarea>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeAddServiceModal()">Đóng</button>
                <button type="submit" class="btn">Thêm dịch vụ</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL SỬA ĐƠN GIÁ -->
<div id="editPriceModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Điều chỉnh đơn giá dịch vụ</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closeEditPriceModal()" style="padding:4px 8px;">✕</button>
        </div>
        <form method="post" action="services.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_price">
            <input type="hidden" name="service_id" id="edit_srv_id" value="0">

            <div class="modal-body">
                <p id="edit_srv_title" style="font-weight:600; margin-bottom:12px;"></p>
                <label>
                    Đơn giá mới (VNĐ) <span class="req">*</span>
                    <input type="number" name="price" id="edit_srv_price" step="10000" required>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeEditPriceModal()">Đóng</button>
                <button type="submit" class="btn">Cập nhật giá</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddServiceModal() { document.getElementById('addServiceModal').classList.add('active'); }
function closeAddServiceModal() { document.getElementById('addServiceModal').classList.remove('active'); }
function openEditPriceModal(id, name, price) {
    document.getElementById('edit_srv_id').value = id;
    document.getElementById('edit_srv_title').textContent = 'Dịch vụ: ' + name;
    document.getElementById('edit_srv_price').value = price;
    document.getElementById('editPriceModal').classList.add('active');
}
function closeEditPriceModal() { document.getElementById('editPriceModal').classList.remove('active'); }
</script>

<?php admin_layout_end(); ?>
