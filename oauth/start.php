<?php
require_once __DIR__.'/../includes/bootstrap.php';require_once __DIR__.'/../includes/oidc.php';if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}verify_csrf();$intent=$_POST['intent']??'';if(!in_array($intent,['login','staff','register'],true)){http_response_code(400);exit;}oidc_begin($intent);
