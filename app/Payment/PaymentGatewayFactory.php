<?php
namespace App\Payment;

use App\Core\App;

/**
 * Chọn cổng theo cấu hình SERVER (PAYMENT_MODE). Không có tham số nào từ trình duyệt
 * (query string, form, JS) ảnh hưởng tới lựa chọn này.
 */
final class PaymentGatewayFactory
{
    private static ?PaymentGatewayInterface $override = null;

    /** Chỉ dùng cho test. */
    public static function override(?PaymentGatewayInterface $g): void
    {
        self::$override = $g;
    }

    public static function mode(): string
    {
        $m = (string) App::config('payment.mode');
        return in_array($m, ['mock', 'sandbox', 'production'], true) ? $m : 'mock';
    }

    /** Cổng dùng để TẠO giao dịch mới. null = thanh toán online đang tắt / cấu hình sai. */
    public static function active(): ?PaymentGatewayInterface
    {
        if (self::$override) {
            return self::$override;
        }
        $mode = self::mode();
        if ($mode === 'mock') {
            // Production phải vô hiệu hóa mock
            if (App::isProduction()) {
                return null;
            }
            $g = new MockPaymentGateway();
            return $g->isConfigured() ? $g : null;
        }
        $g = new VnpayPaymentGateway();
        return $g->isConfigured() ? $g : null;
    }

    /** Cổng để XỬ LÝ callback theo tên (callback mock bị từ chối nếu không ở chế độ mock). */
    public static function byName(string $name): ?PaymentGatewayInterface
    {
        if (self::$override && self::$override->name() === $name) {
            return self::$override;
        }
        $mode = self::mode();
        return match ($name) {
            'mock' => ($mode === 'mock' && !App::isProduction()) ? new MockPaymentGateway() : null,
            'vnpay' => ($mode !== 'mock') ? new VnpayPaymentGateway() : null,
            default => null,
        };
    }

    public static function onlineAvailable(): bool
    {
        return self::active() !== null;
    }

    public static function describe(): string
    {
        return match (self::mode()) {
            'mock' => 'Cổng giả lập (không phát sinh giao dịch thật)',
            'sandbox' => 'VNPAY Sandbox (môi trường thử nghiệm)',
            'production' => 'VNPAY',
        };
    }
}
