<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();
$u = current_user();

$roomCode = trim($_GET['code'] ?? '');
if ($roomCode === '') {
    exit('Mã phòng khám Telehealth không hợp lệ.');
}

$st = db()->prepare("
    SELECT t.*, a.id AS appointment_id, a.patient_id, a.doctor_id, a.status AS appointment_status,
           u_pat.full_name AS patient_name, u_doc.full_name AS doctor_name, d.title AS doctor_title,
           d.user_id AS doctor_user_id, sl.start_at, sl.end_at
    FROM telehealth_sessions t
    JOIN appointments a ON a.id = t.appointment_id
    JOIN appointment_slots sl ON sl.id=a.slot_id
    JOIN users u_pat ON u_pat.id = a.patient_id
    JOIN doctors d ON d.id = a.doctor_id
    JOIN users u_doc ON u_doc.id = d.user_id
    WHERE t.room_code = ?
");
$st->execute([$roomCode]);
$session = $st->fetch(PDO::FETCH_ASSOC);

if (!$session) {
    exit('Không tìm thấy phòng khám với mã này.');
}

// KIỂM TRA PHÂN QUYỀN TRUY CẬP PHÒNG KHÁM (CHỈ BỆNH NHÂN, BÁC SĨ PHỤ TRÁCH HOẶC ADMIN ĐƯỢC VÀO)
$isPatient = $u['role']==='Patient' && (int)$u['id']===(int)$session['patient_id'];
$isDoctor = $u['role']==='Doctor' && (int)$u['id']===(int)$session['doctor_user_id'];
if ((!$isPatient && !$isDoctor) || $session['appointment_status']!=='Confirmed' || in_array($session['status'],['Completed','Cancelled'],true) || time()>strtotime($session['end_at'])) {http_response_code(403);exit('Chỉ thành viên lịch đã xác nhận được vào trước khi hết giờ khám.');}
audit_log((int)$u['id'],'JOIN_TELEHEALTH_ROOM','TelehealthSession',(int)$session['id']);
$secret=getenv('CHAT_SECRET')?:'';$chatUrl=getenv('CHAT_URL')?:'http://localhost:3001';
$body=rtrim(strtr(base64_encode(json_encode(['uid'=>(int)$u['id'],'ap'=>(int)$session['appointment_id'],'av'=>(int)$u['auth_version'],'exp'=>min(time()+3600,strtotime($session['end_at']))])), '+/', '-_'),'=');
$token=strlen($secret)>=32?$body.'.'.hash_hmac('sha256',$body,$secret):'';
if(!$token){http_response_code(503);exit('Chưa cấu hình CHAT_SECRET');}
$ice=json_decode(getenv('CHAT_ICE_JSON')?:'[{"urls":"stun:stun.l.google.com:19302"}]',true,512,JSON_THROW_ON_ERROR);
if($isDoctor)doctor_layout_start('Khám trực tuyến','telehealth');else page_header('Khám trực tuyến','telehealth');?>
<style>
.telehealth-page .rtc-controls,.telehealth-page .telehealth-doctor-actions{display:flex;flex-wrap:wrap;gap:12px 14px;margin-top:12px;align-items:center}
.telehealth-page .rtc-controls .btn,.telehealth-page .telehealth-doctor-actions .btn{min-height:42px;padding:10px 16px;margin:0;white-space:normal}
.telehealth-page .telehealth-doctor-actions form{margin:0;width:auto}
.telehealth-page .rtc-remote-shell:not(.has-stream){display:none!important}
.telehealth-page .rtc-remote-shell video{object-fit:contain}
.telehealth-page .rtc-stage{min-width:0}

/* Keep the content, chat and camera in one responsive grid. */
.telehealth-page #rtcRoom{display:block;min-width:0}
.telehealth-page #rtcWorkspace{display:grid;grid-template-columns:minmax(0,1.8fr) minmax(230px,1fr);grid-template-areas:"stage chat";gap:12px;align-items:start;min-width:0}
.telehealth-page #rtcWorkspace.has-content{grid-template-columns:minmax(0,1.65fr) minmax(240px,1fr);grid-template-areas:"content chat" "content stage";grid-template-rows:auto minmax(0,1fr)}
.telehealth-page #rtcWorkspace > .rtc-content{grid-area:content;min-width:0;display:grid;gap:12px;align-self:start}
.telehealth-page [hidden]{display:none!important}
.telehealth-page #rtcWorkspace > .rtc-stage{grid-area:stage;min-width:0;align-self:start}
.telehealth-page #rtcWorkspace > .rtc-chat-panel{grid-area:chat;min-width:0;min-height:0;margin:0;align-self:start}
.telehealth-page .rtc-camera-grid{display:grid;gap:10px;min-width:0;align-items:start}
.telehealth-page .rtc-remote-shell:not(.has-stream),.telehealth-page .rtc-screen-shell:not(.has-stream){display:none!important}
.telehealth-page .rtc-screen-shell,.telehealth-page .rtc-record-panel{border:1px solid var(--line);background:var(--surface);border-radius:14px;padding:12px;min-width:0}
.telehealth-page .rtc-screen-shell video{display:block;width:100%;max-height:60dvh;aspect-ratio:16/9;object-fit:contain;background:#0f172a;border-radius:10px}
.telehealth-page .rtc-panel-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:10px}
.telehealth-page .rtc-record-panel iframe{display:block;width:100%;height:clamp(360px,68dvh,900px);border:1px solid var(--line);border-radius:8px;background:var(--bg)}
/* Active presentation/record: chat above cameras, controls below. */
.telehealth-page #rtcWorkspace.has-content .rtc-chat-panel{gap:8px;padding:12px}
.telehealth-page #rtcWorkspace.has-content .rtc-chat-box{height:clamp(90px,17dvh,170px);min-height:0}
.telehealth-page #rtcWorkspace.has-content .rtc-chat-form{gap:6px}
.telehealth-page #rtcWorkspace.has-content .rtc-chat-form textarea{min-height:46px;height:52px;resize:vertical}
.telehealth-page #rtcWorkspace.has-content .rtc-camera-grid{grid-template-columns:repeat(auto-fit,minmax(min(100%,145px),1fr));gap:10px}
.telehealth-page #rtcWorkspace.has-content :is(.rtc-local-shell,.rtc-remote-shell){width:100%;max-width:none;min-width:0;padding:10px;box-sizing:border-box}
.telehealth-page #rtcWorkspace.has-content :is(.rtc-remote-shell,.rtc-local-shell) video{width:100%;height:auto;min-height:0;max-height:19dvh;aspect-ratio:16/9;object-fit:contain}
.telehealth-page #rtcWorkspace.has-content .rtc-controls,.telehealth-page #rtcWorkspace.has-content .telehealth-doctor-actions{margin-top:2px;gap:10px}
@container (max-width:820px){
 .telehealth-page #rtcWorkspace{grid-template-columns:minmax(0,1fr);grid-template-areas:"stage" "chat";grid-template-rows:auto auto}
 .telehealth-page #rtcWorkspace.has-content{grid-template-columns:minmax(0,1fr);grid-template-areas:"content" "chat" "stage";grid-template-rows:auto auto auto}
 .telehealth-page .rtc-record-panel iframe{height:clamp(260px,43dvh,600px)}
 .telehealth-page #rtcWorkspace.has-content .rtc-chat-box{height:110px}
}
</style><div class="telehealth-page">
    <div class="telehealth-heading">
        <div>
            <h1>Khám trực tuyến</h1>
            <p class="muted">Chỉ sử dụng dữ liệu thử nghiệm. Camera và microphone chỉ bật khi bạn đồng ý.</p>
        </div>
        <div class="telehealth-meta">
            <p id="rtcState" role="status">Đang kết nối…</p>
            <p id="rtcTimer">00:00</p>
        </div>
    </div>

    <div class="card telehealth-room">
        <div class="rtc-grid" id="rtcRoom">
            <div class="rtc-workspace" id="rtcWorkspace">
            <div class="rtc-content" id="rtcContent" hidden>
                <section class="rtc-screen-shell" id="screenShell">
                    <div class="rtc-panel-heading"><strong>Màn hình đối phương chia sẻ</strong></div>
                    <video id="remoteScreen" autoplay playsinline muted controls></video>
                </section>
                <?php if($isDoctor): ?>
                <section class="rtc-record-panel" id="recordPanel" hidden>
                    <div class="rtc-panel-heading"><strong>Bệnh án &amp; kê đơn</strong><button type="button" class="btn btn-light btn-sm" id="recordClose">Thu gọn</button></div>
                    <iframe id="recordFrame" title="Hồ sơ khám bệnh" data-src="../doctor/examine.php?appointment_id=<?=(int)$session['appointment_id']?>&amp;embed=1"></iframe>
                </section>
                <?php endif; ?>
            </div>
            <section class="rtc-stage">
                <div class="rtc-camera-grid">
                <div class="rtc-remote-shell" id="remoteShell">
                    <div class="rtc-video-label"><?= $isDoctor ? "Bệnh nhân" : "Bác sĩ" ?></div>
                    <div class="rtc-empty-state" id="remotePlaceholder">Đối phương chưa vào phòng hoặc chưa bật camera.</div>
                    <video id="remoteVideo" autoplay playsinline muted controls></video>
                </div>

                <div class="rtc-local-shell" id="localShell">
                    <div class="rtc-video-label">Bạn</div>
                    <div class="rtc-empty-state" id="localPlaceholder">Bật camera và micro để bắt đầu xem trước hình ảnh của bạn.</div>
                    <video id="localVideo" autoplay playsinline muted></video>
                </div>

                </div>
                <audio id="remoteAudio" autoplay></audio>
                <button type="button" class="btn btn-light" id="audioResume" hidden>Phát âm thanh đối phương</button>
                <div class="rtc-controls">
                    <button type="button" id="joinMedia" class="btn">Thiết lập camera</button>
                    <button type="button" id="background" class="btn btn-light">Nền ảo</button>
                    <button type="button" id="mic" class="btn btn-light">Micro</button>
                    <button type="button" id="cam" class="btn btn-light">Camera</button>
                    <button type="button" id="share" class="btn btn-light">Chia sẻ màn hình</button>
                    <a class="btn btn-danger" href="index.php">Rời phòng</a>
                </div>

                <?php if($isDoctor):?>
                <div class="telehealth-doctor-actions">
                    <button type="button" class="btn btn-light" id="recordOpen" aria-expanded="false" aria-controls="recordPanel">Mở bệnh án</button>
                    <form action="end.php" method="post" onsubmit="return confirm('Kết thúc phòng cho cả hai bên?')">
                        <?=csrf_field()?>
                        <input type="hidden" name="code" value="<?=e($roomCode)?>">
                        <button class="btn btn-danger">Kết thúc phòng</button>
                    </form>
                </div>
                <?php endif;?>
            </section>

            <aside class="rtc-chat-panel">
                <h3>Trò chuyện</h3>
                <div id="chatBox" class="rtc-chat-box" aria-live="polite"></div>
                <form id="chatForm" class="rtc-chat-form">
                    <label>Tin nhắn<textarea id="chatInput" maxlength="2000" rows="3"></textarea></label>
                    <button class="btn">Gửi</button>
                </form>
                <p id="chatError" role="status" class="small muted"></p>
            </aside>
            </div><!-- rtcWorkspace -->
        </div>
    </div>
</div>
<dialog id="backgroundDialog" class="rtc-background-dialog" aria-labelledby="bgTitle">
<h2 id="bgTitle">Xem trước camera và nền ảo</h2>
<video id="bgPreview" autoplay muted playsinline></video>
<label for="bgChoice">Chọn nền</label><select id="bgChoice"><option value="none">Không nền ảo</option><option value="blur">Làm mờ nhẹ</option><option value="strong">Làm mờ mạnh</option><option value="clinic">Phòng khám</option><option value="office">Văn phòng</option><option value="custom">Ảnh riêng</option></select>
<label for="bgFile">Ảnh riêng (JPEG, PNG, WebP; tối đa 8 MB)</label><input type="file" id="bgFile" accept="image/jpeg,image/png,image/webp">
<p id="bgStatus" role="status"></p><div class="preview-actions"><button type="button" class="btn btn-light" id="bgStart">Xem trước camera</button><button type="button" class="btn" id="bgApply" disabled>Áp dụng và bật camera</button><button type="button" class="btn btn-light" id="bgCancel">Hủy</button></div></dialog>
<script src="../assets/js/virtual-background.js?v=20261207-bgperf1"></script>
<script src="<?=e($chatUrl)?>/socket.io/socket.io.js"></script><script>window.clinicRTC=<?=json_encode(['url'=>$chatUrl,'token'=>$token,'ice'=>$ice,'uid'=>(int)$u['id'],'doctor'=>$isDoctor],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script><script src="../assets/js/webrtc.js?v=20261207-split2"></script><script>
(()=>{const workspace=document.getElementById('rtcWorkspace'),content=document.getElementById('rtcContent'),screen=document.getElementById('screenShell'),panel=document.getElementById('recordPanel'),open=document.getElementById('recordOpen'),frame=document.getElementById('recordFrame');
function layout(){const visible=screen.classList.contains('has-stream')||!!(panel&&!panel.hidden);workspace.classList.toggle('has-content',visible);document.getElementById('rtcRoom').classList.toggle('has-content',visible);content.hidden=!visible;}
if(open){open.addEventListener('click',()=>{if(!frame.getAttribute('src'))frame.src=frame.dataset.src;panel.hidden=false;open.setAttribute('aria-expanded','true');layout();});document.getElementById('recordClose').addEventListener('click',()=>{panel.hidden=true;open.setAttribute('aria-expanded','false');layout();open.focus();});}
new MutationObserver(layout).observe(screen,{attributes:true,attributeFilter:['class']});layout();
})();
</script><script>document.querySelectorAll('a[href]').forEach(a=>{const u=new URL(a.href,location.href);if(u.origin===location.origin && /\/(medical-records|prescriptions)\//.test(u.pathname)){a.target='_blank';a.rel='noopener noreferrer';}});</script><?php if($isDoctor)doctor_layout_end();else page_footer();?>
