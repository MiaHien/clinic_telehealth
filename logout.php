<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    db()->prepare('UPDATE users SET auth_version=auth_version+1 WHERE id=?')->execute([current_user()['id']]);
    audit_log((int)current_user()['id'], 'LOGOUT', 'User', (int)current_user()['id'], 'Success');
}

logout_user();
flash('Bạn đã đăng xuất khỏi hệ thống thành công.', 'info');
redirect('index.php');
