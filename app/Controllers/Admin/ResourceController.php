<?php
namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\AuditLog;
use App\Services\UploadService;

/**
 * CRUD dùng chung theo cấu hình cho danh mục, thương hiệu, banner, bài viết, mã giảm giá.
 * Mỗi tài nguyên khai báo quyền riêng và được kiểm tra ở server trong từng action.
 */
final class ResourceController extends Controller
{
    private function resources(): array
    {
        $catOptions = ['' => '— Danh mục gốc —'];
        foreach (Database::all('SELECT id, name, parent_id FROM categories ORDER BY parent_id IS NOT NULL, sort_order, name') as $c) {
            $catOptions[(string) $c['id']] = ($c['parent_id'] ? '— ' : '') . $c['name'];
        }
        return [
            'categories' => [
                'perm' => 'catalog.manage', 'table' => 'categories', 'label' => 'Danh mục', 'order' => 'parent_id IS NOT NULL, sort_order, name',
                'list' => ['name' => 'Tên', 'slug' => 'Slug', 'sort_order' => 'Thứ tự', 'is_active' => 'Hiển thị', 'is_featured' => 'Nổi bật'],
                'fields' => [
                    'name' => ['label' => 'Tên danh mục', 'type' => 'text', 'required' => true, 'max' => 120],
                    'slug' => ['label' => 'Slug (để trống = tự tạo)', 'type' => 'slug', 'from' => 'name'],
                    'parent_id' => ['label' => 'Danh mục cha', 'type' => 'select', 'options' => $catOptions, 'nullable' => true],
                    'description' => ['label' => 'Mô tả', 'type' => 'textarea', 'max' => 500],
                    'image' => ['label' => 'Ảnh (JPG/PNG/WEBP)', 'type' => 'image', 'folder' => 'categories'],
                    'sort_order' => ['label' => 'Thứ tự', 'type' => 'number'],
                    'is_active' => ['label' => 'Hiển thị', 'type' => 'checkbox', 'default' => 1],
                    'is_featured' => ['label' => 'Danh mục nổi bật (trang chủ)', 'type' => 'checkbox'],
                ],
                'can_delete' => fn (int $id) => !Database::value('SELECT 1 FROM products WHERE category_id = ? LIMIT 1', [$id])
                    && !Database::value('SELECT 1 FROM categories WHERE parent_id = ? LIMIT 1', [$id]),
                'delete_block' => 'Danh mục còn sản phẩm hoặc danh mục con.',
            ],
            'brands' => [
                'perm' => 'catalog.manage', 'table' => 'brands', 'label' => 'Thương hiệu', 'order' => 'sort_order, name',
                'list' => ['name' => 'Tên', 'origin' => 'Xuất xứ', 'is_active' => 'Hiển thị', 'is_featured' => 'Nổi bật'],
                'fields' => [
                    'name' => ['label' => 'Tên thương hiệu', 'type' => 'text', 'required' => true, 'max' => 120],
                    'slug' => ['label' => 'Slug', 'type' => 'slug', 'from' => 'name'],
                    'origin' => ['label' => 'Xuất xứ', 'type' => 'text', 'max' => 60],
                    'description' => ['label' => 'Giới thiệu', 'type' => 'textarea', 'max' => 1000],
                    'logo' => ['label' => 'Logo', 'type' => 'image', 'folder' => 'brands'],
                    'sort_order' => ['label' => 'Thứ tự', 'type' => 'number'],
                    'is_active' => ['label' => 'Hiển thị', 'type' => 'checkbox', 'default' => 1],
                    'is_featured' => ['label' => 'Hiện ở trang chủ', 'type' => 'checkbox'],
                ],
                'can_delete' => fn (int $id) => !Database::value('SELECT 1 FROM products WHERE brand_id = ? LIMIT 1', [$id]),
                'delete_block' => 'Thương hiệu còn sản phẩm.',
            ],
            'banners' => [
                'perm' => 'content.manage', 'table' => 'banners', 'label' => 'Banner', 'order' => 'position, sort_order, id',
                'list' => ['title' => 'Tiêu đề', 'position' => 'Vị trí', 'sort_order' => 'Thứ tự', 'is_active' => 'Bật', 'ends_at' => 'Kết thúc'],
                'fields' => [
                    'title' => ['label' => 'Tiêu đề', 'type' => 'text', 'required' => true, 'max' => 150],
                    'subtitle' => ['label' => 'Mô tả ngắn', 'type' => 'text', 'max' => 255],
                    'image' => ['label' => 'Ảnh banner', 'type' => 'image', 'folder' => 'banners', 'required' => true],
                    'link_url' => ['label' => 'Liên kết (vd /khuyen-mai hoặc https://...)', 'type' => 'link', 'max' => 255],
                    'cta_label' => ['label' => 'Chữ trên nút', 'type' => 'text', 'max' => 40],
                    'position' => ['label' => 'Vị trí', 'type' => 'select', 'options' => ['hero' => 'Banner chính (slider)', 'side' => 'Banner phụ cạnh slider', 'campaign' => 'Chiến dịch có đếm ngược (cần ngày kết thúc)', 'event' => 'Sự kiện hot', 'brand' => 'Banner khối thương hiệu', 'promo' => 'Khuyến mãi (dự phòng)']],
                    'sort_order' => ['label' => 'Thứ tự', 'type' => 'number'],
                    'is_active' => ['label' => 'Bật', 'type' => 'checkbox', 'default' => 1],
                    'starts_at' => ['label' => 'Bắt đầu', 'type' => 'datetime'],
                    'ends_at' => ['label' => 'Kết thúc', 'type' => 'datetime'],
                ],
            ],
            'articles' => [
                'perm' => 'content.manage', 'table' => 'articles', 'label' => 'Bài viết', 'order' => 'id DESC',
                'list' => ['title' => 'Tiêu đề', 'topic' => 'Chủ đề', 'status' => 'Trạng thái', 'published_at' => 'Xuất bản'],
                'fields' => [
                    'title' => ['label' => 'Tiêu đề', 'type' => 'text', 'required' => true, 'max' => 200],
                    'slug' => ['label' => 'Slug', 'type' => 'slug', 'from' => 'title'],
                    'topic' => ['label' => 'Chủ đề', 'type' => 'text', 'max' => 60],
                    'excerpt' => ['label' => 'Tóm tắt', 'type' => 'textarea', 'max' => 500],
                    'content' => ['label' => 'Nội dung (văn bản thuần: dòng trống = đoạn mới, "## " = tiêu đề, "- " = gạch đầu dòng)', 'type' => 'textarea', 'rows' => 16, 'required' => true, 'max' => 60000],
                    'cover_image' => ['label' => 'Ảnh bìa', 'type' => 'image', 'folder' => 'articles'],
                    'status' => ['label' => 'Trạng thái', 'type' => 'select', 'options' => ['draft' => 'Nháp', 'published' => 'Xuất bản']],
                    'published_at' => ['label' => 'Ngày xuất bản', 'type' => 'datetime'],
                ],
                'on_create' => fn () => ['author_id' => Auth::id()],
            ],
            'coupons' => [
                'perm' => 'content.manage', 'table' => 'coupons', 'label' => 'Mã giảm giá', 'order' => 'id DESC',
                'list' => ['code' => 'Mã', 'type' => 'Loại', 'value' => 'Giá trị', 'min_subtotal' => 'Đơn tối thiểu', 'is_active' => 'Bật', 'ends_at' => 'Hết hạn'],
                'fields' => [
                    'code' => ['label' => 'Mã (chữ in hoa/số)', 'type' => 'code', 'required' => true, 'max' => 40],
                    'description' => ['label' => 'Mô tả', 'type' => 'text', 'max' => 200],
                    'type' => ['label' => 'Loại', 'type' => 'select', 'options' => ['percent' => 'Phần trăm', 'fixed' => 'Số tiền cố định']],
                    'value' => ['label' => 'Giá trị (% hoặc VND)', 'type' => 'number', 'required' => true, 'min' => 1],
                    'min_subtotal' => ['label' => 'Đơn tối thiểu (VND)', 'type' => 'number'],
                    'max_discount' => ['label' => 'Giảm tối đa (VND, để trống = không giới hạn)', 'type' => 'number', 'nullable' => true],
                    'usage_limit' => ['label' => 'Số lượt dùng (để trống = không giới hạn)', 'type' => 'number', 'nullable' => true],
                    'starts_at' => ['label' => 'Bắt đầu', 'type' => 'datetime'],
                    'ends_at' => ['label' => 'Kết thúc', 'type' => 'datetime'],
                    'is_active' => ['label' => 'Bật', 'type' => 'checkbox', 'default' => 1],
                ],
            ],
        ];
    }

