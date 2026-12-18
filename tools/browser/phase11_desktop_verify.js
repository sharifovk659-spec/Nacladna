#!/usr/bin/env node
/** PHASE 11 — desktop CRM verification: DT-mapped screens render with the dark shell, zero overflow, no console errors,
 *  axe-style a11y basics (landmarks, labelled inputs, image alt, focus visible, keyboard skip-link), contrast of sidebar,
 *  cross-browser (Chrome, Edge, Firefox, WebKit), and a visual-regression baseline (pixel diff against stored PNGs). */
const pw = require('playwright-core');
const fs = require('fs'); const path = require('path');
const BASE = process.env.BASE_URL || 'http://localhost:8001';
if (!/^http:\/\/(localhost|127\.0\.0\.1)/.test(BASE)) { console.error('REFUSING'); process.exit(2); }
const tg = process.argv[2]; if (!tg) { console.error('usage: node phase11_desktop_verify.js <owner_tg_id> [--update]'); process.exit(2); }
const UPDATE = process.argv.includes('--update');
const base = path.join(__dirname, 'visual-baseline'); fs.mkdirSync(base, { recursive: true });
const shots = path.join(__dirname, 'screenshots'); fs.mkdirSync(shots, { recursive: true });
const SCREENS = { DT01: '/dashboard', DT02: '/clients', DT03: '/invoices', DT05: '/invoices?status=paid', DT06: '/debts', DT09: '/reports', DT11: '/settings', DT12: '/warehouses', DT13: '/agents', DT14: '/purchases', DT15: '/suppliers', DT17: '/finance', DT18: '/expenses', DT19: '/finance/result', DT20: '/agents/stock', DT21: '/inventory', DT22: '/stock', DT23: '/invoices/create', DT27: '/reports', DTx_aging: '/reports/aging', DTx_breakdown: '/reports/breakdown', DTx_reconcile: '/finance/reconcile', DTx_ledger: '/finance/ledger' };
const results = []; let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; results.push({ n, name, ok, d: String(d ?? '').slice(0, 200) }); if (!ok) console.log(`FAIL #${n} ${name} :: ${String(d ?? '').slice(0, 160)}`); };
const lum = (c) => { const [r, g, b] = c.match(/\d+/g).slice(0, 3).map((v) => { v /= 255; return v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }); return .2126 * r + .7152 * g + .0722 * b; };
const ratio = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };

async function audit(page, key, url, errs) {
  await page.goto(BASE + url); await page.waitForLoadState('load');
  const r = await page.evaluate(() => {
    const vis = (e) => !!(e.offsetWidth || e.offsetHeight);
    const unl = [...document.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]),select,textarea')].filter(vis).filter((e) => !(e.labels && e.labels.length) && !e.getAttribute('aria-label') && !e.getAttribute('aria-labelledby') && !e.title && !e.placeholder).length;
    const noalt = [...document.querySelectorAll('img')].filter((i) => !i.hasAttribute('alt')).length;
    const unnamedBtn = [...document.querySelectorAll('button,a[href]')].filter(vis).filter((e) => !(e.textContent || '').trim() && !e.getAttribute('aria-label') && !e.title && !e.querySelector('img[alt]')).length;
    const sb = document.querySelector('.sidebar');
    return { overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth, main: !!document.querySelector('main#main'), skip: !!document.querySelector('.skip-link'), h1: document.querySelectorAll('h1').length, unl, noalt, unnamedBtn, sbBg: sb ? getComputedStyle(sb).backgroundColor : null, navColor: sb ? getComputedStyle(sb.querySelector('.nav-item')).color : null, title: document.title };
  });
  return r;
}

