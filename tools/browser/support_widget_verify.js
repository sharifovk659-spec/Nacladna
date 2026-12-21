#!/usr/bin/env node
/** Support widget 11/12: Super Admin choice, public site, RBAC/CSRF. Scratch DB only; starts its own server on 8004. */
const pw = require('playwright-core');
const { execFileSync, spawn } = require('child_process');
const fs = require('fs'); const path = require('path');
const { signIn } = require('./_admin_login');
const root = path.join(__dirname, '..', '..');
const BASE = 'http://localhost:8004';
const shots = path.join(__dirname, 'screens', 'support-widget'); fs.mkdirSync(shots, { recursive: true });
let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined && d !== '' ? ' :: ' + String(d).slice(0, 300) : ''}`); };
const php = (file, ...a) => execFileSync('php', [file, ...a], { cwd: root }).toString().trim();
const db = (sql) => JSON.parse(php(path.join(__dirname, '_support_db.php'), sql));
const saved = () => (db("SELECT svalue FROM platform_settings WHERE skey='support_widget_variant'")[0] || {}).svalue;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const clearLimits = () => { const d = path.join(root, 'storage', 'cache', 'ratelimit'); if (fs.existsSync(d)) for (const f of fs.readdirSync(d)) fs.unlinkSync(path.join(d, f)); };
const GPU = { channel: 'chrome', args: ['--enable-gpu', '--use-angle=d3d11', '--ignore-gpu-blocklist'] };

const ready = async (p) => { await p.waitForFunction(() => window.SavfinSupport && window.SavfinSupport.current, null, { timeout: 30000 }); await p.evaluate(() => window.SavfinSupport.current.ready); await p.waitForTimeout(700); };
const state = (p) => p.evaluate(() => {
  const i = window.SavfinSupport.current, host = document.querySelector('[data-savfin-support]'), b = host.shadowRoot.querySelector('.sfs-hit,.sfs-ppb'), r = b.getBoundingClientRect();
  return { variant: host.getAttribute('data-savfin-support'), hosts: document.querySelectorAll('[data-savfin-support]').length, canvas: host.shadowRoot.querySelectorAll('canvas').length,
    fallback: i.isFallback(), old: document.querySelectorAll('a.fab').length, open: i.isOpen(), over: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    inside: r.left >= 0 && r.top >= 0 && r.right <= innerWidth && r.bottom <= innerHeight,
    files: performance.getEntriesByType('resource').map((e) => e.name.split('/').pop()).filter((f) => /^variant-/.test(f)) };
});
const hit = (p) => p.locator('#savfin-support .sfs-hit, #savfin-support .sfs-ppb');
const openMenu = async (p) => { await hit(p).click(); await p.waitForFunction(() => window.SavfinSupport.current.isOpen(), null, { timeout: 10000 }); await p.waitForTimeout(2200); };
// controls whose centre is under the widget when the page is scrolled to the very end
const covered = (p) => p.evaluate(async () => {
  document.documentElement.style.scrollBehavior = 'auto'; scrollTo(0, document.body.scrollHeight); await new Promise((r) => setTimeout(r, 300));
  const bad = [...document.querySelectorAll('main a, main button, main input, main textarea, footer a')].filter((e) => { const r = e.getBoundingClientRect(); if (!r.width || r.bottom < 0 || r.top > innerHeight) return false; const t = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2); return t && t.hasAttribute('data-savfin-support'); });
  scrollTo(0, 0); return bad.map((e) => e.textContent.trim().slice(0, 30));
});

(async () => {
  const stamp = Date.now() % 1000000; const users = { su: `w_su_${stamp}`, billing: `w_bi_${stamp}`, support: `w_sp_${stamp}` }; const pass = 'Widget-test-pass-1';
  const server = spawn('php', ['-S', 'localhost:8004', 'tools/browser/scratch-router.php'], { cwd: root, stdio: 'ignore', env: { ...process.env, SUPPORT_FAKE_API: 'http://127.0.0.1:9' } });
  const browsers = [];
  try {
    await sleep(1500); clearLimits();
    for (const [k, role] of [['su', 'superadmin'], ['billing', 'billing'], ['support', 'support']]) php(path.join(__dirname, '_seed_billing.php'), 'admin', users[k], role, pass);
    const chrome = await pw.chromium.launch(GPU); browsers.push(chrome);
    const errors = [];
    const watch = (p, tag) => { p.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(tag + ' ' + m.text()); }); p.on('response', (r) => { if (r.status() >= 400 && !/favicon/.test(r.url())) errors.push(tag + ' HTTP ' + r.status() + ' ' + r.url()); }); p.on('pageerror', (e) => errors.push(tag + ' ' + e.message)); return p; };
    const actx = await chrome.newContext({ viewport: { width: 1366, height: 900 } }); const a = watch(await actx.newPage(), 'admin');
    await signIn(a, BASE, users.su, pass);
    const sctx = await chrome.newContext({ viewport: { width: 1366, height: 800 } }); const s = watch(await sctx.newPage(), 'site');

    const choose = async (v) => {
      await a.goto(BASE + '/admin/settings');
      await a.locator(`input[name="widget_variant"][value="${v}"]`).check();
      await Promise.all([a.waitForLoadState('load'), a.locator('[data-testid="widget-form"] button[type=submit]').click()]);
      await a.waitForSelector(`[data-widget-card="${v}"] [data-testid="widget-active"]`);
    };
    for (const [step, v] of [[1, 11], [2, 12], [3, 11]]) {
      await choose(v);
      rec(`step ${step}: variant ${v} saved in platform_settings, badge "Активен" on its card`, saved() === String(v) && (await a.locator('[data-testid="widget-active"]').count()) === 1, saved());
      await s.goto(BASE + '/site?lang=ru'); await ready(s);
      const st = await state(s);
      rec(`step ${step}: site shows only variant ${v} (3D, one host, no old button)`, st.variant === String(v) && st.hosts === 1 && st.canvas === 1 && !st.fallback && st.old === 0 && st.files.length === 1 && st.files[0].startsWith(`variant-${v}-`), JSON.stringify(st));
      await openMenu(s); await s.screenshot({ path: path.join(shots, `step${step}-v${v}-menu.png`) });
      const [popup] = await Promise.all([sctx.waitForEvent('page'), s.locator('#savfin-support .sfs-chip3', { hasText: 'Telegram' }).click()]).catch(() => [null]);
      // the request to t.me is what matters; the test never loads Telegram
      rec(`step ${step}: Telegram item opens the support bot in a new tab`, !!popup, popup ? popup.url() : 'no popup'); if (popup) await popup.close();
    }
    await a.goto(BASE + '/admin/settings'); await a.locator('[data-testid="widget-settings"]').scrollIntoViewIfNeeded(); await a.waitForTimeout(3000);
    await a.locator('[data-testid="widget-settings"]').screenshot({ path: path.join(shots, 'admin-desktop.png') });
    const frames = a.frames().filter((f) => f.url().includes('widget-preview'));
    let previewOk = frames.length === 2; for (const f of frames) previewOk = previewOk && (await f.locator('#savfin-support canvas').count()) === 1;
    rec('admin: two live previews render', previewOk, frames.length);
    for (const v of [11, 12]) await a.locator(`[data-widget-card="${v}"] [data-widget-mode="mobile"]`).click();
    await a.waitForTimeout(3500); await a.locator('[data-testid="widget-settings"]').screenshot({ path: path.join(shots, 'admin-mobile-preview.png') });
    const widths = await a.evaluate(() => [...document.querySelectorAll('[data-widget-card] iframe')].map((f) => f.getBoundingClientRect().width));
    rec('admin: Mobile preview switches to a phone width', widths.every((w) => w <= 370), widths.join(','));
    await a.setViewportSize({ width: 320, height: 800 }); await a.waitForTimeout(600);
    rec('admin settings has no horizontal overflow at 320px', (await a.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)) === 0);
    await a.setViewportSize({ width: 1366, height: 900 });

    // ===== RBAC / CSRF / validation =====
    const token = async (p) => p.locator('[data-testid="widget-form"] input[type=hidden]').first().evaluate((e) => [e.name, e.value]);
    await a.goto(BASE + '/admin/settings'); const [tn, tv] = await token(a); const before = saved();
    const post = (ctx, form) => ctx.request.post(BASE + '/admin/settings/widget', { form, maxRedirects: 0 });
    for (const bad of ['13', '0', '12abc', '']) await post(actx, { [tn]: tv, widget_variant: bad });
    rec('server rejects values other than 11 and 12', saved() === before, saved());
    const noCsrf = await post(actx, { widget_variant: '12' });
    rec('POST without CSRF token is refused', saved() === before && noCsrf.status() >= 400, noCsrf.status());
    const anon = await chrome.newContext(); const ar = await post(anon, { widget_variant: '12' });
    rec('anonymous POST is refused', saved() === before, ar.status());
    const ap = await anon.request.get(BASE + '/admin/settings/widget-preview?v=11', { maxRedirects: 0 });
    rec('anonymous cannot open the preview', ap.status() === 302, ap.status()); await anon.close();
    for (const role of ['billing', 'support']) {
      clearLimits(); const c = await chrome.newContext(); const p = await c.newPage(); await signIn(p, BASE, users[role], pass); await p.goto(BASE + '/admin/settings');
      const disabled = await p.locator('[data-testid="widget-form"] button[type=submit]').isDisabled(); const [n2, v2] = await token(p); const r = await post(c, { [n2]: v2, widget_variant: '12' });
      rec(`role ${role}: controls disabled and a direct POST changes nothing`, disabled && saved() === before, r.status()); await c.close();
    }

    // ===== viewports x variants x languages, four engines =====
    const engines = [['chrome', pw.chromium, GPU], ['edge', pw.chromium, { channel: 'msedge', args: GPU.args }], ['firefox', pw.firefox, {}], ['webkit', pw.webkit, {}]];
    const pages = ['/site', '/features', '/pricing', '/demo', '/academy', '/help', '/faq', '/contacts', '/register', '/login'];
    for (const v of [11, 12].filter((x) => !process.env.ONLY_V || process.env.ONLY_V === String(x))) {
      await choose(v);
      for (const [name, type, opt] of engines.filter((e) => !process.env.ONLY_ENGINE || process.env.ONLY_ENGINE.split(',').includes(e[0]))) {
        const b = await type.launch(opt); browsers.push(b); const bad = []; let fallback = 0, total = 0;
        for (const w of [320, 375, 390, 430, 768, 1366, 1920]) {
          const p = watch(await b.newPage({ viewport: { width: w, height: w < 768 ? 740 : 850 } }), `${name} ${w} v${v}`);
          for (const lang of ['ru', 'tj']) {
            await p.goto(`${BASE}/site?lang=${lang}`); await ready(p); let st = await state(p); total++; if (st.fallback) fallback++;
            if (st.variant !== String(v) || st.over || !st.inside || st.hosts !== 1) bad.push(`${w}/${lang} ${JSON.stringify(st)}`);
            await openMenu(p); st = await state(p);
            const chips = await p.locator('#savfin-support .sfs-chip3').evaluateAll((els) => els.map((e) => { const r = e.getBoundingClientRect(); return { t: e.textContent, ok: r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight && getComputedStyle(e).opacity > 0.9 }; }));
            if (!st.open || st.over || chips.length < 3 || chips.some((c) => !c.ok)) bad.push(`${w}/${lang} menu ${JSON.stringify(chips)}`);
            if (name === 'chrome' && (w === 375 || w === 1366)) await p.screenshot({ path: path.join(shots, `v${v}-${w}-${lang}.png`) });
            await p.keyboard.press('Escape'); await p.waitForTimeout(200); if ((await state(p)).open) bad.push(`${w}/${lang} Esc did not close`);
          }
          await p.close();
        }
        rec(`variant ${v} ${name}: 7 widths x RU/TJ, menu opens inside the screen, no overflow (plain fallback in ${fallback}/${total})`, bad.length === 0, bad.slice(0, 3).join(' | '));
        await b.close();
      }
      const m = watch(await chrome.newPage({ viewport: { width: 375, height: 740 } }), 'pages'); const bad = [], hid = [];
      for (const u of pages) {
        await m.goto(BASE + u + '?lang=ru'); await ready(m); const st = await state(m); if (st.variant !== String(v) || st.over || st.hosts !== 1) bad.push(u);
        const c = await covered(m); if (c.length) hid.push(u + ': ' + c.join(', '));
      }
      rec(`variant ${v}: present on all ${pages.length} marketing pages`, bad.length === 0, bad.join(','));
      rec(`variant ${v}: no page control is left under the widget at the end of the page (375px)`, hid.length === 0, hid.join(' | ')); await m.close();

      // motion video, frame rate, hidden tab, reduced motion
      for (const [label, vp] of [['desktop', { width: 1280, height: 720 }], ['mobile', { width: 390, height: 740 }]]) {
        const c = await chrome.newContext({ viewport: vp, recordVideo: { dir: shots, size: vp } }); const p = await c.newPage(); await p.goto(BASE + '/site?lang=ru'); await ready(p);
        await p.waitForTimeout(label === 'desktop' ? 8000 : 4000); await openMenu(p); await p.waitForTimeout(1500); await p.keyboard.press('Escape'); await p.waitForTimeout(2500);
        const video = p.video(); await c.close(); await video.saveAs(path.join(shots, `v${v}-motion-${label}.webm`)); await video.delete();
      }
      const f = watch(await chrome.newPage({ viewport: { width: 1366, height: 800 } }), 'fps'); await f.goto(BASE + '/site'); await ready(f);
      const perf = await f.evaluate(async () => {
        const i = SavfinSupport.current, gl = document.querySelector('[data-savfin-support]').shadowRoot.querySelector('canvas'), ctx = gl.getContext('webgl2') || gl.getContext('webgl'), ext = ctx.getExtension('WEBGL_debug_renderer_info');
        let frames = 0; const t0 = performance.now(); await new Promise((res) => { (function f() { frames++; if (performance.now() - t0 < 3000) requestAnimationFrame(f); else res(); })(); });
        return { fps: Math.round(frames / ((performance.now() - t0) / 1000)), gpu: ext ? ctx.getParameter(ext.UNMASKED_RENDERER_WEBGL) : '?' };
      });
      rec(`variant ${v}: frame rate near 60 in Chrome`, perf.fps >= 50, JSON.stringify(perf));
      const hidden = await f.evaluate(async () => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => true }); document.dispatchEvent(new Event('visibilitychange')); const t = SavfinSupport.current.T; await new Promise((r) => setTimeout(r, 600)); return SavfinSupport.current.T - t; });
      rec(`variant ${v}: animation stops while the page is hidden`, hidden === 0, hidden); await f.close();
      const rc = await chrome.newContext({ viewport: { width: 390, height: 740 }, reducedMotion: 'reduce' }); const r = await rc.newPage(); await r.goto(BASE + '/site'); await ready(r); await r.waitForTimeout(2000);
      const moved = await r.evaluate(async () => { const t = SavfinSupport.current.T; await new Promise((x) => setTimeout(x, 800)); return SavfinSupport.current.T - t; });
      await openMenu(r); rec(`variant ${v}: reduced motion stops the idle animation, menu still works`, moved === 0 && (await state(r)).open, moved); await rc.close();
    }
    await choose(11);
    rec('left on variant 11 (default)', saved() === '11');
    rec('no console errors on site or admin', errors.length === 0, errors.slice(0, 5).join(' | '));
  } catch (e) { rec('script error', false, e.stack); }
  finally {
    for (const b of browsers) await b.close().catch(() => {});
    try { db(`DELETE FROM platform_admins WHERE username IN ('${users.su}','${users.billing}','${users.support}')`); } catch (e) { console.log('cleanup', e.message); }
    server.kill(); clearLimits();
    console.log(`\n${n - failed}/${n} passed`); process.exit(failed ? 1 : 0);
  }
})();
