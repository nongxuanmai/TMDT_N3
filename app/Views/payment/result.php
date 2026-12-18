<?php
$st = $attempt['status'] ?? null;
$map = [
    'succeeded' => ['success', 'Thanh toán thành công', 'Cảm ơn bạn! Đơn hàng đã được ghi nhận thanh toán.'],
    'failed' => ['error', 'Thanh toán chưa thành công', 'Bạn có thể thanh toán lại trong thời gian giữ hàng hoặc chọn hủy đơn.'],
    'cancelled' => ['warning', 'Bạn đã hủy thanh toán', 'Đơn hàng vẫn được giữ trong thời gian chờ thanh toán.'],
    'expired' => ['warning', 'Phiên thanh toán đã hết hạn', 'Bạn có thể tạo lần thanh toán mới nếu đơn còn trong thời gian giữ hàng.'],
    'pending' => ['info', 'Đang chờ xác nhận từ cổng thanh toán', 'Kết quả sẽ được cập nhật khi cổng thanh toán gửi thông báo hợp lệ. Bạn có thể tải lại trang sau ít phút.'],
    'created' => ['info', 'Đang chờ xác nhận từ cổng thanh toán', 'Kết quả sẽ được cập nhật khi cổng thanh toán gửi thông báo hợp lệ.'],
];
[$type, $head, $text] = $map[$st] ?? ['error', 'Không xác định được giao dịch', $sigNote ?? 'Vui lòng kiểm tra lại đơn hàng của bạn.'];
?>
<div class="container auth-wrap" style="max-width:600px">
  <div class="card" style="text-align:center">
    <div class="alert alert--<?= e($type) ?>" style="justify-content:center"><strong><?= e($head) ?></strong></div>
    <p style="margin-top:14px"><?= e($text) ?></p>
    <?php if ($order): ?>
      <p class="muted small">Đơn <?= e($order['order_code']) ?> · <?= e(order_status_label($order['status'])) ?> · <?= e(payment_status_label($order['payment_status'])) ?></p>
      <p class="small muted">Trang này chỉ hiển thị trạng thái đã lưu ở máy chủ; tham số trên địa chỉ trang không làm thay đổi đơn hàng.</p>
      <a class="btn" href="<?= e(url('/don-hang/' . $order['order_code'])) ?>">Xem đơn hàng</a>
    <?php else: ?>
      <a class="btn" href="<?= e(url('/don-hang')) ?>">Đơn hàng của tôi</a>
    <?php endif; ?>
  </div>
</div>
