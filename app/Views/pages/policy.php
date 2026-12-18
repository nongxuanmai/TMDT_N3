<?php
$free = money(config('shop.free_shipping_threshold'));
$fee = money(config('shop.shipping_fee'));
$texts = [
    'giao-hang' => "Phí giao hàng đồng giá $fee toàn quốc, miễn phí cho đơn từ $free (tính sau giảm giá).\n\n## Thời gian giao\n- Nội thành TP.HCM, Hà Nội: 1-2 ngày làm việc\n- Tỉnh thành khác: 3-5 ngày làm việc\n\nĐơn hàng thanh toán trực tuyến được xử lý sau khi cổng thanh toán xác nhận thành công.",
    'doi-tra' => "Hỗ trợ đổi trả trong 7 ngày nếu sản phẩm lỗi, giao sai hoặc hư hỏng khi vận chuyển.\n\n## Điều kiện\n- Còn nguyên tem, hộp, chưa qua sử dụng (trừ trường hợp lỗi)\n- Có mã đơn hàng\n\n## Hoàn tiền\nĐơn đã thanh toán trực tuyến bị hủy sẽ được chuyển sang trạng thái \"Chờ hoàn tiền\" và cửa hàng hoàn tiền qua kênh thanh toán ban đầu.",
    'thanh-toan' => "## Thanh toán khi nhận hàng (COD)\nThanh toán tiền mặt cho nhân viên giao hàng.\n\n## Thanh toán trực tuyến\nThanh toán qua cổng VNPAY (thẻ ATM nội địa, QR, thẻ quốc tế). Website không lưu thông tin thẻ của bạn.\n\nTrong môi trường demo của bài tập lớn, thanh toán trực tuyến có thể chạy ở chế độ giả lập (không phát sinh giao dịch thật) hoặc VNPAY Sandbox.",
    'bao-mat' => "Chúng tôi chỉ thu thập thông tin cần thiết để xử lý đơn hàng: họ tên, số điện thoại, địa chỉ giao hàng, email.\n\n- Mật khẩu được lưu dưới dạng băm (password_hash), không ai xem được mật khẩu gốc\n- Trợ lý tư vấn không gửi địa chỉ, số điện thoại hay đơn hàng của bạn cho nhà cung cấp AI\n- Bạn có thể yêu cầu cập nhật thông tin trong trang Tài khoản",
];
?>
<div class="container" style="margin-bottom:40px">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/')) ?>">Trang chủ</a></li><li><span aria-current="page"><?= e($title) ?></span></li></ol></nav>
  <div class="prose"><h1><?= e($title) ?></h1><?= nl2p($texts[$slug] ?? '') ?></div>
</div>
