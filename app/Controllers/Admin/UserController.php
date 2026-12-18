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
use App\Services\AuthService;

/** Quản lý tài khoản & vai trò - chỉ admin (users.manage). Nhân viên không thể tự nâng quyền. */
final class UserController extends Controller
{
    public function index(Request $r): Response
    {
        $where = ['1=1'];
        $p = [];
        $q = trim((string) ($r->query['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(email LIKE :q OR full_name LIKE :q2 OR phone LIKE :q3)';
            $p += ['q' => "%$q%", 'q2' => "%$q%", 'q3' => "%$q%"];
        }
        $role = (string) ($r->query['role'] ?? '');
        if (array_key_exists($role, config('permissions.roles'))) {
            $where[] = 'role = :role';
            $p['role'] = $role;
        }
        $w = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM users WHERE $w", $p);
        $pager = new Paginator($total, 25, (int) ($r->query['page'] ?? 1));
        $rows = Database::all("SELECT id, email, full_name, phone, role, status, last_login_at, created_at FROM users WHERE $w ORDER BY id DESC LIMIT {$pager->perPage} OFFSET {$pager->offset}", $p);
        return $this->view('admin/users', ['title' => 'Tài khoản', 'rows' => $rows, 'pager' => $pager, 'q' => $q, 'role' => $role, 'roles' => config('permissions.roles')], 'layouts/admin');
    }

    public function store(Request $r): Response
    {
        $role = $r->str('role');
        if (!array_key_exists($role, config('permissions.roles'))) {
            Session::flash('error', 'Vai trò không hợp lệ.');
            return Response::redirect('/admin/users');
        }
        try {
            $u = AuthService::register($r->post);
            Database::update('users', ['role' => $role], 'id = :id', ['id' => (int) $u['id']]);
            AuditLog::record('user.create', 'user', (int) $u['id'], ['role' => $role, 'email' => $u['email']]);
            Session::flash('success', 'Đã tạo tài khoản ' . $u['email'] . '.');
        } catch (\App\Core\ValidationException $e) {
            Session::flash('error', $e->getMessage() . ' ' . implode(' ', $e->errors));
        }
        return Response::redirect('/admin/users');
    }

    public function update(Request $r, string $id): Response
    {
        $id = (int) $id;
        $target = Database::one('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$target) {
            Session::flash('error', 'Không tìm thấy tài khoản.');
            return Response::redirect('/admin/users');
        }
        $role = $r->str('role', $target['role']);
        $status = $r->str('status', $target['status']);
        if (!array_key_exists($role, config('permissions.roles')) || !in_array($status, ['active', 'locked'], true)) {
            Session::flash('error', 'Dữ liệu không hợp lệ.');
            return Response::redirect('/admin/users');
        }
        if ($id === (int) Auth::id() && ($role !== 'admin' || $status !== 'active')) {
            Session::flash('error', 'Bạn không thể tự hạ quyền hoặc tự khóa tài khoản đang dùng.');
            return Response::redirect('/admin/users');
        }
        if ($target['role'] === 'admin' && $role !== 'admin'
            && (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'") <= 1) {
            Session::flash('error', 'Hệ thống cần ít nhất 1 quản trị viên đang hoạt động.');
            return Response::redirect('/admin/users');
        }
        $changed = $role !== $target['role'] || $status !== $target['status'];
        if ($changed) {
            // tăng auth_version => phiên cũ của người đó mất hiệu lực, phải đăng nhập lại với quyền mới
            Database::query('UPDATE users SET role = ?, status = ?, auth_version = auth_version + 1 WHERE id = ?', [$role, $status, $id]);
            AuditLog::record('user.update', 'user', $id, ['role' => [$target['role'], $role], 'status' => [$target['status'], $status]]);
        }
        Session::flash('success', 'Đã cập nhật tài khoản.');
        return Response::redirect('/admin/users');
    }
}
