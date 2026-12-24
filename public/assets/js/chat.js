/* LUMIERE BEAUTY - giao diện trợ lý mua sắm. Chỉ gọi endpoint PHP của website; không có API key ở trình duyệt.
   Câu trả lời được chèn bằng textContent (không render HTML tùy ý từ AI). */
(function () {
  'use strict';
  const panel = document.getElementById('chat-panel');
  if (!panel) return;
  const $ = (s, r = panel) => r.querySelector(s);
  const $$ = (s, r = panel) => Array.from(r.querySelectorAll(s));
  const base = document.body.dataset.base || '';
  const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  const body = $('[data-chat-body]');
  const form = $('[data-chat-form]');
  const input = $('textarea', form);
  const fab = document.querySelector('.chat-fab');
  let busy = false;
  let lastMessage = '';
  const storeKey = 'lumiere_chat_turns_v1';

  function loadStored() {
    try { return JSON.parse(sessionStorage.getItem(storeKey) || '[]'); } catch (e) { return []; }
  }
  function saveStored(turns) {
    try { sessionStorage.setItem(storeKey, JSON.stringify(turns.slice(-8))); } catch (e) { /* */ }
  }

  function open(prompt) {
    panel.classList.add('is-open');
    document.querySelectorAll('[data-chat-open]').forEach((b) => b.setAttribute('aria-expanded', 'true'));
    if (fab) fab.hidden = true;
    if (prompt) input.value = prompt;
    setTimeout(() => input.focus(), 30);
  }
  function close() {
    panel.classList.remove('is-open');
    document.querySelectorAll('[data-chat-open]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
    if (fab) { fab.hidden = false; fab.focus(); }
  }
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-chat-open]');
    if (b) { e.preventDefault(); open(b.dataset.chatPrompt || ''); }
  });
  $('[data-chat-close]').addEventListener('click', close);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && panel.classList.contains('is-open')) close(); });

  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }
  function scroll() { body.scrollTop = body.scrollHeight; }

  function profile() {
    const p = {};
    $$('[data-profile]').forEach((i) => { if (i.value) p[i.dataset.profile] = i.value; });
    p.concerns = $$('[data-profile-concern]:checked').map((c) => c.value);
    p.avoid = $$('[data-profile-avoid]:checked').map((c) => c.value);
    return p;
  }

  function productCard(c) {
    const card = el('div', 'mcard');
    const img = el('img'); img.src = c.image; img.alt = ''; img.loading = 'lazy';
    const info = el('div');
    const name = el('a', 'mcard__name', c.name); name.href = c.url;
    info.append(name, el('div', 'small muted', c.brand));
    const price = el('div', 'price');
    price.append(el('span', 'price__now', c.price_text));
    if (c.compare_text) price.append(el('span', 'price__old', c.compare_text));
    info.append(price);
    if (!c.in_stock) info.append(el('div', 'stock stock--out', 'Hết hàng'));
    if (c.reason) info.append(el('div', 'mcard__reason', c.reason));
    const act = el('div', 'mcard__actions');
    const view = el('a', 'btn btn--outline', 'Xem chi tiết'); view.href = c.url;
    act.append(view);
    if (c.in_stock && c.variant_count === 1) {
      const add = el('button', 'btn', 'Thêm giỏ'); add.type = 'button';
      add.addEventListener('click', async () => {
        add.classList.add('is-loading'); add.disabled = true;
        const fd = new FormData(); fd.append('sku_id', c.default_sku_id); fd.append('quantity', '1');
        try {
          const data = await window.LumierePost(base + '/gio-hang/them', fd);   // backend kiểm tra lại tồn kho/giá
          if (data.ok) { window.LumiereSetCartCount(data.count); window.LumiereToast(data.message, 'success', { href: base + '/gio-hang', text: 'Xem giỏ' }); }
          else window.LumiereToast(data.error, 'error');
        } catch (e) { window.LumiereToast(e.message, 'error'); }
        add.classList.remove('is-loading'); add.disabled = false;
      });
      act.append(add);
    } else if (c.in_stock) {
      const pick = el('a', 'btn', 'Chọn phân loại'); pick.href = c.url; act.append(pick);
    }
    info.append(act);
    card.append(img, info);
    return card;
  }

  function renderReply(d) {
    const msg = el('div', 'msg msg--bot');
    msg.append(document.createTextNode(d.answer || ''));
    if (d.safety) msg.append(el('div', 'msg__safety', d.safety));
    if (d.products && d.products.length) {
      const list = el('div', 'msg__products');
      d.products.forEach((c) => list.append(productCard(c)));
      msg.append(list);
    }
    if (d.routine && d.routine.length) {
      const r = el('div', 'routine');
      d.routine.forEach((s, i) => {
        const step = el('div', 'routine__step');
        step.append(el('strong', null, (i + 1) + '. ' + s.step), document.createTextNode(s.note ? ' - ' + s.note : ''));
        if (s.product) { const a = el('a', 'link-more', ' ' + s.product.name + ' (' + s.product.price_text + ')'); a.href = s.product.url; step.append(el('br'), a); }
        r.append(step);
      });
      msg.append(r);
    }
    if (d.questions && d.questions.length) {
      const q = el('div', 'chat-quick'); q.style.padding = '8px 0 0'; q.style.background = 'transparent';
      d.questions.forEach((t) => { const b = el('button', null, t); b.type = 'button'; b.addEventListener('click', () => { if (!input.value.trim()) input.placeholder = t; input.focus(); }); q.append(b); });
      msg.append(q);
    }
    const note = d.mode === 'basic' ? (d.notice || 'Chế độ gợi ý cơ bản (theo quy tắc).') : (d.notice || 'Trả lời bởi AI dựa trên dữ liệu cửa hàng; giá & tồn kho lấy từ hệ thống.');
    msg.append(el('div', 'msg__notice', note));
    body.append(msg);
    scroll();
  }

  async function send(text) {
    if (busy) return;
    text = text.trim();
    if (!text) return;
    busy = true;
    lastMessage = text;
    body.append(el('div', 'msg msg--user', text));
    const typing = el('div', 'msg msg--bot typing'); typing.setAttribute('aria-label', 'Đang trả lời'); typing.innerHTML = '<i></i><i></i><i></i>';
    body.append(typing); scroll();
    const btn = $('button[type="submit"]', form); btn.disabled = true;
    try {
      const res = await fetch(base + '/api/chat', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify({ message: text, profile: profile() }),
      });
      let data = null; try { data = await res.json(); } catch (e) { /* */ }
      typing.remove();
      if (!data || !data.ok) throw new Error((data && data.error) || (res.status === 403 ? 'Phiên làm việc đã hết hạn, vui lòng tải lại trang.' : 'Trợ lý chưa phản hồi được.'));
      renderReply(data);
      const turns = loadStored();
      turns.push({ q: text, d: data });
      saveStored(turns);
    } catch (e) {
      typing.remove();
      const err = el('div', 'msg msg--bot msg--error', e.message || 'Lỗi kết nối.');
      const retry = el('button', 'btn btn--light btn--sm', 'Thử lại'); retry.type = 'button'; retry.style.marginTop = '8px'; retry.style.display = 'block';
      retry.addEventListener('click', () => { err.remove(); body.lastElementChild && body.lastElementChild.classList.contains('msg--user') && body.lastElementChild.remove(); send(lastMessage); });
      err.append(retry);
      body.append(err); scroll();
    } finally {
      busy = false; btn.disabled = false;
    }
  }

  loadStored().forEach((t) => {
    if (t && t.q && t.d) { body.append(el('div', 'msg msg--user', t.q)); renderReply(t.d); }
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (busy) return;
    const t = input.value;
    if (!t.trim()) return;
    input.value = '';
    send(t);
  });
  input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
  $$('[data-chat-quick] button').forEach((b) => b.addEventListener('click', () => send(b.textContent)));
  $('[data-chat-reset]').addEventListener('click', async () => {
    try { sessionStorage.removeItem(storeKey); } catch (e) { /* */ }
    try { await fetch(base + '/api/chat/reset', { method: 'POST', headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' }, credentials: 'same-origin' }); } catch (e) { /* */ }
    $$('.msg', body).slice(1).forEach((m) => m.remove());
  });
})();
