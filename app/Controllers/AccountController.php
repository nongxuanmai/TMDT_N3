<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\AuthService;

final class AccountController extends Controller
{
    public function profile(Request $r): Response
    {
        return $this->view('account/profile', ['title' => 'Tài khoản của tôi', 'user' => Auth::user()]);
    }

    public function updateProfile(Request $r): Response
    {
        try {
            AuthService::updateProfile((int) Auth::id(), $r->post);
            Session::flash('success', 'Đã cập nhật thông tin.');
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/tai-khoan');
        }
        return Response::redirect('/tai-khoan');
    }

    public function changePassword(Request $r): Response
    {
        try {
            AuthService::changePassword((int) Auth::id(), (string) ($r->post['current_password'] ?? ''), (string) ($r->post['password'] ?? ''), (string) ($r->post['password_confirmation'] ?? ''));
            Session::flash('success', 'Đã đổi mật khẩu. Các phiên đăng nhập khác đã bị đăng xuất.');
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/tai-khoan');
        }
        return Response::redirect('/tai-khoan');
    }
}
