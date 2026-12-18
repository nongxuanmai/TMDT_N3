<div class="container">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/')) ?>">Trang chủ</a></li><li><span aria-current="page">Thương hiệu</span></li></ol></nav>
  <h1>Thương hiệu</h1>
  <?php if (!$brands): ?><div class="empty">Chưa có thương hiệu.</div><?php endif; ?>
  <div class="brand-grid" style="margin-bottom:40px">
    <?php foreach ($brands as $b): ?>
      <a class="brand-tile" href="<?= e(url('/thuong-hieu/' . $b['slug'])) ?>">
        <img src="<?= e(media($b['logo'])) ?>" alt="<?= e($b['name']) ?>" loading="lazy" width="320" height="140">
        <strong><?= e($b['name']) ?></strong>
        <span class="small muted"><?= e($b['origin']) ?> · <?= (int) $b['product_count'] ?> sản phẩm</span>
        <span class="small muted"><?= e(str_limit($b['description'], 90)) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
