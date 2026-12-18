<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Payment\MockPaymentGateway;
use App\Payment\PaymentGatewayFactory;
use App\Payment\PaymentService;

final class PaymentController extends Controller
{
    /** Lấy attempt mock của chính khách đang đăng nhập; 404 nếu không ở chế độ mock. */
    private function mockAttempt(string $txn): array
    {
        if (!PaymentGatewayFactory::byName('mock')) {
            throw new HttpException(404);
        }
        $a = Database::one(
            "SELECT a.*, o.order_code, o.user_id, o.grand_total FROM payment_attempts a JOIN orders o ON o.id = a.order_id
             WHERE a.txn_ref = ? AND a.gateway = 'mock'",
            [$txn]
        );
        if (!$a || (int) $a['user_id'] !== (int) Auth::id()) {
            throw new HttpException(404);
        }
        return $a;
    }

    public function mockPage(Request $r, string $txn): Response
    {
        $a = $this->mockAttempt($txn);
        if (!hash_equals(MockPaymentGateway::pageToken($txn), (string) ($r->query['t'] ?? ''))) {
            throw new HttpException(403);
        }
        return $this->view('payment/mock', ['title' => 'Thanh toán giả lập', 'a' => $a, 'token' => $r->query['t']], 'layouts/blank');
    }

    /**
     * Nút trên trang giả lập: server tự dựng callback đã ký rồi đưa qua ĐÚNG đường xử lý callback.
     * Kịch bản "lặp" gửi 2 lần thành công; "khác thứ tự" gửi thành công rồi gửi thất bại cũ.
     */
    public function mockSimulate(Request $r, string $txn): Response
    {
        $a = $this->mockAttempt($txn);
        $scenario = $r->str('scenario', '', 20);
        $amount = (int) $a['amount'];
        $seq = match ($scenario) {
            'success', 'failed', 'cancelled', 'expired', 'pending' => [$scenario],
            'duplicate' => ['success', 'success'],
            'out_of_order' => ['success', 'failed'],
            default => throw new HttpException(400),
        };
        $outcomes = [];
        foreach ($seq as $i => $res) {
            $outcomes[] = PaymentService::handleCallback('mock', MockPaymentGateway::signedPayload($txn, $amount, $res, time() - ($scenario === 'out_of_order' && $i === 1 ? 120 : 0)), 'mock');
        }
        Session::flash('info', 'Kết quả xử lý callback giả lập: ' . implode(' → ', $outcomes));
        // Chuyển về trang kết quả (Return URL) - trang này chỉ hiển thị trạng thái đã lưu ở server
        return Response::redirect('/payment/return/mock?txn=' . rawurlencode($txn), 303);
    }

    /** Return URL: CHỈ hiển thị. Tham số trên URL không thể làm đơn thành "đã thanh toán". */
    public function returnUrl(Request $r, string $gateway): Response
    {
        $attempt = null;
        $sigNote = null;
        if ($gateway === 'vnpay') {
            $attempt = PaymentService::handleReturn('vnpay', $r->query);
            if (!$attempt) {
                $sigNote = 'Không xác thực được kết quả trả về từ cổng thanh toán.';
            }
        } elseif ($gateway === 'mock') {
            $txn = preg_replace('/[^A-Z0-9]/', '', (string) ($r->query['txn'] ?? ''));
            $attempt = $txn ? Database::one('SELECT * FROM payment_attempts WHERE txn_ref = ?', [$txn]) : null;
        } else {
            throw new HttpException(404);
        }
        $order = $attempt ? Database::one('SELECT * FROM orders WHERE id = ?', [(int) $attempt['order_id']]) : null;
        // Chỉ chủ đơn mới xem được chi tiết; người khác chỉ thấy thông báo chung
        if ($order && (int) $order['user_id'] !== (int) Auth::id()) {
            $order = null;
            $attempt = null;
        }
        return $this->view('payment/result', ['title' => 'Kết quả thanh toán', 'attempt' => $attempt, 'order' => $order, 'sigNote' => $sigNote]);
    }

    /** IPN VNPAY (server-to-server, GET theo giao thức VNPAY). Trả JSON RspCode/Message. */
    public function vnpayIpn(Request $r): Response
    {
        if (empty($r->query)) {
            return Response::json(['RspCode' => '99', 'Message' => 'Input data required']);
        }
        $outcome = PaymentService::handleCallback('vnpay', $r->query, 'ipn');
        return Response::json(PaymentService::ipnResponse($outcome));
    }
}
