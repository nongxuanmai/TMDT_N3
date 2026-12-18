<?php
namespace App\Core;

class HttpException extends \RuntimeException
{
    public function __construct(public int $status, string $message = '')
    {
        parent::__construct($message ?: match ($status) {
            400 => 'Yêu cầu không hợp lệ',
            403 => 'Bạn không có quyền truy cập trang này',
            404 => 'Không tìm thấy trang',
            405 => 'Phương thức không được hỗ trợ',
            419 => 'Phiên làm việc đã hết hạn, vui lòng tải lại trang',
            429 => 'Bạn thao tác quá nhanh, vui lòng thử lại sau',
            default => 'Đã có lỗi xảy ra',
        });
    }
}
