<?php
$aiOn = App\AI\AiProviderFactory::make() !== null;
$skin = ['' => 'Loại da', 'da-dau' => 'Da dầu', 'da-kho' => 'Da khô', 'da-hon-hop' => 'Da hỗn hợp', 'da-nhay-cam' => 'Da nhạy cảm', 'da-thuong' => 'Da thường'];
$concerns = ['mun' => 'Mụn', 'tham-nam' => 'Thâm/nám', 'thieu-am' => 'Thiếu ẩm', 'lao-hoa' => 'Lão hóa', 'lo-chan-long' => 'Lỗ chân lông', 'kich-ung' => 'Đỏ/kích ứng'];
$avoid = App\Services\CatalogService::ATTR_LABELS['free_from'];
?>
<button class="chat-fab" type="button" data-chat-open aria-controls="chat-panel" aria-expanded="false">
  <?= icon('sparkle') ?><span>Tư vấn chọn mỹ phẩm</span>
</button>
<section class="chat-panel" id="chat-panel" role="dialog" aria-modal="false" aria-labelledby="chat-title" data-ai="<?= $aiOn ? '1' : '0' ?>">
  <div class="chat-head">
    <?= icon('sparkle') ?>
    <div style="flex:1"><strong id="chat-title">Trợ lý LUMIÈRE</strong><small><?= $aiOn ? 'Tư vấn bằng AI dựa trên dữ liệu cửa hàng' : 'Gợi ý theo dữ liệu cửa hàng' ?></small></div>
    <button class="icon-btn" type="button" data-chat-reset aria-label="Bắt đầu cuộc trò chuyện mới" title="Làm mới"><?= icon('refresh') ?></button>
    <button class="icon-btn" type="button" data-chat-close aria-label="Đóng trợ lý"><?= icon('close') ?></button>
  </div>
  <div class="chat-mode" data-chat-mode>
    <?= $aiOn ? 'AI đã được cấu hình. Sản phẩm, giá, tồn kho luôn lấy từ dữ liệu cửa hàng.' : 'Chế độ gợi ý cơ bản: chưa kết nối AI (chưa cấu hình API key) - gợi ý theo quy tắc từ dữ liệu sản phẩm.' ?>
  </div>
  <div class="chat-body" data-chat-body aria-live="polite">
    <div class="msg msg--bot">Xin chào! Mình có thể gợi ý sản phẩm hoặc routine cơ bản theo loại da, vấn đề da và ngân sách của bạn. Mình không chẩn đoán bệnh da - với tình trạng nặng hãy gặp bác sĩ da liễu nhé.</div>
  </div>
  <div class="chat-quick" data-chat-quick>
    <button type="button">Da dầu mụn nên dùng serum nào?</button>
    <button type="button">Gợi ý routine cho da khô dưới 1 triệu</button>
    <button type="button">Kem chống nắng cho da nhạy cảm</button>
  </div>
  <details class="chat-profile">
    <summary>Hồ sơ làn da (tùy chọn)</summary>
    <div class="grid2">
      <label><span class="sr-only">Loại da</span><select data-profile="skin_type"><?php foreach ($skin as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
      <label><span class="sr-only">Ngân sách tối đa</span><select data-profile="budget_max"><option value="">Ngân sách / sản phẩm</option><option value="200000">Dưới 200K</option><option value="400000">Dưới 400K</option><option value="600000">Dưới 600K</option><option value="1000000">Dưới 1 triệu</option></select></label>
      <label><span class="sr-only">Kết cấu ưa thích</span><select data-profile="texture"><option value="">Kết cấu ưa thích</option><option value="gel">Gel</option><option value="kem">Kem</option><option value="sua">Sữa</option><option value="nuoc">Dạng nước</option><option value="dau">Dầu</option></select></label>
      <label><span class="sr-only">Thương hiệu yêu thích</span><input data-profile="brands" maxlength="60" placeholder="Thương hiệu thích"></label>
    </div>
    <div class="checks" aria-label="Mối quan tâm"><?php foreach ($concerns as $k => $v): ?><label><input type="checkbox" data-profile-concern value="<?= e($k) ?>"> <?= e($v) ?></label><?php endforeach; ?></div>
    <div class="checks" aria-label="Muốn tránh"><?php foreach ($avoid as $k => $v): ?><label><input type="checkbox" data-profile-avoid value="<?= e($k) ?>"> <?= e($v) ?></label><?php endforeach; ?></div>
    <label style="display:block;margin-top:6px"><span class="sr-only">Sản phẩm đang dùng</span><input data-profile="owned" maxlength="200" placeholder="Sản phẩm bạn đang dùng (tùy chọn)" style="width:100%"></label>
  </details>
  <form class="chat-form" data-chat-form>
    <label class="sr-only" for="chat-input">Câu hỏi</label>
    <textarea id="chat-input" rows="1" maxlength="800" placeholder="Nhập câu hỏi… (Enter để gửi)" required></textarea>
    <button class="btn" type="submit" aria-label="Gửi"><?= icon('send') ?></button>
  </form>
</section>
