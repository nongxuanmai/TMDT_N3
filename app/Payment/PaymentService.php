<?php
namespace App\Payment;

use App\Core\App;
use App\Core\Database;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\ValidationException;
use App\Services\AuditLog;
use App\Services\InventoryService;
use App\Services\OrderService;

/**
 * Điều phối thanh toán (Huyền: tạo giao dịch; Khải: đối soát).
 *
 * Quy tắc an toàn:
 *  1. Trạng thái chỉ đổi theo callback ĐÃ XÁC THỰC CHỮ KÝ (IPN/mock) hoặc kết quả querydr đã xác thực.
 *     Return URL chỉ để hiển thị (có thể kích hoạt querydr, không tự tin tham số trên URL).
 *  2. Kiểm tra txn_ref, cổng, số tiền khớp với attempt lưu ở server.
 *  3. Mọi cập nhật chạy trong transaction ngắn, khóa attempt rồi khóa đơn (FOR UPDATE).
 *     Không có transaction nào mở trong lúc khách thao tác trên cổng.
 *  4. Thành công không bao giờ bị đổi ngược thành thất bại bởi sự kiện cũ/đến muộn.
 *  5. Tiền về sau khi đơn đã hết hạn/hủy => đánh dấu "Cần đối soát", không tự trừ kho, không tạo đơn mới.
 *  6. Hai lần thử cùng thành công => lần sau được đánh dấu "thanh toán trùng" để hoàn tiền.
 */
final class PaymentService
{
    public const MAX_ATTEMPTS_PER_ORDER = 10;

