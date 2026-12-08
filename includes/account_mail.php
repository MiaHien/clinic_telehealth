<?php
function account_link(int $id,string $email,string $purpose): void {
 if(getenv('MAIL_ENABLED')!=='1') throw new RuntimeException('Mail chưa cấu hình');
 $base=rtrim(getenv('APP_PUBLIC_URL')?:'', '/'); if(!filter_var($base,FILTER_VALIDATE_URL)||!in_array(parse_url($base,PHP_URL_SCHEME),['http','https'],true))throw new RuntimeException('APP_PUBLIC_URL chưa hợp lệ');
 require_once __DIR__.'/../vendor/autoload.php';
 $token=bin2hex(random_bytes(32)); $hash=hash('sha256',$token);
 db()->prepare("INSERT INTO account_tokens(token_hash,user_id,purpose,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE)) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)")->execute([$hash,$id,$purpose]);
 $mail=new \PHPMailer\PHPMailer\PHPMailer(true);$mail->isSMTP();$mail->Host=getenv('SMTP_HOST');$mail->Port=(int)(getenv('SMTP_PORT')?:587);$mail->SMTPAuth=true;$mail->Username=getenv('SMTP_USER');$mail->Password=getenv('SMTP_PASS');$mail->SMTPSecure=getenv('SMTP_SECURITY')==='ssl'?'ssl':'tls';$mail->Timeout=10;$mail->CharSet='UTF-8';$mail->setFrom(getenv('SMTP_USER'),'Clinic Care');$mail->addAddress(getenv('SMTP_TEST_TO')?:$email);$mail->Subject=$purpose==='activate'?'Kích hoạt tài khoản':'Đặt lại mật khẩu';$st=db()->prepare('SELECT auth_provider FROM users WHERE id=?');$st->execute([$id]);$route=$purpose==='activate'&&$st->fetchColumn()==='google'?'/oauth/invite.php?token=':'/reset.php?token=';$mail->Body="Liên kết có hiệu lực 30 phút: ".$base.$route.$token;$mail->send();
}
