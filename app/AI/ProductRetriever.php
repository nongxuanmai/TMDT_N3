<?php
namespace App\AI;

use App\Core\Database;
use App\Services\CatalogService;

/**
 * Tìm sản phẩm ứng viên từ CSDL theo hồ sơ + tin nhắn (chạy hoàn toàn ở PHP).
 * Chỉ những sản phẩm này (dữ liệu tối thiểu) mới được gửi cho AI.
 */
final class ProductRetriever
{
    /** từ khóa (không dấu) => slug danh mục */
    public const CATEGORY_KEYWORDS = [
        'tay trang' => 'tay-trang', 'sua rua mat' => 'sua-rua-mat', 'rua mat' => 'sua-rua-mat', 'cleanser' => 'sua-rua-mat',
        'toner' => 'toner', 'nuoc hoa hong' => 'toner', 'serum' => 'serum', 'tinh chat' => 'serum', 'ampoule' => 'serum',
        'kem duong' => 'kem-duong', 'duong am' => 'kem-duong', 'moisturizer' => 'kem-duong',
        'chong nang' => 'chong-nang', 'kcn' => 'chong-nang', 'sunscreen' => 'chong-nang', 'spf' => 'chong-nang',
        'mat na' => 'mat-na', 'son' => 'son-moi', 'cushion' => 'kem-nen', 'kem nen' => 'kem-nen',
        'sua tam' => 'sua-tam', 'duong the' => 'duong-the', 'body' => 'duong-the', 'dau goi' => 'dau-goi-xa', 'toc' => 'dau-goi-xa',
    ];

    public const SKIN_KEYWORDS = [
        'da dau' => 'da-dau', 'nhieu dau' => 'da-dau', 'da kho' => 'da-kho', 'kho rap' => 'da-kho', 'bong troc' => 'da-kho',
        'hon hop' => 'da-hon-hop', 'nhay cam' => 'da-nhay-cam', 'de kich ung' => 'da-nhay-cam', 'da thuong' => 'da-thuong',
    ];

    public const CONCERN_KEYWORDS = [
        'mun' => 'mun', 'tham' => 'tham-nam', 'nam da' => 'tham-nam', 'dom nau' => 'tham-nam', 'khong deu mau' => 'tham-nam', 'lao hoa' => 'lao-hoa', 'nep nhan' => 'lao-hoa',
        'thieu am' => 'thieu-am', 'mat nuoc' => 'thieu-am', 'lo chan long' => 'lo-chan-long', 'do da' => 'kich-ung', 'kich ung' => 'kich-ung',
        'chong nang' => 'chong-nang', 'xin mau' => 'xin-mau', 'da sam' => 'xin-mau', 'gau' => 'gau-toc', 'rung toc' => 'gau-toc',
    ];

    public const ROUTINE_STEPS = [
        'tay-trang' => 'Tẩy trang (buổi tối)',
        'sua-rua-mat' => 'Làm sạch',
        'toner' => 'Cân bằng (toner)',
        'serum' => 'Đặc trị (serum)',
        'kem-duong' => 'Dưỡng ẩm',
        'chong-nang' => 'Chống nắng (buổi sáng)',
    ];

