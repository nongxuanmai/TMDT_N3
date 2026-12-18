# Báo cáo kiểm thử

Thời điểm chạy: 27/11/2026. Môi trường kiểm thử của nhóm phát triển: Ubuntu 24.04, **PHP 8.3.6 + Apache 2.4.58 (mod_php)**, **MariaDB 10.11** chạy cổng **3307**, dự án đặt trong thư mục con `htdocs/beautyshop` và truy cập qua `http://localhost:8088/beautyshop/public` (mô phỏng cấu hình XAMPP của đề). Trình duyệt tự động: Chromium (Playwright) cho desktop 1366×860 và mobile 390×844 có cảm ứng.

> Chưa chạy trực tiếp trên máy XAMPP Windows của nhóm. Khi chạy lần đầu, hãy dùng `tests/run.php` theo DOC_TRUOC.txt để xác nhận lại.

## 1. Kết quả tổng hợp

| Nhóm | Số test | Kết quả |
|---|---|---|
| Cú pháp PHP (`php -l` toàn bộ 124 file) + cú pháp JS | — | Đạt |
| Cài CSDL từ đầu (`install.php --fresh`) + seed | 1 | Đạt |
| Tài khoản & phân quyền | 7 | Đạt |
| Giỏ hàng, mã giảm giá, đặt hàng, tồn kho | 8 | Đạt |
| Thanh toán (mock + VNPAY bằng fixture) | 11 | Đạt |
| Trợ lý AI | 4 | Đạt |
| Upload & mô hình 3D | 2 | Đạt |
| HTTP qua Apache (thư mục con, quyền, luồng mua hàng…) | 10 | Đạt |
| **Tổng `tests/run.php`** | **43** | **43 đạt, 0 lỗi** |
| Kiểm thử trình duyệt (tương tác thực tế) | 15 kiểm tra | Đạt (xem mục 3) |

Lệnh chạy:
```
php tests/run.php --http=http://localhost:8088/beautyshop/public
```

## 2. Chi tiết theo yêu cầu nghiệm thu của đề

| Yêu cầu | Cách kiểm | Kết quả |
|---|---|---|
| Cú pháp PHP, cài phụ thuộc | `php -l`, `composer update` (không có gói ngoài, sinh `composer.lock` + `vendor/`) | Đạt |
| Khởi tạo CSDL từ đầu, không đụng CSDL khác | Installer tạo `beautyshop_lumiere`/`beautyshop_test`; CSDL `old_practice_db` tạo trước đó vẫn còn nguyên | Đạt |
| Đăng nhập, đăng xuất, đổi mật khẩu | Test service + HTTP | Đạt |
| Truy cập sai quyền, xem đơn người khác | HTTP: khách vào /admin → 403; NV danh mục xem đơn → 403; NV đơn sửa sản phẩm → 403; tự nâng quyền → 403; đơn người khác → 404 | Đạt |
| CRUD sản phẩm/SKU, upload ảnh và mô hình | 28 trang admin trả 200 không lỗi PHP; upload GLB hợp lệ được nhận, file giả bị từ chối; file PHP đổi đuôi .jpg bị từ chối | Đạt |
| Tìm kiếm, lọc, phân trang | Trang danh mục/tìm kiếm/lọc trả 200; gợi ý tìm kiếm có kết quả và có trạng thái "không tìm thấy" | Đạt |
| Giỏ và tổng tiền tính ở server | Test: tạm tính, giảm giá (giới hạn tối đa), miễn phí ship theo ngưỡng; form gửi `grand_total=1` bị bỏ qua | Đạt |
| Đặt hàng, bấm gửi lặp | Cùng `checkout_token` gửi 2 lần → chỉ 1 đơn (service + HTTP) | Đạt |
| Tồn kho đồng thời | 4 tiến trình PHP song song tranh món cuối cùng → **đúng 1** đơn thành công, tồn không âm | Đạt |
| Mock: thành công/thất bại/hủy/pending/hết hạn | Test từng kịch bản, kể cả thanh toán lại sau khi thất bại | Đạt |
| Chữ ký sai, sai số tiền, sai mã đơn, callback lặp | `invalid_signature` / `invalid_amount` / `not_found` / `duplicate`, ánh xạ RspCode 97/04/01/02 | Đạt |
| Callback đến muộn hoặc khác thứ tự | Thất bại cũ sau thành công → bỏ qua; thành công sau khi đơn hết hạn → "cần đối soát", không trừ kho; admin khôi phục được | Đạt |
| Return URL bị sửa không làm đơn thành đã thanh toán | HTTP: `/payment/return/vnpay?vnp_ResponseCode=00…` và IPN giả → đơn vẫn `pending` | Đạt |
| Khách thử đổi chế độ thanh toán | Form gửi `payment_mode=production` → vẫn đi cổng mock; ở production mock bị tắt | Đạt |
| AI lỗi hoặc chưa có key không làm hỏng website | Chế độ gợi ý cơ bản + fake provider lỗi/timeout/JSON sai | Đạt |
| product_id do AI trả về không tồn tại bị loại | Fake provider trả id 99999, `"1 OR 1=1"`, id sản phẩm ngừng bán → chỉ giữ id hợp lệ | Đạt |
| Mô hình của nhóm (son.glb, nén meshopt) | Tối ưu 36,3 MB → 1,22 MB, qua bộ kiểm tra GLB, hiển thị ở hero; render poster không lỗi console | Đạt |
| Mô hình 3D lỗi có poster thay thế | Trình duyệt: chặn GLB (404) → lớp `is-error`, poster hiển thị, thông báo trạng thái | Đạt |
| Cuộn/kéo mô hình trên mobile không làm kẹt trang | Vuốt dọc bằng sự kiện touch thật: trên chữ cuộn 285px, **trên canvas 3D cũng cuộn 285px**; vuốt ngang mới xoay mô hình; cuộn hết trang chủ mobile | Đạt |
| Đường dẫn đúng khi chạy trong thư mục con | HTML không có `href/src="/assets…"`; mọi link có tiền tố `/beautyshop/public`. **Đã phát hiện và sửa** lỗi redirect bị gắn tiền tố 2 lần sang trang mock | Đạt |

