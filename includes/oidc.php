<?php
function oidc_client(): \Google\Client {
 if(getenv('OIDC_ENABLED')!=='1'||!getenv('OIDC_CLIENT_ID')||!getenv('OIDC_CLIENT_SECRET'))throw new RuntimeException('Google chưa cấu hình');
 require_once __DIR__.'/../vendor/autoload.php';$c=new \Google\Client();$c->setClientId(getenv('OIDC_CLIENT_ID'));$c->setClientSecret(getenv('OIDC_CLIENT_SECRET'));$c->setRedirectUri(rtrim(getenv('APP_PUBLIC_URL'),'/').'/oauth/callback.php');$c->setScopes(['openid','email','profile']);$c->setPrompt('select_account');return $c;
}
function oidc_begin(string $intent,?string $invite=null):never{
 $c=oidc_client();$state=bin2hex(random_bytes(32));$nonce=bin2hex(random_bytes(32));$verifier=bin2hex(random_bytes(48));$_SESSION['oidc_flow']=compact('state','nonce','verifier','intent','invite')+['expires'=>time()+600];$c->setState($state);redirect($c->createAuthUrl().'&'.http_build_query(['nonce'=>$nonce,'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256']));
}
function oidc_finish(array $u):never{if($u['status']!=='active'||$u['auth_provider']!=='google'||!in_array($u['role'],['Doctor','Patient'],true))throw new RuntimeException('Không có quyền');login_user($u);audit_log((int)$u['id'],'OIDC_LOGIN','User',(int)$u['id']);redirect(APP_URL.($u['role']==='Doctor'?'/doctor/index.php':'/home.php'));}
