<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_role('Admin');
$admin = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $settings = [
        'clinic_name'                  => trim($_POST['clinic_name'] ?? 'Hệ thống Y tế ClinicCare'),
        'clinic_hotline'               => trim($_POST['clinic_hotline'] ?? '1900 6868'),
        'clinic_address'               => trim($_POST['clinic_address'] ?? ''),
        'require_appointment_approval' => isset($_POST['require_appointment_approval']) ? '1' : '0',
        'require_schedule_approval'    => isset($_POST['require_schedule_approval']) ? '1' : '0',
        'email_simulation_mode'        => isset($_POST['email_simulation_mode']) ? '1' : '0',
    ];

    $st = db()->prepare("
        INSERT INTO system_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");

    foreach ($settings as $k => $v) {
        $st->execute([$k, $v]);
    }

    audit_log((int)$admin['id'], 'UPDATE_SETTINGS', 'SystemSettings', null, 'Success');
    flash("Cập nhật cấu hình hệ thống thành công!", "success");
    redirect('settings.php');
}

// Lấy cấu hình hiện tại
$rows = db()->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);

admin_layout_start('Cấu hình Phòng khám', 'settings');
?>

<div style="max-width:760px;">
    <div style="margin-bottom:24px;">
        <h1>Cấu hình Vận hành Phòng khám</h1>
        <p class="muted">Thiết lập quy chế duyệt lịch làm việc, duyệt lịch khám bệnh và thông tin chung.</p>
    </div>

    <div class="card">
        <form method="post" action="settings.php">
            <?= csrf_field() ?>

            <label>
                Tên phòng khám / Bệnh viện
                <input name="clinic_name" value="<?= e($rows['clinic_name'] ?? 'Hệ thống Y tế ClinicCare') ?>" required>
            </label>

            <div class="two-cols">
                <label>
                    Hotline hỗ trợ khách hàng
                    <input name="clinic_hotline" value="<?= e($rows['clinic_hotline'] ?? '1900 6868') ?>" required>
                </label>
                <label>
                    Địa chỉ cơ sở chính
                    <input name="clinic_address" value="<?= e($rows['clinic_address'] ?? 'Số 123 Đường Sức Khỏe, Quận 10, TP.HCM') ?>">
                </label>
            </div>

            <div style="border-top:1px solid var(--line); padding-top:18px; margin-top:8px;">
                <b style="color:var(--dark); display:block; margin-bottom:12px; font-size:15px;">Quy chế kiểm duyệt nghiệp vụ (RBAC Policies):</b>

                <div style="display:flex; flex-direction:column; gap:14px;">
                    <label style="display:flex; align-items:flex-start; gap:12px; cursor:pointer;">
                        <input type="checkbox" name="require_schedule_approval" value="1" <?= ($rows['require_schedule_approval'] ?? '1') === '1' ? 'checked' : '' ?> style="width:20px; height:20px; margin-top:2px;">
                        <div>
                            <b>Bắt buộc Admin phê duyệt Lịch làm việc của Bác sĩ</b>
                            <p class="muted small" style="margin-top:2px;">Khi bật: Lịch làm việc và ca tăng ca của bác sĩ sẽ ở trạng thái Chờ duyệt (Pending) và chỉ công khai mở slot sau khi Admin chấp thuận.</p>
                        </div>
                    </label>

                    <label style="display:flex; align-items:flex-start; gap:12px; cursor:pointer;">
                        <input type="checkbox" name="require_appointment_approval" value="1" <?= ($rows['require_appointment_approval'] ?? '1') === '1' ? 'checked' : '' ?> style="width:20px; height:20px; margin-top:2px;">
                        <div>
                            <b>Bắt buộc Admin phê duyệt Yêu cầu đặt khám của Bệnh nhân</b>
                            <p class="muted small" style="margin-top:2px;">Khi bật: Lịch đặt khám của bệnh nhân có trạng thái ban đầu là Chờ duyệt (Pending) trước khi được Admin xác nhận.</p>
                        </div>
                    </label>

                    <label style="display:flex; align-items:flex-start; gap:12px; cursor:pointer;">
                        <input type="checkbox" name="email_simulation_mode" value="1" <?= ($rows['email_simulation_mode'] ?? '1') === '1' ? 'checked' : '' ?> style="width:20px; height:20px; margin-top:2px;">
                        <div>
                            <b>Bật Chế độ giả lập gửi Email thông báo (Simulation Mode)</b>
                            <p class="muted small" style="margin-top:2px;">Lưu các email gửi đi vào bảng thông báo notifications để kiểm thử trong môi trường local mà không cần cấu hình SMTP thật.</p>
                        </div>
                    </label>
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end; margin-top:16px;">
                <button type="submit" class="btn btn-lg">Lưu cấu hình hệ thống</button>
            </div>
        </form>
    </div>
</div>

<?php admin_layout_end(); ?>
