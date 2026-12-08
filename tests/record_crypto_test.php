<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../includes/record_crypto.php';
function check(bool $ok, string $label): void { if (!$ok) throw new RuntimeException('FAIL '.$label); echo 'PASS '.$label.PHP_EOL; }
function rejects(callable $fn): bool { try { $fn(); return false; } catch (Throwable $e) { return true; } }
$key = base64_encode(random_bytes(32)); putenv('RECORD_KEY='.$key);
$sample='Bệnh án kiểm thử: tiếng Việt — 123';
$c=record_encrypt($sample); check(str_starts_with($c,'enc2:'),'AES envelope');
check(record_decrypt($c)===$sample,'Vietnamese round trip');
check(record_encrypt($sample)!==$c,'random IV');
check(record_decrypt(record_encrypt(''))==='','empty string round trip');
check(record_encrypt(null)===null && record_decrypt(null)===null,'null preservation');
check(record_decrypt($sample)===$sample,'legacy plaintext read');
$raw=base64_decode(substr($c,5));
foreach ([0=>'IV',12=>'tag',28=>'ciphertext'] as $idx=>$label) { $bad=$raw; $bad[$idx]=chr(ord($bad[$idx])^1); check(rejects(fn()=>record_decrypt('enc2:'.base64_encode($bad))), 'reject modified '.$label); }
check(rejects(fn()=>record_decrypt('enc2:bad!')),'reject malformed Base64');
check(rejects(fn()=>record_decrypt('enc2:'.base64_encode(str_repeat('x',27)))),'reject truncated envelope');
putenv('RECORD_KEY='.base64_encode(random_bytes(32)));check(rejects(fn()=>record_decrypt($c)),'wrong key rejected');
putenv('RECORD_KEY=invalid');check(rejects(fn()=>record_encrypt($sample)),'invalid key rejected');
putenv('RECORD_KEY='.$key);check(rejects(fn()=>record_encrypt(str_repeat('x',65535))),'TEXT overflow rejected');
if(function_exists('sodium_crypto_secretbox') && function_exists('sodium_crypto_secretbox_open')) { $n=random_bytes(24);$old='enc1:'.base64_encode($n.sodium_crypto_secretbox($sample,$n,record_key()));check(record_decrypt($old)===$sample,'legacy enc1 read');check(record_decrypt(record_encrypt(record_decrypt($old)))===$sample,'legacy enc1 to enc2 conversion'); } else { echo "SKIP legacy native Sodium (not available)\n"; }
