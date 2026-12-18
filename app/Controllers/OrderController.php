<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Payment\PaymentGatewayFactory;
use App\Payment\PaymentService;
use App\Services\OrderService;
use App\Services\OrderStateMachine;

/** Đơn của khách: chỉ truy vấn theo (order_code, user_id hiện tại). */
final class OrderController extends Controller
{
    public function index(Request $r): Response
    {
        $uid = (int) Auth::id();
        $total = (int) Database::value('SELECT COUNT(*) FROM orders WHERE user_id = ?', [$uid]);
        $pager = new Paginator($total, 10, (int) ($r->query['page'] ?? 1));
        $orders = Database::all(
            'SELECT o.*, (SELECT SUM(quantity) FROM order_items i WHERE i.order_id = o.id) AS item_count
             FROM orders o WHERE o.user_id = ? ORDER BY o.created_at DESC, o.id DESC LIMIT ' . $pager->perPage . ' OFFSET ' . $pager->offset,
            [$uid]
        );
        return $this->view('account/orders', ['title' => 'Đơn hàng của tôi', 'orders' => $orders, 'pager' => $pager]);
    }

    public function show(Request $r, string $code): Response
    {
        $order = OrderService::findForCustomer($code, (int) Auth::id());
        if (!$order) {
            throw new HttpException(404, 'Không tìm thấy đơn hàng.'); // không phân biệt "không tồn tại" và "của người khác"
        }
        if ($order['status'] === 'awaiting_payment') {
            OrderService::expireOverdue((int) $order['id']);
            $order = OrderService::find((int) $order['id']);
        }
        return $this->view('account/order_show', [
            'title' => 'Đơn hàng ' . $order['order_code'],
            'order' => $order,
            'items' => OrderService::items((int) $order['id']),
            'history' => OrderService::historyOf((int) $order['id']),
            'attempts' => Database::all('SELECT txn_ref, gateway, environment, status, amount, created_at, completed_at FROM payment_attempts WHERE order_id = ? ORDER BY id DESC', [(int) $order['id']]),
            'canCancel' => in_array($order['status'], OrderStateMachine::CUSTOMER_CANCELLABLE, true),
            'canPay' => $order['status'] === 'awaiting_payment' && $order['payment_status'] !== 'paid'
                && strtotime((string) $order['reserved_until']) > time() + 60 && PaymentGatewayFactory::onlineAvailable(),
        ]);
    }

    public function cancel(Request $r, string $code): Response
    {
        try {
            $o = OrderService::cancelByCustomer($code, (int) Auth::id(), $r->str('reason', '', 200));
            Session::flash('success', 'Đã hủy đơn hàng.' . ($o['payment_status'] === 'refund_pending' ? ' Cửa hàng sẽ liên hệ hoàn tiền.' : ''));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/don-hang/' . $code);
    }

    public function pay(Request $r, string $code): Response
    {
        try {
            return Response::redirect(PaymentService::start($code, Auth::user(), $r->ip()));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            return Response::redirect('/don-hang/' . $code);
        }
    }
}
