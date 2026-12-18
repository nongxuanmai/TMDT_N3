<div class="container auth-wrap">
  <div class="card">
    <h1 style="font-size:1.5rem">Quên mật khẩu</h1>
    <p class="muted">Nhập email đã đăng ký, chúng tôi sẽ gửi liên kết đặt lại mật khẩu (hiệu lực 60 phút).</p>
    <form class="form" method="post" action="<?= e(url('/quen-mat-khau')) ?>">
      <?= csrf_field() ?>
      <label class="field"><span>Email</span><input type="email" name="email" required maxlength="190" autocomplete="email" value="<?= e(old('email')) ?>"></label>
      <button class="btn btn--block" type="submit" data-submit-once>Gửi liên kết</button>
    </form>
    <?php if ($mailDriver === 'log'): ?>
      <p class="small muted" style="margin-top:12px">Môi trường dev chưa có SMTP: email được ghi thành file trong <code>storage/mail</code>. Cấu hình mail thật xem docs/VAN_HANH.md.</p>
    <?php endif; ?>
  </div>
</div>
