<?php
use App\Core\View;

// Sân khấu 3D đã nằm trên cùng -> banner trượt bên dưới chỉ dùng ảnh (tránh 2 viewer giống nhau sát nhau).
$heroModel = $spotlight ? null : ($showcase[0] ?? null);
$scrollModel = $showcase[1] ?? ($showcase[0] ?? null);
$link = static fn (?string $l, string $fallback = '/'): string => ($l = (string) ($l ?: $fallback)) !== '' && str_starts_with($l, '/') ? url($l) : $l;
$k = static fn (int $vnd): string => $vnd >= 1000 ? number_format($vnd / 1000, 0, ',', '.') . 'K' : money($vnd);
?>
<!-- ============================================================ SÂN KHẤU 3D (tâm điểm giữa trang) -->
<?php if ($spotlight):
    $sp = $spotlight['product']; $spm = $spotlight['model']; $spSkus = $spotlight['skus'];
    $spSku = $spSkus[0] ?? null;
    $spPct = $spSku ? discount_percent((int) $spSku['price'], $spSku['compare_at_price'] !== null ? (int) $spSku['compare_at_price'] : null) : 0;
    $spAvail = (int) $sp['available'];
    $spFeatures = [];
    foreach (preg_split('/\R/u', (string) ($sp['description'] ?? '')) as $line) {
        if (str_starts_with($line, '- ') && !str_contains($line, 'demo')) { $spFeatures[] = trim(substr($line, 2)); }
    }
    $spFeatures = array_slice($spFeatures, 0, 3);
    $spWord = mb_strtoupper(explode(' ', (string) $sp['brand_name'])[0]);
