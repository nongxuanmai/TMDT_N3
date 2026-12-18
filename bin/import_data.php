<?php
/**
 * Nhập gói dữ liệu (thư mục hoặc .zip) theo đặc tả docs/NHAP_DU_LIEU.md.
 *
 *   php bin/import_data.php D:\du-lieu\dot-1                  -> kiểm tra rồi nhập
 *   php bin/import_data.php dot-1 dot-2.zip --dry-run         -> chỉ kiểm tra, không ghi gì
 *   php bin/import_data.php dot-1 --replace-catalog           -> sản phẩm không có trong gói chuyển "inactive"
 *   php bin/import_data.php dot-1 --allow-missing-images      -> thiếu ảnh chỉ cảnh báo (dùng ảnh tạm)
 *
 *   php bin/import_data.php dot-1 --hide-demo                 -> ẩn 30 sản phẩm demo hư cấu (giữ sản phẩm 3D tâm điểm)
 *
 * Nhiều gói: nhập lần lượt theo thứ tự truyền vào (gói chứa brands/categories nên đứng trước).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
App\Core\App::boot($root);

$args = array_slice($argv, 1);
$flags = array_filter($args, fn ($a) => str_starts_with($a, '--'));
$paths = array_values(array_diff($args, $flags));
$dry = in_array('--dry-run', $flags, true);
$replace = in_array('--replace-catalog', $flags, true);
$allowMissing = in_array('--allow-missing-images', $flags, true);
$hideDemo = in_array('--hide-demo', $flags, true);
if (!$paths) {
    fwrite(STDERR, "Cách dùng: php bin/import_data.php <thư-mục-hoặc-zip> [...] [--dry-run] [--hide-demo] [--replace-catalog] [--allow-missing-images]\n");
    exit(1);
}

$exit = 0;
foreach ($paths as $path) {
    echo "\n=== Gói: $path\n";
    $dir = $path;
    if (is_file($path) && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'zip') {
        if (!class_exists(ZipArchive::class)) {
            fwrite(STDERR, "[!] PHP chưa bật extension zip. Giải nén file .zip rồi truyền thư mục, hoặc bật extension=zip trong C:\\xampp\\php\\php.ini\n");
            $exit = 1;
            continue;
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            fwrite(STDERR, "[!] Không mở được file zip\n");
            $exit = 1;
            continue;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (str_contains($n, '../') || str_starts_with($n, '/') || preg_match('/^[a-z]:/i', $n)) {
                fwrite(STDERR, "[!] File zip chứa đường dẫn không an toàn: $n\n");
                $exit = 1;
                continue 2;
            }
        }
        $dir = $root . '/storage/import/' . preg_replace('/[^a-z0-9_-]/i', '_', pathinfo($path, PATHINFO_FILENAME)) . '-' . date('YmdHis');
        @mkdir($dir, 0775, true);
        $zip->extractTo($dir);
        $zip->close();
        // Gói nén kèm thư mục gốc (vd lumiere_data/...) -> vào trong thư mục đó
        if (!is_file("$dir/manifest.json") && !is_file("$dir/products.json")) {
            $subs = glob("$dir/*", GLOB_ONLYDIR) ?: [];
            if (count($subs) === 1) {
                $dir = $subs[0];
            }
        }
    }

    $imp = new App\Services\DataImporter($dir, $allowMissing);
    $ok = $imp->validate();
    foreach ($imp->warnings as $w) {
        echo "  [cảnh báo] $w\n";
    }
    foreach (array_slice($imp->errors, 0, 200) as $e) {
        echo "  [LỖI] $e\n";
    }
    if (count($imp->errors) > 200) {
        echo '  ... và ' . (count($imp->errors) - 200) . " lỗi khác\n";
    }
    if (!$ok) {
        echo "[x] Gói có " . count($imp->errors) . " lỗi -> KHÔNG nhập gì. Sửa lỗi rồi chạy lại.\n";
        $exit = 1;
        continue;
    }
    if ($dry) {
        echo "[ok] Gói hợp lệ (--dry-run: chưa ghi gì).\n";
        continue;
    }
    $st = $imp->import($replace, $hideDemo);
    echo '[+] Đã nhập: ';
    $parts = [];
    foreach ($st as $k => $v) {
        if ($v) {
            $parts[] = "$k=$v";
        }
    }
    echo implode(', ', $parts) . "\n";
}
exit($exit);
