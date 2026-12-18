<?php
/**
 * Tải ảnh cho gói dữ liệu (dữ liệu hãng thật: JSON có link ảnh, chưa có file ảnh).
 *
 *   php bin/fetch_images.php "D:\du-lieu\lumiere_data"          -> tải các ảnh còn thiếu
 *   php bin/fetch_images.php "D:\du-lieu\lumiere_data" --force  -> tải lại tất cả
 *
 * Đọc các cặp (đường dẫn file, link) trong gói:
 *   brands[].logo + logo_url, categories[].image + image_url, products[].images[].file + url,
 *   banners[].image + image_url, articles[].cover_image + cover_image_url
 * Ảnh tải về được kiểm tra là ảnh thật (JPEG/PNG/WebP; GIF/AVIF/BMP được chuyển sang định dạng
 * theo đuôi file nếu PHP GD hỗ trợ), tối đa 8 MB. Link lỗi được ghi vào fetch_report.txt trong gói
 * để gửi lại cho ChatGPT tìm link khác.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
$args = array_slice($argv, 1);
$force = in_array('--force', $args, true);
$dir = rtrim(str_replace('\\', '/', (string) (array_values(array_filter($args, fn ($a) => !str_starts_with($a, '--')))[0] ?? '')), '/');
if ($dir === '' || !is_dir($dir)) {
    fwrite(STDERR, "Cách dùng: php bin/fetch_images.php <thư-mục-gói> [--force]\n");
    exit(1);
}

$read = function (string $f) use ($dir): array {
    $p = "$dir/$f";
    if (!is_file($p)) {
        return [];
    }
    $j = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($p)), true);
    if (!is_array($j)) {
        fwrite(STDERR, "[!] $f không phải JSON hợp lệ: " . json_last_error_msg() . "\n");
        exit(1);
    }
    return $j;
};

$jobs = [];
$add = function ($file, $url, string $at) use (&$jobs) {
    if (is_string($file) && $file !== '' && is_string($url) && $url !== '') {
        $jobs[] = [ltrim(str_replace('\\', '/', $file), '/'), trim($url), $at];
    }
};
foreach ($read('brands.json') as $i => $b) {
    $add($b['logo'] ?? null, $b['logo_url'] ?? null, "brands[$i]");
}
foreach ($read('categories.json') as $i => $c) {
    $add($c['image'] ?? null, $c['image_url'] ?? null, "categories[$i]");
}
foreach ($read('products.json') as $i => $p) {
    foreach ((array) ($p['images'] ?? []) as $j => $img) {
        if (is_array($img)) {
            $add($img['file'] ?? null, $img['url'] ?? null, 'products[' . $i . '] ' . ($p['slug'] ?? '') . " images[$j]");
        }
    }
}
foreach ($read('banners.json') as $i => $b) {
    $add($b['image'] ?? null, $b['image_url'] ?? null, "banners[$i]");
}
foreach ($read('articles.json') as $i => $a) {
    $add($a['cover_image'] ?? null, $a['cover_image_url'] ?? null, "articles[$i]");
}
if (!$jobs) {
    echo "Không có link ảnh nào (trường url / *_url) trong gói.\n";
    exit(0);
}

$ok = $skip = 0;
$fail = [];
$allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$finfo = new finfo(FILEINFO_MIME_TYPE);

$get = function (string $url): array {
    $headers = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        // Không khai báo AVIF: CDN (Shopify...) sẽ trả WebP/JPEG mà PHP đọc được
        'Accept: image/webp,image/jpeg,image/png',
        'Referer: ' . parse_url($url, PHP_URL_SCHEME) . '://' . parse_url($url, PHP_URL_HOST) . '/',
    ];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_ENCODING => '',
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [$code, $body === false ? '' : (string) $body, $err];
    }
    $ctx = stream_context_create(['http' => ['header' => implode("\r\n", $headers), 'timeout' => 40, 'ignore_errors' => true, 'follow_location' => 1]]);
    $body = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $code = (int) $m[1];
        }
    }
    return [$code, $body === false ? '' : $body, $body === false ? 'không tải được' : ''];
};

foreach ($jobs as $n => [$file, $url, $at]) {
    $label = sprintf('[%d/%d] %s', $n + 1, count($jobs), $file);
    if (!str_starts_with($file, 'images/') || str_contains($file, '..')) {
        $fail[] = "$at: đường dẫn file \"$file\" phải nằm trong images/";
        continue;
    }
    if (!preg_match('#^https?://#i', $url)) {
        $fail[] = "$at: link không hợp lệ \"$url\"";
        continue;
    }
    $dest = "$dir/$file";
    if (!$force && is_file($dest) && filesize($dest) > 0) {
        $skip++;
        continue;
    }
    [$code, $body, $err] = $get($url);
    if ($code !== 200 || $body === '') {
        $fail[] = "$at: $url -> " . ($err ?: "HTTP $code");
        echo "$label  LỖI\n";
        continue;
    }
    if (strlen($body) > 8 * 1024 * 1024) {
        $fail[] = "$at: $url -> ảnh lớn hơn 8 MB";
        continue;
    }
    $mime = $finfo->buffer($body);
    if (!isset($allowed[$mime])) {
        // Thử chuyển định dạng (AVIF/GIF/BMP...) sang định dạng theo đuôi file
        $im = function_exists('imagecreatefromstring') ? @imagecreatefromstring($body) : false;
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($im === false) {
            $fail[] = "$at: $url -> không phải ảnh dùng được ($mime). Cần link ảnh JPG/PNG/WebP";
            echo "$label  LỖI\n";
            continue;
        }
        ob_start();
        $okConv = match ($ext) {
            'png' => imagepng($im),
            'webp' => function_exists('imagewebp') && imagewebp($im, null, 88),
            default => imagejpeg($im, null, 90),
        };
        $body = (string) ob_get_clean();
        imagedestroy($im);
        if (!$okConv || $body === '') {
            $fail[] = "$at: $url -> không chuyển được định dạng $mime";
            continue;
        }
    }
    if (!is_dir(dirname($dest))) {
        mkdir(dirname($dest), 0775, true);
    }
    file_put_contents($dest, $body);
    $ok++;
    echo "$label  ok\n";
    usleep(250000); // lịch sự với máy chủ nguồn
}

$report = "$dir/fetch_report.txt";
if ($fail) {
    file_put_contents($report, "Các link ảnh tải lỗi (gửi danh sách này cho ChatGPT để tìm link khác):\n\n" . implode("\n", $fail) . "\n");
} elseif (is_file($report)) {
    unlink($report);
}
echo "\nĐã tải: $ok, bỏ qua (đã có): $skip, lỗi: " . count($fail) . "\n";
if ($fail) {
    echo "Danh sách lỗi đã ghi vào: $report\n";
    foreach (array_slice($fail, 0, 15) as $f) {
        echo "  - $f\n";
    }
}
exit($fail ? 2 : 0);
