<div class="toolbar"><span class="muted"><?= (int) $pager->total ?> mục</span><span class="spacer"></span>
  <a class="btn btn--accent btn--sm" href="<?= e(url('/admin/r/' . $c['name'] . '/create')) ?>"><?= icon('plus') ?> Thêm <?= e(mb_strtolower($c['label'])) ?></a></div>
<div class="table-wrap"><table class="table">
  <thead><tr><?php foreach ($c['list'] as $k => $label): $isNumCol = in_array($k, ['value', 'min_subtotal', 'sort_order'], true); ?><th<?= $isNumCol ? ' class="num"' : '' ?>><?= e($label) ?></th><?php endforeach; ?><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <?php foreach ($c['list'] as $k => $label): $val = $r[$k] ?? ''; $isDate = str_ends_with($k, '_at'); $isNum = in_array($k, ['value', 'min_subtotal', 'sort_order'], true); ?>
        <td<?= $isNum ? ' class="num"' : ($isDate ? ' class="nowrap"' : '') ?>>
          <?php if (str_starts_with($k, 'is_')): ?><?= (int) $val ? '<span class="badge badge--ok">Có</span>' : '<span class="badge badge--off">Không</span>' ?>
          <?php elseif ($isDate): ?><?= e(fmt_datetime($val)) ?>
          <?php elseif ($k === 'name' && $c['name'] === 'categories' && $r['parent_id']): ?>— <?= e($val) ?>
          <?php elseif (in_array($k, ['value', 'min_subtotal'], true) && !($k === 'value' && ($r['type'] ?? '') === 'percent')): ?><?= e(money((int) $val)) ?>
          <?php elseif ($k === 'value' && ($r['type'] ?? '') === 'percent'): ?><?= (int) $val ?>%
          <?php else: ?><?= e(str_limit((string) $val, 70)) ?><?php endif; ?>
        </td>
      <?php endforeach; ?>
      <td class="nowrap">
        <a class="btn btn--outline btn--sm" href="<?= e(url('/admin/r/' . $c['name'] . '/' . $r['id'])) ?>">Sửa</a>
        <form class="inline-form" method="post" action="<?= e(url('/admin/r/' . $c['name'] . '/' . $r['id'] . '/delete')) ?>" data-confirm="Xóa mục này?"><?= csrf_field() ?><button class="btn btn--ghost btn--sm" type="submit">Xóa</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="<?= count($c['list']) + 1 ?>" class="muted" style="text-align:center;padding:24px">Chưa có dữ liệu.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