?>
<section class="stage stage--top" aria-labelledby="stage-title" data-stage>
  <div class="stage__bg" aria-hidden="true" style="--stage-photo:url('<?= e(media('media/stage/veloria-backdrop.jpg')) ?>')"></div>
  <div class="stage__beam" aria-hidden="true"></div>
  <div class="stage__petals" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>

  <div class="container stage__grid">
    <div class="stage__info">
      <span class="stage__eyebrow"><?= icon('cube', 'icon icon--xs') ?> Tâm điểm 3D tuần này</span>
      <h2 id="stage-title"><?= e($sp['name']) ?></h2>
      <p class="stage__lead"><?= e((string) $sp['short_description']) ?></p>
      <?php if ($spFeatures): ?>
        <ol class="stage__features">
          <?php foreach ($spFeatures as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </div>

    <div class="stage__center">
      <div class="stage__word" aria-hidden="true"><?= e($spWord) ?></div>
      <div class="stage__halo" aria-hidden="true"></div>
      <div class="stage__viewer">
        <?= View::partial('partials/viewer', ['model' => ['zoom' => min(1.8, (float) $spm['zoom'] * 1.3)] + $spm, 'mode' => 'stage', 'label' => $sp['name']]) ?>
      </div>
      <div class="stage__pedestal" aria-hidden="true"></div>
      <p class="stage__hint"><?= icon('refresh', 'icon icon--xs') ?> Kéo hoặc vuốt ngang để xoay 360°</p>
    </div>

    <div class="stage__buy">
      <span class="stage__brand"><?= e($sp['brand_name']) ?></span>
      <?php if ($spSku): ?>
        <div class="stage__price">
          <strong><?= e(money((int) $spSku['price'])) ?></strong>
          <?php if ($spPct > 0): ?><s><?= e(money((int) $spSku['compare_at_price'])) ?></s><span class="stage__pct">-<?= $spPct ?>%</span><?php endif; ?>
        </div>
        <?php if (count($spSkus) === 1): ?><span class="stage__variant">Phân loại: <?= e($spSku['variant_name']) ?></span><?php endif; ?>
      <?php endif; ?>
      <div class="stage__stats">
        <span><b><?= e(number_format((int) $sp['sold_count'], 0, ',', '.')) ?></b> đã bán</span>
        <span><b><?= $spAvail > 0 ? e((string) $spAvail) : '0' ?></b> còn lại</span>
        <?php if (!empty($sp['texture'])): ?><span><b><?= e($sp['texture']) ?></b> chất son</span><?php endif; ?>
      </div>
      <div class="stage__actions">
        <?php if ($spAvail <= 0): ?>
          <button class="btn btn--block" type="button" disabled>Tạm hết hàng</button>
        <?php elseif (count($spSkus) === 1): ?>
          <form method="post" action="<?= e(url('/gio-hang/them')) ?>" data-add-to-cart>
            <?= csrf_field() ?>
            <input type="hidden" name="sku_id" value="<?= (int) $spSku['id'] ?>">
            <input type="hidden" name="quantity" value="1">
            <button class="btn btn--accent btn--block stage__cta" type="submit"><?= icon('bag') ?> Thêm vào giỏ</button>
          </form>
        <?php else: ?>
          <a class="btn btn--accent btn--block stage__cta" href="<?= e(url('/san-pham/' . $sp['slug'])) ?>">Chọn phân loại</a>
        <?php endif; ?>
        <a class="btn btn--glass btn--block" href="<?= e(url('/san-pham/' . $sp['slug'])) ?>">Xem chi tiết sản phẩm <?= icon('arrow') ?></a>
      </div>
      <ul class="stage__perks">
        <li><?= icon('shield', 'icon icon--xs') ?> Chính hãng</li>
        <li><?= icon('truck', 'icon icon--xs') ?> Freeship từ <?= e($k((int) config('shop.free_shipping_threshold'))) ?></li>
        <li><?= icon('refresh', 'icon icon--xs') ?> Đổi trả 7 ngày</li>
      </ul>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ HERO: slider + 2 banner phụ -->
<section class="hero">
  <div class="container hero__grid">
    <div class="hero__main" data-slides aria-roledescription="carousel" aria-label="Banner nổi bật">
      <?php $slideIndex = 0; ?>
      <?php if ($heroModel): ?>
        <div class="slide slide--3d is-active" data-slide aria-roledescription="slide" aria-label="Trưng bày 3D">
          <div class="hero__copy">
            <span class="eyebrow">LUMIÈRE BEAUTY · Trưng bày 3D</span>
            <h2 class="hero__title"><?= e($heroModel['name']) ?></h2>
            <p><?= e(str_limit((string) $heroModel['short_description'], 120)) ?></p>
            <div class="hero__ctas">
              <a class="btn" href="<?= e(url('/san-pham/' . $heroModel['slug'])) ?>">Mua ngay · <?= e(money((int) $heroModel['min_price'])) ?></a>
              <button class="btn btn--light" type="button" data-chat-open><?= icon('sparkle') ?> Nhờ tư vấn</button>
            </div>
          </div>
          <div class="hero__stage"><?= View::partial('partials/viewer', ['model' => $heroModel, 'mode' => 'hero', 'label' => $heroModel['name']]) ?></div>
        </div>
        <?php $slideIndex++; ?>
      <?php endif; ?>
      <?php foreach ($heroBanners as $b): ?>
        <a class="slide slide--image<?= $slideIndex === 0 ? ' is-active' : '' ?>" data-slide <?= $slideIndex ? 'hidden' : '' ?> aria-roledescription="slide"
           href="<?= e($link($b['link_url'])) ?>" aria-label="<?= e($b['title'] . ($b['subtitle'] ? ' - ' . $b['subtitle'] : '')) ?>">
          <img src="<?= e(media($b['image'])) ?>" alt="" <?= $slideIndex ? 'loading="lazy"' : 'fetchpriority="high"' ?> width="1200" height="520">
          <?php if (!empty($b['show_text'])): ?><span class="bannertext bannertext--hero"><strong><?= e($b['title']) ?></strong><?php if ($b['subtitle']): ?><span><?= e($b['subtitle']) ?></span><?php endif; ?></span><?php endif; ?>
          <?php if ($b['cta_label']): ?><span class="slide__cta btn btn--sm"><?= e($b['cta_label']) ?> <?= icon('arrow') ?></span><?php endif; ?>
        </a>
        <?php $slideIndex++; ?>
      <?php endforeach; ?>
      <?php if ($slideIndex > 1): ?>
        <button class="hero__nav hero__nav--prev" type="button" data-slide-prev aria-label="Banner trước"><?= icon('left') ?></button>
        <button class="hero__nav hero__nav--next" type="button" data-slide-next aria-label="Banner tiếp theo"><?= icon('right') ?></button>
        <div class="slide-dots" role="group" aria-label="Chọn banner">
          <?php for ($i = 0; $i < $slideIndex; $i++): ?><button type="button" aria-label="Banner <?= $i + 1 ?>" aria-current="<?= $i === 0 ? 'true' : 'false' ?>" data-slide-to="<?= $i ?>"></button><?php endfor; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="hero__side">
      <?php foreach ($sideBanners as $b): ?>
        <a class="side-banner" href="<?= e($link($b['link_url'])) ?>">
          <img src="<?= e(media($b['image'])) ?>" alt="" loading="lazy" width="600" height="300">
          <?php if (!empty($b['show_text'])): ?><span class="bannertext"><strong><?= e($b['title']) ?></strong><?php if ($b['subtitle']): ?><span><?= e($b['subtitle']) ?></span><?php endif; ?></span><?php endif; ?>
          <span class="sr-only"><?= e($b['title'] . ' - ' . $b['subtitle']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ============================================================ CHIẾN DỊCH + ĐẾM NGƯỢC (tới ends_at thật) -->
<?php if ($campaign): ?>
<section class="section--tight">
  <div class="container">
    <div class="campaign" data-countdown-wrap>
      <div class="campaign__copy">
        <span class="campaign__tag"><?= icon('fire', 'icon icon--xs') ?> Đang diễn ra</span>
        <h2><?= e($campaign['title']) ?></h2>
        <p><?= e($campaign['subtitle']) ?></p>
      </div>
      <div class="campaign__timer">
        <span class="campaign__label">Kết thúc sau</span>
        <div class="countdown" data-countdown data-end="<?= (int) (strtotime($campaign['ends_at']) * 1000) ?>" data-now="<?= (int) (microtime(true) * 1000) ?>" role="timer" aria-live="off">
          <span><b data-cd="d">00</b><small>Ngày</small></span>
          <span><b data-cd="h">00</b><small>Giờ</small></span>
          <span><b data-cd="m">00</b><small>Phút</small></span>
          <span><b data-cd="s">00</b><small>Giây</small></span>
        </div>
        <span class="campaign__until small">đến <?= e(date('H:i d/m/Y', strtotime($campaign['ends_at']))) ?></span>
      </div>
      <a class="btn btn--accent campaign__cta" href="<?= e($link($campaign['link_url'], '/khuyen-mai')) ?>"><?= e($campaign['cta_label'] ?: 'Xem ngay') ?> <?= icon('arrow') ?></a>
      <img class="campaign__art" src="<?= e(media($campaign['image'])) ?>" alt="" loading="lazy" width="420" height="200">
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ VOUCHER -->
<?php if ($coupons): ?>
<section class="section--tight">
  <div class="container">
    <div class="rail rail--vouchers" data-rail>
      <button class="rail__btn rail__btn--prev" type="button" data-rail-prev aria-label="Xem mã giảm giá trước"><?= icon('left') ?></button>
      <div class="vouchers rail__track" data-rail-track data-rail-drag role="list" aria-label="Mã giảm giá" tabindex="0">
        <?php foreach ($coupons as $c):
          $condText = ($c['description'] ?: ('Giảm ' . ($c['type'] === 'percent' ? (int) $c['value'] . '%' : money((int) $c['value'])) . ' cho đơn từ ' . money((int) $c['min_subtotal'])))
            . ($c['ends_at'] ? ' · HSD: ' . fmt_date($c['ends_at']) : '');
        ?>
          <div class="voucher" role="listitem">
            <div class="voucher__mark" aria-hidden="true"><span>L</span><small>LUMIÈRE</small></div>
            <div class="voucher__body">
              <div class="voucher__top"><strong class="voucher__code"><?= e($c['code']) ?></strong><button class="voucher__cond" type="button" data-voucher-cond="<?= e($condText) ?>" title="<?= e($condText) ?>">Điều kiện</button></div>
              <strong class="voucher__value">Giảm <?= $c['type'] === 'percent' ? (int) $c['value'] . '%' : e($k((int) $c['value'])) ?></strong>
              <span>Đơn hàng từ <?= e($k((int) $c['min_subtotal'])) ?></span>
              <?php if ($c['max_discount']): ?><span>Giảm tối đa <?= e($k((int) $c['max_discount'])) ?></span><?php endif; ?>
              <div class="voucher__foot">
                <span class="small muted"><?= $c['ends_at'] ? 'HSD: ' . e(fmt_date($c['ends_at'])) : 'Không giới hạn thời gian' ?></span>
                <button class="btn btn--sm voucher__btn" type="button" data-copy="<?= e($c['code']) ?>">Lưu mã</button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <button class="rail__btn rail__btn--next" type="button" data-rail-next aria-label="Xem mã giảm giá tiếp theo"><?= icon('right') ?></button>
    </div>
    <div class="center-link"><a class="link-under" href="<?= e(url('/khuyen-mai')) ?>">Xem tất cả ưu đãi</a></div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ KHÁM PHÁ (tab + dải sản phẩm) -->
<?php if ($exploreTabs): ?>
<section class="hsection">
  <div class="container">
    <div class="hhead"><h2>Khám phá</h2></div>
    <div data-tabs>
      <div class="pilltabs" role="tablist" aria-label="Khám phá theo nhóm">
        <?php foreach ($exploreTabs as $i => $t): ?>
          <button type="button" role="tab" id="tab-<?= e($t['key']) ?>" aria-controls="panel-<?= e($t['key']) ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"><?= e($t['label']) ?></button>
        <?php endforeach; ?>
      </div>
      <?php foreach ($exploreTabs as $i => $t): ?>
        <div class="tabpanel" role="tabpanel" id="panel-<?= e($t['key']) ?>" aria-labelledby="tab-<?= e($t['key']) ?>" <?= $i ? 'hidden' : '' ?>>
          <?= View::partial('partials/product_rail', ['items' => $t['items'], 'label' => $t['label']]) ?>
          <div class="center-link"><a class="link-under" href="<?= e($t['url']) ?>">Xem tất cả <?= e(mb_strtolower($t['label'])) ?></a></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ DANH MỤC HOT -->
<?php if ($hotCategories): ?>
<section class="hsection">
  <div class="container">
    <div class="hhead"><h2>Danh mục hot</h2></div>
    <div class="hotcats">
      <?php foreach ($hotCategories as $c): ?>
        <a class="hotcat" href="<?= e(url('/danh-muc/' . $c['slug'])) ?>">
          <span class="hotcat__ring"><img src="<?= e(media(App\Services\CatalogService::categoryImage($c))) ?>" alt="" loading="lazy" width="96" height="96"></span>
          <span class="hotcat__name"><?= e($c['name']) ?></span>
        </a>
      <?php endforeach; ?>
      <a class="hotcat" href="<?= e(url('/san-pham')) ?>">
        <span class="hotcat__ring hotcat__ring--all"><?= icon('grid') ?></span>
        <span class="hotcat__name">Tất cả</span>
      </a>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ SỰ KIỆN HOT -->
<?php if ($events): ?>
<section class="hsection">
  <div class="container">
    <div class="hhead"><h2>Sự kiện hot</h2><a class="link-more" href="<?= e(url('/khuyen-mai')) ?>">Tất cả ưu đãi <?= icon('right', 'icon icon--xs') ?></a></div>
    <div class="events">
      <?php foreach ($events as $ev): $b = $ev['banner']; ?>
        <div class="event">
          <a class="event__banner" href="<?= e($link($b['link_url'])) ?>">
            <img src="<?= e(media($b['image'])) ?>" alt="" loading="lazy" width="600" height="280">
            <?php if (!empty($b['show_text'])): ?><span class="bannertext"><strong><?= e($b['title']) ?></strong><?php if ($b['subtitle']): ?><span><?= e($b['subtitle']) ?></span><?php endif; ?></span><?php endif; ?>
            <span class="sr-only"><?= e($b['title'] . ' - ' . $b['subtitle']) ?></span>
          </a>
          <?php if ($ev['items']): ?>
            <div class="event__items">
              <?php foreach ($ev['items'] as $p) { echo View::partial('partials/product_card', ['p' => $p]); } ?>
            </div>
          <?php endif; ?>
          <a class="link-more event__more" href="<?= e($link($b['link_url'])) ?>"><?= e($b['cta_label'] ?: 'Xem thêm') ?> <?= icon('right', 'icon icon--xs') ?></a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ TRƯNG BÀY 3D THEO CUỘN -->
<?php if ($scrollModel): ?>
<section class="showcase" aria-labelledby="showcase-title">
  <div class="container showcase__track" data-scroll-section data-showcase>
    <div class="showcase__sticky">
      <div class="showcase__stage" data-showcase-stage>
        <?= View::partial('partials/viewer', ['model' => $scrollModel, 'mode' => 'scroll', 'label' => $scrollModel['name']]) ?>
      </div>
      <div class="showcase__info">
        <span class="eyebrow">Trưng bày 3D</span>
        <h2 id="showcase-title" data-showcase-name><?= e($scrollModel['name']) ?></h2>
        <p class="lead muted" data-showcase-desc><?= e($scrollModel['short_description']) ?></p>
        <ol class="showcase__steps" data-showcase-steps>
          <li class="is-active"><strong>Cuộn để xoay</strong><br><span class="small muted">Sản phẩm xoay theo tiến trình cuộn của riêng khu này.</span></li>
          <li><strong>Kéo hoặc vuốt ngang</strong><br><span class="small muted">Tự quan sát mọi góc; nút ↺ đưa về góc mặc định.</span></li>
          <li><strong data-showcase-price><?= e(money((int) $scrollModel['min_price'])) ?></strong><br><a class="link-more" data-showcase-link href="<?= e(url('/san-pham/' . $scrollModel['slug'])) ?>">Xem chi tiết & mua <?= icon('arrow') ?></a></li>
        </ol>
        <div class="showcase__progress" aria-hidden="true"><span></span></div>
        <?php if (count($showcase) > 1): ?>
          <div class="showcase__tabs" role="group" aria-label="Chọn sản phẩm trưng bày">
            <?php foreach ($showcase as $m): ?>
              <button type="button" aria-pressed="<?= (int) $m['id'] === (int) $scrollModel['id'] ? 'true' : 'false' ?>"
                      data-showcase-pick='<?= e(json_attr([
                          'model' => asset($m['glb_path']), 'poster' => media($m['poster_path']), 'name' => $m['name'],
                          'desc' => $m['short_description'], 'price' => money((int) $m['min_price']), 'url' => url('/san-pham/' . $m['slug']),
                          'yaw' => (int) $m['yaw_deg'], 'pitch' => (int) $m['pitch_deg'], 'zoom' => (float) $m['zoom'],
                      ])) ?>'>
                <img src="<?= e(media($m['poster_path'])) ?>" alt="" loading="lazy"><?= e(str_limit($m['name'], 26)) ?>
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ THƯƠNG HIỆU NỔI BẬT -->
<?php if ($brandBlocks): ?>
<section class="hsection">
  <div class="container">
    <div class="hhead"><h2>Thương hiệu nổi bật</h2><a class="link-more" href="<?= e(url('/thuong-hieu')) ?>">Tất cả thương hiệu <?= icon('right', 'icon icon--xs') ?></a></div>
    <div class="brandzone<?= $brandBanner ? '' : ' brandzone--nobanner' ?>" data-tabs>
      <?php if ($brandBanner): ?>
        <a class="brandzone__banner" href="<?= e($link($brandBanner['link_url'], '/thuong-hieu')) ?>">
          <img src="<?= e(media($brandBanner['image'])) ?>" alt="" loading="lazy" width="400" height="760">
          <span class="sr-only"><?= e($brandBanner['title']) ?></span>
        </a>
      <?php endif; ?>
      <div class="brandzone__main">
        <div class="brandtabs" role="tablist" aria-label="Chọn thương hiệu">
          <?php foreach ($brandBlocks as $i => $bb): $bid = 'brand-' . (int) $bb['brand']['id']; ?>
            <button type="button" role="tab" id="tab-<?= $bid ?>" aria-controls="panel-<?= $bid ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>">
              <span class="brandtabs__name"><?= e($bb['brand']['name']) ?></span><small><?= (int) $bb['total'] ?> sản phẩm</small>
            </button>
          <?php endforeach; ?>
        </div>
        <?php foreach ($brandBlocks as $i => $bb): $bid = 'brand-' . (int) $bb['brand']['id']; ?>
          <div class="tabpanel" role="tabpanel" id="panel-<?= $bid ?>" aria-labelledby="tab-<?= $bid ?>" <?= $i ? 'hidden' : '' ?>>
            <div class="pgrid pgrid--4">
              <?php foreach ($bb['items'] as $p) { echo View::partial('partials/product_card', ['p' => $p]); } ?>
            </div>
            <div class="center-link"><a class="link-under" href="<?= e(url('/thuong-hieu/' . $bb['brand']['slug'])) ?>">Xem tất cả <?= (int) $bb['total'] ?> sản phẩm <?= e($bb['brand']['name']) ?></a></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ XU HƯỚNG / GỢI Ý TÌM KIẾM -->