    private function res(string $name): array
    {
        $all = $this->resources();
        if (!isset($all[$name])) {
            throw new HttpException(404);
        }
        if (!Auth::can($all[$name]['perm'])) {
            throw new HttpException(403);
        }
        return $all[$name] + ['name' => $name];
    }

    public function index(Request $r, string $res): Response
    {
        $c = $this->res($res);
        $total = (int) Database::value("SELECT COUNT(*) FROM `{$c['table']}`");
        $pager = new Paginator($total, 25, (int) ($r->query['page'] ?? 1));
        $rows = Database::all("SELECT * FROM `{$c['table']}` ORDER BY {$c['order']} LIMIT {$pager->perPage} OFFSET {$pager->offset}");
        return $this->view('admin/resource/index', ['title' => $c['label'], 'c' => $c, 'rows' => $rows, 'pager' => $pager], 'layouts/admin');
    }

    public function create(Request $r, string $res): Response
    {
        $c = $this->res($res);
        return $this->view('admin/resource/form', ['title' => 'Thêm ' . mb_strtolower($c['label']), 'c' => $c, 'row' => null], 'layouts/admin');
    }

    public function edit(Request $r, string $res, string $id): Response
    {
        $c = $this->res($res);
        $row = Database::one("SELECT * FROM `{$c['table']}` WHERE id = ?", [(int) $id]);
        if (!$row) {
            throw new HttpException(404);
        }
        return $this->view('admin/resource/form', ['title' => 'Sửa ' . mb_strtolower($c['label']), 'c' => $c, 'row' => $row], 'layouts/admin');
    }

