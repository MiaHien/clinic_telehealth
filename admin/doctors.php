<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Admin');
$admin = current_user();

$specialties = db()->query("SELECT id, name FROM specialties WHERE is_active = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Xử lý thêm bác sĩ mới hoặc cập nhật
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_doctor') {
        $fullName   = trim($_POST['full_name'] ?? '');
        $email      = strtolower(trim($_POST['email'] ?? ''));
        $phone      = trim($_POST['phone'] ?? '');
        $password = bin2hex(random_bytes(32));
        $specialtyId = (int)($_POST['specialty_id'] ?? 0);
        $title      = trim($_POST['title'] ?? 'BS');
        $qual       = trim($_POST['qualification'] ?? '');
        $exp        = (int)($_POST['experience_years'] ?? 3);
        $fee        = (float)($_POST['consultation_fee'] ?? 200000);
        $bio        = trim($_POST['bio'] ?? '');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $specialtyId <= 0) {
            flash('Vui lòng điền họ tên, email hợp lệ và chọn chuyên khoa.', 'error');
        } else {
            try {
                db()->beginTransaction();

                // Tạo user
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stU = db()->prepare("INSERT INTO users (full_name, email, password_hash, role, status, phone,activation_pending,auth_provider) VALUES (?, ?, ?, 'Doctor', 'inactive', ?,1,'google')");
                $stU->execute([$fullName, $email, $hash, $phone]);
                $userId = (int)db()->lastInsertId();

                // Tạo doctor profile
                $stD = db()->prepare("
                    INSERT INTO doctors (user_id, specialty_id, title, qualification, experience_years, bio, consultation_fee, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $stD->execute([$userId, $specialtyId, $title, $qual, $exp, $bio, $fee]);
                $docId = (int)db()->lastInsertId();

                audit_log((int)$admin['id'], 'CREATE_DOCTOR', 'Doctor', $docId, 'Success', ['email' => $email]);
                db()->commit();

                require_once __DIR__.'/../includes/account_mail.php';
                try { account_link($userId,$email,'activate'); flash('Đã tạo tài khoản và gửi link kích hoạt.','success'); } catch(Throwable $e) { flash('Đã tạo tài khoản chưa kích hoạt. Kiểm tra SMTP rồi dùng Quên mật khẩu / gửi lại kích hoạt.','error'); }
                redirect('doctors.php');
            } catch (Throwable $e) {
                die($e->getMessage());
                if (db()->inTransaction()) db()->rollBack();
                flash($e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage(), 'error');
            }
        }
    } elseif ($action === 'toggle_status') {
        $docId = (int)($_POST['doctor_id'] ?? 0);
        $currentActive = (int)($_POST['is_active'] ?? 1);
        $newActive = $currentActive === 1 ? 0 : 1;

        $st = db()->prepare("UPDATE doctors SET is_active = ? WHERE id = ?");
        $st->execute([$newActive, $docId]);

        audit_log((int)$admin['id'], 'TOGGLE_DOCTOR_STATUS', 'Doctor', $docId, 'Success', ['is_active' => $newActive]);
        flash("Đã cập nhật trạng thái hoạt động của bác sĩ.", "success");
        redirect('doctors.php');
    }
}