    /** Tạo lần thanh toán mới cho đơn và trả về URL chuyển hướng. */
    public static function start(string $orderCode, array $user, string $clientIp): string
    {
        $gateway = PaymentGatewayFactory::active();
        if (!$gateway) {
            throw new ValidationException('Thanh toán trực tuyến chưa được cấu hình trên máy chủ.');
        }
        if (!RateLimiter::hit('payment', 'u' . $user['id'], 10, 600)) {
            throw new ValidationException('Bạn tạo yêu cầu thanh toán quá nhiều lần. Vui lòng thử lại sau ít phút.');
        }
        $oid = Database::value('SELECT id FROM orders WHERE order_code = ? AND user_id = ?', [$orderCode, (int) $user['id']]);
        if ($oid) {
            OrderService::expireOverdue((int) $oid);
        }

        $attempt = Database::transaction(function () use ($orderCode, $user, $gateway, $clientIp) {
            $o = Database::one('SELECT * FROM orders WHERE order_code = ? AND user_id = ? FOR UPDATE', [$orderCode, (int) $user['id']]);
            if (!$o) {
                throw new ValidationException('Không tìm thấy đơn hàng.');
            }
            if ($o['payment_method'] !== 'online' || $o['status'] !== 'awaiting_payment' || $o['payment_status'] === 'paid') {
                throw new ValidationException('Đơn hàng này không ở trạng thái chờ thanh toán.');
            }
            $reservedUntil = strtotime((string) $o['reserved_until']);
            if ($reservedUntil < time() + 60) {
                throw new ValidationException('Đơn hàng đã quá hạn thanh toán.');
            }
            $count = (int) Database::value('SELECT COUNT(*) FROM payment_attempts WHERE order_id = ?', [(int) $o['id']]);
            if ($count >= self::MAX_ATTEMPTS_PER_ORDER) {
                throw new ValidationException('Đơn hàng đã vượt số lần thử thanh toán. Vui lòng liên hệ cửa hàng.');
            }
            $expireMin = (int) App::config('payment.vnpay.expire_min');
            $expires = min(time() + $expireMin * 60, $reservedUntil);
            $txnRef = $o['order_code'] . 'T' . ($count + 1);
            $id = Database::insert('payment_attempts', [
                'order_id' => (int) $o['id'],
                'gateway' => $gateway->name(),
                'environment' => $gateway->environment(),
                'txn_ref' => $txnRef,
                'amount' => (int) $o['grand_total'],
                'currency' => 'VND',
                'status' => 'created',
                'gateway_create_date' => VnpayPaymentGateway::formatDate(time()),
                'client_ip' => $clientIp,
                'expires_at' => date('Y-m-d H:i:s', $expires),
            ]);
            if ($o['payment_status'] !== 'pending') {
                Database::update('orders', ['payment_status' => 'pending'], 'id = :id', ['id' => (int) $o['id']]);
            }
            return ['order' => $o, 'attempt' => Database::one('SELECT * FROM payment_attempts WHERE id = ?', [$id])];
        });

        // Gọi adapter SAU khi commit: không giữ transaction trong lúc làm việc với cổng
        try {
            $url = $gateway->createPaymentUrl($attempt['order'], $attempt['attempt'], $clientIp);
        } catch (\Throwable $e) {
            Database::update('payment_attempts', ['status' => 'failed', 'completed_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => (int) $attempt['attempt']['id']]);
            Logger::error('Tạo URL thanh toán lỗi', ['txn' => $attempt['attempt']['txn_ref'], 'error' => $e->getMessage()]);
            throw new ValidationException('Không tạo được yêu cầu thanh toán. Vui lòng thử lại.');
        }
        Database::update('payment_attempts', ['status' => 'pending'], "id = :id AND status = 'created'", ['id' => (int) $attempt['attempt']['id']]);
        self::event((int) $attempt['attempt']['id'], $gateway->name(), $attempt['attempt']['txn_ref'], 'system', null, 'created', 'Tạo yêu cầu thanh toán ' . $gateway->environment());
        return $url;
    }

    /**
     * Xử lý callback đã nhận (IPN, mock). Trả về outcome nội bộ.
     */
    public static function handleCallback(string $gatewayName, array $params, string $source): string
    {
        $gateway = PaymentGatewayFactory::byName($gatewayName);
        if (!$gateway) {
            self::event(null, $gatewayName, null, $source, null, 'gateway_disabled', 'Cổng không bật ở chế độ hiện tại', $params);
            return 'gateway_disabled';
        }
        return self::apply($gateway->parseCallback($params), $gatewayName, $source);
    }

    /** Áp kết quả đã xác thực vào attempt + đơn. */
    public static function apply(GatewayResult $r, string $gatewayName, string $source): string
    {
        if (!$r->signatureValid) {
            $attemptId = $r->txnRef ? Database::value('SELECT id FROM payment_attempts WHERE txn_ref = ?', [$r->txnRef]) : null;
            self::event($attemptId ? (int) $attemptId : null, $gatewayName, $r->txnRef, $source, false, 'invalid_signature', $r->message, $r->payload);
            return 'invalid_signature';
        }
        try {
            [$outcome, $attemptId, $msg] = Database::transaction(function () use ($r, $gatewayName) {
                $a = Database::one('SELECT * FROM payment_attempts WHERE txn_ref = ? FOR UPDATE', [(string) $r->txnRef]);
                if (!$a || $a['gateway'] !== $gatewayName) {
                    return ['not_found', null, 'Không tìm thấy lần thanh toán'];
                }
                $aid = (int) $a['id'];
                if ($r->amount !== (int) $a['amount']) {
                    return ['invalid_amount', $aid, 'Số tiền không khớp: nhận ' . $r->amount . ', cần ' . $a['amount']];
                }
                $o = Database::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [(int) $a['order_id']]);
                $gwFields = array_filter([
                    'gateway_txn_no' => $r->gatewayTxnNo, 'bank_code' => $r->bankCode,
                    'response_code' => $r->responseCode, 'transaction_status' => $r->transactionStatus, 'pay_date' => $r->payDate,
                ], fn ($v) => $v !== null && $v !== '');
                $now = date('Y-m-d H:i:s');

                if ($r->outcome === GatewayResult::SUCCESS) {
                    if ($a['status'] === 'succeeded') {
                        return ['duplicate', $aid, 'Đã ghi nhận thành công trước đó'];
                    }
                    Database::update('payment_attempts', $gwFields + ['status' => 'succeeded', 'completed_at' => $now], 'id = :id', ['id' => $aid]);
                    if ($o['payment_status'] === 'paid') {
                        Database::update('payment_attempts', ['needs_review' => 1, 'review_note' => 'Thanh toán trùng: đơn đã được thanh toán bởi lần khác, cần hoàn tiền'], 'id = :id', ['id' => $aid]);
                        OrderService::history((int) $o['id'], $o['status'], $o['status'], 'gateway', null, 'Nhận thêm 1 thanh toán thành công (trùng) - cần đối soát/hoàn tiền');
                        return ['double_payment_review', $aid, 'Thanh toán trùng'];
                    }
                    if ($o['status'] === 'awaiting_payment' && InventoryService::commitReserved((int) $o['id'])) {
                        Database::update('orders', ['status' => 'pending', 'payment_status' => 'paid', 'paid_at' => $now], 'id = :id', ['id' => (int) $o['id']]);
                        OrderService::history((int) $o['id'], 'awaiting_payment', 'pending', 'gateway', null, 'Cổng xác nhận thanh toán thành công (' . $a['txn_ref'] . ')');
                        return ['applied_success', $aid, 'Ghi nhận thanh toán thành công'];
                    }
                    // Đơn đã hết hạn / bị hủy / hàng đã giải phóng: không tự trừ kho, không tự xác nhận
                    Database::update('orders', ['payment_status' => 'needs_review'], 'id = :id', ['id' => (int) $o['id']]);
                    Database::update('payment_attempts', ['needs_review' => 1, 'review_note' => 'Tiền về khi đơn đang ở trạng thái "' . order_status_label($o['status']) . '"'], 'id = :id', ['id' => $aid]);
                    OrderService::history((int) $o['id'], $o['status'], $o['status'], 'gateway', null, 'Thanh toán thành công đến muộn - cần đối soát');
                    return ['late_needs_review', $aid, 'Thanh toán đến muộn sau khi đơn ' . $o['status']];
                }

                if ($r->outcome === GatewayResult::PENDING) {
                    if (in_array($a['status'], ['created', 'pending'], true)) {
                        Database::update('payment_attempts', $gwFields + ['status' => 'pending'], 'id = :id', ['id' => $aid]);
                        return ['pending', $aid, 'Giao dịch đang chờ xử lý'];
                    }
                    return [$a['status'] === 'succeeded' ? 'stale_ignored' : 'duplicate', $aid, 'Bỏ qua trạng thái chờ cũ'];
                }

                // failed / cancelled / expired
                if ($a['status'] === 'succeeded') {
                    return ['stale_ignored', $aid, 'Bỏ qua kết quả thất bại cũ vì giao dịch đã thành công'];
                }
                if (in_array($a['status'], ['failed', 'cancelled', 'expired'], true)) {
                    return ['duplicate', $aid, 'Đã ghi nhận kết thúc trước đó'];
                }
                Database::update('payment_attempts', $gwFields + ['status' => $r->outcome, 'completed_at' => $now], 'id = :id', ['id' => $aid]);
                if ($o['status'] === 'awaiting_payment' && in_array($o['payment_status'], ['unpaid', 'pending'], true)) {
                    // Đơn vẫn giữ hàng tới hạn, khách có thể "Thanh toán lại"
                    Database::update('orders', ['payment_status' => 'failed'], 'id = :id', ['id' => (int) $o['id']]);
                }
                return ['applied_failure', $aid, 'Ghi nhận ' . $r->outcome];
            });
        } catch (\Throwable $e) {
            Logger::error('Xử lý callback thanh toán lỗi', ['txn' => $r->txnRef, 'error' => $e->getMessage()]);
            self::event(null, $gatewayName, $r->txnRef, $source, true, 'error', 'Lỗi xử lý nội bộ', $r->payload);
            return 'error';
        }
        self::event($attemptId, $gatewayName, $r->txnRef, $source, true, $outcome, $msg . ' | ' . $r->message, $r->payload);
        if ($outcome === 'applied_success' && $attemptId) {
            $oid = (int) Database::value('SELECT order_id FROM payment_attempts WHERE id = ?', [$attemptId]);
            if ($oid > 0) {
                OrderService::sendConfirmationMail($oid);
            }
        }
        return $outcome;
    }

    /** Phản hồi IPN theo giao thức VNPAY. */
    public static function ipnResponse(string $outcome): array
    {
        return match ($outcome) {
            'invalid_signature' => ['RspCode' => '97', 'Message' => 'Invalid signature'],
            'not_found', 'gateway_disabled' => ['RspCode' => '01', 'Message' => 'Order not found'],
            'invalid_amount' => ['RspCode' => '04', 'Message' => 'invalid amount'],
            'duplicate', 'stale_ignored' => ['RspCode' => '02', 'Message' => 'Order already confirmed'],
            'applied_success', 'applied_failure', 'pending', 'late_needs_review', 'double_payment_review' => ['RspCode' => '00', 'Message' => 'Confirm Success'],
            default => ['RspCode' => '99', 'Message' => 'Unknown error'],
        };
    }

    /**
     * Return URL: chỉ xác thực chữ ký để hiển thị + ghi log. Nếu giao dịch còn chờ và cổng có API truy vấn,
     * gọi querydr để lấy kết quả chính thức. KHÔNG dùng tham số URL để đánh dấu đã thanh toán.
     * @return array|null attempt (đọc lại từ CSDL)
     */
    public static function handleReturn(string $gatewayName, array $params): ?array
    {
        $gateway = PaymentGatewayFactory::byName($gatewayName);
        if (!$gateway) {
            return null;
        }
        $r = $gateway->parseCallback($params);
        $attempt = $r->txnRef ? Database::one('SELECT * FROM payment_attempts WHERE txn_ref = ?', [$r->txnRef]) : null;
        self::event($attempt ? (int) $attempt['id'] : null, $gatewayName, $r->txnRef, 'return', $r->signatureValid,
            $r->signatureValid ? 'displayed' : 'invalid_signature', 'Return URL (chỉ hiển thị): ' . $r->message, $r->payload);
        if ($attempt && $r->signatureValid && in_array($attempt['status'], ['created', 'pending'], true) && $gateway->supportsQuery()) {
            self::reconcileAttempt((int) $attempt['id'], null);
            $attempt = Database::one('SELECT * FROM payment_attempts WHERE id = ?', [(int) $attempt['id']]);
        }
        return $attempt;
    }

    /** Đối soát 1 lần thanh toán bằng API chính thức của cổng. */
    public static function reconcileAttempt(int $attemptId, ?array $staff): string
    {
        $a = Database::one('SELECT * FROM payment_attempts WHERE id = ?', [$attemptId]);
        if (!$a) {
            return 'not_found';
        }
        $gateway = PaymentGatewayFactory::byName($a['gateway']);
        if (!$gateway || !$gateway->supportsQuery()) {
            self::event($attemptId, $a['gateway'], $a['txn_ref'], $staff ? 'admin' : 'system', null, 'query_unsupported',
                'Cổng hiện tại không hỗ trợ truy vấn (mock hoặc chưa cấu hình VNPAY)');
            return 'query_unsupported';
        }
        $res = $gateway->query($a);
        if ($res === null) {
            self::event($attemptId, $a['gateway'], $a['txn_ref'], 'query', null, 'query_no_result', 'Không có kết quả truy vấn hợp lệ');
            return 'query_no_result';
        }
        $outcome = self::apply($res, $a['gateway'], 'query');
        if ($staff) {
            AuditLog::record('payment.reconcile', 'payment_attempt', $attemptId, ['outcome' => $outcome]);
        }
        return $outcome;
    }

    public static function reconcilePendingForOrder(int $orderId): void
    {
        foreach (Database::all("SELECT id FROM payment_attempts WHERE order_id = ? AND status IN ('created','pending')", [$orderId]) as $a) {
            self::reconcileAttempt((int) $a['id'], null);
        }
    }

    /**
     * Xử lý thủ công đơn "Cần đối soát" (tiền về muộn):
     *  - accept: nếu còn đủ hàng thì trừ kho và đưa đơn về "Chờ xác nhận" để giao;
     *  - refund: đánh dấu chờ hoàn tiền (thao tác hoàn tiền thật thực hiện trên cổng/merchant portal);
     *  - refunded: xác nhận đã hoàn tiền xong.
     */
    public static function resolveReview(int $orderId, string $action, array $staff, string $note = ''): string
    {
        $msg = Database::transaction(function () use ($orderId, $action, $staff, $note) {
            $o = Database::one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$o) {
                throw new ValidationException('Không tìm thấy đơn.');
            }
            $now = date('Y-m-d H:i:s');
            if ($action === 'accept') {
                if ($o['payment_status'] !== 'needs_review' || !in_array($o['status'], ['expired', 'cancelled'], true)) {
                    throw new ValidationException('Chỉ áp dụng cho đơn đã hết hạn/hủy nhưng có tiền về.');
                }
                $paid = Database::value("SELECT COUNT(*) FROM payment_attempts WHERE order_id = ? AND status = 'succeeded'", [$orderId]);
                if (!$paid) {
                    throw new ValidationException('Không có lần thanh toán thành công đã xác thực.');
                }
                if (!InventoryService::recommitReleased($orderId)) {
                    throw new ValidationException('Không đủ tồn kho để nhận lại đơn. Hãy chọn hoàn tiền.');
                }
                Database::update('orders', ['status' => 'pending', 'payment_status' => 'paid', 'paid_at' => $now, 'cancelled_at' => null], 'id = :id', ['id' => $orderId]);
                Database::query("UPDATE payment_attempts SET needs_review = 0, review_note = CONCAT(COALESCE(review_note,''), ' | Đã nhận đơn') WHERE order_id = ? AND status = 'succeeded'", [$orderId]);
                OrderService::history($orderId, $o['status'], 'pending', 'staff', (int) $staff['id'], 'Đối soát: nhận tiền về muộn, khôi phục đơn. ' . $note);
                return 'Đã khôi phục đơn và trừ kho.';
            }
            if ($action === 'refund') {
                if (!in_array($o['payment_status'], ['needs_review', 'paid'], true)) {
                    throw new ValidationException('Trạng thái thanh toán không phù hợp để hoàn tiền.');
                }
                if ($o['payment_status'] === 'paid' && !in_array($o['status'], ['cancelled', 'expired'], true)) {
                    throw new ValidationException('Đơn đang xử lý; hãy hủy đơn trước khi hoàn tiền.');
                }
                Database::update('orders', ['payment_status' => 'refund_pending'], 'id = :id', ['id' => $orderId]);
                Database::query("UPDATE payment_attempts SET needs_review = 0 WHERE order_id = ? AND needs_review = 1", [$orderId]);
                OrderService::history($orderId, $o['status'], $o['status'], 'staff', (int) $staff['id'], 'Đối soát: chờ hoàn tiền. ' . $note);
                return 'Đã chuyển sang chờ hoàn tiền.';
            }
            if ($action === 'refunded') {
                if ($o['payment_status'] !== 'refund_pending') {
                    throw new ValidationException('Đơn không ở trạng thái chờ hoàn tiền.');
                }
                Database::update('orders', ['payment_status' => 'refunded'], 'id = :id', ['id' => $orderId]);
                OrderService::history($orderId, $o['status'], $o['status'], 'staff', (int) $staff['id'], 'Xác nhận đã hoàn tiền. ' . $note);
                return 'Đã ghi nhận hoàn tiền.';
            }
            if ($action === 'clear_duplicate') {
                Database::query("UPDATE payment_attempts SET needs_review = 0, review_note = CONCAT(COALESCE(review_note,''), ' | Đã xử lý hoàn tiền phần trùng') WHERE order_id = ? AND needs_review = 1", [$orderId]);
                OrderService::history($orderId, $o['status'], $o['status'], 'staff', (int) $staff['id'], 'Đã xử lý thanh toán trùng. ' . $note);
                return 'Đã đánh dấu xử lý thanh toán trùng.';
            }
            throw new ValidationException('Hành động không hợp lệ.');
        });
        AuditLog::record('payment.resolve', 'order', $orderId, ['action' => $action, 'note' => $note]);
        return $msg;
    }

    public static function event(?int $attemptId, string $gateway, ?string $txnRef, string $source, ?bool $sigValid, string $outcome, string $message, array $payload = []): void
    {
        unset($payload['vnp_SecureHash'], $payload['mock_sig']);
        try {
            Database::insert('payment_events', [
                'attempt_id' => $attemptId,
                'gateway' => substr($gateway, 0, 20),
                'txn_ref' => $txnRef ? substr($txnRef, 0, 64) : null,
                'source' => $source,
                'signature_valid' => $sigValid === null ? null : (int) $sigValid,
                'outcome' => substr($outcome, 0, 40),
                'message' => mb_substr($message, 0, 500),
                'payload' => $payload ? mb_substr(json_encode(Logger::redact($payload), JSON_UNESCAPED_UNICODE), 0, 4000) : null,
            ]);
        } catch (\Throwable $e) {
            Logger::error('Không ghi được payment_event', ['error' => $e->getMessage()]);
        }
    }
}
