<?php
namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;

final class AuthMiddleware
{
    public function handle(Request $request): void
    {
        if (Auth::check()) {
            return;
        }
        if ($request->wantsJson()) {
            throw new HttpException(401, 'Vui lòng đăng nhập');
        }
        if ($request->method === 'GET') {
            Session::set('intended', $request->path . ($request->query ? '?' . http_build_query($request->query) : ''));
        }
        throw new RedirectException('/dang-nhap', 'Vui lòng đăng nhập để tiếp tục.');
    }
}