<?php if ($trends['items']): ?>
<section class="section--tight">
  <div class="container">
    <div class="trends">
      <div class="trends__head">
        <h2><?= e($trends['label']) ?></h2>
        <?php if ($trends['note']): ?><span class="small muted"><?= e($trends['note']) ?></span><?php endif; ?>
      </div>
      <div class="trends__list">
        <?php foreach ($trends['items'] as $t): ?>
          <a class="trend" href="<?= e($t['url']) ?>">
            <img src="<?= e(media($t['image'])) ?>" alt="" loading="lazy" width="44" height="44">
            <span><?= e(mb_convert_case($t['term'], MB_CASE_TITLE)) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ KHỐI THEO DANH MỤC -->
<?php foreach ($sections as $sec): $c = $sec['category']; ?>
<section class="hsection">
  <div class="container">
    <div class="hhead">
      <h2><?= e($c['name']) ?></h2>
      <a class="link-more" href="<?= e(url('/danh-muc/' . $c['slug'])) ?>">Xem tất cả <?= (int) $sec['total'] ?> sản phẩm <?= icon('right', 'icon icon--xs') ?></a>
    </div>
    <?= View::partial('partials/product_rail', ['items' => $sec['items'], 'label' => $c['name']]) ?>
  </div>
</section>
<?php endforeach; ?>

