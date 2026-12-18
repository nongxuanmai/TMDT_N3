# LUMIÈRE BEAUTY: website thương mại điện tử mỹ phẩm

Bài tập lớn môn Phát triển ứng dụng Thương mại điện tử của nhóm **An · Khánh · Mai · Huyền · Khải**.
Website chạy được thật, có CSDL thật, gồm các phần: catalog có SKU/biến thể, giỏ hàng và đặt hàng có kiểm soát tồn kho, thanh toán **Mock + VNPAY (sandbox/production)**, trưng bày **sản phẩm 3D (Three.js)**, **trợ lý AI** tư vấn dựa trên dữ liệu cửa hàng và trang quản trị có phân quyền.

> Hướng dẫn cài từng bước trên XAMPP (Apache 8088, MySQL 3307) nằm trong **[DOC_TRUOC.txt](DOC_TRUOC.txt)**.

## Công nghệ và lý do lựa chọn

| Thành phần | Lựa chọn | Ghi chú |
|---|---|---|
| Backend | PHP **≥ 8.0** thuần, MVC gọn, Composer PSR-4 | Không dùng framework nặng để chạy ngay trên XAMPP và dễ giải thích từng phần khi bảo vệ. `vendor/` có sẵn trong gói (không phụ thuộc gói ngoài). |
| CSDL | MySQL 5.7+/8 hoặc MariaDB 10.4+ (XAMPP) | InnoDB, utf8mb4, PDO prepared statements thật (`EMULATE_PREPARES=false`) |
| Frontend | HTML/CSS/JS thuần | Font Be Vietnam Pro và Playfair Display được tự host (có subset tiếng Việt), không phụ thuộc CDN |
| 3D | **Three.js 0.187.0** (khóa phiên bản) build bằng esbuild 0.28.2 | Chỉ một bộ render. Bundle `public/assets/js/viewer3d.js` chỉ được tải khi viewer sắp hiện trên màn hình |
| Node | Chỉ dùng để build tài nguyên (`frontend/`) | Kết quả build đã có sẵn trong `public/assets`, nên không cần Node để chạy |
| Thanh toán | `PaymentGatewayInterface` + `MockPaymentGateway`, `VnpayPaymentGateway` | Theo tài liệu sandbox.vnpayment.vn (v2.1.0, HMAC-SHA512, IPN, querydr) |
| AI | `AiProviderInterface` + OpenAI-compatible / Anthropic + bộ gợi ý theo quy tắc | Model và endpoint lấy từ `.env`, không hardcode |

Lựa chọn tương thích: trình soạn thảo bài viết **không dùng HTML editor**, mà nhận văn bản thuần (`## tiêu đề`, `- gạch đầu dòng`) rồi render an toàn. Nhờ vậy không cần thư viện lọc HTML (HTMLPurifier) và không có rủi ro XSS từ nội dung admin nhập.

## Cấu trúc thư mục

```
beautyshop/
├─ public/                 # vùng web công khai (DocumentRoot thực tế)
│  ├─ index.php            # front controller
│  ├─ assets/{css,js,fonts,img}
│  ├─ media/               # ảnh minh họa mẫu (SVG)
│  ├─ models/              # mô hình GLB mẫu + posters/
│  └─ uploads/             # file upload (.htaccess chặn thực thi PHP)
├─ app/
│  ├─ Core/                # App, Router, Request/Response, Database, Session, Csrf, Auth, RateLimiter, Logger, Mailer, View
│  ├─ Middleware/          # Auth, Guest, Permission, Csrf
│  ├─ Controllers/         # phía khách + Admin/
│  ├─ Services/            # nghiệp vụ: Catalog, Cart, Coupon, Order, Inventory, Auth, Upload, GlbValidator, AuditLog
│  ├─ Payment/             # interface + adapter Mock/VNPAY + PaymentService
│  ├─ AI/                  # interface provider, retriever, advisor, rule-based
│  └─ Views/               # template PHP (escape bằng e())
├─ config/                 # app.php, routes.php, permissions.php
├─ database/               # schema.sql, seed.php
├─ bin/                    # install.php, create_admin.php, cron.php, cron.bat
├─ tests/                  # run.php (43 test), worker test đồng thời
├─ frontend/               # mã nguồn viewer 3D + build (Node chỉ để build)
├─ tools/                  # script tạo GLB/SVG mẫu, render poster
├─ storage/                # logs, mail log, sessions, cache (bị chặn truy cập web)
└─ docs/                   # tài liệu thiết kế, vận hành, kiểm thử
```