    private function collect(Request $r, array $c, ?array $row): array
    {
        $d = [];
        $err = [];
        $uploaded = [];
        foreach ($c['fields'] as $key => $f) {
            $type = $f['type'];
            $raw = $r->post[$key] ?? null;
            $val = is_scalar($raw) ? trim((string) $raw) : '';
            switch ($type) {
                case 'checkbox':
                    $d[$key] = $raw ? 1 : 0;
                    continue 2;
                case 'image':
                    $file = $r->file($key);
                    if ($file) {
                        try {
                            $d[$key] = $uploaded[] = UploadService::image($file, $f['folder']);
                        } catch (ValidationException $e) {
                            $err[$key] = $e->getMessage();
                        }
                    } elseif (!empty($f['required']) && empty($row[$key])) {
                        $err[$key] = 'Vui lòng chọn ảnh.';
                    }
                    continue 2;
                case 'slug':
                    $val = slugify($val !== '' ? $val : (string) ($r->post[$f['from']] ?? ''));
                    if ($val === '') {
                        $err[$key] = 'Slug không hợp lệ.';
                    } elseif (Database::value("SELECT 1 FROM `{$c['table']}` WHERE slug = ? AND id <> ?", [$val, (int) ($row['id'] ?? 0)])) {
                        $err[$key] = 'Slug đã tồn tại.';
                    }
                    $d[$key] = $val;
                    continue 2;
                case 'code':
                    $val = strtoupper($val);
                    if (!preg_match('/^[A-Z0-9_-]{2,40}$/', $val)) {
                        $err[$key] = 'Mã chỉ gồm chữ in hoa, số, -, _ (2-40 ký tự).';
                    } elseif (Database::value("SELECT 1 FROM `{$c['table']}` WHERE `$key` = ? AND id <> ?", [$val, (int) ($row['id'] ?? 0)])) {
                        $err[$key] = 'Mã đã tồn tại.';
                    }
                    $d[$key] = $val;
                    continue 2;
                case 'number':
                    if ($val === '') {
                        $d[$key] = !empty($f['nullable']) ? null : 0;
                    } elseif (!preg_match('/^-?\d{1,10}$/', $val)) {
                        $err[$key] = 'Phải là số nguyên.';
                    } else {
                        $d[$key] = (int) $val;
                        if (isset($f['min']) && $d[$key] < $f['min']) {
                            $err[$key] = 'Tối thiểu ' . $f['min'] . '.';
                        }
                    }
                    break;
                case 'select':
                    if (!array_key_exists($val, $f['options'])) {
                        $err[$key] = 'Lựa chọn không hợp lệ.';
                    }
                    $d[$key] = ($val === '' && !empty($f['nullable'])) ? null : $val;
                    break;
                case 'datetime':
                    if ($val === '') {
                        $d[$key] = null;
                    } else {
                        $ts = strtotime(str_replace('T', ' ', $val));
                        if ($ts === false) {
                            $err[$key] = 'Ngày giờ không hợp lệ.';
                            $d[$key] = null;
                        } else {
                            $d[$key] = date('Y-m-d H:i:s', $ts);
                        }
                    }
                    break;
                case 'link':
                    if ($val !== '' && !preg_match('#^/[A-Za-z0-9/_\-?=&.%]*$#', $val) && !preg_match('#^https?://[^\s<>"]+$#', $val)) {
                        $err[$key] = 'Liên kết phải bắt đầu bằng / hoặc http(s)://';
                    }
                    $d[$key] = $val ?: null;
                    break;
                default:
                    $d[$key] = $val === '' ? null : $val;
            }
            if (!empty($f['required']) && ($d[$key] ?? '') === '' && $type !== 'number') {
                $err[$key] = 'Bắt buộc.';
            }
            if (isset($f['max']) && is_string($d[$key] ?? null) && mb_strlen($d[$key]) > $f['max']) {
                $err[$key] = 'Tối đa ' . $f['max'] . ' ký tự.';
            }
        }
        if ($c['name'] === 'categories' && $row && isset($d['parent_id']) && (int) $d['parent_id'] === (int) $row['id']) {
            $err['parent_id'] = 'Không thể chọn chính nó làm cha.';
        }
        if ($c['name'] === 'coupons' && ($d['type'] ?? '') === 'percent' && ($d['value'] ?? 0) > 100) {
            $err['value'] = 'Phần trăm tối đa 100.';
        }
        if ($c['name'] === 'articles' && ($d['status'] ?? '') === 'published' && empty($d['published_at'])) {
            $d['published_at'] = date('Y-m-d H:i:s');
        }
        if ($err) {
            foreach ($uploaded as $f) {
                UploadService::delete($f);
            }
            throw new ValidationException('Vui lòng kiểm tra lại dữ liệu.', $err);
        }
        return $d;
    }

