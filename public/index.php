<?php
/**
 * Front controller - mọi request đi qua đây (xem public/.htaccess).
 */
declare(strict_types=1);

$root = dirname(__DIR__);

if (PHP_VERSION_ID < 80000) {
    http_response_code(500);
    exit('LUMIERE BEAUTY cần PHP >= 8.0 (hiện tại ' . PHP_VERSION . ').');
}
if (!is_file($root . '/vendor/autoload.php')) {
    http_response_code(500);
    exit('Thiếu vendor/autoload.php. Chạy "composer install" trong thư mục dự án (xem DOC_TRUOC.txt).');
}
require $root . '/vendor/autoload.php';

App\Core\App::boot($root);
$request = App\Core\Request::fromGlobals();
App\Core\Kernel::handle($request)->send();
