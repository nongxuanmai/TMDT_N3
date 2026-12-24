<?php
$attemptLabels = ['created' => 'Mới tạo', 'pending' => 'Đang chờ', 'succeeded' => 'Thành công', 'failed' => 'Thất bại', 'cancelled' => 'Đã hủy', 'expired' => 'Hết hạn'];
$hasReview = $o['payment_status'] === 'needs_review' || array_filter($attempts, fn ($a) => (int) $a['needs_review']);
?>
<p><a href="<?= e(url('/admin/orders')) ?>">← Danh sách đơn</a></p>
<div class="row" style="margin-bottom:14px">
  <span class="status status--<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span>
  <span class="status status--<?= e($o['payment_status']) ?>"><?= e(payment_status_label($o['payment_status'])) ?></span>
  <span class="badge">Kho: <?= e(['reserved' => 'đang giữ', 'committed' => 'đã trừ', 'released' => 'đã hoàn/giải phóng'][$o['stock_state']]) ?></span>
  <?= (int) $o['is_test'] ? '<span class="badge badge--off">Dữ liệu thử nghiệm (' . e($o['environment']) . ')</span>' : '<span class="badge badge--ok">Dữ liệu thực</span>' ?>
</div>

<?php if ($hasReview && can('payments.reconcile')): ?>
<section class="card" style="border-color:var(--warning)">
  <h2 style="font-size:1.1rem">Cần đối soát</h2>
  <?php foreach ($attempts as $a): if ((int) $a['needs_review']): ?><p class="small">⚠ <?= e($a['txn_ref']) ?>: <?= e($a['review_note']) ?></p><?php endif; endforeach; ?>
  <form class="row" method="post" action="<?= e(url('/admin/orders/' . $o['id'] . '/resolve')) ?>" data-confirm="Xác nhận thao tác đối soát?">
    <?= csrf_field() ?>
    <select class="input" name="action" style="width:auto" aria-label="Hành động">
      <?php if ($o['payment_status'] === 'needs_review'): ?><option value="accept">Nhận tiền, khôi phục đơn (nếu còn hàng)</option><option value="refund">Không giao - chuyển chờ hoàn tiền</option><?php endif; ?>
      <?php if ($o['payment_status'] === 'paid'): ?><option value="clear_duplicate">Đã xử lý hoàn tiền phần thanh toán trùng</option><?php endif; ?>
    </select>
    <input class="input" name="note" maxlength="300" placeholder="Ghi chú" style="width:260px">
    <button class="btn btn--sm" type="submit">Thực hiện</button>
  </form>
</section>
<?php endif; ?>
<?php if ($o['payment_status'] === 'refund_pending' && can('payments.reconcile')): ?>
  <form class="card row" method="post" action="<?= e(url('/admin/orders/' . $o['id'] . '/resolve')) ?>" data-confirm="Xác nhận đã hoàn tiền cho khách (thực hiện ngoài hệ thống)?">
    <?= csrf_field() ?><input type="hidden" name="action" value="refunded"><span>Đơn đang <strong>chờ hoàn tiền</strong>. Sau khi hoàn tiền qua cổng/ngân hàng:</span>
    <input class="input" name="note" maxlength="300" placeholder="Mã giao dịch hoàn tiền" style="width:240px"><button class="btn btn--sm" type="submit">Xác nhận đã hoàn tiền</button>
  </form>
<?php endif; ?>

