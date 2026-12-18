# Ma trận phân quyền

Định nghĩa ở `config/permissions.php`. Mỗi route quản trị khai báo `perm:<quyền>` trong `config/routes.php`, và `PermissionMiddleware` kiểm tra quyền ở **server** cho từng request. Menu chỉ ẩn hoặc hiện cho tiện, không thay thế bước kiểm tra này.

| Quyền | Customer | Catalog staff | Order staff | Admin |
|---|:-:|:-:|:-:|:-:|
| Mua hàng, xem đơn **của mình** | ✓ | ✓ | ✓ | ✓ |
| `admin.access` vào khu quản trị (dashboard theo quyền) | | ✓ | ✓ | ✓ |
| `catalog.manage` sản phẩm, SKU, ảnh, mô hình 3D, danh mục, thương hiệu | | ✓ | | ✓ |
| `content.manage` banner, bài viết, mã giảm giá | | ✓ | | ✓ |
| `orders.manage` xử lý đơn | | | ✓ | ✓ |
| `payments.view` xem các lần thanh toán | | | ✓ | ✓ |
| `payments.reconcile` đối soát, xử lý tiền về muộn, hoàn tiền | | | ✓ | ✓ |
| `contacts.manage` liên hệ | | | ✓ | ✓ |
| `reports.view` thống kê doanh thu | | | | ✓ |
| `users.manage` tài khoản và vai trò | | | | ✓ |
| `logs.view` nhật ký thao tác | | | | ✓ |

## Các quy tắc đi kèm

- **Đăng ký công khai** luôn tạo vai trò `customer`. Trường `role` gửi kèm form bị bỏ qua (có test).
- **Không ai tự nâng quyền:** chỉ người có `users.manage` mới đổi được vai trò. Admin cũng không thể tự hạ quyền hoặc tự khóa chính mình, và hệ thống luôn giữ ít nhất 1 admin hoạt động.
- **Đổi vai trò, khóa tài khoản hoặc đổi mật khẩu** sẽ tăng `users.auth_version`. Mọi phiên đăng nhập cũ của người đó mất hiệu lực ngay ở request kế tiếp, vì `Auth::user()` đọc lại người dùng từ CSDL mỗi request.
- **Khách chỉ truy cập dữ liệu của mình:** đơn hàng được truy vấn theo `(order_code, user_id hiện tại)`. Đơn của người khác trả 404, không tiết lộ đơn có tồn tại hay không.
- **Thao tác thay đổi dữ liệu** đều dùng POST kèm CSRF token. Không có GET nào xóa dữ liệu hay đổi trạng thái nghiệp vụ (ngoại lệ là IPN của VNPAY, vốn là GET server-to-server có chữ ký HMAC theo giao thức của VNPAY).
- **Nút đăng xuất** có ở menu tài khoản (header), trong ngăn kéo mobile, trang tài khoản và thanh trên cùng của khu quản trị.
