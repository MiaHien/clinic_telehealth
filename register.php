<?php
require_once __DIR__.'/includes/bootstrap.php';
require_once __DIR__.'/includes/layout.php';
require_once __DIR__.'/includes/oidc.php';
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{oidc_begin('register');}catch(Throwable $e){
        error_log('ClinicCare OIDC start failed: '.get_class($e));
        $error='Không thể kết nối Google. Kiểm tra OIDC_ENABLED, Client ID, Client Secret, APP_PUBLIC_URL và thư viện Composer.';
    }
}
page_header('Tạo tài khoản');
?>
<div class="auth-wrapper"><div class="auth-card">
<div style="text-align:center;margin-bottom:22px"><h1>Tạo tài khoản</h1><p class="muted">Đăng ký tài khoản người bệnh bằng Google.</p></div>
<?php if($error):?><p class="auth-error" role="alert"><?=e($error)?></p><?php endif;?>
<?php if(getenv('OIDC_ENABLED')==='1'):?>
<form method="post" action="<?=e(APP_URL)?>/register.php"><?=csrf_field()?>
<button type="submit" class="btn btn-lg" style="width:100%">Đăng ký bằng Google</button>
</form><?php else:?><p class="auth-error">Đăng ký Google chưa được cấu hình.</p><?php endif;?>
<div style="margin-top:20px;text-align:center">Đã có tài khoản? <a href="<?=e(APP_URL)?>/login.php?role=Patient">Đăng nhập</a></div>
</div></div><?php page_footer();?>
