<?php $labels = ['new' => 'Mới', 'processing' => 'Đang xử lý', 'resolved' => 'Đã xử lý']; ?>
<form class="toolbar" method="get"><label class="field"><span class="small">Trạng thái</span><select class="input" name="status" data-autosubmit><option value="">Tất cả</option><?php foreach ($labels as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label></form>
<div class="grid" style="gap:12px">
  <?php foreach ($rows as $c): ?>
    <article class="card">
      <div class="row" style="justify-content:space-between"><strong><?= e($c['subject']) ?></strong><span class="badge <?= $c['status'] === 'new' ? 'badge--warn' : ($c['status'] === 'resolved' ? 'badge--ok' : '') ?>"><?= e($labels[$c['status']]) ?></span></div>
      <p class="small muted"><?= e($c['name']) ?> · <?= e($c['email']) ?><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?> · <?= e(fmt_datetime($c['created_at'])) ?></p>
      <p style="white-space:pre-wrap"><?= e($c['message']) ?></p>
      <form class="row" method="post" action="<?= e(url('/admin/contacts/' . $c['id'])) ?>">
        <?= csrf_field() ?>
        <select class="input" name="status" style="width:auto" aria-label="Trạng thái"><?php foreach ($labels as $k => $v): ?><option value="<?= $k ?>" <?= $c['status'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
        <input class="input" name="staff_note" maxlength="500" placeholder="Ghi chú nội bộ" value="<?= e($c['staff_note'] ?? '') ?>" style="max-width:340px">
        <button class="btn btn--sm" type="submit">Lưu</button>
        <?php if ($c['staff']): ?><span class="small muted">Xử lý bởi <?= e($c['staff']) ?></span><?php endif; ?>
      </form>
    </article>
  <?php endforeach; ?>
  <?php if (!$rows): ?><div class="empty">Không có liên hệ.</div><?php endif; ?>
</div>
<?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
