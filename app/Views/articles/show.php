<article class="container" style="margin-bottom:40px">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/bai-viet')) ?>">Tạp chí làm đẹp</a></li><li><span aria-current="page"><?= e(str_limit($a['title'], 50)) ?></span></li></ol></nav>
  <div class="prose" style="margin:0 auto">
    <span class="badge badge--gold"><?= e($a['topic']) ?></span>
    <h1 style="margin-top:10px"><?= e($a['title']) ?></h1>
    <p class="muted small"><?= e(fmt_date($a['published_at'])) ?><?= $a['author'] ? ' · ' . e($a['author']) : '' ?></p>
    <img src="<?= e(media($a['cover_image'])) ?>" alt="" width="900" height="560" style="border-radius:18px;margin:16px 0">
    <?= nl2p($a['content']) ?>
  </div>
  <?php if ($more): ?>
    <section class="section"><h2>Bài viết khác</h2>
      <div class="grid grid--3"><?php foreach ($more as $m): ?>
        <article class="acard"><a href="<?= e(url('/bai-viet/' . $m['slug'])) ?>"><img src="<?= e(media($m['cover_image'])) ?>" alt="" loading="lazy"></a><div class="acard__body"><h3><a href="<?= e(url('/bai-viet/' . $m['slug'])) ?>"><?= e($m['title']) ?></a></h3></div></article>
      <?php endforeach; ?></div>
    </section>
  <?php endif; ?>
</article>