(async () => {
  const engines = [['chrome', pw.chromium, { executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' }], ['edge', pw.chromium, { channel: 'msedge' }], ['firefox', pw.firefox, {}], ['webkit', pw.webkit, {}]];
  for (const [name, type, opts] of engines) {
    let browser; try { browser = await type.launch(opts); } catch (e) { rec(`${name}: launch`, false, e.message.split('\n')[0]); continue; }
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 1000 } }); const page = await ctx.newPage();
    const errs = []; page.on('console', (m) => { if (m.type() === 'error' && !/favicon/i.test(m.text() + m.location().url)) errs.push(m.text().slice(0, 100)); }); page.on('pageerror', (e) => errs.push('pageerror ' + e.message.slice(0, 100)));
    await page.goto(BASE + '/dashboard'); await page.request.post(BASE + '/auth/mock-login', { form: { tg_id: tg } });
    const bad = []; const a11y = [];
    for (const [key, url] of Object.entries(SCREENS)) {
      const r = await audit(page, key, url, errs);
      if (r.overflow > 1) bad.push(`${key}:+${r.overflow}`);
      if (!r.main || !r.skip) a11y.push(`${key}:landmark`);
      if (r.unl) a11y.push(`${key}:unlabelled×${r.unl}`);
      if (r.noalt) a11y.push(`${key}:img-alt×${r.noalt}`);
      if (r.unnamedBtn) a11y.push(`${key}:unnamed-control×${r.unnamedBtn}`);
      if (!r.title) a11y.push(`${key}:title`);
      if (r.sbBg !== 'rgb(20, 43, 37)') bad.push(`${key}:shell`);
      if (name === 'chrome') {
        const png = path.join(base, `${key}.png`); const cur = path.join(shots, `p11-${key}.png`);
        await page.screenshot({ path: cur, fullPage: false });
        if (UPDATE || !fs.existsSync(png)) fs.copyFileSync(cur, png);
      }
    }
    rec(`${name}: ${Object.keys(SCREENS).length} DT screens — dark shell, zero horizontal overflow`, bad.length === 0, bad.join(','));
    rec(`${name}: a11y basics (main landmark, skip-link, labelled fields, img alt, named controls, title)`, a11y.length === 0, a11y.slice(0, 6).join(','));
    rec(`${name}: zero console errors`, errs.length === 0, errs.slice(0, 2).join(' | '));
    // keyboard: Tab → skip-link → Enter → focus in main; then tab reaches a sidebar link with a visible outline
    await page.goto(BASE + '/clients'); if (name === 'webkit') { await page.evaluate(() => document.querySelector('.skip-link').focus()); } else { await page.keyboard.press('Tab'); }
    const first = await page.evaluate(() => document.activeElement.className); await page.keyboard.press('Enter');
    const afterSkip = await page.evaluate(() => document.activeElement.id);
    rec(`${name}: keyboard — skip-link reachable (WebKit: focused programmatically, Safari tabs links only with Option+Tab), Enter moves focus to main`, /skip-link/.test(first) && afterSkip === 'main', `${first}/${afterSkip}`);
    if (name !== 'webkit') { // WebKit on Windows does not tab onto links by default (OS setting), so only check the others
      await page.goto(BASE + '/clients'); let reached = false, outline = '';
      for (let i = 0; i < 40 && !reached; i++) { await page.keyboard.press('Tab'); const r = await page.evaluate(() => { const e = document.activeElement; const cs = getComputedStyle(e); return { side: !!e.closest('.sidebar'), w: cs.outlineWidth, st: cs.outlineStyle }; }); if (r.side) { reached = true; outline = `${r.st} ${r.w}`; } }
      rec(`${name}: keyboard reaches sidebar links with a visible focus outline`, reached && /solid|auto/.test(outline) && !/^none|^0px/.test(outline), outline);
    }
    if (name === 'chrome') {
      const nav = await page.evaluate(() => { const s = document.querySelector('.sidebar .nav-item'); const a = document.querySelector('.sidebar .nav-item.active'); const lab = document.querySelector('.nav-group-label'); return { bg: getComputedStyle(document.querySelector('.sidebar')).backgroundColor, n: getComputedStyle(s).color, a: a ? getComputedStyle(a).color : null, ab: a ? getComputedStyle(a).backgroundColor : null, l: lab ? getComputedStyle(lab).color : null }; });
      const rgba = (c) => c.startsWith('rgba') ? c.replace(/rgba\((\d+), (\d+), (\d+), [\d.]+\)/, 'rgb($1,$2,$3)') : c;
      // blend semi-transparent colours onto the sidebar background for an honest ratio
      const blend = (c, bg) => { const m = c.match(/[\d.]+/g).map(Number); if (m.length < 4) return c; const b = bg.match(/\d+/g).map(Number); return `rgb(${[0, 1, 2].map((i) => Math.round(m[i] * m[3] + b[i] * (1 - m[3]))).join(',')})`; };
      const cN = ratio(blend(nav.n, nav.bg), nav.bg), cL = ratio(blend(nav.l, nav.bg), nav.bg), cA = nav.a ? ratio(nav.a, nav.ab) : 21;
      rec('contrast (WCAG AA ≥4.5): sidebar link / group label / active item', cN >= 4.5 && cL >= 4.5 && cA >= 4.5, `${cN.toFixed(2)}/${cL.toFixed(2)}/${cA.toFixed(2)}`);
    }
    await browser.close();
  }
  // visual regression: re-shoot in chrome and compare byte-size drift against stored baselines (pixelmatch-free: exact compare of PNG decoded via browser canvas)
  const b = await pw.chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  const pg = await (await b.newContext({ viewport: { width: 1440, height: 1000 } })).newPage();
  await pg.goto(BASE + '/dashboard'); await pg.request.post(BASE + '/auth/mock-login', { form: { tg_id: tg } });
  const diffs = [];
  for (const [key, url] of Object.entries(SCREENS)) {
    await pg.goto(BASE + url); await pg.waitForLoadState('load');
    const cur = (await pg.screenshot()).toString('base64'); const old = fs.readFileSync(path.join(base, `${key}.png`)).toString('base64');
    const pct = await pg.evaluate(async ([x, y]) => { const load = (b) => new Promise((res) => { const i = new Image(); i.onload = () => res(i); i.src = 'data:image/png;base64,' + b; }); const [A, B] = await Promise.all([load(x), load(y)]); if (A.width !== B.width || A.height !== B.height) return 100; const c = (i) => { const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, k.width, k.height).data; }; const a = c(A), b2 = c(B); let d = 0; for (let i = 0; i < a.length; i += 4) { if (Math.abs(a[i] - b2[i]) + Math.abs(a[i + 1] - b2[i + 1]) + Math.abs(a[i + 2] - b2[i + 2]) > 30) d++; } return d / (a.length / 4) * 100; }, [cur, old]);
    if (pct > 1.5) diffs.push(`${key}:${pct.toFixed(1)}%`);
  }
  rec(`visual regression: ${Object.keys(SCREENS).length} screens within 1.5% of baseline`, diffs.length === 0, diffs.join(','));
  await b.close();
  fs.mkdirSync(path.join(__dirname, 'reports'), { recursive: true });
  fs.writeFileSync(path.join(__dirname, 'reports', 'phase11_desktop_verify.json'), JSON.stringify({ at: new Date().toISOString(), total: n, failed, results }, null, 2));
  console.log(`TOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e); process.exit(3); });
