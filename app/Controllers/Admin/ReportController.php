<?php
namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Thống kê (Khải). ĐỊNH NGHĨA DOANH THU:
 *  - "Doanh thu ghi nhận" = tổng grand_total của đơn ở trạng thái HOÀN TẤT (completed), tính theo ngày hoàn tất.
 *  - "Đã thu tiền online" = đơn online payment_status = paid và chưa hủy, theo ngày thanh toán (chưa giao xong vẫn tính).
 *  - Mặc định LOẠI dữ liệu thử nghiệm (is_test = 1: đơn ở môi trường dev, thanh toán mock/sandbox, đơn demo).
 *  - Không tính đơn đã hủy/hết hạn; tiền hoàn trả không tính.
 */
final class ReportController extends Controller
{
    public function index(Request $r): Response
    {
        $from = $this->date($r->query['from'] ?? null, date('Y-m-d', strtotime('-29 days')));
        $to = $this->date($r->query['to'] ?? null, date('Y-m-d'));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $includeTest = !empty($r->query['include_test']);
        $testSql = $includeTest ? '' : ' AND is_test = 0';
        $p = ['f' => $from . ' 00:00:00', 't' => $to . ' 23:59:59'];

        $daily = Database::all(
            "SELECT DATE(completed_at) AS d, COUNT(*) AS orders, SUM(grand_total) AS revenue
             FROM orders WHERE status = 'completed' AND completed_at BETWEEN :f AND :t $testSql
             GROUP BY DATE(completed_at) ORDER BY d",
            $p
        );
        $summary = Database::one(
            "SELECT COUNT(*) AS orders, COALESCE(SUM(grand_total),0) AS revenue, COALESCE(SUM(discount_total),0) AS discounts,
                    COALESCE(SUM(shipping_fee),0) AS shipping
             FROM orders WHERE status = 'completed' AND completed_at BETWEEN :f AND :t $testSql",
            $p
        );
        $paidOnline = (int) Database::value(
            "SELECT COALESCE(SUM(grand_total),0) FROM orders WHERE payment_method = 'online' AND payment_status = 'paid'
             AND status NOT IN ('cancelled','expired') AND paid_at BETWEEN :f AND :t $testSql",
            $p
        );
        $statusCounts = Database::all("SELECT status, COUNT(*) AS n FROM orders WHERE created_at BETWEEN :f AND :t $testSql GROUP BY status", $p);
        $top = Database::all(
            "SELECT i.product_name, SUM(i.quantity) AS qty, SUM(i.line_total) AS total
             FROM order_items i JOIN orders o ON o.id = i.order_id
             WHERE o.status = 'completed' AND o.completed_at BETWEEN :f AND :t" . str_replace('is_test', 'o.is_test', $testSql) . "
             GROUP BY i.product_name ORDER BY qty DESC LIMIT 10",
            $p
        );
        $max = max(1, ...array_map(fn ($d) => (int) $d['revenue'], $daily ?: [['revenue' => 1]]));
        return $this->view('admin/reports', compact('from', 'to', 'includeTest', 'daily', 'summary', 'paidOnline', 'statusCounts', 'top', 'max') + ['title' => 'Thống kê'], 'layouts/admin');
    }

    private function date(mixed $v, string $default): string
    {
        return (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v)) ? $v : $default;
    }
}
