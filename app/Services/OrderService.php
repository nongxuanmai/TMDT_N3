<?php
namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\ValidationException;
use App\Payment\PaymentGatewayFactory;
use PDOException;

/**
 * Đặt hàng & xử lý đơn (Huyền: đặt hàng; Khải: xử lý trạng thái, hết hạn).
 */
final class OrderService
{
    public static function validateShipping(array $in): array
    {
        $d = [
            'recipient_name' => trim((string) ($in['recipient_name'] ?? '')),
            'recipient_phone' => preg_replace('/[\s.-]/', '', (string) ($in['recipient_phone'] ?? '')),
            'address_line' => trim((string) ($in['address_line'] ?? '')),
            'ward' => trim((string) ($in['ward'] ?? '')),
            'district' => trim((string) ($in['district'] ?? '')),
            'province' => trim((string) ($in['province'] ?? '')),
            'note' => trim((string) ($in['note'] ?? '')),
        ];
        $err = [];
        if (mb_strlen($d['recipient_name']) < 2 || mb_strlen($d['recipient_name']) > 120) {
            $err['recipient_name'] = 'Vui lòng nhập họ tên người nhận (2-120 ký tự).';
        }
        if (!preg_match('/^(0|\+84)[0-9]{9,10}$/', $d['recipient_phone'])) {
            $err['recipient_phone'] = 'Số điện thoại không hợp lệ (ví dụ 0901234567).';
        }
        if (mb_strlen($d['address_line']) < 5 || mb_strlen($d['address_line']) > 255) {
            $err['address_line'] = 'Vui lòng nhập địa chỉ (số nhà, đường).';
        }
        if (mb_strlen($d['province']) < 2 || mb_strlen($d['province']) > 100) {
            $err['province'] = 'Vui lòng nhập Tỉnh/Thành phố.';
        }
        foreach (['ward', 'district'] as $k) {
            if (mb_strlen($d[$k]) > 100) {
                $err[$k] = 'Quá dài.';
            }
        }
        if (mb_strlen($d['note']) > 500) {
            $err['note'] = 'Ghi chú tối đa 500 ký tự.';
        }
        if ($err) {
            throw new ValidationException('Vui lòng kiểm tra lại thông tin giao hàng.', $err);
        }
        return $d;
    }

