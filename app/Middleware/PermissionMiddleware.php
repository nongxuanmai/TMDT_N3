<?php
namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;

/** Kiểm tra quyền ở server cho từng route quản trị (không dựa vào việc ẩn menu). */
final class PermissionMiddleware
{
    public function __construct(private string $permission)
    {
    }

    public function handle(Request $request): void
    {
        (new AuthMiddleware())->handle($request);
        if (!Auth::can($this->permission)) {
            throw new HttpException(403);
        }
    }
}
