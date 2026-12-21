/*!
 * SAVFIN Support widget — core (v1.0.0)
 *
 *   SavfinSupport.init({ variant: 12, container: '#savfin-support', contacts: {...} })
 *
 * - Only the selected variant (11 | 12) is loaded and active.
 * - Everything lives in a Shadow DOM: site CSS cannot touch the widget, the widget cannot touch the site.
 * - three.js r128 is loaded from ./vendor (local file, no CDN) in a private scope (no window.THREE).
 * - No contact data is stored here: items come from init() options (your PHP/MySQL data).
 * - destroy() stops the animation loop, disposes WebGL (geometries, materials, textures, renderer),
 *   removes every event listener and the DOM.
 */
(function (win, doc) {
  'use strict';
  var S = win.SavfinSupport = win.SavfinSupport || {};
  if (S.version) return;
  S.version = '1.0.0';
  S.variants = S.variants || {};
  S.current = null;

  /* ───────── base path (folder this file was loaded from) ───────── */
  function scriptBase() {
    var s = doc.currentScript;
    if (!s || !s.src) {
      var a = doc.getElementsByTagName('script');
      for (var i = a.length - 1; i >= 0; i--) if (/support(\.min)?\.js(\?|#|$)/.test(a[i].src)) { s = a[i]; break; }
    }
    return s && s.src ? s.src.replace(/[?#].*$/, '').replace(/[^\/]*$/, '') : '';
  }
  var BASE = scriptBase();

  /* ───────── tiny helpers (same maths as the original demo) ───────── */
    var $ = function (s, r) { return (r || doc).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || doc).querySelectorAll(s)); };
  var mk = function (tag, cls, html) { var e = doc.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; };
  var cl = function (x, a, b) { if (a === undefined) a = 0; if (b === undefined) b = 1; return Math.max(a, Math.min(b, x)); };
  var lerp = function (a, b, t) { return a + (b - a) * t; };
  var eo = function (x) { return 1 - Math.pow(1 - x, 3); };
  var eio = function (x) { return x < .5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2; };
  var eb = function (x) { var c = 1.70158; return 1 + (c + 1) * Math.pow(x - 1, 3) + c * Math.pow(x - 1, 2); };
  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (m) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]; }); };
  function Sp(x, k, d) { this.x = x === undefined ? 0 : x; this.v = 0; this.to = this.x; this.k = k === undefined ? 170 : k; this.d = d === undefined ? 20 : d; }
  Sp.prototype.step = function (dt) {
    var n = Math.max(1, Math.ceil(dt / .008)), s = dt / n;
    for (var i = 0; i < n; i++) { var f = -this.k * (this.x - this.to) - this.d * this.v; this.v += f * s; this.x += this.v * s; }
    return this.x;
  };

  /* ───────── icons (inline SVG paths, used for the cube faces, plane tiles and menu chips) ───────── */
  var P = {
    tg: '<path d="M21.2 4.4 2.9 11.5c-1.2.5-1.2 1.2-.2 1.5l4.6 1.4 1.8 5.5c.2.6.4.8.9.8.4 0 .6-.2.9-.5l2.3-2.2 4.8 3.5c.9.5 1.5.2 1.7-.8L22.9 6c.3-1.3-.5-1.9-1.7-1.6Z" fill="currentColor"/><path d="m8.6 14.6 8.6-5.5" stroke="rgba(0,0,0,.2)" stroke-width="1.2" stroke-linecap="round"/>',
    wa: '<path d="M12 3.1a8.9 8.9 0 0 0-7.7 13.3L3.1 20.9l4.6-1.2A8.9 8.9 0 1 0 12 3.1Z" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/><path d="M9 7.8c.2-.4.4-.4.7-.4h.5c.2 0 .4 0 .5.4l.7 1.7c.1.2 0 .4-.1.6l-.5.6c-.1.2-.2.3 0 .6.5.9 1.4 1.8 2.4 2.3.2.1.4.1.5-.1l.6-.7c.2-.2.4-.2.6-.1l1.6.8c.2.1.4.2.4.4 0 .4-.1 1.1-.6 1.5-.5.4-1.3.6-2.2.3-2.3-.7-4.3-2.6-5.1-4.9-.3-.9-.1-1.8.4-2.2Z" fill="currentColor"/>',
    ph: '<path d="M5.2 3.8h3.4l1.8 4.6-2.3 1.4a11 11 0 0 0 6 6l1.4-2.3 4.6 1.8v3.4a2 2 0 0 1-2 2.1A16.3 16.3 0 0 1 3.1 5.9a2 2 0 0 1 2.1-2.1Z" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/>',
    faq: '<circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.9"/><path d="M9.4 9.4a2.7 2.7 0 0 1 5.2.9c0 1.8-2.6 2-2.6 3.8M12 17.3v.1" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
    edu: '<path d="M2.5 8 12 4l9.5 4L12 12 2.5 8Z" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/><path d="M6.5 10v4.6c0 1.5 2.5 3 5.5 3s5.5-1.5 5.5-3V10M21.5 8v5.5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>',
    chat: '<path d="M5 4.5h14a2 2 0 0 1 2 2v8.5a2 2 0 0 1-2 2h-7.6L7 20.6V17H5a2 2 0 0 1-2-2V6.5a2 2 0 0 1 2-2Z" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/><path d="M8 10.8h.01M12 10.8h.01M16 10.8h.01" stroke="currentColor" stroke-width="2.7" stroke-linecap="round"/>',
    head: '<path d="M4 15.5V12a8 8 0 0 1 16 0v3.5" fill="none" stroke="currentColor" stroke-width="1.9"/><rect x="2.8" y="13" width="4.4" height="7" rx="1.8" fill="currentColor"/><rect x="16.8" y="13" width="4.4" height="7" rx="1.8" fill="currentColor"/>'
  };
  var ic = function (k, s, c) { s = s || 20; c = c || 'currentColor'; return '<svg width="' + s + '" height="' + s + '" viewBox="0 0 24 24" style="color:' + c + ';display:block;flex:none" aria-hidden="true">' + P[k] + '</svg>'; };

  /* ───────── default menu (labels / colours / icons of the original design) ─────────
     NOTE: contains NO phone numbers, usernames or links. Targets come from init({contacts|items}). */
  var DEFAULTS = {
    telegram: { k: 'tg', t: 'Telegram', s: 'Чат бо мутахассис', c: '#229ED9' },
    whatsapp: { k: 'wa', t: 'WhatsApp', s: 'Паём ё овоз фиристед', c: '#25D366' },
    phone: { k: 'ph', t: 'Занг задан', s: 'Занги мустақим', c: '#13845D' },
    faq: { k: 'faq', t: 'Саволҳои маъмул', s: 'Ҷавобҳои тайёр', c: '#6366F1' },
    lessons: { k: 'edu', t: 'Дарсҳои истифода', s: 'Видео ва дастурҳо', c: '#F59E0B' }
  };
  var ORDER = ['telegram', 'whatsapp', 'phone', 'faq', 'lessons'];
  var ALIAS = { tg: 'telegram', wa: 'whatsapp', ph: 'phone', call: 'phone', tel: 'phone', edu: 'lessons', lesson: 'lessons', help: 'faq' };

  /* only safe schemes may be opened (data from a database must never become javascript:) */
  function safeHref(h) {
    if (h == null) return '';
    h = String(h).trim();
    if (!h) return '';
    if (/^(https?:|tel:|mailto:|sms:|tg:|whatsapp:)/i.test(h)) return h;
    if (/^(\/|#|\.\/|\.\.\/|\?)/.test(h)) return h;
    if (/^[a-z][a-z0-9+.\-]*:/i.test(h)) return '';             // any other scheme (javascript:, data: ...) is refused
    return h;                                                     // relative path such as "faq.php"
  }
  /* short forms: "@name" / "name" → t.me, "+NNN…" → tel: / wa.me */
  function normalize(id, v) {
    v = String(v == null ? '' : v).trim();
    if (!v) return '';
    if (id === 'telegram' && !/^[a-z][a-z0-9+.\-]*:|^[\/#]/i.test(v)) return 'https://t.me/' + v.replace(/^@/, '');
    if (id === 'whatsapp' && /^\+?[\d\s\-()]{6,}$/.test(v)) return 'https://wa.me/' + v.replace(/\D/g, '');
    if (id === 'phone' && /^\+?[\d\s\-()]{5,}$/.test(v)) return 'tel:' + v.replace(/[^\d+]/g, '');
    return v;
  }
  var colorOk = function (c, d) { return typeof c === 'string' && /^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|hsla?\([\d\s.,%deg]+\))$/i.test(c.trim()) ? c.trim() : d; };

  function resolveItems(o) {
    var list = [], src = [];
    if (Array.isArray(o.items)) src = o.items;
    else if (o.contacts && typeof o.contacts === 'object') src = ORDER.filter(function (k) { return k in o.contacts; }).map(function (k) { var v = o.contacts[k]; return typeof v === 'object' && v ? Object.assign({ id: k }, v) : { id: k, href: v }; });
    src.forEach(function (it, i) {
      if (!it) return;
      var id = ALIAS[it.id] || it.id || ('item' + i), d = DEFAULTS[id] || {};
      var href = safeHref(normalize(id, it.href != null ? it.href : it.url));
      var onClick = typeof it.onClick === 'function' ? it.onClick : null;
      if (!href && !onClick && !o.showUnconfigured) return;      // hide items that have no target
      var k = it.icon || d.k || 'chat';
      list.push({
        id: id, k: P[k] ? k : 'chat',
        t: String(it.title != null ? it.title : (d.t || id)),
        s: String(it.subtitle != null ? it.subtitle : (d.s || '')),
        c: colorOk(it.color, d.c || '#13845D'),
        href: href, onClick: onClick,
        target: it.target || (/^(tel:|mailto:|sms:|#|\/|\.|\?)/i.test(href) || (href && !/^[a-z][a-z0-9+.\-]*:/i.test(href)) ? '_self' : '_blank')
      });
    });
    return list;
  }

  /* ───────── script / font loading (cached) ───────── */
  var LOADED = {};
  function loadScript(url) {
    if (LOADED[url]) return LOADED[url];
    return (LOADED[url] = new Promise(function (res, rej) {
      var s = doc.createElement('script'); s.src = url; s.async = true;
      s.onload = function () { res(); };
      s.onerror = function () { delete LOADED[url]; s.remove(); rej(new Error('SavfinSupport: cannot load ' + url)); };
      doc.head.appendChild(s);
    }));
  }
  var FONTS = null;
  function loadFonts(base) {
    if (FONTS) return FONTS;
    if (!win.FontFace || !doc.fonts) return (FONTS = Promise.resolve());
    var fam = 'Savfin Inter', dir = base + 'assets/fonts/', defs = [
      ['inter-latin-wght-normal.woff2', 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD'],
      ['inter-cyrillic-wght-normal.woff2', 'U+0301,U+0400-045F,U+0490-0491,U+04B0-04B1,U+2116'],
      ['inter-cyrillic-ext-wght-normal.woff2', 'U+0460-052F,U+1C80-1C8A,U+20B4,U+2DE0-2DFF,U+A640-A69F,U+FE2E-FE2F']
    ];
    var loads = defs.map(function (d) {
      var f = new FontFace(fam, 'url(' + dir + d[0] + ') format("woff2")', { weight: '100 900', style: 'normal', unicodeRange: d[1], display: 'block' });
      doc.fonts.add(f);
      return f.load().catch(function () { });
    });
    return (FONTS = Promise.all(loads).then(function () { return doc.fonts.load('700 14px "Savfin Inter"', 'Аа Ғғ Ӣӣ'); }).catch(function () { }));
  }
  var timeout = function (p, ms) { return Promise.race([p, new Promise(function (r) { setTimeout(r, ms); })]); };

  /* ───────── registry used by variant files ───────── */
  S.registerVariant = function (n, def) { S.variants[n] = def; };
  var VARIANT_FILES = { 11: 'variant-11-cube.js', 12: 'variant-12-plane.js' };

  /* ═════════════ per-instance 3D kit (renderer, env map, helpers) ═════════════ */
  function makeKit(inst) {
    var THREE = S._three, REN = null, ENV = null, lost = false;
    var K = { THREE: THREE, $: $, $$: $$, mk: mk, cl: cl, lerp: lerp, eo: eo, eio: eio, eb: eb, Sp: Sp, ic: ic, esc: esc, IT: inst.items, label: inst.label, M: inst.M };
    K.T3 = function () { return THREE; };
    K.ren = function () {
      if (REN) return REN;
      REN = new THREE.WebGLRenderer({ alpha: true, antialias: true, powerPreference: 'high-performance' });
      REN.setPixelRatio(Math.min(2, win.devicePixelRatio || 1)); REN.outputEncoding = THREE.sRGBEncoding; REN.toneMapping = THREE.NoToneMapping; REN.setClearColor(0, 0);
      REN.domElement.addEventListener('webglcontextlost', function (e) { e.preventDefault(); if (!lost) { lost = true; inst._toFallback('webgl context lost'); } });
      var cv = doc.createElement('canvas'); cv.width = 1024; cv.height = 512; var x = cv.getContext('2d'); var g = x.createLinearGradient(0, 0, 0, 512);
      g.addColorStop(0, '#ffffff'); g.addColorStop(.42, '#e2f3eb'); g.addColorStop(.55, '#5d9c84'); g.addColorStop(1, '#0b1f19'); x.fillStyle = g; x.fillRect(0, 0, 1024, 512);
      x.fillStyle = 'rgba(255,255,255,1)'; x.fillRect(110, 60, 280, 130); x.fillRect(640, 30, 300, 100); x.fillStyle = 'rgba(170,255,215,.9)'; x.fillRect(430, 290, 200, 60); x.fillStyle = 'rgba(255,255,255,.7)'; x.fillRect(0, 215, 1024, 10);
      var tex = new THREE.CanvasTexture(cv); tex.mapping = THREE.EquirectangularReflectionMapping; tex.encoding = THREE.sRGBEncoding; var pm = new THREE.PMREMGenerator(REN); ENV = pm.fromEquirectangular(tex).texture; tex.dispose(); pm.dispose();
      return REN;
    };
    K.G3 = function (c, o) {
      var x = o.x, y = o.y, w = o.w, h = o.h, fov = o.fov === undefined ? 26 : o.fov, R = K.ren(); R.setSize(w, h, false);
      var cv = R.domElement; cv.className = 'sfs-np'; cv.style.cssText = 'position:absolute;left:' + x + 'px;top:' + y + 'px;width:' + w + 'px;height:' + h + 'px;pointer-events:none;z-index:2'; c.L.append(cv);
      var scene = new THREE.Scene(); scene.environment = ENV; var cam = new THREE.PerspectiveCamera(fov, w / h, 1, 8000), dist = (h / 2) / Math.tan(fov * Math.PI / 360); cam.position.set(0, 0, dist);
      scene.add(new THREE.HemisphereLight(0xffffff, 0x173d31, .55)); var k = new THREE.DirectionalLight(0xffffff, 1.45); k.position.set(.6, 1, 1.3); scene.add(k); var r = new THREE.DirectionalLight(0x9cf2cb, .75); r.position.set(-1, .3, -.6); scene.add(r);
      return {
        THREE: THREE, scene: scene, cam: cam, x: x, y: y, w: w, h: h,
        toW: function (sx, sy, z) { return new THREE.Vector3(sx - (x + w / 2), -(sy - (y + h / 2)), z || 0); },
        toS: function (v) { var p = v.clone().project(cam); return [x + (p.x + 1) / 2 * w, y + (1 - p.y) / 2 * h]; },
        render: function () {
          if (!scene.userData.cv) { scene.userData.cv = 1; scene.traverse(function (o) { var m = o.material; if (m) (Array.isArray(m) ? m : [m]).forEach(function (mm) { if (mm.userData.cv) return; mm.userData.cv = 1; if (mm.color && !mm.map) mm.color.convertSRGBToLinear(); if (mm.emissive) mm.emissive.convertSRGBToLinear(); }); }); }
          R.render(scene, cam);
        },
        dispose: function () { scene.traverse(function (o) { if (o.geometry) o.geometry.dispose(); var m = o.material; if (m) (Array.isArray(m) ? m : [m]).forEach(function (mm) { for (var kk in mm) { var v = mm[kk]; if (v && v.isTexture) v.dispose(); } mm.dispose(); }); }); }
      };
    };
    K.rbox = function (w, h, d, r, s) {
      s = s === undefined ? 4 : s; var g = new THREE.BoxGeometry(w, h, d, s * 2, s * 2, s * 2), p = g.attributes.position, v = new THREE.Vector3(), inn = new THREE.Vector3(w / 2 - r, h / 2 - r, d / 2 - r), ni = inn.clone().negate();
      for (var i = 0; i < p.count; i++) { v.fromBufferAttribute(p, i); var cc = v.clone().clamp(ni, inn), n = v.clone().sub(cc); if (n.lengthSq() > 1e-9) n.normalize().multiplyScalar(r); v.copy(cc).add(n); p.setXYZ(i, v.x, v.y, v.z); }
      g.computeVertexNormals(); return g;
    };
    K.iconTex = function (k, bg, o) {
      o = o || {}; var size = o.size || 256, fg = o.fg || '#fff', circle = !!o.circle, cv = doc.createElement('canvas'); cv.width = cv.height = size; var x = cv.getContext('2d');
      var shape = function () { x.beginPath(); circle ? x.arc(size / 2, size / 2, size / 2, 0, 7) : x.rect(0, 0, size, size); };
      x.fillStyle = bg; shape(); x.fill(); var g = x.createLinearGradient(0, 0, 0, size); g.addColorStop(0, 'rgba(255,255,255,.25)'); g.addColorStop(.5, 'rgba(255,255,255,0)'); g.addColorStop(1, 'rgba(0,0,0,.14)'); x.fillStyle = g; shape(); x.fill();
      var tex = new THREE.CanvasTexture(cv); tex.encoding = THREE.sRGBEncoding; tex.anisotropy = 4;
      if (k === 'S') { x.fillStyle = fg; x.font = '800 ' + size * .6 + 'px "Savfin Inter",Inter,Arial,sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText('S', size / 2, size * .54); }
      else if (k) { var img = new Image(); img.onload = function () { x.drawImage(img, size * .22, size * .22, size * .56, size * .56); tex.needsUpdate = true; }; img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="' + size + '" height="' + size + '">' + P[k].replace(/currentColor/g, fg) + '</svg>'); }
      return tex;
    };
    K.Y3 = function () { return new THREE.Vector3(0, 1, 0); };
    K.disposeOf = function (g) { return function () { g.dispose(); }; };
    K.pos = function (el, c, o) { o = o || {}; el.style.right = (o.r != null ? o.r : c.r) + 'px'; el.style.bottom = (o.b != null ? o.b : c.b) + 'px'; };
    K.press = function (el, sp) { el.addEventListener('pointerdown', function () { sp.to = 1; }); ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (ev) { el.addEventListener(ev, function () { sp.to = 0; }); }); };
    K.hit = function (c, x, y, w, h, lab, rad) {
      var b = mk('button', 'sfs-hit'); b.type = 'button'; b.setAttribute('aria-label', lab || inst.label); b.setAttribute('aria-haspopup', 'true'); b.setAttribute('aria-expanded', 'false');
      b.style.cssText = 'left:' + x + 'px;top:' + y + 'px;width:' + w + 'px;height:' + h + 'px;border-radius:' + (rad || '50%'); c.L.append(b); return b;
    };
    K.shadow = function (c, x, y, w) { var e = mk('div', 'sfs-gsh sfs-np'); e.style.cssText = 'left:' + (x - w / 2) + 'px;top:' + y + 'px;width:' + w + 'px'; c.L.insertBefore(e, c.L.firstChild); return e; };
    K.pill = function (c, t, r, b, cls) { var e = mk('div', 'sfs-pill3 ' + (cls || ''), esc(t)); e.style.right = r + 'px'; e.style.bottom = b + 'px'; c.L.append(e); return e; };
    K.chips = function (c, set) {
      return inst.items.map(function (it) {
        var e = mk('button', 'sfs-chip3', '<span class="sfs-ct" style="background:' + it.c + '">' + ic(it.k, 16) + '</span><span>' + esc(it.t) + '</span>');
        e.type = 'button'; e.dataset.t = it.t; e.tabIndex = -1; c.L.append(e);
        e.addEventListener('click', function (ev) { ev.stopPropagation(); set(false); inst._select(it, ev); });
        e._w = e.offsetWidth; return e;
      });
    };
    K.placeChip = function (e, rx, cy, v, open) {
      e.style.left = (rx - e._w) + 'px'; e.style.top = (cy - 20) + 'px'; e.style.opacity = v; e.style.transform = 'translateX(' + (1 - v) * 16 + 'px)';
      var on = open && v > .5; e.style.pointerEvents = on ? 'auto' : 'none';
      if (e._on !== on) { e._on = on; e.tabIndex = on ? 0 : -1; e.setAttribute('aria-hidden', on ? 'false' : 'true'); }
    };
    K.destroyGL = function () {
      try { if (ENV) ENV.dispose(); } catch (e) { }
      if (REN) { try { REN.dispose(); REN.forceContextLoss(); } catch (e) { } if (REN.domElement.parentNode) REN.domElement.remove(); }
      REN = null; ENV = null;
    };
    return K;
  }

  /* ═════════════ no-WebGL fallback: ordinary round/pill Support button + simple menu ═════════════ */
  function buildFallback(c, inst) {
    var mob = c.mob, bw = mob ? 58 : 202, bh = mob ? 58 : 60;
    var b = mk('button', 'sfs-ppb'); b.type = 'button'; b.style.cssText = 'width:' + bw + 'px;height:' + bh + 'px;right:' + c.r + 'px;bottom:' + c.b + 'px';
    b.setAttribute('aria-haspopup', 'true'); b.setAttribute('aria-expanded', 'false'); if (mob) b.setAttribute('aria-label', inst.label);
    b.innerHTML = '<span class="sfs-ppi">' + ic('tg', mob ? 26 : 22, '#fff') + '</span>' + (mob ? '' : '<span>' + esc(inst.label) + '</span>');
    var m = mk('div', 'sfs-fbm'); m.style.right = c.r + 'px'; m.style.bottom = (c.b + bh + 14) + 'px';
    var open = false;
    var set = function (o) { open = !!o; m.classList.toggle('sfs-on', open); b.setAttribute('aria-expanded', open ? 'true' : 'false'); };
    inst.items.forEach(function (it, i) {
      var e = mk('button', 'sfs-chip3', '<span class="sfs-ct" style="background:' + it.c + '">' + ic(it.k, 16) + '</span><span>' + esc(it.t) + '</span>');
      e.type = 'button'; e.style.transitionDelay = (i * 45) + 'ms'; e.addEventListener('click', function (ev) { ev.stopPropagation(); set(false); inst._select(it, ev); }); m.append(e);
    });
    b.addEventListener('click', function () { set(!open); });
    c.L.append(m); c.L.append(b);
    return { set: set, isOpen: function () { return open; }, tick: function () { }, destroy: function () { } };
  }

  /* ═════════════ the instance ═════════════ */
  function Inst(o) {
    o = o || {};
    this.opts = o;
    this.variant = +o.variant || 12;
    this.label = o.label != null ? String(o.label) : 'Поддержка';
    this.items = resolveItems(o);
    this.base = (o.basePath != null ? String(o.basePath) : BASE).replace(/([^\/])$/, '$1/');
    if (o.basePath === '') this.base = '';
    this.M = { x: -999, y: -999, in: false, vx: 0, px: -999 };
    this.T = 0; this._last = 0; this._open = false; this._dead = false; this._api = null; this._kit = null; this._fallback = false; this._runUntil = 1.5;
    this._cleanup = [];
    this.ready = this._start();
  }
  var IP = Inst.prototype;

  IP._on = function (t, ev, fn, opt) { t.addEventListener(ev, fn, opt); this._cleanup.push(function () { t.removeEventListener(ev, fn, opt); }); };

  IP._start = function () {
    var self = this, o = this.opts;
    var container = typeof o.container === 'string' ? doc.querySelector(o.container) : (o.container || doc.body);
    if (!container) { console.warn('SavfinSupport: container not found'); this._dead = true; return Promise.resolve(this); }
    var host = this.host = doc.createElement('div'); host.setAttribute('data-savfin-support', String(this.variant));
    this._hostCss(0, 0);
    var sh = this.shadow = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;
    var cssUrl = o.cssUrl || this.base + 'support.css';
    var link = doc.createElement('link'); link.rel = 'stylesheet'; link.href = cssUrl; sh.appendChild(link);
    var root = this.root = mk('div', 'sfs-root'); sh.appendChild(root);
    var L = this.L = mk('div', 'sfs-fx'); root.appendChild(L);
    /* position:fixed breaks inside an ancestor that has transform/filter/perspective/contain → mount on <body> instead */
    var anc = container, moved = false;
    while (anc && anc.nodeType === 1 && anc !== doc.documentElement) {
      var cs = win.getComputedStyle(anc);
      if ((cs.transform && cs.transform !== 'none') || (cs.filter && cs.filter !== 'none') || (cs.perspective && cs.perspective !== 'none') || /paint|layout|strict|content/.test(cs.contain || '') || /transform|filter|perspective/.test(cs.willChange || '')) { moved = true; break; }
      anc = anc.parentElement;
    }
    if (moved && o.autoPortal !== false) { console.info('SavfinSupport: container has a transform/filter ancestor → widget mounted on <body> (position:fixed needs that).'); container = doc.body; }
    container.appendChild(host);

    var cssP = new Promise(function (res) { link.onload = link.onerror = function () { res(); }; });
    var reduce = this._reduceMQ = win.matchMedia ? win.matchMedia('(prefers-reduced-motion: reduce)') : null;
    var vUrl = o.variantUrl || (VARIANT_FILES[this.variant] && this.base + VARIANT_FILES[this.variant]);
    if (!vUrl && !S.variants[this.variant]) { console.warn('SavfinSupport: unknown variant ' + this.variant + ' (use 11 or 12)'); }
    var tUrl = o.threeUrl || this.base + 'vendor/three.r128.min.js';

    var depsP = Promise.all([
      S._three ? 0 : loadScript(tUrl),
      S.variants[this.variant] ? 0 : (vUrl ? loadScript(vUrl) : Promise.reject(new Error('no variant file')))
    ]);
    return Promise.all([timeout(cssP, 5000), timeout(loadFonts(this.base), 4000), depsP.then(function () { return true; }, function (e) { console.warn(e.message || e); return false; })])
      .then(function (r) {
        if (self._dead) return self;
        self._deps = r[2] && S._three && S.variants[self.variant];
        self._bindGlobal();
        self._mount();
        self._startLoop();
        if (typeof o.onReady === 'function') try { o.onReady(self); } catch (e) { console.error(e); }
        return self;
      });
  };

  /* inline !important so that site CSS such as "div{transform:…}" cannot move or hide the widget host */
IP._hostCss = function (w, h) {
  var st = this.host.style, z = this.opts.zIndex != null ? +this.opts.zIndex : 9990;
  var p = { position: 'fixed', right: '0', bottom: '0', left: 'auto', top: 'auto', width: w + 'px', height: h + 'px', 'z-index': String(z), 'pointer-events': 'none',
    display: 'block', visibility: 'visible', opacity: '1', transform: 'none', filter: 'none', margin: '0', padding: '0', border: '0', overflow: 'visible', 'min-width': '0', 'max-width': 'none', 'min-height': '0', 'max-height': 'none' };
  for (var k in p) st.setProperty(k, p[k], 'important');
};

IP._viewport = function () {
    var W = Math.round(doc.documentElement.clientWidth || win.innerWidth), H = Math.round(win.innerHeight || doc.documentElement.clientHeight);
    var bp = this.opts.mobileBreakpoint != null ? +this.opts.mobileBreakpoint : 767, m = this.opts.mobile;
    var mob = m === true || m === 'mobile' ? true : (m === false || m === 'desktop' ? false : W <= bp);
    return { W: W, H: H, mob: mob };
  };

  IP._mount = function () {
    var self = this, v = this._viewport(), o = this.opts;
    if (this._api) { try { this._api.destroy && this._api.destroy(); } catch (e) { } this._api = null; }
    if (this._kit) { this._kit.destroyGL(); this._kit = null; }
    this.L.innerHTML = '';
    this._W = v.W; this._H = v.H; this._mob = v.mob;
    this._hostCss(v.W, v.H);
    var r = o.offset || {};
    var c = this.c = { L: this.L, W: v.W, H: v.H, mob: v.mob, t: this.T, t0: this.T, r: r.right != null ? +r.right : (v.mob ? 16 : 32), b: r.bottom != null ? +r.bottom : (v.mob ? 34 : 30) };
    var api = null;
    if (this._deps && !this._fallback) {
      try {
        this._kit = makeKit(this); this._kit.ren();                       // throws when WebGL is unavailable
        api = S.variants[this.variant].m(c, this._kit);
      } catch (e) {
        console.warn('SavfinSupport: 3D unavailable, using the plain Support button.', e && e.message || e);
        this.L.innerHTML = ''; if (this._kit) { this._kit.destroyGL(); this._kit = null; }
        api = null;
      }
    }
    if (!api) { this._fallback = true; this.root.classList.add('sfs-fallback'); api = buildFallback(c, this); }
    this._api = api;
    try { api.tick && api.tick(this.T, 1 / 60); } catch (e) { console.error(e); }
    this._runUntil = this.T + 1.5;
    this._syncAria();
  };

  IP._toFallback = function (why) {
    if (this._dead || this._fallback) return;
    console.warn('SavfinSupport: ' + why + ' → plain Support button.');
    this._fallback = true; this._mount();
  };

  IP._bindGlobal = function () {
    var self = this, M = this.M;
    this._on(win, 'pointermove', function (e) { var r = self.host.getBoundingClientRect(); M.x = e.clientX - r.left; M.y = e.clientY - r.top; M.in = e.pointerType === 'mouse'; }, { passive: true });
    this._on(doc.documentElement, 'pointerleave', function () { M.in = false; });
    this._on(doc, 'visibilitychange', function () { self._last = 0; });
    this._on(this.root, 'click', function () { self._runUntil = self.T + 4; }, true);
    this._on(this.root, 'pointerdown', function () { self._runUntil = self.T + 4; }, true);
    this._on(doc, 'keydown', function (e) { if (e.key === 'Escape' && self.isOpen()) { self.close(); } });
    var rz; this._on(win, 'resize', function () {
      clearTimeout(rz); rz = setTimeout(function () {
        if (self._dead) return; var v = self._viewport();
        if (v.mob !== self._mob || v.W !== self._W || Math.abs(v.H - self._H) > 180) self._mount();
      }, 150);
    });
    this._cleanup.push(function () { clearTimeout(rz); });
  };

  IP._startLoop = function () {
    var self = this, M = this.M;
    function loop(ts) {
      if (self._dead) return;
      self._raf = requestAnimationFrame(loop);
      var dt = self._last ? Math.min(.05, (ts - self._last) / 1000) : 1 / 60; self._last = ts;
      M.vx = lerp(M.vx, (M.x - M.px) / Math.max(dt, .001), .12); M.px = M.x;
      if (doc.hidden) return;
      var reduce = self.opts.reducedMotion !== 'ignore' && self._reduceMQ && self._reduceMQ.matches;
      if (reduce && self.T > self._runUntil) return;                       // reduced motion: animate only right after an interaction
      self.T += dt; self.c.t = self.T;
      try { self._api.tick(self.T, dt); } catch (e) { console.error(e); self._api.tick = function () { }; }
      self._syncOpen();
    }
    this._raf = requestAnimationFrame(loop);
  };

  IP._syncOpen = function () {
    var o = this.isOpen();
    if (o !== this._open) {
      this._open = o; this._syncAria();
      var cb = o ? this.opts.onOpen : this.opts.onClose; if (typeof cb === 'function') try { cb(this); } catch (e) { console.error(e); }
    }
  };
  IP._syncAria = function () {
    var o = this.isOpen() ? 'true' : 'false';
    this.L.querySelectorAll('.sfs-hit,.sfs-ppb').forEach(function (b) { b.setAttribute('aria-haspopup', 'true'); b.setAttribute('aria-expanded', o); });
  };

  /* a menu item was chosen */
  IP._select = function (it, ev) {
    var o = this.opts;
    if (typeof o.onSelect === 'function') { var r; try { r = o.onSelect(it, ev); } catch (e) { console.error(e); } if (r === false) return; }
    if (it.onClick) { var r2; try { r2 = it.onClick(it, ev); } catch (e) { console.error(e); } if (r2 === false) return; }
    if (!it.href) return;
    if (it.target === '_blank') win.open(it.href, '_blank', 'noopener,noreferrer'); else win.location.href = it.href;
  };

  /* ───────── public instance API ───────── */
  IP.isOpen = function () { return !!(this._api && this._api.isOpen && this._api.isOpen()); };
  IP.open = function () { this._runUntil = this.T + 4; this._api && this._api.set && this._api.set(true); this._syncOpen(); };
  IP.close = function () { this._runUntil = this.T + 4; this._api && this._api.set && this._api.set(false); this._syncOpen(); };
  IP.toggle = function () { this.isOpen() ? this.close() : this.open(); };
  IP.setVariant = function (n) { var o = Object.assign({}, this.opts, { variant: +n }); this.destroy(); return S.init(o); };
  IP.isFallback = function () { return !!this._fallback; };

  IP.destroy = function () {
    if (this._dead) return;
    this._dead = true;
    if (this._raf) cancelAnimationFrame(this._raf);
    this._cleanup.forEach(function (f) { try { f(); } catch (e) { } }); this._cleanup = [];
    if (this._api) { try { this._api.destroy && this._api.destroy(); } catch (e) { } this._api = null; }
    if (this._kit) { this._kit.destroyGL(); this._kit = null; }
    if (this.L) this.L.innerHTML = '';
    if (this.host && this.host.parentNode) this.host.parentNode.removeChild(this.host);
    this.host = this.shadow = this.root = this.L = this.c = null;
    if (S.current === this) S.current = null;
  };

  /* ───────── public static API ───────── */
  S.init = function (opts) {
    if (S.current) S.current.destroy();                                   // only ONE variant is ever active
    var inst = new Inst(opts); S.current = inst; return inst;
  };
  S.destroy = function () { if (S.current) S.current.destroy(); };
  S.setVariant = function (n) { return S.current ? S.current.setVariant(n) : S.init({ variant: n }); };
  S.getDefaults = function () { return JSON.parse(JSON.stringify(DEFAULTS)); };
  S._resolveItems = resolveItems;                                          // exposed for tests
  S._safeHref = safeHref;
})(window, document);
