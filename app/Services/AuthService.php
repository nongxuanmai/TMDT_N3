<?php
namespace App\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\RateLimiter;
use App\Core\ValidationException;

/** Tài khoản (An phụ trách). */
final class AuthService
{
    public const LOGIN_MAX = 5;
    public const LOGIN_WINDOW = 900;

    public static function validatePassword(string $pw): ?string
    {
        if (strlen($pw) < 8 || strlen($pw) > 72) {
            return 'Mật khẩu cần 8-72 ký tự.';
        }
        if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
            return 'Mật khẩu cần có cả chữ và số.';
        }
        return null;
    }

    /** Đăng ký công khai: LUÔN tạo vai trò customer, bỏ qua mọi trường "role" gửi lên. */
    public static function register(array $in): array
    {
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $name = trim((string) ($in['full_name'] ?? ''));
        $phone = preg_replace('/[\s.-]/', '', (string) ($in['phone'] ?? ''));
        $pw = (string) ($in['password'] ?? '');
        $err = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $err['email'] = 'Email không hợp lệ.';
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $err['full_name'] = 'Họ tên 2-120 ký tự.';
        }
        if ($phone !== '' && !preg_match('/^(0|\+84)[0-9]{9,10}$/', $phone)) {
            $err['phone'] = 'Số điện thoại không hợp lệ.';
        }
        if ($e = self::validatePassword($pw)) {
            $err['password'] = $e;
        }
        if ($pw !== (string) ($in['password_confirmation'] ?? '')) {
            $err['password_confirmation'] = 'Mật khẩu nhập lại không khớp.';
        }
        if (!$err && Database::value('SELECT 1 FROM users WHERE email = ?', [$email])) {
            $err['email'] = 'Email đã được sử dụng.';
        }
        if ($err) {
            throw new ValidationException('Vui lòng kiểm tra lại thông tin.', $err);
        }
        $id = Database::insert('users', [
            'email' => $email,
            'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
            'full_name' => $name,
            'phone' => $phone ?: null,
            'role' => 'customer',
            'status' => 'active',
        ]);
        return Database::one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public static function attempt(string $email, string $password, string $ip): array
    {
        $email = mb_strtolower(trim($email));
        $key = $email . '|' . $ip;
        if (RateLimiter::tooMany('login', $key, self::LOGIN_MAX, self::LOGIN_WINDOW)
            || RateLimiter::tooMany('login_ip', $ip, 30, self::LOGIN_WINDOW)) {
            throw new ValidationException('Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau 15 phút.');
        }
        $u = Database::one('SELECT * FROM users WHERE email = ?', [$email]);
        // So sánh với hash giả khi không có user để thời gian phản hồi tương đương
        $hash = $u['password_hash'] ?? '$2y$10$imgHBoMKw.ZTP83KS5K.wejL/sfzBu7wPBauX0bzHXFRPYct..lMG';
        $ok = password_verify($password, $hash) && $u;
        if (!$ok) {
            RateLimiter::hit('login', $key, self::LOGIN_MAX, self::LOGIN_WINDOW);
            RateLimiter::hit('login_ip', $ip, 30, self::LOGIN_WINDOW);
            throw new ValidationException('Email hoặc mật khẩu không đúng.');
        }
        if ($u['status'] !== 'active') {
            throw new ValidationException('Tài khoản đã bị khóa. Vui lòng liên hệ cửa hàng.');
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            Database::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = :id', ['id' => (int) $u['id']]);
        }
        RateLimiter::clear('login', $key);
        Database::update('users', ['last_login_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => (int) $u['id']]);
        Auth::login($u);
        if ($u['role'] !== 'customer') {
            AuditLog::record('auth.login', 'user', (int) $u['id'], [], (int) $u['id']);
        }
        return $u;
    }

    public static function updateProfile(int $userId, array $in): void
    {
        $name = trim((string) ($in['full_name'] ?? ''));
        $phone = preg_replace('/[\s.-]/', '', (string) ($in['phone'] ?? ''));
        $address = trim((string) ($in['address'] ?? ''));
        $err = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $err['full_name'] = 'Họ tên 2-120 ký tự.';
        }
        if ($phone !== '' && !preg_match('/^(0|\+84)[0-9]{9,10}$/', $phone)) {
            $err['phone'] = 'Số điện thoại không hợp lệ.';
        }
        if (mb_strlen($address) > 255) {
            $err['address'] = 'Địa chỉ tối đa 255 ký tự.';
        }
        if ($err) {
            throw new ValidationException('Vui lòng kiểm tra lại thông tin.', $err);
        }
        Database::update('users', ['full_name' => $name, 'phone' => $phone ?: null, 'address' => $address ?: null], 'id = :id', ['id' => $userId]);
    }

    public static function changePassword(int $userId, string $current, string $new, string $confirm): void
    {
        $u = Database::one('SELECT * FROM users WHERE id = ?', [$userId]);
        if (!$u || !password_verify($current, $u['password_hash'])) {
            throw new ValidationException('Mật khẩu hiện tại không đúng.', ['current_password' => 'Mật khẩu hiện tại không đúng.']);
        }
        if ($e = self::validatePassword($new)) {
            throw new ValidationException($e, ['password' => $e]);
        }
        if ($new !== $confirm) {
            throw new ValidationException('Mật khẩu nhập lại không khớp.', ['password_confirmation' => 'Không khớp.']);
        }
        Database::query('UPDATE users SET password_hash = ?, auth_version = auth_version + 1 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $userId]);
        // Giữ phiên hiện tại, vô hiệu các phiên khác
        Auth::login(Database::one('SELECT * FROM users WHERE id = ?', [$userId]));
        AuditLog::record('auth.password_changed', 'user', $userId, [], $userId);
    }

    /** Luôn trả về cùng thông báo để không lộ email nào tồn tại. */
    public static function requestReset(string $email, string $ip): void
    {
        $email = mb_strtolower(trim($email));
        if (!RateLimiter::hit('reset', $ip, 5, 900) || !RateLimiter::hit('reset_email', $email, 3, 900)) {
            throw new ValidationException('Bạn yêu cầu quá nhiều lần, vui lòng thử lại sau.');
        }
        $u = Database::one("SELECT id, email, full_name FROM users WHERE email = ? AND status = 'active'", [$email]);
        if (!$u) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        Database::query('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [(int) $u['id']]);
        Database::insert('password_resets', [
            'user_id' => (int) $u['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);
        $link = App::absoluteUrl('/dat-lai-mat-khau?token=' . $token);
        Mailer::send($u['email'], 'Đặt lại mật khẩu - ' . App::config('brand.name'),
            "Xin chào {$u['full_name']},\n\nNhấn vào liên kết sau để đặt lại mật khẩu (hiệu lực 60 phút, dùng 1 lần):\n$link\n\nNếu bạn không yêu cầu, hãy bỏ qua email này.");
    }

    public static function findValidReset(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Database::one(
            'SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
            [hash('sha256', $token)]
        );
    }

    public static function resetPassword(string $token, string $new, string $confirm): void
    {
        if ($e = self::validatePassword($new)) {
            throw new ValidationException($e, ['password' => $e]);
        }
        if ($new !== $confirm) {
            throw new ValidationException('Mật khẩu nhập lại không khớp.');
        }
        Database::transaction(function () use ($token, $new) {
            $r = Database::one('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() FOR UPDATE', [hash('sha256', $token)]);
            if (!$r) {
                throw new ValidationException('Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.');
            }
            Database::query('UPDATE password_resets SET used_at = NOW() WHERE id = ?', [(int) $r['id']]);
            Database::query('UPDATE users SET password_hash = ?, auth_version = auth_version + 1 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), (int) $r['user_id']]);
        });
    }
}
