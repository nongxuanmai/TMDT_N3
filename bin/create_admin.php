<?php
/**
 * Tạo (hoặc nâng quyền) tài khoản quản trị - dùng cho production thay cho tài khoản demo.
 *   php bin/create_admin.php email@domain.com "Họ Tên"
 * Mật khẩu được nhập ẩn từ bàn phím (hoặc biến môi trường ADMIN_PASSWORD), không ghi vào log.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
App\Core\App::boot($root);

$email = mb_strtolower(trim($argv[1] ?? ''));
$name = trim($argv[2] ?? 'Quản trị viên');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Cách dùng: php bin/create_admin.php email@domain.com \"Họ Tên\"\n");
    exit(1);
}
$pw = getenv('ADMIN_PASSWORD') ?: '';
if ($pw === '') {
    echo 'Mật khẩu (>= 12 ký tự, có chữ hoa, chữ thường, số): ';
    if (DIRECTORY_SEPARATOR === '/') {
        system('stty -echo');
        $pw = trim((string) fgets(STDIN));
        system('stty echo');
    } else {
        $pw = trim((string) fgets(STDIN));
    }
    echo "\n";
}
if (strlen($pw) < 12 || !preg_match('/[a-z]/', $pw) || !preg_match('/[A-Z]/', $pw) || !preg_match('/\d/', $pw)) {
    fwrite(STDERR, "Mật khẩu quá yếu cho tài khoản quản trị.\n");
    exit(1);
}
$hash = password_hash($pw, PASSWORD_DEFAULT);
$exists = App\Core\Database::value('SELECT id FROM users WHERE email = ?', [$email]);
if ($exists) {
    App\Core\Database::query("UPDATE users SET role = 'admin', status = 'active', password_hash = ?, auth_version = auth_version + 1 WHERE id = ?", [$hash, (int) $exists]);
    echo "Đã cập nhật $email thành admin.\n";
} else {
    App\Core\Database::insert('users', ['email' => $email, 'full_name' => $name, 'password_hash' => $hash, 'role' => 'admin', 'status' => 'active']);
    echo "Đã tạo admin $email.\n";
}
App\Services\AuditLog::record('user.create_admin_cli', 'user', (int) App\Core\Database::value('SELECT id FROM users WHERE email = ?', [$email]), ['email' => $email]);
