<div class="container auth-wrap">
  <div class="card">
    <h1 style="font-size:1.6rem">Tạo tài khoản</h1>
    <form class="form" method="post" action="<?= e(url('/dang-ky')) ?>">
      <?= csrf_field() ?>
      <label class="field<?= has_error('full_name') ?>"><span>Họ tên <span class="req">*</span></span><input name="full_name" required maxlength="120" autocomplete="name" value="<?= e(old('full_name')) ?>"><?= field_error('full_name') ?></label>
      <label class="field<?= has_error('email') ?>"><span>Email <span class="req">*</span></span><input type="email" name="email" required maxlength="190" autocomplete="email" value="<?= e(old('email')) ?>"><?= field_error('email') ?></label>
      <label class="field<?= has_error('phone') ?>"><span>Số điện thoại</span><input name="phone" inputmode="tel" maxlength="15" autocomplete="tel" value="<?= e(old('phone')) ?>"><?= field_error('phone') ?></label>
      <label class="field<?= has_error('password') ?>"><span>Mật khẩu <span class="req">*</span></span><input type="password" name="password" required minlength="8" autocomplete="new-password"><span class="field__hint">8-72 ký tự, gồm cả chữ và số.</span><?= field_error('password') ?></label>
      <label class="field<?= has_error('password_confirmation') ?>"><span>Nhập lại mật khẩu <span class="req">*</span></span><input type="password" name="password_confirmation" required autocomplete="new-password"><?= field_error('password_confirmation') ?></label>
      <button class="btn btn--block" type="submit" data-submit-once>Đăng ký</button>
    </form>
    <p class="small" style="margin-top:14px">Đã có tài khoản? <a class="link-more" href="<?= e(url('/dang-nhap')) ?>">Đăng nhập</a></p>
  </div>
</div>
