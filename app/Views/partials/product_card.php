<?php
/** @var array $p dòng từ CatalogService */
$available = (int) $p['available'];
[$stockText, $stockClass] = stock_label($available);
$hasRange = (int) $p['max_price'] > (int) $p['min_price'];
$pct = discount_percent((int) $p['default_price'], $p['default_compare'] !== null ? (int) $p['default_compare'] : null);
$multi = (int) $p['sku_count'] > 1;
$sold = (int) $p['sold_count'];
// Thanh "đã bán": tỉ lệ đã bán / (đã bán + còn lại) - số liệu thật từ CSDL.
$soldRatio = ($sold + $available) > 0 ? max(6, min(100, (int) round($sold * 100 / ($sold + $available)))) : 0;
$freeship = (int) $p['min_price'] >= (int) config('shop.free_shipping_threshold');
$compact = !empty($compact);
?>
<article class="pcard<?= $compact ? ' pcard--compact' : '' ?>">
  <div class="pcard__media">
    <div class="pcard__badges">
      <?php if (!empty($p['model_id'])): ?><span class="badge badge--3d"><?= icon('cube', 'icon icon--xs') ?>3D</span><?php endif; ?>
      <?php if ($available <= 0): ?><span class="badge badge--off">Hết hàng</span><?php endif; ?>
    </div>
    <?php if ($pct > 0): ?><span class="pcard__pct" aria-label="Giảm <?= $pct ?>%">-<?= $pct ?>%</span><?php endif; ?>
    <img src="<?= e(media($p['image'])) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="400" height="400">
    <?php if ($freeship): ?><span class="pcard__ship"><?= icon('truck', 'icon icon--xs') ?> Freeship</span><?php endif; ?>
  </div>
  <div class="pcard__body">
    <span class="pcard__brand"><?= e($p['brand_name']) ?></span>
    <h3 class="pcard__name"><a href="<?= e(url('/san-pham/' . $p['slug'])) ?>"><?= e($p['name']) ?></a></h3>
    <div class="price">
      <span class="price__now<?= $pct > 0 ? ' is-sale' : '' ?>"><?= $hasRange ? 'Từ ' : '' ?><?= e(money((int) $p['min_price'])) ?></span>
      <?php if ($pct > 0 && !$hasRange): ?><span class="price__old"><?= e(money((int) $p['default_compare'])) ?></span><?php endif; ?>
    </div>
    <?php if (!$compact): ?>
    <div class="pcard__sold" title="<?= e($stockText) ?>">
      <div class="soldbar" aria-hidden="true"><span style="width:<?= $soldRatio ?>%"></span></div>
      <span class="pcard__sold-text"><?= $sold > 0 ? 'Đã bán ' . e(number_format($sold, 0, ',', '.')) : 'Hàng mới' ?></span>
      <span class="stock stock--<?= $stockClass ?>"><?= e($stockText) ?></span>
    </div>
    <?php endif; ?>
    <div class="pcard__actions">
      <?php if ($available <= 0): ?>
        <button class="btn btn--light btn--sm btn--block" type="button" disabled>Hết hàng</button>
      <?php elseif ($multi): ?>
        <a class="btn btn--outline btn--sm btn--block" href="<?= e(url('/san-pham/' . $p['slug'])) ?>">Chọn phân loại</a>
      <?php else: ?>
        <form method="post" action="<?= e(url('/gio-hang/them')) ?>" data-add-to-cart>
          <?= csrf_field() ?>
          <input type="hidden" name="sku_id" value="<?= (int) $p['default_sku_id'] ?>">
          <input type="hidden" name="quantity" value="1">
          <button class="btn btn--sm btn--block" type="submit"><?= icon('bag') ?> Thêm vào giỏ</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</article>
