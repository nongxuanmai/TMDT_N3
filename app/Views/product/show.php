<?php
use App\Services\CatalogService;

$L = CatalogService::ATTR_LABELS;
$skus = $p['skus'];
$default = $skus[0] ?? null;
$discontinued = $p['status'] === 'discontinued';
$totalAvail = array_sum(array_map(fn ($s) => (int) $s['available'], $skus));
$firstImage = $p['images'][0]['path'] ?? null;
?>
<div class="container">
  <nav class="breadcrumb" aria-label="Đường dẫn">
    <ol>
      <li><a href="<?= e(url('/')) ?>">Trang chủ</a></li>
      <?php foreach ($crumbs as $c): ?><li><a href="<?= e(url('/danh-muc/' . $c['slug'])) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?>
      <li><span aria-current="page"><?= e(str_limit($p['name'], 50)) ?></span></li>
    </ol>
  </nav>

  <div class="pdp" data-pdp>
    <div class="gallery" data-gallery>
      <div class="gallery__main" data-gallery-main>
        <img src="<?= e(media($firstImage)) ?>" alt="<?= e($p['name']) ?>" data-gallery-image width="800" height="800" <?= $p['model'] ? 'hidden' : '' ?>>
        <?php if ($p['model']): ?>
          <div data-gallery-3d style="position:absolute;inset:0">
            <?= App\Core\View::partial('partials/viewer', ['model' => $p['model'], 'mode' => 'detail', 'label' => $p['name'], 'fallbackImage' => $firstImage]) ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="gallery__thumbs" role="group" aria-label="Ảnh sản phẩm">
        <?php if ($p['model']): ?>
          <button type="button" class="thumb-3d" aria-current="true" data-thumb-3d aria-label="Xem mô hình 3D"><?= icon('cube') ?></button>
        <?php endif; ?>
        <?php foreach ($p['images'] as $i => $img): ?>
          <button type="button" data-thumb="<?= e(media($img['path'])) ?>" aria-current="<?= !$p['model'] && $i === 0 ? 'true' : 'false' ?>" aria-label="Ảnh <?= $i + 1 ?>">
            <img src="<?= e(media($img['path'])) ?>" alt="" loading="lazy">
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="pdp__info">
      <a class="pdp__brand" href="<?= e(url('/thuong-hieu/' . $p['brand_slug'])) ?>"><?= e($p['brand_name']) ?></a>
      <h1><?= e($p['name']) ?></h1>
      <div class="row small muted">
        <span>Đã bán <?= (int) $p['sold_count'] ?></span>
        <span>·</span><span>Xuất xứ thương hiệu: <?= e($p['brand_origin']) ?></span>
        <?php if ($p['model']): ?><span class="badge badge--3d">Có mô hình 3D</span><?php endif; ?>
      </div>
      <p style="margin-top:12px"><?= e($p['short_description']) ?></p>
      <?php if (!empty($p['source_url']) && preg_match('#^https?://#i', $p['source_url'])): ?>
        <p class="small muted">Nguồn thông tin &amp; hình ảnh: <a href="<?= e($p['source_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e(preg_replace('#^www\.#', '', (string) parse_url($p['source_url'], PHP_URL_HOST))) ?></a></p>
      <?php endif; ?>

      <?php if ($discontinued): ?>
        <div class="alert alert--warning" role="status">Sản phẩm đã <strong>ngừng kinh doanh</strong>. Bạn có thể tham khảo các sản phẩm tương tự bên dưới.</div>
      <?php endif; ?>

      <?php if ($default): ?>
      <div class="pdp__price" aria-live="polite">
        <div class="price">
          <span class="price__now" data-v-price><?= e(money((int) $default['price'])) ?></span>
          <span class="price__old" data-v-compare <?= (int) $default['compare_at_price'] > (int) $default['price'] ? '' : 'hidden' ?>><?= e(money((int) $default['compare_at_price'])) ?></span>
          <span class="badge badge--sale" data-v-discount <?= (int) $default['compare_at_price'] > (int) $default['price'] ? '' : 'hidden' ?>>-<?= discount_percent((int) $default['price'], $default['compare_at_price'] !== null ? (int) $default['compare_at_price'] : null) ?>%</span>
        </div>
        <?php [$st, $sc] = stock_label((int) $default['available']); ?>
        <div class="small" style="margin-top:4px">SKU: <span data-v-sku><?= e($default['sku_code']) ?></span> · <span class="stock stock--<?= $sc ?>" data-v-stock><?= e($st) ?></span></div>
      </div>

      <form method="post" action="<?= e(url('/gio-hang/them')) ?>" data-add-to-cart data-variant-form>
        <?= csrf_field() ?>
        <script type="application/json" data-variants><?= json_attr($variants) ?></script>
        <?php if (count($skus) > 1): ?>
          <fieldset style="border:0;padding:0;margin:0">
            <legend class="small" style="font-weight:600">Phân loại: <span data-v-name><?= e($default['variant_name']) ?></span></legend>
            <div class="variants">
              <?php foreach ($skus as $i => $s): ?>
                <div class="variant">
                  <input type="radio" name="sku_id" id="sku-<?= (int) $s['id'] ?>" value="<?= (int) $s['id'] ?>" <?= $i === 0 ? 'checked' : '' ?>>
                  <label for="sku-<?= (int) $s['id'] ?>"><?= e($s['variant_name']) ?><small><?= e(money((int) $s['price'])) ?><?= (int) $s['available'] <= 0 ? ' · hết hàng' : '' ?></small></label>
                </div>
              <?php endforeach; ?>
            </div>
          </fieldset>
        <?php else: ?>
          <input type="hidden" name="sku_id" value="<?= (int) $default['id'] ?>">
        <?php endif; ?>
        <div class="buy-row">
          <div class="qty" data-qty>
            <button type="button" data-qty-dec aria-label="Giảm số lượng">−</button>
            <label class="sr-only" for="qty">Số lượng</label>
            <input id="qty" type="number" name="quantity" value="1" min="1" max="<?= (int) config('shop.max_qty') ?>" inputmode="numeric">
            <button type="button" data-qty-inc aria-label="Tăng số lượng">+</button>
          </div>
          <button class="btn" type="submit" data-buy-btn <?= $discontinued || (int) $default['available'] <= 0 ? 'disabled' : '' ?>><?= icon('bag') ?> <span data-buy-label><?= $discontinued ? 'Ngừng kinh doanh' : ((int) $default['available'] <= 0 ? 'Hết hàng' : 'Thêm vào giỏ') ?></span></button>
          <button class="btn btn--accent" type="submit" name="redirect" value="checkout" data-buynow-btn data-no-ajax <?= $discontinued || (int) $default['available'] <= 0 ? 'disabled' : '' ?>>Mua ngay</button>
        </div>
      </form>
      <?php endif; ?>

      <ul class="perks">
        <li><?= icon('truck') ?> Miễn phí giao hàng cho đơn từ <?= e(money(config('shop.free_shipping_threshold'))) ?></li>
        <li><?= icon('shield') ?> Thanh toán COD hoặc trực tuyến (<?= e(App\Payment\PaymentGatewayFactory::describe()) ?>)</li>
        <li><?= icon('sparkle') ?> <button class="btn btn--ghost btn--sm" type="button" data-chat-open data-chat-prompt="Sản phẩm <?= e($p['name']) ?> có hợp với da của mình không?">Hỏi trợ lý về sản phẩm này</button></li>
      </ul>

      <div class="attr-list">
        <?php foreach (['skin_type', 'concern', 'free_from'] as $k): foreach ($p['attributes'][$k] ?? [] as $v): ?>
          <a class="chip" href="<?= e(url('/san-pham', [['skin_type' => 'skin', 'concern' => 'concern', 'free_from' => 'free'][$k] => [$v]])) ?>"><?= e($L[$k][$v] ?? $v) ?></a>
        <?php endforeach; endforeach; ?>
      </div>
    </div>
  </div>

  <div class="tabs" data-tabs>
    <div class="tabs__list" role="tablist" aria-label="Thông tin sản phẩm">
      <button role="tab" id="tab-desc" aria-controls="panel-desc" aria-selected="true">Mô tả</button>
      <button role="tab" id="tab-ing" aria-controls="panel-ing" aria-selected="false" tabindex="-1">Thành phần</button>
      <button role="tab" id="tab-use" aria-controls="panel-use" aria-selected="false" tabindex="-1">Cách dùng</button>
      <button role="tab" id="tab-warn" aria-controls="panel-warn" aria-selected="false" tabindex="-1">Lưu ý</button>
    </div>
    <div class="tabs__panel prose" role="tabpanel" id="panel-desc" aria-labelledby="tab-desc"><?= nl2p($p['description']) ?: '<p class="muted">Đang cập nhật.</p>' ?></div>
    <div class="tabs__panel prose" role="tabpanel" id="panel-ing" aria-labelledby="tab-ing" hidden>
      <?php if (!empty($p['attributes']['key_ingredient'])): ?><p><strong>Hoạt chất chính:</strong> <?= e(implode(', ', $p['attributes']['key_ingredient'])) ?></p><?php endif; ?>
      <?= $p['ingredients'] ? '<p>' . e($p['ingredients']) . '</p>' : '<p class="muted">Chưa có dữ liệu thành phần.</p>' ?>
    </div>
    <div class="tabs__panel prose" role="tabpanel" id="panel-use" aria-labelledby="tab-use" hidden><?= nl2p($p['usage_instructions']) ?: '<p class="muted">Đang cập nhật.</p>' ?></div>
    <div class="tabs__panel prose" role="tabpanel" id="panel-warn" aria-labelledby="tab-warn" hidden>
      <?= $p['warnings'] ? '<div class="notice-box">' . nl2p($p['warnings']) . '</div>' : '<p class="muted">Chưa có cảnh báo được nhập cho sản phẩm này.</p>' ?>
      <p class="small muted">Thông tin trên dựa theo dữ liệu nhà sản xuất cung cấp cho cửa hàng, không thay thế tư vấn y khoa.</p>
    </div>
  </div>

  <?php if ($related): ?>
    <section class="section">
      <div class="section-head"><h2>Sản phẩm liên quan</h2></div>
      <div class="scroller"><?php foreach ($related as $r) { echo App\Core\View::partial('partials/product_card', ['p' => $r]); } ?></div>
    </section>
  <?php endif; ?>
</div>
