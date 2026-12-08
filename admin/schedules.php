<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../services/ScheduleService.php';

require_role('Admin');
$admin = current_user();
$scheduleService = new ScheduleService(db());

$tab = trim($_GET['tab'] ?? 'regular'); // 'regular' hoặc 'overtime'
$statusFilter = trim($_GET['status'] ?? 'all');
$docFilter = (int)($_GET['doctor_id'] ?? 0);

// Xử lý các thao tác phê duyệt / từ chối
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
 if($action==='reject_all'){ $reason=trim($_POST['rejection_reason']??'');if($reason===''||strlen($reason)>600){flash('Nhập lý do từ chối.','error');redirect('schedules.php?tab='.$tab);} $table=$tab==='overtime'?'overtime_requests':'doctor_schedules';$method=$tab==='overtime'?'rejectOvertime':'rejectSchedule';$service=$scheduleService;$jobs=db()->query("SELECT id FROM $table WHERE status='Pending'")->fetchAll(PDO::FETCH_COLUMN);$ok=0;$bad=0;foreach($jobs as $id){try{$service->$method((int)$id,(int)$admin['id'],$reason);$ok++;}catch(Throwable $e){$bad++;}}flash("Đã từ chối $ok; lỗi $bad.",$bad?'warning':'success');redirect('schedules.php?tab='.$tab);}

    if ($action==='approve_all') { $jobs=db()->query("SELECT id FROM doctor_schedules WHERE status='Pending' AND work_date>=CURRENT_DATE()")->fetchAll(PDO::FETCH_COLUMN); $method='approveSchedule'; if ($tab==='overtime') { $jobs=db()->query("SELECT id FROM overtime_requests WHERE status='Pending' AND work_date>=CURRENT_DATE()")->fetchAll(PDO::FETCH_COLUMN); $method='approveOvertime'; } $ok=0;$bad=0;foreach($jobs as $id){try{$scheduleService->$method((int)$id,(int)$admin['id']);$ok++;}catch(Throwable $e){$bad++;}} flash("Đã duyệt $ok yêu cầu; $bad yêu cầu không hợp lệ hoặc lỗi.",$bad?'warning':'success');redirect('schedules.php?tab='.$tab); }

    try {
        if ($action === 'approve_schedule') {
            $scheduleId = (int)($_POST['schedule_id'] ?? 0);
            $scheduleService->approveSchedule($scheduleId, (int)$admin['id']);
            flash("Đã phê duyệt thành công lịch làm việc #$scheduleId. Các khung giờ khám đã được công khai.", "success");
            redirect("schedules.php?tab=regular&status=$statusFilter");
        } elseif ($action === 'reject_schedule') {
            $scheduleId = (int)($_POST['schedule_id'] ?? 0);
            $reason = trim($_POST['rejection_reason'] ?? 'Không phù hợp với ca trực phòng khám');
            $scheduleService->rejectSchedule($scheduleId, (int)$admin['id'], $reason);
            flash("Đã từ chối lịch làm việc #$scheduleId. Đã gửi thông báo lý do tới bác sĩ.", "info");
            redirect("schedules.php?tab=regular&status=$statusFilter");
        } elseif ($action === 'approve_overtime') {
            $overtimeId = (int)($_POST['overtime_id'] ?? 0);
            $scheduleService->approveOvertime($overtimeId, (int)$admin['id']);
            flash("Đã phê duyệt thành công ca tăng ca #$overtimeId. Khung giờ khám ngoài giờ đã được mở.", "success");
            redirect("schedules.php?tab=overtime&status=$statusFilter");
        } elseif ($action === 'reject_overtime') {
            $overtimeId = (int)($_POST['overtime_id'] ?? 0);
            $reason = trim($_POST['rejection_reason'] ?? 'Số lượng ca trực trong ngày đã đủ');
            $scheduleService->rejectOvertime($overtimeId, (int)$admin['id'], $reason);
            flash("Đã từ chối yêu cầu tăng ca #$overtimeId.", "info");
            redirect("schedules.php?tab=overtime&status=$statusFilter");
        }
    } catch (Throwable $e) {
        flash($e instanceof PDOException ? 'Không thể xử lý dữ liệu. Vui lòng thử lại.' : $e->getMessage(), 'error');
    }
}