    /**
     * Tạo đơn hàng từ giỏ hiện tại. Không tin bất kỳ giá/tổng tiền nào từ trình duyệt.
     * Idempotent theo (user_id, checkout_token): bấm "Đặt hàng" nhiều lần chỉ tạo 1 đơn.
     *
     * @return array{order: array, created: bool}
     */
    public static function place(array $user, array $input, string $checkoutToken, ?array $cartOverride = null): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $checkoutToken)) {
            throw new ValidationException('Phiên đặt hàng không hợp lệ, vui lòng tải lại trang.');
        }
        $userId = (int) $user['id'];
        $existing = self::findByCheckoutToken($userId, $checkoutToken);
        if ($existing) {
            return ['order' => $existing, 'created' => false];
        }

        $ship = self::validateShipping($input);
        $method = (string) ($input['payment_method'] ?? '');
        if (!in_array($method, ['cod', 'online'], true)) {
            throw new ValidationException('Vui lòng chọn phương thức thanh toán.', ['payment_method' => 'Chọn COD hoặc thanh toán trực tuyến.']);
        }
        if ($method === 'online' && !PaymentGatewayFactory::onlineAvailable()) {
            throw new ValidationException('Thanh toán trực tuyến hiện chưa sẵn sàng, vui lòng chọn COD.');
        }

        $cart = $cartOverride ?? CartService::raw();
        $max = (int) App::config('shop.max_qty');
        $cart = array_filter($cart, fn ($q) => (int) $q > 0);
        if (!$cart) {
            throw new ValidationException('Giỏ hàng đang trống.');
        }
        foreach ($cart as $q) {
            if ((int) $q > $max) {
                throw new ValidationException("Mỗi sản phẩm được mua tối đa $max.");
            }
        }
        $couponCode = $_SESSION['cart_coupon'] ?? ($input['coupon_code'] ?? null);
        $env = (string) App::config('env');
        $paymentMode = (string) App::config('payment.mode');
        $isTest = ($env !== 'production' || ($method === 'online' && $paymentMode !== 'production')) ? 1 : 0;

        try {
            $res = Database::transaction(function () use ($userId, $cart, $ship, $method, $checkoutToken, $couponCode, $env, $isTest) {
                $skus = InventoryService::lockSkus(array_keys($cart));
                // Kiểm tra lại bằng locking read (đọc dữ liệu mới nhất sau khi chờ khóa SKU):
                // request song song cùng token đã tạo đơn -> trả về đơn đó, không báo "hết hàng" sai.
                $dup = Database::value('SELECT id FROM orders WHERE user_id = ? AND checkout_token = ? FOR UPDATE', [$userId, $checkoutToken]);
                if ($dup) {
                    return ['id' => (int) $dup, 'created' => false];
                }
                $items = [];
                $subtotal = 0;
                foreach ($cart as $skuId => $qty) {
                    $s = $skus[(int) $skuId] ?? null;
                    if (!$s || $s['status'] !== 'active' || $s['product_status'] !== 'active') {
                        throw new ValidationException('Có sản phẩm trong giỏ đã ngừng bán. Vui lòng kiểm tra lại giỏ hàng.');
                    }
                    if ((int) $s['available'] < (int) $qty) {
                        throw new ValidationException("“{$s['product_name']}” không đủ hàng (còn {$s['available']}).");
                    }
                    $line = (int) $s['price'] * (int) $qty;
                    $subtotal += $line;
                    $items[] = [
                        'product_id' => (int) $s['pid'], 'sku_id' => (int) $s['id'],
                        'product_name' => $s['product_name'], 'variant_name' => $s['variant_name'],
                        'sku_code' => $s['sku_code'], 'unit_price' => (int) $s['price'],
                        'quantity' => (int) $qty, 'line_total' => $line,
                        'image_path' => Database::value(
                            'SELECT COALESCE((SELECT path FROM product_images WHERE id = ?),
                                (SELECT path FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id LIMIT 1))',
                            [$s['image_id'], (int) $s['pid']]
                        ),
                    ];
                }
                $discount = 0;
                $coupon = null;
                if ($couponCode) {
                    $res = CouponService::evaluate((string) $couponCode, $subtotal, true);
                    $coupon = $res['coupon'];
                    $discount = $res['discount'];
                }
                $shipping = CartService::shippingFee($subtotal - $discount, $subtotal);
                $total = $subtotal - $discount + $shipping;
                $timeout = (int) App::config('payment.timeout_min');

                $orderId = Database::insert('orders', [
                    'order_code' => self::newCode(),
                    'user_id' => $userId,
                    'status' => $method === 'online' ? 'awaiting_payment' : 'pending',
                    'payment_method' => $method,
                    'payment_status' => 'unpaid',
                    'stock_state' => $method === 'online' ? 'reserved' : 'committed',
                    'subtotal' => $subtotal,
                    'discount_total' => $discount,
                    'shipping_fee' => $shipping,
                    'grand_total' => $total,
                    'coupon_id' => $coupon['id'] ?? null,
                    'coupon_code' => $coupon['code'] ?? null,
                    'recipient_name' => $ship['recipient_name'],
                    'recipient_phone' => $ship['recipient_phone'],
                    'address_line' => $ship['address_line'],
                    'ward' => $ship['ward'] ?: null,
                    'district' => $ship['district'] ?: null,
                    'province' => $ship['province'],
                    'note' => $ship['note'] ?: null,
                    'checkout_token' => $checkoutToken,
                    'is_test' => $isTest,
                    'environment' => $env,
                    'reserved_until' => $method === 'online' ? date('Y-m-d H:i:s', time() + $timeout * 60) : null,
                ]);
                foreach ($items as $it) {
                    Database::insert('order_items', $it + ['order_id' => $orderId]);
                }
                if ($method === 'online') {
                    InventoryService::reserve($items);
                } else {
                    InventoryService::deductDirect($items);
                }
                self::history($orderId, null, $method === 'online' ? 'awaiting_payment' : 'pending', 'customer', $userId,
                    $method === 'online' ? "Đặt hàng, giữ hàng trong $timeout phút chờ thanh toán" : 'Đặt hàng COD');
                return ['id' => $orderId, 'created' => true];
            });
        } catch (PDOException $e) {
            // Hai request đặt hàng song song cùng checkout_token: request sau vi phạm UNIQUE -> trả về đơn đã tạo
            if (($e->errorInfo[1] ?? 0) == 1062) {
                $existing = self::findByCheckoutToken($userId, $checkoutToken);
                if ($existing) {
                    return ['order' => $existing, 'created' => false];
                }
            }
            throw $e;
        }

        CartService::removeMany(array_keys($cart));
        CartService::setCoupon(null);
        if ($method === 'cod' && $res['created']) {
            self::sendConfirmationMail((int) $res['id']);
        }
        return ['order' => self::find($res['id']), 'created' => $res['created']];
    }

    /** Gửi email xác nhận đơn hàng (ghi file .eml khi MAIL_DRIVER=log). */
    public static function sendConfirmationMail(int $orderId): void
    {
        try {
            $o = Database::one(
                'SELECT o.*, u.email, u.full_name FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ?',
                [$orderId]
            );
            if (!$o || empty($o['email'])) {
                return;
            }
            $items = self::items($orderId);
            $lines = [];
            foreach ($items as $it) {
                $variant = $it['variant_name'] ? ' (' . $it['variant_name'] . ')' : '';
                $lines[] = '- ' . $it['product_name'] . $variant . ' x' . (int) $it['quantity'] . ': ' . money((int) $it['line_total']);
            }
            $addr = implode(', ', array_filter([$o['address_line'], $o['ward'], $o['district'], $o['province']]));
            $payLabel = $o['payment_method'] === 'online'
                ? 'Thanh toán trực tuyến (Đã thanh toán)'
                : 'Thanh toán khi nhận hàng (COD)';
            $body = "Xin chào {$o['full_name']},\n\n"
                . "Đơn hàng {$o['order_code']} của bạn tại " . App::config('brand.name') . " đã được xác nhận.\n\n"
                . "Phương thức thanh toán: {$payLabel}\n"
                . "Người nhận: {$o['recipient_name']} - {$o['recipient_phone']}\n"
                . "Địa chỉ giao hàng: {$addr}\n\n"
                . "Chi tiết sản phẩm:\n" . implode("\n", $lines) . "\n\n"
                . "Tạm tính: " . money((int) $o['subtotal']) . "\n"
                . ((int) $o['discount_total'] > 0 ? "Giảm giá: -" . money((int) $o['discount_total']) . "\n" : '')
                . "Phí giao hàng: " . ((int) $o['shipping_fee'] > 0 ? money((int) $o['shipping_fee']) : 'Miễn phí') . "\n"
                . "Tổng thanh toán: " . money((int) $o['grand_total']) . "\n\n"
                . "Xem chi tiết đơn hàng tại:\n" . App::absoluteUrl('/don-hang/' . $o['order_code']) . "\n";
            Mailer::send($o['email'], 'Xác nhận đơn hàng ' . $o['order_code'] . ' - ' . App::config('brand.name'), $body);
        } catch (\Throwable $e) {
            Logger::warning('Gửi mail xác nhận đơn lỗi', ['order' => $orderId, 'error' => $e->getMessage()]);
        }
    }

    private static function newCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        for ($i = 0; $i < 5; $i++) {
            $code = 'LB' . date('ymd');
            for ($j = 0; $j < 5; $j++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            if (!Database::value('SELECT 1 FROM orders WHERE order_code = ?', [$code])) {
                return $code;
            }
        }
        throw new \RuntimeException('Không sinh được mã đơn');
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM orders WHERE id = ?', [$id]);
    }

    public static function findByCheckoutToken(int $userId, string $token): ?array
    {
        return Database::one('SELECT * FROM orders WHERE user_id = ? AND checkout_token = ?', [$userId, $token]);
    }

    /** Đơn của chính khách hàng (không lộ đơn người khác). */
    public static function findForCustomer(string $code, int $userId): ?array
    {
        return Database::one('SELECT * FROM orders WHERE order_code = ? AND user_id = ?', [$code, $userId]);
    }

    public static function items(int $orderId): array
    {
        return Database::all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]);
    }

    public static function historyOf(int $orderId): array
    {
        return Database::all('SELECT h.*, u.full_name AS actor_name FROM order_status_history h LEFT JOIN users u ON u.id = h.actor_id WHERE h.order_id = ? ORDER BY h.id', [$orderId]);
    }

    public static function history(int $orderId, ?string $from, string $to, string $actorType, ?int $actorId, ?string $note = null): void
    {
        Database::insert('order_status_history', [
            'order_id' => $orderId, 'from_status' => $from, 'to_status' => $to,
            'actor_type' => $actorType, 'actor_id' => $actorId, 'note' => $note ? mb_substr($note, 0, 500) : null,
        ]);
    }

    public static function cancelByCustomer(string $code, int $userId, string $reason = ''): array
    {
        return Database::transaction(function () use ($code, $userId, $reason) {
            $o = Database::one('SELECT * FROM orders WHERE order_code = ? AND user_id = ? FOR UPDATE', [$code, $userId]);
            if (!$o) {
                throw new ValidationException('Không tìm thấy đơn hàng.');
            }
            if (!in_array($o['status'], OrderStateMachine::CUSTOMER_CANCELLABLE, true)) {
                throw new ValidationException('Đơn hàng đã được xác nhận, không thể tự hủy. Vui lòng liên hệ cửa hàng.');
            }
            self::doCancel($o, 'customer', $userId, 'Khách hủy' . ($reason !== '' ? ': ' . mb_substr($reason, 0, 200) : ''));
            return self::find((int) $o['id']);
        });
    }

    public static function staffTransition(int $orderId, string $to, array $staff, string $note = ''): array
    {
        $result = Database::transaction(function () use ($orderId, $to, $staff, $note) {
            $o = Database::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$o) {
                throw new ValidationException('Không tìm thấy đơn hàng.');
            }
            if (!OrderStateMachine::canStaffMove($o['status'], $to)) {
                throw new ValidationException('Không thể chuyển từ “' . order_status_label($o['status']) . '” sang “' . order_status_label($to) . '”.');
            }
            if ($to === 'cancelled') {
                self::doCancel($o, 'staff', (int) $staff['id'], 'Nhân viên hủy' . ($note !== '' ? ': ' . $note : ''));
                return self::find($orderId);
            }
            $set = ['status' => $to];
            if ($to === 'completed') {
                $set['completed_at'] = date('Y-m-d H:i:s');
                if ($o['payment_method'] === 'cod' && $o['payment_status'] === 'unpaid') {
                    $set['payment_status'] = 'paid';
                    $set['paid_at'] = date('Y-m-d H:i:s');
                }
            }
            Database::update('orders', $set, 'id = :id', ['id' => $orderId]);
            self::history($orderId, $o['status'], $to, 'staff', (int) $staff['id'], $note ?: null);
            return self::find($orderId);
        });
        AuditLog::record('order.status', 'order', $orderId, ['to' => $to, 'note' => $note]);
        return $result;
    }

    /** Phải gọi trong transaction, sau khi đã khóa dòng đơn. */
    private static function doCancel(array $o, string $actorType, ?int $actorId, string $note): void
    {
        $set = ['status' => 'cancelled', 'cancelled_at' => date('Y-m-d H:i:s'), 'cancel_reason' => mb_substr($note, 0, 255)];
        if ($o['payment_status'] === 'paid') {
            $set['payment_status'] = 'refund_pending'; // đã nhận tiền -> cần hoàn tiền thủ công
        } elseif (in_array($o['payment_status'], ['unpaid', 'pending'], true) && $o['payment_method'] === 'online') {
            $set['payment_status'] = 'failed';
        }
        Database::update('orders', $set, 'id = :id', ['id' => (int) $o['id']]);
        InventoryService::release((int) $o['id']);
        Database::query(
            "UPDATE payment_attempts SET status = 'cancelled', completed_at = NOW()
             WHERE order_id = ? AND status IN ('created','pending')",
            [(int) $o['id']]
        );
        self::history((int) $o['id'], $o['status'], 'cancelled', $actorType, $actorId, $note);
    }

    /**
     * Hủy giữ hàng của các đơn online quá hạn thanh toán (+ thời gian chờ IPN đến trễ).
     * Trước khi hết hạn, đối soát các lần thanh toán VNPAY còn pending (nếu cổng hỗ trợ truy vấn).
     * Chạy bởi bin/cron.php (Task Scheduler) và tự chạy nhẹ trong request web (tối đa 1 lần/phút).
     */
    public static function expireOverdue(?int $onlyOrderId = null): int
    {
        $grace = (int) App::config('payment.expire_grace_min');
        $sql = "SELECT id FROM orders WHERE status = 'awaiting_payment' AND reserved_until < (NOW() - INTERVAL $grace MINUTE)";
        $params = [];
        if ($onlyOrderId) {
            $sql .= ' AND id = ?';
            $params[] = $onlyOrderId;
        }
        $ids = Database::all($sql . ' LIMIT 200', $params);
        $n = 0;
        foreach ($ids as $row) {
            $id = (int) $row['id'];
            try {
                \App\Payment\PaymentService::reconcilePendingForOrder($id);
            } catch (\Throwable $e) {
                Logger::warning('Đối soát trước khi hết hạn lỗi', ['order' => $id, 'error' => $e->getMessage()]);
            }
            $done = Database::transaction(function () use ($id) {
                $o = Database::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id]);
                if (!$o || $o['status'] !== 'awaiting_payment' || $o['payment_status'] === 'paid') {
                    return false;
                }
                Database::update('orders', ['status' => 'expired', 'payment_status' => 'failed'], 'id = :id', ['id' => $id]);
                InventoryService::release($id);
                Database::query(
                    "UPDATE payment_attempts SET status = 'expired', completed_at = NOW() WHERE order_id = ? AND status IN ('created','pending')",
                    [$id]
                );
                self::history($id, 'awaiting_payment', 'expired', 'system', null, 'Hết hạn thanh toán, đã giải phóng hàng giữ');
                return true;
            });
            if ($done) {
                $n++;
            }
        }
        return $n;
    }

    /** Chạy expireOverdue tối đa 1 lần mỗi 60 giây từ request web (dự phòng khi chưa cài Task Scheduler). */
    public static function lazyMaintenance(): void
    {
        $stamp = App::config('storage') . '/cache/last_maintenance';
        $last = is_file($stamp) ? (int) @file_get_contents($stamp) : 0;
        if (time() - $last < 60) {
            return;
        }
        @file_put_contents($stamp, (string) time(), LOCK_EX);
        try {
            self::expireOverdue();
        } catch (\Throwable $e) {
            Logger::error('lazyMaintenance lỗi', ['error' => $e->getMessage()]);
        }
    }
}
