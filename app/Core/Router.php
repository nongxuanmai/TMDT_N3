<?php
namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\PermissionMiddleware;

/**
 * Router tối giản: GET/POST, tham số {name} hoặc {name:regex}, middleware theo route.
 * Middleware hỗ trợ: auth, guest, perm:<quyền>, nocsrf (tắt CSRF cho callback server-to-server).
 */
final class Router
{
    private array $routes = [];
    private array $groupMiddleware = [];
    private string $groupPrefix = '';

    public function get(string $pattern, array $handler, array $mw = []): void
    {
        $this->add('GET', $pattern, $handler, $mw);
    }

    public function post(string $pattern, array $handler, array $mw = []): void
    {
        $this->add('POST', $pattern, $handler, $mw);
    }

    public function group(string $prefix, array $mw, callable $fn): void
    {
        $prevP = $this->groupPrefix;
        $prevM = $this->groupMiddleware;
        $this->groupPrefix .= $prefix;
        $this->groupMiddleware = array_merge($this->groupMiddleware, $mw);
        $fn($this);
        $this->groupPrefix = $prevP;
        $this->groupMiddleware = $prevM;
    }

    private function add(string $method, string $pattern, array $handler, array $mw): void
    {
        $full = rtrim($this->groupPrefix . $pattern, '/') ?: '/';
        $regex = preg_replace_callback('/\{(\w+)(?::([^}]+))?\}/', function ($m) {
            $re = $m[2] ?? '[^/]+';
            return '(?P<' . $m[1] . '>' . $re . ')';
        }, $full);
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#u',
            'handler' => $handler,
            'mw' => array_merge($this->groupMiddleware, $mw),
        ];
    }

    public function dispatch(Request $request): Response
    {
        $allowed = [];
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $m)) {
                continue;
            }
            if ($route['method'] !== $request->method) {
                $allowed[] = $route['method'];
                continue;
            }
            $request->params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            return $this->run($route, $request);
        }
        if ($allowed) {
            throw new HttpException(405);
        }
        throw new HttpException(404);
    }

    private function run(array $route, Request $request): Response
    {
        $mw = $route['mw'];
        if ($request->method === 'POST' && !in_array('nocsrf', $mw, true)) {
            (new CsrfMiddleware())->handle($request);
        }
        foreach ($mw as $name) {
            if ($name === 'auth') {
                (new AuthMiddleware())->handle($request);
            } elseif ($name === 'guest') {
                $r = (new GuestMiddleware())->handle($request);
                if ($r) {
                    return $r;
                }
            } elseif (str_starts_with($name, 'perm:')) {
                (new PermissionMiddleware(substr($name, 5)))->handle($request);
            }
        }
        [$class, $method] = $route['handler'];
        $controller = new $class();
        $result = $controller->$method($request, ...array_values($request->params));
        if ($result instanceof Response) {
            return $result;
        }
        return Response::html((string) $result);
    }
}
