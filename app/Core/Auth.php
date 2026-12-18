<?php
namespace App\Core;

/**
 * Trạng thái đăng nhập. Mỗi request đều đọc lại người dùng từ CSDL:
 *  - tài khoản bị khóa => bị đăng xuất ngay cả khi còn Session;
 *  - đổi mật khẩu / đổi quyền / khóa => tăng auth_version => các phiên cũ mất hiệu lực.
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = $_SESSION['user_id'] ?? null;
        if (!$id) {
            return null;
        }
        $u = Database::one(
            'SELECT id, email, full_name, phone, address, role, status, auth_version FROM users WHERE id = ?',
            [(int) $id]
        );
        if (!$u || $u['status'] !== 'active' || (int) $u['auth_version'] !== (int) ($_SESSION['auth_version'] ?? -1)) {
            if ($u && $u['status'] !== 'active') {
                Session::flash('error', 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ cửa hàng.');
            }
            unset($_SESSION['user_id'], $_SESSION['auth_version']);
            Session::regenerate();
            return null;
        }
        self::$user = $u;
        return $u;
    }

    public static function id(): ?int
    {
        return self::user()['id'] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function login(array $user): void
    {
        Session::regenerate(); // chống session fixation
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['auth_version'] = (int) $user['auth_version'];
        unset($_SESSION['_csrf']); // token CSRF mới sau khi đăng nhập
        self::$loaded = false;
        self::$user = null;
    }

    public static function logout(): void
    {
        $cart = $_SESSION['cart'] ?? [];
        unset($_SESSION['user_id'], $_SESSION['auth_version'], $_SESSION['chat_history']);
        Session::regenerate();
        unset($_SESSION['_csrf']);
        $_SESSION['cart'] = $cart;
        self::$loaded = false;
        self::$user = null;
    }

    public static function can(string $permission, ?array $user = null): bool
    {
        $user ??= self::user();
        if (!$user) {
            return false;
        }
        $grants = App::config('permissions.grants')[$user['role']] ?? [];
        return in_array('*', $grants, true) || in_array($permission, $grants, true);
    }

    public static function isStaff(?array $user = null): bool
    {
        return self::can('admin.access', $user);
    }

    /** Dùng trong test/CLI. */
    public static function forget(): void
    {
        self::$loaded = false;
        self::$user = null;
    }
}
