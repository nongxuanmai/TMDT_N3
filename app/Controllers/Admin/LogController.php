<?php
namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;

final class LogController extends Controller
{
    public function index(Request $r): Response
    {
        $action = preg_replace('/[^a-z_.]/', '', (string) ($r->query['action'] ?? ''));
        $where = $action !== '' ? 'WHERE l.action LIKE ?' : '';
        $params = $action !== '' ? [$action . '%'] : [];
        $total = (int) Database::value("SELECT COUNT(*) FROM admin_logs l $where", $params);
        $pager = new Paginator($total, 40, (int) ($r->query['page'] ?? 1));
        $rows = Database::all("SELECT l.*, u.email FROM admin_logs l LEFT JOIN users u ON u.id = l.user_id $where ORDER BY l.id DESC LIMIT {$pager->perPage} OFFSET {$pager->offset}", $params);
        return $this->view('admin/logs', ['title' => 'Nhật ký thao tác', 'rows' => $rows, 'pager' => $pager, 'action' => $action], 'layouts/admin');
    }
}
