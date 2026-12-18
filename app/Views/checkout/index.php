<?php $c = $cart; ?>
<div class="container">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/gio-hang')) ?>">Giỏ hàng</a></li><li><span aria-current="page">Thanh toán</span></li></ol></nav>
  <h1>Thông tin đặt hàng</h1>
  <?php foreach ($c['warnings'] as $w): ?><div class="alert alert--warning" role="alert"><?= e($w) ?></div><?php endforeach; ?>
  <form method="post" action="<?= e(url('/thanh-toan')) ?>" class="cart-layout" data-checkout-form novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="checkout_token" value="<?= e($checkoutToken) ?>">
    <div>
      <section class="card">
        <h2 style="font-size:1.15rem">Người nhận & địa chỉ giao hàng</h2>
        <div class="form">
          <div class="form-grid">
            <label class="field<?= has_error('recipient_name') ?>"><span>Họ tên người nhận <span class="req">*</span></span>
              <input name="recipient_name" required maxlength="120" autocomplete="name" value="<?= e(old('recipient_name', $user['full_name'])) ?>">
              <?= field_error('recipient_name') ?></label>
            <label class="field<?= has_error('recipient_phone') ?>"><span>Số điện thoại <span class="req">*</span></span>
              <input name="recipient_phone" required inputmode="tel" pattern="(0|\+84)[0-9]{9,10}" maxlength="15" autocomplete="tel" value="<?= e(old('recipient_phone', $user['phone'] ?? '')) ?>">
              <?= field_error('recipient_phone') ?></label>
          </div>
          <label class="field<?= has_error('address_line') ?>"><span>Địa chỉ (số nhà, đường) <span class="req">*</span></span>
            <input name="address_line" required maxlength="255" autocomplete="street-address" value="<?= e(old('address_line')) ?>">
            <?= field_error('address_line') ?></label>
          <div class="form-grid">
            <label class="field"><span>Phường/Xã</span><input name="ward" maxlength="100" value="<?= e(old('ward')) ?>"></label>
            <label class="field"><span>Quận/Huyện</span><input name="district" maxlength="100" value="<?= e(old('district')) ?>"></label>
          </div>
          <label class="field<?= has_error('province') ?>"><span>Tỉnh/Thành phố <span class="req">*</span></span>
            <input name="province" required maxlength="100" list="provinces" value="<?= e(old('province')) ?>">
            <datalist id="provinces"><option>TP. Hồ Chí Minh</option><option>Hà Nội</option><option>Đà Nẵng</option><option>Cần Thơ</option><option>Hải Phòng</option></datalist>
            <?= field_error('province') ?></label>
          <label class="field"><span>Ghi chú</span><textarea name="note" maxlength="500" rows="3" placeholder="Ví dụ: giao giờ hành chính"><?= e(old('note')) ?></textarea></label>
        </div>
      </section>
      <section class="card">
        <h2 style="font-size:1.15rem">Phương thức thanh toán</h2>
        <div class="stack<?= has_error('payment_method') ?>">
          <label class="radio-card"><input type="radio" name="payment_method" value="cod" <?= old('payment_method', 'cod') === 'cod' ? 'checked' : '' ?>>
            <span><strong>Thanh toán khi nhận hàng (COD)</strong><br><span class="small muted">Đơn được xác nhận và trừ kho ngay khi đặt.</span></span></label>
          <label class="radio-card"><input type="radio" name="payment_method" value="online" <?= $onlineAvailable ? '' : 'disabled' ?> <?= old('payment_method') === 'online' && $onlineAvailable ? 'checked' : '' ?>>
            <span><strong>Thanh toán trực tuyến - <?= e($gatewayLabel) ?></strong><br>
              <span class="small muted"><?= $onlineAvailable ? 'Hàng được giữ ' . (int) config('payment.timeout_min') . ' phút trong lúc chờ thanh toán. Đơn chỉ được xác nhận khi cổng thanh toán báo kết quả hợp lệ.' : 'Chưa được cấu hình trên máy chủ.' ?></span>
              <?php if ($paymentMode === 'mock'): ?><br><span class="badge badge--warn">Giả lập - không phát sinh giao dịch thật</span><?php endif; ?>
              <?php if ($paymentMode === 'sandbox'): ?><br><span class="badge badge--warn">Môi trường thử nghiệm VNPAY</span><?php endif; ?>
            </span></label>
          <?= field_error('payment_method') ?>
        </div>
      </section>
    </div>
    <aside class="card summary" aria-label="Đơn hàng">
      <h2 style="font-size:1.15rem">Đơn hàng (<?= (int) $c['count'] ?>)</h2>
      <div class="mini-lines">
        <?php foreach ($c['lines'] as $l): ?>
          <div class="mini-line"><img src="<?= e(media($l['image'])) ?>" alt=""><div><?= e($l['name']) ?><br><span class="muted"><?= (int) $l['variant_count'] > 1 ? e($l['variant_name']) . ' · ' : '' ?>x<?= (int) $l['quantity'] ?></span></div><strong><?= e(money((int) $l['line_total'])) ?></strong></div>
        <?php endforeach; ?>
      </div>
      <dl>
        <dt>Tạm tính</dt><dd><?= e(money($c['subtotal'])) ?></dd>
        <dt>Giảm giá<?= $c['coupon'] ? ' (' . e($c['coupon']['code']) . ')' : '' ?></dt><dd><?= $c['discount'] ? '−' . e(money($c['discount'])) : '0₫' ?></dd>
        <dt>Phí giao hàng</dt><dd><?= $c['shipping'] ? e(money($c['shipping'])) : 'Miễn phí' ?></dd>
        <div class="total" style="display:contents"><dt>Tổng thanh toán</dt><dd><?= e(money($c['total'])) ?></dd></div>
      </dl>
      <button class="btn btn--block" type="submit" data-submit-once <?= $c['can_checkout'] ? '' : 'disabled' ?>>Đặt hàng</button>
      <p class="small muted" style="margin-top:10px">Tổng tiền cuối cùng được máy chủ tính lại khi đặt hàng. <a href="<?= e(url('/gio-hang')) ?>">Sửa giỏ hàng</a></p>
    </aside>
  </form>
</div>
