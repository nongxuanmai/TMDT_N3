<div class="container auth-wrap">
  <div class="card">
    <h1 style="font-size:1.6rem">Đăng nhập</h1>
    <form class="form" method="post" action="<?= e(url('/dang-nhap')) ?>">
      <?= csrf_field() ?>
      <label class="field"><span>Email</span><input type="email" name="email" required autocomplete="email" maxlength="190" value="<?= e(old('email')) ?>" autofocus></label>
      <label class="field"><span>Mật khẩu</span><input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn--block" type="submit" data-submit-once>Đăng nhập</button>
    </form>
    <div class="row" style="justify-content:space-between;margin-top:14px">
      <a class="small" href="<?= e(url('/quen-mat-khau')) ?>">Quên mật khẩu?</a>
      <span class="small">Chưa có tài khoản? <a class="link-more" href="<?= e(url('/dang-ky')) ?>">Đăng ký</a></span>
    </div>
  </div>
  <?php if (!App\Core\App::isProduction()): ?>
    <details class="card small"><summary><strong>Tài khoản demo (môi trường phát triển)</strong></summary>
      <p>Mật khẩu chung: <code>Demo@123456</code></p>
      <ul><li>Admin: admin@lumiere.local</li><li>NV danh mục: catalog@lumiere.local</li><li>NV đơn hàng: order@lumiere.local</li><li>Khách: mai@example.com, huyen@example.com</li></ul>
    </details>
  <?php endif; ?>
</div>
