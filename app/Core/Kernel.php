<?php
namespace App\Core;

use App\Middleware\RedirectException;
use App\Services\OrderService;
use Throwable;

/** Xử lý một request web: session, route, lỗi. */
final class Kernel
{
    public static function handle(Request $request): Response
    {
        try {
            Session::start($request->isHttps());
            $router = new Router();
            (require App::config('root') . '/config/routes.php')($router);
            if (!str_starts_with($request->path, '/payment/ipn')) {
                OrderService::lazyMaintenance();
            }
            return $router->dispatch($request);
        } catch (RedirectException $e) {
            if ($e->flash) {
                Session::flash('info', $e->flash);
            }
            return Response::redirect($e->to);
        } catch (HttpException $e) {
            return self::errorResponse($request, $e->status, $e->getMessage());
        } catch (ValidationException $e) {
            return self::errorResponse($request, 422, $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('Lỗi không xử lý', [
                'path' => $request->path,
                'error' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
            ]);
            $msg = App::config('debug')
                ? get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()
                : 'Hệ thống đang gặp sự cố. Vui lòng thử lại sau.';
            return self::errorResponse($request, 500, $msg);
        }
    }

    private static function errorResponse(Request $request, int $status, string $message): Response
    {
        // 419 (CSRF hết hạn) không phải mã chuẩn: Apache/mod_php sẽ đổi thành 500 => gửi 403, giữ thông điệp riêng
        $httpStatus = $status === 419 ? 403 : $status;
        if ($request->wantsJson() || str_starts_with($request->path, '/api/')) {
            return Response::json(['ok' => false, 'error' => $message, 'code' => $status], $httpStatus);
        }
        try {
            $html = View::render('errors/error', ['status' => $status, 'message' => $message, 'title' => 'Lỗi ' . $status]);
        } catch (Throwable) {
            $html = '<!doctype html><meta charset="utf-8"><h1>Lỗi ' . $status . '</h1><p>' . e($message) . '</p>';
        }
        return Response::html($html, $httpStatus);
    }
}
