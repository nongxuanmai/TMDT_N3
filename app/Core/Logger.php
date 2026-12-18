<?php
namespace App\Core;

/**
 * Ghi log ra storage/logs (ngoài vùng web công khai). Tự che các khóa nhạy cảm.
 */
final class Logger
{
    private const SENSITIVE = '/(pass(word)?|secret|token|api[_-]?key|authorization|hash_secret|securehash|card|cvv|otp)/i';

    public static function info(string $msg, array $ctx = []): void
    {
        self::write('INFO', $msg, $ctx);
    }

    public static function warning(string $msg, array $ctx = []): void
    {
        self::write('WARN', $msg, $ctx);
    }

    public static function error(string $msg, array $ctx = []): void
    {
        self::write('ERROR', $msg, $ctx);
    }

    public static function redact(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match(self::SENSITIVE, $k)) {
                $out[$k] = '[đã che]';
            } else {
                $out[$k] = is_array($v) ? self::redact($v) : $v;
            }
        }
        return $out;
    }

    private static function write(string $level, string $msg, array $ctx): void
    {
        $dir = App::config('storage', sys_get_temp_dir()) . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf(
            "[%s] %s %s %s\n",
            date('Y-m-d H:i:s'),
            $level,
            str_replace(["\r", "\n"], ' ', $msg),
            $ctx ? json_encode(self::redact($ctx), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''
        );
        @file_put_contents($dir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}
