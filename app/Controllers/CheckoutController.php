<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Payment\PaymentGatewayFactory;
use App\Payment\PaymentService;
use App\Services\CartService;
use App\Services\OrderService;

/** Checkout (Huyền). */
final class CheckoutController extends Controller
{
    public function form(Request $r): Response
    {
        $cart = CartService::summary();
        if (!$cart['lines']) {
            Session::flash('info', 'Giỏ hàng đang trống.');
            return Response::redirect('/gio-hang');
        }
        // Token 1 lần cho mỗi lần mở trang checkout => chống tạo đơn trùng
        $token = bin2hex(random_bytes(16));
        $_SESSION['checkout_tokens'] = array_slice(array_merge($_SESSION['checkout_tokens'] ?? [], [$token]), -5);
        $u = Auth::user();
        return $this->view('checkout/index', [
            'title' => 'Thanh toán',
            'cart' => $cart,
            'checkoutToken' => $token,
            'user' => $u,
            'onlineAvailable' => PaymentGatewayFactory::onlineAvailable(),
            'gatewayLabel' => PaymentGatewayFactory::describe(),
            'paymentMode' => PaymentGatewayFactory::mode(),
        ]);
    }

    public function place(Request $r): Response
    {
        $token = $r->str('checkout_token', '', 64);
        if (!in_array($token, $_SESSION['checkout_tokens'] ?? [], true)) {
            // token lạ/đã dùng: nếu đơn đã tạo từ token này thì đưa khách tới đơn đó
            $existing = preg_match('/^[a-f0-9]{32}$/', $token) ? OrderService::findByCheckoutToken((int) Auth::id(), $token) : null;
            if ($existing) {
                return Response::redirect('/don-hang/' . $existing['order_code']);
            }
            Session::flash('error', 'Phiên thanh toán đã hết hạn, vui lòng kiểm tra lại đơn hàng.');
            return Response::redirect('/thanh-toan');
        }
        try {
            // Chỉ lấy các trường giao hàng + phương thức; KHÔNG nhận giá/tổng tiền từ form
            $input = array_intersect_key($r->post, array_flip(['recipient_name', 'recipient_phone', 'address_line', 'ward', 'district', 'province', 'note', 'payment_method']));
            $res = OrderService::place(Auth::user(), $input, $token);
        } catch (ValidationException $e) {
            return $this->failBack($r, $e, '/thanh-toan');
        }
        $order = $res['order'];
        if ($res['created']) {
            $_SESSION['checkout_tokens'] = array_values(array_diff($_SESSION['checkout_tokens'] ?? [], [$token]));
            // lưu địa chỉ làm mặc định nếu tài khoản chưa có
            $u = Auth::user();
            if (empty($u['address'])) {
                \App\Core\Database::update('users', ['address' => mb_substr($order['address_line'] . ', ' . $order['province'], 0, 255)], 'id = :id', ['id' => (int) $u['id']]);
            }
        }
        if ($order['payment_method'] === 'online' && $order['status'] === 'awaiting_payment') {
            try {
                return Response::redirect(PaymentService::start($order['order_code'], Auth::user(), $r->ip()));
            } catch (ValidationException $e) {
                Session::flash('error', $e->getMessage() . ' Bạn có thể thanh toán lại trong trang đơn hàng.');
            }
        } else {
            Session::flash('success', 'Đặt hàng thành công! Mã đơn ' . $order['order_code'] . '.');
        }
        return Response::redirect('/don-hang/' . $order['order_code']);
    }
}
