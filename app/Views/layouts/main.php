<?php
/** @var string $content */
$brand = config('brand');
$pageTitle = !empty($title) ? $title . ' | ' . $brand['name'] : $brand['name'] . ' - ' . $brand['tagline'];
?><!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($metaDescription ?? ($brand['name'] . ' - mỹ phẩm chính hãng, tư vấn chăm sóc da, trưng bày sản phẩm 3D.')) ?>">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="icon" href="<?= e(asset('assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
<style>:root{--brand:<?= e($brand['primary']) ?>;--accent:<?= e($brand['accent']) ?>}</style>
</head>
<body id="top" data-base="<?= e(rtrim(url('/'), '/')) ?>" data-viewer-src="<?= e(asset('assets/js/viewer3d.js')) ?>">
<?= App\Core\View::partial('partials/icons') ?>
<a class="skip-link" href="#main">Bỏ qua tới nội dung chính</a>
<?= App\Core\View::partial('partials/header') ?>
<main id="main" tabindex="-1">
  <?= App\Core\View::partial('partials/flash') ?>
  <?= $content ?>
</main>
<?= App\Core\View::partial('partials/footer') ?>
<?= App\Core\View::partial('partials/chat') ?>
<div class="toasts" id="toasts" role="status" aria-live="polite"></div>
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
<script src="<?= e(asset('assets/js/chat.js')) ?>" defer></script>
</body>
</html>
