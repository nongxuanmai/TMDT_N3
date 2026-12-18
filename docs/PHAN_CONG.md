# Phân công 5 thành viên

Mỗi người sở hữu một nhóm module, **tự kiểm tra phần của mình** (chạy các nhóm test tương ứng trong `tests/run.php`), viết tài liệu và phối hợp ghép phần qua các "điểm nối" ghi bên dưới.

## An: khung, tài khoản, quyền, hàm dùng chung
- `app/Core/*` (App, Router, Request/Response, Database, Session, Csrf, Auth, RateLimiter, Logger, Mailer, View, Kernel), `app/helpers.php`, `app/Middleware/*`
- `app/Services/AuthService.php`, `AuditLog.php`; `config/app.php`, `config/permissions.php`, `config/routes.php`
- Controllers: `AuthController`, `AccountController`, `Admin/UserController`, `Admin/LogController`
- Script: `bin/install.php`, `bin/create_admin.php`
- **Điểm nối:** quy ước middleware `perm:<quyền>`; `Auth::can()`; `csrf_field()`; `e()`, `url()`, `asset()`
- **Test:** nhóm "Tài khoản & phân quyền", các test HTTP về CSRF, phân quyền, tài khoản bị khóa

## Khánh: catalog, SKU, tìm kiếm, tồn kho, dữ liệu 3D
- `app/Services/CatalogService.php`, `InventoryService.php`, `UploadService.php`, `GlbValidator.php`
- Controllers: `CatalogController`, `ProductController`, `Admin/ProductController`, `Admin/ResourceController` (danh mục, thương hiệu)
- `database/schema.sql` (phần catalog), `database/seed.php`, `tools/make_models.py`, `tools/make_images.py`
- **Điểm nối:** `CatalogService::search()` trả các thẻ sản phẩm dùng chung; `InventoryService` được OrderService và PaymentService gọi bên trong transaction
- **Test:** đặt hàng đồng thời, upload ảnh/GLB, test HTTP upload GLB

## Mai: giao diện, trải nghiệm 3D, trang chủ, nội dung
- `public/assets/css/app.css`, `public/assets/js/app.js`, `chat.js` (giao diện)
- `frontend/src/viewer3d.js`, `frontend/build.mjs` (Three.js khóa phiên bản)
- `app/Views/**` (layout, header, footer, trang chủ, sản phẩm, giỏ), `HomeController`, `ArticleController`, `PageController`, `ContactController`
- **Điểm nối:** partial `partials/viewer.php` (data-model, data-mode, data-yaw...), `partials/product_card.php`
- **Test:** kiểm thử trình duyệt (vuốt mobile, kéo xoay, fallback poster, reduced motion), chụp màn hình desktop/mobile

## Huyền: giỏ, checkout, adapter thanh toán
- `app/Services/CartService.php`, `CouponService.php`, `OrderService::place()`
- `app/Payment/*` (interface, Mock, VNPAY, Factory, PaymentService::start/handleCallback)
- Controllers: `CartController`, `CheckoutController`, `PaymentController`; view `payment/*`, `checkout/*`
- **Điểm nối:** `PaymentGatewayInterface` (thêm MoMo bằng cách viết adapter mới); `GatewayResult`
- **Test:** nhóm "Giỏ hàng…", "Thanh toán" (mock, chữ ký, số tiền, VNPAY ký/xác thực), luồng mua hàng HTTP

## Khải: xử lý đơn, đối soát, dashboard, điều phối kiểm thử
- `OrderStateMachine`, `OrderService` (chuyển trạng thái, hủy, hết hạn, lazyMaintenance), `PaymentService::reconcile*/resolveReview`
- Controllers: `OrderController` (khách), `Admin/OrderController`, `Admin/DashboardController`, `Admin/ReportController`, `Admin/ContactController`
- `bin/cron.php`, `bin/cron.bat`; `tests/run.php`, `docs/BAO_CAO_KIEM_THU.md`
- AI tư vấn (`app/AI/*`, `ChatController`) do Khải phối hợp với An tích hợp
- **Điểm nối:** định nghĩa doanh thu trong ReportController; các outcome của PaymentService
- **Test:** hết hạn, tiền về muộn, thanh toán trùng, hoàn tiền; chạy toàn bộ bộ test trước mỗi lần ghép

## Quy trình ghép phần
1. Mỗi người làm trên nhánh riêng và chạy `php tests/run.php` trước khi gửi phần ghép.
2. Thay đổi lược đồ CSDL thì cập nhật `schema.sql` cùng `docs/CSDL.md`, rồi báo cả nhóm chạy `install.php --fresh`.
3. Không ai sửa file của người khác mà không trao đổi. Các điểm nối ở trên là "hợp đồng" chung giữa các module.
