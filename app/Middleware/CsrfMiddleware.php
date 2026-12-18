<?php
namespace App\Middleware;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;

/** Mọi thao tác POST thay đổi dữ liệu phải có token CSRF (form field _csrf hoặc header X-CSRF-Token). */
final class CsrfMiddleware
{
    public function handle(Request $request): void
    {
        $token = $request->post['_csrf'] ?? $request->header('X-CSRF-Token');
        if (!Csrf::verify(is_string($token) ? $token : null)) {
            throw new HttpException(419);
        }
    }
}
