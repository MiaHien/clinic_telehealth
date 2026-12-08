<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/record_crypto.php';

$pdo = null;
try {
    record_aes_key();
    $pdo = db();
    $pdo->beginTransaction();
    $rows = $pdo->query('SELECT id,symptoms,diagnosis,treatment_plan,notes FROM medical_records FOR UPDATE')->fetchAll();
    $st = $pdo->prepare('UPDATE medical_records SET symptoms=?,diagnosis=?,treatment_plan=?,notes=?,updated_at=updated_at WHERE id=?');
    $counts = ['plaintext'=>0, 'enc1'=>0, 'enc2'=>0, 'null'=>0];
    $changed = 0;
    foreach ($rows as $r) {
        $values = [];
        $dirty = false;
        foreach (['symptoms','diagnosis','treatment_plan','notes'] as $f) {
            $x = $r[$f];
            if ($x === null) { $counts['null']++; $values[] = null; continue; }
            if (str_starts_with($x, 'enc2:')) {
                record_decrypt($x); // Verify key and authentication tag, never double encrypt.
                $counts['enc2']++; $values[] = $x; continue;
            }
            $kind = str_starts_with($x, 'enc1:') ? 'enc1' : 'plaintext';
            $values[] = record_encrypt(record_decrypt($x));
            $counts[$kind]++;
            $dirty = true;
        }
        if ($dirty) { $st->execute([...$values, $r['id']]); $changed++; }
    }
    $pdo->commit();
    printf("AES-256-GCM: %d records scanned; %d updated; %d plaintext fields encrypted; %d enc1 fields converted; %d enc2 fields verified.\n", count($rows), $changed, $counts['plaintext'], $counts['enc1'], $counts['enc2']);
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    // Avoid printing SQL details or patient data.
    fwrite(STDERR, 'Không chuyển đổi được; mọi thay đổi trong transaction đã rollback. ' . ($e instanceof PDOException ? 'Kiểm tra database và cấu hình PDO.' : ($e instanceof RuntimeException ? $e->getMessage() : 'Kiểm tra cấu hình PHP.')) . PHP_EOL);
    exit(1);
}
