<?php
namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\CatalogService;

/** Danh sách, lọc, tìm kiếm (Khánh). */
final class CatalogController extends Controller
{
    private function filtersFrom(Request $r): array
    {
        $arr = fn (string $k) => array_values(array_filter(array_map('strval', (array) ($r->query[$k] ?? [])), fn ($v) => preg_match('/^[a-z0-9-]{1,40}$/', $v)));
        $brandSlugs = $arr('brand');
        $brandIds = [];
        if ($brandSlugs) {
            [$in, $p] = Database::inClause($brandSlugs);
            $brandIds = array_map('intval', array_column(Database::all("SELECT id FROM brands WHERE slug IN ($in)", $p), 'id'));
            if (!$brandIds) {
                $brandIds = [0];
            }
        }
        $price = fn (string $k) => isset($r->query[$k]) && ctype_digit((string) $r->query[$k]) ? (int) $r->query[$k] : null;
        return [
            'q' => mb_substr(trim((string) ($r->query['q'] ?? '')), 0, 100),
            'brand_ids' => $brandIds,
            'brand' => $brandSlugs,
            'min_price' => $price('min'),
            'max_price' => $price('max'),
            'skin_type' => $arr('skin'),
            'concern' => $arr('concern'),
            'free_from' => $arr('free'),
            'in_stock' => !empty($r->query['in_stock']),
            'on_sale' => !empty($r->query['sale']),
            'has_3d' => !empty($r->query['has3d']),
            'sort' => (string) ($r->query['sort'] ?? 'popular'),
        ];
    }

    private function listing(Request $r, array $extra, array $viewData): Response
    {
        $f = array_merge($this->filtersFrom($r), $extra);
        $page = max(1, (int) ($r->query['page'] ?? 1));
        $res = CatalogService::search($f, $page, 12);
        if (!empty($viewData['isSearch']) && $page === 1 && $res['pager']->total > 0) {
            \App\Services\HomeService::logSearch((string) ($f['q'] ?? ''), $r->ip());
        }
        return $this->view('catalog/index', $viewData + [
            'filters' => $f,
            'items' => $res['items'],
            'pager' => $res['pager'],
            'sort' => $res['sort'],
            'brands' => CatalogService::brands(),
            'tree' => CatalogService::categoryTree(),
        ]);
    }

    public function index(Request $r): Response
    {
        return $this->listing($r, [], ['title' => 'Tất cả sản phẩm', 'heading' => 'Tất cả sản phẩm', 'crumbs' => [], 'activeCategory' => null]);
    }

    public function search(Request $r): Response
    {
        $q = mb_substr(trim((string) ($r->query['q'] ?? '')), 0, 100);
        return $this->listing($r, [], [
            'title' => $q !== '' ? 'Tìm kiếm: ' . $q : 'Tìm kiếm',
            'heading' => $q !== '' ? 'Kết quả cho “' . $q . '”' : 'Tìm kiếm sản phẩm',
            'crumbs' => [], 'activeCategory' => null, 'isSearch' => true,
        ]);
    }

    public function deals(Request $r): Response
    {
        return $this->listing($r, ['on_sale' => true], ['title' => 'Ưu đãi', 'heading' => 'Đang ưu đãi', 'crumbs' => [], 'activeCategory' => null]);
    }

    public function category(Request $r, string $slug): Response
    {
        $cat = Database::one('SELECT * FROM categories WHERE slug = ? AND is_active = 1', [$slug]);
        if (!$cat) {
            throw new HttpException(404);
        }
        return $this->listing($r, ['category_ids' => CatalogService::descendantIds((int) $cat['id'])], [
            'title' => $cat['name'], 'heading' => $cat['name'], 'description' => $cat['description'],
            'crumbs' => CatalogService::breadcrumb((int) $cat['id']), 'activeCategory' => $cat,
        ]);
    }

    public function brand(Request $r, string $slug): Response
    {
        $b = Database::one('SELECT * FROM brands WHERE slug = ? AND is_active = 1', [$slug]);
        if (!$b) {
            throw new HttpException(404);
        }
        return $this->listing($r, ['brand_ids' => [(int) $b['id']]], [
            'title' => $b['name'], 'heading' => 'Thương hiệu ' . $b['name'], 'description' => $b['description'],
            'crumbs' => [], 'activeCategory' => null, 'activeBrand' => $b,
        ]);
    }

    public function brands(Request $r): Response
    {
        return $this->view('catalog/brands', ['title' => 'Thương hiệu', 'brands' => CatalogService::brands()]);
    }

    public function suggest(Request $r): Response
    {
        $q = mb_substr(trim((string) ($r->query['q'] ?? '')), 0, 60);
        return $this->ok(['q' => $q, 'items' => CatalogService::suggest($q)]);
    }
}
