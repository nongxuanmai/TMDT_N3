<?php $o = $order; ?>
<div class="container" style="margin-bottom:40px"<?= (!empty($o['coupon_code']) && !in_array($o['status'], ['cancelled', 'expired'], true)) ? ' data-consumed-coupon="' . e($o['coupon_code']) . '"' : '' ?>>
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/don-hang')) ?>">Đơn hàng của tôi</a></li><li><span aria-current="page"><?= e($o['order_code']) ?></span></li></ol></nav>
  <div class="row" style="justify-content:space-between">
    <h1 style="margin:0">Đơn hàng <?= e($o['order_code']) ?></h1>
    <div class="row">
      <span class="status status--<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span>
      <span class="status status--<?= e($o['payment_status']) ?>"><?= e(payment_status_label($o['payment_status'])) ?></span>
    </div>
  </div>
  <p class="muted small">Đặt lúc <?= e(fmt_datetime($o['created_at'])) ?><?= (int) $o['is_test'] ? ' · Đơn thử nghiệm (môi trường ' . e($o['environment']) . ')' : '' ?></p>

  <?php if ($o['status'] === 'awaiting_payment'): ?>
    <div class="alert alert--warning" role="status">
      <div>Đơn đang chờ thanh toán. Hàng được giữ đến <strong><?= e(fmt_datetime($o['reserved_until'], 'H:i d/m/Y')) ?></strong>.
        <?php if ($o['payment_status'] === 'failed'): ?> Lần thanh toán gần nhất chưa thành công.<?php endif; ?>
        <?php if ($o['payment_status'] === 'pending'): ?> Nếu bạn đã thanh toán, hệ thống sẽ cập nhật khi cổng thanh toán xác nhận.<?php endif; ?>
      </div>
    </div>
  <?php elseif ($o['payment_status'] === 'needs_review'): ?>
    <div class="alert alert--info">Thanh toán của bạn đến sau khi đơn đã hết hạn/hủy. Cửa hàng đang đối soát và sẽ liên hệ để giao hàng hoặc hoàn tiền.</div>
  <?php elseif ($o['payment_status'] === 'refund_pending'): ?>
    <div class="alert alert--info">Đơn đã hủy sau khi thanh toán. Cửa hàng sẽ hoàn tiền cho bạn.</div>
  <?php endif; ?>

  <div class="row" style="margin:14px 0">
    <?php if ($canPay): ?>
      <form method="post" action="<?= e(url('/don-hang/' . $o['order_code'] . '/thanh-toan')) ?>"><?= csrf_field() ?><button class="btn" type="submit" data-submit-once><?= $attempts ? 'Thanh toán lại' : 'Thanh toán ngay' ?> (<?= e(money((int) $o['grand_total'])) ?>)</button></form>
    <?php endif; ?>
    <?php if ($canCancel): ?>
      <form method="post" action="<?= e(url('/don-hang/' . $o['order_code'] . '/huy')) ?>" data-confirm="Bạn chắc chắn muốn hủy đơn <?= e($o['order_code']) ?>?">
        <?= csrf_field() ?><input type="hidden" name="reason" value="Khách hủy trên website"><button class="btn btn--outline" type="submit">Hủy đơn</button></form>
    <?php endif; ?>
  </div>

  <div class="cart-layout">
    <div>
      <section class="card">
        <h2 style="font-size:1.1rem">Sản phẩm</h2>
        <?php foreach ($items as $it): ?>
          <div class="mini-line" style="padding:8px 0;border-bottom:1px solid var(--line)">
            <img src="<?= e(media($it['image_path'])) ?>" alt="">
            <div><?= e($it['product_name']) ?><br><span class="small muted"><?= e($it['variant_name']) ?> · SKU <?= e($it['sku_code']) ?> · <?= e(money((int) $it['unit_price'])) ?> x <?= (int) $it['quantity'] ?></span></div>
            <strong><?= e(money((int) $it['line_total'])) ?></strong>
          </div>
        <?php endforeach; ?>
        <dl class="summary" style="position:static;display:grid;grid-template-columns:1fr auto;gap:6px;margin-top:12px">
          <dt class="muted">Tạm tính</dt><dd style="margin:0;text-align:right"><?= e(money((int) $o['subtotal'])) ?></dd>
          <dt class="muted">Giảm giá <?= $o['coupon_code'] ? '(' . e($o['coupon_code']) . ')' : '' ?></dt><dd style="margin:0;text-align:right">−<?= e(money((int) $o['discount_total'])) ?></dd>
          <dt class="muted">Phí giao hàng</dt><dd style="margin:0;text-align:right"><?= e(money((int) $o['shipping_fee'])) ?></dd>
          <dt><strong>Tổng</strong></dt><dd style="margin:0;text-align:right"><strong style="color:var(--brand)"><?= e(money((int) $o['grand_total'])) ?></strong></dd>
        </dl>
      </section>
      <section class="card">
        <h2 style="font-size:1.1rem">Lịch sử đơn hàng</h2>
        <ol class="timeline">
          <?php foreach ($history as $h): ?>
            <li><strong><?= e(order_status_label($h['to_status'])) ?></strong> <span class="small muted">· <?= e(fmt_datetime($h['created_at'])) ?></span><?php if ($h['note']): ?><br><span class="small muted"><?= e($h['note']) ?></span><?php endif; ?></li>
          <?php endforeach; ?>
        </ol>
      </section>
    </div>
    <aside>
      <section class="card">
        <h2 style="font-size:1.1rem">Giao hàng</h2>
        <p><strong><?= e($o['recipient_name']) ?></strong> · <?= e($o['recipient_phone']) ?><br>
          <?= e(implode(', ', array_filter([$o['address_line'], $o['ward'], $o['district'], $o['province']]))) ?></p>
        <?php if ($o['note']): ?><p class="small muted">Ghi chú: <?= e($o['note']) ?></p><?php endif; ?>
      </section>
      <section class="card">
        <h2 style="font-size:1.1rem">Thanh toán</h2>
        <p><?= $o['payment_method'] === 'cod' ? 'Thanh toán khi nhận hàng (COD)' : 'Thanh toán trực tuyến' ?></p>
        <?php if ($attempts): ?>
          <ul class="small" style="padding-left:18px">
            <?php foreach ($attempts as $a): ?>
              <li><?= e($a['txn_ref']) ?> · <?= e(strtoupper($a['gateway'])) ?><?= $a['environment'] !== 'production' ? ' (' . e($a['environment']) . ')' : '' ?> · <span class="status status--<?= e(['succeeded' => 'paid', 'failed' => 'failed', 'cancelled' => 'cancelled', 'expired' => 'expired'][$a['status']] ?? 'pending') ?>"><?= e(['created' => 'Mới tạo', 'pending' => 'Đang chờ', 'succeeded' => 'Thành công', 'failed' => 'Thất bại', 'cancelled' => 'Đã hủy', 'expired' => 'Hết hạn'][$a['status']]) ?></span></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    </aside>
  </div>
</div>