// Danh sách bác sĩ
$doctors = db()->query("
    SELECT d.*, u.full_name, u.email, u.phone, u.status AS user_status, sp.name AS specialty_name,
           (SELECT COUNT(*) FROM doctor_schedules WHERE doctor_id = d.id AND status = 'Approved') AS approved_schedules_count,
           (SELECT COUNT(*) FROM appointments WHERE doctor_id = d.id) AS total_appointments
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    JOIN specialties sp ON sp.id = d.specialty_id
    ORDER BY d.is_active DESC, u.full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

admin_layout_start('Quản lý Bác sĩ', 'doctors');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Quản lý Danh sách Bác sĩ</h1>
        <p class="muted">Quản trị hồ sơ chuyên môn, học vị/chức danh, chuyên khoa và mức giá khám của từng bác sĩ.</p>
    </div>
    <button type="button" class="btn" onclick="openAddDoctorModal()">✚ Thêm Bác sĩ mới</button>
</div>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:60px;">Mã</th>
                    <th>Họ và tên bác sĩ</th>
                    <th>Học vị & Kinh nghiệm</th>
                    <th>Chuyên khoa</th>
                    <th>Liên hệ (Email, SĐT)</th>
                    <th>Giá khám</th>
                    <th>Lịch đã duyệt</th>
                    <th>Tổng ca khám</th>
                    <th>Trạng thái</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($doctors as $d): ?>
                    <tr style="<?= $d['is_active'] ? '' : 'opacity:0.6; background:#f8fafc;' ?>">
                        <td><b>#<?= $d['id'] ?></b></td>
                        <td>
                            <b><?= e($d['full_name']) ?></b>
                            <div class="muted small"><?= e($d['bio'] ?: 'Chưa cập nhật tiểu sử') ?></div>
                        </td>
                        <td>
                            <span class="pill" style="font-size:11px;"><?= e($d['title']) ?></span>
                            <div class="muted small"><?= e((string)$d['experience_years']) ?> năm kinh nghiệm</div>
                        </td>
                        <td><b><?= e($d['specialty_name']) ?></b></td>
                        <td>
                            <div><?= e($d['email']) ?></div>
                            <small class="muted"><?= e($d['phone'] ?: '—') ?></small>
                        </td>
                        <td>
                            <b style="color:var(--primary);"><?= format_currency($d['consultation_fee']) ?></b>
                        </td>
                        <td><?= $d['approved_schedules_count'] ?> lịch</td>
                        <td><?= $d['total_appointments'] ?> ca</td>
                        <td>
                            <span class="status-badge <?= $d['is_active'] ? 'badge-approved' : 'badge-rejected' ?>">
                                <?= $d['is_active'] ? 'Hoạt động' : 'Tạm dừng' ?>
                            </span>
                        </td>
                        <td style="text-align:right;">
                            <form method="post" action="doctors.php" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="doctor_id" value="<?= $d['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= $d['is_active'] ?>">
                                <button type="submit" class="btn btn-sm <?= $d['is_active'] ? 'btn-light' : 'btn-success' ?>">
                                    <?= $d['is_active'] ? 'Tạm khóa' : 'Kích hoạt' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL THÊM BÁC SĨ MỚI -->
<div id="addDoctorModal" class="modal-overlay">
    <div class="modal-box" style="max-width:600px;">
        <div class="modal-header">
            <h3>Thêm Bác sĩ mới vào hệ thống</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closeAddDoctorModal()" style="padding:4px 8px;">✕</button>
        </div>
        <form method="post" action="doctors.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_doctor">

            <div class="modal-body">
                <div class="two-cols">
                    <label>
                        Họ và tên bác sĩ <span class="req">*</span>
                        <input name="full_name" placeholder="Ví dụ: BS. Trần Hoàng Quân" required>
                    </label>
                    <label>
                        Học vị / Chức danh <span class="req">*</span>
                        <select name="title">
                            <option value="BS">BS (Bác sĩ)</option>
                            <option value="ThS.BS">ThS.BS (Thạc sĩ Bác sĩ)</option>
                            <option value="TS.BS">TS.BS (Tiến sĩ Bác sĩ)</option>
                            <option value="BSCKI">BSCKI (Chuyên khoa I)</option>
                            <option value="BSCKII">BSCKII (Chuyên khoa II)</option>
                            <option value="BSNT">BSNT (Bác sĩ Nội trú)</option>
                        </select>
                    </label>
                </div>

                <div class="two-cols">
                    <label>
                        Email đăng nhập <span class="req">*</span>
                        <input type="email" name="email" placeholder="doctor.new@clinic.local" required>
                    </label>
                    <label>
                        Số điện thoại
                        <input type="tel" name="phone" placeholder="0901234567" maxlength="10">
                    </label>
                </div>

                <div class="two-cols">
                    <label>
                        Chuyên khoa y tế <span class="req">*</span>
                        <select name="specialty_id" required>
                            <option value="">-- Chọn chuyên khoa --</option>
                            <?php foreach ($specialties as $sp): ?>
                                <option value="<?= $sp['id'] ?>"><?= e($sp['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        Số năm kinh nghiệm
                        <input type="number" name="experience_years" value="5" min="1" max="50">
                    </label>
                </div>

                <div class="two-cols">
                    <label>
                        Giá khám tư vấn (VNĐ) <span class="req">*</span>
                        <input type="number" name="consultation_fee" value="250000" step="10000" required>
                    </label>
                    <label>
                        Kích hoạt qua email
                    </label>
                </div>

                <label>
                    Bằng cấp / Trình độ chuyên môn
                    <input type="text" name="qualification" placeholder="Ví dụ: ĐH Y Dược TP.HCM - Chuyên khoa Tim mạch">
                </label>

                <label>
                    Tóm tắt tiểu sử nghề nghiệp
                    <textarea name="bio" rows="2" placeholder="Giới thiệu về kinh nghiệm, hướng điều trị chuyên sâu..."></textarea>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeAddDoctorModal()">Đóng</button>
                <button type="submit" class="btn">Lưu thông tin bác sĩ</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddDoctorModal() { document.getElementById('addDoctorModal').classList.add('active'); }
function closeAddDoctorModal() { document.getElementById('addDoctorModal').classList.remove('active'); }
</script>

<?php admin_layout_end(); ?>
