<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$specialties = db()->query("SELECT * FROM specialties WHERE is_active = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$services = db()->query("SELECT * FROM services WHERE is_active = 1 ORDER BY price ASC")->fetchAll(PDO::FETCH_ASSOC);

$stDocs = db()->query("
    SELECT d.id, u.full_name, d.title, d.qualification, d.experience_years, d.consultation_fee, d.gender, s.name AS specialty
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    JOIN specialties s ON s.id = d.specialty_id
    WHERE d.is_active = 1 AND u.status = 'active'
    ORDER BY d.experience_years DESC LIMIT 4
");
$topDoctors = $stDocs->fetchAll(PDO::FETCH_ASSOC);

// Icon map cho chuyên khoa
$specIcons = ['Nội tổng quát'=>'🩺','Tim mạch'=>'🫀','Da liễu'=>'✚','Nhi khoa'=>'🧸','Tai Mũi Họng'=>'👂','Cơ Xương Khớp'=>'🦴','Mắt'=>'👁️','Tiêu hóa'=>'🩺'];

page_header('Hệ thống Y tế & Đặt lịch khám ClinicCare', 'home');
?>

<!-- HERO SECTION — layout mới gọn gàng -->
<section class="home-hero">
    <div class="home-hero-text">
        <span class="home-hero-tag">Hệ thống y tế phòng khám tiêu chuẩn</span>
        <h1>Đặt lịch khám bệnh<br>nhanh chóng & an toàn</h1>
        <p>
            Tìm bác sĩ chuyên khoa, chọn khung giờ trống và đặt lịch chỉ trong vài bước.
            Hệ thống kiểm duyệt lịch tự động, chống trùng giờ, bảo mật hồ sơ sức khỏe.
        </p>
        <div class="home-hero-actions">
            <a class="btn btn-lg btn-mint" href="doctors.php">Tìm bác sĩ & Đặt lịch</a>
            <a class="btn btn-lg btn-light" href="#bang-gia">Xem bảng giá dịch vụ</a>
        </div>
    </div>
    <div class="home-hero-features">
        <div class="hero-feat-item">
            <span class="hero-feat-icon blue">👨‍⚕️</span>
            <div>
                <strong>Bác sĩ chuyên khoa</strong>
                <span>Lựa chọn theo nhu cầu</span>
            </div>
        </div>
        <div class="hero-feat-item">
            <span class="hero-feat-icon green">🔒</span>
            <div>
                <strong>Đặt lịch linh hoạt</strong>
                <span>Chủ động chọn giờ khám</span>
            </div>
        </div>
        <div class="hero-feat-item">
            <span class="hero-feat-icon cyan">📹</span>
            <div>
                <strong>Telehealth</strong>
                <span>Khám từ xa qua video</span>
            </div>
        </div>
        <div class="hero-feat-item">
            <span class="hero-feat-icon amber">📋</span>
            <div>
                <strong>Hồ sơ điện tử</strong>
                <span>Bệnh án & đơn thuốc online</span>
            </div>
        </div>
    </div>
</section>

<!-- THANH TÌM KIẾM NHANH -->
<section class="home-search-section">
    <form class="home-search-box" action="doctors.php" method="get" autocomplete="off">
        <span class="home-search-icon">🔍</span>
        <input type="text" name="q" id="doctorSearchInput" placeholder="Tìm theo tên bác sĩ, chuyên khoa..." />
        <button type="submit" class="btn btn-mint btn-sm">Tìm kiếm</button>
    </form>
    <div id="searchSuggestions" class="search-suggestions" style="display:none;"></div>
</section>

<!-- CHUYÊN KHOA -->
<section class="home-section">
    <div class="home-section-head">
        <div>
            <h2>Chuyên khoa</h2>
            <p class="muted">Lựa chọn chuyên khoa phù hợp với nhu cầu khám của bạn.</p>
        </div>

    </div>
    <div class="specialty-grid">
        <?php foreach ($specialties as $idx => $s): ?>
            <a href="doctors.php?specialty_id=<?= $s['id'] ?>" class="specialty-card">
                <span class="specialty-icon"><?= $specIcons[$s['name']] ?? '✚' ?></span>
                <h3><?= e($s['name']) ?></h3>
                <p><?= e($s['description']) ?></p>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<!-- ĐỘI NGŨ BÁC SĨ -->
<section class="home-section">
    <div class="home-section-head">
        <div>
            <h2>Đội ngũ bác sĩ</h2>
            <p class="muted">Bác sĩ có học vị, chứng chỉ hành nghề và được xác minh năng lực.</p>
        </div>
        <a href="doctors.php" class="btn btn-light btn-sm">Xem tất cả →</a>
    </div>
    <div class="doc-grid">
        <?php foreach ($topDoctors as $doc): ?>
            <div class="doc-card">
                <div class="doc-card-avatar"><?= $doc['gender']==='Nữ'?'👩‍⚕️':'👨‍⚕️' ?></div>
                <div class="doc-card-body">
                    <span class="doc-card-title"><?= e($doc['title']) ?></span>
                    <h3><?= e($doc['full_name']) ?></h3>
                    <span class="doc-card-spec"><?= e($doc['specialty']) ?></span>
                    <span class="doc-card-exp"><?= e($doc['qualification'] ?: 'Bác sĩ chuyên khoa') ?> · <?= e((string)$doc['experience_years']) ?> năm</span>
                </div>
                <div class="doc-card-bottom">
                    <span class="doc-card-fee"><?= format_currency($doc['consultation_fee']) ?></span>
                    <a href="book.php?doctor_id=<?= $doc['id'] ?>" class="btn btn-sm btn-mint">Đặt lịch</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- BẢNG GIÁ DỊCH VỤ -->
<section id="bang-gia" class="home-section">
    <div class="home-section-head" style="justify-content:center; text-align:center;">
        <div>
            <h2>Bảng giá dịch vụ khám bệnh</h2>
            <p class="muted">Giá tham khảo; phí chính xác theo bác sĩ và khung giờ. Khám ngoài giờ cộng 25%. Chưa bao gồm thuốc và dịch vụ phát sinh.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>STT</th>
                    <th>Tên dịch vụ</th>
                    
                    <th>Thời lượng</th>
                    <th>Hình thức</th>
                    <th>Giá</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $i = 1; foreach ($services as $srv): ?>
                    <tr>
                        <td><?= $i++ ?></td>
                        <td>
                            <strong><?= e($srv['name']) ?></strong>
                            <div class="muted small"><?= e($srv['description'] ?: 'Khám theo quy chuẩn phòng khám') ?></div>
                        </td>
                        
                        <td><?= e((string)$srv['duration_minutes']) ?> phút</td>
                        <td><?= status_badge($srv['applicable_to'] === 'All' ? 'Direct' : $srv['applicable_to']) ?></td>
                        <td><strong style="color:var(--primary);"><?= format_currency($srv['price']) ?></strong></td>
                        <td><a href="doctors.php" class="btn btn-sm btn-light">Đặt khám</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- QUY TRÌNH 3 BƯỚC -->
<section class="home-section home-steps-section">
    <div class="home-section-head" style="justify-content:center; text-align:center;">
        <div>
            <h2>Quy trình đặt lịch</h2>
            <p class="muted">3 bước đơn giản để đặt lịch khám không lo trùng giờ.</p>
        </div>
    </div>
    <div class="home-steps">
        <div class="home-step">
            <span class="home-step-num" style="background:#dbeafe; color:#1d4ed8;">1</span>
            <h3>Chọn bác sĩ & khung giờ</h3>
            <p class="muted small">Tra cứu bác sĩ theo chuyên khoa, xem lịch trống đã được Admin duyệt.</p>
        </div>
        <div class="home-step">
            <span class="home-step-num" style="background:#fef3c7; color:#92400e;">2</span>
            <h3>Xác nhận & kiểm tra</h3>
            <p class="muted small">Hệ thống khóa suất khám chống trùng và gửi yêu cầu xác nhận.</p>
        </div>
        <div class="home-step">
            <span class="home-step-num" style="background:var(--success-light); color:var(--success);">3</span>
            <h3>Thăm khám & nhận hồ sơ</h3>
            <p class="muted small">Đến khám trực tiếp hoặc vào Telehealth. Nhận bệnh án và đơn thuốc điện tử.</p>
        </div>
    </div>
</section>

<!-- AUTOCOMPLETE JS -->
<script>
(function() {
    const input = document.getElementById('doctorSearchInput');
    const box = document.getElementById('searchSuggestions');
    if (!input || !box) return;
    let timer = null;

    input.addEventListener('input', function() {
        clearTimeout(timer);
        const q = this.value.trim();
        if (q.length < 2) { box.style.display = 'none'; return; }
        timer = setTimeout(function() {
            fetch('doctors.php?ajax_search=1&q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    if (!data.length) { box.style.display = 'none'; return; }
                    box.innerHTML = data.map(d =>
                        '<a class="search-suggestion-item" href="book.php?doctor_id=' + d.id + '">' +
                        '<strong>' + d.full_name + '</strong>' +
                        '<span>' + d.specialty + ' · ' + d.title + '</span>' +
                        '</a>'
                    ).join('');
                    box.style.display = 'block';
                })
                .catch(() => { box.style.display = 'none'; });
        }, 300);
    });

    document.addEventListener('click', function(e) {
        if (!box.contains(e.target) && e.target !== input) box.style.display = 'none';
    });
})();
</script>

<?php page_footer(); ?>
