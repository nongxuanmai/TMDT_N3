<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class ContactController extends Controller
{
    public function form(Request $r): Response
    {
        return $this->view('pages/contact', ['title' => 'Liên hệ', 'user' => Auth::user()]);
    }

    public function submit(Request $r): Response
    {
        $d = [
            'name' => $r->str('name', '', 120),
            'email' => mb_strtolower($r->str('email', '', 190)),
            'phone' => preg_replace('/[\s.-]/', '', $r->str('phone', '', 20)),
            'subject' => $r->str('subject', '', 200),
            'message' => $r->str('message', '', 3000),
        ];
        $err = [];
        if (mb_strlen($d['name']) < 2) {
            $err['name'] = 'Vui lòng nhập họ tên.';
        }
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $err['email'] = 'Email không hợp lệ.';
        }
        if ($d['phone'] !== '' && !preg_match('/^(0|\+84)[0-9]{9,10}$/', $d['phone'])) {
            $err['phone'] = 'Số điện thoại không hợp lệ.';
        }
        if (mb_strlen($d['subject']) < 3) {
            $err['subject'] = 'Vui lòng nhập chủ đề.';
        }
        if (mb_strlen($d['message']) < 10) {
            $err['message'] = 'Nội dung tối thiểu 10 ký tự.';
        }
        if ($err) {
            return $this->failBack($r, new \App\Core\ValidationException('Vui lòng kiểm tra lại thông tin.', $err), '/lien-he');
        }
        if (!RateLimiter::hit('contact', $r->ip(), 5, 3600)) {
            Session::flash('error', 'Bạn đã gửi quá nhiều liên hệ, vui lòng thử lại sau.');
            return Response::redirect('/lien-he');
        }
        $d['phone'] = $d['phone'] ?: null;
        Database::insert('contacts', $d + ['user_id' => Auth::id()]);
        Session::flash('success', 'Cảm ơn bạn! Yêu cầu đã được ghi nhận, nhân viên sẽ phản hồi qua email/điện thoại.');
        return Response::redirect('/lien-he');
    }

    /** Đăng ký nhận tin ở footer. Không tiết lộ email đã tồn tại hay chưa. */
    public function newsletter(Request $r): Response
    {
        $email = mb_strtolower($r->str('email', '', 190));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Email đăng ký nhận tin không hợp lệ.');
            return $this->back($r, '/');
        }
        if (!RateLimiter::hit('newsletter', $r->ip(), 5, 3600)) {
            Session::flash('error', 'Bạn thao tác quá nhiều lần, vui lòng thử lại sau.');
            return $this->back($r, '/');
        }
        try {
            Database::query('INSERT IGNORE INTO newsletter_subscribers (email) VALUES (?)', [$email]);
        } catch (\PDOException) {
            Session::flash('error', 'Chức năng nhận tin chưa sẵn sàng (CSDL chưa nâng cấp: chạy lại bin/install.php).');
            return $this->back($r, '/');
        }
        Session::flash('success', 'Cảm ơn bạn đã đăng ký nhận tin từ ' . config('brand.name') . '.');
        return $this->back($r, '/');
    }
}
