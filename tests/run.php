<?php
/**
 * Bộ kiểm thử tự động (Khải điều phối). Chạy:
 *   php tests/run.php                                   -> test nghiệp vụ trên CSDL beautyshop_test
 *   php tests/run.php --http=http://localhost:8088/beautyshop/public   -> thêm test HTTP qua Apache (CSDL dev)
 * Không cần PHPUnit. Mỗi test in PASS/FAIL; mã thoát khác 0 nếu có lỗi.
 */
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\AI\AdvisorService;
use App\AI\AiProviderFactory;
use App\AI\AiProviderInterface;
use App\AI\AiProviderException;
use App\Core\App;
use App\Core\Auth;
use App\Core\Database as DB;
use App\Core\ValidationException;
use App\Payment\GatewayResult;
use App\Payment\MockPaymentGateway;
use App\Payment\PaymentGatewayFactory;
use App\Payment\PaymentService;
use App\Payment\VnpayPaymentGateway;
use App\Services\AuthService;
use App\Services\CartService;
use App\Services\GlbValidator;
use App\Services\OrderService;

$httpBase = null;
foreach ($argv as $a) {
    if (str_starts_with($a, '--http=')) {
        $httpBase = rtrim(substr($a, 7), '/');
    }
}

$results = ['pass' => 0, 'fail' => 0, 'failed' => []];
function check(string $name, callable $fn): void
{
    global $results;
    try {
        $fn();
        $results['pass']++;
        echo "  \033[32mPASS\033[0m $name\n";
    } catch (Throwable $e) {
        $results['fail']++;
        $results['failed'][] = $name;
        echo "  \033[31mFAIL\033[0m $name\n       → " . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    }
}
function ok(bool $cond, string $msg = 'điều kiện sai'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}
function eq(mixed $a, mixed $b, string $msg = ''): void
{
    if ($a !== $b) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'mong đợi ' . var_export($b, true) . ', nhận ' . var_export($a, true));
    }
}
function throwsValidation(callable $fn, string $msg = 'phải từ chối'): string
{
    try {
        $fn();
    } catch (ValidationException $e) {
        return $e->getMessage();
    }
    throw new RuntimeException($msg);
}
function stock(string $code): array
{
    return DB::one('SELECT stock_on_hand AS h, stock_reserved AS r FROM product_skus WHERE sku_code = ?', [$code]);
}
function user(string $email): array
{
    return DB::one('SELECT * FROM users WHERE email = ?', [$email]);
}
function ship(string $method = 'cod'): array
{
    return ['recipient_name' => 'Khách Test', 'recipient_phone' => '0901234567', 'address_line' => '12 Lê Lợi', 'province' => 'Hà Nội', 'payment_method' => $method];
}
function skuId(string $code): int
{
    return (int) DB::value('SELECT id FROM product_skus WHERE sku_code = ?', [$code]);
}
function newToken(): string
{
    return bin2hex(random_bytes(16));
}
function attemptFor(array $order): array
{
    // tạo attempt như PaymentService::start nhưng không qua rate limit/HTTP
    $txn = $order['order_code'] . 'T' . (1 + (int) DB::value('SELECT COUNT(*) FROM payment_attempts WHERE order_id = ?', [(int) $order['id']]));
    $id = DB::insert('payment_attempts', [
        'order_id' => (int) $order['id'], 'gateway' => 'mock', 'environment' => 'mock', 'txn_ref' => $txn,
        'amount' => (int) $order['grand_total'], 'status' => 'pending', 'expires_at' => date('Y-m-d H:i:s', time() + 900),
        'gateway_create_date' => date('YmdHis'),
    ]);
    return DB::one('SELECT * FROM payment_attempts WHERE id = ?', [$id]);
}

echo "== Khởi tạo CSDL test từ đầu (beautyshop_test) ==\n";
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/install.php') . ' --fresh --demo-only --env=' . escapeshellarg(__DIR__ . '/.env.testing') . ' 2>&1';
$out = shell_exec($cmd);
check('Cài đặt CSDL + seed từ đầu', function () use ($out) {
    ok(str_contains((string) $out, 'Đã nạp dữ liệu demo'), "install output: $out");
    eq((int) DB::value('SELECT COUNT(*) FROM products'), 31, 'số sản phẩm (30 + son Veloria trưng bày 3D)');
    ok((int) DB::value("SELECT COUNT(*) FROM product_models pm JOIN products p ON p.id = pm.product_id WHERE p.slug = 'son-thoi-veloria-luxury-lipstick'") === 1, 'có mô hình 3D Veloria');
    ok((int) DB::value("SELECT COUNT(*) FROM products WHERE status='discontinued'") >= 1, 'có SP ngừng bán');
    ok((int) DB::value('SELECT COUNT(*) FROM product_skus WHERE stock_on_hand = 0') >= 2, 'có SKU hết hàng');
    ok((int) DB::value('SELECT COUNT(*) FROM orders WHERE is_test = 0') === 0, 'đơn demo phải gắn is_test');
    eq(DB::value("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'"), 'InnoDB');
});

