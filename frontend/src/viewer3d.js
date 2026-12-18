/**
 * LUMIERE BEAUTY - Trình xem sản phẩm 3D (Mai phụ trách).
 * Một bộ render duy nhất: Three.js (phiên bản khóa trong frontend/package.json).
 *
 * Chế độ (data-mode):
 *  - hero   : nghiêng nhẹ theo con trỏ + tự xoay chậm khi rảnh, kéo để xoay
 *  - scroll : xoay theo tiến trình cuộn của CHÍNH khu trưng bày ([data-scroll-section])
 *  - detail : trang chi tiết - kéo để xoay, nút phóng to/thu nhỏ, không tự xoay
 *
 * Nguyên tắc:
 *  - Điều khiển tự động (con trỏ, cuộn, tự xoay) và thao tác trực tiếp (kéo/chạm) tách bạch:
 *    khi người dùng đang kéo hoặc vừa kéo, tự động tạm dừng; nút "Góc nhìn mặc định" đưa về ban đầu.
 *  - Canvas đặt touch-action: pan-y => trên điện thoại vuốt dọc vẫn cuộn trang bình thường,
 *    chỉ vuốt ngang mới xoay mô hình. Không chặn con lăn chuột.
 *  - Poster 2D hiển thị trước; lỗi/thiếu file/không hỗ trợ WebGL => giữ poster.
 *  - Dừng vẽ khi ra khỏi màn hình hoặc tab ẩn; giới hạn pixel ratio trên máy yếu; giải phóng tài nguyên khi tháo.
 */
import {
  ACESFilmicToneMapping, Box3, CanvasTexture, Color, DirectionalLight, Group, HemisphereLight, Mesh,
  MeshBasicMaterial, PerspectiveCamera, PlaneGeometry, PMREMGenerator, Scene, SRGBColorSpace, Vector3, WebGLRenderer,
} from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { MeshoptDecoder } from 'three/examples/jsm/libs/meshopt_decoder.module.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';

const TAU = Math.PI * 2;
const DEG = Math.PI / 180;
const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
const damp = (cur, target, lambda, dt) => cur + (target - cur) * (1 - Math.exp(-lambda * dt));

export function supportsWebGL() {
  try {
    const c = document.createElement('canvas');
    return !!(window.WebGLRenderingContext && (c.getContext('webgl2') || c.getContext('webgl')));
  } catch (e) {
    return false;
  }
}

function isWeakDevice() {
  const mem = navigator.deviceMemory || 8;
  const cores = navigator.hardwareConcurrency || 8;
  return mem <= 4 || cores <= 4 || window.matchMedia('(max-width: 767px)').matches;
}

function shadowTexture() {
  const c = document.createElement('canvas');
  c.width = c.height = 128;
  const g = c.getContext('2d');
  const grd = g.createRadialGradient(64, 64, 4, 64, 64, 62);
  grd.addColorStop(0, 'rgba(40,20,30,0.42)');
  grd.addColorStop(1, 'rgba(40,20,30,0)');
  g.fillStyle = grd;
  g.fillRect(0, 0, 128, 128);
  const t = new CanvasTexture(c);
  t.colorSpace = SRGBColorSpace;
  return t;
}

