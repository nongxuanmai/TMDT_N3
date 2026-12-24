<div class="container" style="margin-bottom:40px">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/')) ?>">Trang chủ</a></li><li><span aria-current="page">Tạp chí làm đẹp</span></li></ol></nav>
  <h1>Tạp chí làm đẹp</h1>
  <?php if (!empty($topics)): ?>
    <div class="pilltabs" role="navigation" aria-label="Lọc theo chủ đề" style="margin-bottom:18px">
      <a href="<?= e(url('/bai-viet')) ?>" <?= $topic === '' ? 'aria-current="page"' : '' ?>>Tất cả</a>
      <?php foreach ($topics as $t): ?>
        <a href="<?= e(url('/bai-viet', ['topic' => $t])) ?>" <?= $topic === $t ? 'aria-current="page"' : '' ?>><?= e($t) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if (!$items): ?><div class="empty">Chưa có bài viết.</div><?php endif; ?>
  <div class="grid grid--3">
    <?php foreach ($items as $a): ?>
      <article class="acard">
        <a href="<?= e(url('/bai-viet/' . $a['slug'])) ?>"><img src="<?= e(media($a['cover_image'])) ?>" alt="" loading="lazy"></a>
        <div class="acard__body"><div style="margin-bottom:4px"><?php if (!empty($a['topic'])): ?><span class="badge badge--gold"><?= e($a['topic']) ?></span> <?php endif; ?><span class="small muted"><?= e(fmt_date($a['published_at'])) ?></span></div>
          <h3><a href="<?= e(url('/bai-viet/' . $a['slug'])) ?>"><?= e($a['title']) ?></a></h3><p class="small muted"><?= e(str_limit($a['excerpt'], 140)) ?></p></div>
      </article>
    <?php endforeach; ?>
  </div>
  <?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
</div>
