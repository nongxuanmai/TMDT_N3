# Thanh toán: Mock → VNPAY Sandbox → Production

Tài liệu VNPAY đã dùng khi viết adapter:
- Tích hợp PAY (tạo URL, IPN, Return): https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html
- Truy vấn/hoàn tiền (querydr): https://sandbox.vnpayment.vn/apis/docs/truy-van-hoan-tien/querydr&refund.html

## 1. Kiến trúc

```
PaymentGatewayInterface
 ├─ MockPaymentGateway    (mock: giả lập nội bộ, ký HMAC-SHA256 bằng APP_KEY)
 └─ VnpayPaymentGateway   (sandbox | production: HMAC-SHA512, IPN, querydr)
PaymentGatewayFactory     chọn cổng theo PAYMENT_MODE trong .env, KHÔNG theo request
PaymentService            start · handleCallback(IPN/mock) · handleReturn · reconcileAttempt · resolveReview
```

Muốn thêm MoMo hay ZaloPay: viết class implement `PaymentGatewayInterface`, đăng ký trong `PaymentGatewayFactory`, rồi thêm route callback. Luồng đơn hàng giữ nguyên. Hiện tại **chỉ VNPAY và Mock có code thật**.

## 2. Ba chế độ (`PAYMENT_MODE`)

