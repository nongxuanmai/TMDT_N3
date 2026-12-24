<?php use App\Services\OrderStateMachine as SM; ?>
<form class="toolbar" method="get">
  <label class="field"><span class="small">Tìm</span><input class="input" name="q" value="<?= e($q) ?>" placeholder="Mã đơn, SĐT, email"></label>
  <label class="field"><span class="small">Trạng thái đơn</span><select class="input" name="status"><option value="">Tất cả</option><?php foreach (SM::LABELS as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
  <label class="field"><span class="small">Thanh toán</span><select class="input" name="payment_status"><option value="">Tất cả</option><?php foreach (SM::PAYMENT_LABELS as $k => $v): ?><option value="<?= $k ?>" <?= $pay === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
  <label class="field"><span class="small">Dữ liệu</span><select class="input" name="test"><option value="">Tất cả</option><option value="0" <?= ($_GET['test'] ?? '') === '0' ? 'selected' : '' ?>>Thực</option><option value="1" <?= ($_GET['test'] ?? '') === '1' ? 'selected' : '' ?>>Thử nghiệm</option></select></label>
  <button class="btn btn--sm" type="submit">Lọc</button>
</form>
<div class="table-wrap"><table class="table">
  <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Ngày đặt</th><th class="num">Tổng</th><th>Thanh toán</th><th>Trạng thái</th></tr></thead>
  <tbody>
  <?php foreach ($orders as $o): ?>
    <tr>
      <td class="nowrap"><a href="<?= e(url('/admin/orders/' . $o['id'])) ?>"><strong><?= e($o['order_code']) ?></strong></a><?= (int) $o['is_test'] ? '<br><span class="badge badge--off">Thử nghiệm</span>' : '' ?></td>
      <td style="min-width:140px"><?= e($o['full_name']) ?><br><span class="small muted"><?= e($o['recipient_phone']) ?></span></td>
      <td class="nowrap"><?= e(fmt_datetime($o['created_at'])) ?></td>
      <td class="num"><?= e(money((int) $o['grand_total'])) ?></td>
      <td class="nowrap"><?= $o['payment_method'] === 'cod' ? 'COD' : 'Online' ?><br><span class="status status--<?= e($o['payment_status']) ?>"><?= e(payment_status_label($o['payment_status'])) ?></span></td>
      <td class="nowrap"><span class="status status--<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$orders): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:24px">Không có đơn phù hợp.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
