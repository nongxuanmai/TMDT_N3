<?php
namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Core\View;

abstract class Controller
{
    protected function view(string $template, array $data = [], ?string $layout = 'layouts/main'): Response
    {
        $html = View::render($template, $data, $layout);
        unset($_SESSION['_old'], $_SESSION['_errors']);
        return Response::html($html);
    }

    protected function back(Request $request, string $fallback = '/'): Response
    {
        $ref = $request->header('Referer') ?? '';
        $base = \App\Core\App::basePath();
        $host = $request->server['HTTP_HOST'] ?? '';
        $path = parse_url($ref, PHP_URL_PATH) ?: '';
        // chỉ quay lại URL cùng host để tránh open redirect
        if ($ref && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST) && str_starts_with($path, $base . '/')) {
            $q = parse_url($ref, PHP_URL_QUERY);
            return Response::redirect(substr($path, strlen($base)) . ($q ? '?' . $q : ''));
        }
        return Response::redirect($fallback);
    }

    protected function failBack(Request $request, ValidationException $e, string $fallback): Response
    {
        Session::flash('error', $e->getMessage());
        $_SESSION['_errors'] = $e->errors;
        Session::flashInput($request->post);
        return $this->back($request, $fallback);
    }

    protected function ok(array $data = []): Response
    {
        return Response::json(['ok' => true] + $data);
    }

    protected function fail(string $message, int $status = 422, array $extra = []): Response
    {
        return Response::json(['ok' => false, 'error' => $message] + $extra, $status);
    }
}
