<form class="toolbar" method="get"><label class="field"><span class="small">Lọc theo hành động (tiền tố)</span><input class="input" name="action" value="<?= e($action) ?>" placeholder="vd: order, product, payment" style="min-width:240px"></label><button class="btn btn--sm" type="submit">Lọc</button></form>
<div class="table-wrap"><table class="table">
  <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Hành động</th><th>Đối tượng</th><th>Chi tiết</th><th>IP</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $l): ?>
    <tr><td class="nowrap small"><?= e(fmt_datetime($l['created_at'], 'H:i:s d/m/Y')) ?></td><td class="small"><?= e($l['email'] ?? 'hệ thống') ?></td><td><code><?= e($l['action']) ?></code></td>
      <td class="small"><?= e($l['entity_type']) ?> <?= $l['entity_id'] ? '#' . (int) $l['entity_id'] : '' ?></td><td><?php if ($l['details']): ?><pre class="json"><?= e($l['details']) ?></pre><?php endif; ?></td><td class="small nowrap"><?= e($l['ip']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:24px">Chưa có nhật ký.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
