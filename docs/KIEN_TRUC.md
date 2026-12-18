# Kiến trúc & quy tắc nghiệp vụ

## Luồng request

```
Trình duyệt ─► public/.htaccess ─► public/index.php ─► App::boot (.env, config)
          ─► Kernel: Session ─► Router (middleware: csrf, auth, guest, perm:<quyền>)
          ─► Controller ─► Service (nghiệp vụ, transaction) ─► Database (PDO prepared)
          ─► View (PHP template, escape e()) ─► Response
```

- **Base path** được nhận tự động từ `SCRIPT_NAME`, nên `url()` và `asset()` luôn có tiền tố `/beautyshop/public`. Ở phía JS, base path đọc từ `<body data-base>`. Vì vậy CSS, ảnh, AJAX và callback đều đúng khi chạy trong thư mục con.
- **Lỗi:** HttpException 403/404/405/419/429 được hiển thị bằng trang lỗi, lỗi không lường trước trả 500 kèm thông báo chung (production không hiện stack trace, chi tiết chỉ ghi vào `storage/logs`). Lỗi CSRF có mã nội bộ 419 nhưng gửi HTTP 403, vì Apache/mod_php đổi mã 419 (không chuẩn) thành 500.

## Phân lớp

| Lớp | Vị trí | Trách nhiệm |
|---|---|---|
| Controller | `app/Controllers` | Đọc input, gọi service, chọn view hoặc JSON. Không chứa SQL nghiệp vụ phức tạp |
| Service | `app/Services`, `app/Payment`, `app/AI` | Quy tắc nghiệp vụ, transaction, khóa dòng |
| Truy cập dữ liệu | `App\Core\Database` + truy vấn trong service | PDO prepared statements, whitelist cột sắp xếp |
| Middleware | `app/Middleware` | Đăng nhập, quyền theo route, CSRF |
| View | `app/Views` | Template, `e()` escape theo ngữ cảnh HTML, `json_attr()` cho dữ liệu nhúng JS |

## Trạng thái đơn hàng (tách riêng với trạng thái thanh toán)

```
              (cổng xác nhận thành công)
awaiting_payment ───────────────────────► pending ─► confirmed ─► shipping ─► completed
      │  │                                   │            │           │
      │  └─(hết hạn giữ hàng)─► expired      └──► cancelled ◄─────────┘ (giao thất bại)
      └──(khách/nhân viên hủy)─► cancelled
```

- `payment_status`: unpaid · pending · paid · failed · refund_pending · refunded · needs_review
- `payment_attempts`: mỗi lần bấm thanh toán là một bản ghi, có `txn_ref` riêng (vd `LB261127ABCDET2`). Một đơn có thể có nhiều lần thử.
- Khách chỉ được tự hủy khi đơn ở `awaiting_payment` hoặc `pending`. Nhân viên chuyển trạng thái theo `OrderStateMachine::STAFF_TRANSITIONS`.

## Chính sách tồn kho (`InventoryService`)

| Sự kiện | COD | Online |
|---|---|---|
| Đặt hàng | **Trừ** `stock_on_hand` ngay | **Giữ**: `stock_reserved += qty`, hạn `PAYMENT_TIMEOUT_MIN` (15 phút) |
| Cổng xác nhận thành công | – | **Trừ**: `on_hand -= qty`, `reserved -= qty` |
| Thanh toán thất bại hoặc khách hủy trên cổng | – | Vẫn giữ hàng tới hạn, khách được **thanh toán lại** |
| Hết hạn (quá hạn + `PAYMENT_EXPIRE_GRACE_MIN`) | – | **Giải phóng** `reserved -= qty`, đơn chuyển `expired` |
| Hủy đơn | **Hoàn kho** `on_hand += qty` | Giải phóng nếu còn giữ, hoàn kho nếu đã trừ |

- Khả dụng = `stock_on_hand − stock_reserved`.
- Mọi thao tác chạy trong transaction: khóa SKU bằng `SELECT … FOR UPDATE` theo thứ tự id tăng dần (tránh deadlock), sau đó cập nhật có điều kiện `WHERE stock_on_hand - stock_reserved >= qty`.
- Cột `orders.stock_state` (`reserved`/`committed`/`released`) cùng `UPDATE … WHERE stock_state = ?` đảm bảo mỗi lần trừ, hoàn hay giải phóng chỉ xảy ra **đúng một lần**, kể cả khi callback lặp lại hoặc hai tiến trình chạy song song.
- Tác vụ dọn giữ hàng hết hạn: `bin/cron.php` (Task Scheduler) và `OrderService::lazyMaintenance()` (tự chạy tối đa 1 lần/phút từ request web, dự phòng khi chưa cài cron). Trước khi cho đơn hết hạn, hệ thống gọi đối soát querydr cho các lần thanh toán VNPAY còn pending.

## Chống tạo đơn lặp

1. Mỗi lần mở trang checkout, server sinh một `checkout_token` (lưu trong session, tối đa 5 token).
2. Bảng orders có `UNIQUE (user_id, checkout_token)`. Bên trong transaction, server kiểm tra lại bằng locking read sau khi đã khóa SKU.
3. Request gửi lặp hoặc song song sẽ nhận lại đơn đã tạo; JS phía trình duyệt cũng khóa nút "Đặt hàng" sau lần bấm đầu.

## Tiền tệ

Mọi số tiền là **số nguyên VND** (`INT UNSIGNED`), không dùng float. Khi gửi sang VNPAY, `vnp_Amount = số tiền × 100` theo tài liệu. Khi nhận về, server kiểm tra giá trị chia hết cho 100 rồi so sánh với số tiền của lần thanh toán.

## Thanh toán: xem [THANH_TOAN.md](THANH_TOAN.md) · AI: xem [AI.md](AI.md) · 3D: xem [BLENDER_3D.md](BLENDER_3D.md)

## Bảng bổ sung ngoài danh sách đề bài

| Bảng | Lý do |
|---|---|
| `password_resets` | Token quên mật khẩu (chỉ lưu SHA-256, dùng 1 lần, hạn 60 phút) |
| `rate_limits` | Giới hạn tần suất đăng nhập, chat AI, tạo thanh toán, quên mật khẩu, liên hệ, đăng ký |
| `product_attributes` | Thuộc tính lọc (loại da, vấn đề da, không chứa, hoạt chất chính), cũng dùng cho AI |
| `coupons` | Mã giảm giá (đề yêu cầu hiển thị giảm giá trong giỏ). Lượt dùng tính từ các đơn chưa hủy |
| `order_status_history` | Lịch sử trạng thái đơn, ai đổi, lúc nào |
