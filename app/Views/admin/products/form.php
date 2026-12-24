<?php
use App\Services\CatalogService;

$p = $product;
$v = fn (string $k, $d = '') => old($k, $p[$k] ?? $d);
$L = CatalogService::ATTR_LABELS;
$opt = function (array $nodes, int $depth = 0) use (&$opt, $v) { $h = ''; foreach ($nodes as $n) { $h .= '<option value="' . (int) $n['id'] . '"' . ((string) $v('category_id') === (string) $n['id'] ? ' selected' : '') . '>' . str_repeat('— ', $depth) . e($n['name']) . '</option>' . $opt($n['children'], $depth + 1); } return $h; };
$action = $p ? url('/admin/products/' . $p['id']) : url('/admin/products');
?>
<p><a href="<?= e(url('/admin/products')) ?>">← Danh sách sản phẩm</a><?php if ($p): ?> · <a href="<?= e(url('/san-pham/' . $p['slug'])) ?>" target="_blank" rel="noopener">Xem trên website ↗</a><?php endif; ?></p>
<form class="card form" method="post" action="<?= e($action) ?>">
  <?= csrf_field() ?>
  <h2 style="font-size:1.1rem">Thông tin sản phẩm</h2>
  <div class="form-grid">
    <label class="field<?= has_error('name') ?>"><span>Tên sản phẩm *</span><input name="name" required maxlength="200" value="<?= e($v('name')) ?>"><?= field_error('name') ?></label>
    <label class="field<?= has_error('slug') ?>"><span>Slug (để trống = tự tạo)</span><input name="slug" maxlength="220" value="<?= e($v('slug')) ?>"><?= field_error('slug') ?></label>
    <label class="field<?= has_error('category_id') ?>"><span>Danh mục *</span><select name="category_id" required><option value="">— Chọn —</option><?= $opt($tree) ?></select><?= field_error('category_id') ?></label>
    <label class="field<?= has_error('brand_id') ?>"><span>Thương hiệu *</span><select name="brand_id" required><option value="">— Chọn —</option><?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (string) $v('brand_id') === (string) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select><?= field_error('brand_id') ?></label>
    <label class="field"><span>Kết cấu</span><select name="texture"><option value="">—</option><?php foreach ($textures as $k => $t): ?><option value="<?= e($k) ?>" <?= $v('texture') === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>Trạng thái</span><select name="status"><?php foreach (['active' => 'Đang bán', 'inactive' => 'Ẩn (không hiển thị)', 'discontinued' => 'Ngừng bán (vẫn xem được, không mua được)'] as $k => $t): ?><option value="<?= $k ?>" <?= $v('status', 'active') === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
  </div>
  <label class="check"><input type="checkbox" name="is_featured" value="1" <?= $v('is_featured') ? 'checked' : '' ?>> Sản phẩm nổi bật (trang chủ)</label>
  <label class="field"><span>Mô tả ngắn</span><textarea name="short_description" maxlength="500" rows="2"><?= e($v('short_description')) ?></textarea></label>
  <label class="field"><span>Mô tả chi tiết (văn bản thuần: "## " tiêu đề, "- " gạch đầu dòng)</span><textarea name="description" rows="6"><?= e($v('description')) ?></textarea></label>
  <div class="form-grid">
    <label class="field"><span>Thành phần</span><textarea name="ingredients" rows="4"><?= e($v('ingredients')) ?></textarea></label>
    <label class="field"><span>Cách dùng</span><textarea name="usage_instructions" rows="4"><?= e($v('usage_instructions')) ?></textarea></label>
  </div>
  <label class="field"><span>Cảnh báo / lưu ý (hiển thị cho khách và dùng cho trợ lý tư vấn)</span><textarea name="warnings" rows="3"><?= e($v('warnings')) ?></textarea></label>
  <fieldset class="card" style="padding:14px"><legend><strong>Thuộc tính (dùng cho bộ lọc & trợ lý AI)</strong></legend>
    <?php foreach (['skin_type' => 'Loại da phù hợp', 'concern' => 'Vấn đề da', 'free_from' => 'Không chứa'] as $key => $label): ?>
      <p class="small" style="margin:8px 0 4px"><strong><?= e($label) ?></strong></p>
      <div class="checks-grid"><?php foreach ($L[$key] as $k => $t): ?><label class="check"><input type="checkbox" name="<?= $key ?>[]" value="<?= e($k) ?>" <?= in_array($k, $attrs[$key] ?? [], true) ? 'checked' : '' ?>> <?= e($t) ?></label><?php endforeach; ?></div>
    <?php endforeach; ?>
    <label class="field" style="margin-top:10px"><span>Hoạt chất chính (phân cách bằng dấu phẩy)</span><input name="key_ingredients" maxlength="500" value="<?= e(implode(', ', $attrs['key_ingredient'] ?? [])) ?>"></label>
  </fieldset>
  <?php if (!$p): ?>
    <div class="form-grid">
      <label class="field"><span>Giá bán SKU mặc định (VND)</span><input type="number" name="initial_price" min="1000" step="1000" required></label>
      <label class="field"><span>Tồn kho ban đầu</span><input type="number" name="initial_stock" min="0" value="0"></label>
    </div>
  <?php endif; ?>
  <div class="row"><button class="btn" type="submit"><?= $p ? 'Lưu sản phẩm' : 'Tạo sản phẩm' ?></button></div>
