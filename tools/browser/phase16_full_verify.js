#!/usr/bin/env node
/**
 * PHASE 16 — (A) money operations with double clicks, UI == DB; (B) every role follows every link the UI shows it:
 * no dead link, no server error, no forbidden page offered; (C) no horizontal overflow at 320/375/390/430/1366/1920;
 * (D) the same screens in Edge, Firefox and WebKit. Scratch only, server on 8001.
 */
const pw = require('playwright-core');
const { execFileSync } = require('child_process');
const fs = require('fs'); const path = require('path');
const BASE = 'http://localhost:8001';
const root = path.join(__dirname, '..', '..');
const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined && d !== '' ? ' :: ' + String(d).slice(0, 500) : ''}`); };
const clearLimits = () => { const d = path.join(root, 'storage', 'cache', 'ratelimit'); if (fs.existsSync(d)) for (const f of fs.readdirSync(d)) fs.unlinkSync(path.join(d, f)); };
const seed = (...a) => execFileSync('php', [path.join(__dirname, '_seed_member.php'), ...a], { cwd: root }).toString().trim();
const uid = () => 500000000 + Math.floor(Math.random() * 90000000);
const WIDTHS = [320, 375, 390, 430, 1366, 1920];
const NAV = ['/dashboard', '/clients', '/invoices', '/reports', '/products', '/categories', '/warehouses', '/stock', '/purchases', '/suppliers', '/inventory', '/debts', '/reports/aging', '/reports/breakdown', '/finance', '/expenses', '/employees', '/agents', '/settings', '/support', '/profile', '/subscription'];

async function login(browser, tg, width = 1366) {
  const ctx = await browser.newContext({ viewport: { width, height: width < 800 ? 844 : 900 } });
  const page = await ctx.newPage();
  await page.goto(BASE + '/mini-app');
  clearLimits();
  await page.request.post(BASE + '/auth/mock-login', { form: { tg_id: String(tg) } });
  return { ctx, page };
}

async function onboard(browser, tg, company) {
  const s = await login(browser, tg);
  await s.page.goto(BASE + '/onboarding');
  await s.page.fill('input[name="name"]', company); await s.page.fill('input[name="owner_name"]', 'Соҳиб'); await s.page.fill('input[name="phone"]', '09' + String(tg).slice(-8));
  await Promise.all([s.page.waitForURL(/success|dashboard/), s.page.click('#onboardingSubmit')]);
  return s;
}

const settle = async (p) => { await p.waitForLoadState('load'); await p.waitForTimeout(400); };

/** Follow links the role can see, breadth first, one example per URL pattern. */
async function crawl(page, start) {
  const seen = new Set(); const bad = []; const pages = [];
  const pattern = (u) => u.replace(/\?.*$/, '').replace(/\/\d+(?=\/|$)/g, '/{id}').replace(/\/[0-9a-f-]{16,}(?=\/|$)/g, '/{key}');
  const queue = start.map((u) => ({ u, from: 'menu' }));
  while (queue.length && seen.size < 130) {
    const { u, from } = queue.shift();
    const key = pattern(u);
    if (seen.has(key)) continue;
    seen.add(key);
    if (/logout|\/pdf|\/print|\/export|\.csv|download|\/media\//.test(u)) {
      const r = await page.request.get(BASE + u, { maxRedirects: 0 });
      if (r.status() >= 400 && !/logout/.test(u)) bad.push(`${u} (from ${from}) → ${r.status()}`);
      continue;
    }
    const r = await page.goto(BASE + u);
    const landed = new URL(page.url()).pathname;
    const body = await page.content();
    if (!r || r.status() >= 400) bad.push(`${u} (from ${from}) → ${r && r.status()}`);
    else if (/(Fatal error|Warning:|Notice:|Deprecated:|Uncaught) /.test(body.replace(/<script[\s\S]*?<\/script>/g, ''))) bad.push(`${u}: PHP message in page`);
    else if (from !== 'menu' && landed !== u.replace(/[?#].*$/, '') && /^\/(dashboard|mini-app)$/.test(landed)) bad.push(`${u} (from ${from}) offered but bounces to ${landed}`);
    else if (landed === u.replace(/[?#].*$/, '')) pages.push(u);
    const links = await page.$$eval('a[href]', (as) => as.filter((a) => a.offsetWidth || a.offsetHeight).map((a) => a.getAttribute('href')));
    for (const href of links) {
      if (!href || !href.startsWith('/') || href.startsWith('//') || href.startsWith('/admin')) continue;
      queue.push({ u: href.replace(/#.*$/, ''), from: landed });
    }
  }
  return { bad, pages, count: seen.size };
}

(async () => {
  clearLimits();
  const browser = await pw.chromium.launch({ executablePath: CHROME });
  const errors = [];
  const watch = (p, tag) => { p.on('pageerror', (e) => errors.push(`${tag} ${e.message.slice(0, 90)}`)); p.on('console', (m) => { if (m.type() === 'error' && !/favicon|403|404|429|Failed to load resource/.test(m.text() + m.location().url)) errors.push(`${tag} ${m.text().slice(0, 90)}`); }); p.on('dialog', (d) => d.accept()); };

  // ===== A. money with double clicks =====
  const stamp = Date.now() % 1000000; const company = 'QA ' + stamp; const tg = uid();
  const { page } = await onboard(browser, tg, company); watch(page, 'owner');
  const money = () => JSON.parse(seed('money', company));
  const twice = async (selector) => { await page.locator(selector).first().dblclick(); await page.waitForTimeout(1500); await settle(page); };

  await page.goto(BASE + '/clients/create'); await page.fill('input[name="name"]', 'Мизоҷ QA'); await twice('main form button[type=submit]');
  await page.goto(BASE + '/products/create'); await page.fill('input[name="name"]', 'Мол QA'); await page.fill('input[name="stock_quantity"]', '100'); await page.fill('input[name="purchase_price"]', '6'); await page.fill('input[name="sale_price"]', '12.50'); await twice('main form button[type=submit]');
  const clients = await (await page.request.get(BASE + '/api/clients/search?q=QA', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json();
  const products = await (await page.request.get(BASE + '/api/products/search?q=QA', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json();
  rec('double click creates one client and one product', clients.length === 1 && products.length === 1, `${clients.length}/${products.length}`);

  await page.goto(BASE + '/invoices/create');
  await page.fill('#clientSearch', 'Мизоҷ'); await page.locator('#clientResults .client-result').first().click();
  await page.click('#step1 .wiz-next');
  if (!(await page.locator('#productSearch').isVisible())) await page.locator('#step2 [onclick*="toggleProductPicker"]').first().click();
  await page.fill('#productSearch', 'Мол'); await page.locator('#productResults .product-result').first().click();
  await page.locator('#cartItems .qty-input').fill('10'); await page.locator('#cartItems .qty-input').blur();
  await page.locator('#step2 .btn-primary').click();
  await page.locator('.pay-pill[data-mode="debt"]').click();
  await twice('#submitBtn');
  let m = money();
  rec('sale 10 × 12.50 on credit, double click: one invoice, total 125 = debt, stock 90', Number(m.invoices.n) === 1 && m.invoices.total === '125.00' && m.invoices.debt === '125.00' && Number(m.stock.qty) === 90, JSON.stringify(m));

  await page.goto(BASE + '/debts/' + clients[0].id);
  await page.fill('form[action="/debts/pay"] input[name="amount"]', '25.50');
  await twice('form[action="/debts/pay"] button[type=submit]');
  m = money();
  rec('debt payment 25.50, double click: one payment, debt 99.50', Number(m.payments.n) === 1 && m.payments.amount === '25.50' && m.invoices.debt === '99.50' && m.invoices.paid === '25.50', JSON.stringify(m));
  await page.goto(BASE + '/debts/' + clients[0].id);
  rec('UI shows the same remaining debt as the database', /99[.,]50/.test(await page.locator('main').innerText()));

  // the same payment form posted twice by a script (no JS guard): the server alone must keep one
  const form = await page.locator('form[action="/debts/pay"]').first().evaluate((f) => Object.fromEntries(new FormData(f)));
  await Promise.all([0, 1].map(() => page.request.post(BASE + '/debts/pay', { form: { ...form, amount: '10' }, maxRedirects: 0 })));
  m = money();
  rec('two parallel identical POSTs without the browser guard: server records one', Number(m.payments.n) === 2 && m.invoices.debt === '89.50', JSON.stringify(m.payments));

  await page.goto(BASE + '/expenses/create');
  await page.fill('input[name="amount"]', '7.25'); await page.locator('select[name="category_id"]').evaluate((s) => { if (s.options.length > 1 && !s.value) s.selectedIndex = 1; }).catch(() => {});
  await page.locator('textarea[name="note"], input[name="note"]').first().fill('QA').catch(() => {});
  await twice('form[action="/expenses"] button[type=submit]');
  m = money();
  rec('expense 7.25, double click: at most one record', Number(m.expenses.n) <= 1 && (Number(m.expenses.n) === 0 ? /Недостаточно|касс/i.test(await page.content()) : m.expenses.amount === '7.25'), JSON.stringify(m.expenses));

  // ===== B. every role, every visible link =====
  const roles = { owner: tg };
  for (const role of ['admin', 'manager', 'cashier', 'accountant', 'sales_agent']) {
    const t = uid(); const s = await login(browser, t); seed('member', company, String(t), role); await s.ctx.close(); roles[role] = t;
  }
  const owned = {};
  for (const [role, t] of Object.entries(roles)) {
    const s = await login(browser, t); watch(s.page, role);
    await s.page.goto(BASE + '/dashboard');
    const landed = new URL(s.page.url()).pathname;
    const r = await crawl(s.page, [landed]);
    owned[role] = r.pages;
    rec(`${role}: ${r.count} linked screens, no dead, forbidden or broken link`, r.bad.length === 0 && r.count > 2, `start=${landed} ${r.bad.slice(0, 6).join(' | ')}`);
    await s.ctx.close();
  }
  // typed URLs a role must not open
  for (const [role, urls] of Object.entries({ cashier: ['/settings', '/employees', '/finance', '/reports/breakdown'], manager: ['/settings', '/employees'], accountant: ['/employees', '/settings'], sales_agent: ['/settings', '/employees', '/finance', '/clients', '/invoices', '/products'] })) {
    const s = await login(browser, roles[role]); const open = [];
    for (const u of urls) { const r = await s.page.request.get(BASE + u, { maxRedirects: 0 }); if (r.status() === 200) open.push(u); }
    rec(`${role}: ${urls.length} restricted URLs refused when typed`, open.length === 0, open.join(','));
    await s.ctx.close();
  }

  // ===== C. overflow at six widths, owner and agent screens =====
  const screens = { owner: [...new Set([...NAV, ...owned.owner])], sales_agent: owned.sales_agent };
  for (const [role, urls] of Object.entries(screens)) {
    const s = await login(browser, roles[role]); const over = [];
    for (const w of WIDTHS) {
      await s.page.setViewportSize({ width: w, height: w < 800 ? 844 : 900 });
      for (const u of urls) {
        await s.page.goto(BASE + u);
        const x = await s.page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        if (x > 1) over.push(`${w}:${u}+${x}`);
      }
    }
    rec(`${role}: ${urls.length} screens × ${WIDTHS.join('/')}px without horizontal scroll`, over.length === 0, over.slice(0, 10).join(' '));
    await s.ctx.close();
  }
  await browser.close();

  // ===== D. other engines =====
  for (const [name, type, opts] of [['edge', pw.chromium, { channel: 'msedge' }], ['firefox', pw.firefox, {}], ['webkit', pw.webkit, {}]]) {
    const b = await type.launch(opts); const bad = [];
    for (const [role, width] of [['owner', 1366], ['owner', 390], ['sales_agent', 390]]) {
      const s = await login(b, roles[role], width); watch(s.page, name);
      for (const u of screens[role]) {
        const r = await s.page.goto(BASE + u);
        const x = await s.page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        if (!r || r.status() >= 400 || x > 1 || /expired=|mini-app/.test(s.page.url())) bad.push(`${width}:${u} ${r && r.status()} +${x}`);
      }
      await s.ctx.close();
    }
    rec(`${name}: owner and agent screens open without error or overflow`, bad.length === 0, bad.slice(0, 8).join(' '));
    await b.close();
  }
  rec('no JavaScript errors anywhere', errors.length === 0, [...new Set(errors)].slice(0, 6).join(' | '));
  clearLimits();
  console.log(`TOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e.message.split('\n').slice(0, 6).join(' / ')); process.exit(3); });
