<?php
namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;

/** Nhật ký hành động quan trọng (bảng admin_logs). Không ghi mật khẩu/khóa bí mật. */
final class AuditLog
{
    public static function record(string $action, ?string $entityType = null, ?int $entityId = null, array $details = [], ?int $userId = null): void
    {
        try {
            Database::insert('admin_logs', [
                'user_id' => $userId ?? Auth::id(),
                'action' => substr($action, 0, 60),
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'details' => $details ? json_encode(Logger::redact($details), JSON_UNESCAPED_UNICODE) : null,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'cli',
            ]);
        } catch (\Throwable $e) {
            Logger::error('Không ghi được audit log', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }
}
