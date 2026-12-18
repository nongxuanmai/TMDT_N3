<div class="container" style="max-width:640px;margin:40px auto">
  <div class="mock-banner" role="alert">Thanh toán giả lập — không phát sinh giao dịch thật</div>
  <div class="card" style="margin-top:16px">
    <h1 style="font-size:1.4rem">Cổng thanh toán giả lập (MOCK)</h1>
    <p class="muted">Trang này chỉ tồn tại khi <code>PAYMENT_MODE=mock</code> và không chạy ở production. Không nhập và không thu thập bất kỳ thông tin thẻ/tài khoản ngân hàng nào.</p>
    <dl style="display:grid;grid-template-columns:auto 1fr;gap:6px 16px">
      <dt class="muted">Mã đơn</dt><dd style="margin:0"><strong><?= e($a['order_code']) ?></strong></dd>
      <dt class="muted">Mã giao dịch</dt><dd style="margin:0"><?= e($a['txn_ref']) ?></dd>
      <dt class="muted">Số tiền</dt><dd style="margin:0"><strong><?= e(money((int) $a['amount'])) ?></strong></dd>
      <dt class="muted">Trạng thái hiện tại</dt><dd style="margin:0"><?= e($a['status']) ?></dd>
      <dt class="muted">Hết hạn lúc</dt><dd style="margin:0"><?= e(fmt_datetime($a['expires_at'], 'H:i:s d/m/Y')) ?></dd>
    </dl>
    <h2 style="font-size:1.05rem;margin-top:20px">Chọn kết quả mô phỏng</h2>
    <p class="small muted">Máy chủ sẽ tạo một callback có chữ ký rồi xử lý qua đúng luồng xác thực như cổng thật.</p>
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px">
      <?php foreach ([
          'success' => ['Thành công', 'btn'], 'failed' => ['Thất bại', 'btn btn--danger'], 'cancelled' => ['Khách hủy', 'btn btn--outline'],
          'expired' => ['Hết hạn', 'btn btn--outline'], 'pending' => ['Đang chờ (pending)', 'btn btn--light'],
          'duplicate' => ['Callback lặp (2 lần thành công)', 'btn btn--light'], 'out_of_order' => ['Khác thứ tự (thành công → thất bại cũ)', 'btn btn--light'],
      ] as $sc => [$label, $cls]): ?>
        <form method="post" action="<?= e(url('/payment/mock/' . $a['txn_ref'])) ?>">
          <?= csrf_field() ?><input type="hidden" name="scenario" value="<?= e($sc) ?>">
          <button class="<?= e($cls) ?> btn--block" type="submit" data-submit-once><?= e($label) ?></button>
        </form>
      <?php endforeach; ?>
    </div>
    <p style="margin-top:16px"><a href="<?= e(url('/don-hang/' . $a['order_code'])) ?>">← Quay lại đơn hàng (không gửi kết quả)</a></p>
  </div>
</div>
