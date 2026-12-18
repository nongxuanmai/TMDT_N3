<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Paginator;

/**
 * Truy vấn catalog cho phía khách (Khánh phụ trách): danh sách, lọc, tìm kiếm, chi tiết.
 * Tất cả tham số đi qua prepared statements; cột sắp xếp lấy từ whitelist.
 */
final class CatalogService
{
    public const SORTS = [
        'popular' => ['label' => 'Bán chạy', 'sql' => 'p.sold_count DESC, p.id DESC'],
        'newest' => ['label' => 'Mới nhất', 'sql' => 'p.created_at DESC, p.id DESC'],
        'price_asc' => ['label' => 'Giá tăng dần', 'sql' => 'agg.min_price ASC, p.id DESC'],
        'price_desc' => ['label' => 'Giá giảm dần', 'sql' => 'agg.min_price DESC, p.id DESC'],
        'discount' => ['label' => 'Giảm giá nhiều', 'sql' => 'discount_pct DESC, p.sold_count DESC'],
        'name' => ['label' => 'Tên A-Z', 'sql' => 'p.name ASC'],
    ];

    public const ATTR_LABELS = [
        'skin_type' => [
            'da-dau' => 'Da dầu', 'da-kho' => 'Da khô', 'da-hon-hop' => 'Da hỗn hợp',
            'da-nhay-cam' => 'Da nhạy cảm', 'da-thuong' => 'Da thường', 'moi-loai-da' => 'Mọi loại da',
        ],
        'concern' => [
            'mun' => 'Mụn', 'tham-nam' => 'Thâm, không đều màu', 'lao-hoa' => 'Lão hóa, nếp nhăn',
            'thieu-am' => 'Thiếu ẩm', 'lo-chan-long' => 'Lỗ chân lông', 'kich-ung' => 'Kích ứng, đỏ da',
            'chong-nang' => 'Chống nắng', 'xin-mau' => 'Da xỉn màu', 'trang-diem' => 'Trang điểm',
            'gau-toc' => 'Tóc & da đầu', 'duong-the' => 'Dưỡng thể',
        ],
        'free_from' => [
            'huong-lieu' => 'Không hương liệu', 'con' => 'Không cồn', 'paraben' => 'Không paraben',
            'dau-khoang' => 'Không dầu khoáng', 'sulfate' => 'Không sulfate',
        ],
    ];

    private const BASE_SELECT = "
        SELECT p.id, p.name, p.slug, p.status, p.sold_count, p.short_description, p.created_at,
               b.name AS brand_name, b.slug AS brand_slug, c.name AS category_name, c.slug AS category_slug,
               agg.min_price, agg.max_price, agg.available, agg.sku_count,
               d.id AS default_sku_id, d.price AS default_price, d.compare_at_price AS default_compare,
               GREATEST(COALESCE(d.compare_at_price,0) - d.price, 0) * 100 / GREATEST(COALESCE(d.compare_at_price, d.price), 1) AS discount_pct,
               (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_primary DESC, i.sort_order, i.id LIMIT 1) AS image,
               (SELECT pm.id FROM product_models pm WHERE pm.product_id = p.id AND pm.is_enabled = 1 LIMIT 1) AS model_id
        FROM products p
        JOIN brands b ON b.id = p.brand_id
        JOIN categories c ON c.id = p.category_id
        JOIN (
            SELECT product_id, MIN(price) AS min_price, MAX(price) AS max_price, COUNT(*) AS sku_count,
                   SUM(GREATEST(stock_on_hand - stock_reserved, 0)) AS available
            FROM product_skus WHERE status = 'active' GROUP BY product_id
        ) agg ON agg.product_id = p.id
        LEFT JOIN product_skus d ON d.id = (
            SELECT s2.id FROM product_skus s2 WHERE s2.product_id = p.id AND s2.status = 'active'
            ORDER BY s2.is_default DESC, s2.sort_order, s2.id LIMIT 1
        )";

