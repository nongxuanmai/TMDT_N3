# Vận hành: tác vụ định kỳ, mail, HTTPS, production

## Tác vụ định kỳ trên XAMPP Windows

`bin/cron.php` đối soát các lần thanh toán còn pending, giải phóng giữ hàng của đơn online quá hạn, và dọn token cùng bộ đếm rate limit cũ. Script có file khóa nên không chạy chồng lên nhau.

Tạo lịch bằng **Task Scheduler**:
1. Mở *Task Scheduler* → *Create Task…* → đặt tên `LUMIERE cron`.
2. Tab *Triggers* → *New* → *Daily*, bật *Repeat task every: 5 minutes* với *for a duration of: Indefinitely*.
3. Tab *Actions* → *New* → Program: `C:\xampp\htdocs\beautyshop\bin\cron.bat`.
4. Tab *General*: chọn *Run whether user is logged on or not* (tùy chọn).

Hoặc chạy bằng dòng lệnh (cmd chạy với quyền Administrator):
```bat
schtasks /Create /SC MINUTE /MO 5 /TN "LUMIERE cron" /TR "C:\xampp\htdocs\beautyshop\bin\cron.bat"
```
Log ghi ra `storage\logs\cron.log`. Nếu chưa cài lịch, website vẫn tự dọn nhẹ tối đa 1 lần/phút khi có request (`OrderService::lazyMaintenance`).

## Mail

- **Development** (`MAIL_DRIVER=log`): email quên mật khẩu được ghi vào `storage/mail/*.eml` kèm bản `.txt` dễ đọc. Mở file `.txt` để lấy link đặt lại mật khẩu.
- **Mail thật** (`MAIL_DRIVER=smtp`), ví dụ Gmail với *App Password* (bật xác minh 2 bước trên tài khoản Google):
  ```
  MAIL_DRIVER=smtp
  SMTP_HOST=smtp.gmail.com
  SMTP_PORT=587
  SMTP_ENCRYPTION=tls
  SMTP_USERNAME=ten@gmail.com
  SMTP_PASSWORD=<app password 16 ký tự>
  MAIL_FROM_ADDRESS=ten@gmail.com
  ```
  Client SMTP tích hợp hỗ trợ STARTTLS (587) hoặc SSL (465) với AUTH LOGIN. Lỗi gửi được ghi log (không ghi mật khẩu).

## HTTPS và callback

- IPN của VNPAY cần **URL HTTPS công khai**. Khi chạy trên máy cá nhân, dùng đường hầm HTTPS (Cloudflare Tunnel hoặc ngrok) trỏ về `http://localhost:8088`, sau đó đặt `APP_URL=https://<tên-miền-đường-hầm>/beautyshop/public`.
- Khi chạy HTTPS, cookie phiên tự bật cờ **Secure** (`SESSION_SECURE=auto`). Trên `http://localhost` cờ này được tắt để phiên vẫn hoạt động.
- Cookie phiên dùng `SameSite=Lax` để vẫn được gửi khi VNPAY chuyển khách quay lại Return URL. Cookie luôn có `HttpOnly`.
- Nếu dùng reverse proxy hoặc đường hầm, phải bảo đảm `HTTPS` được nhận đúng (hoặc đặt `SESSION_SECURE=true`).

## Triển khai production: checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false` (không hiện stack trace, chỉ ghi log).
- [ ] Trỏ **DocumentRoot vào thư mục `public/`** (tốt hơn cách đặt cả dự án trong htdocs). Ví dụ VirtualHost:
  ```apache
  <VirtualHost *:443>
      ServerName shop.example.com
      DocumentRoot "C:/sites/beautyshop/public"
      <Directory "C:/sites/beautyshop/public">
          AllowOverride All
          Require all granted
      </Directory>
      SSLEngine on
      # SSLCertificateFile / SSLCertificateKeyFile ...
  </VirtualHost>
  ```
- [ ] `STORAGE_PATH` đặt **ngoài** thư mục web (vd `C:/sites/beautyshop-storage`).
- [ ] Không dùng tài khoản demo: cài bằng `install.php` (production chỉ nạp catalog), tạo admin bằng `bin/create_admin.php` với mật khẩu mạnh.
- [ ] `PAYMENT_MODE=production` + thông tin merchant thật (mock tự tắt ở production).
- [ ] Cài cron, cấu hình SMTP thật, cấu hình HTTPS.
- [ ] Sao lưu CSDL định kỳ (`mysqldump`) ra **ngoài** thư mục web.
- [ ] `php.ini`: `display_errors=Off`, `upload_max_filesize=20M`, `post_max_size=25M`.
- [ ] Đổi `APP_KEY` mới (installer tự sinh khi để trống).
