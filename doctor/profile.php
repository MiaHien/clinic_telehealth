<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Doctor');
$u = current_user();

$st = db()->prepare("
    SELECT d.*, u.full_name, u.email, u.phone, s.name AS specialty_name
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    JOIN specialties s ON s.id = d.specialty_id
    WHERE d.user_id = ?
");
$st->execute([$u['id']]);
$doctor = $st->fetch(PDO::FETCH_ASSOC);

if (!$doctor) {
    exit('Không tìm thấy thông tin hồ sơ bác sĩ.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $fullName  = trim($_POST['full_name'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $workEmail = strtolower(trim($_POST['work_email'] ?? ''));
    $title     = trim($_POST['title'] ?? 'BS');
    $qual      = trim($_POST['qualification'] ?? '');
    $exp       = (int)($_POST['experience_years'] ?? 3);
    $fee       = (float)$doctor['consultation_fee'];
    $bio       = trim($_POST['bio'] ?? '');

    if ($fullName === '' || !validate_phone($phone)) {
        $error = 'Vui lòng nhập họ tên và số điện thoại 10 số hợp lệ.';
    } else {
        try {
            db()->beginTransaction();

            $stU = db()->prepare("UPDATE users SET full_name = ?, phone = ?, updated_at = NOW() WHERE id = ?");
            $stU->execute([$fullName, $phone, $u['id']]);
            $_SESSION['user']['full_name'] = $fullName;

            $stD = db()->prepare("
                UPDATE doctors 
                SET title = ?, qualification = ?, experience_years = ?, consultation_fee = ?, bio = ?, work_email = ?
                WHERE id = ?
            ");
            $stD->execute([$title, $qual, $exp, $fee, $bio, $workEmail ?: null, $doctor['id']]);

            audit_log((int)$u['id'], 'UPDATE_DOCTOR_PROFILE', 'Doctor', (int)$doctor['id'], 'Success');
            db()->commit();

            flash('Cập nhật hồ sơ chuyên môn thành công!', 'success');
            redirect('profile.php');
        } catch (Throwable $e) {
            if (db()->inTransaction()) db()->rollBack();
            $error = $e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage();
        }
    }
}

doctor_layout_start('Hồ sơ Chuyên môn Bác sĩ', 'profile');
?>

<div style="max-width:800px; margin:0 auto;">
    <div style="margin-bottom:24px;">
        <h1>Hồ sơ nghề nghiệp</h1>
        <p class="muted">Thông tin này được hiển thị công khai trên danh bạ bác sĩ để bệnh nhân tìm kiếm và lựa chọn đặt lịch.</p>
    </div>

    <?php if ($error): ?>
        <div class="alert error"><span>⚠️</span><div><?= e($error) ?></div></div>
    <?php endif; ?>

    <div class="card">
        <form method="post" action="profile.php">
            <?= csrf_field() ?>

            <div class="two-cols">
                <label>
                    Họ và tên bác sĩ <span class="req">*</span>
                    <input name="full_name" value="<?= e($doctor['full_name']) ?>" required>
                </label>
                <label>
                    Học vị / Chức danh <span class="req">*</span>
                    <select name="title">
                        <?php foreach (['BS', 'ThS.BS', 'TS.BS', 'BSCKI', 'BSCKII', 'BSNT'] as $t): ?>
                            <option value="<?= $t ?>" <?= $doctor['title'] === $t ? 'selected' : '' ?>><?= $t ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="three-cols">
                <label>
                    Chuyên khoa phụ trách
                    <input value="<?= e($doctor['specialty_name']) ?>" disabled style="background:#f1f5f9; cursor:not-allowed;">
                </label>
                <label>
                    Số năm kinh nghiệm
                    <input type="number" name="experience_years" value="<?= e((string)$doctor['experience_years']) ?>" min="1" max="50">
                </label>
                <label>
                    Phí khám tư vấn cơ bản (VNĐ)
                    <input type="number" name="consultation_fee" value="<?= e((string)$doctor['consultation_fee']) ?>" step="10000" readonly>
                </label>
            </div>

            <div class="two-cols">
                <label>
                    Số điện thoại liên hệ <span class="req">*</span>
                    <input type="tel" name="phone" value="<?= e($doctor['phone'] ?? '') ?>" placeholder="0901234567" required maxlength="10">
                </label>
                <label>
                    Email công việc hiển thị
                    <input type="email" name="work_email" value="<?= e($doctor['work_email'] ?? '') ?>" placeholder="bacsi@cliniccare.vn">
                </label>
            </div>

            <label>
                Bằng cấp / Trình độ đào tạo
                <input name="qualification" value="<?= e($doctor['qualification'] ?? '') ?>" placeholder="Ví dụ: Đại học Y Dược TP.HCM - Thạc sĩ Tim mạch học">
            </label>

            <label>
                Giới thiệu bản thân & Hướng điều trị chuyên sâu
                <textarea name="bio" rows="4" placeholder="Giới thiệu quá trình công tác, phương châm khám chữa bệnh..."><?= e($doctor['bio'] ?? '') ?></textarea>
            </label>

            <div style="display:flex; justify-content:flex-end; gap:12px; margin-top:8px;">
                <button type="submit" class="btn btn-lg">Lưu hồ sơ chuyên môn</button>
            </div>
        </form>
    </div>
</div>

<?php doctor_layout_end(); ?>
