<?php $flashes = App\Core\Session::pullFlash(); if ($flashes): ?>
<div class="container flash-stack">
  <?php foreach ($flashes as $f): ?>
    <div class="alert alert--<?= e(in_array($f['type'], ['success', 'error', 'info', 'warning'], true) ? $f['type'] : 'info') ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>">
      <?= e($f['message']) ?>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
