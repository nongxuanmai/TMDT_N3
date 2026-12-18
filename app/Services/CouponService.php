<?php
namespace App\Services;

use App\Core\Database;
use App\Core\ValidationException;

final class CouponService
{
    /** @return array{coupon: array, discount: int} */
    public static function evaluate(string $code, int $subtotal, bool $forUpdate = false): array
    {
        $code = strtoupper(trim($code));
        if ($code === '' || !preg_match('/^[A-Z0-9_-]{2,40}$/', $code)) {
            throw new ValidationException('Mã giảm giá không hợp lệ.');
        }
        $c = Database::one('SELECT * FROM coupons WHERE code = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$code]);
        $now = date('Y-m-d H:i:s');
        if (!$c || !(int) $c['is_active']) {
            throw new ValidationException('Mã giảm giá không tồn tại hoặc đã ngừng áp dụng.');
        }
        if (($c['starts_at'] && $c['starts_at'] > $now) || ($c['ends_at'] && $c['ends_at'] < $now)) {
            throw new ValidationException('Mã giảm giá chưa đến hoặc đã hết thời gian áp dụng.');
        }
        if ($subtotal < (int) $c['min_subtotal']) {
            throw new ValidationException('Đơn hàng cần tối thiểu ' . money((int) $c['min_subtotal']) . ' để dùng mã này.');
        }
        if ($c['usage_limit'] !== null) {
            $used = (int) Database::value(
                "SELECT COUNT(*) FROM orders WHERE coupon_id = ? AND status NOT IN ('cancelled','expired')",
                [(int) $c['id']]
            );
            if ($used >= (int) $c['usage_limit']) {
                throw new ValidationException('Mã giảm giá đã hết lượt sử dụng.');
            }
        }
        $discount = $c['type'] === 'percent'
            ? intdiv($subtotal * min(100, (int) $c['value']), 100)
            : (int) $c['value'];
        if ($c['max_discount'] !== null) {
            $discount = min($discount, (int) $c['max_discount']);
        }
        return ['coupon' => $c, 'discount' => max(0, min($discount, $subtotal))];
    }
}
