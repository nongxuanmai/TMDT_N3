<?php
/**
 * Khung viewer 3D: poster 2D luôn hiển thị trước; mô hình chỉ tải khi viewer gần vùng nhìn thấy (app.js).
 * @var array $model  (glb_path, poster_path, yaw_deg, pitch_deg, zoom)
 * @var string $mode  hero|scroll|detail
 * @var string $label
 * @var string|null $fallbackImage
 */
$poster = $model['poster_path'] ?? null;
$posterSrc = $poster && is_file(config('root') . '/public/' . $poster) ? media($poster) : media($fallbackImage ?? null);
?>
<div class="viewer3d" data-viewer
     data-model="<?= e(asset($model['glb_path'])) ?>"
     data-mode="<?= e($mode) ?>"
     data-yaw="<?= (int) $model['yaw_deg'] ?>" data-pitch="<?= (int) $model['pitch_deg'] ?>" data-zoom="<?= e((string) $model['zoom']) ?>"
     data-label="<?= e($label . ' - mô hình 3D, kéo ngang để xoay') ?>">
  <img class="viewer3d__poster" src="<?= e($posterSrc) ?>" alt="<?= e($label) ?>" loading="<?= in_array($mode, ['hero', 'stage'], true) ? 'eager' : 'lazy' ?>">
  <span class="viewer3d__hint" aria-hidden="true">Kéo để xoay 360°</span>
  <div class="viewer3d__tools">
    <button type="button" data-viewer-reset title="Góc nhìn mặc định" aria-label="Đưa về góc nhìn mặc định"><?= icon('reset') ?></button>
    <?php if ($mode === 'detail'): ?>
      <button type="button" data-viewer-zoom="in" title="Phóng to" aria-label="Phóng to"><?= icon('plus') ?></button>
      <button type="button" data-viewer-zoom="out" title="Thu nhỏ" aria-label="Thu nhỏ"><?= icon('minus') ?></button>
    <?php endif; ?>
  </div>
  <div class="viewer3d__status" aria-live="polite"></div>
</div>
