<?php
namespace App\Core;

/** Lỗi nghiệp vụ / dữ liệu người dùng: thông điệp an toàn để hiển thị. */
class ValidationException extends \RuntimeException
{
    public function __construct(string $message, public array $errors = [])
    {
        parent::__construct($message);
    }
}
