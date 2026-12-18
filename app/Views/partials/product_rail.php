<?php
/** Dải sản phẩm cuộn ngang có nút trái/phải. @var array $items */
$label = $label ?? 'Danh sách sản phẩm';
?>
<div class="rail" data-rail>
  <button class="rail__btn rail__btn--prev" type="button" data-rail-prev aria-label="Xem sản phẩm trước"><?= icon('left') ?></button>
  <div class="rail__track" data-rail-track role="list" aria-label="<?= e($label) ?>" tabindex="0">
    <?php foreach ($items as $p): ?>
      <div class="rail__item" role="listitem"><?= App\Core\View::partial('partials/product_card', ['p' => $p]) ?></div>
    <?php endforeach; ?>
  </div>
  <button class="rail__btn rail__btn--next" type="button" data-rail-next aria-label="Xem sản phẩm tiếp theo"><?= icon('right') ?></button>
</div>
