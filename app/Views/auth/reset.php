<div class="container auth-wrap">
  <div class="card">
    <h1 style="font-size:1.5rem">Đặt lại mật khẩu</h1>
    <?php if (!$valid): ?>
      <div class="alert alert--error">Liên kết không hợp lệ hoặc đã hết hạn.</div>
      <p style="margin-top:12px"><a class="btn btn--outline" href="<?= e(url('/quen-mat-khau')) ?>">Yêu cầu liên kết mới</a></p>
    <?php else: ?>
      <form class="form" method="post" action="<?= e(url('/dat-lai-mat-khau')) ?>">
        <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
        <label class="field"><span>Mật khẩu mới</span><input type="password" name="password" required minlength="8" autocomplete="new-password"><span class="field__hint">8-72 ký tự, gồm cả chữ và số.</span></label>
        <label class="field"><span>Nhập lại mật khẩu</span><input type="password" name="password_confirmation" required autocomplete="new-password"></label>
        <button class="btn btn--block" type="submit" data-submit-once>Đặt lại mật khẩu</button>
      </form>
    <?php endif; ?>
  </div>
</div>
