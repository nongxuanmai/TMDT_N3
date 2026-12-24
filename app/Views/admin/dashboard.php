<div class="kpis">
  <?php if (isset($ordersToday)): ?>
    <div class="kpi"><span>Đơn hôm nay</span><strong><?= (int) $ordersToday ?></strong></div>
    <div class="kpi"><span>Chờ xử lý</span><strong><?= (int) $pendingOrders ?></strong><small>Chờ xác nhận + đã xác nhận</small></div>
    <div class="kpi"><span>Chờ thanh toán</span><strong><?= (int) $awaitingPayment ?></strong><small>Đang giữ hàng</small></div>
    <div class="kpi"><span>Cần đối soát</span><strong style="color:<?= $needsReview ? 'var(--warning)' : 'inherit' ?>"><?= (int) $needsReview ?></strong><small><a href="<?= e(url('/admin/payments', ['review' => 1])) ?>">Xem giao dịch</a></small></div>
    <div class="kpi"><span>Liên hệ mới</span><strong><?= (int) $newContacts ?></strong></div>
  <?php endif; ?>
  <?php if (isset($revenue30)): ?>
    <div class="kpi"><span>Doanh thu thực 30 ngày</span><strong><?= e(money($revenue30)) ?></strong><small>Đơn hoàn tất, không gồm dữ liệu thử</small></div>
    <div class="kpi"><span>Dữ liệu thử 30 ngày</span><strong class="muted"><?= e(money($revenue30Test)) ?></strong><small>Đơn demo / mock / sandbox</small></div>
  <?php endif; ?>
  <?php if (isset($productCount)): ?>
    <div class="kpi"><span>Sản phẩm đang bán</span><strong><?= (int) $productCount ?></strong><small><?= (int) $modelCount ?> có mô hình 3D</small></div>
  <?php endif; ?>
</div>
<div class="admin-grid-2">
  <?php if (isset($recentOrders)): ?>
  <section class="card">
    <div class="row" style="justify-content:space-between"><h2 style="font-size:1.1rem;margin:0">Đơn gần đây</h2><a class="link-more" href="<?= e(url('/admin/orders')) ?>">Tất cả</a></div>
    <div class="table-wrap" style="margin-top:10px"><table class="table">
      <thead><tr><th>Mã</th><th>Khách</th><th class="num">Tổng</th><th>Trạng thái</th></tr></thead>
      <tbody><?php foreach ($recentOrders as $o): ?>
        <tr><td class="nowrap"><a href="<?= e(url('/admin/orders/' . $o['id'])) ?>"><?= e($o['order_code']) ?></a><?= (int) $o['is_test'] ? ' <span class="badge badge--off">thử</span>' : '' ?></td><td><?= e($o['full_name']) ?></td><td class="num"><?= e(money((int) $o['grand_total'])) ?></td>
          <td class="nowrap"><span class="status status--<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span></td></tr>
      <?php endforeach; ?></tbody></table></div>
  </section>
  <?php endif; ?>
  <?php if (isset($lowStock)): ?>
  <section class="card">
    <h2 style="font-size:1.1rem">Sắp hết hàng (≤ 5)</h2>
    <?php if (!$lowStock): ?><p class="muted">Không có SKU nào sắp hết.</p><?php endif; ?>
    <ul style="padding-left:18px">
      <?php foreach ($lowStock as $s): ?>
        <li><a href="<?= e(url('/admin/products/' . $s['product_id'])) ?>#skus"><?= e($s['name']) ?></a> · <?= e($s['variant_name']) ?> (<?= e($s['sku_code']) ?>): còn <strong><?= (int) $s['stock_on_hand'] - (int) $s['stock_reserved'] ?></strong><?= (int) $s['stock_reserved'] ? ' (giữ ' . (int) $s['stock_reserved'] . ')' : '' ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>
