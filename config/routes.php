<?php
/**
 * Bảng route. Quyền được gắn TRÊN TỪNG ROUTE (middleware perm:...).
 * Không dùng GET cho thao tác xóa/đổi trạng thái nghiệp vụ.
 * Ngoại lệ duy nhất: IPN VNPAY là GET server-to-server theo giao thức của VNPAY (có chữ ký HMAC).
 */
use App\Controllers as C;
use App\Controllers\Admin as A;
use App\Core\Router;

return function (Router $r): void {
    // ---- Công khai
    $r->get('/', [C\HomeController::class, 'index']);
    $r->get('/san-pham', [C\CatalogController::class, 'index']);
    $r->get('/tim-kiem', [C\CatalogController::class, 'search']);
    $r->get('/danh-muc/{slug:[a-z0-9-]+}', [C\CatalogController::class, 'category']);
    $r->get('/thuong-hieu', [C\CatalogController::class, 'brands']);
    $r->get('/thuong-hieu/{slug:[a-z0-9-]+}', [C\CatalogController::class, 'brand']);
    $r->get('/khuyen-mai', [C\CatalogController::class, 'deals']);
    $r->get('/san-pham/{slug:[a-z0-9-]+}', [C\ProductController::class, 'show']);
    $r->get('/api/search/suggest', [C\CatalogController::class, 'suggest']);
    $r->get('/bai-viet', [C\ArticleController::class, 'index']);
    $r->get('/bai-viet/{slug:[a-z0-9-]+}', [C\ArticleController::class, 'show']);
    $r->get('/lien-he', [C\ContactController::class, 'form']);
    $r->post('/lien-he', [C\ContactController::class, 'submit']);
    $r->post('/dang-ky-nhan-tin', [C\ContactController::class, 'newsletter']);
    $r->get('/chinh-sach/{slug:[a-z0-9-]+}', [C\PageController::class, 'policy']);

    // ---- Giỏ hàng (khách vãng lai dùng được)
    $r->get('/gio-hang', [C\CartController::class, 'index']);
    $r->get('/api/cart', [C\CartController::class, 'summary']);
    $r->post('/gio-hang/them', [C\CartController::class, 'add']);
    $r->post('/gio-hang/cap-nhat', [C\CartController::class, 'update']);
    $r->post('/gio-hang/xoa', [C\CartController::class, 'remove']);
    $r->post('/gio-hang/ma-giam-gia', [C\CartController::class, 'coupon']);

    // ---- Tài khoản
    $r->get('/dang-nhap', [C\AuthController::class, 'loginForm'], ['guest']);
    $r->post('/dang-nhap', [C\AuthController::class, 'login'], ['guest']);
    $r->get('/dang-ky', [C\AuthController::class, 'registerForm'], ['guest']);
    $r->post('/dang-ky', [C\AuthController::class, 'register'], ['guest']);
    $r->post('/dang-xuat', [C\AuthController::class, 'logout']);
    $r->get('/quen-mat-khau', [C\AuthController::class, 'forgotForm'], ['guest']);
    $r->post('/quen-mat-khau', [C\AuthController::class, 'forgot'], ['guest']);
    $r->get('/dat-lai-mat-khau', [C\AuthController::class, 'resetForm']);
    $r->post('/dat-lai-mat-khau', [C\AuthController::class, 'reset']);
    $r->get('/tai-khoan', [C\AccountController::class, 'profile'], ['auth']);
    $r->post('/tai-khoan', [C\AccountController::class, 'updateProfile'], ['auth']);
    $r->post('/tai-khoan/mat-khau', [C\AccountController::class, 'changePassword'], ['auth']);

    // ---- Đặt hàng & đơn của khách (chỉ thấy đơn của chính mình)
    $r->get('/thanh-toan', [C\CheckoutController::class, 'form'], ['auth']);
    $r->post('/thanh-toan', [C\CheckoutController::class, 'place'], ['auth']);
    $r->get('/don-hang', [C\OrderController::class, 'index'], ['auth']);
    $r->get('/don-hang/{code:[A-Z0-9]+}', [C\OrderController::class, 'show'], ['auth']);
    $r->post('/don-hang/{code:[A-Z0-9]+}/huy', [C\OrderController::class, 'cancel'], ['auth']);
    $r->post('/don-hang/{code:[A-Z0-9]+}/thanh-toan', [C\OrderController::class, 'pay'], ['auth']);

    // ---- Thanh toán
    $r->get('/payment/mock/{txn:[A-Z0-9]+}', [C\PaymentController::class, 'mockPage'], ['auth']);
    $r->post('/payment/mock/{txn:[A-Z0-9]+}', [C\PaymentController::class, 'mockSimulate'], ['auth']);
    $r->get('/payment/return/{gateway:[a-z]+}', [C\PaymentController::class, 'returnUrl']);
    $r->get('/payment/ipn/vnpay', [C\PaymentController::class, 'vnpayIpn'], ['nocsrf']);

    // ---- AI tư vấn
    $r->post('/api/chat', [C\ChatController::class, 'message']);
    $r->post('/api/chat/reset', [C\ChatController::class, 'reset']);

    // ---- Quản trị: mỗi route tự khai báo quyền
    $r->group('/admin', [], function (Router $r) {
        $r->get('', [A\DashboardController::class, 'index'], ['perm:admin.access']);

        $r->get('/products', [A\ProductController::class, 'index'], ['perm:catalog.manage']);
        $r->get('/products/create', [A\ProductController::class, 'create'], ['perm:catalog.manage']);
        $r->post('/products', [A\ProductController::class, 'store'], ['perm:catalog.manage']);
        $r->get('/products/{id:\d+}', [A\ProductController::class, 'edit'], ['perm:catalog.manage']);
        $r->post('/products/{id:\d+}', [A\ProductController::class, 'update'], ['perm:catalog.manage']);
        $r->post('/products/{id:\d+}/delete', [A\ProductController::class, 'destroy'], ['perm:catalog.manage']);
        $r->post('/products/{id:\d+}/skus', [A\ProductController::class, 'saveSku'], ['perm:catalog.manage']);
        $r->post('/skus/{id:\d+}/delete', [A\ProductController::class, 'deleteSku'], ['perm:catalog.manage']);
        $r->post('/products/{id:\d+}/images', [A\ProductController::class, 'uploadImage'], ['perm:catalog.manage']);
        $r->post('/images/{id:\d+}/primary', [A\ProductController::class, 'primaryImage'], ['perm:catalog.manage']);
        $r->post('/images/{id:\d+}/delete', [A\ProductController::class, 'deleteImage'], ['perm:catalog.manage']);
        $r->post('/products/{id:\d+}/model', [A\ProductController::class, 'saveModel'], ['perm:catalog.manage']);
        $r->post('/products/{id:\d+}/model/delete', [A\ProductController::class, 'deleteModel'], ['perm:catalog.manage']);
        $r->get('/showcase', [A\ProductController::class, 'showcase'], ['perm:catalog.manage']);
        $r->post('/showcase', [A\ProductController::class, 'saveShowcase'], ['perm:catalog.manage']);

        // CRUD dùng chung: categories, brands (catalog.manage); banners, articles, coupons (content.manage)
        $r->get('/r/{res:[a-z]+}', [A\ResourceController::class, 'index'], ['perm:admin.access']);
        $r->get('/r/{res:[a-z]+}/create', [A\ResourceController::class, 'create'], ['perm:admin.access']);
        $r->post('/r/{res:[a-z]+}', [A\ResourceController::class, 'store'], ['perm:admin.access']);
        $r->get('/r/{res:[a-z]+}/{id:\d+}', [A\ResourceController::class, 'edit'], ['perm:admin.access']);
        $r->post('/r/{res:[a-z]+}/{id:\d+}', [A\ResourceController::class, 'update'], ['perm:admin.access']);
        $r->post('/r/{res:[a-z]+}/{id:\d+}/delete', [A\ResourceController::class, 'destroy'], ['perm:admin.access']);

        $r->get('/orders', [A\OrderController::class, 'index'], ['perm:orders.manage']);
        $r->get('/orders/{id:\d+}', [A\OrderController::class, 'show'], ['perm:orders.manage']);
        $r->post('/orders/{id:\d+}/status', [A\OrderController::class, 'status'], ['perm:orders.manage']);
        $r->post('/orders/{id:\d+}/resolve', [A\OrderController::class, 'resolve'], ['perm:payments.reconcile']);
        $r->post('/payments/{id:\d+}/reconcile', [A\OrderController::class, 'reconcile'], ['perm:payments.reconcile']);
        $r->get('/payments', [A\OrderController::class, 'payments'], ['perm:payments.view']);
        $r->post('/maintenance/expire', [A\OrderController::class, 'runExpire'], ['perm:payments.reconcile']);

        $r->get('/contacts', [A\ContactController::class, 'index'], ['perm:contacts.manage']);
        $r->post('/contacts/{id:\d+}', [A\ContactController::class, 'update'], ['perm:contacts.manage']);

        $r->get('/users', [A\UserController::class, 'index'], ['perm:users.manage']);
        $r->post('/users', [A\UserController::class, 'store'], ['perm:users.manage']);
        $r->post('/users/{id:\d+}', [A\UserController::class, 'update'], ['perm:users.manage']);

        $r->get('/logs', [A\LogController::class, 'index'], ['perm:logs.view']);
        $r->get('/reports', [A\ReportController::class, 'index'], ['perm:reports.view']);
    });
};
