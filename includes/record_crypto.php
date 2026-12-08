<?php
declare(strict_types=1);

// enc2 = Base64(12-byte IV || 16-byte authentication tag || ciphertext).
// A distinct HKDF context separates the AES key from the legacy secretbox key.
function record_key(): string {
    $key = base64_decode(getenv('RECORD_KEY') ?: '', true);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('RECORD_KEY phải là khóa Base64 của 32 byte.');
    }
    return $key;
}

function record_aes_key(): string {
    if (!extension_loaded('openssl') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
        throw new RuntimeException('PHP cần OpenSSL hỗ trợ AES-256-GCM.');
    }
    return hash_hkdf('sha256', record_key(), 32, 'ClinicCare/medical-record/enc2/aes-256-gcm');
}

function record_encrypt(?string $v): ?string {
    if ($v === null) return null;
    // Each database field is TEXT (65535 bytes). Fail before any truncation.
    if (5 + 4 * (int)ceil((28 + strlen($v)) / 3) > 65535) {
        throw new RuntimeException('Nội dung bệnh án vượt dung lượng cho phép.');
    }
    $key = record_aes_key();
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($v, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'ClinicCare/medical-record/enc2', 16);
    if ($ciphertext === false || strlen($tag) !== 16) {
        throw new RuntimeException('Không thể mã hóa bệnh án.');
    }
    return 'enc2:' . base64_encode($iv . $tag . $ciphertext);
}

function record_decrypt(?string $v): ?string {
    if ($v === null) return null;
    if (str_starts_with($v, 'enc2:')) {
        $raw = base64_decode(substr($v, 5), true);
        if ($raw === false || strlen($raw) < 28) {
            throw new RuntimeException('Bệnh án AES không hợp lệ.');
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', record_aes_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'ClinicCare/medical-record/enc2');
        if ($plain === false) throw new RuntimeException('Không giải mã được bệnh án AES (khóa sai hoặc dữ liệu bị thay đổi).');
        return $plain;
    }
    if (str_starts_with($v, 'enc1:')) {
        // Legacy read only: optional native Sodium or optional Composer polyfill.
        // Never write new data with this format or treat encrypted data as plaintext.
        $raw = base64_decode(substr($v, 5), true);
        if ($raw === false || strlen($raw) < 40) throw new RuntimeException('Bệnh án cũ không hợp lệ.');
        $key = record_key();
        if (!function_exists('sodium_crypto_secretbox_open')) {
            $autoload = __DIR__ . '/../vendor/autoload.php';
            if (is_file($autoload)) require_once $autoload;
        }
        if (function_exists('sodium_crypto_secretbox_open')) {
            $plain = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), $key);
        } elseif (class_exists('ParagonIE_Sodium_Compat')) {
            $plain = ParagonIE_Sodium_Compat::crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), $key);
        } else {
            throw new RuntimeException('Có dữ liệu enc1 cũ. Cần Sodium hoặc sodium_compat chỉ để chuyển đổi; không đổi RECORD_KEY.');
        }
        if ($plain === false) throw new RuntimeException('Không giải mã được bệnh án cũ.');
        return $plain;
    }
    return $v; // Legacy plaintext seed, encrypted by the CLI migration.
}

function record_fields(array $r, array $fields = ['symptoms','diagnosis','treatment_plan','notes']): array {
    foreach ($fields as $f) if (array_key_exists($f, $r)) $r[$f] = record_decrypt($r[$f]);
    return $r;
}