</form>

<?php if ($p): ?>
<section class="card" id="skus">
  <h2 style="font-size:1.1rem">Biến thể / SKU</h2>
  <p class="small muted">Giá, tồn kho, ảnh gắn theo từng SKU. Tồn khả dụng = tồn kho − đang giữ cho đơn chờ thanh toán. SKU đã có đơn sẽ được ẩn thay vì xóa.</p>
  <div class="table-wrap"><table class="table sku-table">
    <thead><tr><th>Mã SKU</th><th>Tên biến thể</th><th>Giá bán</th><th>Giá trước giảm</th><th>Tồn kho</th><th>Đang giữ</th><th>Ảnh</th><th>Trạng thái</th><th>Mặc định</th><th></th></tr></thead>
    <tbody>
    <?php foreach (array_merge($skus, [null]) as $s): $fid = 'sku-' . ($s['id'] ?? 'new'); ?>
      <tr>
        <td><input form="<?= $fid ?>" name="sku_code" size="1" required value="<?= e($s['sku_code'] ?? '') ?>" placeholder="<?= $s ? '' : 'Mã SKU mới' ?>" aria-label="Mã SKU"></td>
        <td><input form="<?= $fid ?>" name="variant_name" size="1" value="<?= e($s['variant_name'] ?? '') ?>" placeholder="VD 50ml / Màu đỏ" aria-label="Tên biến thể"></td>
        <td><input form="<?= $fid ?>" name="price" type="number" min="1000" step="1000" required value="<?= e((string) ($s['price'] ?? '')) ?>" aria-label="Giá bán"></td>
        <td><input form="<?= $fid ?>" name="compare_at_price" type="number" min="0" step="1000" value="<?= e((string) ($s['compare_at_price'] ?? '')) ?>" aria-label="Giá trước giảm"></td>
        <td><input form="<?= $fid ?>" name="stock_on_hand" type="number" min="0" value="<?= (int) ($s['stock_on_hand'] ?? 0) ?>" aria-label="Tồn kho"></td>
        <td><?= (int) ($s['stock_reserved'] ?? 0) ?></td>
        <td><select form="<?= $fid ?>" name="image_id" aria-label="Ảnh biến thể"><option value="">—</option><?php foreach ($images as $i => $img): ?><option value="<?= (int) $img['id'] ?>" <?= (int) ($s['image_id'] ?? 0) === (int) $img['id'] ? 'selected' : '' ?>>Ảnh <?= $i + 1 ?></option><?php endforeach; ?></select></td>
        <td><select form="<?= $fid ?>" name="status" aria-label="Trạng thái"><option value="active">Bán</option><option value="inactive" <?= ($s['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Ẩn</option></select></td>
        <td><input form="<?= $fid ?>" type="checkbox" name="is_default" value="1" <?= (int) ($s['is_default'] ?? 0) ? 'checked' : '' ?> aria-label="SKU mặc định" style="width:auto"></td>
        <td class="nowrap">
          <form id="<?= $fid ?>" method="post" action="<?= e(url('/admin/products/' . $p['id'] . '/skus')) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="sku_id" value="<?= (int) ($s['id'] ?? 0) ?>"><input type="hidden" name="sort_order" value="<?= (int) ($s['sort_order'] ?? count($skus)) ?>"><button class="btn btn--sm" type="submit"><?= $s ? 'Lưu' : 'Thêm' ?></button></form>
          <?php if ($s): ?><form method="post" action="<?= e(url('/admin/skus/' . $s['id'] . '/delete')) ?>" class="inline-form" data-confirm="<?= (int) $s['used'] ? 'SKU đã có đơn hàng - sẽ được ẩn. Tiếp tục?' : 'Xóa SKU ' . e($s['sku_code']) . '?' ?>"><?= csrf_field() ?><button class="btn btn--ghost btn--sm" type="submit"><?= (int) $s['used'] ? 'Ẩn' : 'Xóa' ?></button></form><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="card" id="images">
  <h2 style="font-size:1.1rem">Ảnh sản phẩm</h2>
  <div class="img-grid">
    <?php foreach ($images as $i => $img): ?>
      <div class="img-tile">
        <img src="<?= e(media($img['path'])) ?>" alt="">
        <div class="row">
          <span class="small"><?= (int) $img['is_primary'] ? '<span class="badge badge--ok">Đại diện</span>' : 'Ảnh ' . ($i + 1) ?></span>
          <span class="row">
            <?php if (!(int) $img['is_primary']): ?><form method="post" action="<?= e(url('/admin/images/' . $img['id'] . '/primary')) ?>"><?= csrf_field() ?><button class="btn btn--ghost btn--sm" type="submit" title="Đặt làm ảnh đại diện">★</button></form><?php endif; ?>
            <form method="post" action="<?= e(url('/admin/images/' . $img['id'] . '/delete')) ?>" data-confirm="Xóa ảnh này?"><?= csrf_field() ?><button class="btn btn--ghost btn--sm" type="submit" aria-label="Xóa ảnh"><?= icon('trash') ?></button></form>
          </span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <form class="row" method="post" enctype="multipart/form-data" action="<?= e(url('/admin/products/' . $p['id'] . '/images')) ?>" style="margin-top:14px">
    <?= csrf_field() ?>
    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
    <input class="input" name="alt" placeholder="Mô tả ảnh (alt)" maxlength="200" style="max-width:260px">
    <button class="btn btn--sm" type="submit">Tải ảnh lên</button>
    <span class="small muted">JPG/PNG/WEBP ≤ <?= round(config('uploads.image_max_bytes') / 1048576) ?> MB</span>
  </form>
</section>

<section class="card" id="model">
  <h2 style="font-size:1.1rem">Mô hình 3D (GLB)</h2>
  <div class="admin-grid-2">
    <form class="form" method="post" enctype="multipart/form-data" action="<?= e(url('/admin/products/' . $p['id'] . '/model')) ?>">
      <?= csrf_field() ?>
      <?php if ($model): ?><p class="small">File hiện tại: <code><?= e($model['glb_path']) ?></code> (<?= round(((int) $model['file_size']) / 1024) ?> KB)</p><?php endif; ?>
      <label class="field"><span>File GLB (glTF Binary, ≤ <?= (int) $maxModelMb ?> MB)</span>
        <input type="file" name="glb" accept=".glb,model/gltf-binary" data-glb-input data-max-bytes="<?= (int) config('uploads.model_max_bytes') ?>" <?= $model ? '' : 'required' ?>>
        <span class="field__hint" data-glb-msg>Chọn file để xem trước ngay bên phải trước khi lưu.</span></label>
      <label class="field"><span>Ảnh poster 2D (hiển thị trước khi tải/khi lỗi)</span><input type="file" name="poster" accept="image/jpeg,image/png,image/webp"></label>
      <div class="form-grid">
        <label class="field"><span>Góc xoay ban đầu (°)</span><input type="number" name="yaw_deg" min="-180" max="180" value="<?= (int) ($model['yaw_deg'] ?? 0) ?>"></label>
        <label class="field"><span>Góc nghiêng (°)</span><input type="number" name="pitch_deg" min="-45" max="45" value="<?= (int) ($model['pitch_deg'] ?? 8) ?>"></label>
        <label class="field"><span>Mức zoom (0.6 - 1.8)</span><input type="number" name="zoom" min="0.6" max="1.8" step="0.05" value="<?= e((string) ($model['zoom'] ?? '1.00')) ?>"></label>
        <label class="field"><span>Thứ tự trưng bày</span><input type="number" name="showcase_order" min="0" max="999" value="<?= (int) ($model['showcase_order'] ?? 0) ?>"></label>
      </div>
      <label class="check"><input type="checkbox" name="is_enabled" value="1" <?= !$model || (int) $model['is_enabled'] ? 'checked' : '' ?>> Bật viewer 3D trong trang chi tiết</label>
      <label class="check"><input type="checkbox" name="show_in_showcase" value="1" <?= (int) ($model['show_in_showcase'] ?? 0) ? 'checked' : '' ?>> Hiện trong khu trưng bày 3D trang chủ</label>
      <div class="row"><button class="btn" type="submit">Lưu mô hình 3D</button></div>
    </form>
    <div>
      <div class="preview3d" data-preview3d>
        <?php if ($model): ?>
          <?= App\Core\View::partial('partials/viewer', ['model' => $model, 'mode' => 'detail', 'label' => $p['name'], 'fallbackImage' => $images[0]['path'] ?? null]) ?>
        <?php else: ?>
          <div class="viewer3d" data-viewer data-mode="detail" data-yaw="0" data-pitch="8" data-zoom="1"><div class="viewer3d__tools"><button type="button" data-viewer-reset aria-label="Góc mặc định"><?= icon('reset') ?></button></div><div class="viewer3d__status" aria-live="polite">Chưa có mô hình - chọn file GLB để xem trước</div></div>
        <?php endif; ?>
      </div>
      <?php if ($model): ?>
        <form method="post" action="<?= e(url('/admin/products/' . $p['id'] . '/model/delete')) ?>" data-confirm="Gỡ mô hình 3D khỏi sản phẩm?" style="margin-top:10px"><?= csrf_field() ?><button class="btn btn--ghost btn--sm" type="submit"><?= icon('trash') ?> Gỡ mô hình</button></form>
      <?php endif; ?>
      <p class="small muted">Hướng dẫn xuất từ Blender: docs/BLENDER_3D.md (apply transform, gốc ở đáy, mặt trước hướng -Y trong Blender).</p>
    </div>
  </div>
</section>

<section class="card">
  <h2 style="font-size:1.1rem;color:var(--danger)">Xóa sản phẩm</h2>
  <form method="post" action="<?= e(url('/admin/products/' . $p['id'] . '/delete')) ?>" data-confirm="Xóa sản phẩm? Nếu đã có đơn hàng, sản phẩm sẽ chuyển sang Ngừng bán."><?= csrf_field() ?><button class="btn btn--danger btn--sm" type="submit">Xóa / ngừng bán</button></form>
</section>
<?php endif; ?>