<!-- ============================================================ DEAL XINH YÊU -->
<?php if ($dealTabs): ?>
<section class="hsection hsection--deal">
  <div class="container">
    <div class="hhead hhead--center"><h2>Deal xinh yêu</h2></div>
    <div data-tabs>
      <div class="pilltabs pilltabs--center" role="tablist" aria-label="Nhóm deal">
        <?php foreach ($dealTabs as $i => $t): ?>
          <button type="button" role="tab" id="tab-<?= e($t['key']) ?>" aria-controls="panel-<?= e($t['key']) ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"><?= e($t['label']) ?></button>
        <?php endforeach; ?>
      </div>
      <?php foreach ($dealTabs as $i => $t): ?>
        <div class="tabpanel" role="tabpanel" id="panel-<?= e($t['key']) ?>" aria-labelledby="tab-<?= e($t['key']) ?>" <?= $i ? 'hidden' : '' ?>>
          <div class="pgrid pgrid--5">
            <?php foreach ($t['items'] as $p) { echo View::partial('partials/product_card', ['p' => $p]); } ?>
          </div>
          <div class="center-link"><a class="btn btn--outline" href="<?= e($t['url']) ?>">Xem thêm <?= icon('right', 'icon icon--xs') ?></a></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ TẠP CHÍ -->
