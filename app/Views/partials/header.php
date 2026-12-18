<?php
$user = auth_user();
$tree = App\Services\CatalogService::categoryTree();
$cartCount = App\Services\CartService::count();
$brand = config('brand');
$q = isset($_GET['q']) && is_string($_GET['q']) ? $_GET['q'] : '';
?>
<div class="promo-strip">
  <div class="container promo-strip__inner">
    <a href="<?= e(url('/khuyen-mai')) ?>"><?= icon('fire', 'icon icon--xs') ?> Ưu đãi đang diễn ra - giảm đến 20%</a>
    <span class="promo-strip__sep" aria-hidden="true">✦</span>
    <span><?= icon('truck', 'icon icon--xs') ?> Freeship đơn từ <?= e(money(config('shop.free_shipping_threshold'))) ?></span>
    <span class="promo-strip__sep" aria-hidden="true">✦</span>
    <span><?= icon('shield', 'icon icon--xs') ?> Chính hãng · đổi trả 7 ngày</span>
    <span class="promo-strip__sep" aria-hidden="true">✦</span>
    <a href="<?= e(url('/san-pham', ['has3d' => 1])) ?>"><?= icon('cube', 'icon icon--xs') ?> Xem sản phẩm 3D</a>
  </div>
</div>
<header class="site-header" id="top">
  <div class="container header-main">
    <button class="icon-btn menu-toggle" type="button" data-drawer-open aria-controls="drawer" aria-expanded="false" aria-label="Mở menu danh mục"><?= icon('menu') ?></button>
    <a class="logo" href="<?= e(url('/')) ?>" aria-label="<?= e($brand['name']) ?> - trang chủ">
      <img src="<?= e(asset($brand['logo'])) ?>" alt="<?= e($brand['name']) ?>" width="200" height="50">
    </a>
    <div class="search" data-search>
      <form action="<?= e(url('/tim-kiem')) ?>" method="get" role="search">
        <label class="sr-only" for="q">Tìm sản phẩm</label>
        <input id="q" name="q" type="search" placeholder="Tìm sản phẩm, danh mục hay thương hiệu mong muốn…" autocomplete="off" value="<?= e($q) ?>"
               aria-autocomplete="list" aria-controls="suggest-box" aria-expanded="false" maxlength="100">
        <button type="submit" aria-label="Tìm kiếm"><?= icon('search') ?></button>
      </form>
      <div class="suggest" id="suggest-box" role="listbox" aria-label="Gợi ý sản phẩm"></div>
    </div>
    <div class="header-actions">
      <?php if (!empty($brand['hotline'])): ?>
        <a class="hotline" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $brand['hotline'])) ?>"><?= icon('phone') ?><span><small>Hotline</small><strong><?= e($brand['hotline']) ?></strong></span></a>
      <?php endif; ?>
      <?php if ($user): ?>
        <a class="icon-btn" href="<?= e(url('/don-hang')) ?>" aria-label="Đơn hàng của tôi" title="Đơn hàng của tôi"><?= icon('box') ?></a>
        <div class="account-menu" data-dropdown>
          <button class="btn btn--ghost btn--sm" type="button" aria-expanded="false" aria-haspopup="true" data-dropdown-toggle>
            <?= icon('user') ?><span class="account-name"><?= e($user['full_name']) ?></span>
          </button>
          <div class="account-menu__panel" role="menu">
            <a href="<?= e(url('/tai-khoan')) ?>" role="menuitem">Tài khoản của tôi</a>
            <a href="<?= e(url('/don-hang')) ?>" role="menuitem">Đơn hàng của tôi</a>
            <?php if (can('admin.access')): ?><a href="<?= e(url('/admin')) ?>" role="menuitem">Trang quản trị</a><?php endif; ?>
            <form method="post" action="<?= e(url('/dang-xuat')) ?>"><?= csrf_field() ?><button type="submit" role="menuitem"><?= icon('logout') ?> Đăng xuất</button></form>
          </div>
        </div>
      <?php else: ?>
        <a class="icon-btn" href="<?= e(url('/dang-nhap')) ?>" aria-label="Đăng nhập" title="Đăng nhập / Đăng ký"><?= icon('user') ?></a>
      <?php endif; ?>
      <a class="icon-btn" href="<?= e(url('/lien-he')) ?>" aria-label="Hỗ trợ khách hàng" title="Hỗ trợ khách hàng"><?= icon('headset') ?></a>
      <a class="icon-btn" href="<?= e(url('/gio-hang')) ?>" aria-label="Giỏ hàng, <?= (int) $cartCount ?> sản phẩm" data-cart-link>
        <?= icon('bag') ?><span class="cart-count" data-cart-count data-count="<?= (int) $cartCount ?>"><?= (int) $cartCount ?></span>
      </a>
    </div>
  </div>
  <nav class="nav" aria-label="Danh mục sản phẩm">
    <div class="container nav__bar">
      <div class="catmenu" data-dropdown>
        <button class="catmenu__toggle" type="button" aria-expanded="false" aria-haspopup="true" data-dropdown-toggle><?= icon('menu') ?> Danh mục sản phẩm</button>
        <div class="catmenu__panel">
          <ul>
            <?php foreach ($tree as $top): ?>
              <li class="catmenu__item">
                <a href="<?= e(url('/danh-muc/' . $top['slug'])) ?>"><img src="<?= e(media(App\Services\CatalogService::categoryImage($top))) ?>" alt="" width="28" height="28"><?= e($top['name']) ?><?php if ($top['children']): ?><?= icon('right', 'icon icon--xs') ?><?php endif; ?></a>
                <?php if ($top['children']): ?>
                  <div class="catmenu__fly">
                    <?php foreach ($top['children'] as $c): ?>
                      <div>
                        <a class="catmenu__h" href="<?= e(url('/danh-muc/' . $c['slug'])) ?>"><?= e($c['name']) ?></a>
                        <?php foreach ($c['children'] as $cc): ?><a href="<?= e(url('/danh-muc/' . $cc['slug'])) ?>"><?= e($cc['name']) ?></a><?php endforeach; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
            <li class="catmenu__item"><a href="<?= e(url('/thuong-hieu')) ?>"><img src="<?= e(asset('assets/img/favicon.svg')) ?>" alt="" width="28" height="28">Thương hiệu</a></li>
          </ul>
        </div>
      </div>
      <ul class="nav__list">
        <?php foreach ($tree as $top): ?>
          <li class="nav__item">
            <a class="nav__link" href="<?= e(url('/danh-muc/' . $top['slug'])) ?>"<?= $top['children'] ? ' aria-haspopup="true"' : '' ?>><?= e($top['name']) ?><?php if ($top['children']): ?> <?= icon('chev', 'icon chev') ?><?php endif; ?></a>
            <?php if ($top['children']): ?>
              <div class="mega">
                <div class="container mega__inner">
                  <?php foreach ($top['children'] as $c): ?>
                    <div>
                      <h4><a href="<?= e(url('/danh-muc/' . $c['slug'])) ?>"><?= e($c['name']) ?></a></h4>
                      <?php if ($c['children']): ?>
                        <ul><?php foreach ($c['children'] as $cc): ?><li><a href="<?= e(url('/danh-muc/' . $cc['slug'])) ?>"><?= e($cc['name']) ?></a></li><?php endforeach; ?></ul>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
        <li class="nav__item"><a class="nav__link" href="<?= e(url('/san-pham', ['sort' => 'newest'])) ?>">Hàng mới</a></li>
        <li class="nav__item"><a class="nav__link nav__link--hot" href="<?= e(url('/khuyen-mai')) ?>">Ưu đãi</a></li>
        <li class="nav__item"><a class="nav__link" href="<?= e(url('/thuong-hieu')) ?>">Thương hiệu</a></li>
        <li class="nav__item"><a class="nav__link" href="<?= e(url('/bai-viet')) ?>">Tạp chí</a></li>
      </ul>
    </div>
  </nav>
