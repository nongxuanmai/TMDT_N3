<?php
namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Payment\PaymentService;
use App\Services\AuditLog;
use App\Services\OrderService;
use App\Services\OrderStateMachine;

/** Xử lý đơn & đối soát (Khải). */
final class OrderController extends Controller
{
    public function index(Request $r): Response
    {
        $where = ['1=1'];
        $p = [];
        $q = trim((string) ($r->query['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(o.order_code LIKE :q OR o.recipient_phone LIKE :q2 OR u.email LIKE :q3)';
            $p += ['q' => "%$q%", 'q2' => "%$q%", 'q3' => "%$q%"];
        }
        $status = (string) ($r->query['status'] ?? '');
        if (isset(OrderStateMachine::LABELS[$status])) {
            $where[] = 'o.status = :st';
            $p['st'] = $status;
        }
        $pay = (string) ($r->query['payment_status'] ?? '');
        if (isset(OrderStateMachine::PAYMENT_LABELS[$pay])) {
            $where[] = 'o.payment_status = :ps';
            $p['ps'] = $pay;
        }
        if (($r->query['test'] ?? '') === '0' || ($r->query['test'] ?? '') === '1') {
            $where[] = 'o.is_test = :t';
            $p['t'] = (int) $r->query['test'];
        }
        $w = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM orders o JOIN users u ON u.id = o.user_id WHERE $w", $p);
        $pager = new Paginator($total, 20, (int) ($r->query['page'] ?? 1));
        $orders = Database::all(
            "SELECT o.*, u.full_name, u.email FROM orders o JOIN users u ON u.id = o.user_id WHERE $w ORDER BY o.id DESC LIMIT {$pager->perPage} OFFSET {$pager->offset}",
            $p
        );
        return $this->view('admin/orders/index', ['title' => 'Đơn hàng', 'orders' => $orders, 'pager' => $pager, 'q' => $q, 'status' => $status, 'pay' => $pay], 'layouts/admin');
    }

    public function show(Request $r, string $id): Response
    {
        $o = Database::one('SELECT o.*, u.full_name, u.email, u.phone AS user_phone FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ?', [(int) $id]);
        if (!$o) {
            throw new HttpException(404);
        }
        $attempts = Database::all('SELECT * FROM payment_attempts WHERE order_id = ? ORDER BY id DESC', [(int) $id]);
        $events = [];
        if ($attempts) {
            [$in, $prm] = Database::inClause(array_column($attempts, 'id'));
            $events = Database::all("SELECT * FROM payment_events WHERE attempt_id IN ($in) ORDER BY id DESC LIMIT 100", $prm);
        }
        return $this->view('admin/orders/show', [
            'title' => 'Đơn ' . $o['order_code'],
            'o' => $o,
            'items' => OrderService::items((int) $id),
            'history' => OrderService::historyOf((int) $id),
            'attempts' => $attempts,
            'events' => $events,
            'next' => OrderStateMachine::STAFF_TRANSITIONS[$o['status']] ?? [],
        ], 'layouts/admin');
    }

    public function status(Request $r, string $id): Response
    {
        try {
            OrderService::staffTransition((int) $id, $r->str('to', '', 30), Auth::user(), $r->str('note', '', 300));
            Session::flash('success', 'Đã cập nhật trạng thái đơn.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/admin/orders/' . (int) $id);
    }

    public function reconcile(Request $r, string $id): Response
    {
        $a = Database::one('SELECT * FROM payment_attempts WHERE id = ?', [(int) $id]);
        if (!$a) {
            throw new HttpException(404);
        }
        $out = PaymentService::reconcileAttempt((int) $id, Auth::user());
        $labels = [
            'query_unsupported' => 'Cổng hiện tại không có API truy vấn (chế độ mock hoặc chưa cấu hình VNPAY).',
            'query_no_result' => 'Chưa có kết quả hợp lệ từ cổng (giao dịch chưa phát sinh hoặc cổng không phản hồi).',
        ];
        Session::flash('info', 'Đối soát: ' . ($labels[$out] ?? $out));
        return Response::redirect('/admin/orders/' . $a['order_id']);
    }

    public function resolve(Request $r, string $id): Response
    {
        try {
            Session::flash('success', PaymentService::resolveReview((int) $id, $r->str('action', '', 30), Auth::user(), $r->str('note', '', 300)));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/admin/orders/' . (int) $id);
    }

    public function payments(Request $r): Response
    {
        $where = ['1=1'];
        $p = [];
        $st = (string) ($r->query['status'] ?? '');
        if (in_array($st, ['created', 'pending', 'succeeded', 'failed', 'cancelled', 'expired'], true)) {
            $where[] = 'a.status = :st';
            $p['st'] = $st;
        }
        if (!empty($r->query['review'])) {
            $where[] = 'a.needs_review = 1';
        }
        $env = (string) ($r->query['env'] ?? '');
        if (in_array($env, ['mock', 'sandbox', 'production'], true)) {
            $where[] = 'a.environment = :env';
            $p['env'] = $env;
        }
        $w = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM payment_attempts a WHERE $w", $p);
        $pager = new Paginator($total, 25, (int) ($r->query['page'] ?? 1));
        $rows = Database::all("SELECT a.*, o.order_code, o.status AS order_status, o.payment_status FROM payment_attempts a JOIN orders o ON o.id = a.order_id WHERE $w ORDER BY a.id DESC LIMIT {$pager->perPage} OFFSET {$pager->offset}", $p);
        return $this->view('admin/orders/payments', ['title' => 'Giao dịch thanh toán', 'rows' => $rows, 'pager' => $pager], 'layouts/admin');
    }

    public function runExpire(Request $r): Response
    {
        $n = OrderService::expireOverdue();
        AuditLog::record('maintenance.expire', null, null, ['expired' => $n]);
        Session::flash('success', "Đã xử lý $n đơn quá hạn thanh toán.");
        return Response::redirect('/admin/payments');
    }
}
