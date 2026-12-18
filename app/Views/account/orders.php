<div class="container" style="margin-bottom:40px">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/tai-khoan')) ?>">Tài khoản</a></li><li><span aria-current="page">Đơn hàng</span></li></ol></nav>
  <h1>Đơn hàng của tôi</h1>
  <?php if (!$orders): ?>
    <div class="empty"><?= icon('box') ?><h3>Bạn chưa có đơn hàng nào</h3><a class="btn" href="<?= e(url('/san-pham')) ?>">Mua sắm ngay</a></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Mã đơn</th><th>Ngày đặt</th><th>Sản phẩm</th><th>Tổng tiền</th><th>Thanh toán</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
          <tr>
            <td><strong><?= e($o['order_code']) ?></strong><?php if ((int) $o['is_test']): ?><br><span class="badge badge--off">Dữ liệu thử</span><?php endif; ?></td>
            <td class="nowrap"><?= e(fmt_datetime($o['created_at'])) ?></td>
            <td><?= (int) $o['item_count'] ?></td>
            <td class="nowrap"><?= e(money((int) $o['grand_total'])) ?></td>
            <td><?= $o['payment_method'] === 'cod' ? 'COD' : 'Trực tuyến' ?><br><span class="status status--<?= e($o['payment_status']) ?>"><?= e(payment_status_label($o['payment_status'])) ?></span></td>
            <td><span class="status status--<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td>
            <td><a class="btn btn--outline btn--sm" href="<?= e(url('/don-hang/' . $o['order_code'])) ?>">Chi tiết</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
  <?php endif; ?>
</div>
