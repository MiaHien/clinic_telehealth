<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/services/AppointmentService.php';

require_login();
$u = current_user();

// Điều hướng theo vai trò (RBAC)
if ($u['role'] === 'Doctor') {
    redirect('doctor/appointments.php');
} elseif ($u['role'] === 'Admin') {
    redirect('admin/appointments.php');
}

$statusFilter = trim($_GET['status'] ?? 'all');
$service = new AppointmentService(db());

// Xử lý yêu cầu hủy lịch từ bệnh nhân
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel') {
    verify_csrf();
    $apId = (int)($_POST['appointment_id'] ?? 0);
    $reason = trim($_POST['cancel_reason'] ?? 'Bệnh nhân bận công việc đột xuất');

    // Kiểm tra quyền sở hữu lịch hẹn
    $stCheck = db()->prepare("SELECT patient_id, status FROM appointments WHERE id = ?");
    $stCheck->execute([$apId]);
    $row = $stCheck->fetch(PDO::FETCH_ASSOC);

    if ($row && (int)$row['patient_id'] === (int)$u['id']) {
        try {
            $service->cancel($apId, (int)$u['id'], $reason);
            flash("Đã hủy thành công lịch hẹn #$apId. Khung giờ đã được hoàn trả lại hệ thống.", "success");
            redirect('appointments.php');
        } catch (Throwable $e) {
            flash($e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage(), 'error');
        }
    } else {
        flash("Bạn không có quyền thao tác trên lịch hẹn này.", 'error');
    }
}

// Lấy danh sách lịch hẹn của bệnh nhân
$sql = "
    SELECT a.id, a.appointment_type, a.price, a.status, a.reason, a.rejection_reason, a.cancellation_reason,
           s.start_at, s.end_at, u.full_name AS doctor_name, d.title AS doctor_title,
           sp.name AS specialty_name, srv.name AS service_name,
           t.room_code, t.status AS tele_status, (SELECT p.id FROM prescriptions p JOIN medical_records mr ON mr.id=p.medical_record_id WHERE mr.appointment_id=a.id AND mr.patient_id=a.patient_id AND p.patient_id=a.patient_id AND mr.status IN ('Completed','Locked') AND p.status<>'Cancelled' ORDER BY p.id DESC LIMIT 1) AS prescription_id
    FROM appointments a
    JOIN appointment_slots s ON s.id = a.slot_id
    JOIN doctors d ON d.id = a.doctor_id
    JOIN users u ON u.id = d.user_id
    JOIN specialties sp ON sp.id = d.specialty_id
    LEFT JOIN services srv ON srv.id = a.service_id
    LEFT JOIN telehealth_sessions t ON t.appointment_id = a.id
    WHERE a.patient_id = ?
";
$params = [$u['id']];

