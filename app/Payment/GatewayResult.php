<?php
namespace App\Payment;

/** Kết quả đã chuẩn hóa từ cổng thanh toán. */
final class GatewayResult
{
    public const SUCCESS = 'success';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const EXPIRED = 'expired';
    public const PENDING = 'pending';

    public function __construct(
        public bool $signatureValid,
        public ?string $txnRef,
        public ?int $amount,          // VND nguyên (đã quy đổi từ định dạng của cổng)
        public string $outcome,
        public ?string $responseCode = null,
        public ?string $transactionStatus = null,
        public ?string $gatewayTxnNo = null,
        public ?string $bankCode = null,
        public ?string $payDate = null,
        public string $message = '',
        public array $payload = [],   // đã loại chữ ký
    ) {
    }

    public static function invalid(array $payload, string $message = 'Chữ ký không hợp lệ', ?string $txnRef = null): self
    {
        return new self(false, $txnRef, null, self::FAILED, null, null, null, null, null, $message, $payload);
    }
}