| Chế độ | Dùng khi | Ghi chú |
|---|---|---|
| `mock` | Phát triển hoặc demo khi chưa có merchant | Trang `/payment/mock/...` hiện dòng **"Thanh toán giả lập — không phát sinh giao dịch thật"**, không thu thông tin thẻ. Lần thanh toán gắn `environment=mock`, đơn gắn `is_test=1`. **Tự tắt khi `APP_ENV=production`.** |
| `sandbox` | Kiểm thử với hệ thống thử nghiệm chính thức của VNPAY | Cần TMN code + hash secret sandbox (đăng ký tại https://sandbox.vnpayment.vn/devreg/) |
| `production` | Bán hàng thật | Merchant đã ký hợp đồng, endpoint production do VNPAY cấp |

Người dùng **không thể** đổi chế độ qua query string, form hay JS. Có test gửi `payment_mode=production` trong form checkout và xác nhận vẫn chuyển sang mock.

## 3. Luồng VNPAY

1. Khách đặt đơn online: đơn `awaiting_payment`, giữ hàng 15 phút.
2. `PaymentService::start` tạo **payment_attempt** (`txn_ref = <mã đơn>T<số lần>`, `amount` lấy từ CSDL, `expires_at` không quá hạn giữ hàng), commit transaction, **rồi** mới dựng URL. Không có transaction nào mở trong lúc khách thao tác trên cổng.
3. URL gồm `vnp_Version=2.1.0, vnp_Command=pay, vnp_Amount=VND×100, vnp_CurrCode=VND, vnp_CreateDate/vnp_ExpireDate (yyyyMMddHHmmss, GMT+7), vnp_OrderInfo (không dấu), vnp_OrderType, vnp_ReturnUrl, vnp_TxnRef, vnp_IpAddr, vnp_Locale`. Chữ ký `vnp_SecureHash = HMAC-SHA512(secret, các tham số sắp xếp theo tên, urlencode key=value nối bằng &)`.
4. **IPN** `GET /payment/ipn/vnpay` (server-to-server):
   - kiểm chữ ký → tìm attempt theo `vnp_TxnRef` → so khớp số tiền (`vnp_Amount/100`) → khóa attempt và đơn → cập nhật;
   - phản hồi JSON đúng giao thức: `00 Confirm Success`, `01 Order not found`, `02 Order already confirmed`, `04 invalid amount`, `97 Invalid signature`, `99 Unknown error`.
5. **Return URL** `GET /payment/return/vnpay`: **chỉ hiển thị**. Server kiểm chữ ký để ghi log, và nếu attempt còn pending thì gọi **querydr** để lấy kết quả chính thức. Tham số trên URL **không** bao giờ đánh dấu đã thanh toán (có test sửa `vnp_ResponseCode=00`).
6. **Đối soát** (`querydr`): POST JSON tới `VNPAY_API_URL`. Checksum request là `RequestId|Version|Command|TmnCode|TxnRef|TransactionDate|CreateDate|IpAddr|OrderInfo`. Server xác thực checksum phản hồi trước khi áp dụng kết quả. Chạy được từ trang admin (nút "Đối soát"), khi Return URL thấy giao dịch còn pending, và trong cron trước khi cho đơn hết hạn.

## 4. Quy tắc trạng thái

| Tình huống | Xử lý |
|---|---|
| Thành công (RC=00, TS=00) | attempt `succeeded`; đơn `pending` + `paid`; **trừ kho** (đúng 1 lần nhờ `stock_state`) |
| IPN lặp | `duplicate` → RspCode 02, không làm gì thêm |
| Thất bại/hủy/hết hạn **đến sau** khi đã thành công | `stale_ignored`: thành công không bị đảo ngược |
| Thất bại / khách hủy (24) / hết hạn trên cổng (11) | attempt kết thúc; đơn vẫn giữ hàng, khách bấm **"Thanh toán lại"** để tạo attempt mới |
| Pending (TS=01/07) | Giữ nguyên, chờ IPN hoặc đối soát |
| Thành công **đến muộn** khi đơn đã `expired`/`cancelled` | Đơn chuyển `payment_status=needs_review`, attempt `needs_review=1`. **Không** tự tạo đơn, **không** tự trừ kho. Admin chọn "Nhận tiền, khôi phục đơn" (chỉ khi còn đủ hàng) hoặc "Chờ hoàn tiền" |
| Hai attempt cùng thành công | Attempt sau bị đánh dấu "thanh toán trùng" để hoàn tiền |
| Hủy đơn đã thanh toán | `refund_pending`, hoàn kho. Hoàn tiền thật thực hiện trên cổng, sau đó admin bấm "Xác nhận đã hoàn tiền" |
| Sai chữ ký / sai số tiền / sai mã | Từ chối, ghi `payment_events`, không đổi dữ liệu |

## 5. Chuyển từ mock sang VNPAY sandbox (các bước ngoài code)

1. Đăng ký tài khoản merchant sandbox tại https://sandbox.vnpayment.vn/devreg/ để nhận **vnp_TmnCode** và **vnp_HashSecret** qua email.
2. Website cần một **URL HTTPS công khai** để VNPAY gọi IPN (localhost không nhận được IPN). Khi dev có thể dùng đường hầm HTTPS (vd Cloudflare Tunnel, ngrok) trỏ vào `localhost:8088`.
3. Khai báo **IPN URL** trong trang quản lý merchant sandbox: `https://<domain>/beautyshop/public/payment/ipn/vnpay`, giao thức GET, mã hóa HMACSHA512.
4. Sửa `.env`:
   ```
   PAYMENT_MODE=sandbox
   APP_URL=https://<domain>/beautyshop/public
   VNPAY_TMN_CODE=<mã VNPAY cấp>
   VNPAY_HASH_SECRET=<chuỗi bí mật VNPAY cấp>
   VNPAY_PAYMENT_URL=https://sandbox.vnpayment.vn/paymentv2/vpcpay.html
   VNPAY_API_URL=https://sandbox.vnpayment.vn/merchant_webapi/api/transaction
   ```
   `VNPAY_RETURN_URL`/`VNPAY_IPN_URL` để trống thì tự dựng từ `APP_URL`.
5. Thanh toán bằng thẻ test mà VNPAY cung cấp trong email hoặc trang hướng dẫn sandbox (dự án **không** ghi sẵn số thẻ hay tài khoản test nào).
6. Kiểm tra trong admin → Đơn hàng → "Sự kiện thanh toán" phải có bản ghi `ipn` với chữ ký hợp lệ.

> Ghi chú: một số nhóm phát triển báo rằng `querydr` trên sandbox đôi khi trả `99` không kèm checksum. Khi đó hệ thống coi là "không có kết quả" và **không** đổi trạng thái, đơn được cập nhật theo IPN.

## 6. Lên production

1. Ký hợp đồng với VNPAY, nhận TMN code, secret và **URL production chính thức do VNPAY cung cấp** (không tự đoán endpoint).
2. `APP_ENV=production`, `APP_DEBUG=false`, `PAYMENT_MODE=production`, HTTPS bắt buộc (cookie sẽ tự có cờ Secure).
3. Khai báo IPN URL production và chờ VNPAY xác nhận kết nối (VNPAY thường yêu cầu nghiệm thu kịch bản test).
4. Tạo admin bằng `bin/create_admin.php` và không dùng tài khoản demo.
5. Cài cron (`bin/cron.php`) chạy mỗi 1–5 phút.
6. Theo dõi `payment_events` và mục "Cần đối soát" trên dashboard.

## 7. Trạng thái kiểm thử của phần thanh toán

| Hạng mục | Cách kiểm | Kết quả |
|---|---|---|
| Mock: thành công/thất bại/hủy/pending/hết hạn/lặp/khác thứ tự | Test tự động + HTTP qua Apache | Đạt |
| Chữ ký sai, sai số tiền, sai mã, Return URL bị sửa | Test tự động | Đạt |
| VNPAY: ký URL, xác thực callback, querydr (checksum request/response) | Test với **fixture** (secret giả) | Đạt |
| VNPAY sandbox thật (redirect sang cổng, IPN thật) | **Chưa kiểm được**: chưa có merchant sandbox và URL HTTPS công khai | — |
