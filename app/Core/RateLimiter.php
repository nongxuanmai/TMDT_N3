<?php
namespace App\Core;

/**
 * Giới hạn tần suất theo cửa sổ cố định, lưu trong bảng rate_limits (an toàn khi nhiều request song song).
 */
final class RateLimiter
{
    /** Ghi nhận 1 lần thử, trả về true nếu VẪN trong giới hạn. */
    public static function hit(string $bucket, string $key, int $max, int $windowSec): bool
    {
        $window = intdiv(time(), $windowSec) * $windowSec;
        $bk = substr($bucket, 0, 40) . ':' . hash('sha256', $key);
        Database::query(
            'INSERT INTO rate_limits (bucket_key, window_start, hits) VALUES (:k, :w, 1)
             ON DUPLICATE KEY UPDATE hits = IF(window_start = VALUES(window_start), hits + 1, 1),
                                     window_start = VALUES(window_start)',
            ['k' => $bk, 'w' => $window]
        );
        $hits = (int) Database::value('SELECT hits FROM rate_limits WHERE bucket_key = ?', [$bk]);
        return $hits <= $max;
    }

    public static function tooMany(string $bucket, string $key, int $max, int $windowSec): bool
    {
        $window = intdiv(time(), $windowSec) * $windowSec;
        $bk = substr($bucket, 0, 40) . ':' . hash('sha256', $key);
        $row = Database::one('SELECT window_start, hits FROM rate_limits WHERE bucket_key = ?', [$bk]);
        return $row && (int) $row['window_start'] === $window && (int) $row['hits'] >= $max;
    }

    public static function clear(string $bucket, string $key): void
    {
        $bk = substr($bucket, 0, 40) . ':' . hash('sha256', $key);
        Database::query('DELETE FROM rate_limits WHERE bucket_key = ?', [$bk]);
    }
}
