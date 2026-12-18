<?php
/**
 * Cấu hình tập trung. Mọi giá trị đọc từ .env qua App\Core\Env.
 * Người phụ trách: An (khung, cấu hình chung).
 */
use App\Core\Env;

$root = dirname(__DIR__);
$storage = Env::get('STORAGE_PATH', '') ?: $root . '/storage';
$appEnv = Env::get('APP_ENV', 'production');

return [
    'root' => $root,
    'env' => $appEnv,
    'debug' => $appEnv !== 'production' && Env::bool('APP_DEBUG', false),
    'url' => rtrim((string) Env::get('APP_URL', ''), '/'),
    'key' => (string) Env::get('APP_KEY', ''),
    'timezone' => Env::get('APP_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'storage' => rtrim(str_replace('\\', '/', $storage), '/'),

    'brand' => [
        'name' => Env::get('BRAND_NAME', 'LUMIÈRE BEAUTY'),
        'tagline' => Env::get('BRAND_TAGLINE', ''),
        'logo' => Env::get('BRAND_LOGO', 'assets/img/logo.svg'),
        'primary' => Env::color('BRAND_PRIMARY', '#7a2e4a'),
        'accent' => Env::color('BRAND_ACCENT', '#c79a5b'),
        'hotline' => Env::get('BRAND_HOTLINE', ''),
        'email' => Env::get('BRAND_EMAIL', ''),
        'hours' => Env::get('BRAND_HOURS', '8:00 - 22:00, tất cả các ngày'),
        'address' => Env::get('BRAND_ADDRESS', ''),
    ],

    // Sản phẩm trưng bày 3D lớn giữa trang chủ (slug sản phẩm có mô hình 3D đang bật)
    'home' => [
        'spotlight' => Env::get('HOME_SPOTLIGHT', 'son-thoi-veloria-luxury-lipstick'),
    ],

    'db' => [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => (int) Env::get('DB_PORT', 3306),
        'database' => Env::get('DB_DATABASE', 'beautyshop_lumiere'),
        'username' => Env::get('DB_USERNAME', 'root'),
        'password' => (string) Env::get('DB_PASSWORD', ''),
    ],

    'session' => [
        'name' => Env::get('SESSION_NAME', 'LBSESSID'),
        'lifetime' => (int) Env::get('SESSION_LIFETIME_MIN', 120) * 60,
        'secure' => Env::get('SESSION_SECURE', 'auto'),
    ],

    'shop' => [
        'shipping_fee' => (int) Env::get('SHIPPING_FEE', 30000),
        'free_shipping_threshold' => (int) Env::get('FREE_SHIPPING_THRESHOLD', 500000),
        'max_qty' => max(1, (int) Env::get('MAX_QTY_PER_ITEM', 10)),
    ],

    'mail' => [
        'driver' => Env::get('MAIL_DRIVER', 'log'),
        'from_address' => Env::get('MAIL_FROM_ADDRESS', 'no-reply@localhost'),
        'from_name' => Env::get('MAIL_FROM_NAME', 'LUMIERE BEAUTY'),
        'smtp_host' => Env::get('SMTP_HOST', ''),
        'smtp_port' => (int) Env::get('SMTP_PORT', 587),
        'smtp_encryption' => Env::get('SMTP_ENCRYPTION', 'tls'),
        'smtp_username' => Env::get('SMTP_USERNAME', ''),
        'smtp_password' => (string) Env::get('SMTP_PASSWORD', ''),
    ],

    'payment' => [
        'mode' => strtolower((string) Env::get('PAYMENT_MODE', 'mock')),
        'timeout_min' => max(5, (int) Env::get('PAYMENT_TIMEOUT_MIN', 15)),
        'expire_grace_min' => max(0, (int) Env::get('PAYMENT_EXPIRE_GRACE_MIN', 5)),
        'vnpay' => [
            'tmn_code' => (string) Env::get('VNPAY_TMN_CODE', ''),
            'hash_secret' => (string) Env::get('VNPAY_HASH_SECRET', ''),
            'payment_url' => (string) Env::get('VNPAY_PAYMENT_URL', ''),
            'api_url' => (string) Env::get('VNPAY_API_URL', ''),
            'return_url' => (string) Env::get('VNPAY_RETURN_URL', ''),
            'ipn_url' => (string) Env::get('VNPAY_IPN_URL', ''),
            'locale' => (string) Env::get('VNPAY_LOCALE', 'vn'),
            'order_type' => (string) Env::get('VNPAY_ORDER_TYPE', 'other'),
            'version' => (string) Env::get('VNPAY_VERSION', '2.1.0'),
            'expire_min' => max(5, (int) Env::get('VNPAY_EXPIRE_MIN', 15)),
            'http_timeout' => max(5, (int) Env::get('VNPAY_HTTP_TIMEOUT', 20)),
        ],
    ],

    'ai' => [
        'provider' => strtolower((string) Env::get('AI_PROVIDER', 'none')),
        'api_key' => (string) Env::get('AI_API_KEY', ''),
        'model' => (string) Env::get('AI_MODEL', ''),
        'base_url' => rtrim((string) Env::get('AI_BASE_URL', ''), '/'),
        'reasoning_effort' => (string) Env::get('AI_REASONING_EFFORT', ''),
        'model_fallback' => (string) Env::get('AI_MODEL_FALLBACK', ''),
        'timeout' => max(5, (int) Env::get('AI_TIMEOUT', 20)),
        'max_tokens' => max(200, (int) Env::get('AI_MAX_TOKENS', 900)),
        'json_mode' => Env::bool('AI_JSON_MODE', true),
        'rate_limit' => max(1, (int) Env::get('AI_RATE_LIMIT', 20)),
        'rate_window' => max(60, (int) Env::get('AI_RATE_WINDOW', 600)),
        'max_message_chars' => 800,
    ],

    'uploads' => [
        'image_max_bytes' => 3 * 1024 * 1024,
        'model_max_bytes' => 15 * 1024 * 1024,
    ],
];
