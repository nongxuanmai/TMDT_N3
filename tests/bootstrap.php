<?php
/**
 * Khởi tạo môi trường test: CSDL riêng beautyshop_test (không đụng CSDL dev hay CSDL khác),
 * PAYMENT_MODE=mock, AI không cấu hình. File .env.testing được sinh từ .env (giữ thông tin kết nối).
 */
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$envTesting = __DIR__ . '/.env.testing';
$src = is_file($root . '/.env') ? file_get_contents($root . '/.env') : file_get_contents($root . '/.env.example');
$overrides = [
    'APP_ENV' => 'development', 'APP_DEBUG' => 'false', 'APP_KEY' => 'test-key-' . str_repeat('x', 24),
    'DB_DATABASE' => 'beautyshop_test', 'PAYMENT_MODE' => 'mock', 'AI_PROVIDER' => 'none', 'AI_API_KEY' => '',
    'VNPAY_TMN_CODE' => '', 'VNPAY_HASH_SECRET' => '', 'VNPAY_API_URL' => '', 'MAIL_DRIVER' => 'log',
    'STORAGE_PATH' => sys_get_temp_dir() . '/lumiere-test-storage',
];
foreach ($overrides as $k => $v) {
    $src = preg_match("/^$k=.*$/m", $src) ? preg_replace("/^$k=.*$/m", "$k=$v", $src) : $src . "\n$k=$v";
}
file_put_contents($envTesting, $src);

App\Core\App::boot($root, $envTesting);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SESSION = [];
