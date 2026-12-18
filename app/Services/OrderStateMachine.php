<?php
namespace App\Services;

/**
 * Quy trình trạng thái đơn hàng (Khải phụ trách).
 *
 *  awaiting_payment --(cổng xác nhận thanh toán)--> pending
 *  awaiting_payment --(khách/nhân viên hủy)------> cancelled
 *  awaiting_payment --(hết hạn giữ hàng)---------> expired
 *  pending ---------> confirmed | cancelled
 *  confirmed -------> shipping  | cancelled
 *  shipping --------> completed | cancelled (giao thất bại, hoàn kho)
 *  completed / cancelled / expired: trạng thái cuối
 *
 * Trạng thái thanh toán (payment_status) và các lần thử (payment_attempts) được lưu riêng.
 */
final class OrderStateMachine
{
    public const LABELS = [
        'awaiting_payment' => 'Chờ thanh toán',
        'pending' => 'Chờ xác nhận',
        'confirmed' => 'Đã xác nhận',
        'shipping' => 'Đang giao',
        'completed' => 'Hoàn tất',
        'cancelled' => 'Đã hủy',
        'expired' => 'Hết hạn thanh toán',
    ];

    public const PAYMENT_LABELS = [
        'unpaid' => 'Chưa thanh toán',
        'pending' => 'Đang chờ cổng xác nhận',
        'paid' => 'Đã thanh toán',
        'failed' => 'Thanh toán thất bại',
        'refund_pending' => 'Chờ hoàn tiền',
        'refunded' => 'Đã hoàn tiền',
        'needs_review' => 'Cần đối soát',
    ];

    /** Chuyển trạng thái nhân viên được phép thao tác thủ công. */
    public const STAFF_TRANSITIONS = [
        'awaiting_payment' => ['cancelled'],
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['shipping', 'cancelled'],
        'shipping' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
        'expired' => [],
    ];

    /** Khách chỉ được hủy khi đơn chưa được xác nhận. */
    public const CUSTOMER_CANCELLABLE = ['awaiting_payment', 'pending'];

    public static function canStaffMove(string $from, string $to): bool
    {
        return in_array($to, self::STAFF_TRANSITIONS[$from] ?? [], true);
    }

    public static function isFinal(string $status): bool
    {
        return in_array($status, ['completed', 'cancelled', 'expired'], true);
    }
}
