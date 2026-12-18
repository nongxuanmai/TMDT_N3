<?php
namespace App\Core;

/**
 * Điểm khởi động dùng chung cho web (public/index.php), CLI (bin/*) và test.
 */
final class App
{
    private static array $config = [];
    private static bool $booted = false;
    private static string $basePath = '';

    public static function boot(string $root, ?string $envFile = null): void
    {
        if (self::$booted) {
            return;
        }
        Env::load($envFile ?? $root . '/.env');
        self::$config = require $root . '/config/app.php';
        self::$config['permissions'] = require $root . '/config/permissions.php';
        date_default_timezone_set(self::$config['timezone']);
        mb_internal_encoding('UTF-8');

        foreach (['logs', 'mail', 'cache'] as $dir) {
            $p = self::$config['storage'] . '/' . $dir;
            if (!is_dir($p)) {
                @mkdir($p, 0775, true);
            }
        }
        if (PHP_SAPI !== 'cli') {
            ini_set('display_errors', self::$config['debug'] ? '1' : '0');
        }
        error_reporting(E_ALL);
        self::$booted = true;
    }

    /** Dành cho test: nạp lại với .env khác. */
    public static function reset(): void
    {
        self::$booted = false;
        self::$config = [];
        Database::disconnect();
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        $value = self::$config;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    public static function setConfig(string $key, mixed $value): void
    {
        $ref = &self::$config;
        foreach (explode('.', $key) as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = $ref[$segment] ?? [];
            }
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    public static function isProduction(): bool
    {
        return self::$config['env'] === 'production';
    }

    /** Tiền tố URL của thư mục public, ví dụ "/beautyshop/public" (không có / cuối). */
    public static function basePath(): string
    {
        return self::$basePath;
    }

    public static function setBasePath(string $path): void
    {
        self::$basePath = rtrim($path, '/');
    }

    /** URL tuyệt đối dùng cho callback cổng thanh toán, email. */
    public static function absoluteUrl(string $path = ''): string
    {
        $base = self::config('url');
        if (!$base) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base = $scheme . '://' . $host . self::$basePath;
        }
        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}
