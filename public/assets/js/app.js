/* LUMIERE BEAUTY - tương tác giao diện (không phụ thuộc thư viện). Mọi thao tác dữ liệu đều qua backend. */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const base = document.body.dataset.base || '';
  const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // ---------------- Toast
  function toast(message, type = 'info', link) {
    const box = $('#toasts');
    if (!box) return;
    const t = document.createElement('div');
    t.className = 'toast' + (type === 'error' ? ' toast--error' : type === 'success' ? ' toast--success' : '');
    t.setAttribute('role', type === 'error' ? 'alert' : 'status');
    t.textContent = message;
    if (link) {
      const a = document.createElement('a');
      a.href = link.href; a.textContent = link.text;
      t.appendChild(a);
    }
    box.appendChild(t);
    setTimeout(() => t.remove(), 4200);
  }
  window.LumiereToast = toast;

  async function postForm(url, data) {
    const res = await fetch(url, {
      method: 'POST',
      body: data,
      headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    });
    let json = null;
    try { json = await res.json(); } catch (e) { /* phản hồi không phải JSON */ }
    if (!json) throw new Error(res.status === 403 ? 'Phiên làm việc đã hết hạn, vui lòng tải lại trang.' : 'Máy chủ không phản hồi hợp lệ.');
    return json;
  }
  window.LumierePost = postForm;

  function setCartCount(n) {
    $$('[data-cart-count]').forEach((el) => { el.textContent = n; el.dataset.count = n; });
    $$('[data-cart-link]').forEach((el) => el.setAttribute('aria-label', 'Giỏ hàng, ' + n + ' sản phẩm'));
  }
  window.LumiereSetCartCount = setCartCount;

  // ---------------- Drawer (menu mobile)
  const drawer = $('#drawer');
  let lastFocus = null;
  function openDrawer() {
    if (!drawer) return;
    lastFocus = document.activeElement;
    drawer.classList.add('is-open');
    drawer.setAttribute('aria-hidden', 'false');
    $$('[data-drawer-open]').forEach((b) => b.setAttribute('aria-expanded', 'true'));
    document.body.style.overflow = 'hidden';
    setTimeout(() => { const f = $('[data-drawer-close].icon-btn', drawer); f && f.focus(); }, 50);
  }
  function closeDrawer() {
    if (!drawer || !drawer.classList.contains('is-open')) return;
    drawer.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    $$('[data-drawer-open]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
    document.body.style.overflow = '';
    lastFocus && lastFocus.focus();
  }
  $$('[data-drawer-open]').forEach((b) => b.addEventListener('click', openDrawer));
  $$('[data-drawer-close]').forEach((b) => b.addEventListener('click', closeDrawer));

  // ---------------- Dropdown tài khoản
  $$('[data-dropdown]').forEach((dd) => {
    const btn = $('[data-dropdown-toggle]', dd);
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const open = dd.classList.toggle('is-open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });
  document.addEventListener('click', (e) => {
    $$('[data-dropdown].is-open').forEach((dd) => { if (!dd.contains(e.target)) { dd.classList.remove('is-open'); $('[data-dropdown-toggle]', dd).setAttribute('aria-expanded', 'false'); } });
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeDrawer();
      closeFilters();
      $$('[data-dropdown].is-open').forEach((dd) => dd.classList.remove('is-open'));
    }
  });

  // ---------------- Gợi ý tìm kiếm
  const search = $('[data-search]');
  if (search) {
    const input = $('input[name="q"]', search);
    const box = $('.suggest', search);
    let timer = null; let ctrl = null; let active = -1;
    const close = () => { box.classList.remove('is-open'); input.setAttribute('aria-expanded', 'false'); active = -1; };
    const render = (html) => { box.innerHTML = html; box.classList.add('is-open'); input.setAttribute('aria-expanded', 'true'); };
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { close(); return; }
      timer = setTimeout(async () => {
        render('<div class="suggest__state">Đang tìm…</div>');
        ctrl && ctrl.abort();
        ctrl = new AbortController();
        try {
          const res = await fetch(base + '/api/search/suggest?q=' + encodeURIComponent(q), { signal: ctrl.signal, headers: { Accept: 'application/json' } });
          const data = await res.json();
          if (!data.ok) throw new Error();
          const all = base + '/tim-kiem?q=' + encodeURIComponent(q);
          if (!data.items.length) {
            render('<div class="suggest__state">Không tìm thấy sản phẩm cho “' + esc(q) + '”</div><a class="suggest__all" href="' + esc(all) + '">Tìm trong toàn bộ cửa hàng</a>');
            return;
          }
          render(data.items.map((it, i) =>
            '<a role="option" id="sg-' + i + '" href="' + esc(it.url) + '"><img src="' + esc(it.image) + '" alt=""><span><strong>' + esc(it.name) + '</strong><br><span class="small muted">' + esc(it.brand) + ' · ' + esc(it.price) + (it.in_stock ? '' : ' · Hết hàng') + '</span></span></a>'
          ).join('') + '<a class="suggest__all" href="' + esc(all) + '">Xem tất cả kết quả</a>');
        } catch (e) {
          if (e.name !== 'AbortError') render('<div class="suggest__state">Không tải được gợi ý. Nhấn Enter để tìm kiếm.</div>');
        }
      }, 250);
    });
    input.addEventListener('keydown', (e) => {
      const items = $$('a', box);
      if (!box.classList.contains('is-open') || !items.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach((a, i) => a.classList.toggle('is-active', i === active));
        input.setAttribute('aria-activedescendant', items[active].id || '');
      } else if (e.key === 'Enter' && active >= 0) {
        e.preventDefault(); items[active].click();
      } else if (e.key === 'Escape') { e.preventDefault(); close(); }
    });
    document.addEventListener('click', (e) => { if (!search.contains(e.target)) close(); });
  }

  // ---------------- Thêm vào giỏ (AJAX, server kiểm tra lại giá/tồn kho)
  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (!form.matches('[data-add-to-cart]')) return;
    if (e.submitter && e.submitter.hasAttribute('data-no-ajax')) return;
    e.preventDefault();
    const btn = e.submitter || $('button[type="submit"]', form);
    if (btn.disabled) return;
    btn.classList.add('is-loading'); btn.disabled = true;
    try {
      const data = await postForm(form.action, new FormData(form));
      if (data.ok) {
        setCartCount(data.count);
        toast(data.message || 'Đã thêm vào giỏ hàng.', 'success', { href: base + '/gio-hang', text: 'Xem giỏ' });
      } else {
        toast(data.error || 'Không thêm được sản phẩm.', 'error');
      }
    } catch (err) {
      toast(err.message || 'Lỗi kết nối, vui lòng thử lại.', 'error');
    } finally {
      btn.classList.remove('is-loading'); btn.disabled = false;
      form.dispatchEvent(new CustomEvent('variant:refresh'));
    }
  });

  // ---------------- Chống bấm gửi nhiều lần
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (e.defaultPrevented) return;
    if (form.matches('[data-confirm]') && !window.confirm(form.dataset.confirm)) { e.preventDefault(); return; }
    const btn = e.submitter && e.submitter.matches('[data-submit-once]') ? e.submitter : $('[data-submit-once]', form);
    if (!btn) return;
    if (form.dataset.submitted === '1') { e.preventDefault(); return; }
    form.dataset.submitted = '1';
    btn.classList.add('is-loading');
    setTimeout(() => { btn.disabled = true; }, 0);
    // Cho phép thử lại nếu người dùng quay lại trang (bfcache)
    window.addEventListener('pageshow', () => { form.dataset.submitted = ''; btn.disabled = false; btn.classList.remove('is-loading'); }, { once: true });
  });

  // ---------------- Bộ tăng/giảm số lượng
  $$('[data-qty]').forEach((q) => {
    const input = $('input', q);
    const dec = $('[data-qty-dec]', q);
    const inc = $('[data-qty-inc]', q);
    const clampVal = () => {
      const min = Number(input.min || 0); const max = Number(input.max || 99);
      let v = parseInt(input.value, 10); if (isNaN(v)) v = min || 1;
      input.value = Math.max(min, Math.min(max, v));
      dec.disabled = Number(input.value) <= min; inc.disabled = Number(input.value) >= max;
    };
    let t = null;
    const changed = () => {
      clampVal();
      if (input.hasAttribute('data-autosubmit-qty')) { clearTimeout(t); t = setTimeout(() => input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit(), 500); }
    };
    dec.addEventListener('click', () => { input.value = Number(input.value) - 1; changed(); });
    inc.addEventListener('click', () => { input.value = Number(input.value) + 1; changed(); });
    input.addEventListener('change', changed);
    input.addEventListener('refresh', clampVal);
    clampVal();
  });

  // ---------------- Chọn biến thể (giá, tồn kho, ảnh gắn theo SKU)
  const vform = $('[data-variant-form]');
  if (vform) {
    const variants = JSON.parse($('[data-variants]', vform).textContent || '[]');
    const pdp = $('[data-pdp]');
    const update = () => {
      const checked = $('input[name="sku_id"]:checked', vform) || $('input[name="sku_id"]', vform);
      const v = variants.find((x) => String(x.id) === String(checked && checked.value)) || variants[0];
      if (!v) return;
      $('[data-v-price]', pdp).textContent = v.price;
      const cmp = $('[data-v-compare]', pdp); const disc = $('[data-v-discount]', pdp);
      cmp.hidden = !v.compare; cmp.textContent = v.compare || '';
      disc.hidden = !v.discount; disc.textContent = '-' + v.discount + '%';
      $('[data-v-sku]', pdp).textContent = v.sku;
      const stock = $('[data-v-stock]', pdp);
      stock.textContent = v.available <= 0 ? 'Hết hàng' : (v.available <= 5 ? 'Chỉ còn ' + v.available : 'Còn hàng');
      stock.className = 'stock stock--' + (v.available <= 0 ? 'out' : v.available <= 5 ? 'low' : 'in');
      const name = $('[data-v-name]', pdp); if (name) name.textContent = v.name;
      const discontinued = $('[data-buy-btn]', vform).textContent.indexOf('Ngừng') >= 0;
      const off = discontinued || v.available <= 0;
      $('[data-buy-btn]', vform).disabled = off;
      $('[data-buynow-btn]', vform).disabled = off;
      $('[data-buy-label]', vform).textContent = discontinued ? 'Ngừng kinh doanh' : (v.available <= 0 ? 'Hết hàng' : 'Thêm vào giỏ');
      const qty = $('input[name="quantity"]', vform);
      qty.max = Math.max(1, Math.min(Number(qty.getAttribute('max') || 10), v.available || 1));
      qty.dispatchEvent(new Event('refresh'));
      if (v.image) showImage(v.image);
    };
    $$('input[name="sku_id"]', vform).forEach((r) => r.addEventListener('change', update));
  }

  // ---------------- Thư viện ảnh / 3D trong trang chi tiết
  const gallery = $('[data-gallery]');
  function showImage(src) {
    if (!gallery) return;
    const img = $('[data-gallery-image]', gallery);
    const v3d = $('[data-gallery-3d]', gallery);
    img.src = src; img.hidden = false;
    if (v3d) v3d.hidden = true;
    $$('.gallery__thumbs button', gallery).forEach((b) => b.setAttribute('aria-current', b.dataset.thumb === src ? 'true' : 'false'));
  }
  if (gallery) {
    $$('[data-thumb]', gallery).forEach((b) => b.addEventListener('click', () => showImage(b.dataset.thumb)));
    const t3d = $('[data-thumb-3d]', gallery);
    t3d && t3d.addEventListener('click', () => {
      $('[data-gallery-image]', gallery).hidden = true;
      $('[data-gallery-3d]', gallery).hidden = false;
      $$('.gallery__thumbs button', gallery).forEach((b) => b.setAttribute('aria-current', b === t3d ? 'true' : 'false'));
    });
  }

  // ---------------- Tabs
  $$('[data-tabs]').forEach((tabs) => {
    const btns = $$('[role="tab"]', tabs);
    const select = (btn) => {
      btns.forEach((b) => {
        const on = b === btn;
        b.setAttribute('aria-selected', on ? 'true' : 'false');
        b.tabIndex = on ? 0 : -1;
        document.getElementById(b.getAttribute('aria-controls')).hidden = !on;
      });
    };
    btns.forEach((b, i) => {
      b.addEventListener('click', () => select(b));
      b.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
          const n = btns[(i + (e.key === 'ArrowRight' ? 1 : -1) + btns.length) % btns.length];
          select(n); n.focus();
        }
      });
    });
  });

  // ---------------- Bộ lọc
  const filters = $('[data-filters]');
  function closeFilters() { if (filters) filters.classList.remove('is-open'); }
  if (filters) {
    $$('[data-filters-open]').forEach((b) => b.addEventListener('click', () => { filters.classList.add('is-open'); const f = $('input, button', filters); f && f.focus(); }));
    $$('[data-filters-close]').forEach((b) => b.addEventListener('click', closeFilters));
    filters.addEventListener('change', (e) => {
      if (window.matchMedia('(min-width: 901px)').matches && e.target.type === 'checkbox') filters.submit();
    });
  }
  $$('[data-autosubmit]').forEach((s) => s.addEventListener('change', () => s.form.submit()));

  // ---------------- Sao chép mã giảm giá
  const fallbackCopy = (text) => {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.cssText = 'position:fixed;left:-9999px;opacity:0';
    document.body.appendChild(ta);
    ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    ta.remove();
    return ok;
  };
  const COUPON_STORE = 'lb_saved_coupons';
  const loadSavedCoupons = () => {
    try {
      const raw = JSON.parse(localStorage.getItem(COUPON_STORE) || '[]');
      return Array.isArray(raw) ? raw.filter((c) => typeof c === 'string' && /^[A-Z0-9_-]{2,40}$/.test(c)) : [];
    } catch (e) { return []; }
  };
  const saveCoupon = (code) => {
    const clean = String(code || '').trim().toUpperCase();
    if (!/^[A-Z0-9_-]{2,40}$/.test(clean)) return;
    try {
      const list = [clean, ...loadSavedCoupons().filter((c) => c !== clean)].slice(0, 8);
      localStorage.setItem(COUPON_STORE, JSON.stringify(list));
    } catch (e) { /* bỏ qua nếu trình duyệt chặn localStorage */ }
  };
  $$('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
    const code = b.dataset.copy || '';
    let copied = false;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      try { await navigator.clipboard.writeText(code); copied = true; } catch (e) { copied = false; }
    }
    if (!copied) copied = fallbackCopy(code);
    saveCoupon(code);
    if (!b.dataset.origLabel) b.dataset.origLabel = b.textContent;
    b.textContent = 'Đã lưu ✓';
    clearTimeout(b._copyTimer);
    b._copyTimer = setTimeout(() => { b.textContent = b.dataset.origLabel; }, 2200);
    toast(copied ? 'Đã lưu & sao chép mã ' + code : 'Đã lưu mã: ' + code, copied ? 'success' : 'info');
  }));
  $$('[data-voucher-cond]').forEach((b) => b.addEventListener('click', () => {
    toast(b.dataset.voucherCond || '', 'info');
  }));
  const consumed = $('[data-consumed-coupon]');
  if (consumed) {
    const used = String(consumed.dataset.consumedCoupon || '').trim().toUpperCase();
    try {
      const left = loadSavedCoupons().filter((c) => c !== used);
      localStorage.setItem(COUPON_STORE, JSON.stringify(left));
    } catch (e) { /* bỏ qua */ }
  }
  const savedBox = $('[data-saved-coupons]');
  const couponInput = $('#coupon');
  if (savedBox && couponInput && couponInput.form) {
    const saved = loadSavedCoupons();
    if (saved.length) {
      const active = couponInput.value.trim().toUpperCase();
      const label = document.createElement('span');
      label.className = 'saved-coupons__label';
      label.textContent = 'Mã đã lưu:';
      savedBox.appendChild(label);
      saved.forEach((code) => {
        const chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'saved-coupon' + (code === active ? ' is-active' : '');
        chip.textContent = code;
        chip.setAttribute('aria-pressed', code === active ? 'true' : 'false');
        chip.addEventListener('click', () => {
          couponInput.value = code;
          couponInput.form.submit(); // dùng form.submit() để không gửi nhầm nút "Bỏ" nếu đang có mã khác
        });
        savedBox.appendChild(chip);
      });
      savedBox.hidden = false;
    }
  }

  // ---------------- Slider banner trang chủ (tự chuyển, dừng khi người dùng tương tác)
  const slides = $('[data-slides]');
  if (slides) {
    const items = $$('[data-slide]', slides);
    const dots = $$('[data-slide-to]', slides);
    let idx = Math.max(0, items.findIndex((s) => s.classList.contains('is-active')));
    let timer = null; let paused = false;
    const go = (i) => {
      idx = (i + items.length) % items.length;
      items.forEach((s, k) => { s.classList.toggle('is-active', k === idx); s.hidden = k !== idx; });
      dots.forEach((d, k) => d.setAttribute('aria-current', k === idx ? 'true' : 'false'));
    };
    const stop = () => { clearTimeout(timer); timer = null; };
    // Slide 3D được giữ lâu hơn (14s) để khách kịp xem mô hình xoay
    const start = () => {
      stop();
      if (items.length < 2 || reduceMotion || paused) return;
      const wait = items[idx].classList.contains('slide--3d') ? 14000 : 6000;
      timer = setTimeout(() => { go(idx + 1); start(); }, wait);
    };
    dots.forEach((d) => d.addEventListener('click', () => { go(Number(d.dataset.slideTo)); start(); }));
    const prev = $('[data-slide-prev]', slides); const next = $('[data-slide-next]', slides);
    prev && prev.addEventListener('click', () => { go(idx - 1); start(); });
    next && next.addEventListener('click', () => { go(idx + 1); start(); });
    slides.addEventListener('pointerenter', () => { paused = true; stop(); });
    slides.addEventListener('pointerleave', () => { paused = false; start(); });
    slides.addEventListener('focusin', () => { paused = true; stop(); });
    // Đang xoay mô hình 3D trên slide đầu thì không tự chuyển slide nữa
    slides.addEventListener('pointerdown', (e) => { if (e.target.closest('.viewer3d')) { paused = true; stop(); } });
    document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));
    start();
  }

  // ---------------- Dải cuộn ngang: nút trái/phải + kéo chuột (khi có data-rail-drag)
  $$('[data-rail]').forEach((rail) => {
    const track = $('[data-rail-track]', rail);
    const prev = $('[data-rail-prev]', rail); const next = $('[data-rail-next]', rail);
    const update = () => {
      const max = track.scrollWidth - track.clientWidth - 2;
      prev.disabled = track.scrollLeft <= 2;
      next.disabled = track.scrollLeft >= max;
    };
    const step = (dir) => track.scrollBy({ left: dir * track.clientWidth * 0.9, behavior: reduceMotion ? 'auto' : 'smooth' });
    prev.addEventListener('click', () => step(-1));
    next.addEventListener('click', () => step(1));
    if (track.hasAttribute('data-rail-drag')) {
      let down = false; let dragged = false; let startX = 0; let startLeft = 0;
      track.addEventListener('pointerdown', (e) => {
        if (e.pointerType !== 'mouse' || e.button !== 0) return;
        down = true; dragged = false; startX = e.clientX; startLeft = track.scrollLeft;
      });
      window.addEventListener('pointermove', (e) => {
        if (!down) return;
        const dx = e.clientX - startX;
        if (!dragged && Math.abs(dx) > 6) {
          dragged = true;
          track.classList.add('is-dragging');
        }
        if (dragged) track.scrollLeft = startLeft - dx;
      });
      window.addEventListener('pointerup', () => {
        if (!down) return;
        down = false;
        track.classList.remove('is-dragging');
        if (dragged) {
          setTimeout(() => { dragged = false; }, 0);
        }
      });
      track.addEventListener('click', (e) => {
        if (dragged) { e.preventDefault(); e.stopPropagation(); }
      }, true);
    }
    track.addEventListener('scroll', update, { passive: true });
    if ('ResizeObserver' in window) new ResizeObserver(update).observe(track); else window.addEventListener('resize', update);
    update();
  });

  // ---------------- Đồng hồ đếm ngược chiến dịch (mốc kết thúc lấy từ CSDL; bù lệch giờ máy khách bằng giờ máy chủ)
  $$('[data-countdown]').forEach((cd) => {
    const end = Number(cd.dataset.end);
    const skew = Number(cd.dataset.now) - Date.now();
    const wrap = cd.closest('[data-countdown-wrap]');
    const parts = { d: $('[data-cd="d"]', cd), h: $('[data-cd="h"]', cd), m: $('[data-cd="m"]', cd), s: $('[data-cd="s"]', cd) };
    const pad = (n) => String(n).padStart(2, '0');
    let t = null;
    const tick = () => {
      let left = Math.max(0, Math.floor((end - (Date.now() + skew)) / 1000));
      const d = Math.floor(left / 86400); left %= 86400;
      const h = Math.floor(left / 3600); left %= 3600;
      const m = Math.floor(left / 60); const s = left % 60;
      parts.d.textContent = pad(d); parts.h.textContent = pad(h); parts.m.textContent = pad(m); parts.s.textContent = pad(s);
      cd.setAttribute('aria-label', `Còn ${d} ngày ${h} giờ ${m} phút`);
      if (end - (Date.now() + skew) <= 0) {
        clearInterval(t);
        if (wrap) { wrap.classList.add('is-ended'); const l = $('.campaign__label', wrap); if (l) l.textContent = 'Chương trình đã kết thúc'; }
      }
    };
    tick();
    t = setInterval(tick, 1000);
  });

  // ---------------- 3D: chỉ tải bundle + mô hình khi viewer gần vùng nhìn thấy
  const viewerSrc = document.body.dataset.viewerSrc;
  let viewerModule = null;
  function loadViewer() {
    if (!viewerModule) viewerModule = import(viewerSrc);
    return viewerModule;
  }
  function mountViewer(el) {
    loadViewer().then((m) => m.mount(el)).catch((err) => {
      console.warn('Không tải được trình xem 3D', err);
      el.classList.add('is-fallback', 'is-error');
      const st = $('.viewer3d__status', el); if (st) st.textContent = 'Không tải được trình xem 3D - đang hiển thị ảnh.';
    });
  }
  const viewers = $$('[data-viewer]');
  if (viewers.length && viewerSrc) {
    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((entries) => {
        entries.forEach((en) => { if (en.isIntersecting) { io.unobserve(en.target); mountViewer(en.target); } });
      }, { rootMargin: '250px 0px' });
      viewers.forEach((v) => io.observe(v));
      window.LumiereObserveViewer = (v) => io.observe(v);
    } else {
      viewers.forEach(mountViewer);
    }
  }

  // ---------------- Khu trưng bày theo cuộn
  const showcase = $('[data-showcase]');
  if (showcase) {
    const steps = $$('[data-showcase-steps] li', showcase);
    const onScroll = () => {
      const r = showcase.getBoundingClientRect();
      const vh = window.innerHeight;
      const p = Math.max(0, Math.min(1, (vh - r.top) / (r.height + vh)));
      showcase.style.setProperty('--scroll-progress', p.toFixed(3));
      const k = p < 0.42 ? 0 : p < 0.62 ? 1 : 2;
      steps.forEach((li, i) => li.classList.toggle('is-active', i === k));
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
    $$('[data-showcase-pick]', showcase).forEach((btn) => btn.addEventListener('click', () => {
      const d = JSON.parse(btn.dataset.showcasePick);
      const stage = $('[data-showcase-stage]', showcase);
      const old = $('[data-viewer]', stage);
      if (old && old.__viewer) old.__viewer.dispose();
      old.dataset.model = d.model; old.dataset.yaw = d.yaw; old.dataset.pitch = d.pitch; old.dataset.zoom = d.zoom;
      old.dataset.label = d.name + ' - mô hình 3D, kéo ngang để xoay';
      const poster = $('.viewer3d__poster', old); poster.src = d.poster; poster.alt = d.name;
      old.classList.remove('is-error', 'is-fallback', 'is-ready');
      mountViewer(old);
      $('[data-showcase-name]', showcase).textContent = d.name;
      $('[data-showcase-desc]', showcase).textContent = d.desc;
      $('[data-showcase-price]', showcase).textContent = d.price;
      $('[data-showcase-link]', showcase).href = d.url;
      $$('[data-showcase-pick]', showcase).forEach((b) => b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'));
    }));
  }
})();