    /** Rút thông tin từ câu chữ tự do của khách (bổ sung cho hồ sơ). */
    public static function detect(string $message): array
    {
        $t = ' ' . unaccent($message) . ' ';
        $cats = [];
        foreach (self::CATEGORY_KEYWORDS as $kw => $slug) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/', $t)) {
                $cats[$slug] = true;
            }
        }
        $skin = null;
        foreach (self::SKIN_KEYWORDS as $kw => $v) {
            if (preg_match('/\b' . preg_quote(unaccent($kw), '/') . '\b/', $t)) {
                $skin = $v;
                break;
            }
        }
        $concerns = [];
        foreach (self::CONCERN_KEYWORDS as $kw => $v) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/', $t)) {
                $concerns[$v] = true;
            }
        }
        $budget = null;
        if (preg_match('/(\d{2,4})\s*(k|nghin|ngan)\b/', $t, $m)) {
            $budget = (int) $m[1] * 1000;
        } elseif (preg_match('/(\d+(?:[.,]\d+)?)\s*(tr|trieu)\b/', $t, $m)) {
            $budget = (int) round((float) str_replace(',', '.', $m[1]) * 1000000);
        }
        $routine = (bool) preg_match('/\b(routine|quy trinh|chu trinh|cac buoc|skincare)\b/', $t);
        return ['categories' => array_keys($cats), 'skin_type' => $skin, 'concerns' => array_keys($concerns), 'budget' => $budget, 'routine' => $routine];
    }

    /**
     * @return array<int, array> sản phẩm ứng viên, đã chấm điểm, tối đa $limit
     */
    public static function candidates(array $profile, array $detected, int $limit = 12): array
    {
        $skin = $profile['skin_type'] ?: $detected['skin_type'];
        $concerns = array_values(array_unique(array_merge($profile['concerns'], $detected['concerns'])));
        $budget = $profile['budget_max'] ?: $detected['budget'];
        $avoid = $profile['avoid'];
        $cats = $detected['categories'];
        if ($detected['routine'] || !$cats) {
            $catFilter = $detected['routine'] ? array_keys(self::ROUTINE_STEPS) : [];
        } else {
            $catFilter = $cats;
        }

        $where = ["p.status = 'active'"];
        $params = [];
        if ($catFilter) {
            [$in1, $p1] = Database::inClause($catFilter, 'c');
            [$in2, $p2] = Database::inClause($catFilter, 'cc');
            $where[] = "(c.slug IN ($in1) OR pc.slug IN ($in2))";
            $params += $p1 + $p2;
        }
        foreach ($avoid as $i => $a) {
            $where[] = "EXISTS (SELECT 1 FROM product_attributes fa WHERE fa.product_id = p.id AND fa.attr_key = 'free_from' AND fa.attr_value = :av$i)";
            $params["av$i"] = $a;
        }
        $rows = Database::all(
            "SELECT p.id, p.name, p.slug, p.texture, p.ingredients, p.warnings, p.short_description, p.sold_count,
                    b.name AS brand, c.name AS category, c.slug AS category_slug,
                    (SELECT MIN(price) FROM product_skus s WHERE s.product_id = p.id AND s.status = 'active') AS price,
                    (SELECT SUM(GREATEST(stock_on_hand - stock_reserved, 0)) FROM product_skus s WHERE s.product_id = p.id AND s.status = 'active') AS available
             FROM products p JOIN brands b ON b.id = p.brand_id JOIN categories c ON c.id = p.category_id
             LEFT JOIN categories pc ON pc.id = c.parent_id
             WHERE " . implode(' AND ', $where) . ' LIMIT 200',
            $params
        );
        if (!$rows) {
            return [];
        }
        $ids = array_column($rows, 'id');
        [$in, $p] = Database::inClause($ids);
        $attrs = [];
        foreach (Database::all("SELECT product_id, attr_key, attr_value FROM product_attributes WHERE product_id IN ($in)", $p) as $a) {
            $attrs[(int) $a['product_id']][$a['attr_key']][] = $a['attr_value'];
        }
        $brandPref = mb_strtolower(trim((string) $profile['brands']));
        $texturePref = (string) $profile['texture'];
        $out = [];
        foreach ($rows as $r) {
            if ($r['price'] === null) {
                continue;
            }
            $a = $attrs[(int) $r['id']] ?? [];
            $score = 0;
            $why = [];
            $skins = $a['skin_type'] ?? [];
            if ($skin && in_array($skin, $skins, true)) {
                $score += 4;
                $why[] = 'phù hợp ' . mb_strtolower(CatalogService::ATTR_LABELS['skin_type'][$skin] ?? $skin);
            } elseif (in_array('moi-loai-da', $skins, true)) {
                $score += 1;
            } elseif ($skin) {
                $score -= 3;
            }
            foreach ($concerns as $c) {
                if (in_array($c, $a['concern'] ?? [], true)) {
                    $score += 3;
                    $why[] = 'hỗ trợ ' . mb_strtolower(CatalogService::ATTR_LABELS['concern'][$c] ?? $c);
                }
            }
            if ($budget && (int) $r['price'] > $budget) {
                $score -= 6;
            } elseif ($budget) {
                $score += 1;
                $why[] = 'trong ngân sách';
            }
            if ($brandPref !== '' && str_contains(mb_strtolower($r['brand']), $brandPref)) {
                $score += 2;
                $why[] = 'đúng thương hiệu bạn thích';
            }
            if ($texturePref !== '' && $r['texture'] === $texturePref) {
                $score += 1;
                $why[] = 'kết cấu ' . $texturePref;
            }
            foreach ($avoid as $av) {
                $why[] = mb_strtolower(CatalogService::ATTR_LABELS['free_from'][$av] ?? $av);
            }
            $inStock = (int) $r['available'] > 0;
            $score += $inStock ? 2 : -8;
            $score += min(2, (int) $r['sold_count'] / 100);
            $out[] = [
                'id' => (int) $r['id'],
                'name' => $r['name'],
                'brand' => $r['brand'],
                'category' => $r['category'],
                'category_slug' => $r['category_slug'],
                'price_vnd' => (int) $r['price'],
                'in_stock' => $inStock,
                'texture' => $r['texture'],
                'skin_types' => $skins,
                'concerns' => $a['concern'] ?? [],
                'free_from' => $a['free_from'] ?? [],
                'key_ingredients' => $a['key_ingredient'] ?? [],
                'ingredients_excerpt' => mb_substr((string) $r['ingredients'], 0, 220),
                'warnings' => mb_substr((string) $r['warnings'], 0, 220),
                'score' => $score,
                'why' => $why,
            ];
        }
        usort($out, fn ($x, $y) => $y['score'] <=> $x['score']);
        return array_slice($out, 0, $limit);
    }
}
