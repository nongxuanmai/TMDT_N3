<?php
/**
 * Cài đặt CSDL cho LUMIERE BEAUTY.
 *
 *   php bin/install.php            -> tạo CSDL riêng (DB_DATABASE), tạo bảng, nạp dữ liệu demo
 *                                     (nếu CSDL đã có bảng: chỉ nâng cấp lược đồ, giữ nguyên dữ liệu)
 *   php bin/install.php --fresh    -> xóa & tạo lại CÁC BẢNG CỦA DỰ ÁN trong CSDL đó (không đụng CSDL khác)
 *   php bin/install.php --no-seed  -> chỉ tạo bảng
 *   php bin/install.php --fresh --demo-only -> chỉ dữ liệu demo, không nhập database/du_lieu_that
 *
 * Script chỉ thao tác trên CSDL ghi trong DB_DATABASE (mặc định beautyshop_lumiere).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$args = array_slice($argv, 1);
$fresh = in_array('--fresh', $args, true);
$noSeed = in_array('--no-seed', $args, true);
$envFile = $root . '/.env';
foreach ($args as $a) {
    if (str_starts_with($a, '--env=')) {
        $envFile = substr($a, 6);
    }
}

// 1) .env + APP_KEY
if (!is_file($envFile)) {
    copy($root . '/.env.example', $envFile);
    echo "[+] Đã tạo .env từ .env.example\n";
}
$envText = file_get_contents($envFile);
if (preg_match('/^APP_KEY=\s*$/m', $envText)) {
    $key = 'base64:' . base64_encode(random_bytes(32));
    $envText = preg_replace('/^APP_KEY=\s*$/m', 'APP_KEY=' . $key, $envText);
    file_put_contents($envFile, $envText);
    echo "[+] Đã sinh APP_KEY ngẫu nhiên trong .env\n";
}

App\Core\App::boot($root, $envFile);
$cfg = App\Core\App::config('db');
$dbName = $cfg['database'];
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName)) {
    fwrite(STDERR, "Tên CSDL không hợp lệ: $dbName\n");
    exit(1);
}

// 2) Tạo CSDL riêng
try {
    $server = App\Core\Database::connect(false);
} catch (PDOException $e) {
    // XAMPP mặc định chạy MySQL cổng 3306: .env đang để cổng khác mà 3306 kết nối được -> tự sửa .env rồi chạy lại
    if ((int) $cfg['port'] !== 3306 && !in_array('--no-port-fallback', $args, true)) {
        try {
            new PDO("mysql:host={$cfg['host']};port=3306;charset=utf8mb4", (string) $cfg['username'], (string) $cfg['password'], [PDO::ATTR_TIMEOUT => 3]);
            file_put_contents($envFile, preg_replace('/^DB_PORT=.*$/m', 'DB_PORT=3306', (string) file_get_contents($envFile)));
            echo "[i] MySQL không chạy ở cổng {$cfg['port']} nhưng chạy ở cổng 3306 -> đã sửa DB_PORT=3306 trong .env\n";
            passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . implode(' ', array_map('escapeshellarg', array_merge($args, ['--no-port-fallback']))), $code);
            exit($code);
        } catch (PDOException) {
            // giữ nguyên thông báo lỗi bên dưới
        }
    }
    fwrite(STDERR, "[!] Không kết nối được MySQL tại {$cfg['host']}:{$cfg['port']} - " . $e->getMessage() . "\n");
    fwrite(STDERR, "    Kiểm tra XAMPP đã bật MySQL và DB_HOST/DB_PORT trong .env khớp cổng MySQL (xem my.ini).\n");
    exit(1);
}
$server->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
echo "[+] CSDL `$dbName` sẵn sàng (" . $server->query('SELECT VERSION()')->fetchColumn() . ")\n";

$pdo = App\Core\Database::pdo();
$hasTables = (bool) $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
$sql = file_get_contents($root . '/database/schema.sql');
$sql = preg_replace('/^--.*$/m', '', $sql);
$statements = array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)));

if ($hasTables && !$fresh) {
    // Nâng cấp KHÔNG mất dữ liệu: thêm bảng/cột mới của các phiên bản sau.
    $pdo->exec('ALTER TABLE products ADD COLUMN IF NOT EXISTS source_url VARCHAR(500) NULL AFTER texture');
    $pdo->exec('ALTER TABLE banners ADD COLUMN IF NOT EXISTS show_text TINYINT(1) NOT NULL DEFAULT 0 AFTER cta_label');
    $pdo->exec("ALTER TABLE banners MODIFY position ENUM('hero','side','promo','campaign','event','brand') NOT NULL DEFAULT 'hero'");
    foreach ($statements as $stmt) {
        if (stripos($stmt, 'CREATE TABLE IF NOT EXISTS') === 0) {
            $pdo->exec($stmt);
        }
    }
    $added = 0;
    $veloria = false;
    require $root . '/database/seed.php';
    if (!App\Core\App::isProduction()
        && !(int) $pdo->query("SELECT COUNT(*) FROM banners WHERE position IN ('campaign','event','brand')")->fetchColumn()) {
        $added = seed_home_banners(['campaign', 'event', 'brand']);
    }
    $veloria = seed_veloria();
    echo "[+] CSDL `$dbName` đã có dữ liệu -> đã nâng cấp lược đồ (giữ nguyên dữ liệu)"
        . ($added ? ", thêm $added banner trang chủ" : '')
        . ($veloria ? ', thêm sản phẩm trưng bày 3D "Son thỏi Veloria Luxury Lipstick"' : '') . ".\n";
    echo "    Muốn tạo lại toàn bộ dữ liệu demo: php bin/install.php --fresh\n";
    exit(0);
}

// 3) Lược đồ
foreach ($statements as $stmt) {
    $pdo->exec($stmt);
}
echo "[+] Đã tạo các bảng\n";

if ($noSeed) {
    echo "Xong (không nạp dữ liệu demo). Tạo admin: php bin/create_admin.php\n";
    exit(0);
}
if (App\Core\App::isProduction()) {
    echo "[i] APP_ENV=production: KHÔNG nạp tài khoản demo. Tạo admin bằng: php bin/create_admin.php\n";
    require $root . '/database/seed.php';
    seed_catalog_only();
    exit(0);
}

require $root . '/database/seed.php';
$summary = seed_all();
echo "[+] Đã nạp dữ liệu demo: " . json_encode($summary, JSON_UNESCAPED_UNICODE) . "\n";
// Dữ liệu sản phẩm hãng thật đóng kèm dự án (database/du_lieu_that) -> nhập luôn, ẩn sản phẩm demo hư cấu
$realDir = $root . '/database/du_lieu_that';
if (!in_array('--demo-only', $args, true) && is_file($realDir . '/manifest.json')) {
    $imp = new App\Services\DataImporter($realDir, true);
    if ($imp->validate()) {
        $st = $imp->import(false, true);
        echo "[+] Đã nhập dữ liệu sản phẩm thật: " . json_encode(array_filter($st), JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "[!] Gói database/du_lieu_that có lỗi, bỏ qua:\n  - " . implode("\n  - ", array_slice($imp->errors, 0, 10)) . "\n";
    }
}
echo "\n";
echo "Tài khoản demo (CHỈ dùng khi phát triển):\n";
foreach (DEMO_ACCOUNTS as $acc) {
    printf("  %-14s %-28s mật khẩu: %s\n", $acc[2], $acc[0], DEMO_PASSWORD);
}
echo "\nMở: " . (App\Core\App::config('url') ?: 'http://localhost:8088/beautyshop/public') . "/\n";
