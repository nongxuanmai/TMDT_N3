<div class="container" style="max-width:640px;margin:60px auto;text-align:center">
  <p class="eyebrow">Lỗi <?= (int) $status ?></p>
  <h1><?= $status === 404 ? 'Không tìm thấy trang' : ($status === 403 ? 'Không có quyền truy cập' : ($status === 419 ? 'Phiên làm việc hết hạn' : 'Đã có lỗi xảy ra')) ?></h1>
  <p class="muted"><?= e($message) ?></p>
  <div class="row" style="justify-content:center;margin-top:18px">
    <a class="btn" href="<?= e(url('/')) ?>">Về trang chủ</a>
    <a class="btn btn--outline" href="<?= e(url('/san-pham')) ?>">Xem sản phẩm</a>
  </div>
</div>
