<?php
namespace App\Services;

use App\Core\Database;

/**
 * Tồn kho (Khánh phụ trách). Chính sách:
 *  - Đơn ONLINE: GIỮ hàng (stock_reserved += qty) khi đặt, trong PAYMENT_TIMEOUT_MIN phút.
 *      + thanh toán được cổng xác nhận  -> TRỪ hàng (on_hand -= qty, reserved -= qty), stock_state = committed
 *      + hết hạn / hủy khi chưa trả tiền -> GIẢI PHÓNG (reserved -= qty), stock_state = released
 *  - Đơn COD: TRỪ hàng ngay khi đặt (stock_state = committed).
 *      + hủy (trước khi hoàn tất) -> HOÀN kho (on_hand += qty), stock_state = released
 *  - Mọi thao tác chạy bên trong transaction của bên gọi, sau khi đã khóa dòng orders bằng FOR UPDATE.
 *    Điều kiện "WHERE stock_state = ..." đảm bảo mỗi bước chỉ chạy đúng một lần.
 */
final class InventoryService
{
    /**
     * Khóa các SKU theo thứ tự id tăng dần (tránh deadlock) và trả về thông tin để kiểm tra.
     * Phải gọi trong transaction.
     */
    public static function lockSkus(array $skuIds): array
    {
        $skuIds = array_values(array_unique(array_map('intval', $skuIds)));
        sort($skuIds);
        if (!$skuIds) {
            return [];
        }
        [$in, $params] = Database::inClause($skuIds);
        $rows = Database::all(
            "SELECT s.*, p.name AS product_name, p.status AS product_status, p.id AS pid, p.slug AS product_slug
             FROM product_skus s JOIN products p ON p.id = s.product_id
             WHERE s.id IN ($in) ORDER BY s.id FOR UPDATE",
            $params
        );
        $out = [];
        foreach ($rows as $r) {
            $r['available'] = max(0, (int) $r['stock_on_hand'] - (int) $r['stock_reserved']);
            $out[(int) $r['id']] = $r;
        }
        return $out;
    }

    public static function reserve(array $items): void
    {
        foreach ($items as $it) {
            $n = Database::query(
                'UPDATE product_skus SET stock_reserved = stock_reserved + :q
                 WHERE id = :id AND stock_on_hand - stock_reserved >= :q2',
                ['q' => (int) $it['quantity'], 'q2' => (int) $it['quantity'], 'id' => (int) $it['sku_id']]
            )->rowCount();
            if ($n !== 1) {
                throw new \App\Core\ValidationException('Sản phẩm vừa hết hàng, vui lòng kiểm tra lại giỏ hàng.');
            }
        }
    }

    public static function deductDirect(array $items): void
    {
        foreach ($items as $it) {
            $n = Database::query(
                'UPDATE product_skus SET stock_on_hand = stock_on_hand - :q
                 WHERE id = :id AND stock_on_hand - stock_reserved >= :q2',
                ['q' => (int) $it['quantity'], 'q2' => (int) $it['quantity'], 'id' => (int) $it['sku_id']]
            )->rowCount();
            if ($n !== 1) {
                throw new \App\Core\ValidationException('Sản phẩm vừa hết hàng, vui lòng kiểm tra lại giỏ hàng.');
            }
            self::bumpSold((int) $it['sku_id'], (int) $it['quantity']);
        }
    }

    /** Giữ hàng -> trừ hàng. Trả về true nếu thực sự thực hiện (chỉ 1 lần). */
    public static function commitReserved(int $orderId): bool
    {
        $n = Database::query(
            "UPDATE orders SET stock_state = 'committed' WHERE id = ? AND stock_state = 'reserved'",
            [$orderId]
        )->rowCount();
        if ($n !== 1) {
            return false;
        }
        foreach (self::items($orderId) as $it) {
            Database::query(
                'UPDATE product_skus SET stock_on_hand = stock_on_hand - :q, stock_reserved = stock_reserved - :q2 WHERE id = :id',
                ['q' => (int) $it['quantity'], 'q2' => (int) $it['quantity'], 'id' => (int) $it['sku_id']]
            );
            self::bumpSold((int) $it['sku_id'], (int) $it['quantity']);
        }
        return true;
    }

    /** Trả hàng về kho theo stock_state hiện tại. Trả về true nếu thực sự thực hiện. */
    public static function release(int $orderId): bool
    {
        $state = Database::value('SELECT stock_state FROM orders WHERE id = ?', [$orderId]);
        if ($state === 'released' || $state === null) {
            return false;
        }
        $n = Database::query(
            "UPDATE orders SET stock_state = 'released' WHERE id = ? AND stock_state = ?",
            [$orderId, $state]
        )->rowCount();
        if ($n !== 1) {
            return false;
        }
        foreach (self::items($orderId) as $it) {
            if ($state === 'reserved') {
                Database::query(
                    'UPDATE product_skus SET stock_reserved = GREATEST(stock_reserved - :q, 0) WHERE id = :id',
                    ['q' => (int) $it['quantity'], 'id' => (int) $it['sku_id']]
                );
            } else {
                Database::query(
                    'UPDATE product_skus SET stock_on_hand = stock_on_hand + :q WHERE id = :id',
                    ['q' => (int) $it['quantity'], 'id' => (int) $it['sku_id']]
                );
                Database::query(
                    'UPDATE products p JOIN product_skus s ON s.product_id = p.id
                     SET p.sold_count = GREATEST(CAST(p.sold_count AS SIGNED) - :q, 0) WHERE s.id = :id',
                    ['q' => (int) $it['quantity'], 'id' => (int) $it['sku_id']]
                );
            }
        }
        return true;
    }

    /**
     * Dùng khi tiền về muộn cho đơn đã hết hạn và nhân viên quyết định vẫn giao:
     * trừ kho trực tiếp nếu còn đủ hàng.
     */
    public static function recommitReleased(int $orderId): bool
    {
        $items = self::items($orderId);
        $locked = self::lockSkus(array_column($items, 'sku_id'));
        foreach ($items as $it) {
            if (($locked[(int) $it['sku_id']]['available'] ?? 0) < (int) $it['quantity']) {
                return false;
            }
        }
        $n = Database::query(
            "UPDATE orders SET stock_state = 'committed' WHERE id = ? AND stock_state = 'released'",
            [$orderId]
        )->rowCount();
        if ($n !== 1) {
            return false;
        }
        self::deductDirect($items);
        return true;
    }

    private static function items(int $orderId): array
    {
        return Database::all('SELECT sku_id, quantity FROM order_items WHERE order_id = ? ORDER BY sku_id', [$orderId]);
    }

    private static function bumpSold(int $skuId, int $qty): void
    {
        Database::query(
            'UPDATE products p JOIN product_skus s ON s.product_id = p.id SET p.sold_count = p.sold_count + :q WHERE s.id = :id',
            ['q' => $qty, 'id' => $skuId]
        );
    }
}
