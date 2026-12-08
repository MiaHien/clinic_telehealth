<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

require_login();
$u = current_user();


if ($u['role'] === 'Doctor') {
    redirect('doctor/profile.php');
} elseif ($u['role'] === 'Admin') {
    redirect('admin/index.php');
}

$error = '';
$success = '';

// Lấy thông tin bệnh nhân
$st = db()->prepare("
    SELECT u.full_name, u.email, u.phone, p.cccd, p.address, p.dob, p.gender,
           p.insurance_code, p.blood_type, p.medical_history, p.emergency_contact
    FROM users u
    LEFT JOIN patients p ON p.user_id = u.id
    WHERE u.id = ?
");
$st->execute([$u['id']]);
$patient = $st->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $fullName         = trim($_POST['full_name'] ?? '');
    $phone            = trim($_POST['phone'] ?? '');
    $cccd             = trim($_POST['cccd'] ?? '');
    $address          = trim($_POST['address'] ?? '');
    $dob              = $_POST['dob'] ?? null;
    $gender           = $_POST['gender'] ?? 'Khác';
    $insuranceCode    = trim($_POST['insurance_code'] ?? '');
    $bloodType        = trim($_POST['blood_type'] ?? '');
    $medicalHistory   = trim($_POST['medical_history'] ?? '');
    $emergencyContact = trim($_POST['emergency_contact'] ?? '');

    if ($fullName === '' || mb_strlen($fullName) < 3) {
        $error = 'Họ và tên bệnh nhân không được để trống.';
    } elseif (!validate_phone($phone)) {
        $error = 'Số điện thoại không đúng chuẩn 10 chữ số Việt Nam.';
    } elseif ($cccd !== '' && !validate_cccd($cccd)) {
        $error = 'Số CCCD không đúng chuẩn 12 chữ số Việt Nam.';
    } else {
        try {
            db()->beginTransaction();

            // Kiểm tra trùng CCCD nếu đổi
            if ($cccd !== '') {
                $stC = db()->prepare("SELECT id FROM patients WHERE cccd = ? AND user_id != ?");
                $stC->execute([$cccd, $u['id']]);
                if ($stC->fetch()) {
                    throw new RuntimeException('Số CCCD này đã được sử dụng bởi một tài khoản khác.');
                }
            }

            // Cập nhật users
            $stU = db()->prepare("UPDATE users SET full_name = ?, phone = ?, updated_at = NOW() WHERE id = ?");
            $stU->execute([$fullName, $phone, $u['id']]);

            // Cập nhật session full_name
            $_SESSION['user']['full_name'] = $fullName;
            $_SESSION['user']['phone'] = $phone;

            // Cập nhật hoặc chèn patients
            $stP = db()->prepare("
                INSERT INTO patients (user_id, cccd, phone, address, dob, gender, insurance_code, blood_type, medical_history, emergency_contact, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    cccd = VALUES(cccd),
                    phone = VALUES(phone),
                    address = VALUES(address),
                    dob = VALUES(dob),
                    gender = VALUES(gender),
                    insurance_code = VALUES(insurance_code),
                    blood_type = VALUES(blood_type),
                    medical_history = VALUES(medical_history),
                    emergency_contact = VALUES(emergency_contact),
                    updated_at = NOW()
            ");
            $stP->execute([
                $u['id'],
                $cccd !== '' ? $cccd : null,
                $phone,
                $address !== '' ? $address : null,
                $dob !== '' ? $dob : null,
                $gender,
                $insuranceCode !== '' ? $insuranceCode : null,
                $bloodType !== '' ? $bloodType : null,
                $medicalHistory !== '' ? $medicalHistory : null,
                $emergencyContact !== '' ? $emergencyContact : null
            ]);

            audit_log($u['id'], 'UPDATE_PROFILE', 'Patient', $u['id'], 'Success');
            db()->commit();

            flash('Cập nhật hồ sơ thông tin sức khỏe thành công!', 'success');
            redirect('profile.php');
        } catch (Throwable $e) {
            if (db()->inTransaction()) db()->rollBack();
            $error = $e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage();
        }
    }
}

page_header('Hồ sơ sức khỏe cá nhân');
?>

<div style="max-width:800px; margin:0 auto;">
    <div style="margin-bottom:24px;">
        <h1>Hồ sơ bệnh nhân</h1>
        <p class="muted">Quản lý định danh y tế (CCCD, SĐT) và tiền sử bệnh lý phục vụ cho việc chẩn đoán và khám bệnh.</p>
    </div>

    <?php if ($error): ?>
        <div class="alert error"><span>⚠️</span><div><?= e($error) ?></div></div>
    <?php endif; ?>

    <div class="card">
        <form method="post" action="profile.php">
            <?= csrf_field() ?>

            <div class="two-cols">
                <label>
                    Họ và tên bệnh nhân <span class="req">*</span>
                    <input name="full_name" value="<?= e($patient['full_name'] ?? '') ?>" required>
                </label>
                <label>
                    Email liên hệ (Tài khoản)
                    <input type="email" value="<?= e($patient['email'] ?? '') ?>" disabled style="background:#f1f5f9; cursor:not-allowed;">
                </label>
            </div>

            <div class="three-cols">
                <label>
                    Số điện thoại <span class="req">*</span>
                    <input type="tel" name="phone" value="<?= e($patient['phone'] ?? '') ?>" placeholder="0901234567" required maxlength="10">
                </label>
                <label>
                    Số CCCD (12 chữ số)
                    <input type="text" name="cccd" value="<?= e($patient['cccd'] ?? '') ?>" placeholder="079198001234" maxlength="12">
                </label>
                <label>
                    Mã thẻ BHYT (nếu có)
                    <input type="text" name="insurance_code" value="<?= e($patient['insurance_code'] ?? '') ?>" placeholder="DN479198001234">
                </label>
            </div>

            <div class="three-cols">
                <label>
                    Ngày tháng năm sinh
                    <input type="date" name="dob" value="<?= e($patient['dob'] ?? '') ?>">
                </label>
                <label>
                    Giới tính
                    <select name="gender">
                        <option value="Nam" <?= ($patient['gender'] ?? '') === 'Nam' ? 'selected' : '' ?>>Nam</option>
                        <option value="Nữ" <?= ($patient['gender'] ?? '') === 'Nữ' ? 'selected' : '' ?>>Nữ</option>
                        <option value="Khác" <?= ($patient['gender'] ?? '') === 'Khác' ? 'selected' : '' ?>>Khác</option>
                    </select>
                </label>
                <label>
                    Nhóm máu
                    <select name="blood_type">
                        <option value="">Chưa xác định</option>
                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bt): ?>
                            <option value="<?= $bt ?>" <?= ($patient['blood_type'] ?? '') === $bt ? 'selected' : '' ?>><?= $bt ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <label>
                Địa chỉ thường trú
                <input type="text" name="address" value="<?= e($patient['address'] ?? '') ?>" placeholder="Số nhà, tên đường, phường/xã, quận/huyện, tỉnh/thành phố">
            </label>

            <label>
                Tiền sử bệnh lý, dị ứng thuốc & ghi chú sức khỏe
                <textarea name="medical_history" rows="3" placeholder="Ví dụ: Tiền sử dị ứng thuốc kháng sinh Penicillin, bệnh viêm xoang mãn tính, hen suyễn..."><?= e($patient['medical_history'] ?? '') ?></textarea>
            </label>

            <label>
                Người liên hệ khẩn cấp
                <input type="text" name="emergency_contact" value="<?= e($patient['emergency_contact'] ?? '') ?>" placeholder="Họ tên người thân - Mối quan hệ - Số điện thoại (Ví dụ: Chồng: Nguyễn Văn B - 0909111222)">
            </label>

            <div style="display:flex; justify-content:flex-end; gap:12px; margin-top:8px;">
                <button type="submit" class="btn btn-lg">Lưu thông tin hồ sơ</button>
            </div>
        </form>
    </div>
</div>

<?php page_footer(); ?>
