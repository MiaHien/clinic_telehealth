<?php
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
if(getenv('MAIL_ENABLED')!=='1')exit("MAIL_ENABLED=1 required\n");
$lock=fopen(sys_get_temp_dir().'/cliniccare-mail-worker.lock','c');if(!flock($lock,LOCK_EX|LOCK_NB))exit;
$rows=db()->query("SELECT n.*,u.email,u.status AS user_status FROM notifications n JOIN users u ON u.id=n.user_id WHERE n.channel='Email' AND n.status='Pending' ORDER BY n.id LIMIT 50")->fetchAll();
foreach($rows as $r){try{
 if($r['user_status']!=='active')throw new RuntimeException('inactive');
 $mail=new PHPMailer(true);$mail->isSMTP();$mail->Host=getenv('SMTP_HOST');$mail->Port=(int)(getenv('SMTP_PORT')?:587);$mail->SMTPAuth=true;$mail->Username=getenv('SMTP_USER');$mail->Password=getenv('SMTP_PASS');$mail->SMTPSecure=getenv('SMTP_SECURITY')==='ssl'?PHPMailer::ENCRYPTION_SMTPS:PHPMailer::ENCRYPTION_STARTTLS;$mail->Timeout=15;$mail->CharSet='UTF-8';$mail->setFrom(getenv('SMTP_FROM')?:getenv('SMTP_USER'),'ClinicCare Demo');
 $mail->addAddress(getenv('SMTP_TEST_TO')?:$r['email']);$mail->Subject=$r['subject'];$mail->Body=$r['message'];$mail->send();
 db()->prepare("UPDATE notifications SET status='Sent',sent_at=NOW(),error_message=NULL WHERE id=?")->execute([$r['id']]);
}catch(Throwable $e){db()->prepare("UPDATE notifications SET status='Failed',error_message='SMTP delivery failed' WHERE id=?")->execute([$r['id']]);}}