</header>

<div class="drawer" id="drawer" aria-hidden="true">
  <div class="drawer__backdrop" data-drawer-close></div>
  <div class="drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
    <div class="drawer__head">
      <img src="<?= e(asset($brand['logo'])) ?>" alt="" height="34" style="height:34px;width:auto">
      <button class="icon-btn" type="button" data-drawer-close aria-label="Đóng menu"><?= icon('close') ?></button>
    </div>
    <div class="drawer__body">
      <?php foreach ($tree as $top): ?>
        <details>
          <summary><?= e($top['name']) ?> <?= icon('chev', 'icon chev') ?></summary>
          <a class="drawer__link" href="<?= e(url('/danh-muc/' . $top['slug'])) ?>">Tất cả <?= e(mb_strtolower($top['name'])) ?></a>
          <?php foreach ($top['children'] as $c): ?>
            <?php if ($c['children']): ?>
              <details><summary><?= e($c['name']) ?> <?= icon('chev', 'icon chev') ?></summary>
                <a class="drawer__link" href="<?= e(url('/danh-muc/' . $c['slug'])) ?>">Tất cả</a>
                <?php foreach ($c['children'] as $cc): ?><a class="drawer__link" href="<?= e(url('/danh-muc/' . $cc['slug'])) ?>"><?= e($cc['name']) ?></a><?php endforeach; ?>
              </details>
            <?php else: ?>
              <a class="drawer__link" href="<?= e(url('/danh-muc/' . $c['slug'])) ?>"><?= e($c['name']) ?></a>
            <?php endif; ?>
          <?php endforeach; ?>
        </details>
      <?php endforeach; ?>
      <a class="drawer__link" href="<?= e(url('/thuong-hieu')) ?>"><strong>Thương hiệu</strong></a>
      <a class="drawer__link" href="<?= e(url('/khuyen-mai')) ?>"><strong>Ưu đãi</strong></a>
      <a class="drawer__link" href="<?= e(url('/bai-viet')) ?>"><strong>Tạp chí làm đẹp</strong></a>
      <hr style="border:0;border-top:1px solid var(--line)">
      <?php if ($user): ?>
        <a class="drawer__link" href="<?= e(url('/tai-khoan')) ?>">Tài khoản (<?= e($user['full_name']) ?>)</a>
        <a class="drawer__link" href="<?= e(url('/don-hang')) ?>">Đơn hàng của tôi</a>
        <?php if (can('admin.access')): ?><a class="drawer__link" href="<?= e(url('/admin')) ?>">Trang quản trị</a><?php endif; ?>
        <form method="post" action="<?= e(url('/dang-xuat')) ?>" style="padding:8px"><?= csrf_field() ?><button class="btn btn--outline btn--block" type="submit"><?= icon('logout') ?> Đăng xuất</button></form>
      <?php else: ?>
        <div class="row" style="padding:8px"><a class="btn btn--sm" href="<?= e(url('/dang-nhap')) ?>">Đăng nhập</a><a class="btn btn--outline btn--sm" href="<?= e(url('/dang-ky')) ?>">Đăng ký</a></div>
      <?php endif; ?>
    </div>
  </div>
</div>