<?php if ($articles): ?>
<section class="hsection">
  <div class="container">
    <div class="hhead"><h2>Tạp chí làm đẹp</h2><a class="link-more" href="<?= e(url('/bai-viet')) ?>">Đọc thêm <?= icon('right', 'icon icon--xs') ?></a></div>
    <div class="grid grid--3">
      <?php foreach ($articles as $a): ?>
        <article class="acard">
          <a href="<?= e(url('/bai-viet/' . $a['slug'])) ?>"><img src="<?= e(media($a['cover_image'])) ?>" alt="" loading="lazy"></a>
          <div class="acard__body"><span class="badge badge--gold"><?= e($a['topic']) ?></span><h3><a href="<?= e(url('/bai-viet/' . $a['slug'])) ?>"><?= e($a['title']) ?></a></h3><p class="small muted"><?= e(str_limit($a['excerpt'], 120)) ?></p></div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section--tight">
  <div class="container policies">
    <div class="policy"><?= icon('truck') ?><div><strong>Giao hàng toàn quốc</strong><span>Miễn phí từ <?= e(money(config('shop.free_shipping_threshold'))) ?></span></div></div>
    <div class="policy"><?= icon('shield') ?><div><strong>Chính hãng 100%</strong><span>Nguồn gốc rõ ràng</span></div></div>
    <div class="policy"><?= icon('refresh') ?><div><strong>Đổi trả 7 ngày</strong><span>Theo chính sách cửa hàng</span></div></div>
    <div class="policy"><?= icon('headset') ?><div><strong>Hỗ trợ tận tâm</strong><span><?= e(config('brand.hotline')) ?></span></div></div>
  </div>
</section>