// Lấy danh sách bác sĩ để lọc
$doctors = db()->query("
    SELECT d.id, u.full_name, s.name AS specialty
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    JOIN specialties s ON s.id = d.specialty_id
    WHERE d.is_active = 1
    ORDER BY u.full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Truy vấn Lịch làm việc định kỳ
$sqlSch = "
    SELECT sch.*, u.full_name AS doctor_name, d.title AS doctor_title, sp.name AS specialty_name,
           u_app.full_name AS approver_name
    FROM doctor_schedules sch
    JOIN doctors d ON d.id = sch.doctor_id
    JOIN users u ON u.id = d.user_id
    JOIN specialties sp ON sp.id = d.specialty_id
    LEFT JOIN users u_app ON u_app.id = sch.approved_by
    WHERE 1=1
";
$paramsSch = [];
if ($statusFilter !== 'all') {
    $sqlSch .= " AND sch.status = ?";
    $paramsSch[] = $statusFilter;
}
if ($docFilter > 0) {
    $sqlSch .= " AND sch.doctor_id = ?";
    $paramsSch[] = $docFilter;
}
$sqlSch .= " ORDER BY (sch.status = 'Pending') DESC, sch.work_date DESC, sch.start_time DESC";
$stSch = db()->prepare($sqlSch);
$stSch->execute($paramsSch);
$schedules = $stSch->fetchAll(PDO::FETCH_ASSOC);

// Truy vấn Yêu cầu tăng ca
$sqlOt = "
    SELECT ot.*, u.full_name AS doctor_name, d.title AS doctor_title, sp.name AS specialty_name,
           u_app.full_name AS approver_name
    FROM overtime_requests ot
    JOIN doctors d ON d.id = ot.doctor_id
    JOIN users u ON u.id = d.user_id
    JOIN specialties sp ON sp.id = d.specialty_id
    LEFT JOIN users u_app ON u_app.id = ot.approved_by
    WHERE 1=1
";
$paramsOt = [];
if ($statusFilter !== 'all') {
    $sqlOt .= " AND ot.status = ?";
    $paramsOt[] = $statusFilter;
}
if ($docFilter > 0) {
    $sqlOt .= " AND ot.doctor_id = ?";
    $paramsOt[] = $docFilter;
}
$sqlOt .= " ORDER BY (ot.status = 'Pending') DESC, ot.work_date DESC, ot.start_time DESC";
$stOt = db()->prepare($sqlOt);
$stOt->execute($paramsOt);
$overtimes = $stOt->fetchAll(PDO::FETCH_ASSOC);

admin_layout_start('Duyệt Lịch làm việc & Tăng ca', 'schedules');
?>
<form method="post" action="schedules.php<?= "?tab=".e($tab) ?>" onsubmit="return confirm('Duyệt tất cả yêu cầu đang chờ trong nhóm này, không giới hạn theo bộ lọc?')" style="margin:12px 0"><?=csrf_field()?><input type="hidden" name="action" value="approve_all"><button class="btn">Duyệt tất cả yêu cầu hợp lệ</button></form><form method="post" action="schedules.php?tab=<?=e($tab)?>" onsubmit="return confirm('Từ chối mọi yêu cầu Pending trong nhóm, kể cả ngoài bộ lọc?')" class="filter-bar"><?=csrf_field()?><input type="hidden" name="action" value="reject_all"><label>Lý do từ chối<input name="rejection_reason" required maxlength="200"></label><button class="btn btn-danger">Từ chối tất cả</button></form>


<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Duyệt Lịch làm việc & Đăng ký tăng ca</h1>
        <p class="muted">Bác sĩ chỉ được mở slot cho bệnh nhân đặt sau khi Quản trị viên duyệt lịch.</p>
    </div>

    <!-- TABS -->
    <div style="display:flex; gap:8px;">
        <a href="?tab=regular&status=<?= e($statusFilter) ?>&doctor_id=<?= $docFilter ?>" class="btn btn-sm <?= $tab === 'regular' ? '' : 'btn-light' ?>">
            📅 Lịch định kỳ (<?= (int)db()->query("SELECT COUNT(*) FROM doctor_schedules WHERE status='Pending'")->fetchColumn() ?>)
        </a>
        <a href="?tab=overtime&status=<?= e($statusFilter) ?>&doctor_id=<?= $docFilter ?>" class="btn btn-sm <?= $tab === 'overtime' ? '' : 'btn-light' ?>">
            ⚡ Yêu cầu tăng ca (<?= (int)db()->query("SELECT COUNT(*) FROM overtime_requests WHERE status='Pending'")->fetchColumn() ?>)
        </a>
    </div>
</div>

<!-- THANH LỌC TRẠNG THÁI & BÁC SĨ -->
<form method="get" action="schedules.php" class="filter-bar">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">

    <div class="filter-group">
        <label>Trạng thái duyệt</label>
        <select name="status" onchange="this.form.submit()">
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Tất cả trạng thái</option>
            <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>⏳ Chờ duyệt (Ưu tiên)</option>
            <option value="Approved" <?= $statusFilter === 'Approved' ? 'selected' : '' ?>>✓ Đã duyệt</option>
            <option value="Rejected" <?= $statusFilter === 'Rejected' ? 'selected' : '' ?>>✕ Đã từ chối</option>
        </select>
    </div>

    <div class="filter-group">
        <label>Bác sĩ</label>
        <select name="doctor_id" onchange="this.form.submit()">
            <option value="0">Tất cả bác sĩ</option>
            <?php foreach ($doctors as $d): ?>
                <option value="<?= $d['id'] ?>" <?= $docFilter === (int)$d['id'] ? 'selected' : '' ?>>
                    <?= e($d['full_name']) ?> (<?= e($d['specialty']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div style="display:flex; gap:8px;">
        <button type="submit" class="btn btn-light">Lọc</button>
        <?php if ($statusFilter !== 'all' || $docFilter > 0): ?>
            <a href="schedules.php?tab=<?= e($tab) ?>" class="btn btn-light">Đặt lại</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($tab === 'regular'): ?>
    <!-- BẢNG LỊCH LÀM VIỆC ĐỊNH KỲ -->
    <div class="card" style="padding:0; overflow:hidden;">
        <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
            <table>
                <thead>
                    <tr>
                        <th style="width:60px;">Mã</th>
                        <th>Bác sĩ</th>
                        <th>Chuyên khoa</th>
                        <th>Ngày làm việc</th>
                        <th>Ca & Giờ làm</th>
                        <th>Số BN tối đa</th>
                        <th>Trạng thái</th>
                        <th>Ghi chú / Người duyệt</th>
                        <th style="text-align:right;">Hành động duyệt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($schedules): ?>
                        <?php foreach ($schedules as $s): ?>
                            <tr style="<?= $s['status'] === 'Pending' ? 'background:#fffdf5;' : '' ?>">
                                <td><b>#<?= $s['id'] ?></b></td>
                                <td><b><?= e($s['doctor_title']) ?> <?= e($s['doctor_name']) ?></b></td>
                                <td><?= e($s['specialty_name']) ?></td>
                                <td><b><?= format_date($s['work_date']) ?></b></td>
                                <td>
                                    <span class="pill" style="font-size:11px;"><?= e($s['shift']) ?></span>
                                    <span><?= format_time($s['start_time']) ?> – <?= format_time($s['end_time']) ?></span>
                                </td>
                                <td><?= e((string)$s['max_patients']) ?> bệnh nhân</td>
                                <td><?= status_badge($s['status']) ?></td>
                                <td>
                                    <?php if ($s['status'] === 'Approved'): ?>
                                        <small class="muted">Duyệt bởi: <?= e($s['approver_name'] ?? 'Admin') ?><br><?= format_datetime($s['approved_at']) ?></small>
                                    <?php elseif ($s['status'] === 'Rejected'): ?>
                                        <span class="muted small" style="color:var(--danger);">Lý do: <?= e($s['rejection_reason'] ?: 'Không hợp lệ') ?></span>
                                    <?php else: ?>
                                        <span class="muted small">Đang chờ quản trị viên xử lý</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;">
                                    <?php if ($s['status'] === 'Pending'): ?>
                                        <div style="display:flex; justify-content:flex-end; gap:6px;">
                                            <form method="post" action="schedules.php" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="approve_schedule">
                                                <input type="hidden" name="schedule_id" value="<?= $s['id'] ?>">
                                                <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('Xác nhận phê duyệt lịch làm việc này và mở slot cho bệnh nhân đặt?');">
                                                    ✓ Duyệt
                                                </button>
                                            </form>
                                            <button type="button" class="btn btn-danger btn-sm" onclick="openRejectModal('schedule', <?= $s['id'] ?>, '<?= e($s['doctor_name']) ?>', '<?= format_date($s['work_date']) ?>')">
                                                ✕ Từ chối
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <span class="muted small">Đã xử lý</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <p class="muted">Không tìm thấy lịch làm việc nào theo điều kiện lọc.</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <!-- BẢNG YÊU CẦU TĂNG CA -->
    <div class="card" style="padding:0; overflow:hidden;">
        <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
            <table>
                <thead>
                    <tr>
                        <th style="width:60px;">Mã</th>
                        <th>Bác sĩ</th>
                        <th>Chuyên khoa</th>
                        <th>Ngày tăng ca</th>
                        <th>Khung giờ tăng ca</th>
                        <th>Lý do đăng ký tăng ca</th>
                        <th>Trạng thái</th>
                        <th>Người duyệt / Phản hồi</th>
                        <th style="text-align:right;">Hành động duyệt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($overtimes): ?>
                        <?php foreach ($overtimes as $ot): ?>
                            <tr style="<?= $ot['status'] === 'Pending' ? 'background:#fffdf5;' : '' ?>">
                                <td><b>#<?= $ot['id'] ?></b></td>
                                <td><b><?= e($ot['doctor_title']) ?> <?= e($ot['doctor_name']) ?></b></td>
                                <td><?= e($ot['specialty_name']) ?></td>
                                <td><b><?= format_date($ot['work_date']) ?></b></td>
                                <td>
                                    <b style="color:var(--primary);"><?= format_time($ot['start_time']) ?> – <?= format_time($ot['end_time']) ?></b>
                                </td>
                                <td>
                                    <span><?= e($ot['reason']) ?></span>
                                </td>
                                <td><?= status_badge($ot['status']) ?></td>
                                <td>
                                    <?php if ($ot['status'] === 'Approved'): ?>
                                        <small class="muted">Duyệt bởi: <?= e($ot['approver_name'] ?? 'Admin') ?><br><?= format_datetime($ot['approved_at']) ?></small>
                                    <?php elseif ($ot['status'] === 'Rejected'): ?>
                                        <span class="muted small" style="color:var(--danger);">Lý do: <?= e($ot['rejection_reason'] ?: 'Không hợp lệ') ?></span>
                                    <?php else: ?>
                                        <span class="muted small">Đang chờ quản trị viên xử lý</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;">
                                    <?php if ($ot['status'] === 'Pending'): ?>
                                        <div style="display:flex; justify-content:flex-end; gap:6px;">
                                            <form method="post" action="schedules.php" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="approve_overtime">
                                                <input type="hidden" name="overtime_id" value="<?= $ot['id'] ?>">
                                                <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('Xác nhận phê duyệt yêu cầu tăng ca này và sinh các slot ngoài giờ?');">
                                                    ✓ Duyệt
                                                </button>
                                            </form>
                                            <button type="button" class="btn btn-danger btn-sm" onclick="openRejectModal('overtime', <?= $ot['id'] ?>, '<?= e($ot['doctor_name']) ?>', '<?= format_date($ot['work_date']) ?>')">
                                                ✕ Từ chối
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <span class="muted small">Đã xử lý</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <p class="muted">Không có yêu cầu tăng ca nào theo điều kiện lọc.</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- MODAL TỪ CHỐI LỊCH / TĂNG CA -->
<div id="rejectModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Từ chối phê duyệt</h3>
            <button type="button" class="btn btn-light btn-sm" onclick="closeRejectModal()" style="padding:4px 8px;">✕</button>
        </div>
        <form method="post" action="schedules.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="modal_action" value="">
            <input type="hidden" name="schedule_id" id="modal_schedule_id" value="0">
            <input type="hidden" name="overtime_id" id="modal_overtime_id" value="0">

            <div class="modal-body">
                <p id="modal_desc" style="font-weight:600; margin-bottom:12px;"></p>
                <label>
                    Lý do từ chối (bác sĩ sẽ nhận được lý do này qua thông báo) <span class="req">*</span>
                    <textarea name="rejection_reason" rows="3" required placeholder="Ví dụ: Bác sĩ đã có lịch trực khác, hoặc vượt quá định mức giờ làm việc theo quy định..."></textarea>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeRejectModal()">Hủy</button>
                <button type="submit" class="btn btn-danger">Xác nhận từ chối</button>
            </div>
        </form>
    </div>
</div>

<script>
function openRejectModal(type, id, doctorName, dateStr) {
    if (type === 'schedule') {
        document.getElementById('modal_action').value = 'reject_schedule';
        document.getElementById('modal_schedule_id').value = id;
        document.getElementById('modal_overtime_id').value = 0;
        document.getElementById('modal_desc').textContent = 'Từ chối lịch làm việc #' + id + ' của ' + doctorName + ' vào ngày ' + dateStr;
    } else {
        document.getElementById('modal_action').value = 'reject_overtime';
        document.getElementById('modal_overtime_id').value = id;
        document.getElementById('modal_schedule_id').value = 0;
        document.getElementById('modal_desc').textContent = 'Từ chối yêu cầu tăng ca #' + id + ' của ' + doctorName + ' vào ngày ' + dateStr;
    }
    document.getElementById('rejectModal').classList.add('active');
}
function closeRejectModal() {
    document.getElementById('rejectModal').classList.remove('active');
}
</script>

<?php admin_layout_end(); ?>
