<?php
$brand = config('brand');
$footTree = App\Services\CatalogService::categoryTree();
?>
<footer class="site-footer">
  <div class="container footer-grid">
    <div>
      <h4>Thông tin liên hệ</h4>
      <ul class="footer-contact">
        <?php if ($brand['hotline']): ?><li><?= icon('phone', 'icon icon--xs') ?> Hotline: <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $brand['hotline'])) ?>"><?= e($brand['hotline']) ?></a> <span class="muted-light">(<?= e($brand['hours']) ?>)</span></li><?php endif; ?>
        <?php if ($brand['email']): ?><li><?= icon('mail', 'icon icon--xs') ?> Hỗ trợ khách hàng: <a href="mailto:<?= e($brand['email']) ?>"><?= e($brand['email']) ?></a></li><?php endif; ?>
        <li><?= icon('chat', 'icon icon--xs') ?> Góp ý, khiếu nại: <a href="<?= e(url('/lien-he')) ?>">Gửi yêu cầu liên hệ</a></li>
        <?php if ($brand['address']): ?><li><?= icon('pin', 'icon icon--xs') ?> <?= e($brand['address']) ?></li><?php endif; ?>
      </ul>
      <img class="footer-logo" src="<?= e(asset($brand['logo'])) ?>" alt="<?= e($brand['name']) ?>" width="200" height="50">
      <p class="small muted-light">Website bài tập lớn môn Phát triển ứng dụng Thương mại điện tử, không bán hàng thật. Tên thương hiệu, hình ảnh và thông tin sản phẩm thuộc về các nhãn hàng, chỉ dùng cho mục đích học tập; giá mang tính tham khảo.</p>
    </div>
    <div>
      <h4>Danh mục</h4>
      <ul>
        <li><a href="<?= e(url('/')) ?>">Trang chủ</a></li>
        <?php foreach ($footTree as $top): ?><li><a href="<?= e(url('/danh-muc/' . $top['slug'])) ?>"><?= e($top['name']) ?></a></li><?php endforeach; ?>
        <li><a href="<?= e(url('/san-pham', ['sort' => 'newest'])) ?>">Hàng mới</a></li>
        <li><a href="<?= e(url('/khuyen-mai')) ?>">Ưu đãi</a></li>
        <li><a href="<?= e(url('/thuong-hieu')) ?>">Thương hiệu</a></li>
        <li><a href="<?= e(url('/san-pham', ['has3d' => 1])) ?>">Sản phẩm xem 3D</a></li>
        <li><a href="<?= e(url('/bai-viet')) ?>">Tạp chí làm đẹp</a></li>
      </ul>
    </div>
    <div>
      <h4>Về chúng tôi</h4>
      <ul>
        <?php foreach (App\Controllers\PageController::POLICIES as $slug => $t): ?>
          <li><a href="<?= e(url('/chinh-sach/' . $slug)) ?>"><?= e($t) ?></a></li>
        <?php endforeach; ?>
        <li><a href="<?= e(url('/lien-he')) ?>">Liên hệ</a></li>
        <?php if (auth_user()): ?>
          <li><a href="<?= e(url('/don-hang')) ?>">Tra cứu đơn hàng</a></li>
        <?php else: ?>
          <li><a href="<?= e(url('/dang-nhap')) ?>">Đăng nhập / Đăng ký</a></li>
        <?php endif; ?>
      </ul>
    </div>
    <div>
      <h4>Kết nối với chúng tôi</h4>
      <form class="newsletter" method="post" action="<?= e(url('/dang-ky-nhan-tin')) ?>">
        <?= csrf_field() ?>
        <label class="sr-only" for="nl-email">Email nhận tin</label>
        <input id="nl-email" type="email" name="email" placeholder="Email của bạn" required maxlength="190" autocomplete="email">
        <button type="submit" aria-label="Đăng ký nhận tin"><?= icon('arrow') ?></button>
      </form>
      <p class="small muted-light">Nhận thông tin ưu đãi và bài viết chăm sóc da mới nhất.</p>
      <h4 class="footer-sub">Thanh toán</h4>
      <div class="paybadges">
        <span class="paybadge">COD</span>
        <?php if (App\Payment\PaymentGatewayFactory::onlineAvailable()): ?><span class="paybadge paybadge--vnpay" title="<?= e(App\Payment\PaymentGatewayFactory::describe()) ?>"><?= App\Payment\PaymentGatewayFactory::mode() === 'mock' ? 'Thanh toán online (giả lập)' : 'VNPAY' ?></span><?php endif; ?>
      </div>
      <h4 class="footer-sub">Cam kết</h4>
      <ul class="footer-perks">
        <li><?= icon('shield', 'icon icon--xs') ?> Hàng chính hãng</li>
        <li><?= icon('refresh', 'icon icon--xs') ?> Đổi trả trong 7 ngày</li>
        <li><?= icon('truck', 'icon icon--xs') ?> Freeship từ <?= e(money(config('shop.free_shipping_threshold'))) ?></li>
      </ul>
    </div>
  </div>
  <div class="container footer-bottom">
    <span>© <?= date('Y') ?> <?= e($brand['name']) ?>. Nhóm An · Khánh · Mai · Huyền · Khải.</span>
    <a href="#top">Lên đầu trang ↑</a>
  </div>
</footer>