## 3. Kiểm thử trình duyệt (Playwright, Chromium)

| Kiểm tra | Kết quả |
|---|---|
| Console/pageerror trên 5 trang × 2 kích thước | Không có lỗi JS, không có request 4xx/5xx |
| Desktop: kéo chuột xoay mô hình (lớp `is-manual`), nút "Góc nhìn mặc định" đưa về ban đầu | Đạt |
| Khu trưng bày: `--scroll-progress` đổi từ 0.500 lên 0.786 khi cuộn trong khu | Đạt |
| `prefers-reduced-motion`: khu trưng bày không còn vùng cuộn dài (cao 520px), không tự xoay | Đạt |
| Chọn biến thể hết hàng ("03 Cam Cháy") → SKU LB023-3, nút mua bị khóa | Đạt |
| Thêm giỏ AJAX → thông báo + số lượng giỏ cập nhật | Đạt |
| Chat: gửi câu hỏi → 4 thẻ sản phẩm, ghi rõ "Chế độ gợi ý cơ bản" | Đạt |
| Chụp màn hình desktop/mobile để tự rà soát | Đã rà; sửa lưới header, chữ trùng ở banner phụ, hàm hiển thị mô tả (`nl2p`), khung camera của hũ kem, màu vật liệu GLB (sRGB→linear) |

Lưu ý: phép giả lập `synthesizeScrollGesture` của CDP không cuộn trang ở cả vùng chữ lẫn canvas (giới hạn của công cụ), nên kết quả vuốt mobile dựa trên chuỗi sự kiện `touchStart/touchMove/touchEnd`.

## 4. Bằng chứng bảo mật đã kiểm

- `.env`, `app/`, `storage/logs/`, `database/schema.sql`, `composer.json`, `vendor/` → **403** qua web.
- File `.php` đặt trong `public/uploads` → 403, **không thực thi**.
- POST thiếu CSRF → bị chặn (HTTP 403, thông báo phiên hết hạn).
- Mật khẩu lưu bằng `password_hash`; token đặt lại mật khẩu chỉ lưu SHA-256 và dùng được 1 lần.
- Giới hạn đăng nhập (5 lần sai/15 phút theo email+IP, 30 lần/IP), chat AI, tạo thanh toán, quên mật khẩu, liên hệ, đăng ký.
- Tài khoản bị khóa bị đăng xuất ngay ở request kế tiếp dù còn session.
- Log che các khóa `password/secret/token/api_key/securehash/otp…`; payload thanh toán lưu vào `payment_events` đã bỏ chữ ký.
- Truy vấn SQL dùng prepared statements; cột sắp xếp lấy từ whitelist (`CatalogService::SORTS`).
- Đầu ra escape bằng `e()`; dữ liệu nhúng JS dùng `json_attr()` (JSON_HEX_*); nội dung AI chèn bằng `textContent`.

## 5. Chưa kiểm được / giới hạn còn lại

| Hạng mục | Lý do | Cần làm |
|---|---|---|
| VNPAY sandbox thật (chuyển hướng tới cổng, IPN thật, querydr thật) | Chưa có TMN code/secret sandbox, chưa có URL HTTPS công khai | Theo docs/THANH_TOAN.md mục 5 |
| VNPAY production | Cần hợp đồng merchant và VNPAY nghiệm thu | Theo docs/THANH_TOAN.md mục 6 |
| Gọi API AI thật | Chưa có API key | Theo docs/AI.md |
| Gửi mail SMTP thật | Chưa có tài khoản SMTP; đã kiểm chế độ mail log | Theo docs/VAN_HANH.md |
| Chạy trên XAMPP Windows thật | Môi trường kiểm thử là Linux mô phỏng cấu hình (cùng cổng, thư mục con, Apache + mod_php) | Chạy `tests\run.php` trên máy nhóm |
| Hiệu năng 3D trên điện thoại thật | Chỉ kiểm bằng giả lập (SwiftShader) | Thử trên vài máy thật, giảm polygon/texture nếu giật |
| Safari/iOS | Chưa kiểm | Kiểm tay trên iPhone |
| Rate limit theo IP sau proxy | Dùng `REMOTE_ADDR` (không tin `X-Forwarded-For`) | Nếu đặt sau reverse proxy cần cấu hình IP tin cậy |
| Chống bot đăng ký | Chỉ có giới hạn tần suất, chưa có CAPTCHA | Có thể bổ sung khi chạy thật |
| Tài nguyên mẫu | 7/8 GLB và ảnh SVG là mẫu tự tạo (riêng `son-velvet.glb` là mô hình của nhóm đã tối ưu); dữ liệu sản phẩm hư cấu | Thay bằng mô hình Blender và ảnh thật |

Hệ thống **không** được tuyên bố là "bảo mật hoàn toàn". Bảng trên ghi lại những gì đã được kiểm và những rủi ro còn lại.