if ($statusFilter !== 'all' && in_array($statusFilter, ['Pending', 'Confirmed', 'Completed', 'Cancelled', 'Rejected'], true)) {
    $sql .= " AND a.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY CASE WHEN s.start_at >= NOW() THEN 0 ELSE 1 END, CASE WHEN s.start_at >= NOW() THEN s.start_at END ASC, s.start_at DESC";
$st = db()->prepare($sql);
$st->execute($params);
$appointments = $st->fetchAll(PDO::FETCH_ASSOC);

page_header('Lịch hẹn của tôi', 'appointments');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Lịch hẹn khám của tôi</h1>
        <p class="muted">Theo dõi trạng thái xác nhận, lịch trực tuyến Telehealth và lịch sử khám bệnh.</p>
    </div>
    <a href="doctors.php" class="btn">✚ Đặt lịch khám mới</a>
</div>

<!-- BỘ LỌC TRẠNG THÁI -->
<div style="display:flex; gap:8px; margin-bottom:16px; overflow-x:auto; padding-bottom:4px;">
    <a href="appointments.php?status=all" class="btn btn-sm <?= $statusFilter === 'all' ? '' : 'btn-light' ?>">Tất cả lịch</a>
    <a href="appointments.php?status=Pending" class="btn btn-sm <?= $statusFilter === 'Pending' ? '' : 'btn-light' ?>">⏳ Chờ duyệt</a>
    <a href="appointments.php?status=Confirmed" class="btn btn-sm <?= $statusFilter === 'Confirmed' ? '' : 'btn-light' ?>">✓ Đã xác nhận</a>
    <a href="appointments.php?status=Completed" class="btn btn-sm <?= $statusFilter === 'Completed' ? '' : 'btn-light' ?>">🎉 Đã hoàn thành</a>
    <a href="appointments.php?status=Cancelled" class="btn btn-sm <?= $statusFilter === 'Cancelled' ? '' : 'btn-light' ?>">Đã hủy</a>
    <a href="appointments.php?status=Rejected" class="btn btn-sm <?= $statusFilter === 'Rejected' ? '' : 'btn-light' ?>">Bị từ chối</a>
</div>

<div class="card" style="padding:0; overflow:hidden;">
    <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
        <table>
            <thead>
                <tr>
                    <th style="width:70px;">Mã</th>
                    <th>Bác sĩ & Chuyên khoa</th>
                    <th>Thời gian khám</th>
                    <th>Dịch vụ & Hình thức</th>
                    <th>Chi phí</th>
                    <th>Trạng thái</th>
                    <th>Lý do / Ghi chú</th>
                    <th style="text-align:right;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($appointments): ?>
                    <?php foreach ($appointments as $ap): ?>
                        <tr>
                            <td><b>#<?= $ap['id'] ?></b></td>
                            <td>
                                <b><?= e($ap['doctor_title']) ?> <?= e($ap['doctor_name']) ?></b>
                                <div class="muted small"><?= e($ap['specialty_name']) ?></div>
                            </td>
                            <td>
                                <b style="color:var(--dark);"><?= format_date($ap['start_at']) ?></b>
                                <div class="muted small"><?= format_time($ap['start_at']) ?> – <?= format_time($ap['end_at']) ?></div>
                            </td>
                            <td>
                                <div><?= e($ap['service_name'] ?: 'Khám chuyên khoa') ?></div>
                                <div style="margin-top:4px;"><?= status_badge($ap['appointment_type']) ?></div>
                            </td>
                            <td>
                                <b><?= format_currency($ap['price']) ?></b>
                            </td>
                            <td>
                                <?= status_badge($ap['status']) ?>
                                <?php if ($ap['status'] === 'Rejected' && $ap['rejection_reason']): ?>
                                    <div class="muted small" style="color:var(--danger); margin-top:4px;">
                                        Lý do: <?= e($ap['rejection_reason']) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($ap['status'] === 'Cancelled' && $ap['cancellation_reason']): ?>
                                    <div class="muted small" style="margin-top:4px;">
                                        Lý do: <?= e($ap['cancellation_reason']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="small"><?= e($ap['reason'] ?: '—') ?></span>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:flex; justify-content:flex-end; gap:6px; flex-wrap:wrap;">
                                    <?php if ($ap['appointment_type'] === 'Online' && in_array($ap['status'], ['Confirmed'])): ?>
                                        <a href="telehealth/room.php?code=<?= urlencode($ap['room_code'] ?? '') ?>" class="btn btn-sm" style="background:var(--accent); border-color:var(--accent);">
                                            📹 Vào phòng khám
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($ap['status'] === 'Completed'): ?>
                                        <a href="medical-records/detail.php?appointment_id=<?= (int)$ap['id'] ?>" class="btn btn-light btn-sm" title="Xem kết quả khám">
                                            📋 Bệnh án
                                        </a>
                                        <?php if ($ap['prescription_id']): ?><a href="prescriptions/detail.php?id=<?= (int)$ap['prescription_id'] ?>" class="btn btn-light btn-sm" title="Xem đơn thuốc">
                                            💊 Đơn thuốc
                                        </a><?php endif; ?>
                                    <?php endif; ?>

                                    <?php if (in_array($ap['status'], ['Pending', 'Confirmed'], true)): ?>
                                        <button type="button" class="btn btn-danger btn-sm" onclick="openCancelModal(<?= $ap['id'] ?>, '<?= e($ap['doctor_name']) ?>', '<?= format_datetime($ap['start_at']) ?>')">
                                            Hủy lịch
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <div class="empty-state-icon">📋</div>
                                <h3>Không có lịch hẹn nào phù hợp</h3>
                                <p>Bạn chưa có lịch hẹn khám nào trong danh sách hoặc bộ lọc chưa có dữ liệu tương ứng.</p>
                                <a href="doctors.php" class="btn">Tìm bác sĩ và đặt lịch ngay</a>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL HỦY LỊCH HẸN -->
<div id="cancelModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Xác nhận hủy lịch khám</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closeCancelModal()" style="padding:4px 8px;">✕</button>
        </div>
        <form method="post" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="appointment_id" id="modal_ap_id" value="0">

            <div class="modal-body">
                <p id="modal_info" style="margin-bottom:14px; font-weight:600;"></p>
                <label>
                    Lý do hủy lịch <span class="req">*</span>
                    <textarea name="cancel_reason" rows="3" required placeholder="Vui lòng cho phòng khám biết lý do bạn cần hủy lịch hẹn này..."></textarea>
                </label>
                <div class="muted small" style="margin-top:8px;">
                    ⚠️ Lưu ý: Khi hủy lịch, khung giờ sẽ được mở lại cho bệnh nhân khác đăng ký.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeCancelModal()">Không hủy nữa</button>
                <button type="submit" class="btn btn-danger">Xác nhận hủy lịch</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCancelModal(id, docName, timeStr) {
    document.getElementById('modal_ap_id').value = id;
    document.getElementById('modal_info').textContent = 'Hủy lịch #' + id + ' với ' + docName + ' vào lúc ' + timeStr;
    document.getElementById('cancelModal').classList.add('active');
}
function closeCancelModal() {
    document.getElementById('cancelModal').classList.remove('active');
}
</script>

<?php page_footer(); ?>
