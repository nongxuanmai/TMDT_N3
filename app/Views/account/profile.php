<div class="container" style="max-width:900px;margin-bottom:40px">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/')) ?>">Trang chủ</a></li><li><span aria-current="page">Tài khoản</span></li></ol></nav>
  <div class="row" style="justify-content:space-between"><h1 style="margin:0">Tài khoản của tôi</h1>
    <div class="row"><a class="btn btn--outline btn--sm" href="<?= e(url('/don-hang')) ?>">Đơn hàng của tôi</a>
      <form method="post" action="<?= e(url('/dang-xuat')) ?>"><?= csrf_field() ?><button class="btn btn--light btn--sm" type="submit"><?= icon('logout') ?> Đăng xuất</button></form></div></div>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin-top:18px">
    <section class="card">
      <h2 style="font-size:1.15rem">Thông tin cá nhân</h2>
      <form class="form" method="post" action="<?= e(url('/tai-khoan')) ?>">
        <?= csrf_field() ?>
        <label class="field"><span>Email</span><input value="<?= e($user['email']) ?>" disabled></label>
        <label class="field<?= has_error('full_name') ?>"><span>Họ tên</span><input name="full_name" required maxlength="120" value="<?= e(old('full_name', $user['full_name'])) ?>"><?= field_error('full_name') ?></label>
        <label class="field<?= has_error('phone') ?>"><span>Số điện thoại</span><input name="phone" inputmode="tel" maxlength="15" value="<?= e(old('phone', $user['phone'] ?? '')) ?>"><?= field_error('phone') ?></label>
        <label class="field<?= has_error('address') ?>"><span>Địa chỉ mặc định</span><input name="address" maxlength="255" value="<?= e(old('address', $user['address'] ?? '')) ?>"><?= field_error('address') ?></label>
        <button class="btn" type="submit">Lưu thông tin</button>
      </form>
    </section>
    <section class="card">
      <h2 style="font-size:1.15rem">Đổi mật khẩu</h2>
      <form class="form" method="post" action="<?= e(url('/tai-khoan/mat-khau')) ?>">
        <?= csrf_field() ?>
        <label class="field<?= has_error('current_password') ?>"><span>Mật khẩu hiện tại</span><input type="password" name="current_password" required autocomplete="current-password"><?= field_error('current_password') ?></label>
        <label class="field<?= has_error('password') ?>"><span>Mật khẩu mới</span><input type="password" name="password" required minlength="8" autocomplete="new-password" aria-describedby="pw-hint"><span class="field__hint" id="pw-hint">8-72 ký tự, gồm cả chữ và số.</span><?= field_error('password') ?></label>
        <label class="field<?= has_error('password_confirmation') ?>"><span>Nhập lại mật khẩu mới</span><input type="password" name="password_confirmation" required autocomplete="new-password"><?= field_error('password_confirmation') ?></label>
        <button class="btn btn--outline" type="submit">Đổi mật khẩu</button>
        <p class="small muted">Sau khi đổi, các phiên đăng nhập trên thiết bị khác sẽ bị đăng xuất.</p>
      </form>
    </section>
  </div>
</div>
