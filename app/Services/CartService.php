<?php
namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Core\ValidationException;

/**
 * Giỏ hàng (Huyền phụ trách). Giỏ chỉ lưu [sku_id => số lượng] trong Session;
 * giá, tồn kho, giảm giá, phí giao hàng LUÔN được tính lại ở server từ CSDL.
 */
final class CartService
{
    public static function raw(): array
    {
        $cart = $_SESSION['cart'] ?? [];
        return is_array($cart) ? $cart : [];
    }

    private static function save(array $cart): void
    {
        $_SESSION['cart'] = array_filter($cart, fn ($q) => $q > 0);
    }

    public static function count(): int
    {
        return array_sum(self::raw());
    }

    public static function add(int $skuId, int $qty): void
    {
        $max = (int) App::config('shop.max_qty');
        if ($qty < 1 || $qty > $max) {
            throw new ValidationException("Số lượng phải từ 1 đến $max.");
        }
        $sku = self::loadSku($skuId);
        if (!$sku) {
            throw new ValidationException('Sản phẩm không tồn tại hoặc đã ngừng bán.');
        }
        $cart = self::raw();
        $newQty = ($cart[$skuId] ?? 0) + $qty;
        if ($newQty > $max) {
            throw new ValidationException("Mỗi sản phẩm được mua tối đa $max.");
        }
        if ($newQty > (int) $sku['available']) {
            throw new ValidationException((int) $sku['available'] > 0
                ? 'Chỉ còn ' . (int) $sku['available'] . ' sản phẩm trong kho.'
                : 'Sản phẩm đã hết hàng.');
        }
        $cart[$skuId] = $newQty;
        self::save($cart);
    }

    public static function update(int $skuId, int $qty): void
    {
        $cart = self::raw();
        if (!isset($cart[$skuId])) {
            throw new ValidationException('Sản phẩm không có trong giỏ.');
        }
        if ($qty <= 0) {
            unset($cart[$skuId]);
            self::save($cart);
            return;
        }
        $max = (int) App::config('shop.max_qty');
        $sku = self::loadSku($skuId);
        if (!$sku) {
            unset($cart[$skuId]);
            self::save($cart);
            throw new ValidationException('Sản phẩm đã ngừng bán và được xóa khỏi giỏ.');
        }
        $qty = min($qty, $max);
        if ($qty > (int) $sku['available']) {
            throw new ValidationException('Chỉ còn ' . (int) $sku['available'] . ' sản phẩm trong kho.');
        }
        $cart[$skuId] = $qty;
        self::save($cart);
    }

    public static function remove(int $skuId): void
    {
        $cart = self::raw();
        unset($cart[$skuId]);
        self::save($cart);
    }

    public static function removeMany(array $skuIds): void
    {
        $cart = self::raw();
        foreach ($skuIds as $id) {
            unset($cart[(int) $id]);
        }
        self::save($cart);
    }

    public static function setCoupon(?string $code): void
    {
        if ($code === null || $code === '') {
            unset($_SESSION['cart_coupon']);
        } else {
            $_SESSION['cart_coupon'] = strtoupper(trim($code));
        }
    }

    private static function loadSku(int $skuId): ?array
    {
        return Database::one(
            "SELECT s.id, GREATEST(s.stock_on_hand - s.stock_reserved, 0) AS available
             FROM product_skus s JOIN products p ON p.id = s.product_id
             WHERE s.id = ? AND s.status = 'active' AND p.status = 'active'",
            [$skuId]
        );
    }

    /**
     * Tính giỏ hàng đầy đủ từ CSDL: dòng hàng, cảnh báo, tạm tính, giảm giá, phí ship, tổng.
     */
    public static function summary(): array
    {
        $cart = self::raw();
        $lines = [];
        $warnings = [];
        $subtotal = 0;
        if ($cart) {
            [$in, $params] = Database::inClause(array_keys($cart));
            $rows = Database::all(
                "SELECT s.id, s.sku_code, s.variant_name, s.price, s.compare_at_price, s.status AS sku_status,
                        GREATEST(s.stock_on_hand - s.stock_reserved, 0) AS available,
                        p.id AS product_id, p.name, p.slug, p.status AS product_status,
                        (SELECT COUNT(*) FROM product_skus x WHERE x.product_id = p.id AND x.status='active') AS variant_count,
                        COALESCE((SELECT path FROM product_images i WHERE i.id = s.image_id),
                                 (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_primary DESC, i.sort_order, i.id LIMIT 1)) AS image
                 FROM product_skus s JOIN products p ON p.id = s.product_id WHERE s.id IN ($in)",
                $params
            );
            $bySku = [];
            foreach ($rows as $r) {
                $bySku[(int) $r['id']] = $r;
            }
            foreach ($cart as $skuId => $qty) {
                $r = $bySku[(int) $skuId] ?? null;
                if (!$r || $r['sku_status'] !== 'active' || $r['product_status'] !== 'active') {
                    $warnings[] = 'Một sản phẩm trong giỏ đã ngừng bán và đã được loại bỏ.';
                    self::remove((int) $skuId);
                    continue;
                }
                $available = (int) $r['available'];
                $ok = $available >= $qty;
                if (!$ok) {
                    $warnings[] = $available > 0
                        ? "“{$r['name']}” chỉ còn $available sản phẩm, vui lòng giảm số lượng."
                        : "“{$r['name']}” đã hết hàng, vui lòng xóa khỏi giỏ.";
                }
                $line = (int) $r['price'] * (int) $qty;
                $subtotal += $line;
                $lines[] = $r + ['quantity' => (int) $qty, 'line_total' => $line, 'stock_ok' => $ok];
            }
        }

        $discount = 0;
        $coupon = null;
        $couponError = null;
        $code = $_SESSION['cart_coupon'] ?? null;
        if ($code && $subtotal > 0) {
            try {
                $res = CouponService::evaluate($code, $subtotal);
                $coupon = $res['coupon'];
                $discount = $res['discount'];
            } catch (ValidationException $e) {
                $couponError = $e->getMessage();
            }
        }
        $shipping = self::shippingFee($subtotal - $discount, $subtotal);
        return [
            'lines' => $lines,
            'warnings' => array_values(array_unique($warnings)),
            'count' => array_sum(array_column($lines, 'quantity')),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'coupon' => $coupon,
            'coupon_code' => $code,
            'coupon_error' => $couponError,
            'shipping' => $shipping,
            'total' => max(0, $subtotal - $discount + $shipping),
            'can_checkout' => $lines && !array_filter($lines, fn ($l) => !$l['stock_ok']),
            'free_shipping_threshold' => (int) App::config('shop.free_shipping_threshold'),
        ];
    }

    public static function shippingFee(int $afterDiscount, int $subtotal): int
    {
        if ($subtotal <= 0) {
            return 0;
        }
        $threshold = (int) App::config('shop.free_shipping_threshold');
        return ($threshold > 0 && $afterDiscount >= $threshold) ? 0 : (int) App::config('shop.shipping_fee');
    }
}
