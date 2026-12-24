<p class="muted">Chọn sản phẩm xuất hiện ở khu trưng bày 3D trang chủ và thứ tự (nhỏ đứng trước). Sản phẩm thứ 1 hiển thị ở banner chính, thứ 2 ở khu xoay theo cuộn.</p>
<form method="post" action="<?= e(url('/admin/showcase')) ?>">
  <?= csrf_field() ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Poster</th><th>Sản phẩm</th><th>File</th><th>Viewer</th><th>Trưng bày</th><th>Thứ tự</th></tr></thead>
    <tbody>
    <?php foreach ($items as $m): ?>
      <tr>
        <td><img class="thumb" src="<?= e(media($m['poster_path'])) ?>" alt=""></td>
        <td><a href="<?= e(url('/admin/products/' . $m['product_id'])) ?>#model"><?= e($m['name']) ?></a><?= $m['status'] !== 'active' ? ' <span class="badge badge--off">' . e(['inactive' => 'Ẩn', 'discontinued' => 'Ngừng bán'][$m['status']] ?? $m['status']) . '</span>' : '' ?></td>
        <td class="small"><code class="showcase-path" title="<?= e($m['glb_path']) ?>"><?= e($m['glb_path']) ?></code></td>
        <td><?= (int) $m['is_enabled'] ? '<span class="badge badge--ok">Bật</span>' : '<span class="badge badge--off">Tắt</span>' ?></td>
        <td><label class="check"><input type="checkbox" name="show[<?= (int) $m['id'] ?>]" value="1" <?= (int) $m['show_in_showcase'] ? 'checked' : '' ?>> Hiện</label></td>
        <td><input class="input" type="number" name="order[<?= (int) $m['id'] ?>]" value="<?= (int) $m['showcase_order'] ?>" min="0" max="999" style="width:90px"></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$items): ?><tr><td colspan="6" class="muted">Chưa có sản phẩm nào gắn mô hình 3D.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <p><button class="btn" type="submit">Lưu thứ tự trưng bày</button></p>
</form>