export function mount(el, overrides = {}) {
  if (el.__viewer) return el.__viewer;
  const opts = {
    src: el.dataset.model,
    mode: el.dataset.mode || 'detail',
    yaw: Number(el.dataset.yaw || 0) * DEG,
    pitch: Number(el.dataset.pitch || 6) * DEG,
    zoom: clamp(Number(el.dataset.zoom || 1), 0.6, 1.8),
    ...overrides,
  };
  const status = el.querySelector('.viewer3d__status');
  const setStatus = (txt) => { if (status) status.textContent = txt || ''; };

  if (!opts.src || !supportsWebGL()) {
    el.classList.add('is-fallback');
    setStatus(opts.src ? 'Thiết bị không hỗ trợ 3D - đang hiển thị ảnh sản phẩm.' : '');
    return null;
  }

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const renderer = new WebGLRenderer({ antialias: !isWeakDevice(), alpha: true, powerPreference: 'low-power' });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, isWeakDevice() ? 1.25 : 2));
  renderer.outputColorSpace = SRGBColorSpace;
  renderer.toneMapping = ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.05;
  const canvas = renderer.domElement;
  canvas.className = 'viewer3d__canvas';
  canvas.setAttribute('role', 'img');
  canvas.setAttribute('aria-label', el.dataset.label || 'Mô hình 3D sản phẩm, kéo để xoay');
  el.appendChild(canvas);

  const scene = new Scene();
  const pmrem = new PMREMGenerator(renderer);
  const envTex = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
  scene.environment = envTex;
  scene.add(new HemisphereLight(0xfff6ef, 0xe8d9d2, 0.6));
  const key = new DirectionalLight(0xffffff, 1.4);
  key.position.set(2, 3, 2.5);
  scene.add(key);
  const rim = new DirectionalLight(new Color('#ffd9c7'), 0.6);
  rim.position.set(-2.5, 1.5, -2);
  scene.add(rim);
  const isStage = opts.mode === 'stage';
  if (isStage) {
    // Sân khấu tối: ánh sáng ấm, viền vàng hai bên để vỏ kim loại & thỏi son bắt sáng
    renderer.toneMappingExposure = 1.18;
    key.intensity = 2.1;
    rim.color = new Color('#ffc48a');
    rim.intensity = 1.6;
    const rim2 = new DirectionalLight(new Color('#ff9fb0'), 1.1);
    rim2.position.set(2.6, 1.2, -2.2);
    scene.add(rim2);
  }

  const camera = new PerspectiveCamera(30, 1, 0.05, 50);
  const pivot = new Group();
  scene.add(pivot);
  const shadowTex = shadowTexture();
  const shadow = new Mesh(new PlaneGeometry(1.4, 1.4), new MeshBasicMaterial({ map: shadowTex, transparent: true, depthWrite: false }));
  shadow.rotation.x = -Math.PI / 2;
  scene.add(shadow);

  let baseDistance = 4;
  // Sân khấu trên màn hẹp: thu nhỏ một chút để không cắt đầu/đáy sản phẩm
  const initialZoom = opts.mode === 'stage' && el.clientWidth < 520 ? Math.max(0.6, opts.zoom * 0.86) : opts.zoom;
  let zoom = initialZoom;
  let modelHeight = 1.6;
  let modelRadius = 0.9;

  // ---- trạng thái điều khiển
  const st = {
    yaw: opts.yaw, pitch: opts.pitch,          // giá trị đang hiển thị (đã làm mượt)
    userYaw: 0, userPitch: 0,                  // phần do người dùng kéo
    tiltX: 0, tiltY: 0,                        // nghiêng theo con trỏ (tự động)
    spin: 0,                                   // tự xoay khi rảnh (hero)
    scrollYaw: 0,                              // xoay theo cuộn (scroll)
    t: 0, intro: 0, loaded: false,             // sân khấu (stage): lơ lửng + màn xoay giới thiệu
    dragging: false, lastInteract: 0, px: 0, py: 0, pointerType: 'mouse',
  };
  const MANUAL_HOLD_MS = 4000;
  const manual = () => st.dragging || performance.now() - st.lastInteract < MANUAL_HOLD_MS;

  function resize() {
    const w = Math.max(1, el.clientWidth);
    const h = Math.max(1, el.clientHeight);
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    // Khoảng cách theo bán kính khối bao => sản phẩm rộng (hũ kem) hay cao (chai) đều nằm gọn khung hình
    const vHalf = (camera.fov * DEG) / 2;
    const hHalf = Math.atan(Math.tan(vHalf) * camera.aspect);
    baseDistance = (modelRadius * 1.08) / Math.sin(Math.min(vHalf, hHalf));
    requestRender();
  }

  // ---- sự kiện người dùng
  const onPointerDown = (e) => {
    if (e.button !== undefined && e.button !== 0) return;
    st.dragging = true;
    st.pointerType = e.pointerType || 'mouse';
    st.px = e.clientX; st.py = e.clientY;
    st.lastInteract = performance.now();
    el.classList.add('is-dragging', 'is-manual');
    if (st.pointerType === 'mouse') canvas.setPointerCapture?.(e.pointerId);
    requestRender();
  };
  const onPointerMove = (e) => {
    const r = el.getBoundingClientRect();
    if (!st.dragging) {
      if (e.pointerType === 'mouse') {
        st.tiltX = clamp(((e.clientX - r.left) / r.width - 0.5) * 2, -1, 1);
        st.tiltY = clamp(((e.clientY - r.top) / r.height - 0.5) * 2, -1, 1);
        requestRender();
      }
      return;
    }
    const dx = e.clientX - st.px;
    const dy = e.clientY - st.py;
    st.px = e.clientX; st.py = e.clientY;
    st.userYaw += dx * 0.012;
    if (st.pointerType === 'mouse') st.userPitch = clamp(st.userPitch + dy * 0.006, -0.6, 0.6); // cảm ứng: chỉ xoay ngang
    st.lastInteract = performance.now();
    requestRender();
  };
  const endDrag = () => {
    if (!st.dragging) return;
    st.dragging = false;
    st.lastInteract = performance.now();
    el.classList.remove('is-dragging');
  };
  const onLeave = () => { st.tiltX = 0; st.tiltY = 0; requestRender(); };
  const onKey = (e) => {
    const k = { ArrowLeft: -0.2, ArrowRight: 0.2 }[e.key];
    if (k) { st.userYaw += k; st.lastInteract = performance.now(); el.classList.add('is-manual'); e.preventDefault(); requestRender(); }
  };
  canvas.tabIndex = 0;
  canvas.addEventListener('pointerdown', onPointerDown);
  window.addEventListener('pointermove', onPointerMove, { passive: true });
  window.addEventListener('pointerup', endDrag, { passive: true });
  canvas.addEventListener('pointercancel', endDrag); // trình duyệt giành cử chỉ cuộn dọc
  el.addEventListener('pointerleave', onLeave);
  canvas.addEventListener('keydown', onKey);

  function reset() {
    st.userYaw = 0; st.userPitch = 0; st.spin = 0; st.lastInteract = 0;
    zoom = initialZoom;
    el.classList.remove('is-manual');
    requestRender();
  }
  function zoomBy(f) { zoom = clamp(zoom * f, 0.6, 1.8); requestRender(); }
  const resetBtn = el.querySelector('[data-viewer-reset]');
  const zoomIn = el.querySelector('[data-viewer-zoom="in"]');
  const zoomOut = el.querySelector('[data-viewer-zoom="out"]');
  resetBtn?.addEventListener('click', reset);
  const zin = () => zoomBy(1.15);
  const zout = () => zoomBy(1 / 1.15);
  zoomIn?.addEventListener('click', zin);
  zoomOut?.addEventListener('click', zout);

  // ---- tiến trình cuộn của khu trưng bày (không phải cả trang)
  const section = opts.mode === 'scroll' ? (el.closest('[data-scroll-section]') || el) : null;
  function onScroll() {
    if (!section || reduceMotion) return;
    const r = section.getBoundingClientRect();
    const vh = window.innerHeight;
    const p = clamp((vh - r.top) / (r.height + vh), 0, 1);
    st.scrollYaw = p * TAU;
    section.style.setProperty('--scroll-progress', p.toFixed(3));
    requestRender();
  }
  if (section) window.addEventListener('scroll', onScroll, { passive: true });

  // ---- vòng lặp vẽ: chỉ chạy khi nhìn thấy & tab hiện
  let visible = false;
  let raf = 0;
  let last = performance.now();
  let dirty = true;
  let disposed = false;
  function requestRender() {
    dirty = true;
    if (!raf && visible && document.visibilityState === 'visible' && !disposed) raf = requestAnimationFrame(frame);
  }
  function frame(now) {
    raf = 0;
    const dt = Math.min(0.05, (now - last) / 1000);
    last = now;
    const isManual = manual();
    const autoOK = !reduceMotion && !isManual;
    if (opts.mode === 'hero' && autoOK) st.spin += dt * 0.35;
    let introYaw = 0;
    let introZoom = 1;
    if (isStage) {
      if (autoOK) st.spin += dt * 0.22;
      st.t += dt;
      if (st.loaded && st.intro < 1) st.intro = reduceMotion ? 1 : Math.min(1, st.intro + dt / 2.2);
      const e = 1 - Math.pow(1 - st.intro, 3);
      introYaw = (1 - e) * Math.PI * 1.35;
      introZoom = 0.72 + 0.28 * e;
      pivot.position.y = reduceMotion ? 0 : Math.sin(st.t * 1.3) * modelHeight * 0.018;
    }
    // Sau thời gian rảnh: phần người dùng kéo nhả dần về 0 ở hero/scroll để tự động tiếp quản êm
    if (!isManual && opts.mode !== 'detail') {
      st.userYaw = damp(st.userYaw, 0, 2.5, dt);
      st.userPitch = damp(st.userPitch, 0, 2.5, dt);
      if (Math.abs(st.userYaw) < 0.002) el.classList.remove('is-manual');
    }
    const tiltYaw = autoOK ? st.tiltX * 0.35 : 0;
    const tiltPitch = autoOK ? st.tiltY * 0.12 : 0;
    const autoYaw = (opts.mode === 'scroll' ? st.scrollYaw : 0) + (opts.mode === 'hero' || isStage ? st.spin : 0) + introYaw;
    const targetYaw = opts.yaw + autoYaw + st.userYaw + tiltYaw;
    const targetPitch = clamp(opts.pitch + st.userPitch + tiltPitch, -0.7, 0.7);
    // khi chuyển sang thao tác tay: giữ nguyên góc hiện tại thay vì giật
    if (isManual && st.frozenAuto == null) { st.frozenAuto = autoYaw; }
    if (!isManual) st.frozenAuto = null;
    const tYaw = isManual ? opts.yaw + (st.frozenAuto || 0) + st.userYaw : targetYaw;
    const lambda = reduceMotion ? 50 : (st.dragging ? 25 : 6);
    st.yaw = damp(st.yaw, tYaw, lambda, dt);
    st.pitch = damp(st.pitch, targetPitch, lambda, dt);
    pivot.rotation.set(st.pitch, st.yaw, 0, 'XYZ');
    const dist = baseDistance / (zoom * introZoom);
    camera.position.set(0, modelHeight * 0.06, dist);
    camera.lookAt(0, 0, 0);
    renderer.render(scene, camera);
    const settling = Math.abs(st.yaw - tYaw) > 0.0005 || Math.abs(st.pitch - targetPitch) > 0.0005;
    const animating = ((opts.mode === 'hero' || isStage) && autoOK) || (isStage && st.intro < 1) || settling || st.dragging || (Math.abs(st.userYaw) > 0.002 && !isManual && opts.mode !== 'detail');
    if (animating || dirty) {
      dirty = false;
      if (animating || isManual) requestRender();
    }
  }

  const io = new IntersectionObserver((entries) => {
    visible = entries[0].isIntersecting;
    if (visible) { last = performance.now(); requestRender(); } else if (raf) { cancelAnimationFrame(raf); raf = 0; }
  }, { threshold: 0.01 });
  io.observe(el);
  const onVis = () => { if (document.visibilityState === 'visible') { last = performance.now(); requestRender(); } else if (raf) { cancelAnimationFrame(raf); raf = 0; } };
  document.addEventListener('visibilitychange', onVis);
  const ro = new ResizeObserver(resize);
  ro.observe(el);

  // ---- tải mô hình
  el.classList.add('is-loading');
  setStatus('Đang tải mô hình 3D…');
  const loader = new GLTFLoader();
  loader.setMeshoptDecoder(MeshoptDecoder); // hỗ trợ GLB nén bằng gltfpack/gltf-transform (EXT_meshopt_compression)
  loader.load(
    opts.src,
    (gltf) => {
      if (disposed) { disposeObject(gltf.scene); return; }
      const model = gltf.scene;
      const box = new Box3().setFromObject(model);
      const size = box.getSize(new Vector3());
      const center = box.getCenter(new Vector3());
      const scale = 1.6 / Math.max(size.y, size.x, size.z, 1e-4);
      model.scale.setScalar(scale);
      model.position.set(-center.x * scale, -center.y * scale, -center.z * scale);
      modelHeight = size.y * scale;
      modelRadius = 0.5 * Math.sqrt(size.x * size.x + size.y * size.y + size.z * size.z) * scale;
      shadow.position.y = -modelHeight / 2 - 0.001;
      shadow.scale.setScalar(Math.max(size.x, size.z) * scale * 1.2);
      pivot.add(model);
      resize();
      el.classList.remove('is-loading');
      el.classList.add('is-ready');
      st.loaded = true;
      setStatus('');
      onScroll();
      requestRender();
      el.dispatchEvent(new CustomEvent('viewer:ready', { bubbles: true }));
    },
    (xhr) => {
      if (xhr.lengthComputable && xhr.total) setStatus('Đang tải mô hình 3D… ' + Math.round((xhr.loaded / xhr.total) * 100) + '%');
    },
    (err) => {
      if (disposed) return;
      console.warn('[viewer3d] Không tải được mô hình', opts.src, err && err.message);
      el.classList.remove('is-loading');
      el.classList.add('is-error', 'is-fallback');
      setStatus('Không tải được mô hình 3D - đang hiển thị ảnh sản phẩm.');
      api.dispose(true);
    }
  );

  function disposeObject(obj) {
    obj.traverse((o) => {
      if (o.geometry) o.geometry.dispose();
      const mats = Array.isArray(o.material) ? o.material : (o.material ? [o.material] : []);
      for (const m of mats) {
        for (const k of Object.keys(m)) { if (m[k] && m[k].isTexture) m[k].dispose(); }
        m.dispose();
      }
    });
  }

  const api = {
    el,
    reset,
    zoomBy,
    dispose(keepStatus) {
      if (disposed) return;
      disposed = true;
      if (raf) cancelAnimationFrame(raf);
      io.disconnect();
      ro.disconnect();
      document.removeEventListener('visibilitychange', onVis);
      window.removeEventListener('pointermove', onPointerMove);
      window.removeEventListener('pointerup', endDrag);
      if (section) window.removeEventListener('scroll', onScroll);
      canvas.removeEventListener('pointerdown', onPointerDown);
      canvas.removeEventListener('pointercancel', endDrag);
      canvas.removeEventListener('keydown', onKey);
      el.removeEventListener('pointerleave', onLeave);
      resetBtn?.removeEventListener('click', reset);
      zoomIn?.removeEventListener('click', zin);
      zoomOut?.removeEventListener('click', zout);
      disposeObject(scene);
      shadowTex.dispose();
      envTex.dispose();
      pmrem.dispose();
      renderer.dispose();
      renderer.forceContextLoss();
      canvas.remove();
      el.classList.remove('is-ready', 'is-loading', 'is-manual', 'is-dragging');
      if (!keepStatus) setStatus('');
      delete el.__viewer;
    },
  };
  el.__viewer = api;
  return api;
}

export function unmount(el) {
  el.__viewer?.dispose();
}

// API toàn cục cho trang admin (xem trước mô hình trước khi lưu)
window.LumiereViewer = { mount, unmount, supportsWebGL };
