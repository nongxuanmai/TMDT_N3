<form class="toolbar" method="get">
  <label class="field"><span class="small">Từ ngày</span><input class="input" type="date" name="from" value="<?= e($from) ?>"></label>
  <label class="field"><span class="small">Đến ngày</span><input class="input" type="date" name="to" value="<?= e($to) ?>"></label>
  <label class="check"><input type="checkbox" name="include_test" value="1" <?= $includeTest ? 'checked' : '' ?>> Bao gồm dữ liệu thử nghiệm</label>
  <button class="btn btn--sm" type="submit">Xem</button>
</form>
<div class="alert alert--info small" style="margin-bottom:14px">
  <div><strong>Định nghĩa doanh thu:</strong> tổng giá trị (sau giảm giá, gồm phí giao) của các đơn <em>Hoàn tất</em>, tính theo ngày hoàn tất. Không tính đơn hủy/hết hạn.
    <?= $includeTest ? '<strong>Đang BAO GỒM dữ liệu thử nghiệm</strong> (đơn demo, thanh toán mock/sandbox, môi trường dev).' : 'Mặc định LOẠI dữ liệu thử nghiệm (đơn demo, mock/sandbox, môi trường dev).' ?></div>
</div>
<div class="kpis">
  <div class="kpi"><span>Doanh thu ghi nhận</span><strong><?= e(money((int) $summary['revenue'])) ?></strong><small><?= (int) $summary['orders'] ?> đơn hoàn tất</small></div>
  <div class="kpi"><span>Đã thu online (chưa hủy)</span><strong><?= e(money($paidOnline)) ?></strong><small>Theo ngày thanh toán</small></div>
  <div class="kpi"><span>Tổng giảm giá</span><strong><?= e(money((int) $summary['discounts'])) ?></strong></div>
  <div class="kpi"><span>Phí giao hàng thu</span><strong><?= e(money((int) $summary['shipping'])) ?></strong></div>
</div>
<div class="admin-grid-2">
  <section class="card">
    <h2 style="font-size:1.1rem">Doanh thu theo ngày</h2>
    <?php if (!$daily): ?><p class="muted">Không có đơn hoàn tất trong khoảng này<?= $includeTest ? '' : ' (thử bật "Bao gồm dữ liệu thử nghiệm" để xem dữ liệu demo)' ?>.</p><?php else: ?>
      <div class="bar-chart" role="img" aria-label="Biểu đồ doanh thu theo ngày">
        <?php foreach ($daily as $d): ?><div class="bar" style="height:<?= max(2, (int) round(100 * (int) $d['revenue'] / $max)) ?>%" title="<?= e(fmt_date($d['d']) . ': ' . money((int) $d['revenue']) . ' (' . $d['orders'] . ' đơn)') ?>"><span><?= e(date('d/m', strtotime($d['d']))) ?></span></div><?php endforeach; ?>
      </div>
      <div class="table-wrap" style="margin-top:30px"><table class="table"><thead><tr><th>Ngày</th><th class="num">Số đơn</th><th class="num">Doanh thu</th></tr></thead>
        <tbody><?php foreach ($daily as $d): ?><tr><td><?= e(fmt_date($d['d'])) ?></td><td class="num"><?= (int) $d['orders'] ?></td><td class="num"><?= e(money((int) $d['revenue'])) ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>
  <div>
    <section class="card"><h2 style="font-size:1.1rem">Top sản phẩm</h2>
      <?php if (!$top): ?><p class="muted">Chưa có dữ liệu.</p><?php endif; ?>
      <ol><?php foreach ($top as $t): ?><li><?= e($t['product_name']) ?> - <?= (int) $t['qty'] ?> sp · <?= e(money((int) $t['total'])) ?></li><?php endforeach; ?></ol></section>
    <section class="card"><h2 style="font-size:1.1rem">Đơn tạo trong kỳ theo trạng thái</h2>
      <ul><?php foreach ($statusCounts as $s): ?><li><?= e(order_status_label($s['status'])) ?>: <?= (int) $s['n'] ?></li><?php endforeach; ?></ul></section>
  </div>
</div>
