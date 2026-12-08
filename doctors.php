<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/repositories/DoctorRepository.php';

$repo = new DoctorRepository(db());

// AJAX autocomplete endpoint cho trang chủ
if (!empty($_GET['ajax_search'])) {
    header('Content-Type: application/json; charset=utf-8');
    $searchQ = trim($_GET['q'] ?? '');
    if (mb_strlen($searchQ) < 2) {
        echo '[]';
        exit;
    }
    $st = db()->prepare("
        SELECT d.id, u.full_name, d.title, s.name AS specialty
        FROM doctors d
        JOIN users u ON u.id = d.user_id
        JOIN specialties s ON s.id = d.specialty_id
        WHERE d.is_active = 1 AND u.status = 'active'
          AND (u.full_name LIKE :q OR s.name LIKE :q2 OR d.title LIKE :q3)
        ORDER BY u.full_name ASC
        LIMIT 8
    ");
    $like = '%' . $searchQ . '%';
    $st->execute([':q' => $like, ':q2' => $like, ':q3' => $like]);
    echo json_encode($st->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
    exit;
}

$date = trim($_GET['date'] ?? date('Y-m-d'));
if ($date < date('Y-m-d')) {
    $date = date('Y-m-d');
}

$q = trim($_GET['q'] ?? '');
$specialtyId = (int)($_GET['specialty_id'] ?? 0);
$view = trim($_GET['view'] ?? 'table'); // 'table' hoặc 'cards'

$specialties = $repo->specialties();
$availableSlots = $repo->searchAvailableSlots($date, $specialtyId, $q);
$doctors = $repo->search($q, $specialtyId);

page_header('Tìm bác sĩ & Lịch khám còn trống', 'doctors');
?>

<div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:16px; flex-wrap:wrap; gap:12px;">
    <div>
        <h1>Tra cứu Bác sĩ & Khung giờ khám</h1>
        <p class="muted">Tất cả khung giờ hiển thị dưới đây đều thuộc lịch làm việc đã được Admin kiểm duyệt và còn trống.</p>
    </div>

    <!-- Nút chuyển đổi chế độ xem -->
    <div style="display:flex; gap:8px;">
        <a href="?date=<?= urlencode($date) ?>&specialty_id=<?= $specialtyId ?>&q=<?= urlencode($q) ?>&view=table" class="btn btn-sm <?= $view === 'table' ? '' : 'btn-light' ?>">
            📋 Bảng khung giờ trống
        </a>
        <a href="?date=<?= urlencode($date) ?>&specialty_id=<?= $specialtyId ?>&q=<?= urlencode($q) ?>&view=cards" class="btn btn-sm <?= $view === 'cards' ? '' : 'btn-light' ?>">
            🪪 Thẻ bác sĩ
        </a>
    </div>
</div>

<!-- THANH BỘ LỌC TÌM KIẾM -->
<form method="get" action="doctors.php" class="filter-bar">
    <input type="hidden" name="view" value="<?= e($view) ?>">

    <div class="filter-group" style="max-width:180px;">
        <label>Chọn ngày khám</label>
        <input type="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($date) ?>" required onchange="this.form.submit()">
    </div>

    <div class="filter-group">
        <label>Chuyên khoa y tế</label>
        <select name="specialty_id" onchange="this.form.submit()">
            <option value="0">Tất cả chuyên khoa</option>
            <?php foreach ($specialties as $s): ?>
                <option value="<?= $s['id'] ?>" <?= $specialtyId === (int)$s['id'] ? 'selected' : '' ?>>
                    <?= e($s['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="filter-group" style="flex:2;">
        <label>Từ khóa (Tên bác sĩ, học vị)</label>
        <input type="text" name="q" placeholder="Nhập tên bác sĩ (ví dụ: An, Thảo, TS, BSCKII...)" value="<?= e($q) ?>">
    </div>

    <div style="display:flex; gap:8px;">
        <button type="submit" class="btn">Lọc kết quả</button>
        <?php if ($q !== '' || $specialtyId > 0 || $date !== date('Y-m-d')): ?>
            <a href="doctors.php" class="btn btn-light" title="Đặt lại bộ lọc">Đặt lại</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($view === 'table'): ?>
    <!-- CHẾ ĐỘ XEM: BẢNG LỊCH KHÁM THEO YÊU CẦU NGHIỆP VỤ -->
    <div class="card" style="padding:0; overflow:hidden;">
        <div style="padding:16px 20px; background:#f8fafc; border-bottom:1px solid var(--line); display:flex; justify-content:space-between; align-items:center;">
            <div>
                <b style="color:var(--dark);">Khung giờ còn trống ngày: <?= format_date($date) ?></b>
                <span class="muted small">(<?= count($availableSlots) ?> khung giờ khả dụng)</span>
            </div>
            <span class="muted small">Lịch cập nhật thời gian thực</span>
        </div>

        <div class="table-wrap" style="margin:0; border:none; border-radius:0;">
            <table>
                <thead>
                    <tr>
                        <th style="width:60px;">STT</th>
                        <th>Khung giờ</th>
                        <th>Bác sĩ phụ trách</th>
                        <th>Học vị/Chức danh</th>
                        <th>Chuyên khoa</th>
                        <th>Loại lịch</th>
                        <th>Giá niêm yết</th>
                        <th style="text-align:right;">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($availableSlots): ?>
                        <?php $i = 1; foreach ($availableSlots as $slot): ?>
                            <tr>
                                <td><b><?= $i++ ?></b></td>
                                <td>
                                    <span style="font-weight:700; color:var(--primary); font-size:14.5px;">
                                        <?= format_time($slot['start_at']) ?> – <?= format_time($slot['end_at']) ?>
                                    </span>
                                </td>
                                <td>
                                    <b><?= e($slot['doctor_name']) ?></b>
                                </td>
                                <td>
                                    <span class="pill" style="font-size:11px;"><?= e($slot['title']) ?></span>
                                </td>
                                <td><?= e($slot['specialty_name']) ?></td>
                                <td>
                                    <?php if ($slot['slot_type'] === 'Khám ngoài giờ'): ?>
                                        <span class="status-badge badge-pending">Khám ngoài giờ</span>
                                    <?php else: ?>
                                        <span class="status-badge badge-direct">Khám thường</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <b style="color:var(--dark);"><?= format_currency($slot['consultation_fee']) ?></b>
                                </td>
                                <td style="text-align:right;">
                                    <a href="book.php?doctor_id=<?= $slot['doctor_id'] ?>&date=<?= urlencode($date) ?>&slot_id=<?= $slot['slot_id'] ?>" class="btn btn-sm">
                                        Đặt khám ngay
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">
                                    <div class="empty-state-icon">🗓️</div>
                                    <h3>Không có khung giờ trống vào ngày <?= format_date($date) ?></h3>
                                    <p>Các lịch khám có thể đã được đặt hết hoặc lịch làm việc của bác sĩ chưa được Quản trị viên duyệt. Vui lòng chọn một ngày khác hoặc chuyển sang chế độ Thẻ bác sĩ.</p>
                                    <a href="doctors.php?date=<?= date('Y-m-d', strtotime('+1 day')) ?>" class="btn btn-light btn-sm">Xem ngày mai</a>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <!-- CHẾ ĐỘ XEM: THẺ BÁC SĨ (CARD VIEW) -->
    <div class="doctor-cards-grid">
        <?php if ($doctors): ?>
            <?php foreach ($doctors as $d): ?>
                <div class="doctor-card-modern">
                    <div class="doc-card-top">
                        <div class="doc-avatar-large"> <?= $d['gender']==='Nữ'?'👩‍⚕️':'👨‍⚕️' ?></div>
                        <div class="doc-info-meta">
                            <span class="doc-title-badge"><?= e($d['title']) ?> · <?= $d['tier']==='Expert'?'Chuyên gia':'Tiêu chuẩn' ?></span>
                            <h3 class="doc-name"><?= e($d['full_name']) ?></h3>
                            <span class="doc-specialty"><?= e($d['specialty']) ?></span>
                        </div>
                    </div>
                    
                    <div class="doc-bio">
                        <p style="margin-bottom:6px;"><b>Học vị:</b> <?= e($d['qualification'] ?: 'Bác sĩ đa khoa') ?></p>
                        <p style="margin-bottom:6px;"><b>Kinh nghiệm:</b> <?= e((string)$d['experience_years']) ?> năm</p>
                        <p class="muted small"><?= e($d['bio'] ?: 'Bác sĩ chuyên khoa tại hệ thống phòng khám ClinicCare.') ?></p>
                    </div>

                    <div class="doc-card-footer">
                        <div class="doc-fee">
                            <?= format_currency($d['consultation_fee']) ?>
                            <small>Giá khám tư vấn</small>
                        </div>
                        <a href="book.php?doctor_id=<?= $d['id'] ?>&date=<?= urlencode($date) ?>" class="btn btn-sm">
                            Xem lịch & Đặt khám
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state" style="grid-column: 1 / -1;">
                <div class="empty-state-icon">🩺</div>
                <h3>Không tìm thấy bác sĩ nào phù hợp</h3>
                <p>Vui lòng thử lại với từ khóa tìm kiếm hoặc chuyên khoa khác.</p>
                <a href="doctors.php" class="btn btn-light btn-sm">Xem tất cả bác sĩ</a>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php page_footer(); ?>
