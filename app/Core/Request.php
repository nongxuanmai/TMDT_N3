<?php
namespace App\Core;

final class Request
{
    public array $params = [];
    private ?array $json = null;

    public function __construct(
        public string $method,
        public string $path,
        public array $query,
        public array $post,
        public array $files,
        public array $server,
    ) {
    }

    public static function fromGlobals(): self
    {
        $server = $_SERVER;
        $scriptDir = str_replace('\\', '/', dirname($server['SCRIPT_NAME'] ?? '/'));
        $scriptDir = $scriptDir === '/' || $scriptDir === '.' ? '' : rtrim($scriptDir, '/');
        App::setBasePath($scriptDir);

        $uriPath = parse_url($server['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uriPath = rawurldecode($uriPath);
        if ($scriptDir !== '' && str_starts_with($uriPath, $scriptDir)) {
            $uriPath = substr($uriPath, strlen($scriptDir));
        }
        if (str_starts_with($uriPath, '/index.php')) {
            $uriPath = substr($uriPath, strlen('/index.php'));
        }
        $path = '/' . trim($uriPath, '/');

        return new self(
            strtoupper($server['REQUEST_METHOD'] ?? 'GET'),
            $path,
            $_GET,
            $_POST,
            $_FILES,
            $server
        );
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }
        $json = $this->json();
        if (array_key_exists($key, $json)) {
            return $json[$key];
        }
        return $this->query[$key] ?? $default;
    }

    public function str(string $key, string $default = '', int $max = 2000): string
    {
        $v = $this->input($key, $default);
        if (!is_scalar($v)) {
            return $default;
        }
        return mb_substr(trim((string) $v), 0, $max);
    }

    public function int(string $key, int $default = 0): int
    {
        $v = $this->input($key, $default);
        return is_numeric($v) ? (int) $v : $default;
    }

    public function json(): array
    {
        if ($this->json === null) {
            $this->json = [];
            $ct = $this->server['CONTENT_TYPE'] ?? '';
            if (str_contains($ct, 'application/json')) {
                $raw = file_get_contents('php://input');
                if ($raw !== false && strlen($raw) <= 65536) {
                    $d = json_decode($raw, true);
                    $this->json = is_array($d) ? $d : [];
                }
            }
        }
        return $this->json;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $this->server[$key] ?? null;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('Accept') ?? '', 'application/json')
            || ($this->header('X-Requested-With') === 'XMLHttpRequest');
    }

    public function ip(): string
    {
        // Không tin X-Forwarded-For mặc định (có thể giả mạo). Dùng REMOTE_ADDR.
        $ip = $this->server['REMOTE_ADDR'] ?? '127.0.0.1';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
    }

    public function isHttps(): bool
    {
        return (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off')
            || (($this->server['SERVER_PORT'] ?? null) == 443);
    }

    public function file(string $key): ?array
    {
        $f = $this->files[$key] ?? null;
        if (!is_array($f) || !isset($f['error']) || is_array($f['error'])) {
            return null;
        }
        return $f['error'] === UPLOAD_ERR_NO_FILE ? null : $f;
    }
}
