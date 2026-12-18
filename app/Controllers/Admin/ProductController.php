<?php
namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\AuditLog;
use App\Services\CatalogService;
use App\Services\UploadService;

/** Quản lý sản phẩm / SKU / ảnh / mô hình 3D (Khánh). */
final class ProductController extends Controller
{
    public const TEXTURES = ['gel' => 'Gel', 'kem' => 'Kem', 'sua' => 'Sữa/lotion', 'dau' => 'Dầu', 'nuoc' => 'Dạng nước', 'bot' => 'Bọt', 'thoi' => 'Thỏi', 'khac' => 'Khác'];

    public function index(Request $r): Response
    {
        $where = ['1=1'];
        $params = [];
        $q = trim((string) ($r->query['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(p.name LIKE :q OR p.search_text LIKE :q2 OR EXISTS (SELECT 1 FROM product_skus s WHERE s.product_id = p.id AND s.sku_code LIKE :q3))';
            $params += ['q' => '%' . $q . '%', 'q2' => '%' . unaccent($q) . '%', 'q3' => '%' . $q . '%'];
        }
        $status = (string) ($r->query['status'] ?? '');
        if (in_array($status, ['active', 'inactive', 'discontinued'], true)) {
            $where[] = 'p.status = :st';
            $params['st'] = $status;
        }
        if (ctype_digit((string) ($r->query['category'] ?? ''))) {
            [$in, $p] = Database::inClause(CatalogService::descendantIds((int) $r->query['category']), 'cat');
            $where[] = "p.category_id IN ($in)";
            $params += $p;
        }
        $w = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM products p WHERE $w", $params);
        $pager = new Paginator($total, 20, (int) ($r->query['page'] ?? 1));
        $items = Database::all(
            "SELECT p.*, b.name AS brand_name, c.name AS category_name,
                    (SELECT COUNT(*) FROM product_skus s WHERE s.product_id = p.id) AS sku_count,
                    (SELECT MIN(price) FROM product_skus s WHERE s.product_id = p.id) AS min_price,
                    (SELECT SUM(stock_on_hand) FROM product_skus s WHERE s.product_id = p.id) AS on_hand,
                    (SELECT SUM(stock_reserved) FROM product_skus s WHERE s.product_id = p.id) AS reserved,
                    (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY is_primary DESC, sort_order LIMIT 1) AS image,
                    (SELECT is_enabled FROM product_models m WHERE m.product_id = p.id) AS has_model
             FROM products p JOIN brands b ON b.id = p.brand_id JOIN categories c ON c.id = p.category_id
             WHERE $w ORDER BY p.id DESC LIMIT {$pager->perPage} OFFSET {$pager->offset}",
            $params
        );
        return $this->view('admin/products/index', [
            'title' => 'Sản phẩm', 'items' => $items, 'pager' => $pager, 'q' => $q, 'status' => $status,
            'tree' => CatalogService::categoryTree(false),
        ], 'layouts/admin');
    }

    private function formData(?array $product): array
    {
        $attrs = [];
        if ($product) {
            foreach (Database::all('SELECT attr_key, attr_value FROM product_attributes WHERE product_id = ?', [(int) $product['id']]) as $a) {
                $attrs[$a['attr_key']][] = $a['attr_value'];
            }
        }
        return [
            'product' => $product,
            'attrs' => $attrs,
            'categories' => Database::all('SELECT id, name, parent_id FROM categories ORDER BY parent_id IS NOT NULL, sort_order, name'),
            'tree' => CatalogService::categoryTree(false),
            'brands' => Database::all('SELECT id, name FROM brands ORDER BY name'),
            'textures' => self::TEXTURES,
        ];
    }

    public function create(Request $r): Response
    {
        return $this->view('admin/products/form', ['title' => 'Thêm sản phẩm'] + $this->formData(null), 'layouts/admin');
    }

    public function edit(Request $r, string $id): Response
    {
        $p = Database::one('SELECT * FROM products WHERE id = ?', [(int) $id]);
        if (!$p) {
            throw new HttpException(404);
        }
        $pid = (int) $id;
        return $this->view('admin/products/form', ['title' => 'Sửa: ' . $p['name']] + $this->formData($p) + [
            'skus' => Database::all('SELECT s.*, (SELECT COUNT(*) FROM order_items oi WHERE oi.sku_id = s.id) AS used FROM product_skus s WHERE product_id = ? ORDER BY sort_order, id', [$pid]),
            'images' => Database::all('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id', [$pid]),
            'model' => Database::one('SELECT * FROM product_models WHERE product_id = ?', [$pid]),
            'maxModelMb' => round(config('uploads.model_max_bytes') / 1048576),
        ], 'layouts/admin');
    }

    private function validate(Request $r, ?int $id): array
    {
        $d = [
            'name' => $r->str('name', '', 200),
            'slug' => slugify($r->str('slug', '', 220) ?: $r->str('name', '', 200)),
            'category_id' => $r->int('category_id'),
            'brand_id' => $r->int('brand_id'),
            'short_description' => $r->str('short_description', '', 500),
            'description' => $r->str('description', '', 20000),
            'ingredients' => $r->str('ingredients', '', 5000),
            'usage_instructions' => $r->str('usage_instructions', '', 5000),
            'warnings' => $r->str('warnings', '', 3000),
            'texture' => array_key_exists($r->str('texture'), self::TEXTURES) ? $r->str('texture') : null,
            'status' => in_array($r->str('status'), ['active', 'inactive', 'discontinued'], true) ? $r->str('status') : 'inactive',
            'is_featured' => $r->input('is_featured') ? 1 : 0,
        ];
        $err = [];
        if (mb_strlen($d['name']) < 3) {
            $err['name'] = 'Tên tối thiểu 3 ký tự.';
        }
        if ($d['slug'] === '') {
            $err['slug'] = 'Slug không hợp lệ.';
        } elseif (Database::value('SELECT 1 FROM products WHERE slug = ? AND id <> ?', [$d['slug'], (int) $id])) {
            $err['slug'] = 'Slug đã tồn tại.';
        }
        if (!Database::value('SELECT 1 FROM categories WHERE id = ?', [$d['category_id']])) {
            $err['category_id'] = 'Chọn danh mục.';
        }
        if (!Database::value('SELECT 1 FROM brands WHERE id = ?', [$d['brand_id']])) {
            $err['brand_id'] = 'Chọn thương hiệu.';
        }
        if ($err) {
            throw new ValidationException('Vui lòng kiểm tra lại thông tin sản phẩm.', $err);
        }
        return $d;
    }

    private function saveAttributes(int $pid, Request $r): void
    {
        Database::query('DELETE FROM product_attributes WHERE product_id = ?', [$pid]);
        foreach (['skin_type', 'concern', 'free_from'] as $key) {
            $vals = array_intersect((array) ($r->post[$key] ?? []), array_keys(CatalogService::ATTR_LABELS[$key]));
            foreach (array_unique($vals) as $v) {
                Database::insert('product_attributes', ['product_id' => $pid, 'attr_key' => $key, 'attr_value' => $v]);
            }
        }
        $keys = array_filter(array_map(fn ($s) => mb_substr(trim($s), 0, 60), explode(',', $r->str('key_ingredients', '', 500))));
        foreach (array_unique($keys) as $k) {
            Database::insert('product_attributes', ['product_id' => $pid, 'attr_key' => 'key_ingredient', 'attr_value' => $k]);
        }
    }

    public function store(Request $r): Response
    {
        try {
            $d = $this->validate($r, null);
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/admin/products/create');
        }
        $pid = Database::transaction(function () use ($d, $r) {
            $pid = Database::insert('products', $d);
            $this->saveAttributes($pid, $r);
            // SKU mặc định để sản phẩm bán được ngay
            $price = max(1000, $r->int('initial_price', 0));
            Database::insert('product_skus', [
                'product_id' => $pid, 'sku_code' => 'LB-' . $pid . '-' . strtoupper(bin2hex(random_bytes(2))),
                'variant_name' => 'Mặc định', 'price' => $price, 'stock_on_hand' => max(0, $r->int('initial_stock', 0)), 'is_default' => 1,
            ]);
            return $pid;
        });
        CatalogService::refreshSearchText($pid);
        AuditLog::record('product.create', 'product', $pid, ['name' => $d['name']]);
        Session::flash('success', 'Đã tạo sản phẩm. Hãy thêm ảnh, biến thể và mô hình 3D (nếu có).');
        return Response::redirect('/admin/products/' . $pid);
    }

    public function update(Request $r, string $id): Response
    {
        $pid = (int) $id;
        if (!Database::value('SELECT 1 FROM products WHERE id = ?', [$pid])) {
            throw new HttpException(404);
        }
        try {
            $d = $this->validate($r, $pid);
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/admin/products/' . $pid);
        }
        Database::transaction(function () use ($d, $pid, $r) {
            Database::update('products', $d, 'id = :id', ['id' => $pid]);
            $this->saveAttributes($pid, $r);
        });
        CatalogService::refreshSearchText($pid);
        AuditLog::record('product.update', 'product', $pid, ['status' => $d['status']]);
        Session::flash('success', 'Đã lưu sản phẩm.');
        return Response::redirect('/admin/products/' . $pid);
    }

    public function destroy(Request $r, string $id): Response
    {
        $pid = (int) $id;
        $used = (int) Database::value('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [$pid]);
        if ($used > 0) {
            Database::update('products', ['status' => 'discontinued'], 'id = :id', ['id' => $pid]);
            AuditLog::record('product.discontinue', 'product', $pid);
            Session::flash('info', 'Sản phẩm đã có trong đơn hàng nên được chuyển sang "Ngừng bán" thay vì xóa.');
            return Response::redirect('/admin/products/' . $pid);
        }
        $files = array_column(Database::all('SELECT path FROM product_images WHERE product_id = ?', [$pid]), 'path');
        $model = Database::one('SELECT glb_path, poster_path FROM product_models WHERE product_id = ?', [$pid]);
        Database::query('DELETE FROM products WHERE id = ?', [$pid]);
        foreach ($files as $f) {
            UploadService::delete($f);
        }
        if ($model) {
            UploadService::delete($model['glb_path']);
            UploadService::delete($model['poster_path']);
        }
        AuditLog::record('product.delete', 'product', $pid);
        Session::flash('success', 'Đã xóa sản phẩm.');
        return Response::redirect('/admin/products');
    }

    public function saveSku(Request $r, string $id): Response
    {
        $pid = (int) $id;
        $skuId = $r->int('sku_id');
        $back = '/admin/products/' . $pid . '#skus';
        try {
            $code = strtoupper($r->str('sku_code', '', 60));
            $price = $r->int('price');
            $compareRaw = $r->str('compare_at_price');
            $compare = $compareRaw === '' ? null : (int) $compareRaw;
            $stock = $r->int('stock_on_hand');
            $imageId = $r->int('image_id') ?: null;
            if (!preg_match('/^[A-Z0-9-]{3,60}$/', $code)) {
                throw new ValidationException('Mã SKU chỉ gồm chữ in hoa, số, dấu gạch (3-60 ký tự).');
            }
            if (Database::value('SELECT 1 FROM product_skus WHERE sku_code = ? AND id <> ?', [$code, $skuId])) {
                throw new ValidationException('Mã SKU đã tồn tại.');
            }
            if ($price < 1000 || $price > 100000000) {
                throw new ValidationException('Giá bán không hợp lệ (số nguyên VND, tối thiểu 1.000).');
            }
            if ($compare !== null && $compare <= $price) {
                throw new ValidationException('Giá trước giảm phải lớn hơn giá bán (hoặc để trống).');
            }
            if ($stock < 0 || $stock > 1000000) {
                throw new ValidationException('Tồn kho không hợp lệ.');
            }
            if ($imageId && !Database::value('SELECT 1 FROM product_images WHERE id = ? AND product_id = ?', [$imageId, $pid])) {
                throw new ValidationException('Ảnh không thuộc sản phẩm này.');
            }
            $data = [
                'sku_code' => $code,
                'variant_name' => $r->str('variant_name', 'Mặc định', 80) ?: 'Mặc định',
                'price' => $price, 'compare_at_price' => $compare, 'image_id' => $imageId,
                'status' => $r->str('status') === 'inactive' ? 'inactive' : 'active',
                'sort_order' => $r->int('sort_order'),
            ];
            Database::transaction(function () use ($pid, $skuId, $data, $stock, $r) {
                if ($skuId) {
                    $cur = Database::one('SELECT * FROM product_skus WHERE id = ? AND product_id = ? FOR UPDATE', [$skuId, $pid]);
                    if (!$cur) {
                        throw new ValidationException('Không tìm thấy SKU.');
                    }
                    if ($stock < (int) $cur['stock_reserved']) {
                        throw new ValidationException('Tồn kho không được nhỏ hơn số đang giữ cho đơn chờ thanh toán (' . $cur['stock_reserved'] . ').');
                    }
                    Database::update('product_skus', $data + ['stock_on_hand' => $stock], 'id = :id', ['id' => $skuId]);
                } else {
                    $skuId = Database::insert('product_skus', $data + ['product_id' => $pid, 'stock_on_hand' => $stock]);
                }
                if ($r->input('is_default') || !Database::value("SELECT 1 FROM product_skus WHERE product_id = ? AND is_default = 1", [$pid])) {
                    Database::query('UPDATE product_skus SET is_default = (id = ?) WHERE product_id = ?', [$skuId, $pid]);
                }
            });
            AuditLog::record('sku.save', 'product', $pid, ['sku' => $code, 'price' => $price, 'stock' => $stock]);
            Session::flash('success', 'Đã lưu biến thể ' . $code . '.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect($back);
    }

    public function deleteSku(Request $r, string $id): Response
    {
        $sku = Database::one('SELECT * FROM product_skus WHERE id = ?', [(int) $id]);
        if (!$sku) {
            throw new HttpException(404);
        }
        $pid = (int) $sku['product_id'];
        if (Database::value('SELECT 1 FROM order_items WHERE sku_id = ? LIMIT 1', [(int) $id]) || (int) $sku['stock_reserved'] > 0) {
            Database::update('product_skus', ['status' => 'inactive'], 'id = :id', ['id' => (int) $id]);
            Session::flash('info', 'SKU đã phát sinh đơn hàng nên được ẩn (ngừng bán) thay vì xóa.');
        } elseif ((int) Database::value('SELECT COUNT(*) FROM product_skus WHERE product_id = ?', [$pid]) <= 1) {
            Session::flash('error', 'Sản phẩm cần ít nhất 1 SKU.');
            return Response::redirect('/admin/products/' . $pid . '#skus');
        } else {
            Database::query('DELETE FROM product_skus WHERE id = ?', [(int) $id]);
            Session::flash('success', 'Đã xóa SKU.');
        }
        AuditLog::record('sku.delete', 'product', $pid, ['sku' => $sku['sku_code']]);
        return Response::redirect('/admin/products/' . $pid . '#skus');
    }

    public function uploadImage(Request $r, string $id): Response
    {
        $pid = (int) $id;
        if (!Database::value('SELECT 1 FROM products WHERE id = ?', [$pid])) {
            throw new HttpException(404);
        }
        $file = $r->file('image');
        try {
            if (!$file) {
                throw new ValidationException('Chọn ảnh để tải lên.');
            }
            $path = UploadService::image($file, 'products');
            $hasPrimary = Database::value('SELECT 1 FROM product_images WHERE product_id = ? AND is_primary = 1', [$pid]);
            Database::insert('product_images', [
                'product_id' => $pid, 'path' => $path, 'alt' => $r->str('alt', '', 200) ?: null,
                'sort_order' => (int) Database::value('SELECT COALESCE(MAX(sort_order),0)+1 FROM product_images WHERE product_id = ?', [$pid]),
                'is_primary' => $hasPrimary ? 0 : 1,
            ]);
            AuditLog::record('image.upload', 'product', $pid, ['path' => $path]);
            Session::flash('success', 'Đã tải ảnh lên.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/admin/products/' . $pid . '#images');
    }

    public function primaryImage(Request $r, string $id): Response
    {
        $img = Database::one('SELECT * FROM product_images WHERE id = ?', [(int) $id]);
        if (!$img) {
            throw new HttpException(404);
        }
        Database::query('UPDATE product_images SET is_primary = (id = ?) WHERE product_id = ?', [(int) $id, (int) $img['product_id']]);
        Session::flash('success', 'Đã đặt ảnh đại diện.');
        return Response::redirect('/admin/products/' . $img['product_id'] . '#images');
    }

    public function deleteImage(Request $r, string $id): Response
    {
        $img = Database::one('SELECT * FROM product_images WHERE id = ?', [(int) $id]);
        if (!$img) {
            throw new HttpException(404);
        }
        Database::query('DELETE FROM product_images WHERE id = ?', [(int) $id]);
        UploadService::delete($img['path']);
        if ((int) $img['is_primary']) {
            Database::query('UPDATE product_images SET is_primary = 1 WHERE product_id = ? ORDER BY sort_order, id LIMIT 1', [(int) $img['product_id']]);
        }
        AuditLog::record('image.delete', 'product', (int) $img['product_id'], ['path' => $img['path']]);
        Session::flash('success', 'Đã xóa ảnh.');
        return Response::redirect('/admin/products/' . $img['product_id'] . '#images');
    }

    public function saveModel(Request $r, string $id): Response
    {
        $pid = (int) $id;
        if (!Database::value('SELECT 1 FROM products WHERE id = ?', [$pid])) {
            throw new HttpException(404);
        }
        $back = '/admin/products/' . $pid . '#model';
        $current = Database::one('SELECT * FROM product_models WHERE product_id = ?', [$pid]);
        $newFiles = [];
        try {
            $glb = $r->file('glb');
            $poster = $r->file('poster');
            if (!$current && !$glb) {
                throw new ValidationException('Chọn file GLB để gắn mô hình 3D.');
            }
            $data = [
                'is_enabled' => $r->input('is_enabled') ? 1 : 0,
                'show_in_showcase' => $r->input('show_in_showcase') ? 1 : 0,
                'showcase_order' => max(0, min(999, $r->int('showcase_order'))),
                'yaw_deg' => max(-180, min(180, $r->int('yaw_deg'))),
                'pitch_deg' => max(-45, min(45, $r->int('pitch_deg', 8))),
                'zoom' => number_format(max(0.6, min(1.8, (float) $r->input('zoom', 1))), 2, '.', ''),
            ];
            if ($glb) {
                $data['glb_path'] = $newFiles[] = UploadService::glb($glb);
                $data['file_size'] = (int) $glb['size'];
            }
            if ($poster) {
                $data['poster_path'] = $newFiles[] = UploadService::image($poster, 'posters');
            }
            if ($current) {
                Database::update('product_models', $data, 'id = :id', ['id' => (int) $current['id']]);
                if (isset($data['glb_path'])) {
                    UploadService::delete($current['glb_path']);
                }
                if (isset($data['poster_path'])) {
                    UploadService::delete($current['poster_path']);
                }
            } else {
                Database::insert('product_models', $data + ['product_id' => $pid]);
            }
            AuditLog::record('model.save', 'product', $pid, array_intersect_key($data, array_flip(['glb_path', 'is_enabled', 'show_in_showcase'])));
            Session::flash('success', 'Đã lưu cấu hình mô hình 3D.');
        } catch (ValidationException $e) {
            foreach ($newFiles as $f) {
                UploadService::delete($f);
            }
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect($back);
    }

    public function deleteModel(Request $r, string $id): Response
    {
        $pid = (int) $id;
        $m = Database::one('SELECT * FROM product_models WHERE product_id = ?', [$pid]);
        if ($m) {
            Database::query('DELETE FROM product_models WHERE id = ?', [(int) $m['id']]);
            UploadService::delete($m['glb_path']);
            UploadService::delete($m['poster_path']);
            AuditLog::record('model.delete', 'product', $pid);
        }
        Session::flash('success', 'Đã gỡ mô hình 3D.');
        return Response::redirect('/admin/products/' . $pid . '#model');
    }

    public function showcase(Request $r): Response
    {
        $items = Database::all('SELECT m.*, p.name, p.status FROM product_models m JOIN products p ON p.id = m.product_id ORDER BY m.show_in_showcase DESC, m.showcase_order, m.id');
        return $this->view('admin/products/showcase', ['title' => 'Trưng bày 3D', 'items' => $items], 'layouts/admin');
    }

    public function saveShowcase(Request $r): Response
    {
        foreach ((array) ($r->post['order'] ?? []) as $modelId => $ord) {
            Database::update('product_models', [
                'showcase_order' => max(0, min(999, (int) $ord)),
                'show_in_showcase' => isset($r->post['show'][$modelId]) ? 1 : 0,
            ], 'id = :id', ['id' => (int) $modelId]);
        }
        AuditLog::record('showcase.update', 'product_model', null);
        Session::flash('success', 'Đã cập nhật thứ tự trưng bày.');
        return Response::redirect('/admin/showcase');
    }
}
