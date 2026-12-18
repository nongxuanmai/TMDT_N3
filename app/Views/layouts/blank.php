<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(($title ?? '') . ' | ' . config('brand.name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
<style>:root{--brand:<?= e(config('brand.primary')) ?>;--accent:<?= e(config('brand.accent')) ?>}</style>
</head>
<body>
<?= App\Core\View::partial('partials/icons') ?>
<main id="main"><?= App\Core\View::partial('partials/flash') ?><?= $content ?></main>
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
</body>
</html>