    /** @return array{items: array, pager: Paginator, sort: string} */
    public static function search(array $f, int $page = 1, int $perPage = 12): array
    {
        $where = ["p.status = 'active'", 'b.is_active = 1', 'c.is_active = 1'];
        $params = [];

        if (!empty($f['category_ids'])) {
            [$in, $p] = Database::inClause($f['category_ids'], 'cat');
            $where[] = "p.category_id IN ($in)";
            $params += $p;
        }
        if (!empty($f['brand_ids'])) {
            [$in, $p] = Database::inClause($f['brand_ids'], 'br');
            $where[] = "p.brand_id IN ($in)";
            $params += $p;
        }
        if (!empty($f['q'])) {
            $words = array_slice(array_filter(explode(' ', unaccent((string) $f['q']))), 0, 6);
            foreach ($words as $i => $w) {
                $where[] = "p.search_text LIKE :q$i";
                $params["q$i"] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $w) . '%';
            }
        }
        if (isset($f['min_price']) && $f['min_price'] !== null) {
            $where[] = 'agg.min_price >= :minp';
            $params['minp'] = (int) $f['min_price'];
        }
        if (isset($f['max_price']) && $f['max_price'] !== null) {
            $where[] = 'agg.min_price <= :maxp';
            $params['maxp'] = (int) $f['max_price'];
        }
        foreach (['skin_type', 'concern', 'free_from'] as $key) {
            $vals = array_values(array_intersect((array) ($f[$key] ?? []), array_keys(self::ATTR_LABELS[$key])));
            if ($vals) {
                [$in, $p] = Database::inClause($vals, $key);
                $where[] = "EXISTS (SELECT 1 FROM product_attributes a WHERE a.product_id = p.id AND a.attr_key = '$key' AND a.attr_value IN ($in))";
                $params += $p;
            }
        }
        if (!empty($f['in_stock'])) {
            $where[] = 'agg.available > 0';
        }
        if (!empty($f['on_sale'])) {
            $where[] = 'd.compare_at_price > d.price';
        }
        if (!empty($f['has_3d'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_models pm2 WHERE pm2.product_id = p.id AND pm2.is_enabled = 1)';
        }

        $sortKey = array_key_exists($f['sort'] ?? '', self::SORTS) ? $f['sort'] : 'popular';
        $whereSql = implode(' AND ', $where);

        $total = (int) Database::value(
            "SELECT COUNT(*) FROM (" . self::BASE_SELECT . " WHERE $whereSql) t",
            $params
        );
        $pager = new Paginator($total, $perPage, $page);
        $sql = self::BASE_SELECT . " WHERE $whereSql ORDER BY " . self::SORTS[$sortKey]['sql']
            . ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $pager->offset;
        $items = Database::all($sql, $params);
        return ['items' => $items, 'pager' => $pager, 'sort' => $sortKey];
    }