echo "\n== Tài khoản & phân quyền ==\n";
check('Đăng ký công khai luôn là customer (bỏ qua role=admin)', function () {
    $u = AuthService::register(['email' => 'hacker@example.com', 'full_name' => 'Hacker', 'password' => 'Abc12345', 'password_confirmation' => 'Abc12345', 'role' => 'admin']);
    eq($u['role'], 'customer');
    ok(password_verify('Abc12345', $u['password_hash']) && !str_contains($u['password_hash'], 'Abc12345'), 'mật khẩu phải được băm');
});
check('Đăng nhập sai bị giới hạn sau 5 lần', function () {
    for ($i = 0; $i < 5; $i++) {
        throwsValidation(fn () => AuthService::attempt('mai@example.com', 'sai-mat-khau', '10.0.0.9'));
    }
    $m = throwsValidation(fn () => AuthService::attempt('mai@example.com', 'Demo@123456', '10.0.0.9'), 'lần 6 phải bị chặn kể cả đúng mật khẩu');
    ok(str_contains($m, 'quá nhiều'), $m);
});
check('Tài khoản bị khóa không đăng nhập được', function () {
    $m = throwsValidation(fn () => AuthService::attempt('locked@example.com', 'Demo@123456', '10.0.0.10'));
    ok(str_contains($m, 'khóa'), $m);
});
check('Phiên còn hiệu lực bị chặn khi tài khoản bị khóa / đổi mật khẩu', function () {
    $_SESSION = [];
    AuthService::attempt('huyen@example.com', 'Demo@123456', '10.0.0.11');
    Auth::forget();
    ok(Auth::check(), 'đăng nhập được');
    DB::query("UPDATE users SET status = 'locked' WHERE email = 'huyen@example.com'");
    Auth::forget();
    ok(!Auth::check(), 'phải bị đăng xuất khi bị khóa');
    DB::query("UPDATE users SET status = 'active' WHERE email = 'huyen@example.com'");
    AuthService::attempt('huyen@example.com', 'Demo@123456', '10.0.0.11');
    $oldVersion = $_SESSION['auth_version'];
    DB::query("UPDATE users SET auth_version = auth_version + 1 WHERE email = 'huyen@example.com'");
    Auth::forget();
    ok(!Auth::check(), 'phiên cũ mất hiệu lực khi auth_version tăng');
    $_SESSION = [];
    Auth::forget();
});
check('Đổi mật khẩu cần mật khẩu cũ đúng', function () {
    $u = user('hacker@example.com');
    throwsValidation(fn () => AuthService::changePassword((int) $u['id'], 'sai', 'NewPass123', 'NewPass123'));
    AuthService::changePassword((int) $u['id'], 'Abc12345', 'NewPass123', 'NewPass123');
    ok(password_verify('NewPass123', user('hacker@example.com')['password_hash']));
    $_SESSION = [];
    Auth::forget();
});
check('Ma trận quyền: nhân viên không vượt quyền', function () {
    ok(Auth::can('catalog.manage', user('catalog@lumiere.local')));
    ok(!Auth::can('orders.manage', user('catalog@lumiere.local')));
    ok(!Auth::can('users.manage', user('catalog@lumiere.local')));
    ok(Auth::can('orders.manage', user('order@lumiere.local')));
    ok(!Auth::can('catalog.manage', user('order@lumiere.local')));
    ok(!Auth::can('admin.access', user('mai@example.com')));
    ok(Auth::can('users.manage', user('admin@lumiere.local')));
});
check('Quên mật khẩu: token 1 lần, có hạn dùng, chỉ lưu hash', function () {
    AuthService::requestReset('mai@example.com', '10.0.0.12');
    $files = glob(App::config('storage') . '/mail/*.txt');
    usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
    preg_match('/token=([a-f0-9]{64})/', file_get_contents($files[0]), $m);
    ok(!empty($m[1]), 'email phải chứa link');
    ok(!DB::value('SELECT 1 FROM password_resets WHERE token_hash = ?', [$m[1]]), 'không lưu token gốc');
    AuthService::resetPassword($m[1], 'Reset1234', 'Reset1234');
    throwsValidation(fn () => AuthService::resetPassword($m[1], 'Again1234', 'Again1234'), 'token dùng lại phải bị từ chối');
    DB::query("UPDATE users SET password_hash = ? WHERE email = 'mai@example.com'", [password_hash('Demo@123456', PASSWORD_DEFAULT)]);
});

