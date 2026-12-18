<?php $opt = function (array $nodes, int $depth = 0) use (&$opt) { $h = ''; foreach ($nodes as $n) { $h .= '<option value="' . (int) $n['id'] . '"' . ((string) ($_GET['category'] ?? '') === (string) $n['id'] ? ' selected' : '') . '>' . str_repeat('— ', $depth) . e($n['name']) . '</option>' . $opt($n['children'], $depth + 1); } return $h; }; ?>
<form class="toolbar" method="get">
  <label class="field"><span class="small">Tìm</span><input class="input" name="q" value="<?= e($q) ?>" placeholder="Tên, SKU…"></label>
  <label class="field"><span class="small">Trạng thái</span><select class="input" name="status"><option value="">Tất cả</option><?php foreach (['active' => 'Đang bán', 'inactive' => 'Ẩn', 'discontinued' => 'Ngừng bán'] as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
  <label class="field"><span class="small">Danh mục</span><select class="input" name="category"><option value="">Tất cả</option><?= $opt($tree) ?></select></label>
  <button class="btn btn--sm" type="submit">Lọc</button>
  <span class="spacer"></span>
  <a class="btn btn--accent btn--sm" href="<?= e(url('/admin/products/create')) ?>"><?= icon('plus') ?> Thêm sản phẩm</a>
</form>
<div class="table-wrap"><table class="table">
  <thead><tr><th></th><th>Sản phẩm</th><th>Danh mục / Thương hiệu</th><th class="num">Giá từ</th><th class="num">Tồn / giữ</th><th>SKU</th><th>3D</th><th>Trạng thái</th></tr></thead>
  <tbody>
  <?php foreach ($items as $p): ?>
    <tr>
      <td><img class="thumb" src="<?= e(media($p['image'])) ?>" alt=""></td>
      <td><a href="<?= e(url('/admin/products/' . $p['id'])) ?>"><strong><?= e($p['name']) ?></strong></a><br><span class="small muted">#<?= (int) $p['id'] ?> · đã bán <?= (int) $p['sold_count'] ?></span></td>
      <td><?= e($p['category_name']) ?><br><span class="small muted"><?= e($p['brand_name']) ?></span></td>
      <td class="num"><?= e(money((int) $p['min_price'])) ?></td>
      <td class="num"><?= (int) $p['on_hand'] ?> / <?= (int) $p['reserved'] ?></td>
      <td><?= (int) $p['sku_count'] ?></td>
      <td><?= $p['has_model'] === null ? '—' : ((int) $p['has_model'] ? '<span class="badge badge--3d">Bật</span>' : '<span class="badge badge--off">Tắt</span>') ?></td>
      <td><span class="badge <?= ['active' => 'badge--ok', 'inactive' => 'badge--off', 'discontinued' => 'badge--warn'][$p['status']] ?>"><?= ['active' => 'Đang bán', 'inactive' => 'Ẩn', 'discontinued' => 'Ngừng bán'][$p['status']] ?></span></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$items): ?><tr><td colspan="8" class="muted" style="text-align:center;padding:30px">Không có sản phẩm phù hợp.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
