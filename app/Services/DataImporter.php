<?php
namespace App\Services;

use App\Core\App;
use App\Core\Database;

/**
 * Nhập gói dữ liệu "lumiere-import-v1" (JSON + ảnh) vào CSDL. Đặc tả: docs/NHAP_DU_LIEU.md.
 *
 * - Kiểm tra TOÀN BỘ gói trước, có lỗi là dừng, không ghi gì (trừ khi chỉ là cảnh báo).
 * - Ghi theo kiểu upsert bằng slug / sku_code: chạy lại cùng một gói không tạo bản trùng,
 *   nên có thể nhập nhiều đợt (mỗi đợt một danh mục).
 * - Không xóa sản phẩm / SKU cũ (đơn hàng cũ còn tham chiếu); --replace-catalog chỉ chuyển
 *   sản phẩm không có trong gói sang "inactive" (trừ sản phẩm có mô hình 3D).
 * - Ảnh được kiểm tra là ảnh thật (JPEG/PNG/WebP, <= 5 MB, cạnh ngắn >= 300px) rồi chép vào public/media/import/.
 */
final class DataImporter
{
    public const FORMAT = 'lumiere-import-v1';
    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    private const IMAGE_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private string $dir;
    /** @var string[] */
    public array $errors = [];
    /** @var string[] */
    public array $warnings = [];
    public array $stats = [];
    private array $data = [];
    /** ảnh đã kiểm tra: đường dẫn tương đối trong gói => đường dẫn đích (media/import/...) */
    private array $images = [];

    public function __construct(string $dir, private bool $allowMissingImages = false)
    {
        $this->dir = rtrim(str_replace('\\', '/', $dir), '/');
    }

    // ------------------------------------------------------------------ kiểm tra