echo "\n== Giỏ hàng, mã giảm giá, đặt hàng, tồn kho ==\n";
check('Giỏ hàng tính giá/giảm giá/phí ship ở server', function () {
    $_SESSION = [];
    CartService::add(skuId('LB009-1'), 1);          // 289.000
    $s = CartService::summary();
    eq($s['subtotal'], 289000);
    eq($s['shipping'], 30000);
    CartService::setCoupon('WELCOME10');
    $s = CartService::summary();
    eq($s['discount'], 28900);
    eq($s['total'], 289000 - 28900 + 30000);
    CartService::add(skuId('LB009-2'), 1);          // +489.000 => miễn ship
    $s = CartService::summary();
    eq($s['discount'], 50000, 'giảm tối đa 50K');
    eq($s['shipping'], 0);
    $_SESSION = [];
});
check('Không thêm SKU hết hàng / sản phẩm ngừng bán / vượt tồn kho', function () {
    $_SESSION = [];
    throwsValidation(fn () => CartService::add(skuId('LB005-1'), 1));       // tồn 0
    throwsValidation(fn () => CartService::add(skuId('LB016-1'), 1));       // ngừng bán
    throwsValidation(fn () => CartService::add(skuId('LB023-2'), 3));       // còn 2
    CartService::add(skuId('LB023-2'), 2);
    eq(CartService::count(), 2);
    $_SESSION = [];
});
check('Đặt hàng COD: lưu snapshot giá/SKU, trừ kho đúng 1 lần dù gửi lặp', function () {
    $u = user('mai@example.com');
    $before = stock('LB006-1');
    $token = newToken();
    $r1 = OrderService::place($u, ship() + ['grand_total' => 1, 'subtotal' => 1], $token, [skuId('LB006-1') => 2]);
    $r2 = OrderService::place($u, ship(), $token, [skuId('LB006-1') => 2]);
    ok($r1['created'] && !$r2['created'], 'lần 2 không tạo mới');
    eq($r1['order']['id'], $r2['order']['id']);
    eq((int) $r1['order']['grand_total'], 259000 * 2 + 0, 'không tin giá từ form (đơn ≥500K miễn ship)');
    eq(stock('LB006-1')['h'], $before['h'] - 2);
    $it = DB::one('SELECT * FROM order_items WHERE order_id = ?', [(int) $r1['order']['id']]);
    eq((int) $it['unit_price'], 259000);
    eq($it['sku_code'], 'LB006-1');
});
check('Đặt hàng biến thể: mua đúng SKU đã chọn, không mua nhầm mặc định', function () {
    $u = user('mai@example.com');
    $r = OrderService::place($u, ship(), newToken(), [skuId('LB023-2') => 1]);
    $it = DB::one('SELECT * FROM order_items WHERE order_id = ?', [(int) $r['order']['id']]);
    eq($it['variant_name'], '02 Hồng Đất');
});
check('Đặt hàng đồng thời cho món cuối cùng: chỉ 1 đơn thành công', function () {
    $sku = skuId('LB023-2');
    DB::query('UPDATE product_skus SET stock_on_hand = stock_reserved + 1 WHERE id = ?', [$sku]);
    $ids = [(int) user('mai@example.com')['id'], (int) user('huyen@example.com')['id'], (int) user('hacker@example.com')['id'], (int) user('admin@lumiere.local')['id']];
    $procs = [];
    foreach ($ids as $uid) {
        $procs[] = proc_open([PHP_BINARY, __DIR__ . '/place_order_worker.php', (string) $uid, (string) $sku, '1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $outs[] = $pipes;
    }
    $res = [];
    foreach ($procs as $i => $p) {
        $res[] = stream_get_contents($outs[$i][1]) . stream_get_contents($outs[$i][2]);
        proc_close($p);
    }
    $okCount = count(array_filter($res, fn ($r) => str_starts_with($r, 'OK')));
    eq($okCount, 1, 'số đơn thành công (' . implode(' | ', $res) . ')');
    $s = DB::one('SELECT stock_on_hand - stock_reserved AS a FROM product_skus WHERE id = ?', [$sku]);
    eq((int) $s['a'], 0, 'tồn khả dụng không âm');
});
check('Khách hủy đơn COD chờ xác nhận: hoàn kho đúng 1 lần', function () {
    $u = user('mai@example.com');
    $before = stock('LB003-1');
    $r = OrderService::place($u, ship(), newToken(), [skuId('LB003-1') => 3]);
    eq(stock('LB003-1')['h'], $before['h'] - 3);
    OrderService::cancelByCustomer($r['order']['order_code'], (int) $u['id']);
    eq(stock('LB003-1')['h'], $before['h']);
    throwsValidation(fn () => OrderService::cancelByCustomer($r['order']['order_code'], (int) $u['id']));
    eq(stock('LB003-1')['h'], $before['h'], 'không hoàn 2 lần');
});
check('Khách không hủy/xem được đơn của người khác', function () {
    $o = DB::one("SELECT o.* FROM orders o JOIN users u ON u.id=o.user_id WHERE u.email='mai@example.com' LIMIT 1");
    $other = user('huyen@example.com');
    ok(OrderService::findForCustomer($o['order_code'], (int) $other['id']) === null);
    throwsValidation(fn () => OrderService::cancelByCustomer($o['order_code'], (int) $other['id']));
});
check('Quy trình trạng thái nhân viên được kiểm soát', function () {
    $u = user('mai@example.com');
    $staff = user('order@lumiere.local');
    $r = OrderService::place($u, ship(), newToken(), [skuId('LB007-1') => 1]);
    $id = (int) $r['order']['id'];
    throwsValidation(fn () => OrderService::staffTransition($id, 'completed', $staff), 'không nhảy cóc pending→completed');
    OrderService::staffTransition($id, 'confirmed', $staff);
    throwsValidation(fn () => OrderService::cancelByCustomer($r['order']['order_code'], (int) $u['id']), 'khách không hủy khi đã xác nhận');
    OrderService::staffTransition($id, 'shipping', $staff);
    OrderService::staffTransition($id, 'completed', $staff);
    eq(OrderService::find($id)['payment_status'], 'paid', 'COD hoàn tất => đã thu tiền');
    throwsValidation(fn () => OrderService::staffTransition($id, 'cancelled', $staff), 'không hủy đơn đã hoàn tất');
});

echo "\n== Thanh toán (mock + adapter VNPAY) ==\n";
$online = function (string $code = 'LB010-1', int $qty = 1): array {
    $r = OrderService::place(user('huyen@example.com'), ship('online'), newToken(), [skuId($code) => $qty]);
    return $r['order'];
};
check('Đơn online giữ hàng (reserved), chưa trừ on_hand', function () use ($online) {
    $b = stock('LB011-1');
    $o = $online('LB011-1', 2);
    eq($o['status'], 'awaiting_payment');
    eq(stock('LB011-1')['r'], $b['r'] + 2);
    eq(stock('LB011-1')['h'], $b['h']);
});
check('Mock thành công → đã thanh toán, trừ kho; callback lặp không trừ thêm', function () use ($online) {
    $b = stock('LB012-1');
    $o = $online('LB012-1', 1);
    $a = attemptFor($o);
    $payload = MockPaymentGateway::signedPayload($a['txn_ref'], (int) $a['amount'], 'success');
    eq(PaymentService::handleCallback('mock', $payload, 'mock'), 'applied_success');
    eq(PaymentService::handleCallback('mock', $payload, 'mock'), 'duplicate');
    $o2 = OrderService::find((int) $o['id']);
    eq($o2['payment_status'], 'paid');
    eq($o2['status'], 'pending');
    eq(stock('LB012-1')['h'], $b['h'] - 1);
    eq(stock('LB012-1')['r'], $b['r']);
    eq(PaymentService::ipnResponse('duplicate')['RspCode'], '02');
});
check('Sự kiện thất bại cũ đến sau không đảo ngược giao dịch thành công', function () use ($online) {
    $o = $online('LB013-1');
    $a = attemptFor($o);
    PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a['txn_ref'], (int) $a['amount'], 'success'), 'mock');
    eq(PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a['txn_ref'], (int) $a['amount'], 'failed', time() - 100), 'mock'), 'stale_ignored');
    eq(DB::value('SELECT status FROM payment_attempts WHERE id = ?', [(int) $a['id']]), 'succeeded');
    eq(OrderService::find((int) $o['id'])['payment_status'], 'paid');
});
check('Mock thất bại/hủy/hết hạn/pending: không trừ kho, cho thanh toán lại', function () use ($online) {
    foreach (['failed', 'cancelled', 'expired', 'pending'] as $res) {
        $b = stock('LB014-1');
        $o = $online('LB014-1');
        $a = attemptFor($o);
        $out = PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a['txn_ref'], (int) $a['amount'], $res), 'mock');
        eq($out, $res === 'pending' ? 'pending' : 'applied_failure', $res);
        $o2 = OrderService::find((int) $o['id']);
        eq($o2['status'], 'awaiting_payment', $res);
        eq(stock('LB014-1')['h'], $b['h'], "on_hand $res");
        // thanh toán lại bằng lần thử mới
        $a2 = attemptFor($o2);
        eq(PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a2['txn_ref'], (int) $a2['amount'], 'success'), 'mock'), 'applied_success', "retry sau $res");
    }
});
check('Chữ ký sai / sai số tiền / sai mã giao dịch bị từ chối', function () use ($online) {
    $o = $online('LB015-1');
    $a = attemptFor($o);
    $p = MockPaymentGateway::signedPayload($a['txn_ref'], (int) $a['amount'], 'success');
    $bad = $p;
    $bad['mock_sig'] = str_repeat('0', 64);
    eq(PaymentService::handleCallback('mock', $bad, 'mock'), 'invalid_signature');
    $tamper = $p;
    $tamper['mock_amount'] = '1000';
    eq(PaymentService::handleCallback('mock', $tamper, 'mock'), 'invalid_signature', 'sửa số tiền làm hỏng chữ ký');
    eq(PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a['txn_ref'], 1000, 'success'), 'mock'), 'invalid_amount', 'chữ ký đúng nhưng số tiền khác');
    eq(PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload('LBKHONGTONTAIT1', 1000, 'success'), 'mock'), 'not_found');
    eq(OrderService::find((int) $o['id'])['payment_status'], 'unpaid');
    eq(PaymentService::ipnResponse('invalid_signature')['RspCode'], '97');
    eq(PaymentService::ipnResponse('invalid_amount')['RspCode'], '04');
    eq(PaymentService::ipnResponse('not_found')['RspCode'], '01');
});
check('Hết hạn giữ hàng → giải phóng; tiền về muộn → cần đối soát, không trừ kho', function () use ($online) {
    $b = stock('LB017-1');
    $o = $online('LB017-1');
    $a = attemptFor($o);
    DB::query('UPDATE orders SET reserved_until = NOW() - INTERVAL 1 HOUR WHERE id = ?', [(int) $o['id']]);
    ok(OrderService::expireOverdue((int) $o['id']) === 1, 'phải hết hạn 1 đơn');
    eq(OrderService::find((int) $o['id'])['status'], 'expired');
    eq(stock('LB017-1')['r'], $b['r'], 'đã giải phóng giữ hàng');
    eq(OrderService::expireOverdue((int) $o['id']), 0, 'không chạy lại');
    $out = PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a['txn_ref'], (int) $a['amount'], 'success'), 'mock');
    eq($out, 'late_needs_review');
    $o2 = OrderService::find((int) $o['id']);
    eq($o2['payment_status'], 'needs_review');
    eq($o2['status'], 'expired', 'không tự khôi phục đơn');
    eq(stock('LB017-1')['h'], $b['h'], 'không tự trừ kho');
    PaymentService::resolveReview((int) $o['id'], 'accept', user('admin@lumiere.local'), 'test');
    $o3 = OrderService::find((int) $o['id']);
    eq([$o3['status'], $o3['payment_status'], $o3['stock_state']], ['pending', 'paid', 'committed']);
    eq(stock('LB017-1')['h'], $b['h'] - 1);
});
check('Hai lần thử cùng thành công → lần sau đánh dấu thanh toán trùng', function () use ($online) {
    $o = $online('LB019-1');
    $a1 = attemptFor($o);
    $a2 = attemptFor($o);
    PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a1['txn_ref'], (int) $a1['amount'], 'success'), 'mock');
    eq(PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a2['txn_ref'], (int) $a2['amount'], 'success'), 'mock'), 'double_payment_review');
    eq((int) DB::value('SELECT needs_review FROM payment_attempts WHERE id = ?', [(int) $a2['id']]), 1);
});
check('Hủy đơn đã thanh toán → chờ hoàn tiền, hoàn kho 1 lần', function () use ($online) {
    $b = stock('LB021-1');
    $o = $online('LB021-1');
    $a = attemptFor($o);
    PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($a['txn_ref'], (int) $a['amount'], 'success'), 'mock');
    OrderService::staffTransition((int) $o['id'], 'cancelled', user('order@lumiere.local'), 'test');
    $o2 = OrderService::find((int) $o['id']);
    eq($o2['payment_status'], 'refund_pending');
    eq(stock('LB021-1')['h'], $b['h']);
    eq(OrderService::find((int) $o['id'])['stock_state'], 'released');
});
check('Chế độ thanh toán chỉ do cấu hình server; production vô hiệu mock', function () {
    eq(PaymentGatewayFactory::mode(), 'mock');
    ok(PaymentGatewayFactory::byName('vnpay') === null, 'ở mock, callback VNPAY bị từ chối');
    App::setConfig('payment.mode', 'sandbox');
    ok(PaymentGatewayFactory::byName('mock') === null, 'ở sandbox, callback mock bị từ chối');
    ok(PaymentGatewayFactory::active() === null, 'sandbox chưa có TMN/secret => không bật online');
    App::setConfig('payment.mode', 'mock');
    App::setConfig('env', 'production');
    ok(PaymentGatewayFactory::active() === null && PaymentGatewayFactory::byName('mock') === null, 'production phải tắt mock');
    App::setConfig('env', 'development');
});
check('VNPAY: ký URL thanh toán & xác thực callback đúng thuật toán HMAC-SHA512', function () {
    $cfg = App::config('payment.vnpay');
    $cfg = array_merge($cfg, ['tmn_code' => 'TESTCODE', 'hash_secret' => 'SECRETFORUNITTESTONLY', 'payment_url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html', 'api_url' => '', 'return_url' => 'http://localhost/r']);
    $g = new VnpayPaymentGateway($cfg, 'sandbox');
    $url = $g->createPaymentUrl(['order_code' => 'LB261127ABCDE'], ['amount' => 489000, 'txn_ref' => 'LB261127ABCDET1', 'gateway_create_date' => '20261127100000', 'expires_at' => '2026-11-27 10:15:00'], '127.0.0.1');
    parse_str(parse_url($url, PHP_URL_QUERY), $q);
    eq($q['vnp_Amount'], '48900000', 'số tiền x100');
    eq($q['vnp_Command'], 'pay');
    eq($q['vnp_CurrCode'], 'VND');
    eq($q['vnp_ExpireDate'], '20261127101500');
    $sig = $q['vnp_SecureHash'];
    unset($q['vnp_SecureHash']);
    eq($sig, hash_hmac('sha512', VnpayPaymentGateway::hashData($q), 'SECRETFORUNITTESTONLY'));
    // callback giả lập phía VNPAY
    $cb = ['vnp_Amount' => '48900000', 'vnp_BankCode' => 'NCB', 'vnp_OrderInfo' => 'Thanh toan don hang LB261127ABCDE', 'vnp_PayDate' => '20261127100512',
        'vnp_ResponseCode' => '00', 'vnp_TmnCode' => 'TESTCODE', 'vnp_TransactionNo' => '14226112', 'vnp_TransactionStatus' => '00', 'vnp_TxnRef' => 'LB261127ABCDET1'];
    $cb['vnp_SecureHash'] = VnpayPaymentGateway::sign($cb, 'SECRETFORUNITTESTONLY');
    $r = $g->parseCallback($cb);
    ok($r->signatureValid);
    eq($r->amount, 489000);
    eq($r->outcome, 'success');
    $t = $cb;
    $t['vnp_ResponseCode'] = '24';
    ok(!$g->parseCallback($t)->signatureValid, 'sửa tham số => chữ ký sai');
    eq(VnpayPaymentGateway::mapOutcome('24', '02'), 'cancelled');
    eq(VnpayPaymentGateway::mapOutcome('11', '02'), 'expired');
    eq(VnpayPaymentGateway::mapOutcome('00', '01'), 'pending');
});
check('VNPAY querydr: xác thực checksum phản hồi trước khi áp dụng', function () {
    $cfg = array_merge(App::config('payment.vnpay'), ['tmn_code' => 'TESTCODE', 'hash_secret' => 'SECRETFORUNITTESTONLY', 'payment_url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html', 'api_url' => 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction']);
    $sent = null;
    $resp = ['vnp_ResponseId' => 'r1', 'vnp_Command' => 'querydr', 'vnp_ResponseCode' => '00', 'vnp_Message' => 'OK', 'vnp_TmnCode' => 'TESTCODE', 'vnp_TxnRef' => 'X1T1',
        'vnp_Amount' => '10000000', 'vnp_BankCode' => 'NCB', 'vnp_PayDate' => '20261127100000', 'vnp_TransactionNo' => '1', 'vnp_TransactionType' => '01', 'vnp_TransactionStatus' => '00',
        'vnp_OrderInfo' => 'x', 'vnp_PromotionCode' => '', 'vnp_PromotionAmount' => ''];
    $resp['vnp_SecureHash'] = hash_hmac('sha512', implode('|', [$resp['vnp_ResponseId'], 'querydr', '00', 'OK', 'TESTCODE', 'X1T1', '10000000', 'NCB', '20261127100000', '1', '01', '00', 'x', '', '']), 'SECRETFORUNITTESTONLY');
    $g = new VnpayPaymentGateway($cfg, 'sandbox', function ($url, $body) use (&$sent, $resp) { $sent = $body; return $resp; });
    $r = $g->query(['txn_ref' => 'X1T1', 'gateway_create_date' => '20261127095900']);
    ok($r && $r->signatureValid && $r->outcome === 'success' && $r->amount === 100000, 'phải đọc được kết quả');
    $expected = hash_hmac('sha512', implode('|', [$sent['vnp_RequestId'], '2.1.0', 'querydr', 'TESTCODE', 'X1T1', '20261127095900', $sent['vnp_CreateDate'], $sent['vnp_IpAddr'], $sent['vnp_OrderInfo']]), 'SECRETFORUNITTESTONLY');
    eq($sent['vnp_SecureHash'], $expected, 'checksum request');
    $resp['vnp_TransactionStatus'] = '02';   // sửa mà không ký lại
    $g2 = new VnpayPaymentGateway($cfg, 'sandbox', fn () => $resp);
    ok(!$g2->query(['txn_ref' => 'X1T1', 'gateway_create_date' => '20261127095900'])->signatureValid, 'phản hồi bị sửa phải bị từ chối');
});

echo "\n== Trợ lý AI ==\n";
check('Chưa có API key: website vẫn trả lời ở chế độ gợi ý cơ bản, giá/tồn từ CSDL', function () {
    AiProviderFactory::override(null);
    $r = AdvisorService::reply('Da dầu mụn nên dùng serum nào dưới 400k?', []);
    eq($r['mode'], 'basic');
    ok(str_contains((string) $r['notice'], 'cơ bản'));
    ok(count($r['products']) > 0, 'phải gợi ý sản phẩm');
    foreach ($r['products'] as $p) {
        ok($p['in_stock'], 'chỉ gợi ý hàng còn');
        $price = (int) DB::value("SELECT MIN(price) FROM product_skus WHERE product_id = ? AND status='active'", [$p['id']]);
        ok(str_contains($p['price_text'], money($price)), 'giá phải lấy từ CSDL');
    }
});
check('AI trả product_id không hợp lệ/HTML độc hại → bị lọc', function () {
    AiProviderFactory::override(new class implements AiProviderInterface {
        public function name(): string { return 'fake'; }
        public function isConfigured(): bool { return true; }
        public function complete(string $system, array $messages): string
        {
            $ctx = json_decode(end($messages)['content'], true);
            $valid = $ctx['products'][0]['id'];
            return "```json\n" . json_encode(['answer' => '<img src=x onerror=alert(1)>Gợi ý giá 1đ', 'product_ids' => [$valid, 99999, '1 OR 1=1', 16],
                'reasons' => [(string) $valid => '<b>tốt</b>'], 'routine' => [['step' => 'A', 'product_id' => 88888, 'note' => 'x']], 'questions' => ['Bạn da gì?']]) . "\n```";
        }
    });
    $r = AdvisorService::reply('serum cho da dầu', ['skin_type' => 'da-dau']);
    eq($r['mode'], 'ai');
    eq(count($r['products']), 1, 'chỉ giữ product_id thuộc ứng viên');
    ok(!str_contains($r['answer'], '<img'), 'đã loại HTML');
    ok(!str_contains($r['products'][0]['reason'], '<b>'));
    ok($r['routine'][0]['product'] === null, 'product_id routine không hợp lệ bị bỏ');
});
check('Nhà cung cấp AI lỗi/timeout → gợi ý cơ bản, không làm hỏng website', function () {
    AiProviderFactory::override(new class implements AiProviderInterface {
        public function name(): string { return 'down'; }
        public function isConfigured(): bool { return true; }
        public function complete(string $s, array $m): string { throw new AiProviderException('timeout'); }
    });
    $r = AdvisorService::reply('kem chống nắng', []);
    eq($r['mode'], 'basic');
    ok(str_contains((string) $r['notice'], 'gián đoạn'));
    AiProviderFactory::override(new class implements AiProviderInterface {
        public function name(): string { return 'garbage'; }
        public function isConfigured(): bool { return true; }
        public function complete(string $s, array $m): string { return 'không phải json'; }
    });
    eq(AdvisorService::reply('toner', [])['mode'], 'basic');
    AiProviderFactory::override(null);
});
check('Câu hỏi có dấu hiệu y tế → khuyên gặp chuyên gia; không gửi dữ liệu đơn/địa chỉ cho AI', function () {
    $captured = null;
    AiProviderFactory::override(new class($captured) implements AiProviderInterface {
        public function __construct(public &$cap) {}
        public function name(): string { return 'spy'; }
        public function isConfigured(): bool { return true; }
        public function complete(string $s, array $m): string { $this->cap = json_encode($m, JSON_UNESCAPED_UNICODE); return '{"answer":"ok","product_ids":[]}'; }
    });
    $r = AdvisorService::reply('Da mình bị dị ứng nặng, sưng đỏ sau khi dùng kem', ['skin_type' => 'da-nhay-cam']);
    ok($r['safety'] !== null && str_contains($r['safety'], 'bác sĩ'));
    ok(!str_contains((string) $captured, '0901234567') && !str_contains((string) $captured, 'recipient') && !str_contains((string) $captured, 'order'), 'không chứa dữ liệu đơn/SĐT');
    ok(!str_contains((string) $captured, 'stock_on_hand'), 'không lộ dữ liệu nội bộ');
    AiProviderFactory::override(null);
});

echo "\n== Upload & mô hình 3D ==\n";
check('GLB mẫu hợp lệ; file giả mạo / glTF tham chiếu ngoài bị từ chối', function () {
    $info = GlbValidator::validateFile(dirname(__DIR__) . '/public/models/serum-blush.glb');
    ok($info['meshes'] >= 3);
    $tmp = tempnam(sys_get_temp_dir(), 'glb');
    file_put_contents($tmp, '<?php echo "pwn"; ?>' . str_repeat('x', 100));
    throwsValidation(fn () => GlbValidator::validateFile($tmp));
    $json = json_encode(['asset' => ['version' => '2.0'], 'buffers' => [['uri' => '../../.env', 'byteLength' => 10]], 'meshes' => [['primitives' => []]]]);
    while (strlen($json) % 4) { $json .= ' '; }
    file_put_contents($tmp, pack('a4VV', 'glTF', 2, 20 + strlen($json)) . pack('VV', strlen($json), 0x4E4F534A) . $json);
    $m = throwsValidation(fn () => GlbValidator::validateFile($tmp));
    ok(str_contains($m, 'bên ngoài'), $m);
    unlink($tmp);
});
check('Upload ảnh: file PHP đổi đuôi .jpg bị từ chối; ảnh thật được lưu tên ngẫu nhiên', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($tmp, '<?php system($_GET["c"]); ?>');
    throwsValidation(fn () => \App\Services\UploadService::image(['name' => 'shell.php.jpg', 'tmp_name' => $tmp, 'size' => filesize($tmp), 'error' => UPLOAD_ERR_OK], 'products'));
    $png = tempnam(sys_get_temp_dir(), 'png');
    $im = imagecreatetruecolor(40, 40);
    imagepng($im, $png);
    $path = \App\Services\UploadService::image(['name' => 'a.php', 'tmp_name' => $png, 'size' => filesize($png), 'error' => UPLOAD_ERR_OK], 'products');
    ok((bool) preg_match('#^uploads/products/\d{4}/\d{2}/[a-f0-9]{24}\.png$#', $path), $path);
    \App\Services\UploadService::delete($path);
});

// ------------------------------------------------------------------ HTTP (qua Apache)
if ($httpBase) {
    echo "\n== HTTP qua Apache: $httpBase ==\n";
    final class Http
    {
        private string $jar;
        public string $body = '';
        public int $status = 0;
        public array $headers = [];

        public function __construct(private string $base)
        {
            $this->jar = tempnam(sys_get_temp_dir(), 'jar');
        }

        public function req(string $method, string $path, array $data = [], bool $json = false): self
        {
            $prefix = (string) parse_url($this->base, PHP_URL_PATH);
            if (str_starts_with($path, 'http')) {
                $full = $path;
            } elseif ($prefix !== '' && str_starts_with($path, $prefix . '/')) {
                $full = preg_replace('#^(https?://[^/]+).*$#', '$1', $this->base) . $path;   // Location tương đối có tiền tố thư mục con
            } else {
                $full = $this->base . $path;
            }
            $ch = curl_init($full);
            $this->headers = [];
            $h = ['Accept: ' . ($json ? 'application/json' : 'text/html')];
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
                CURLOPT_CUSTOMREQUEST => $method, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $h,
                CURLOPT_HEADERFUNCTION => function ($c, $line) { if (str_contains($line, ':')) { [$k, $v] = explode(':', $line, 2); $this->headers[strtolower(trim($k))] = trim($v); } return strlen($line); }]);
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            }
            $this->body = (string) curl_exec($ch);
            $this->status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $this;
        }

        public function csrf(): string
        {
            preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $this->body, $m);
            if (!$m) {
                preg_match('/name="_csrf" value="([a-f0-9]+)"/', $this->body, $m);
            }
            return $m[1] ?? '';
        }

        public function login(string $email, string $pw = 'Demo@123456'): void
        {
            $t = $this->req('GET', '/dang-nhap')->csrf();
            $this->req('POST', '/dang-nhap', ['_csrf' => $t, 'email' => $email, 'password' => $pw]);
        }

        public function token(string $page = '/'): string
        {
            return $this->req('GET', $page)->csrf();
        }
    }
    // Kết nối CSDL dev mà Apache đang dùng để kiểm tra kết quả
    App::reset();
    App::boot(dirname(__DIR__));

    check('Đường dẫn chạy trong thư mục con (CSS/JS/AJAX có tiền tố /beautyshop/public)', function () use ($httpBase) {
        $h = (new Http($httpBase))->req('GET', '/');
        eq($h->status, 200);
        $prefix = parse_url($httpBase, PHP_URL_PATH);
        ok(str_contains($h->body, 'href="' . $prefix . '/assets/css/app.css'), 'CSS');
        ok(str_contains($h->body, 'data-base="' . $prefix . '"'), 'base AJAX');
        ok(!preg_match('#(href|src)="/(assets|media|san-pham)#', $h->body), 'không có đường dẫn tuyệt đối từ gốc domain');
    });
    check('File bí mật / mã nguồn / upload PHP không truy cập được', function () use ($httpBase) {
        $root = preg_replace('#/public$#', '', $httpBase);
        foreach (['/.env', '/app/Core/App.php', '/storage/logs/', '/database/schema.sql', '/composer.json', '/vendor/autoload.php'] as $p) {
            eq((new Http($root))->req('GET', $p)->status, 403, $p);
        }
        file_put_contents(dirname(__DIR__) . '/public/uploads/products/evil.php', '<?php echo "EXECUTED"; ?>');
        $h = (new Http($httpBase))->req('GET', '/uploads/products/evil.php');
        ok($h->status === 403 && !str_contains($h->body, 'EXECUTED'), 'PHP trong uploads không được chạy');
        unlink(dirname(__DIR__) . '/public/uploads/products/evil.php');
    });
    check('POST thiếu CSRF bị chặn (403 - phiên hết hạn)', function () use ($httpBase) {
        $h = new Http($httpBase);
        $h->req('GET', '/');
        eq($h->req('POST', '/gio-hang/them', ['sku_id' => 1, 'quantity' => 1])->status, 403);
        ok(str_contains($h->body, 'hết hạn'), 'thông báo phiên hết hạn');
    });
    check('Phân quyền theo route: khách/nhân viên truy cập sai bị 403', function () use ($httpBase) {
        $c = new Http($httpBase);
        $c->login('mai@example.com');
        eq($c->req('GET', '/admin')->status, 403, 'khách vào /admin');
        $cat = new Http($httpBase);
        $cat->login('catalog@lumiere.local');
        eq($cat->req('GET', '/admin/products')->status, 200);
        eq($cat->req('GET', '/admin/orders')->status, 403, 'NV danh mục xem đơn');
        eq($cat->req('GET', '/admin/users')->status, 403, 'NV danh mục quản lý user');
        eq($cat->req('GET', '/admin/r/coupons')->status, 200);
        $ord = new Http($httpBase);
        $ord->login('order@lumiere.local');
        eq($ord->req('GET', '/admin/orders')->status, 200);
        eq($ord->req('GET', '/admin/products')->status, 403, 'NV đơn sửa sản phẩm');
        eq($ord->req('GET', '/admin/r/brands')->status, 403, 'NV đơn sửa thương hiệu');
        $t = $ord->token('/admin');
        eq($ord->req('POST', '/admin/users/' . user('order@lumiere.local')['id'], ['_csrf' => $t, 'role' => 'admin', 'status' => 'active'])->status, 403, 'tự nâng quyền');
        eq(user('order@lumiere.local')['role'], 'order_staff');
    });
    check('Khách không xem được đơn người khác (404)', function () use ($httpBase) {
        $o = DB::one("SELECT o.order_code FROM orders o JOIN users u ON u.id=o.user_id WHERE u.email='huyen@example.com' LIMIT 1");
        $c = new Http($httpBase);
        $c->login('mai@example.com');
        eq($c->req('GET', '/don-hang/' . $o['order_code'])->status, 404);
    });
    check('Luồng mua hàng online qua cổng mock: giỏ → đặt (bấm 2 lần) → thanh toán', function () use ($httpBase) {
        $c = new Http($httpBase);
        $c->login('mai@example.com');
        $t = $c->token('/san-pham/kem-duong-dem-peptide');
        $sku = skuId('LB017-1');
        $before = stock('LB017-1');
        $c->req('POST', '/gio-hang/them', ['_csrf' => $t, 'sku_id' => $sku, 'quantity' => 1], true);
        ok(str_contains($c->body, '"ok":true'), $c->body);
        $page = $c->req('GET', '/thanh-toan')->body;
        preg_match('/name="checkout_token" value="([a-f0-9]{32})"/', $page, $m);
        $t = $c->csrf();
        $form = ['_csrf' => $t, 'checkout_token' => $m[1], 'recipient_name' => 'Mai', 'recipient_phone' => '0901234567', 'address_line' => '1 Lê Lợi', 'province' => 'HCM', 'payment_method' => 'online', 'grand_total' => 1000, 'payment_mode' => 'production'];
        $c->req('POST', '/thanh-toan', $form);
        eq($c->status, 302);
        $loc1 = $c->headers['location'];
        ok(str_contains($loc1, '/payment/mock/'), 'chuyển sang cổng giả lập (không bị đổi chế độ bởi form): ' . $loc1);
        $c->req('POST', '/thanh-toan', $form);   // bấm lần 2
        eq((int) DB::value('SELECT COUNT(*) FROM orders WHERE checkout_token = ?', [$m[1]]), 1, 'chỉ 1 đơn');
        $order = DB::one('SELECT * FROM orders WHERE checkout_token = ?', [$m[1]]);
        ok((int) $order['grand_total'] > 1000, 'không tin tổng tiền từ form');
        eq(stock('LB017-1')['r'], $before['r'] + 1);
        $mock = $c->req('GET', $loc1)->body;
        ok(str_contains($mock, 'Thanh toán giả lập — không phát sinh giao dịch thật'), 'nhãn trang mock');
        $t = $c->csrf();
        $txn = basename(parse_url($loc1, PHP_URL_PATH));
        $c->req('POST', '/payment/mock/' . $txn, ['_csrf' => $t, 'scenario' => 'duplicate']);
        ok(str_contains($c->headers['location'] ?? '', '/payment/return/mock'), 'về Return URL');
        $o2 = DB::one('SELECT * FROM orders WHERE id = ?', [(int) $order['id']]);
        eq([$o2['status'], $o2['payment_status']], ['pending', 'paid']);
        eq(stock('LB017-1')['h'], $before['h'] - 1, 'trừ kho đúng 1 lần dù callback lặp');
        $_SESSION['__order'] = $order['order_code'];
    });
    check('Return URL bị sửa (vnp_ResponseCode=00) không làm đơn thành đã thanh toán', function () use ($httpBase) {
        $c = new Http($httpBase);
        $c->login('huyen@example.com');
        $t = $c->token('/san-pham/serum-vitamin-c-15-sang-da');
        $c->req('POST', '/gio-hang/them', ['_csrf' => $t, 'sku_id' => skuId('LB010-1'), 'quantity' => 1], true);
        $page = $c->req('GET', '/thanh-toan')->body;
        preg_match('/name="checkout_token" value="([a-f0-9]{32})"/', $page, $m);
        ok(!empty($m[1]), 'trang checkout phải có token');
        $c->req('POST', '/thanh-toan', ['_csrf' => $c->csrf(), 'checkout_token' => $m[1], 'recipient_name' => 'Huyền', 'recipient_phone' => '0901234567', 'address_line' => '1 Lê Lợi', 'province' => 'HCM', 'payment_method' => 'online']);
        $order = DB::one('SELECT * FROM orders WHERE checkout_token = ?', [$m[1]]);
        ok($order !== null, 'đơn phải được tạo');
        $txn = DB::value('SELECT txn_ref FROM payment_attempts WHERE order_id = ?', [(int) $order['id']]);
        $c->req('GET', '/payment/return/vnpay?vnp_ResponseCode=00&vnp_TransactionStatus=00&vnp_TxnRef=' . $txn . '&vnp_Amount=' . ($order['grand_total'] * 100) . '&vnp_SecureHash=abc');
        $c->req('GET', '/payment/return/mock?txn=' . $txn . '&status=succeeded');
        eq(DB::value('SELECT payment_status FROM orders WHERE id = ?', [(int) $order['id']]), 'pending');
        $ipn = (new Http($httpBase))->req('GET', '/payment/ipn/vnpay?vnp_TxnRef=' . $txn . '&vnp_ResponseCode=00&vnp_SecureHash=abc', [], true);
        ok(str_contains($ipn->body, '"RspCode":"01"') || str_contains($ipn->body, '"RspCode":"97"'), 'IPN giả bị từ chối: ' . $ipn->body);
        eq(DB::value('SELECT payment_status FROM orders WHERE id = ?', [(int) $order['id']]), 'pending');
    });
    check('Tài khoản bị khóa bị chặn ngay cả khi còn Session', function () use ($httpBase) {
        $c = new Http($httpBase);
        $c->login('huyen@example.com');
        eq($c->req('GET', '/tai-khoan')->status, 200);
        DB::query("UPDATE users SET status='locked' WHERE email='huyen@example.com'");
        eq($c->req('GET', '/tai-khoan')->status, 302, 'bị chuyển về đăng nhập');
        DB::query("UPDATE users SET status='active' WHERE email='huyen@example.com'");
    });
    check('Chat API: không có key vẫn trả lời ở chế độ cơ bản, giới hạn độ dài', function () use ($httpBase) {
        $c = new Http($httpBase);
        $t = $c->token('/');
        $ch = curl_init($httpBase . '/api/chat');
        $jar = (fn () => $this->jar)->call($c);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $t, 'Accept: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['message' => 'Gợi ý routine cho da khô', 'profile' => ['skin_type' => 'da-kho', 'role' => 'admin']])]);
        $d = json_decode((string) curl_exec($ch), true);
        ok($d['ok'] && in_array($d['mode'], ['basic', 'ai'], true), json_encode($d));
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['message' => str_repeat('a', 900)]));
        $d = json_decode((string) curl_exec($ch), true);
        ok(!$d['ok'], 'quá dài phải bị từ chối');
    });
    check('Admin upload GLB qua form: hợp lệ được nhận, file giả bị từ chối', function () use ($httpBase) {
        $c = new Http($httpBase);
        $c->login('catalog@lumiere.local');
        $pid = (int) DB::value("SELECT id FROM products WHERE slug='toner-diep-ca-lam-diu'");
        $t = $c->token('/admin/products/' . $pid);
        $jar = (fn () => $this->jar)->call($c);
        $post = function (array $fields) use ($httpBase, $pid, $jar) {
            $ch = curl_init($httpBase . '/admin/products/' . $pid . '/model');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields]);
            curl_exec($ch);
            curl_close($ch);
        };
        $fake = tempnam(sys_get_temp_dir(), 'f') . '.glb';
        file_put_contents($fake, 'not a model');
        $post(['_csrf' => $t, 'glb' => new CURLFile($fake, 'model/gltf-binary', 'fake.glb'), 'is_enabled' => '1']);
        ok(!DB::value('SELECT 1 FROM product_models WHERE product_id = ?', [$pid]), 'file giả không được gắn');
        $post(['_csrf' => $t, 'glb' => new CURLFile(dirname(__DIR__) . '/public/models/tube-sun.glb', 'model/gltf-binary', 'tube.glb'), 'is_enabled' => '1', 'yaw_deg' => '10', 'pitch_deg' => '5', 'zoom' => '1.2']);
        $m = DB::one('SELECT * FROM product_models WHERE product_id = ?', [$pid]);
        ok($m && preg_match('#^uploads/models/\d{4}/\d{2}/[a-f0-9]{24}\.glb$#', $m['glb_path']), 'GLB hợp lệ được lưu tên ngẫu nhiên');
        eq((new Http($httpBase))->req('GET', '/' . $m['glb_path'])->status, 200, 'GLB phục vụ được');
        $t2 = $c->token('/admin/products/' . $pid);
        $c->req('POST', '/admin/products/' . $pid . '/model/delete', ['_csrf' => $t2]);
        ok(!DB::value('SELECT 1 FROM product_models WHERE product_id = ?', [$pid]), 'gỡ được mô hình');
    });
}

