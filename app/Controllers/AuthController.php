<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\AuthService;

/** Đăng ký/đăng nhập/đăng xuất/quên mật khẩu (An). */
final class AuthController extends Controller
{
    public function loginForm(Request $r): Response
    {
        return $this->view('auth/login', ['title' => 'Đăng nhập']);
    }

    public function login(Request $r): Response
    {
        try {
            $u = AuthService::attempt($r->str('email', '', 190), (string) ($r->post['password'] ?? ''), $r->ip());
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/dang-nhap');
        }
        Session::flash('success', 'Xin chào ' . $u['full_name'] . '!');
        $intended = Session::get('intended');
        Session::forget('intended');
        if (is_string($intended) && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
            return Response::redirect($intended);
        }
        return Response::redirect(Auth::isStaff() ? '/admin' : '/');
    }

    public function registerForm(Request $r): Response
    {
        return $this->view('auth/register', ['title' => 'Đăng ký']);
    }

    public function register(Request $r): Response
    {
        if (!\App\Core\RateLimiter::hit('register', $r->ip(), 10, 3600)) {
            Session::flash('error', 'Bạn đăng ký quá nhiều lần, vui lòng thử lại sau.');
            return Response::redirect('/dang-ky');
        }
        try {
            // Chỉ nhận các trường cho phép; trường "role" (nếu có) bị bỏ qua
            $u = AuthService::register(array_intersect_key($r->post, array_flip(['email', 'full_name', 'phone', 'password', 'password_confirmation'])));
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/dang-ky');
        }
        Auth::login($u);
        Session::flash('success', 'Đăng ký thành công. Chào mừng bạn đến với ' . config('brand.name') . '!');
        return Response::redirect('/');
    }

    public function logout(Request $r): Response
    {
        Auth::logout();
        Session::flash('success', 'Bạn đã đăng xuất.');
        return Response::redirect('/');
    }

    public function forgotForm(Request $r): Response
    {
        return $this->view('auth/forgot', ['title' => 'Quên mật khẩu', 'mailDriver' => config('mail.driver')]);
    }

    public function forgot(Request $r): Response
    {
        try {
            AuthService::requestReset($r->str('email', '', 190), $r->ip());
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/quen-mat-khau');
        }
        Session::flash('success', 'Nếu email tồn tại trong hệ thống, chúng tôi đã gửi liên kết đặt lại mật khẩu (hiệu lực 60 phút).'
            . (config('mail.driver') === 'log' ? ' [Môi trường dev: email được ghi vào thư mục storage/mail]' : ''));
        return Response::redirect('/dang-nhap');
    }

    public function resetForm(Request $r): Response
    {
        $token = (string) ($r->query['token'] ?? '');
        return $this->view('auth/reset', ['title' => 'Đặt lại mật khẩu', 'token' => $token, 'valid' => AuthService::findValidReset($token) !== null]);
    }

    public function reset(Request $r): Response
    {
        $token = $r->str('token', '', 64);
        try {
            AuthService::resetPassword($token, (string) ($r->post['password'] ?? ''), (string) ($r->post['password_confirmation'] ?? ''));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            return Response::redirect('/dat-lai-mat-khau?token=' . urlencode($token));
        }
        Session::flash('success', 'Đã đặt lại mật khẩu. Vui lòng đăng nhập.');
        return Response::redirect('/dang-nhap');
    }
}
