<?php
namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\CartService;
use App\Services\CouponService;

/** Giỏ hàng (Huyền). Hỗ trợ cả form thường và AJAX (JSON). */
final class CartController extends Controller
{
    public function index(Request $r): Response
    {
        return $this->view('cart/index', ['title' => 'Giỏ hàng', 'cart' => CartService::summary()]);
    }

    public function summary(Request $r): Response
    {
        $s = CartService::summary();
        return $this->ok(['count' => $s['count'], 'total' => money($s['total'])]);
    }

    private function respond(Request $r, string $message, string $fallback = '/gio-hang'): Response
    {
        if ($r->wantsJson()) {
            $s = CartService::summary();
            return $this->ok(['message' => $message, 'count' => $s['count'], 'subtotal' => money($s['subtotal']), 'total' => money($s['total'])]);
        }
        Session::flash('success', $message);
        return Response::redirect($fallback);
    }

    private function error(Request $r, ValidationException $e): Response
    {
        if ($r->wantsJson()) {
            return $this->fail($e->getMessage(), 422, ['count' => CartService::count()]);
        }
        Session::flash('error', $e->getMessage());
        return $this->back($r, '/gio-hang');
    }

    public function add(Request $r): Response
    {
        try {
            CartService::add($r->int('sku_id'), max(1, $r->int('quantity', 1)));
            return $this->respond($r, 'Đã thêm vào giỏ hàng.', $r->str('redirect') === 'checkout' ? '/thanh-toan' : '/gio-hang');
        } catch (ValidationException $e) {
            return $this->error($r, $e);
        }
    }

    public function update(Request $r): Response
    {
        try {
            CartService::update($r->int('sku_id'), $r->int('quantity'));
            return $this->respond($r, 'Đã cập nhật giỏ hàng.');
        } catch (ValidationException $e) {
            return $this->error($r, $e);
        }
    }

    public function remove(Request $r): Response
    {
        CartService::remove($r->int('sku_id'));
        return $this->respond($r, 'Đã xóa sản phẩm khỏi giỏ.');
    }

    public function coupon(Request $r): Response
    {
        $code = strtoupper($r->str('coupon_code', '', 40));
        if ($r->str('action') === 'remove' || $code === '') {
            CartService::setCoupon(null);
            return $this->respond($r, 'Đã bỏ mã giảm giá.');
        }
        try {
            $s = CartService::summary();
            CouponService::evaluate($code, $s['subtotal']);
            CartService::setCoupon($code);
            return $this->respond($r, 'Đã áp dụng mã ' . $code . '.');
        } catch (ValidationException $e) {
            return $this->error($r, $e);
        }
    }
}
