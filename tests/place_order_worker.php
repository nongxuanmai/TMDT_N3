<?php
/** Tiến trình con cho test đặt hàng đồng thời: php place_order_worker.php <user_id> <sku_id> <qty> */
require __DIR__ . '/bootstrap.php';
[$_, $uid, $sku, $qty] = $argv;
$user = App\Core\Database::one('SELECT * FROM users WHERE id = ?', [(int) $uid]);
usleep(random_int(0, 20000));
try {
    $r = App\Services\OrderService::place($user, [
        'recipient_name' => 'Test', 'recipient_phone' => '0901234567', 'address_line' => '1 Test St',
        'province' => 'HCM', 'payment_method' => 'cod',
    ], bin2hex(random_bytes(16)), [(int) $sku => (int) $qty]);
    echo 'OK ' . $r['order']['order_code'];
} catch (App\Core\ValidationException $e) {
    echo 'REJECTED ' . $e->getMessage();
}