<div class="admin-grid-2">
  <div>
    <section class="card">
      <h2 style="font-size:1.1rem">Sản phẩm (giá tại thời điểm đặt)</h2>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Sản phẩm</th><th>SKU</th><th class="num">Đơn giá</th><th class="num">SL</th><th class="num">Thành tiền</th></tr></thead>
        <tbody><?php foreach ($items as $it): ?><tr><td><?= e($it['product_name']) ?><br><span class="small muted"><?= e($it['variant_name']) ?></span></td><td class="nowrap"><?= e($it['sku_code']) ?></td><td class="num"><?= e(money((int) $it['unit_price'])) ?></td><td class="num"><?= (int) $it['quantity'] ?></td><td class="num"><?= e(money((int) $it['line_total'])) ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
      <p class="text-right" style="margin-top:10px">Tạm tính <?= e(money((int) $o['subtotal'])) ?> · Giảm <?= e(money((int) $o['discount_total'])) ?><?= $o['coupon_code'] ? ' (' . e($o['coupon_code']) . ')' : '' ?> · Ship <?= e(money((int) $o['shipping_fee'])) ?> · <strong>Tổng <?= e(money((int) $o['grand_total'])) ?></strong></p>
    </section>

    <section class="card">
      <h2 style="font-size:1.1rem">Các lần thanh toán</h2>
      <?php if (!$attempts): ?><p class="muted">Không có (đơn COD hoặc khách chưa bấm thanh toán).</p><?php endif; ?>
      <?php if ($attempts): ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Mã GD merchant</th><th>Cổng / MT</th><th class="num">Số tiền</th><th>Trạng thái</th><th>Mã cổng</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($attempts as $a): ?>
          <tr>
            <td><?= e($a['txn_ref']) ?><br><span class="small muted"><?= e(fmt_datetime($a['created_at'], 'H:i:s d/m')) ?> → hạn <?= e(fmt_datetime($a['expires_at'], 'H:i')) ?></span></td>
            <td><?= e(strtoupper($a['gateway'])) ?><br><span class="badge <?= $a['environment'] === 'production' ? 'badge--ok' : 'badge--warn' ?>"><?= e($a['environment']) ?></span></td>
            <td class="num"><?= e(money((int) $a['amount'])) ?></td>
            <td><?= e($attemptLabels[$a['status']]) ?><?= (int) $a['needs_review'] ? ' <span class="badge badge--danger">Cần xem</span>' : '' ?></td>
            <td class="small">RC <?= e($a['response_code'] ?? '-') ?> · TS <?= e($a['transaction_status'] ?? '-') ?><br><?= e($a['gateway_txn_no'] ?? '') ?> <?= e($a['bank_code'] ?? '') ?></td>
            <td><?php if (can('payments.reconcile')): ?><form method="post" action="<?= e(url('/admin/payments/' . $a['id'] . '/reconcile')) ?>"><?= csrf_field() ?><button class="btn btn--outline btn--sm" type="submit" title="Truy vấn trạng thái chính thức từ cổng">Đối soát</button></form><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </section>

    <?php if ($events): ?>
    <section class="card">
      <h2 style="font-size:1.1rem">Sự kiện thanh toán / đối soát</h2>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Thời gian</th><th>Nguồn</th><th>Chữ ký</th><th>Kết quả</th><th>Chi tiết</th></tr></thead>
        <tbody><?php foreach ($events as $ev): ?>
          <tr><td class="nowrap small"><?= e(fmt_datetime($ev['created_at'], 'H:i:s d/m')) ?></td><td><?= e($ev['source']) ?></td>
            <td><?= $ev['signature_valid'] === null ? '—' : ((int) $ev['signature_valid'] ? '<span class="badge badge--ok">Hợp lệ</span>' : '<span class="badge badge--danger">Sai</span>') ?></td>
            <td><code><?= e($ev['outcome']) ?></code></td><td class="small"><?= e($ev['message']) ?><?php if ($ev['payload']): ?><details><summary>payload</summary><pre class="json"><?= e($ev['payload']) ?></pre></details><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    </section>
    <?php endif; ?>
  </div>

  <div>
    <section class="card">
      <h2 style="font-size:1.1rem">Xử lý đơn</h2>
      <?php if ($next): ?>
        <form class="form" method="post" action="<?= e(url('/admin/orders/' . $o['id'] . '/status')) ?>" data-confirm="Cập nhật trạng thái đơn?">
          <?= csrf_field() ?>
          <label class="field"><span>Chuyển sang</span><select name="to"><?php foreach ($next as $to): ?><option value="<?= e($to) ?>"><?= e(order_status_label($to)) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>Ghi chú</span><input name="note" maxlength="300"></label>
          <button class="btn" type="submit">Cập nhật</button>
          <p class="small muted">Hủy đơn sẽ hoàn/giải phóng tồn kho đúng 1 lần; đơn đã thanh toán chuyển sang "Chờ hoàn tiền".</p>
        </form>
      <?php else: ?><p class="muted">Đơn ở trạng thái cuối, không còn bước xử lý.</p><?php endif; ?>
    </section>
    <section class="card">
      <h2 style="font-size:1.1rem">Khách & giao hàng</h2>
      <p><strong><?= e($o['full_name']) ?></strong> · <?= e($o['email']) ?></p>
      <p>Người nhận: <?= e($o['recipient_name']) ?> · <?= e($o['recipient_phone']) ?><br><?= e(implode(', ', array_filter([$o['address_line'], $o['ward'], $o['district'], $o['province']]))) ?></p>
      <?php if ($o['note']): ?><p class="small">Ghi chú: <?= e($o['note']) ?></p><?php endif; ?>
      <?php if ($o['reserved_until']): ?><p class="small muted">Giữ hàng đến: <?= e(fmt_datetime($o['reserved_until'], 'H:i d/m/Y')) ?></p><?php endif; ?>
    </section>
    <section class="card">
      <h2 style="font-size:1.1rem">Lịch sử</h2>
      <ol class="timeline">
        <?php foreach ($history as $h): ?>
          <li><strong><?= e(order_status_label($h['to_status'])) ?></strong> <span class="small muted"><?= e(fmt_datetime($h['created_at'])) ?> · <?= e($h['actor_type']) ?><?= $h['actor_name'] ? ' ' . e($h['actor_name']) : '' ?></span><?php if ($h['note']): ?><br><span class="small"><?= e($h['note']) ?></span><?php endif; ?></li>
        <?php endforeach; ?>
      </ol>
    </section>
  </div>
</div>