Vì đề yêu cầu đặt dự án trong `htdocs/beautyshop`, file `.htaccess` ở thư mục gốc chỉ cho phép truy cập `public/`; mọi thư mục khác đều có thêm `.htaccess` với `Require all denied`. Khi triển khai thật, nên trỏ DocumentRoot thẳng vào `public/` (xem docs/VAN_HANH.md).

## Chạy nhanh

```bat
cd C:\xampp\htdocs\beautyshop
C:\xampp\php\php.exe bin\install.php
start http://localhost:8088/beautyshop/public/
```

## Cài trên máy khác (thành viên nhóm)

1. Giải nén `LUMIERE_BEAUTY.zip` vào `C:\xampp\htdocs\` để có thư mục `C:\xampp\htdocs\beautyshop`.
2. Bật **Apache** và **MySQL** trong XAMPP Control Panel (XAMPP 8.0 trở lên).
3. Nhấp đúp `CAI_DAT.bat` (hoặc chạy `C:\xampp\php\php.exe bin\install.php`). Trình cài đặt tạo CSDL riêng
   `beautyshop_lumiere`, nạp tài khoản demo và **182 sản phẩm hãng thật** trong `database/du_lieu_that` (kèm ảnh).
   MySQL chạy cổng 3306 mặc định của XAMPP thì trình cài đặt tự sửa `DB_PORT` trong `.env`.
4. Mở `http://localhost/beautyshop/public/`. Tài khoản demo in ra cuối bước 3 (mật khẩu `Demo@123456`).

Cài lại từ đầu (xóa dữ liệu của dự án, không đụng CSDL khác): `CAI_DAT.bat --fresh`.

## Nhập thêm dữ liệu sản phẩm

`php bin/import_data.php <thư-mục-gói> [--dry-run]` — đặc tả gói trong `docs/NHAP_DU_LIEU.md`,
prompt chuẩn bị dữ liệu bằng ChatGPT trong `docs/PROMPT_CHATGPT_DU_LIEU.md`, gói mẫu `docs/mau_goi_du_lieu/`.

## Những gì đã làm, đã kiểm và còn phụ thuộc bên ngoài

- **Đã kiểm thử tự động:** 43/43 test (nghiệp vụ, thanh toán, AI, upload, HTTP qua Apache) và kiểm thử trình duyệt trên desktop/mobile. Kết quả chi tiết ở [docs/BAO_CAO_KIEM_THU.md](docs/BAO_CAO_KIEM_THU.md).
- **VNPAY:** code adapter đầy đủ và đã kiểm bằng fixture (ký/xác thực, querydr). **Chưa chạy với merchant sandbox thật** vì chưa có TMN code/secret và URL HTTPS công khai. Các bước cần làm nằm ở [docs/THANH_TOAN.md](docs/THANH_TOAN.md).
- **AI:** đã kiểm bằng fake provider (lọc id, lỗi, timeout) và chế độ gợi ý cơ bản. **Chưa gọi provider thật** vì chưa có API key, xem [docs/AI.md](docs/AI.md).
- **3D:** mô hình **son.glb của nhóm** đã được tối ưu từ 36 MB xuống 1,2 MB và hiển thị ở banner trang chủ cùng trang "Son thỏi lì Velvet Matte". 7 mô hình còn lại là **mẫu do nhóm tự tạo bằng script** (`tools/make_models.py`), cần thay bằng mô hình Blender thật. Cách thay không cần sửa code: [docs/BLENDER_3D.md](docs/BLENDER_3D.md).
- **Dữ liệu sản phẩm và thương hiệu là hư cấu**, chỉ để minh họa (tránh gán thành phần sai cho thương hiệu thật).

Không có phần nào được gắn nhãn "bảo mật hoàn toàn". Những gì đã kiểm và các giới hạn còn lại được ghi trong báo cáo kiểm thử.
