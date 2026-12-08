<?php
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
if(preg_match('~(?:^|/)(?:\.[^/]*|config|includes|services|repositories|scripts|chat-server|vendor|migrations)(?:/|$)|\.(?:sql|md|json|lock|log|bak)$|/(?:test_suite|router)\.php$~i',$path)){http_response_code(404);exit('Not found');}
return false;
