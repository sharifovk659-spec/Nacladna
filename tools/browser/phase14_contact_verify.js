#!/usr/bin/env node
/** Contact page and public lead forms. Scratch only; scratch-router on 8001. CARDS_URL = a scratch server with sample CONTACT_* values. */
const { chromium, firefox, webkit } = require('playwright-core');
const { execFileSync } = require('child_process');
const crypto = require('crypto'); const fs = require('fs'); const path = require('path');
const { signIn } = require('./_admin_login');
const BASE = 'http://localhost:8001'; const CARDS = process.env.CARDS_URL || '';
const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const root = path.join(__dirname, '..', '..');
const shots = path.join(__dirname, 'screens', 'contact-redesign'); fs.mkdirSync(shots, { recursive: true });
const seed = (...a) => execFileSync('php', [path.join(__dirname, '_seed_billing.php'), ...a], { cwd: root }).toString();
const clearLimits = () => { const d = path.join(root, 'storage', 'cache', 'ratelimit'); if (fs.existsSync(d)) for (const f of fs.readdirSync(d)) fs.unlinkSync(path.join(d, f)); };
let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined && d !== '' ? ' :: ' + String(d).slice(0, 300) : ''}`); };
const THANKS = 'Ташаккур! Паёми шумо қабул шуд. Мо бо шумо тамос мегирем.';

(async () => {
  clearLimits();
  const browser = await chromium.launch({ executablePath: CHROME });
  const errs = [];
  const page = async (w = 1440, h = 900, b = browser) => {
    const p = await (await b.newContext({ viewport: { width: w, height: h } })).newPage();
    p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error' && !/favicon|Failed to load resource/.test(m.text())) errs.push(m.text()); });
    return p;
  };

  // ===== layout =====
  const bad = [];
  for (const w of [320, 360, 390, 768, 1024, 1440, 1920]) {
    const p = await page(w);
    for (const lang of ['ru', 'tj']) for (const u of ['/contacts', '/register', '/recover', '/privacy']) {
      const r = await p.goto(`${BASE}${u}?lang=${lang}`);
      const s = await p.evaluate(() => ({ o: document.documentElement.scrollWidth - document.documentElement.clientWidth, h1: document.querySelectorAll('h1').length,
        h: [...document.querySelectorAll('.field input')].map((e) => e.offsetHeight), t: [...document.querySelectorAll('.field textarea')].map((e) => e.offsetHeight),
        cut: [...document.querySelectorAll('.field label')].filter((l) => l.scrollWidth > l.clientWidth + 1).map((l) => l.textContent) }));
      if (r.status() !== 200 || s.o > 0 || s.h1 !== 1 || s.h.some((h) => h < 54 || h > 58) || s.t.some((h) => h < 120 || h > 140) || s.cut.length) bad.push(`${w}${u}.${lang} ${JSON.stringify(s)}`);
    }
    await p.context().close();
  }
  rec('4 pages × ru/tj × 320..1920: 200, one h1, no overflow, inputs 54–58px, textarea 120–140px, no cut labels', bad.length === 0, bad.join(' '));

  const d = await page();
  await d.goto(BASE + '/contacts?lang=tj');
  const info = await d.evaluate(() => ({ h1: document.querySelector('h1').textContent, imgs: document.querySelectorAll('.contact img').length,
    radius: getComputedStyle(document.querySelector('.field input')).borderRadius, outside: document.querySelectorAll('.form-card form > label:not(.check)').length,
    consent: document.querySelector('.check').textContent.trim(), link: document.querySelector('.check a').getAttribute('href'),
    cols: document.querySelector('.form-card').getBoundingClientRect().left > document.querySelector('.contact-info').getBoundingClientRect().right,
    fake: document.querySelectorAll('[data-testid="channel-telegram"],[data-testid="channel-whatsapp"],[data-testid="channel-phone"],[data-testid="channel-email"]').length }));
  rec('TJ heading, two columns, no photo, names inside the inputs, radius 14px', info.h1 === 'Бо мо дар тамос бошед' && info.cols && info.imgs === 0 && info.radius === '14px' && info.outside === 0, JSON.stringify(info));
  rec('consent sentence is the requested one and links to /privacy', info.consent === 'Ман ба коркарди маълумоти шахсӣ мувофиқи сиёсати махфият розӣ ҳастам.' && info.link === '/privacy', info.consent);
  rec('no contact card is invented while nothing is configured', info.fake === 0, info.fake);
  await d.screenshot({ path: path.join(shots, 'contacts-tj-1440-unconfigured.png'), fullPage: true });

  const geo = () => d.evaluate(() => { const i = document.querySelector('#f_name'), l = document.querySelector('label[for=f_name]'); const a = i.getBoundingClientRect(), b = l.getBoundingClientRect();
    return { inside: b.top >= a.top && b.bottom <= a.bottom && b.left >= a.left, y: b.top - a.top, size: parseFloat(getComputedStyle(l).fontSize), border: getComputedStyle(i).borderColor }; });
  const empty = await geo(); await d.focus('#f_name'); await d.waitForTimeout(350); const focused = await geo();
  await d.fill('#f_name', 'Али'); await d.focus('#f_contact'); await d.waitForTimeout(350); const filled = await geo();
  rec('floating label: inside the input, shrinks and moves up, stays when filled; focus is emerald', empty.inside && focused.inside && filled.inside && focused.size < empty.size && filled.y < empty.y && focused.border === 'rgb(22, 132, 91)', JSON.stringify({ empty, focused, filled }));

  // ===== validation, loading, one lead =====
  await d.goto(BASE + '/contacts?lang=tj');
  let posts = 0; d.on('request', (r) => { if (r.method() === 'POST') posts++; });
  await d.locator('.form-card button[type=submit]').click(); await d.waitForTimeout(300);
  const msgs = await d.$$eval('.field-msg', (e) => e.map((x) => x.textContent).filter(Boolean));
  rec('empty submit shows three clear messages and sends nothing', posts === 0 && msgs.length === 3 && (await d.evaluate(() => document.activeElement.id)) === 'f_name', msgs.join(' | '));
  await d.screenshot({ path: path.join(shots, 'contacts-tj-1440-validation.png') });

  await d.fill('#f_name', 'Али'); await d.fill('#f_contact', 'abc'); await d.check('input[name=consent]');
  await Promise.all([d.waitForResponse((r) => r.request().method() === 'POST'), d.locator('.form-card button[type=submit]').click()]); await d.waitForLoadState('load');
  rec('server refuses a wrong contact, marks that field and keeps the typed name', (await d.locator('[data-testid="form-error"]').count()) === 1 && (await d.getAttribute('#f_contact', 'aria-invalid')) === 'true' && (await d.inputValue('#f_name')) === 'Али');

  const name = 'Санҷиши тамос ' + (Date.now() % 1000000);
  await d.fill('#f_name', name); await d.fill('#f_contact', '+992 000 11 22 33'); await d.fill('#f_message', 'Паёми санҷишӣ аз саҳифаи тамос.'); await d.check('input[name=consent]');
  await d.screenshot({ path: path.join(shots, 'contacts-tj-1440-filled.png') });
  // A later listener cancels the real navigation, so the loading state can be inspected on a still page.
  await d.evaluate(() => { window.__sent = 0; window.__hold = (e) => { if (!e.defaultPrevented) window.__sent++; e.preventDefault(); }; document.querySelector('form.lead-form').addEventListener('submit', window.__hold); });
  await d.locator('.form-card button[type=submit]').click(); await d.waitForTimeout(300);
  const loading = await d.evaluate(() => { const b = document.querySelector('.form-card button[type=submit]'); return b.disabled && b.classList.contains('loading') && getComputedStyle(b.querySelector('.spin')).display !== 'none'; });
  await d.screenshot({ path: path.join(shots, 'contacts-tj-1440-loading.png') });
  const sends = await d.evaluate(() => { const f = document.querySelector('form.lead-form'); f.querySelector('button[type=submit]').click(); f.requestSubmit(); return window.__sent; });
  rec('loading state is shown and a second submit is blocked', loading && sends === 1, `loading=${loading} sends=${sends}`);
  await d.evaluate(() => { document.querySelector('form.lead-form').removeEventListener('submit', window.__hold); window.dispatchEvent(new PageTransitionEvent('pageshow')); });
  await Promise.all([d.waitForURL(/sent=1/), d.locator('.form-card button[type=submit]').dblclick()]);
  const thanks = (await d.locator('[data-testid="sent"]').innerText()).trim();
  rec('success message is the requested text', thanks === THANKS, thanks);
  await d.screenshot({ path: path.join(shots, 'contacts-tj-1440-success.png') });

  // ===== mobile + register =====
  const m = await page(390, 844);
  await m.goto(BASE + '/contacts?lang=tj'); await m.screenshot({ path: path.join(shots, 'contacts-tj-390.png'), fullPage: true });
  await m.goto(BASE + '/contacts?lang=ru'); await m.screenshot({ path: path.join(shots, 'contacts-ru-390.png'), fullPage: true });
  const reg = name + ' Р';
  await m.goto(BASE + '/register?lang=tj'); await m.screenshot({ path: path.join(shots, 'register-tj-390.png'), fullPage: true });
  await m.fill('#f_name', reg); await m.fill('#f_company', 'Ширкати санҷишӣ'); await m.fill('#f_contact', '@sample_user'); await m.check('input[name=consent]');
  await Promise.all([m.waitForURL(/sent=1/), m.locator('[data-testid="lead-form"] button').dblclick()]);
  rec('registration form (mobile) succeeds with the new success text', (await m.locator('[data-testid="sent"]').innerText()).trim() === THANKS);
  await m.goto(BASE + '/privacy?lang=tj');
  const legal = await m.locator('.legal').innerText(); const heads = await m.$$eval('.legal h2', (e) => e.map((x) => x.textContent));
  rec('privacy: six numbered sections, no internal draft note', heads.length === 6 && heads[0] === '1. Маълумоти ҷамъоваришаванда' && heads[5] === '6. Тамос' && !/Лоиҳаи ҳуҷҷат/.test(legal), heads.join(' / '));
  await m.screenshot({ path: path.join(shots, 'privacy-tj-390.png'), fullPage: true });

  // ===== Super Admin receives the leads =====
  const a = await page();
  const user = 'xcontact' + (Date.now() % 1000000), pw = 'Scratch-' + crypto.randomBytes(9).toString('hex');
  seed('admin', user, 'superadmin', pw);
  await signIn(a, BASE, user, pw); await a.goto(BASE + '/admin/leads');
  const row = (t) => a.locator('[data-testid="leads"] tr').filter({ hasText: t });
  const total = await row(name).count(), regRows = await row(reg).count();
  rec('Super Admin shows exactly one contact lead and one pilot lead', total - regRows === 1 && regRows === 1, `rows=${total} register=${regRows}`);
  await row(name).first().scrollIntoViewIfNeeded(); await a.screenshot({ path: path.join(shots, 'superadmin-leads.png') });
  for (let i = 0; i < 3 && (await row(name).count()) > 0; i++) {
    a.once('dialog', (x) => x.accept());
    await Promise.all([a.waitForResponse((r) => r.request().method() === 'POST'), row(name).first().locator('button[data-act=delete]').click()]); await a.waitForLoadState('load');
  }
  rec('test leads removed again', (await row(name).count()) === 0);

  // ===== configured contacts =====
  if (CARDS) {
    const c = await page();
    await c.goto(CARDS + '/contacts?lang=tj');
    const hrefs = await c.$$eval('.channel', (e) => e.map((x) => x.getAttribute('href')));
    rec('configured contacts become four clickable cards', JSON.stringify(hrefs) === JSON.stringify(['https://t.me/savfin_sample', 'https://wa.me/992000000001', 'tel:+992000000002', 'mailto:sample@example.test']), hrefs.join(' '));
    await c.screenshot({ path: path.join(shots, 'contacts-tj-1440-sample-cards.png'), fullPage: true });
    const icons = await c.$$eval('.ico3d', (e) => e.map((x) => `${x.offsetWidth}x${x.offsetHeight}`));
    rec('all four 3D icons have the same 50px size', icons.length === 4 && icons.every((x) => x === '50x50'), icons.join(' '));
    for (const w of [320, 390]) {
      const s = await page(w, 844); await s.goto(CARDS + '/contacts?lang=ru');
      rec(`${w}px with four cards: no overflow`, (await s.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)) === 0);
      if (w === 390) await s.screenshot({ path: path.join(shots, 'contacts-ru-390-sample-cards.png'), fullPage: true });
    }
  }

  // ===== other engines =====
  for (const [label, engine, opts] of [['Edge', chromium, { channel: 'msedge' }], ['Firefox', firefox, {}], ['WebKit', webkit, {}]]) {
    try {
      const b = await engine.launch(opts); const p = await page(390, 844, b); await p.goto(BASE + '/contacts?lang=tj');
      await p.fill('#f_name', 'Али'); await p.waitForFunction(() => getComputedStyle(document.querySelector('label[for=f_name]')).fontSize === '11.5px', null, { timeout: 6000 }).catch(() => {});
      const s = await p.evaluate(() => ({ o: document.documentElement.scrollWidth - document.documentElement.clientWidth, h: document.querySelector('#f_name').offsetHeight, f: getComputedStyle(document.querySelector('label[for=f_name]')).fontSize }));
      rec(`${label}: contact form renders, label floats, no overflow`, s.o === 0 && s.h === 56 && s.f === '11.5px', JSON.stringify(s)); await b.close();
    } catch (e) { rec(`${label}: contact form`, false, e.message.split('\n')[0]); }
  }

  rec('no JS errors', errs.length === 0, errs.slice(0, 3).join(' | '));
  await browser.close(); clearLimits();
  console.log(`TOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
