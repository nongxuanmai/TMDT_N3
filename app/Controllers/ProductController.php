<?php
namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\CatalogService;

final class ProductController extends Controller
{
    public function show(Request $r, string $slug): Response
    {
        $p = CatalogService::productBySlug($slug);
        if (!$p) {
            throw new HttpException(404, 'Sản phẩm không tồn tại hoặc đã bị ẩn.');
        }
        $imagesById = [];
        foreach ($p['images'] as $img) {
            $imagesById[(int) $img['id']] = media($img['path']);
        }
        // Dữ liệu biến thể cho JS: giá/tồn kho/ảnh GẮN THEO SKU. Server vẫn kiểm tra lại khi thêm giỏ.
        $variants = array_map(fn ($s) => [
            'id' => (int) $s['id'],
            'name' => $s['variant_name'],
            'sku' => $s['sku_code'],
            'price' => money((int) $s['price']),
            'compare' => ((int) $s['compare_at_price'] > (int) $s['price']) ? money((int) $s['compare_at_price']) : null,
            'discount' => discount_percent((int) $s['price'], $s['compare_at_price'] !== null ? (int) $s['compare_at_price'] : null),
            'available' => (int) $s['available'],
            'image' => $s['image_id'] ? ($imagesById[(int) $s['image_id']] ?? null) : null,
        ], $p['skus']);

        return $this->view('product/show', [
            'title' => $p['name'],
            'metaDescription' => str_limit($p['short_description'], 155),
            'p' => $p,
            'variants' => $variants,
            'crumbs' => CatalogService::breadcrumb((int) $p['category_id']),
            'related' => CatalogService::related($p, 8),
        ]);
    }
}
