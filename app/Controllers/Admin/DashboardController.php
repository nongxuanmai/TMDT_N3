<?php
namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/** Dashboard (Khải). Thẻ số liệu hiển thị theo quyền của từng vai trò. */
final class DashboardController extends Controller
{
    public function index(Request $r): Response
    {
        $d = ['title' => 'Tổng quan'];
        if (can('orders.manage')) {
            $d['ordersToday'] = (int) Database::value('SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()');
            $d['pendingOrders'] = (int) Database::value("SELECT COUNT(*) FROM orders WHERE status IN ('pending','confirmed')");
            $d['awaitingPayment'] = (int) Database::value("SELECT COUNT(*) FROM orders WHERE status = 'awaiting_payment'");
            $d['needsReview'] = (int) Database::value("SELECT COUNT(*) FROM orders WHERE payment_status IN ('needs_review','refund_pending')")
                + (int) Database::value('SELECT COUNT(*) FROM payment_attempts WHERE needs_review = 1');
            $d['recentOrders'] = Database::all('SELECT o.*, u.full_name FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 8');
            $d['newContacts'] = (int) Database::value("SELECT COUNT(*) FROM contacts WHERE status = 'new'");
        }
        if (can('reports.view')) {
            $d['revenue30'] = (int) Database::value("SELECT COALESCE(SUM(grand_total),0) FROM orders WHERE status = 'completed' AND is_test = 0 AND completed_at >= NOW() - INTERVAL 30 DAY");
            $d['revenue30Test'] = (int) Database::value("SELECT COALESCE(SUM(grand_total),0) FROM orders WHERE status = 'completed' AND is_test = 1 AND completed_at >= NOW() - INTERVAL 30 DAY");
        }
        if (can('catalog.manage')) {
            $d['lowStock'] = Database::all(
                "SELECT s.id, s.sku_code, s.variant_name, p.id AS product_id, p.name, s.stock_on_hand, s.stock_reserved
                 FROM product_skus s JOIN products p ON p.id = s.product_id
                 WHERE s.status = 'active' AND p.status = 'active' AND s.stock_on_hand - s.stock_reserved <= 5
                 ORDER BY s.stock_on_hand - s.stock_reserved LIMIT 10"
            );
            $d['productCount'] = (int) Database::value("SELECT COUNT(*) FROM products WHERE status = 'active'");
            $d['modelCount'] = (int) Database::value('SELECT COUNT(*) FROM product_models WHERE is_enabled = 1');
        }
        return $this->view('admin/dashboard', $d, 'layouts/admin');
    }
}
