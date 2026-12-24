<?php
// Tương thích PHP 8.0 (XAMPP 8.0.x): array_is_list chỉ có từ PHP 8.1.
if (!function_exists('array_is_list')) {
    function array_is_list(array $array): bool
    {
        $i = 0;
        foreach ($array as $k => $_) {
            if ($k !== $i++) {
                return false;
            }
        }
        return true;
    }
}

/**
 * Hàm dùng chung (An phụ trách). Được nạp tự động qua composer "files".
 */
use App\Core\App;
use App\Core\Auth;
use App\Core\Csrf;

if (!function_exists('e')) {
    /** Escape cho ngữ cảnh HTML (nội dung + thuộc tính có dấu nháy). */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

/** Dữ liệu nhúng vào <script type="application/json"> an toàn. */
function json_attr(mixed $data): string
{
    return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function config(string $key, mixed $default = null): mixed
{
    return App::config($key, $default);
}

/** URL nội bộ có tiền tố thư mục con (ví dụ /beautyshop/public/gio-hang). */
function url(string $path = '/', array $query = []): string
{
    $u = App::basePath() . '/' . ltrim($path, '/');
    $u = $u === '' ? '/' : $u;
    if ($query) {
        $query = array_filter($query, fn ($v) => $v !== null && $v !== '' && $v !== []);
        if ($query) {
            $u .= '?' . http_build_query($query);
        }
    }
    return $u;
}

/** Tài nguyên tĩnh trong public/, kèm phiên bản theo thời gian sửa file để tránh cache cũ. */
function asset(string $path): string
{
    if (preg_match('#^https?://#', $path)) {
        return $path;
    }
    $path = ltrim($path, '/');
    $file = App::config('root') . '/public/' . $path;
    $v = is_file($file) ? '?v=' . filemtime($file) : '';
    return App::basePath() . '/' . $path . $v;
}

/** Ảnh sản phẩm/upload: đường dẫn lưu trong CSDL là tương đối với public/. */
function media(?string $path, string $fallback = 'assets/img/placeholder.svg'): string
{
    return asset($path ?: $fallback);
}

function money(int|float|null $vnd): string
{
    return number_format((int) $vnd, 0, ',', '.') . '₫';
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

function auth_user(): ?array
{
    return Auth::user();
}

function can(string $perm): bool
{
    return Auth::can($perm);
}

function fmt_datetime(?string $dt, string $format = 'd/m/Y H:i'): string
{
    if (!$dt) {
        return '';
    }
    try {
        return (new DateTime($dt, new DateTimeZone(App::config('timezone'))))->format($format);
    } catch (Throwable) {
        return '';
    }
}

function fmt_date(?string $dt): string
{
    return fmt_datetime($dt, 'd/m/Y');
}

/** Bỏ dấu tiếng Việt, về chữ thường, nối bằng "-". */
function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $map = [
        'a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ',
        'o' => 'òóọỏõôồốộổỗơờớợởỡ', 'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ',
    ];
    foreach ($map as $ascii => $chars) {
        $text = preg_replace('/[' . $chars . ']/u', $ascii, $text);
    }
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

/** Văn bản không dấu (dùng cho tìm kiếm & vnp_OrderInfo). */
function unaccent(string $text): string
{
    return trim(str_replace('-', ' ', slugify($text)));
}

function str_limit(?string $s, int $len): string
{
    $s = (string) $s;
    return mb_strlen($s) > $len ? rtrim(mb_substr($s, 0, $len - 1)) . '…' : $s;
}

/** Nội dung nhiều dòng do admin nhập (không phải HTML) -> HTML an toàn: "## " tiêu đề, "- " gạch đầu dòng, dòng trống = đoạn mới. */
function nl2p(?string $text): string
{
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }
    $out = '';
    $para = [];
    $list = [];
    $flushPara = function () use (&$para, &$out) {
        if ($para) {
            $out .= '<p>' . implode('<br>', array_map('e', $para)) . '</p>';
            $para = [];
        }
    };
    $flushList = function () use (&$list, &$out) {
        if ($list) {
            $out .= '<ul>' . implode('', array_map(fn ($l) => '<li>' . e($l) . '</li>', $list)) . '</ul>';
            $list = [];
        }
    };
    foreach (preg_split('/\R/u', $text) as $line) {
        $line = trim($line);
        if ($line === '') {
            $flushPara();
            $flushList();
        } elseif (str_starts_with($line, '## ')) {
            $flushPara();
            $flushList();
            $out .= '<h2>' . e(substr($line, 3)) . '</h2>';
        } elseif (str_starts_with($line, '- ')) {
            $flushPara();
            $list[] = substr($line, 2);
        } else {
            $flushList();
            $para[] = $line;
        }
    }
    $flushPara();
    $flushList();
    return $out;
}

function discount_percent(int $price, ?int $compare): int
{
    if (!$compare || $compare <= $price) {
        return 0;
    }
    return (int) round(100 - $price * 100 / $compare);
}

function query_with(array $changes): string
{
    $q = array_merge($_GET, $changes);
    foreach ($q as $k => $v) {
        if ($v === null || $v === '') {
            unset($q[$k]);
        }
    }
    return $q ? '?' . http_build_query($q) : '?';
}

function order_status_label(string $s): string
{
    return \App\Services\OrderStateMachine::LABELS[$s] ?? $s;
}

function payment_status_label(string $s): string
{
    return \App\Services\OrderStateMachine::PAYMENT_LABELS[$s] ?? $s;
}

/** Biểu tượng SVG từ sprite trong layout (partials/icons.php). */
function icon(string $name, string $class = 'icon'): string
{
    return '<svg class="' . e($class) . '" aria-hidden="true" focusable="false"><use href="#i-' . e($name) . '"></use></svg>';
}

function stock_label(int $available): array
{
    if ($available <= 0) {
        return ['Hết hàng', 'out'];
    }
    if ($available <= 5) {
        return ['Chỉ còn ' . $available, 'low'];
    }
    return ['Còn hàng', 'in'];
}

function field_error(string $key): string
{
    $msg = $_SESSION['_errors'][$key] ?? null;
    return $msg ? '<span class="field__error" id="err-' . e($key) . '">' . e($msg) . '</span>' : '';
}

function has_error(string $key): string
{
    return isset($_SESSION['_errors'][$key]) ? ' has-error' : '';
}
