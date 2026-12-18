<div class="container" style="max-width:760px;margin-bottom:40px">
  <nav class="breadcrumb" aria-label="Đường dẫn"><ol><li><a href="<?= e(url('/')) ?>">Trang chủ</a></li><li><span aria-current="page">Liên hệ</span></li></ol></nav>
  <h1>Liên hệ với chúng tôi</h1>
  <p class="muted">Hotline <?= e(config('brand.hotline')) ?> · Email <?= e(config('brand.email')) ?>. Phản hồi trong giờ hành chính.</p>
  <form class="card form" method="post" action="<?= e(url('/lien-he')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field<?= has_error('name') ?>"><span>Họ tên <span class="req">*</span></span><input name="name" required maxlength="120" value="<?= e(old('name', $user['full_name'] ?? '')) ?>"><?= field_error('name') ?></label>
      <label class="field<?= has_error('email') ?>"><span>Email <span class="req">*</span></span><input type="email" name="email" required maxlength="190" value="<?= e(old('email', $user['email'] ?? '')) ?>"><?= field_error('email') ?></label>
    </div>
    <div class="form-grid">
      <label class="field<?= has_error('phone') ?>"><span>Số điện thoại</span><input name="phone" maxlength="15" value="<?= e(old('phone', $user['phone'] ?? '')) ?>"><?= field_error('phone') ?></label>
      <label class="field<?= has_error('subject') ?>"><span>Chủ đề <span class="req">*</span></span><input name="subject" required maxlength="200" value="<?= e(old('subject')) ?>"><?= field_error('subject') ?></label>
    </div>
    <label class="field<?= has_error('message') ?>"><span>Nội dung <span class="req">*</span></span><textarea name="message" required minlength="10" maxlength="3000" rows="6"><?= e(old('message')) ?></textarea><?= field_error('message') ?></label>
    <button class="btn" type="submit" data-submit-once>Gửi liên hệ</button>
  </form>
</div>