    public function store(Request $r, string $res): Response
    {
        $c = $this->res($res);
        try {
            $d = $this->collect($r, $c, null);
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/admin/r/' . $res . '/create');
        }
        if (isset($c['on_create'])) {
            $d += ($c['on_create'])();
        }
        $id = Database::insert($c['table'], $d);
        AuditLog::record($res . '.create', $res, $id);
        Session::flash('success', 'Đã thêm ' . mb_strtolower($c['label']) . '.');
        return Response::redirect('/admin/r/' . $res);
    }

    public function update(Request $r, string $res, string $id): Response
    {
        $c = $this->res($res);
        $row = Database::one("SELECT * FROM `{$c['table']}` WHERE id = ?", [(int) $id]);
        if (!$row) {
            throw new HttpException(404);
        }
        try {
            $d = $this->collect($r, $c, $row);
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/admin/r/' . $res . '/' . $id);
        }
        Database::update($c['table'], $d, 'id = :id', ['id' => (int) $id]);
        foreach ($c['fields'] as $k => $f) {
            if ($f['type'] === 'image' && isset($d[$k]) && !empty($row[$k]) && $row[$k] !== $d[$k]) {
                UploadService::delete($row[$k]);
            }
        }
        AuditLog::record($res . '.update', $res, (int) $id);
        Session::flash('success', 'Đã lưu.');
        return Response::redirect('/admin/r/' . $res);
    }

    public function destroy(Request $r, string $res, string $id): Response
    {
        $c = $this->res($res);
        $row = Database::one("SELECT * FROM `{$c['table']}` WHERE id = ?", [(int) $id]);
        if (!$row) {
            throw new HttpException(404);
        }
        if (isset($c['can_delete']) && !($c['can_delete'])((int) $id)) {
            Session::flash('error', 'Không thể xóa: ' . $c['delete_block'] . ' Hãy tắt hiển thị thay vì xóa.');
            return Response::redirect('/admin/r/' . $res);
        }
        try {
            Database::query("DELETE FROM `{$c['table']}` WHERE id = ?", [(int) $id]);
        } catch (\PDOException $e) {
            Session::flash('error', 'Không thể xóa vì dữ liệu đang được sử dụng. Hãy tắt thay vì xóa.');
            return Response::redirect('/admin/r/' . $res);
        }
        foreach ($c['fields'] as $k => $f) {
            if ($f['type'] === 'image') {
                UploadService::delete($row[$k] ?? null);
            }
        }
        AuditLog::record($res . '.delete', $res, (int) $id);
        Session::flash('success', 'Đã xóa.');
        return Response::redirect('/admin/r/' . $res);
    }
}
