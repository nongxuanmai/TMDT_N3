<?php
namespace App\Payment;

/**
 * Interface chung cho mọi cổng thanh toán (Huyền phụ trách).
 * Thêm cổng mới (MoMo, ZaloPay...) = viết thêm 1 adapter implement interface này
 * và đăng ký trong PaymentGatewayFactory. Luồng đơn hàng không phải sửa.
 */
interface PaymentGatewayInterface
{
    /** Mã cổng lưu trong payment_attempts.gateway, ví dụ "mock", "vnpay". */
    public function name(): string;

    /** mock | sandbox | production */
    public function environment(): string;

    public function isConfigured(): bool;

    /**
     * Dựng URL chuyển khách sang cổng. Dữ liệu lấy từ đơn/attempt đã lưu ở server.
     * $attempt có: txn_ref, amount (VND nguyên), expires_at, gateway_create_date (yyyyMMddHHmmss GMT+7).
     */
    public function createPaymentUrl(array $order, array $attempt, string $clientIp): string;

    /** Xác thực chữ ký + chuẩn hóa dữ liệu callback (IPN / Return / mock). Không thay đổi CSDL. */
    public function parseCallback(array $params): GatewayResult;

    /** Có API truy vấn trạng thái chính thức để đối soát không. */
    public function supportsQuery(): bool;

    /** Gọi API truy vấn. Trả null nếu không truy vấn được hoặc phản hồi không xác thực được. */
    public function query(array $attempt): ?GatewayResult;
}
