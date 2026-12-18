<?php $action = $row ? url('/admin/r/' . $c['name'] . '/' . $row['id']) : url('/admin/r/' . $c['name']); ?>
<p><a href="<?= e(url('/admin/r/' . $c['name'])) ?>">← <?= e($c['label']) ?></a></p>
<form class="card form" method="post" enctype="multipart/form-data" action="<?= e($action) ?>" style="max-width:860px">
  <?= csrf_field() ?>
  <?php foreach ($c['fields'] as $k => $f):
      $val = old($k, $row[$k] ?? ($f['default'] ?? ''));
      $req = !empty($f['required']) ? ' required' : '';
      $max = isset($f['max']) ? ' maxlength="' . (int) $f['max'] . '"' : ''; ?>
    <?php if ($f['type'] === 'checkbox'): ?>
      <label class="check"><input type="checkbox" name="<?= e($k) ?>" value="1" <?= (int) $val ? 'checked' : '' ?>> <?= e($f['label']) ?></label>
    <?php else: ?>
      <label class="field<?= has_error($k) ?>"><span><?= e($f['label']) ?><?= !empty($f['required']) ? ' *' : '' ?></span>
        <?php if ($f['type'] === 'textarea'): ?>
          <textarea name="<?= e($k) ?>" rows="<?= (int) ($f['rows'] ?? 4) ?>"<?= $req . $max ?>><?= e($val) ?></textarea>
        <?php elseif ($f['type'] === 'select'): ?>
          <select name="<?= e($k) ?>"><?php foreach ($f['options'] as $ov => $ol): ?><option value="<?= e((string) $ov) ?>" <?= (string) $val === (string) $ov ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?></select>
        <?php elseif ($f['type'] === 'image'): ?>
          <?php if (!empty($row[$k])): ?><img src="<?= e(media($row[$k])) ?>" alt="" style="max-width:220px;border-radius:10px;margin-bottom:6px"><?php endif; ?>
          <input type="file" name="<?= e($k) ?>" accept="image/jpeg,image/png,image/webp"<?= $req && empty($row[$k]) ? ' required' : '' ?>>
          <span class="field__hint">JPG/PNG/WEBP ≤ <?= round(config('uploads.image_max_bytes') / 1048576) ?> MB<?= !empty($row[$k]) ? ' - để trống nếu giữ ảnh cũ' : '' ?></span>
        <?php elseif ($f['type'] === 'datetime'): ?>
          <input type="datetime-local" name="<?= e($k) ?>" value="<?= e($val ? date('Y-m-d\TH:i', strtotime((string) $val)) : '') ?>">
        <?php elseif ($f['type'] === 'number'): ?>
          <input type="number" name="<?= e($k) ?>" value="<?= e((string) $val) ?>"<?= $req ?>>
        <?php else: ?>
          <input name="<?= e($k) ?>" value="<?= e((string) $val) ?>"<?= $req . $max ?>>
        <?php endif; ?>
        <?= field_error($k) ?>
      </label>
    <?php endif; ?>
  <?php endforeach; ?>
  <div class="row"><button class="btn" type="submit">Lưu</button><a class="btn btn--ghost" href="<?= e(url('/admin/r/' . $c['name'])) ?>">Hủy</a></div>
</form>
