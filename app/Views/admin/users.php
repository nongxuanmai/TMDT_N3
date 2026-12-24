<form class="toolbar" method="get">
  <label class="field"><span class="small">Tìm</span><input class="input" name="q" value="<?= e($q) ?>" placeholder="Email, tên, SĐT"></label>
  <label class="field"><span class="small">Vai trò</span><select class="input" name="role"><option value="">Tất cả</option><?php foreach ($roles as $k => $v): ?><option value="<?= $k ?>" <?= $role === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
  <button class="btn btn--sm" type="submit">Lọc</button>
</form>
<div class="table-wrap"><table class="table">
  <thead><tr><th>Tài khoản</th><th>Vai trò</th><th>Trạng thái</th><th>Đăng nhập gần nhất</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $u): $self = (int) $u['id'] === (int) auth_user()['id']; ?>
    <tr>
      <td><strong><?= e($u['full_name']) ?></strong><?= $self ? ' <span class="badge">Bạn</span>' : '' ?><br><span class="small muted"><?= e($u['email']) ?></span></td>
      <td colspan="2">
        <form class="row" style="flex-wrap:wrap" method="post" action="<?= e(url('/admin/users/' . $u['id'])) ?>" data-confirm="Cập nhật quyền/trạng thái của <?= e($u['email']) ?>? Người này sẽ phải đăng nhập lại.">
          <?= csrf_field() ?>
          <select class="input" name="role" style="width:auto;max-width:170px" aria-label="Vai trò" <?= $self ? 'disabled' : '' ?>><?php foreach ($roles as $k => $v): ?><option value="<?= $k ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
          <select class="input" name="status" style="width:auto;max-width:130px" aria-label="Trạng thái" <?= $self ? 'disabled' : '' ?>><option value="active">Hoạt động</option><option value="locked" <?= $u['status'] === 'locked' ? 'selected' : '' ?>>Khóa</option></select>
          <?php if (!$self): ?><button class="btn btn--sm" type="submit">Lưu</button><?php endif; ?>
        </form>
      </td>
      <td class="small"><?= e(fmt_datetime($u['last_login_at'])) ?: '—' ?></td>
      <td><?= $u['status'] === 'locked' ? '<span class="badge badge--danger">Đã khóa</span>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?= App\Core\View::partial('partials/pagination', ['pager' => $pager]) ?>

<section class="card" style="max-width:720px;margin-top:20px">
  <h2 style="font-size:1.1rem">Tạo tài khoản nhân viên</h2>
  <form class="form" method="post" action="<?= e(url('/admin/users')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field"><span>Họ tên</span><input name="full_name" required maxlength="120"></label>
      <label class="field"><span>Email</span><input type="email" name="email" required maxlength="190"></label>
      <label class="field"><span>Mật khẩu tạm</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
      <label class="field"><span>Nhập lại</span><input type="password" name="password_confirmation" required autocomplete="new-password"></label>
      <label class="field"><span>Vai trò</span><select name="role"><?php foreach ($roles as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
    </div>
    <button class="btn" type="submit">Tạo tài khoản</button>
  </form>
</section>
