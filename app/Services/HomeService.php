<?php
namespace App\Services;

use App\Core\Database;
use App\Core\RateLimiter;

/**
 * Dữ liệu cho các khối trang chủ (Mai phụ trách giao diện).
 * Mọi khối đều lấy từ CSDL; khối nào không có dữ liệu thì view ẩn đi, không dựng dữ liệu giả.
 */
final class HomeService
{
    /** Tab "Khám phá": [nhãn, slug danh mục | null = gợi ý theo bán chạy]. */
    private const EXPLORE = [
        ['Gợi ý hôm nay', null],
        ['Son môi', 'son-moi'],
        ['Makeup nền', 'kem-nen'],
        ['Mặt nạ', 'mat-na'],
        ['Chăm sóc da', 'cham-soc-da'],
    ];

    /** Các khối sản phẩm theo danh mục phía dưới trang chủ. */
    private const SECTIONS = ['cham-soc-da', 'trang-diem', 'chong-nang', 'mat-na', 'cham-soc-co-the', 'cham-soc-toc'];

    public static function banners(string $position, int $limit = 10): array
    {
        $now = date('Y-m-d H:i:s');
        return Database::all(
            'SELECT * FROM banners WHERE is_active = 1 AND position = ?
               AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?)
             ORDER BY sort_order, id LIMIT ' . (int) $limit,
            [$position, $now, $now]
        );
    }

    /** Chiến dịch có đếm ngược: bắt buộc có ends_at trong tương lai (đếm tới mốc thật trong CSDL). */
    public static function campaign(): ?array
    {
        $now = date('Y-m-d H:i:s');
        return Database::one(
            "SELECT * FROM banners WHERE is_active = 1 AND position = 'campaign' AND ends_at IS NOT NULL AND ends_at > ?
               AND (starts_at IS NULL OR starts_at <= ?) ORDER BY sort_order, id LIMIT 1",
            [$now, $now]
        );
    }

    /**
     * Sân khấu 3D giữa trang chủ: sản phẩm theo HOME_SPOTLIGHT (phải có mô hình 3D đang bật).
     * Không có -> lấy mô hình trưng bày đầu tiên. @return array{product: array, model: array}|null
     */
    public static function spotlight(): ?array
    {
        $sql = "SELECT pm.*, p.id AS pid FROM product_models pm JOIN products p ON p.id = pm.product_id
                WHERE pm.is_enabled = 1 AND p.status = 'active'";
        $row = Database::one($sql . ' AND p.slug = ?', [(string) config('home.spotlight')])
            ?? Database::one($sql . ' ORDER BY pm.show_in_showcase DESC, pm.showcase_order, pm.id LIMIT 1');
        if (!$row) {
            return null;
        }
        $card = CatalogService::cardsByIds([(int) $row['pid']])[0] ?? null;
        if (!$card) {
            return null;
        }
        $attrs = Database::all('SELECT ingredients, texture, description FROM products WHERE id = ?', [(int) $row['pid']])[0] ?? [];
        $skus = Database::all("SELECT id, variant_name, price, compare_at_price, GREATEST(stock_on_hand - stock_reserved, 0) AS available
                               FROM product_skus WHERE product_id = ? AND status = 'active' ORDER BY is_default DESC, sort_order, id", [(int) $row['pid']]);
        return ['product' => $card + $attrs, 'model' => $row, 'skus' => $skus];
    }

    /**
     * Bài viết minh họa của bản demo (ảnh bìa vẽ sẵn media/articles/*.svg) được ẩn khi đã có bài viết thật.
     * Trả về đoạn điều kiện SQL thêm vào truy vấn bảng articles (bí danh $alias).
     */
    public static function articleFilter(string $alias = ''): string
    {
        static $hasReal = null;
        $hasReal ??= (bool) Database::value("SELECT 1 FROM articles WHERE status = 'published' AND cover_image IS NOT NULL AND cover_image NOT LIKE 'media/articles/%' LIMIT 1");
        $col = ($alias !== '' ? $alias . '.' : '') . 'cover_image';
        return $hasReal ? " AND ($col IS NULL OR $col NOT LIKE 'media/articles/%')" : '';
    }

    public static function coupons(int $limit = 4): array
    {
        return Database::all(
            'SELECT * FROM coupons WHERE is_active = 1 AND (starts_at IS NULL OR starts_at <= NOW())
               AND (ends_at IS NULL OR ends_at >= NOW())
             ORDER BY min_subtotal LIMIT ' . (int) $limit
        );
    }

    private static function category(string $slug): ?array
    {
        static $cache = [];
        if (!array_key_exists($slug, $cache)) {
            $cache[$slug] = Database::one('SELECT * FROM categories WHERE slug = ? AND is_active = 1', [$slug]);
        }
        return $cache[$slug];
    }

    /** @return array{items: array, total: int} */
    private static function byCategory(string $slug, int $limit, string $sort = 'popular'): array
    {
        $cat = self::category($slug);
        if (!$cat) {
            return ['items' => [], 'total' => 0];
        }
        $res = CatalogService::search(['category_ids' => CatalogService::descendantIds((int) $cat['id']), 'sort' => $sort], 1, $limit);
        return ['items' => $res['items'], 'total' => $res['pager']->total];
    }

    public static function exploreTabs(int $limit = 10): array
    {
        $tabs = [];
        foreach (self::EXPLORE as $i => [$label, $slug]) {
            if ($slug === null) {
                $items = CatalogService::bestSellers($limit);
                $url = url('/san-pham', ['sort' => 'popular']);
            } else {
                $items = self::byCategory($slug, $limit)['items'];
                $url = url('/danh-muc/' . $slug);
            }
            if ($items) {
                $tabs[] = ['key' => 'explore-' . $i, 'label' => $label, 'items' => $items, 'url' => $url];
            }
        }
        return $tabs;
    }

    /** Vòng tròn danh mục: các danh mục con (có ảnh), tối đa $limit. */
    public static function hotCategories(int $limit = 13): array
    {
        return Database::all(
            'SELECT c.* FROM categories c WHERE c.is_active = 1 AND c.parent_id IS NOT NULL
             ORDER BY c.is_featured DESC, c.parent_id, c.sort_order LIMIT ' . (int) $limit
        );
    }

    /** Sự kiện: banner + 2 sản phẩm của danh mục/thương hiệu mà banner trỏ tới. */
    public static function events(): array
    {
        $out = [];
        foreach (self::banners('event', 2) as $b) {
            $items = [];
            $link = (string) $b['link_url'];
            if (preg_match('#^/danh-muc/([a-z0-9-]+)$#', $link, $m)) {
                $items = self::byCategory($m[1], 2)['items'];
            } elseif (preg_match('#^/thuong-hieu/([a-z0-9-]+)$#', $link, $m)) {
                $brand = Database::one('SELECT id FROM brands WHERE slug = ? AND is_active = 1', [$m[1]]);
                if ($brand) {
                    $items = CatalogService::search(['brand_ids' => [(int) $brand['id']], 'sort' => 'popular'], 1, 2)['items'];
                }
            } elseif ($link === '/khuyen-mai') {
                $items = CatalogService::deals(2);
            }
            if (!$items) {
                $items = CatalogService::bestSellers(2);
            }
            $out[] = ['banner' => $b, 'items' => $items];
        }
        return $out;
    }

    /** Thương hiệu nổi bật: thương hiệu nhiều sản phẩm nhất, mỗi thương hiệu tối đa $perBrand sản phẩm. */
    public static function brandBlocks(int $brands = 6, int $perBrand = 8): array
    {
        $rows = Database::all(
            "SELECT b.*, COUNT(p.id) AS product_count FROM brands b
             JOIN products p ON p.brand_id = b.id AND p.status = 'active'
             WHERE b.is_active = 1 GROUP BY b.id ORDER BY b.is_featured DESC, product_count DESC, b.sort_order LIMIT " . (int) $brands
        );
        $out = [];
        foreach ($rows as $b) {
            $res = CatalogService::search(['brand_ids' => [(int) $b['id']], 'sort' => 'popular'], 1, $perBrand);
            if ($res['items']) {
                $out[] = ['brand' => $b, 'items' => $res['items'], 'total' => $res['pager']->total];
            }
        }
        return $out;
    }

    public static function categorySections(int $limit = 10): array
    {
        $out = [];
        foreach (self::SECTIONS as $slug) {
            $cat = self::category($slug);
            $res = self::byCategory($slug, $limit);
            if ($cat && $res['items']) {
                $out[] = ['category' => $cat, 'items' => $res['items'], 'total' => $res['total']];
            }
        }
        return $out;
    }

    public static function dealTabs(int $limit = 10): array
    {
        $defs = [
            ['Giảm sâu', ['on_sale' => true, 'in_stock' => true, 'sort' => 'discount'], url('/khuyen-mai')],
            ['Mới về', ['sort' => 'newest'], url('/san-pham', ['sort' => 'newest'])],
            ['Bán chạy', ['sort' => 'popular'], url('/san-pham', ['sort' => 'popular'])],
            ['Xem được 3D', ['has_3d' => true, 'sort' => 'popular'], url('/san-pham', ['has3d' => 1])],
        ];
        $tabs = [];
        foreach ($defs as $i => [$label, $filters, $u]) {
            $items = CatalogService::search($filters, 1, $limit)['items'];
            if ($items) {
                $tabs[] = ['key' => 'deal-' . $i, 'label' => $label, 'items' => $items, 'url' => $u];
            }
        }
        return $tabs;
    }

    // ------------------------------------------------------------ Từ khóa tìm kiếm

    public static function normalizeTerm(string $q): string
    {
        $q = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $q)));
        return mb_strlen($q) >= 2 && mb_strlen($q) <= 60 ? $q : '';
    }

    /** Ghi lượt tìm có kết quả. Giới hạn theo IP để một người không tự đẩy "xu hướng"; IP không được lưu vào search_logs. */
    public static function logSearch(string $q, string $ip): void
    {
        $term = self::normalizeTerm($q);
        if ($term === '' || !RateLimiter::hit('search_log', $ip, 20, 3600)) {
            return;
        }
        try {
            Database::insert('search_logs', ['term' => $term]);
        } catch (\Throwable) {
            // Bảng chưa có (CSDL cũ chưa nâng cấp) -> bỏ qua, không làm hỏng trang tìm kiếm.
        }
    }

    /**
     * "Xu hướng tìm kiếm" = từ khóa được tìm >= 2 lần trong 30 ngày.
     * Chưa đủ dữ liệu -> trả về "Gợi ý tìm kiếm" từ tên danh mục (ghi rõ nhãn khác).
     * @return array{label: string, items: array<int, array{term: string, url: string, image: ?string}>}
     */
    public static function searchTrends(int $limit = 8): array
    {
        $rows = [];
        try {
            $rows = Database::all(
                'SELECT term, COUNT(*) AS c FROM search_logs WHERE created_at >= (NOW() - INTERVAL 30 DAY)
                 GROUP BY term HAVING c >= 2 ORDER BY c DESC, MAX(created_at) DESC LIMIT ' . (int) $limit
            );
        } catch (\Throwable) {
            $rows = [];
        }
        $items = [];
        foreach ($rows as $r) {
            $hit = CatalogService::search(['q' => $r['term'], 'sort' => 'popular'], 1, 1)['items'][0] ?? null;
            if ($hit) {
                $items[] = ['term' => $r['term'], 'url' => url('/tim-kiem', ['q' => $r['term']]), 'image' => $hit['image']];
            }
        }
        if (count($items) >= 4) {
            return ['label' => 'Xu hướng tìm kiếm', 'note' => 'Từ khóa được tìm nhiều trong 30 ngày qua', 'items' => $items];
        }
        $cats = Database::all('SELECT id, name, slug, image FROM categories WHERE is_active = 1 AND parent_id IS NOT NULL ORDER BY is_featured DESC, sort_order LIMIT ' . (int) $limit);
        return [
            'label' => 'Gợi ý tìm kiếm',
            'note' => null,
            'items' => array_map(fn ($c) => ['term' => $c['name'], 'url' => url('/tim-kiem', ['q' => $c['name']]), 'image' => CatalogService::categoryImage($c)], $cats),
        ];
    }
}