echo "\n== Nhập gói dữ liệu (bin/import_data.php) ==\n";
check('Gói mẫu hợp lệ nhập được, chạy lại không tạo trùng; gói lỗi bị từ chối toàn bộ', function () {
    $dir = dirname(__DIR__) . '/docs/mau_goi_du_lieu';
    $imp = new \App\Services\DataImporter($dir);
    ok($imp->validate(), 'gói mẫu phải hợp lệ: ' . implode(' | ', $imp->errors));
    $imp->import();
    $imp2 = new \App\Services\DataImporter($dir);
    ok($imp2->validate());
    $imp2->import();
    eq((int) DB::value("SELECT COUNT(*) FROM products WHERE slug = 'son-kem-li-cloud-aurea'"), 1, 'không trùng sản phẩm');
    eq((int) DB::value("SELECT COUNT(*) FROM product_skus WHERE sku_code LIKE 'AUR-CLOUD-%'"), 2, 'không trùng SKU');
    eq((int) DB::value("SELECT COUNT(*) FROM product_images i JOIN products p ON p.id = i.product_id WHERE p.slug = 'son-kem-li-cloud-aurea'"), 2, 'không nhân đôi ảnh');
    ok((bool) DB::value("SELECT image_id FROM product_skus WHERE sku_code = 'AUR-CLOUD-02'"), 'SKU gắn đúng ảnh màu');
    $tmp = sys_get_temp_dir() . '/lumi-bad-' . bin2hex(random_bytes(4));
    mkdir($tmp . '/images', 0777, true);
    file_put_contents($tmp . '/images/fake.jpg', '<?php echo 1;');
    file_put_contents($tmp . '/products.json', json_encode([[
        'slug' => 'San Pham Sai', 'name' => 'X', 'brand_slug' => 'khong-co', 'category_slug' => 'serum', 'short_description' => 'a', 'description' => 'b',
        'images' => ['images/fake.jpg', '../../.env'], 'variants' => [['sku_code' => 'LB001-1', 'variant_name' => 'v', 'price' => '199.000', 'stock' => 1]],
    ]]));
    $before = (int) DB::value('SELECT COUNT(*) FROM products');
    $bad = new \App\Services\DataImporter($tmp);
    ok(!$bad->validate(), 'gói lỗi phải bị từ chối');
    $all = implode(' | ', $bad->errors);
    foreach (['slug', 'brand_slug', 'không phải ảnh', 'images/', 'price', 'đã thuộc sản phẩm khác'] as $needle) {
        ok(str_contains($all, $needle), "phải báo lỗi: $needle");
    }
    eq((int) DB::value('SELECT COUNT(*) FROM products'), $before, 'không ghi gì khi gói lỗi');
});

echo "\n== Kết quả: {$results['pass']} đạt, {$results['fail']} lỗi ==\n";
if ($results['failed']) {
    echo "Lỗi:\n - " . implode("\n - ", $results['failed']) . "\n";
}
exit($results['fail'] ? 1 : 0);
