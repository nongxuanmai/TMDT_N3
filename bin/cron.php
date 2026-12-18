<?php
/**
 * Tác vụ định kỳ (chạy mỗi 1-5 phút bằng Windows Task Scheduler, xem bin/cron.bat & docs/VAN_HANH.md):
 *  - đối soát các lần thanh toán còn pending của đơn sắp/đã quá hạn (VNPAY querydr nếu đã cấu hình);
 *  - hủy giữ hàng các đơn online quá hạn thanh toán (giải phóng tồn kho);
 *  - dọn token đặt lại mật khẩu & bộ đếm rate limit cũ.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
App\Core\App::boot($root);

$lock = fopen(App\Core\App::config('storage') . '/cache/cron.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    echo "Đang có tiến trình cron khác chạy.\n";
    exit(0);
}
$start = microtime(true);
$expired = App\Services\OrderService::expireOverdue();
App\Core\Database::query('DELETE FROM password_resets WHERE expires_at < NOW() - INTERVAL 1 DAY');
App\Core\Database::query('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]);
$msg = sprintf('[%s] cron: hết hạn %d đơn (%.2fs)', date('Y-m-d H:i:s'), $expired, microtime(true) - $start);
App\Core\Logger::info($msg);
echo $msg . "\n";
