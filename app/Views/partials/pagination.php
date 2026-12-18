<?php /** @var App\Core\Paginator $pager */ if ($pager->pages > 1): ?>
<nav class="pagination" aria-label="Phân trang">
  <?php if ($pager->page > 1): ?><a href="<?= e(query_with(['page' => $pager->page - 1])) ?>" rel="prev" aria-label="Trang trước">‹</a><?php endif; ?>
  <?php foreach ($pager->window() as $n): ?>
    <?php if ($n === null): ?><span class="is-gap">…</span>
    <?php elseif ($n === $pager->page): ?><span aria-current="page"><?= $n ?></span>
    <?php else: ?><a href="<?= e(query_with(['page' => $n])) ?>"><?= $n ?></a><?php endif; ?>
  <?php endforeach; ?>
  <?php if ($pager->page < $pager->pages): ?><a href="<?= e(query_with(['page' => $pager->page + 1])) ?>" rel="next" aria-label="Trang sau">›</a><?php endif; ?>
</nav>
<?php endif; ?>
