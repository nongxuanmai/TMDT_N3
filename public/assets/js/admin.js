/* Khu quản trị: menu mobile + xem trước mô hình 3D trước khi tải lên */
(function () {
  'use strict';
  const side = document.getElementById('admin-side');
  const btn = document.querySelector('[data-admin-menu]');
  const closeBtn = document.querySelector('[data-admin-close]');
  const backdrop = document.querySelector('[data-admin-backdrop]');
  if (btn && side) {
    const setOpen = (open) => {
      side.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (backdrop) backdrop.hidden = !open;
    };
    btn.addEventListener('click', () => setOpen(!side.classList.contains('is-open')));
    closeBtn && closeBtn.addEventListener('click', () => { setOpen(false); btn.focus(); });
    backdrop && backdrop.addEventListener('click', () => setOpen(false));
    document.addEventListener('click', (e) => {
      if (side.classList.contains('is-open') && !side.contains(e.target) && !btn.contains(e.target)) {
        setOpen(false);
      }
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && side.classList.contains('is-open')) {
        setOpen(false);
        btn.focus();
      }
    });
  }

  // Xem trước GLB ngay trên trình duyệt (chưa upload) - dùng cùng trình xem 3D với website
  const input = document.querySelector('[data-glb-input]');
  const stage = document.querySelector('[data-preview3d]');
  if (input && stage) {
    let url = null;
    const msg = document.querySelector('[data-glb-msg]');
    input.addEventListener('change', async () => {
      const f = input.files && input.files[0];
      if (!f) return;
      const max = Number(input.dataset.maxBytes || 0);
      if (!/\.glb$/i.test(f.name)) { msg.textContent = 'Chỉ nhận file .glb'; input.value = ''; return; }
      if (max && f.size > max) { msg.textContent = 'File vượt quá giới hạn ' + Math.round(max / 1048576) + ' MB'; input.value = ''; return; }
      const head = new Uint8Array(await f.slice(0, 4).arrayBuffer());
      if (String.fromCharCode(...head) !== 'glTF') { msg.textContent = 'Không phải file GLB hợp lệ (sai header).'; input.value = ''; return; }
      msg.textContent = 'Đang xem trước ' + f.name + ' (' + (f.size / 1048576).toFixed(2) + ' MB) - máy chủ sẽ kiểm tra lại khi lưu.';
      const viewerEl = stage.querySelector('[data-viewer]');
      if (viewerEl.__viewer) viewerEl.__viewer.dispose();
      if (url) URL.revokeObjectURL(url);
      url = URL.createObjectURL(f);
      viewerEl.dataset.model = url;
      viewerEl.classList.remove('is-error', 'is-fallback');
      const m = await import(document.body.dataset.viewerSrc);
      m.mount(viewerEl);
    });
    ['yaw_deg', 'pitch_deg', 'zoom'].forEach((name) => {
      const f = document.querySelector('[name="' + name + '"]');
      f && f.addEventListener('change', async () => {
        const viewerEl = stage.querySelector('[data-viewer]');
        if (!viewerEl.dataset.model) return;
        viewerEl.dataset.yaw = document.querySelector('[name="yaw_deg"]').value;
        viewerEl.dataset.pitch = document.querySelector('[name="pitch_deg"]').value;
        viewerEl.dataset.zoom = document.querySelector('[name="zoom"]').value;
        if (viewerEl.__viewer) viewerEl.__viewer.dispose();
        const m = await import(document.body.dataset.viewerSrc);
        m.mount(viewerEl);
      });
    });
  }
})();
