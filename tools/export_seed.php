<?php
// Xuất danh sách sản phẩm demo (slug, tên, thương hiệu, hình dạng, màu, biến thể) để tools/make_images.py vẽ ảnh minh họa.
require __DIR__ . '/../vendor/autoload.php';
App\Core\App::boot(dirname(__DIR__));
require __DIR__ . '/../database/seed.php';
$out = [];
foreach (seed_product_data() as $r) {
    $out[] = ['slug' => slugify($r[0]), 'name' => $r[0], 'brand' => $r[2], 'category' => $r[1], 'shape' => $r[13], 'color' => $r[14],
        'variants' => array_map(fn ($s) => $s[0], $r[12])];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
