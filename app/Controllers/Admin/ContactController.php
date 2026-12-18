<?php
namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuditLog;

final class ContactController extends Controller
{
    public function index(Request $r): Response
    {
        $st = (string) ($r->query['status'] ?? '');
        $where = in_array($st, ['new', 'processing', 'resolved'], true) ? 'WHERE c.status = ?' : '';
        $params = $where ? [$st] : [];
        $total = (int) Database::value("SELECT COUNT(*) FROM contacts c $where", $params);
        $pager = new Paginator($total, 20, (int) ($r->query['page'] ?? 1));
        $rows = Database::all("SELECT c.*, u.full_name AS staff FROM contacts c LEFT JOIN users u ON u.id = c.handled_by $where ORDER BY c.id DESC LIMIT {$pager->perPage} OFFSET {$pager->offset}", $params);
        return $this->view('admin/contacts', ['title' => 'Liên hệ', 'rows' => $rows, 'pager' => $pager, 'status' => $st], 'layouts/admin');
    }

    public function update(Request $r, string $id): Response
    {
        $st = $r->str('status');
        if (!in_array($st, ['new', 'processing', 'resolved'], true)) {
            Session::flash('error', 'Trạng thái không hợp lệ.');
            return Response::redirect('/admin/contacts');
        }
        Database::update('contacts', ['status' => $st, 'staff_note' => $r->str('staff_note', '', 500) ?: null, 'handled_by' => Auth::id()], 'id = :id', ['id' => (int) $id]);
        AuditLog::record('contact.update', 'contact', (int) $id, ['status' => $st]);
        Session::flash('success', 'Đã cập nhật liên hệ.');
        return Response::redirect('/admin/contacts');
    }
}