    public function validate(): bool
    {
        if (!is_dir($this->dir)) {
            $this->errors[] = "Không thấy thư mục gói: {$this->dir}";
            return false;
        }
        $manifest = $this->readJson('manifest.json', false);
        if ($manifest !== null && ($manifest['format'] ?? '') !== self::FORMAT) {
            $this->errors[] = 'manifest.json: "format" phải là "' . self::FORMAT . '"';
        }
        foreach (['brands', 'categories', 'products', 'articles', 'coupons', 'banners'] as $k) {
            $this->data[$k] = $this->readJson($k . '.json', false) ?? [];
            if (!is_array($this->data[$k]) || !array_is_list($this->data[$k])) {
                $this->errors[] = "$k.json phải là một mảng JSON [ {...}, {...} ]";
                $this->data[$k] = [];
            }
        }
        if (!array_filter($this->data)) {
            $this->errors[] = 'Gói không có file dữ liệu nào (brands.json, categories.json, products.json, ...).';
        }

        $brandSlugs = array_flip(array_column(Database::all('SELECT slug FROM brands'), 'slug'));
        $catSlugs = array_flip(array_column(Database::all('SELECT slug FROM categories'), 'slug'));

        $seen = [];
        foreach ($this->data['brands'] as $i => $b) {
            $at = "brands.json[$i]";
            $this->reqSlug($b, 'slug', $at, $seen['brand']);
            $this->reqStr($b, 'name', $at, 120);
            $this->optStr($b, 'origin', $at, 60);
            $this->optStr($b, 'description', $at, 1000);
            $this->optImage($b, 'logo', $at);
            $brandSlugs[$b['slug'] ?? ''] = true;
        }
        foreach ($this->data['categories'] as $i => $c) {
            $at = "categories.json[$i]";
            $this->reqSlug($c, 'slug', $at, $seen['cat']);
            $this->reqStr($c, 'name', $at, 120);
            $this->optStr($c, 'description', $at, 500);
            $this->optImage($c, 'image', $at);
            $catSlugs[$c['slug'] ?? ''] = true;
        }
        foreach ($this->data['categories'] as $i => $c) {
            $p = $c['parent_slug'] ?? null;
            if ($p !== null && $p !== '' && !isset($catSlugs[$p])) {
                $this->errors[] = "categories.json[$i]: parent_slug \"$p\" không tồn tại";
            }
        }

        $skuSeen = [];
        $existingSku = [];
        foreach (Database::all('SELECT s.sku_code, p.slug FROM product_skus s JOIN products p ON p.id = s.product_id') as $r) {
            $existingSku[$r['sku_code']] = $r['slug'];
        }
        foreach ($this->data['products'] as $i => $p) {
            $at = "products.json[$i]" . (isset($p['slug']) && is_string($p['slug']) ? " ({$p['slug']})" : '');
            $this->reqSlug($p, 'slug', $at, $seen['product']);
            $this->reqStr($p, 'name', $at, 200);
            $this->reqStr($p, 'short_description', $at, 500);
            $this->reqStr($p, 'description', $at, 20000);
            foreach (['ingredients', 'usage_instructions', 'warnings'] as $k) {
                $this->optStr($p, $k, $at, 5000);
            }
            $this->optStr($p, 'texture', $at, 40);
            if (isset($p['source_url']) && $p['source_url'] !== null && (!is_string($p['source_url']) || !preg_match('#^https?://[^\s]{4,490}$#i', $p['source_url']))) {
                $this->errors[] = "$at: source_url phải là liên kết http(s) đầy đủ";
            }
            if (!isset($brandSlugs[$p['brand_slug'] ?? ''])) {
                $this->errors[] = "$at: brand_slug \"" . ($p['brand_slug'] ?? '') . '" không có trong brands.json hay CSDL';
            }
            if (!isset($catSlugs[$p['category_slug'] ?? ''])) {
                $this->errors[] = "$at: category_slug \"" . ($p['category_slug'] ?? '') . '" không có trong categories.json hay CSDL';
            }
            if (isset($p['status']) && !in_array($p['status'], ['active', 'inactive', 'discontinued'], true)) {
                $this->errors[] = "$at: status chỉ được là active / inactive / discontinued";
            }
            if (isset($p['sold_count']) && (!is_int($p['sold_count']) || $p['sold_count'] < 0 || $p['sold_count'] > 1000000)) {
                $this->errors[] = "$at: sold_count phải là số nguyên 0..1000000";
            }
            foreach ((array) ($p['attributes'] ?? []) as $key => $vals) {
                if (!isset(CatalogService::ATTR_LABELS[$key])) {
                    $this->errors[] = "$at: attributes.$key không hợp lệ (chỉ có skin_type, concern, free_from)";
                    continue;
                }
                foreach ((array) $vals as $v) {
                    if (!isset(CatalogService::ATTR_LABELS[$key][$v])) {
                        $this->errors[] = "$at: attributes.$key có giá trị \"$v\" không hợp lệ";
                    }
                }
            }
            $imgs = $p['images'] ?? [];
            if (!is_array($imgs) || !$imgs) {
                $this->problem("$at: cần ít nhất 1 ảnh trong \"images\"");
                $imgs = [];
            }
            $files = [];
            foreach ($imgs as $j => $img) {
                $f = is_array($img) ? ($img['file'] ?? null) : $img;
                $this->checkImage($f, "$at.images[$j]");
                $files[] = $f;
            }
            $vars = $p['variants'] ?? [];
            if (!is_array($vars) || !$vars) {
                $this->errors[] = "$at: cần ít nhất 1 phần tử trong \"variants\"";
                $vars = [];
            }
            $defaults = 0;
            foreach ($vars as $j => $v) {
                $vat = "$at.variants[$j]";
                $code = $v['sku_code'] ?? '';
                if (!is_string($code) || !preg_match('/^[A-Z0-9][A-Z0-9-]{2,59}$/', $code)) {
                    $this->errors[] = "$vat: sku_code phải gồm CHỮ HOA, số, gạch ngang (3-60 ký tự)";
                } elseif (isset($skuSeen[$code])) {
                    $this->errors[] = "$vat: sku_code \"$code\" bị trùng trong gói";
                } elseif (isset($existingSku[$code]) && $existingSku[$code] !== ($p['slug'] ?? null)) {
                    $this->errors[] = "$vat: sku_code \"$code\" đã thuộc sản phẩm khác (\"{$existingSku[$code]}\")";
                }
                $skuSeen[$code] = true;
                $this->reqStr($v, 'variant_name', $vat, 80);
                $price = $v['price'] ?? null;
                if (!is_int($price) || $price < 1000 || $price > 50000000) {
                    $this->errors[] = "$vat: price phải là số nguyên VND (1.000 - 50.000.000), không có dấu chấm/phẩy";
                }
                $cmp = $v['compare_at_price'] ?? null;
                if ($cmp !== null && (!is_int($cmp) || !is_int($price) || $cmp <= $price)) {
                    $this->errors[] = "$vat: compare_at_price phải là số nguyên lớn hơn price, hoặc null";
                }
                $stock = $v['stock'] ?? null;
                if (!is_int($stock) || $stock < 0 || $stock > 100000) {
                    $this->errors[] = "$vat: stock phải là số nguyên 0..100000";
                }
                if (!empty($v['is_default'])) {
                    $defaults++;
                }
                if (isset($v['image']) && $v['image'] !== null && !in_array($v['image'], $files, true)) {
                    $this->errors[] = "$vat: image \"{$v['image']}\" phải là một trong các file đã khai trong images của sản phẩm";
                }
            }
            if ($vars && $defaults > 1) {
                $this->errors[] = "$at: chỉ 1 variant được is_default = true";
            }
        }

        foreach ($this->data['articles'] as $i => $a) {
            $at = "articles.json[$i]";
            $this->reqSlug($a, 'slug', $at, $seen['article']);
            $this->reqStr($a, 'title', $at, 200);
            $this->optStr($a, 'topic', $at, 60);
            $this->optStr($a, 'excerpt', $at, 500);
            $this->reqStr($a, 'content', $at, 100000);
            $this->optImage($a, 'cover_image', $at);
            $this->optDate($a, 'published_at', $at);
        }
        foreach ($this->data['coupons'] as $i => $c) {
            $at = "coupons.json[$i]";
            $code = $c['code'] ?? '';
            if (!is_string($code) || !preg_match('/^[A-Z0-9]{3,40}$/', $code)) {
                $this->errors[] = "$at: code chỉ gồm CHỮ HOA và số (3-40 ký tự)";
            }
            if (!in_array($c['type'] ?? '', ['percent', 'fixed'], true)) {
                $this->errors[] = "$at: type phải là percent hoặc fixed";
            }
            $val = $c['value'] ?? null;
            if (!is_int($val) || $val <= 0 || (($c['type'] ?? '') === 'percent' && $val > 50)) {
                $this->errors[] = "$at: value là số nguyên > 0 (percent tối đa 50)";
            }
            foreach (['min_subtotal', 'max_discount', 'usage_limit'] as $k) {
                if (isset($c[$k]) && (!is_int($c[$k]) || $c[$k] < 0)) {
                    $this->errors[] = "$at: $k phải là số nguyên >= 0 hoặc bỏ trống";
                }
            }
            $this->optStr($c, 'description', $at, 200);
            $this->optDate($c, 'starts_at', $at);
            $this->optDate($c, 'ends_at', $at);
        }
        $positions = ['hero', 'side', 'campaign', 'event', 'brand', 'promo'];
        foreach ($this->data['banners'] as $i => $b) {
            $at = "banners.json[$i]";
            $this->reqStr($b, 'title', $at, 150);
            $this->optStr($b, 'subtitle', $at, 255);
            $this->optStr($b, 'cta_label', $at, 40);
            if (!in_array($b['position'] ?? '', $positions, true)) {
                $this->errors[] = "$at: position phải là một trong: " . implode(', ', $positions);
            }
            $link = $b['link_url'] ?? '/';
            if (!is_string($link) || !str_starts_with($link, '/') || str_starts_with($link, '//')) {
                $this->errors[] = "$at: link_url phải là đường dẫn nội bộ bắt đầu bằng / (vd /danh-muc/son-moi)";
            }
            if (($b['position'] ?? '') === 'campaign' && empty($b['ends_at'])) {
                $this->errors[] = "$at: banner campaign bắt buộc có ends_at (đồng hồ đếm ngược đếm tới mốc này)";
            }
            $this->checkImage($b['image'] ?? null, "$at.image");
            $this->optDate($b, 'starts_at', $at);
            $this->optDate($b, 'ends_at', $at);
        }
        return !$this->errors;
    }

