<?php
namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

final class GuestMiddleware
{
    public function handle(Request $request): ?Response
    {
        return Auth::check() ? Response::redirect('/tai-khoan') : null;
    }
}
