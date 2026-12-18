<?php
namespace App\Core;

final class Response
{
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = []
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store']
        );
    }

    /** $to: đường dẫn nội bộ ("/gio-hang") hoặc URL tuyệt đối. */
    public static function redirect(string $to, int $status = 302): self
    {
        $base = App::basePath();
        if (preg_match('#^https?://#', $to) || ($base !== '' && str_starts_with($to, $base . '/'))) {
            $url = $to; // đã là URL tuyệt đối hoặc đã có tiền tố thư mục con
        } else {
            $url = url($to);
        }
        return new self('', $status, ['Location' => $url]);
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $k => $v) {
                header($k . ': ' . $v);
            }
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
        }
        echo $this->body;
    }
}
