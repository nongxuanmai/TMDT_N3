<?php $c = $cart; $max = (int) config('shop.max_qty'); ?>
<div class="container">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/')) ?>">Trang chủ</a></li><li><span aria-current="page">Giỏ hàng</span></li></ol></nav>
  <h1>Giỏ hàng</h1>
  <?php foreach ($c['warnings'] as $w): ?><div class="alert alert--warning" style="margin-bottom:8px" role="alert"><?= e($w) ?></div><?php endforeach; ?>

  <?php if (!$c['lines']): ?>
    <div class="empty" style="margin-bottom:40px">
      <?= icon('bag') ?>
      <h3>Giỏ hàng đang trống</h3>
      <p class="muted">Khám phá sản phẩm hoặc nhờ trợ lý gợi ý theo làn da của bạn.</p>
      <div class="row" style="justify-content:center"><a class="btn" href="<?= e(url('/san-pham')) ?>">Tiếp tục mua sắm</a><button class="btn btn--outline" type="button" data-chat-open>Nhờ tư vấn</button></div>
    </div>
  <?php else: ?>
  <div class="cart-layout">
    <div class="card" style="padding-top:6px">
      <?php foreach ($c['lines'] as $l): ?>
        <div class="cart-line">
          <a href="<?= e(url('/san-pham/' . $l['slug'])) ?>"><img src="<?= e(media($l['image'])) ?>" alt="" loading="lazy"></a>
          <div>
            <a class="cart-line__name" href="<?= e(url('/san-pham/' . $l['slug'])) ?>"><?= e($l['name']) ?></a>
            <div class="small muted"><?= (int) $l['variant_count'] > 1 ? 'Phân loại: ' . e($l['variant_name']) . ' · ' : '' ?>SKU <?= e($l['sku_code']) ?></div>
            <div class="price small"><span class="price__now" style="font-size:.95rem"><?= e(money((int) $l['price'])) ?></span>
              <?php if ((int) $l['compare_at_price'] > (int) $l['price']): ?><span class="price__old"><?= e(money((int) $l['compare_at_price'])) ?></span><?php endif; ?></div>
            <?php if (!$l['stock_ok']): ?><div class="stock stock--out"><?= (int) $l['available'] > 0 ? 'Chỉ còn ' . (int) $l['available'] : 'Hết hàng' ?></div><?php endif; ?>
          </div>
          <div class="cart-line__side">
            <form method="post" action="<?= e(url('/gio-hang/cap-nhat')) ?>" class="row" data-cart-update>
              <?= csrf_field() ?><input type="hidden" name="sku_id" value="<?= (int) $l['id'] ?>">
              <div class="qty" data-qty>
                <button type="button" data-qty-dec aria-label="Giảm">−</button>
                <label class="sr-only" for="q<?= (int) $l['id'] ?>">Số lượng</label>
                <input id="q<?= (int) $l['id'] ?>" type="number" name="quantity" value="<?= (int) $l['quantity'] ?>" min="0" max="<?= $max ?>" data-autosubmit-qty>
                <button type="button" data-qty-inc aria-label="Tăng">+</button>
              </div>
              <noscript><button class="btn btn--sm btn--light" type="submit">Cập nhật</button></noscript>
            </form>
            <strong><?= e(money((int) $l['line_total'])) ?></strong>
            <form method="post" action="<?= e(url('/gio-hang/xoa')) ?>"><?= csrf_field() ?><input type="hidden" name="sku_id" value="<?= (int) $l['id'] ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= icon('trash') ?> Xóa</button></form>
          </div>
        </div>
      <?php endforeach; ?>
      <div class="row" style="margin-top:14px"><a class="link-more" href="<?= e(url('/san-pham')) ?>">← Tiếp tục mua sắm</a></div>
    </div>

    <aside class="card summary" aria-label="Tóm tắt đơn hàng">
      <h2 style="font-size:1.2rem">Tóm tắt</h2>
      <form method="post" action="<?= e(url('/gio-hang/ma-giam-gia')) ?>" class="row" style="margin-bottom:12px;flex-wrap:nowrap">
        <?= csrf_field() ?>
        <label class="sr-only" for="coupon">Mã giảm giá</label>
        <input class="input" id="coupon" name="coupon_code" size="1" placeholder="Mã giảm giá" value="<?= e($c['coupon_code'] ?? '') ?>" maxlength="40" style="text-transform:uppercase;min-width:0;flex:1">
        <?php if ($c['coupon'] || !empty($c['coupon_code'])): ?><button class="btn btn--light btn--sm" name="action" value="remove" type="submit">Bỏ</button><?php else: ?><button class="btn btn--outline btn--sm" type="submit">Áp dụng</button><?php endif; ?>
      </form>
      <div class="saved-coupons" data-saved-coupons hidden></div>
      <?php if ($c['coupon_error']): ?><div class="alert alert--error small" style="margin-bottom:10px"><?= e($c['coupon_error']) ?></div><?php endif; ?>
      <dl>
        <dt>Tạm tính (<?= (int) $c['count'] ?> sản phẩm)</dt><dd><?= e(money($c['subtotal'])) ?></dd>
        <dt>Giảm giá<?= $c['coupon'] ? ' (' . e($c['coupon']['code']) . ')' : '' ?></dt><dd><?= $c['discount'] ? '−' . e(money($c['discount'])) : '0₫' ?></dd>
        <dt>Phí giao hàng</dt><dd><?= $c['shipping'] ? e(money($c['shipping'])) : 'Miễn phí' ?></dd>
        <div class="total" style="display:contents"><dt>Tổng cộng</dt><dd><?= e(money($c['total'])) ?></dd></div>
      </dl>
      <?php $left = $c['free_shipping_threshold'] - ($c['subtotal'] - $c['discount']); if ($c['shipping'] && $left > 0): ?>
        <p class="small muted" style="margin:0">Mua thêm <?= e(money($left)) ?> để được miễn phí giao hàng</p>
        <div class="ship-progress"><span style="width:<?= min(100, (int) round(100 * ($c['subtotal'] - $c['discount']) / max(1, $c['free_shipping_threshold']))) ?>%"></span></div>
      <?php endif; ?>
      <?php if ($c['can_checkout']): ?>
        <a class="btn btn--block" href="<?= e(url('/thanh-toan')) ?>">Tiến hành đặt hàng</a>
      <?php else: ?>
        <button class="btn btn--block" type="button" disabled>Vui lòng điều chỉnh giỏ hàng</button>
      <?php endif; ?>
      <p class="small muted" style="margin-top:10px">Giá, khuyến mãi và tồn kho được kiểm tra lại tại thời điểm đặt hàng.</p>
    </aside>
  </div>
  <?php endif; ?>
</div>