    public static function cardsByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        [$in, $params] = Database::inClause($ids);
        $rows = Database::all(self::BASE_SELECT . " WHERE p.id IN ($in) AND p.status <> 'inactive'", $params);
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int) $r['id']] = $r;
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $out[] = $byId[$id];
            }
        }
        return $out;
    }

    public static function featured(int $limit = 8): array
    {
        return Database::all(self::BASE_SELECT . " WHERE p.status = 'active' AND p.is_featured = 1 ORDER BY p.sold_count DESC LIMIT " . (int) $limit);
    }

    public static function bestSellers(int $limit = 8): array
    {
        return Database::all(self::BASE_SELECT . " WHERE p.status = 'active' ORDER BY agg.available > 0 DESC, p.sold_count DESC LIMIT " . (int) $limit);
    }

    /** Ưu đãi hợp lệ: giá bán < giá trước giảm và còn hàng. */
    public static function deals(int $limit = 8): array
    {
        return Database::all(self::BASE_SELECT . " WHERE p.status = 'active' AND d.compare_at_price > d.price AND agg.available > 0
            ORDER BY discount_pct DESC LIMIT " . (int) $limit);
    }

    public static function related(array $product, int $limit = 8): array
    {
        return Database::all(
            self::BASE_SELECT . " WHERE p.status = 'active' AND p.id <> :id AND (p.category_id = :cat OR p.brand_id = :br)
             ORDER BY (p.category_id = :cat2) DESC, p.sold_count DESC LIMIT " . (int) $limit,
            ['id' => (int) $product['id'], 'cat' => (int) $product['category_id'], 'br' => (int) $product['brand_id'], 'cat2' => (int) $product['category_id']]
        );
    }

    public static function suggest(string $q, int $limit = 6): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $res = self::search(['q' => $q, 'sort' => 'popular'], 1, $limit);
        return array_map(fn ($r) => [
            'name' => $r['name'],
            'brand' => $r['brand_name'],
            'price' => money((int) $r['min_price']),
            'url' => url('/san-pham/' . $r['slug']),
            'image' => media($r['image']),
            'in_stock' => (int) $r['available'] > 0,
        ], $res['items']);
    }

    /** Chi tiết sản phẩm. Trả về null nếu không tồn tại hoặc bị ẩn (inactive). */
    public static function productBySlug(string $slug): ?array
    {
        $p = Database::one(
            "SELECT p.*, b.name AS brand_name, b.slug AS brand_slug, b.origin AS brand_origin,
                    c.name AS category_name, c.slug AS category_slug, c.parent_id AS category_parent
             FROM products p JOIN brands b ON b.id = p.brand_id JOIN categories c ON c.id = p.category_id
             WHERE p.slug = ? AND p.status <> 'inactive'",
            [$slug]
        );
        if (!$p) {
            return null;
        }
        $pid = (int) $p['id'];
        $p['images'] = Database::all('SELECT id, path, alt FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id', [$pid]);
        $p['skus'] = Database::all(
            "SELECT id, sku_code, variant_name, price, compare_at_price, image_id, is_default,
                    GREATEST(stock_on_hand - stock_reserved, 0) AS available
             FROM product_skus WHERE product_id = ? AND status = 'active' ORDER BY is_default DESC, sort_order, id",
            [$pid]
        );
        $p['attributes'] = [];
        foreach (Database::all('SELECT attr_key, attr_value FROM product_attributes WHERE product_id = ?', [$pid]) as $a) {
            $p['attributes'][$a['attr_key']][] = $a['attr_value'];
        }
        $p['model'] = Database::one('SELECT * FROM product_models WHERE product_id = ? AND is_enabled = 1', [$pid]);
        return $p;
    }

    public static function categoryTree(bool $activeOnly = true): array
    {
        $rows = Database::all('SELECT * FROM categories' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, name');
        $byParent = [];
        foreach ($rows as $r) {
            $byParent[(int) ($r['parent_id'] ?? 0)][] = $r;
        }
        $build = function (int $parent) use (&$build, $byParent): array {
            $out = [];
            foreach ($byParent[$parent] ?? [] as $r) {
                $r['children'] = $build((int) $r['id']);
                $out[] = $r;
            }
            return $out;
        };
        return $build(0);
    }

    /** id danh mục + tất cả danh mục con cháu. */
    /**
     * Ảnh đại diện danh mục. Ảnh minh họa vẽ sẵn của bản demo (media/categories/*.svg) hoặc chưa có ảnh
     * -> dùng ảnh thật của sản phẩm bán chạy nhất trong danh mục (ưu tiên sản phẩm chưa dùng cho danh mục khác).
     */
    public static function categoryImage(array $cat): string
    {
        static $cache = [];
        static $used = [];
        $img = (string) ($cat['image'] ?? '');
        if ($img !== '' && !str_starts_with($img, 'media/categories/')) {
            return $img;
        }
        $id = (int) ($cat['id'] ?? 0);
        if (isset($cache[$id])) {
            return $cache[$id];
        }
        [$in, $prm] = Database::inClause(self::descendantIds($id), 'c');
        $rows = Database::all(
            "SELECT p.id, pi.path FROM products p
               JOIN product_images pi ON pi.product_id = p.id AND pi.is_primary = 1
             WHERE p.status = 'active' AND p.category_id IN ($in) AND pi.path NOT LIKE '%.svg'
             ORDER BY p.sold_count DESC, p.id LIMIT 6",
            $prm
        );
        $pick = null;
        foreach ($rows as $r) {
            if (!isset($used[(int) $r['id']])) {
                $pick = $r;
                break;
            }
        }
        $pick ??= $rows[0] ?? null;
        if ($pick) {
            $used[(int) $pick['id']] = true;
        }
        return $cache[$id] = $pick['path'] ?? ($img !== '' ? $img : 'assets/img/placeholder.svg');
    }

    public static function descendantIds(int $categoryId): array
    {
        $all = Database::all('SELECT id, parent_id FROM categories');
        $children = [];
        foreach ($all as $r) {
            $children[(int) ($r['parent_id'] ?? 0)][] = (int) $r['id'];
        }
        $out = [$categoryId];
        $stack = [$categoryId];
        while ($stack) {
            $id = array_pop($stack);
            foreach ($children[$id] ?? [] as $c) {
                if (!in_array($c, $out, true)) {
                    $out[] = $c;
                    $stack[] = $c;
                }
            }
        }
        return $out;
    }

    public static function breadcrumb(int $categoryId): array
    {
        $trail = [];
        $guard = 0;
        while ($categoryId && $guard++ < 10) {
            $c = Database::one('SELECT id, name, slug, parent_id FROM categories WHERE id = ?', [$categoryId]);
            if (!$c) {
                break;
            }
            array_unshift($trail, $c);
            $categoryId = (int) ($c['parent_id'] ?? 0);
        }
        return $trail;
    }

    public static function brands(bool $featuredOnly = false): array
    {
        return Database::all(
            'SELECT b.*, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.status = \'active\') AS product_count
             FROM brands b WHERE b.is_active = 1' . ($featuredOnly ? ' AND b.is_featured = 1' : '') . ' ORDER BY b.sort_order, b.name'
        );
    }

    public static function showcaseModels(int $limit = 4): array
    {
        return Database::all(
            "SELECT pm.*, p.name, p.slug, p.short_description, b.name AS brand_name,
                    (SELECT MIN(price) FROM product_skus s WHERE s.product_id = p.id AND s.status='active') AS min_price,
                    (SELECT SUM(GREATEST(stock_on_hand - stock_reserved,0)) FROM product_skus s WHERE s.product_id = p.id AND s.status='active') AS available
             FROM product_models pm JOIN products p ON p.id = pm.product_id JOIN brands b ON b.id = p.brand_id
             WHERE pm.is_enabled = 1 AND pm.show_in_showcase = 1 AND p.status = 'active'
             ORDER BY pm.showcase_order, pm.id LIMIT " . (int) $limit
        );
    }

    /** Dựng lại search_text khi tạo/sửa sản phẩm. */
    public static function refreshSearchText(int $productId): void
    {
        $r = Database::one(
            'SELECT p.name, p.short_description, b.name AS brand, c.name AS cat FROM products p
             JOIN brands b ON b.id = p.brand_id JOIN categories c ON c.id = p.category_id WHERE p.id = ?',
            [$productId]
        );
        if ($r) {
            $txt = unaccent($r['name'] . ' ' . $r['brand'] . ' ' . $r['cat'] . ' ' . $r['short_description']);
            Database::query('UPDATE products SET search_text = ? WHERE id = ?', [mb_substr($txt, 0, 1000), $productId]);
        }
    }
}