    // ------------------------------------------------------------------ ghi CSDL

    /** @return array<string,int> thống kê */
    public function import(bool $replaceCatalog = false, bool $hideDemo = false): array
    {
        $root = App::config('root');
        $batch = date('Ymd-His');
        // Chép ảnh trước (ngoài transaction); tên đích có hash nội dung nên chạy lại không sinh file trùng.
        foreach ($this->images as $rel => &$dest) {
            $src = $this->dir . '/' . $rel;
            $ext = self::IMAGE_MIME[(new \finfo(FILEINFO_MIME_TYPE))->file($src)];
            $sub = trim(dirname($rel), './');
            $name = slugify(pathinfo($rel, PATHINFO_FILENAME)) . '-' . substr(sha1_file($src), 0, 10) . '.' . $ext;
            $dest = 'media/import/' . ($sub !== '' ? implode('/', array_map('slugify', explode('/', $sub))) . '/' : '') . $name;
            $abs = $root . '/public/' . $dest;
            if (!is_dir(dirname($abs))) {
                mkdir(dirname($abs), 0775, true);
            }
            if (!is_file($abs)) {
                copy($src, $abs);
            }
        }
        unset($dest);

        $st = ['brands' => 0, 'categories' => 0, 'products_new' => 0, 'products_updated' => 0, 'skus' => 0, 'images' => 0, 'articles' => 0, 'coupons' => 0, 'banners' => 0, 'deactivated' => 0, 'brands_hidden' => 0];
        Database::transaction(function () use (&$st, $replaceCatalog, $hideDemo) {
            foreach ($this->data['brands'] as $b) {
                $row = ['name' => $b['name'], 'origin' => $b['origin'] ?? null, 'description' => $b['description'] ?? null,
                        'is_featured' => !empty($b['is_featured']) ? 1 : 0, 'sort_order' => (int) ($b['sort_order'] ?? 0), 'is_active' => 1];
                if (!empty($b['logo'])) {
                    $row['logo'] = $this->img($b['logo']);
                }
                $this->upsert('brands', 'slug', $b['slug'], $row);
                $st['brands']++;
            }
            // danh mục cha trước, con sau
            $cats = $this->data['categories'];
            usort($cats, fn ($a, $b) => (int) !empty($a['parent_slug']) <=> (int) !empty($b['parent_slug']));
            foreach ($cats as $c) {
                $parent = !empty($c['parent_slug']) ? (int) Database::value('SELECT id FROM categories WHERE slug = ?', [$c['parent_slug']]) : null;
                $row = ['name' => $c['name'], 'parent_id' => $parent ?: null, 'description' => $c['description'] ?? null,
                        'sort_order' => (int) ($c['sort_order'] ?? 0), 'is_featured' => !empty($c['is_featured']) ? 1 : 0, 'is_active' => 1];
                if (!empty($c['image'])) {
                    $row['image'] = $this->img($c['image']);
                }
                $this->upsert('categories', 'slug', $c['slug'], $row);
                $st['categories']++;
            }

            $inPackage = [];
            foreach ($this->data['products'] as $p) {
                $brandId = (int) Database::value('SELECT id FROM brands WHERE slug = ?', [$p['brand_slug']]);
                $catId = (int) Database::value('SELECT id FROM categories WHERE slug = ?', [$p['category_slug']]);
                $row = [
                    'name' => $p['name'], 'brand_id' => $brandId, 'category_id' => $catId,
                    'short_description' => $p['short_description'], 'description' => $p['description'],
                    'ingredients' => $p['ingredients'] ?? null, 'usage_instructions' => $p['usage_instructions'] ?? null,
                    'warnings' => $p['warnings'] ?? null, 'texture' => $p['texture'] ?? null, 'source_url' => $p['source_url'] ?? null,
                    'status' => $p['status'] ?? 'active', 'is_featured' => !empty($p['is_featured']) ? 1 : 0,
                    'sold_count' => (int) ($p['sold_count'] ?? 0),
                ];
                $existing = Database::value('SELECT id FROM products WHERE slug = ?', [$p['slug']]);
                $pid = $this->upsert('products', 'slug', $p['slug'], $row);
                $st[$existing ? 'products_updated' : 'products_new']++;
                $inPackage[] = $pid;

                Database::query('DELETE FROM product_attributes WHERE product_id = ?', [$pid]);
                foreach ((array) ($p['attributes'] ?? []) as $key => $vals) {
                    foreach (array_unique((array) $vals) as $v) {
                        Database::insert('product_attributes', ['product_id' => $pid, 'attr_key' => $key, 'attr_value' => $v]);
                    }
                }

                // Ảnh: thay bộ ảnh cũ bằng bộ ảnh trong gói (bỏ liên kết ảnh của SKU trước)
                $imageIds = [];
                $imgs = array_values(array_filter((array) ($p['images'] ?? []), fn ($i) => isset($this->images[$this->normRel((string) (is_array($i) ? ($i['file'] ?? '') : $i))])));
                if ($imgs) {
                    Database::query('UPDATE product_skus SET image_id = NULL WHERE product_id = ?', [$pid]);
                    Database::query('DELETE FROM product_images WHERE product_id = ?', [$pid]);
                    foreach ($imgs as $k => $img) {
                        $file = is_array($img) ? $img['file'] : $img;
                        $imageIds[$this->normRel($file)] = Database::insert('product_images', [
                            'product_id' => $pid, 'path' => $this->img($file), 'alt' => mb_substr((string) ((is_array($img) ? ($img['alt'] ?? '') : '') ?: $p['name']), 0, 200),
                            'sort_order' => $k, 'is_primary' => $k === 0 ? 1 : 0,
                        ]);
                        $st['images']++;
                    }
                } elseif (!Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$pid])) {
                    Database::insert('product_images', ['product_id' => $pid, 'path' => 'assets/img/placeholder.svg', 'alt' => $p['name'], 'is_primary' => 1]);
                }

                $hasDefault = (bool) array_filter($p['variants'], fn ($v) => !empty($v['is_default']));
                $keep = [];
                foreach ($p['variants'] as $k => $v) {
                    $srow = [
                        'product_id' => $pid, 'variant_name' => $v['variant_name'], 'price' => $v['price'],
                        'compare_at_price' => $v['compare_at_price'] ?? null, 'stock_on_hand' => $v['stock'],
                        'is_default' => (!empty($v['is_default']) || (!$hasDefault && $k === 0)) ? 1 : 0,
                        'status' => 'active', 'sort_order' => $k,
                        'image_id' => isset($v['image']) ? ($imageIds[$this->normRel((string) $v['image'])] ?? null) : null,
                    ];
                    $keep[] = $this->upsert('product_skus', 'sku_code', $v['sku_code'], $srow);
                    $st['skus']++;
                }
                // SKU cũ không còn trong gói: ngừng bán (không xóa - đơn hàng cũ còn tham chiếu)
                [$in, $prm] = Database::inClause($keep, 'k');
                Database::query("UPDATE product_skus SET status = 'inactive', is_default = 0 WHERE product_id = :pid AND id NOT IN ($in)", $prm + ['pid' => $pid]);
                CatalogService::refreshSearchText($pid);
            }

            if ($hideDemo) {
                // Ẩn 30 sản phẩm demo hư cấu của seed (SKU mã LBxxx); giữ sản phẩm tâm điểm 3D (HOME_SPOTLIGHT)
                $st['deactivated'] += Database::query(
                    "UPDATE products SET status = 'inactive' WHERE status = 'active' AND slug <> :spot
                       AND id IN (SELECT product_id FROM product_skus WHERE sku_code LIKE 'LB%')",
                    ['spot' => (string) config('home.spotlight')]
                )->rowCount();
                // Banner demo trỏ tới sản phẩm vừa ẩn -> tắt (tránh link 404)
                foreach (Database::all("SELECT id, link_url FROM banners WHERE is_active = 1 AND link_url LIKE '/san-pham/%'") as $bn) {
                    $slug = substr((string) parse_url($bn['link_url'], PHP_URL_PATH), strlen('/san-pham/'));
                    if ($slug !== '' && !Database::value("SELECT 1 FROM products WHERE slug = ? AND status = 'active'", [$slug])) {
                        Database::query('UPDATE banners SET is_active = 0 WHERE id = ?', [$bn['id']]);
                    }
                }
            }
            if ($replaceCatalog && $inPackage) {
                [$in, $prm] = Database::inClause($inPackage, 'k');
                $st['deactivated'] += Database::query(
                    "UPDATE products SET status = 'inactive' WHERE status = 'active' AND id NOT IN ($in)
                       AND id NOT IN (SELECT product_id FROM product_models WHERE is_enabled = 1)", $prm
                )->rowCount();
            }
            if ($replaceCatalog || $hideDemo) {
                // Thương hiệu không còn sản phẩm đang bán -> ẩn khỏi trang Thương hiệu
                $st['brands_hidden'] = Database::query(
                    "UPDATE brands b SET is_active = 0 WHERE is_active = 1
                       AND NOT EXISTS (SELECT 1 FROM products p WHERE p.brand_id = b.id AND p.status = 'active')"
                )->rowCount();
            }

            foreach ($this->data['articles'] as $a) {
                $row = ['title' => $a['title'], 'topic' => $a['topic'] ?? null, 'excerpt' => $a['excerpt'] ?? null, 'content' => $a['content'],
                        'status' => 'published', 'published_at' => $a['published_at'] ?? date('Y-m-d H:i:s')];
                if (!empty($a['cover_image'])) {
                    $row['cover_image'] = $this->img($a['cover_image']);
                }
                $this->upsert('articles', 'slug', $a['slug'], $row);
                $st['articles']++;
            }
            foreach ($this->data['coupons'] as $c) {
                $this->upsert('coupons', 'code', $c['code'], [
                    'description' => $c['description'] ?? null, 'type' => $c['type'], 'value' => $c['value'],
                    'min_subtotal' => (int) ($c['min_subtotal'] ?? 0), 'max_discount' => $c['max_discount'] ?? null,
                    'usage_limit' => $c['usage_limit'] ?? null, 'starts_at' => $c['starts_at'] ?? null, 'ends_at' => $c['ends_at'] ?? null, 'is_active' => 1,
                ]);
                $st['coupons']++;
            }
            if ($this->data['banners']) {
                // Banner của gói thay banner cùng vị trí (tắt banner cũ, không xóa)
                $positions = array_values(array_unique(array_column($this->data['banners'], 'position')));
                [$in, $prm] = Database::inClause($positions, 'pos');
                Database::query("UPDATE banners SET is_active = 0 WHERE position IN ($in)", $prm);
                foreach ($this->data['banners'] as $k => $b) {
                    Database::insert('banners', [
                        'title' => $b['title'], 'subtitle' => $b['subtitle'] ?? null, 'image' => $this->img($b['image']),
                        'link_url' => $b['link_url'] ?? '/', 'cta_label' => $b['cta_label'] ?? null, 'position' => $b['position'],
                        'show_text' => array_key_exists('text_in_image', $b) && $b['text_in_image'] === true ? 0 : 1,
                        'sort_order' => (int) ($b['sort_order'] ?? $k), 'starts_at' => $b['starts_at'] ?? null, 'ends_at' => $b['ends_at'] ?? null,
                    ]);
                    $st['banners']++;
                }
            }
        });
        $this->stats = $st;
        return $st;
    }

    // ------------------------------------------------------------------ tiện ích

    private function upsert(string $table, string $key, string $val, array $row): int
    {
        $id = Database::value("SELECT id FROM $table WHERE $key = ?", [$val]);
        if ($id) {
            Database::update($table, $row, 'id = :upsert_id', ['upsert_id' => $id]);
            return (int) $id;
        }
        return Database::insert($table, [$key => $val] + $row);
    }

    private function img(string $rel): string
    {
        return $this->images[$this->normRel($rel)] ?? 'assets/img/placeholder.svg';
    }

    private function normRel(string $rel): string
    {
        return ltrim(str_replace('\\', '/', $rel), '/');
    }

    private function problem(string $msg): void
    {
        if ($this->allowMissingImages) {
            $this->warnings[] = $msg;
        } else {
            $this->errors[] = $msg;
        }
    }

    private function checkImage($rel, string $at): void
    {
        if (!is_string($rel) || $rel === '') {
            $this->problem("$at: thiếu đường dẫn ảnh");
            return;
        }
        $rel = $this->normRel($rel);
        if (isset($this->images[$rel])) {
            return;
        }
        if (str_contains($rel, '..') || !str_starts_with($rel, 'images/')) {
            $this->errors[] = "$at: ảnh \"$rel\" phải nằm trong thư mục images/ của gói";
            return;
        }
        $abs = $this->dir . '/' . $rel;
        if (!is_file($abs)) {
            $this->problem("$at: không thấy file ảnh \"$rel\"");
            return;
        }
        $size = filesize($abs);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($abs);
        $dim = @getimagesize($abs);
        if (!isset(self::IMAGE_MIME[$mime]) || !$dim) {
            $this->errors[] = "$at: \"$rel\" không phải ảnh JPEG/PNG/WebP hợp lệ";
            return;
        }
        if ($size > self::MAX_IMAGE_BYTES) {
            $this->errors[] = "$at: \"$rel\" nặng " . round($size / 1048576, 1) . ' MB (tối đa 5 MB)';
            return;
        }
        if (min($dim[0], $dim[1]) < 300) {
            $this->warnings[] = "$at: \"$rel\" nhỏ ({$dim[0]}x{$dim[1]}), nên >= 800px";
        }
        $this->images[$rel] = '';
    }

    private function optImage(array $row, string $k, string $at): void
    {
        if (!empty($row[$k])) {
            $this->checkImage($row[$k], "$at.$k");
        }
    }

    private function readJson(string $file, bool $required): ?array
    {
        $path = $this->dir . '/' . $file;
        if (!is_file($path)) {
            if ($required) {
                $this->errors[] = "Thiếu $file";
            }
            return null;
        }
        $raw = file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', (string) $raw); // bỏ BOM
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            $this->errors[] = "$file: JSON không hợp lệ - " . json_last_error_msg();
            return null;
        }
        return $json;
    }

    private function reqSlug(array $row, string $k, string $at, ?array &$seen): void
    {
        $v = $row[$k] ?? null;
        if (!is_string($v) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $v) || strlen($v) > 140) {
            $this->errors[] = "$at: $k phải viết thường không dấu, nối bằng gạch ngang (vd: serum-vitamin-c-15)";
            return;
        }
        if (isset($seen[$v])) {
            $this->errors[] = "$at: $k \"$v\" bị trùng trong gói";
        }
        $seen[$v] = true;
    }

    private function reqStr(array $row, string $k, string $at, int $max): void
    {
        $v = $row[$k] ?? null;
        if (!is_string($v) || trim($v) === '') {
            $this->errors[] = "$at: thiếu \"$k\"";
        } elseif (mb_strlen($v) > $max) {
            $this->errors[] = "$at: \"$k\" dài quá $max ký tự";
        }
    }

    private function optStr(array $row, string $k, string $at, int $max): void
    {
        if (isset($row[$k]) && (!is_string($row[$k]) || mb_strlen($row[$k]) > $max)) {
            $this->errors[] = "$at: \"$k\" phải là chuỗi tối đa $max ký tự";
        }
    }

    private function optDate(array $row, string $k, string $at): void
    {
        if (!empty($row[$k]) && (!is_string($row[$k]) || !\DateTime::createFromFormat('Y-m-d H:i:s', $row[$k]))) {
            $this->errors[] = "$at: $k phải có dạng YYYY-MM-DD HH:MM:SS";
        }
    }
}
