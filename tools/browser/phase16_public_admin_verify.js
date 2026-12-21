#!/usr/bin/env node
/** PHASE 16 — public site and Super Admin: every link and tab works, both languages, six widths, four engines. Scratch only. */
const pw = require('playwright-core');
const { execFileSync } = require('child_process');
const crypto = require('crypto'); const fs = require('fs'); const path = require('path');
const { signIn } = require('./_admin_login');
const BASE = 'http://localhost:8001';
const root = path.join(__dirname, '..', '..');
const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined && d !== '' ? ' :: ' + String(d).slice(0, 500) : ''}`); };
const clearLimits = () => { const d = path.join(root, 'storage', 'cache', 'ratelimit'); if (fs.existsSync(d)) for (const f of fs.readdirSync(d)) fs.unlinkSync(path.join(d, f)); };
const WIDTHS = [320, 375, 390, 430, 1366, 1920];
const SITE = ['/site', '/features', '/solutions', '/pricing', '/demo', '/register', '/login', '/recover', '/contacts', '/faq', '/connect-telegram', '/privacy', '/terms'];
const overflow = (p) => p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

async function sweep(page, urls, langs) {
  const bad = []; const links = new Set();
  for (const w of WIDTHS) {
    await page.setViewportSize({ width: w, height: w < 800 ? 844 : 900 });
    for (const u of urls) for (const lang of langs) {
      const r = await page.goto(BASE + u + (lang ? '?lang=' + lang : ''));
      const x = await overflow(page);
      if (!r || r.status() >= 400 || x > 1) bad.push(`${w}:${u}:${lang} ${r && r.status()} +${x}`);
      if (w === 1366 || w === 390) for (const h of await page.$$eval('a[href]', (as) => as.map((a) => a.getAttribute('href')))) links.add(h);
    }
  }
  return { bad, links: [...links] };
}

async function dead(request, links) {
  const bad = [];
  for (const h of links) {
    if (!h || h.startsWith('#') || /^(tel|mailto|https?|otpauth):/.test(h) || /logout/.test(h)) continue;
    const url = h.startsWith('?') ? null : h.replace(/#.*$/, '');
    if (!url) continue;
    const r = await request.get(BASE + url, { maxRedirects: 0 });
    if (r.status() >= 400) bad.push(`${url} ${r.status()}`);
  }
  return bad;
}

(async () => {
  clearLimits();
  const browser = await pw.chromium.launch({ executablePath: CHROME });
  const errors = [];
  const watch = (p) => { p.on('pageerror', (e) => errors.push(e.message.slice(0, 90))); p.on('console', (m) => { if (m.type() === 'error' && !/favicon|403|404|429/.test(m.text() + m.location().url)) errors.push(m.text().slice(0, 90)); }); return p; };

  const site = watch(await (await browser.newContext()).newPage());
  const s = await sweep(site, SITE, ['ru', 'tj']);
  rec(`site: ${SITE.length} pages × ru/tj × ${WIDTHS.join('/')}px`, s.bad.length === 0, s.bad.slice(0, 8).join(' | '));
  const sd = await dead(site.request, s.links);
  rec(`site: ${s.links.length} distinct links, none dead`, s.links.length > 10 && sd.length === 0, sd.join(' | '));

  const user = 'qa' + (Date.now() % 1000000), pass = 'Scratch-' + crypto.randomBytes(9).toString('hex');
  execFileSync('php', [path.join(__dirname, '_seed_billing.php'), 'admin', user, 'superadmin', pass], { cwd: root });
  const admin = watch(await (await browser.newContext()).newPage());
  await signIn(admin, BASE, user, pass);
  const nav = [...new Set(await admin.$$eval('a[href^="/admin"]', (as) => as.map((a) => a.getAttribute('href').replace(/[?#].*$/, ''))))].filter((h) => !/logout/.test(h));
  const a = await sweep(admin, nav, ['']);
  rec(`admin: ${nav.length} sections × ${WIDTHS.join('/')}px`, nav.length >= 15 && a.bad.length === 0, a.bad.slice(0, 8).join(' | '));
  const ad = await dead(admin.request, a.links);
  rec(`admin: ${a.links.length} distinct links and filters, none dead`, ad.length === 0, ad.slice(0, 8).join(' | '));
  const state = await admin.context().storageState();
  await browser.close();

  for (const [name, type, opts] of [['edge', pw.chromium, { channel: 'msedge' }], ['firefox', pw.firefox, {}], ['webkit', pw.webkit, {}]]) {
    const b = await type.launch(opts); const bad = [];
    for (const width of [390, 1366]) {
      const p = watch(await (await b.newContext({ viewport: { width, height: 900 }, storageState: state })).newPage());
      for (const u of [...SITE.map((x) => x + '?lang=tj'), ...nav]) {
        const r = await p.goto(BASE + u);
        const x = await overflow(p);
        if (!r || r.status() >= 400 || x > 1) bad.push(`${width}:${u} ${r && r.status()} +${x}`);
      }
    }
    rec(`${name}: site and admin open without error or overflow`, bad.length === 0, bad.slice(0, 8).join(' | '));
    await b.close();
  }
  rec('no JavaScript errors', errors.length === 0, [...new Set(errors)].slice(0, 5).join(' | '));
  clearLimits();
  console.log(`TOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e.message.split('\n').slice(0, 5).join(' / ')); process.exit(3); });
