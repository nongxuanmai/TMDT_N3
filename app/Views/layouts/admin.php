<?php
$u = auth_user();
$path = '/' . trim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', strlen(App\Core\App::basePath())), '/');
$cur = fn (string $p) => ($path === $p || ($p !== '/admin' && str_starts_with($path, $p))) ? 'aria-current="page"' : '';
$roles = config('permissions.roles');
$reviewCount = can('payments.view') ? (int) App\Core\Database::value("SELECT COUNT(*) FROM orders WHERE payment_status IN ('needs_review','refund_pending')") : 0;
$newContacts = can('contacts.manage') ? (int) App\Core\Database::value("SELECT COUNT(*) FROM contacts WHERE status = 'new'") : 0;
?><!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e(($title ?? 'Quản trị') . ' | Quản trị ' . config('brand.name')) ?></title>
<link rel="icon" href="<?= e(asset('assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/css/admin.css')) ?>">
<style>:root{--brand:<?= e(config('brand.primary')) ?>;--accent:<?= e(config('brand.accent')) ?>}</style>
</head>
<body class="admin" data-base="<?= e(rtrim(url('/'), '/')) ?>" data-viewer-src="<?= e(asset('assets/js/viewer3d.js')) ?>">
<?= App\Core\View::partial('partials/icons') ?>
<a class="skip-link" href="#admin-main">Bỏ qua tới nội dung</a>
<div class="admin-shell">
  <aside class="admin-side" id="admin-side" aria-label="Menu quản trị">
    <div class="admin-side__head">
      <a class="brandmark" href="<?= e(url('/admin')) ?>"><img src="<?= e(asset(config('brand.logo'))) ?>" alt="<?= e(config('brand.name')) ?>"></a>
      <button class="icon-btn admin-side__close" type="button" data-admin-close aria-label="Đóng menu"><?= icon('close') ?></button>
    </div>
    <ul class="admin-nav">
      <li><a href="<?= e(url('/admin')) ?>" <?= $cur('/admin') ?>>Tổng quan</a></li>
      <?php if (can('catalog.manage')): ?>
        <li class="label">Catalog</li>
        <li><a href="<?= e(url('/admin/products')) ?>" <?= $cur('/admin/products') ?>>Sản phẩm & SKU</a></li>
        <li><a href="<?= e(url('/admin/showcase')) ?>" <?= $cur('/admin/showcase') ?>>Trưng bày 3D</a></li>
        <li><a href="<?= e(url('/admin/r/categories')) ?>" <?= $cur('/admin/r/categories') ?>>Danh mục</a></li>
        <li><a href="<?= e(url('/admin/r/brands')) ?>" <?= $cur('/admin/r/brands') ?>>Thương hiệu</a></li>
      <?php endif; ?>
      <?php if (can('content.manage')): ?>
        <li class="label">Nội dung</li>
        <li><a href="<?= e(url('/admin/r/banners')) ?>" <?= $cur('/admin/r/banners') ?>>Banner</a></li>
        <li><a href="<?= e(url('/admin/r/articles')) ?>" <?= $cur('/admin/r/articles') ?>>Bài viết</a></li>
        <li><a href="<?= e(url('/admin/r/coupons')) ?>" <?= $cur('/admin/r/coupons') ?>>Mã giảm giá</a></li>
      <?php endif; ?>
      <?php if (can('orders.manage') || can('payments.view') || can('contacts.manage')): ?>
        <li class="label">Bán hàng</li>
        <?php if (can('orders.manage')): ?><li><a href="<?= e(url('/admin/orders')) ?>" <?= $cur('/admin/orders') ?>>Đơn hàng <?= $reviewCount ? '<span class="count" title="Cần đối soát/hoàn tiền">' . $reviewCount . '</span>' : '' ?></a></li><?php endif; ?>
        <?php if (can('payments.view')): ?><li><a href="<?= e(url('/admin/payments')) ?>" <?= $cur('/admin/payments') ?>>Thanh toán & đối soát</a></li><?php endif; ?>
        <?php if (can('contacts.manage')): ?><li><a href="<?= e(url('/admin/contacts')) ?>" <?= $cur('/admin/contacts') ?>>Liên hệ <?= $newContacts ? '<span class="count">' . $newContacts . '</span>' : '' ?></a></li><?php endif; ?>
      <?php endif; ?>
      <?php if (can('reports.view') || can('users.manage') || can('logs.view')): ?>
        <li class="label">Hệ thống</li>
        <?php if (can('reports.view')): ?><li><a href="<?= e(url('/admin/reports')) ?>" <?= $cur('/admin/reports') ?>>Thống kê</a></li><?php endif; ?>
        <?php if (can('users.manage')): ?><li><a href="<?= e(url('/admin/users')) ?>" <?= $cur('/admin/users') ?>>Tài khoản & quyền</a></li><?php endif; ?>
        <?php if (can('logs.view')): ?><li><a href="<?= e(url('/admin/logs')) ?>" <?= $cur('/admin/logs') ?>>Nhật ký thao tác</a></li><?php endif; ?>
      <?php endif; ?>
      <li class="label">Khác</li>
      <li><a href="<?= e(url('/')) ?>" target="_blank" rel="noopener">Xem website ↗</a></li>
    </ul>
  </aside>
  <div class="admin-backdrop" data-admin-backdrop hidden></div>
  <div class="admin-main">
    <header class="admin-top">
      <button class="icon-btn admin-menu-btn" type="button" aria-controls="admin-side" aria-expanded="false" data-admin-menu aria-label="Mở menu"><?= icon('menu') ?></button>
      <h1><?= e($title ?? 'Quản trị') ?></h1>
      <div class="who">
        <span class="badge badge--gold"><?= e($roles[$u['role']] ?? $u['role']) ?></span>
        <span class="muted"><?= e($u['full_name']) ?></span>
        <form method="post" action="<?= e(url('/dang-xuat')) ?>"><?= csrf_field() ?><button class="btn btn--outline btn--sm" type="submit"><?= icon('logout') ?> Đăng xuất</button></form>
      </div>
    </header>
    <main class="admin-content" id="admin-main">
      <?php $flashes = App\Core\Session::pullFlash(); foreach ($flashes as $f): ?>
        <div class="alert alert--<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>" style="margin-bottom:12px"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
      <?php if (config('payment.mode') === 'mock'): ?><div class="alert alert--warning small" style="margin-bottom:12px">PAYMENT_MODE=mock: giao dịch online là giả lập, được gắn môi trường "mock" và loại khỏi doanh thu thực.</div><?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<div class="toasts" id="toasts" role="status" aria-live="polite"></div>
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/admin.js')) ?>" defer></script>
</body>
</html>
