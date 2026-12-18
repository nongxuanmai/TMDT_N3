<?php
use App\Services\CatalogService;

$L = CatalogService::ATTR_LABELS;
$activeChips = [];
foreach ($filters['brand'] as $b) { $activeChips[] = ['brand', $b, 'Thương hiệu: ' . $b]; }
foreach (['skin_type' => 'skin', 'concern' => 'concern', 'free_from' => 'free'] as $k => $param) {
    foreach ($filters[$k] as $v) { $activeChips[] = [$param, $v, $L[$k][$v] ?? $v]; }
}
$baseQuery = $_GET;
$removeUrl = function (string $param, string $value) use ($baseQuery) {
    $q = $baseQuery;
    if (isset($q[$param]) && is_array($q[$param])) {
        $q[$param] = array_values(array_diff($q[$param], [$value]));
    }
    unset($q['page']);
    return '?' . http_build_query($q);
};
$renderTree = function (array $nodes) use (&$renderTree, $activeCategory) {
    $h = '<ul class="tree-list">';
    foreach ($nodes as $n) {
        $cls = ($activeCategory && (int) $activeCategory['id'] === (int) $n['id']) ? ' class="is-active" aria-current="page"' : '';
        $h .= '<li><a' . $cls . ' href="' . e(url('/danh-muc/' . $n['slug'])) . '">' . e($n['name']) . '</a>';
        if ($n['children']) { $h .= $renderTree($n['children']); }
        $h .= '</li>';
    }
    return $h . '</ul>';
};
?>
<div class="container">
  <nav class="breadcrumb" aria-label="Đường dẫn">
    <ol>
      <li><a href="<?= e(url('/')) ?>">Trang chủ</a></li>
      <li><a href="<?= e(url('/san-pham')) ?>">Sản phẩm</a></li>
      <?php foreach ($crumbs as $i => $c): ?>
        <li><?php if ($i === count($crumbs) - 1): ?><span aria-current="page"><?= e($c['name']) ?></span><?php else: ?><a href="<?= e(url('/danh-muc/' . $c['slug'])) ?>"><?= e($c['name']) ?></a><?php endif; ?></li>
      <?php endforeach; ?>
      <?php if (!empty($activeBrand)): ?><li><span aria-current="page"><?= e($activeBrand['name']) ?></span></li><?php endif; ?>
    </ol>
  </nav>
  <header class="section-head" style="margin-top:6px">
    <div>
      <h1 style="margin:0"><?= e($heading) ?></h1>
      <?php if (!empty($description)): ?><p><?= e($description) ?></p><?php endif; ?>
    </div>
  </header>

  <div class="listing">
    <form class="filters" id="filters" method="get" data-filters aria-label="Bộ lọc sản phẩm">
      <div class="row" style="justify-content:space-between;padding:8px 0"><strong>Bộ lọc</strong>
        <button class="icon-btn filters-toggle" type="button" data-filters-close aria-label="Đóng bộ lọc"><?= icon('close') ?></button></div>
      <?php if ($filters['q'] !== ''): ?><input type="hidden" name="q" value="<?= e($filters['q']) ?>"><?php endif; ?>
      <input type="hidden" name="sort" value="<?= e($sort) ?>">
      <details open><summary>Danh mục <?= icon('chev', 'icon chev') ?></summary><?= $renderTree($tree) ?></details>
      <?php if (empty($activeBrand)): ?>
      <details open><summary>Thương hiệu <?= icon('chev', 'icon chev') ?></summary>
        <ul><?php foreach ($brands as $b): ?><li><label class="check"><input type="checkbox" name="brand[]" value="<?= e($b['slug']) ?>" <?= in_array($b['slug'], $filters['brand'], true) ? 'checked' : '' ?>> <?= e($b['name']) ?> <span class="muted small">(<?= (int) $b['product_count'] ?>)</span></label></li><?php endforeach; ?></ul>
      </details>
      <?php endif; ?>
      <details open><summary>Khoảng giá <?= icon('chev', 'icon chev') ?></summary>
        <div class="price-range">
          <label class="field"><span class="sr-only">Giá từ</span><input type="number" name="min" min="0" step="10000" placeholder="Từ ₫" value="<?= e((string) ($filters['min_price'] ?? '')) ?>"></label>
          <label class="field"><span class="sr-only">Giá đến</span><input type="number" name="max" min="0" step="10000" placeholder="Đến ₫" value="<?= e((string) ($filters['max_price'] ?? '')) ?>"></label>
        </div>
        <div class="chips" style="margin-top:8px">
          <?php foreach ([[0, 200000, 'Dưới 200K'], [200000, 400000, '200K - 400K'], [400000, 0, 'Trên 400K']] as [$mn, $mx, $lb]): ?>
            <a class="chip" href="<?= e(query_with(['min' => $mn ?: null, 'max' => $mx ?: null, 'page' => null])) ?>"><?= e($lb) ?></a>
          <?php endforeach; ?>
        </div>
      </details>
      <details open><summary>Loại da <?= icon('chev', 'icon chev') ?></summary>
        <ul><?php foreach ($L['skin_type'] as $k => $v): ?><li><label class="check"><input type="checkbox" name="skin[]" value="<?= e($k) ?>" <?= in_array($k, $filters['skin_type'], true) ? 'checked' : '' ?>> <?= e($v) ?></label></li><?php endforeach; ?></ul>
      </details>
      <details><summary>Vấn đề da <?= icon('chev', 'icon chev') ?></summary>
        <ul><?php foreach ($L['concern'] as $k => $v): ?><li><label class="check"><input type="checkbox" name="concern[]" value="<?= e($k) ?>" <?= in_array($k, $filters['concern'], true) ? 'checked' : '' ?>> <?= e($v) ?></label></li><?php endforeach; ?></ul>
      </details>
      <details><summary>Không chứa <?= icon('chev', 'icon chev') ?></summary>
        <ul><?php foreach ($L['free_from'] as $k => $v): ?><li><label class="check"><input type="checkbox" name="free[]" value="<?= e($k) ?>" <?= in_array($k, $filters['free_from'], true) ? 'checked' : '' ?>> <?= e($v) ?></label></li><?php endforeach; ?></ul>
      </details>
      <details open><summary>Khác <?= icon('chev', 'icon chev') ?></summary>
        <ul>
          <li><label class="check"><input type="checkbox" name="in_stock" value="1" <?= $filters['in_stock'] ? 'checked' : '' ?>> Chỉ hàng còn sẵn</label></li>
          <li><label class="check"><input type="checkbox" name="sale" value="1" <?= $filters['on_sale'] ? 'checked' : '' ?>> Đang giảm giá</label></li>
          <li><label class="check"><input type="checkbox" name="has3d" value="1" <?= $filters['has_3d'] ? 'checked' : '' ?>> Có mô hình 3D</label></li>
        </ul>
      </details>
      <div class="row" style="padding-top:12px"><button class="btn btn--sm" type="submit">Áp dụng</button><a class="btn btn--ghost btn--sm" href="?<?= $filters['q'] !== '' ? 'q=' . e(urlencode($filters['q'])) : '' ?>">Xóa lọc</a></div>
    </form>

    <div>
      <div class="listing-bar">
        <div class="row">
          <button class="btn btn--light btn--sm filters-toggle" type="button" data-filters-open aria-controls="filters"><?= icon('filter') ?> Bộ lọc</button>
          <span class="muted small" aria-live="polite"><?= (int) $pager->total ?> sản phẩm</span>
        </div>
        <form method="get" class="row" data-sort-form>
          <?php foreach ($_GET as $k => $v): if ($k === 'sort' || $k === 'page') continue; ?>
            <?php foreach ((array) $v as $vv): if (!is_scalar($vv)) continue; ?><input type="hidden" name="<?= e($k) . (is_array($v) ? '[]' : '') ?>" value="<?= e((string) $vv) ?>"><?php endforeach; ?>
          <?php endforeach; ?>
          <label class="small muted" for="sort">Sắp xếp</label>
          <select class="input" id="sort" name="sort" style="width:auto;min-height:38px" data-autosubmit>
            <?php foreach (CatalogService::SORTS as $k => $s): ?><option value="<?= e($k) ?>" <?= $k === $sort ? 'selected' : '' ?>><?= e($s['label']) ?></option><?php endforeach; ?>
          </select>
          <noscript><button class="btn btn--sm" type="submit">Sắp xếp</button></noscript>
        </form>
      </div>
      <?php if ($activeChips || $filters['min_price'] !== null || $filters['max_price'] !== null): ?>
        <div class="chips" style="margin-bottom:14px">
          <?php foreach ($activeChips as [$param, $val, $label]): ?><a class="chip" href="<?= e($removeUrl($param, $val)) ?>" aria-label="Bỏ lọc <?= e($label) ?>"><?= e($label) ?> ✕</a><?php endforeach; ?>
          <?php if ($filters['min_price'] !== null || $filters['max_price'] !== null): ?><a class="chip" href="<?= e(query_with(['min' => null, 'max' => null, 'page' => null])) ?>">Giá: <?= e(money($filters['min_price'] ?? 0)) ?> - <?= $filters['max_price'] !== null ? e(money($filters['max_price'])) : '∞' ?> ✕</a><?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($items): ?>
        <div class="grid grid--products"><?php foreach ($items as $p) { echo App\Core\View::partial('partials/product_card', ['p' => $p]); } ?></div>
        <?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>
      <?php else: ?>
        <div class="empty">
          <?= icon('search') ?>
          <h3>Không tìm thấy sản phẩm phù hợp</h3>
          <p class="muted"><?= !empty($isSearch) && $filters['q'] !== '' ? 'Không có kết quả cho “' . e($filters['q']) . '”. Thử từ khóa ngắn hơn hoặc không dấu.' : 'Hãy bỏ bớt điều kiện lọc.' ?></p>
          <div class="row" style="justify-content:center"><a class="btn btn--outline" href="<?= e(url('/san-pham')) ?>">Xem tất cả sản phẩm</a><button class="btn btn--ghost" type="button" data-chat-open>Nhờ trợ lý gợi ý</button></div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
