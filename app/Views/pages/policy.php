<?php
$free = money(config('shop.free_shipping_threshold'));
$fee = money(config('shop.shipping_fee'));
$texts = [
    'giao-hang' => "Phí giao hàng đồng giá $fee toàn quốc, miễn phí cho đơn từ $free (tính sau giảm giá).\n\n## Thời gian giao\n- Nội thành TP.HCM, Hà Nội: 1-2 ngày làm việc\n- Tỉnh thành khác: 3-5 ngày làm việc\n\nĐơn hàng thanh toán trực tuyến được xử lý sau khi cổng thanh toán xác nhận thành công.",
    'doi-tra' => "Hỗ trợ đổi trả trong 7 ngày nếu sản phẩm lỗi, giao sai hoặc hư hỏng khi vận chuyển.\n\n## Điều kiện\n- Còn nguyên tem, hộp, chưa qua sử dụng (trừ trường hợp lỗi)\n- Có mã đơn hàng\n\n## Hoàn tiền\nĐơn đã thanh toán trực tuyến bị hủy sẽ được chuyển sang trạng thái \"Chờ hoàn tiền\" và cửa hàng hoàn tiền qua kênh thanh toán ban đầu.",
    'thanh-toan' => "## Thanh toán khi nhận hàng (COD)\nThanh toán tiền mặt cho nhân viên giao hàng.\n\n## Thanh toán trực tuyến\nThanh toán qua cổng VNPAY (thẻ ATM nội địa, VNPAY-QR, thẻ thanh toán quốc tế). Giao dịch được xác thực bảo mật qua cổng VNPAY và website không lưu trữ thông tin thẻ của bạn.",
    'bao-mat' => "Chúng tôi cam kết bảo mật thông tin cá nhân của bạn và chỉ thu thập những thông tin cần thiết để xử lý giao nhận, chăm sóc sau mua (họ tên, số điện thoại, địa chỉ nhận hàng và email).\n\n## Bảo vệ tài khoản & dữ liệu\n- Thông tin đăng nhập và mật khẩu của bạn được mã hóa bảo mật an toàn tuyệt đối\n- Thông tin đơn hàng, số điện thoại và địa chỉ của bạn chỉ dùng cho việc giao hàng và hỗ trợ, không chia sẻ trái phép cho bên thứ ba\n- Bạn có thể chủ động xem, cập nhật thông tin cá nhân hoặc đổi mật khẩu bất kỳ lúc nào tại mục Tài khoản",
];
?>
<div class="container" style="margin-bottom:40px">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/')) ?>">Trang chủ</a></li><li><span aria-current="page"><?= e($title) ?></span></li></ol></nav>
  <div class="prose"><h1><?= e($title) ?></h1><?= nl2p($texts[$slug] ?? '') ?></div>
</div>
