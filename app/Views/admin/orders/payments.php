<form class="toolbar" method="get">
  <label class="field"><span class="small">Trạng thái</span><select class="input" name="status"><option value="">Tất cả</option><?php foreach (['created', 'pending', 'succeeded', 'failed', 'cancelled', 'expired'] as $s): ?><option <?= ($_GET['status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></label>
  <label class="field"><span class="small">Môi trường</span><select class="input" name="env"><option value="">Tất cả</option><?php foreach (['mock', 'sandbox', 'production'] as $s): ?><option <?= ($_GET['env'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></label>
  <label class="check"><input type="checkbox" name="review" value="1" <?= !empty($_GET['review']) ? 'checked' : '' ?>> Chỉ cần đối soát</label>
  <button class="btn btn--sm" type="submit">Lọc</button>
</form>
<div class="toolbar">
  <?php if (can('payments.reconcile')): ?>
    <form method="post" action="<?= e(url('/admin/maintenance/expire')) ?>"><?= csrf_field() ?><button class="btn btn--outline btn--sm" type="submit" title="Đối soát giao dịch pending & hủy giữ hàng đơn quá hạn">Chạy dọn đơn quá hạn</button></form>
  <?php endif; ?>
</div>
<p class="small muted">Chế độ hiện tại: <strong><?= e(App\Payment\PaymentGatewayFactory::describe()) ?></strong> (PAYMENT_MODE=<?= e(App\Payment\PaymentGatewayFactory::mode()) ?>).</p>
<div class="table-wrap"><table class="table">
  <thead><tr><th>Mã GD</th><th>Đơn</th><th>Cổng / MT</th><th class="num">Số tiền</th><th>Trạng thái</th><th>Tạo lúc</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $a): ?>
    <tr>
      <td><?= e($a['txn_ref']) ?><?= (int) $a['needs_review'] ? ' <span class="badge badge--danger">Cần xem</span>' : '' ?></td>
      <td><a href="<?= e(url('/admin/orders/' . $a['order_id'])) ?>"><?= e($a['order_code']) ?></a><br><span class="small muted"><?= e(order_status_label($a['order_status'])) ?> · <?= e(payment_status_label($a['payment_status'])) ?></span></td>
      <td><?= e(strtoupper($a['gateway'])) ?> <span class="badge <?= $a['environment'] === 'production' ? 'badge--ok' : 'badge--warn' ?>"><?= e($a['environment']) ?></span></td>
      <td class="num"><?= e(money((int) $a['amount'])) ?></td>
      <td><?= e($a['status']) ?></td>
      <td class="nowrap small"><?= e(fmt_datetime($a['created_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:24px">Chưa có giao dịch.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
