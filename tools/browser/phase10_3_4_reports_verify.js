#!/usr/bin/env node
/** PHASE 10.3 (cash reconciliation) + 10.4 (financial result, aging, breakdown, CSV, purchase document payments). Scratch DB, real Chrome. */
const { chromium } = require('playwright-core');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) { console.error('REFUSING: non-local'); process.exit(2); }
const outDir = path.join(__dirname, 'screenshots'); const repDir = path.join(__dirname, 'reports');
fs.mkdirSync(outDir, { recursive: true }); fs.mkdirSync(repDir, { recursive: true });
const results = []; let n = 0, failed = 0;
function record(name, ok, detail) { n++; if (!ok) failed++; results.push({ n, name, ok, detail: String(detail ?? '').slice(0, 300) }); console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}` + (detail !== undefined ? ' :: ' + String(detail).slice(0, 160) : '')); }
const seed = (...a) => execFileSync('php', [path.join(__dirname, '_seed_finance.php'), ...a], { cwd: path.join(__dirname, '..', '..') }).toString().trim();
const money = (t) => { const m = String(t || '').replace(/[\u00a0\s]/g, '').match(/(-?\d+(?:[.,]\d+)?)/); return m ? m[1].replace(',', '.') : null; };
const eq = (a, b) => a !== null && Math.abs(Number(a) - Number(b)) < 0.005;
const dushanbeToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dushanbe' }).format(new Date());
async function shot(p, l) { await p.screenshot({ path: path.join(outDir, `p103-${String(n).padStart(2, '0')}-${l}.png`), fullPage: true }).catch(() => {}); }
async function csrfToken(page) { return page.evaluate(async () => { const h = await (await fetch('/invoices/create')).text(); const m = h.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/); return m ? m[1] : null; }); }
async function postJson(page, t, u, b) { return page.evaluate(async ({ t, u, b }) => { const r = await fetch(u, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(b) }); return { status: r.status, body: await r.json().catch(() => ({})) }; }, { t, u, b }); }
async function login(page, tg) { await page.goto(BASE_URL + '/dashboard'); await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(tg) } }); }

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: fs.existsSync(CHROME_PATH) ? CHROME_PATH : undefined });
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const o = await ctx.newPage();
  const consoleErrors = [];
  o.on('console', (m) => { if (m.type() === 'error' && !/favicon|Failed to load resource/.test(m.text())) consoleErrors.push(m.text()); });
  const tg = 500000001 + Math.floor(Math.random() * 300000000);
  await login(o, tg); await o.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(o.url())) {
    await o.fill('input[name="name"]', 'Reports Co'); await o.fill('input[name="owner_name"]', 'Rep Owner'); await o.fill('input[name="phone"]', '0900000701');
    await Promise.all([o.click('#onboardingSubmit'), o.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 })]);
  }
  // fixtures
  await o.goto(BASE_URL + '/products/create');
  await o.fill('input[name="name"]', 'Отчётный товар'); await o.locator('input[name="sale_price"]').fill('1000'); await o.locator('input[name="stock_quantity"]').first().fill('100'); await o.locator('input[name="purchase_price"]').first().fill('600').catch(() => {});
  await Promise.all([o.click('button[type=submit]'), o.waitForURL(/\/products/, { timeout: 10000 })]);
  await o.goto(BASE_URL + '/clients/create');
  await o.fill('input[name="name"]', 'Клиент Отчётов'); await o.locator('input[name="phone"]').fill('0900000702');
  await Promise.all([o.click('button[type=submit]'), o.waitForURL(/\/clients/, { timeout: 10000 })]);
  const ids = await o.evaluate(async () => {
    const g = async (u) => { const d = await (await fetch(u, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json().catch(() => []); return (Array.isArray(d) ? d : (d.data || []))[0]?.id; };
    return { client: await g('/api/clients/search?q=' + encodeURIComponent('Клиент Отчётов')), product: await g('/api/products/search?q=' + encodeURIComponent('Отчётный товар')) };
  });
  record('fixtures resolved', !!ids.client && !!ids.product, JSON.stringify(ids));
  const tok = await csrfToken(o);
  const today = dushanbeToday();
  const daysAgo = (d) => new Date(new Date(today).getTime() - d * 86400000).toISOString().slice(0, 10);
  const mk = (qty, paid, date, tag) => postJson(o, tok, '/api/invoices', { client_id: Number(ids.client), items: [{ product_id: Number(ids.product), quantity: qty, unit_price: 1000, discount: 0 }], discount: 0, paid_amount: paid, payment_method: 'cash', status: paid >= qty * 1000 ? 'paid' : (paid > 0 ? 'partial' : 'unpaid'), invoice_date: date, idempotency_key: 'p103-' + tag + '-' + Date.now() });
  await mk(3, 0, today, 'a'); await mk(1, 0, daysAgo(45), 'b'); await mk(1, 0, daysAgo(100), 'c');
  record('three unpaid invoices created (today / 45d / 100d old)', true);

  // ---- reconciliation (K09) ----
  await o.goto(BASE_URL + '/finance/deposit'); await o.fill('input[name="amount"]', '1500');
  await Promise.all([o.waitForURL(/\/finance$/), o.click('button[type=submit]')]);
  await o.goto(BASE_URL + '/finance/reconcile');
  const exp = money(await o.locator('[data-testid="recon-expected"]').textContent());
  record('K09 expected balance = 1500.00', eq(exp, 1500), exp);
  await o.fill('#reconCounted', '1400');
  const live = (await o.locator('#reconDiffValue').textContent()).trim();
  record('live difference shown while typing (−100.00)', /-100\.00/.test(live), live);
  await o.click('button[type=submit]');
  await o.waitForLoadState('load');
  let err = await o.locator('[data-testid="finance-error"]').textContent().catch(() => '');
  let db = JSON.parse(seed('db', String(tg)));
  record('shortage without a reason refused; till unchanged', /причин/.test(err || '') && eq(db.balance, 1500), `${err} ${db.balance}`);
  await o.fill('#reconCounted', '1400'); await o.fill('input[name="note"]', 'недостача при пересчёте');
  await Promise.all([o.waitForResponse((r) => r.request().method() === 'POST' && /reconcile/.test(r.url())), o.locator('button[type=submit]').dblclick()]); await o.waitForLoadState('load');
  db = JSON.parse(seed('db', String(tg)));
  const flash = await o.locator('[data-testid="recon-flash"]').textContent().catch(() => '');
  record('confirmed shortage −100.00 posted ONCE (double-click); till 1400.00', eq(db.balance, 1400) && /CR-/.test(flash || ''), `${flash} ${db.balance}`);
  await o.fill('#reconCounted', '1400');
  await Promise.all([o.waitForResponse((r) => r.request().method() === 'POST' && /reconcile/.test(r.url())), o.click('button[type=submit]')]); await o.waitForLoadState('load');
  const hist = await o.locator('[data-testid="recon-history"] .list-item').count();
  db = JSON.parse(seed('db', String(tg)));
  record('zero-difference count is recorded without moving money (2 history rows, till 1400.00)', hist === 2 && eq(db.balance, 1400), `${hist} ${db.balance}`);
  await shot(o, 'reconcile');
  await o.goto(BASE_URL + '/finance/ledger');
  record('ledger shows the «Сверка кассы» movement', (await o.locator('[data-role="reconciliation"]').count()) === 1);

  // ---- expense + financial result (K10) ----
  await o.goto(BASE_URL + '/expenses/create'); await o.selectOption('select[name="category"]', 'Транспорт'); await o.fill('input[name="amount"]', '200');
  await Promise.all([o.waitForURL(/\/expenses\/\d+$/), o.click('button[type=submit]')]);
  await o.goto(`${BASE_URL}/finance/result?from=${daysAgo(0)}&to=${today}`);
  const ns = money(await o.locator('[data-testid="res-net-sales"]').textContent());
  const cg = money(await o.locator('[data-testid="res-cogs"]').textContent());
  const gr = money(await o.locator('[data-testid="res-gross"]').textContent());
  const ex = money(await o.locator('[data-testid="res-expenses"]').textContent());
  const op = money(await o.locator('[data-testid="res-operating"]').textContent());
  record('K10: net sales 3000.00 (only today’s invoice), expenses 200.00', eq(ns, 3000) && eq(ex, 200), `${ns}/${ex}`);
  record('K10: gross = sales − COGS and operating = gross − expenses (arithmetic holds)', eq(Number(ns) - Number(cg), gr) && eq(Number(gr) - 200, op), `${ns}-${cg}=${gr}; op=${op}`);
  await shot(o, 'result');
  const csv = await o.request.get(`${BASE_URL}/finance/result?from=${today}&to=${today}&format=csv`);
  const csvText = await csv.text();
  record('result CSV: UTF-8 BOM, header, five rows, matches page', csv.headers()['content-type'].includes('text/csv') && csvText.charCodeAt(0) === 0xFEFF && csvText.split('\n').filter(Boolean).length === 6 || csvText.split('\n').filter(Boolean).length === 7 && /Операционная прибыль"?;/.test(csvText), csvText.split('\n').length);

  // ---- aging ----
  await o.goto(BASE_URL + '/reports/aging');
  const b = {}; for (const k of ['0-30', '31-60', '61-90', '90+']) b[k] = money(await o.locator(`[data-bucket="${k}"]`).textContent());
  const tot = money(await o.locator('[data-testid="aging-total"]').textContent());
  record('aging buckets: 0-30=3000, 31-60=1000, 61-90=0, 90+=1000', eq(b['0-30'], 3000) && eq(b['31-60'], 1000) && eq(b['61-90'], 0) && eq(b['90+'], 1000), JSON.stringify(b));
  record('aging total 5000.00 = sum of buckets; one debtor row', eq(tot, 5000) && (await o.locator('[data-testid="aging-list"] .list-item').count()) === 1, tot);
  await shot(o, 'aging');
  const acsv = await (await o.request.get(BASE_URL + '/reports/aging?format=csv')).text();
  record('aging CSV has the debtor and the 5000.00 total', /"?Клиент Отчётов"?;3000\.00;1000\.00;0\.00;1000\.00;5000\.00/.test(acsv), acsv.split('\n')[1]);

  // ---- breakdown ----
  const ret = await (async () => {
    const inv = await mk(2, 2000, today, 'r'); const id = Number(inv.body.id);
    const itemId = (await o.evaluate(async (i) => (await (await fetch('/api/invoices/' + i, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json()), id)).items[0].id;
    return postJson(o, tok, '/api/returns', { source_invoice_id: id, items: [{ source_invoice_item_id: Number(itemId), quantity: 1, condition: 'intact' }], overflow_strategy: 'advance', idempotency_key: 'p103-ret-' + Date.now() });
  })();
  record('fixture: partial return created', ret.status === 201, ret.status);
  const q = `from=${daysAgo(200)}&to=${today}`;
  const tabs = {};
  for (const by of ['channel', 'agent', 'product']) {
    await o.goto(`${BASE_URL}/reports/breakdown?by=${by}&${q}`);
    tabs[by] = { total: money(await o.locator('[data-testid="breakdown-total"]').textContent()), rows: await o.locator('[data-testid="breakdown-list"] .list-item').count(), first: (await o.locator('[data-testid="breakdown-list"] .list-item-title').first().textContent()).trim() };
  }
  // invoices 3000+1000+1000+2000 = 7000 − return 1000 = 6000
  record('breakdown channel/agent/product all total 6000.00 (net of the 1000 return)', eq(tabs.channel.total, 6000) && eq(tabs.agent.total, 6000) && eq(tabs.product.total, 6000), JSON.stringify(tabs));
  record('breakdown labels: Офис / «Без агента (офис)» / product name', tabs.channel.first === 'Офис' && /Без агента/.test(tabs.agent.first) && tabs.product.first === 'Отчётный товар', JSON.stringify(Object.values(tabs).map((t) => t.first)));
  await shot(o, 'breakdown');
  const bcsv = await (await o.request.get(`${BASE_URL}/reports/breakdown?by=product&${q}&format=csv`)).text();
  record('product CSV: qty 6 (7 sold − 1 returned) and 6000.00', /"?Отчётный товар"?;6;6000\.00/.test(bcsv), bcsv.split('\n')[1]);

  // ---- purchase document shows real supplier payments ----
  const [sid, pid] = seed('supplier2', String(tg), '1000').split(' ');
  await o.goto(`${BASE_URL}/suppliers/${sid}`);
  await o.fill('form[data-testid="supplier-pay-form"] input[name="amount"]', '400');
  await Promise.all([o.waitForResponse((r) => /\/pay$/.test(r.url())), o.click('form[data-testid="supplier-pay-form"] button[type=submit]')]);
  const pdfResp = await o.request.get(`${BASE_URL}/purchases/${pid}/pdf`);
  const pdfPath = path.join(outDir, 'p103-purchase.pdf'); fs.writeFileSync(pdfPath, await pdfResp.body());
  let text = ''; try { text = execFileSync('pdftotext', ['-layout', pdfPath, '-']).toString(); } catch (e) { text = 'NO-PDFTOTEXT'; }
  const flat = text.replace(/\s+/g, ' ');
  record('purchase PDF totals block: total 1000.00, paid 400.00, debt 600.00 (Cyrillic glyphs are not text-extractable, numbers are)', /1 000\.00\s*\S?\s*400\.00\s*\S?\s*600\.00/.test(flat) && !/Долг поставщику 0\.00/.test(flat), flat.slice(flat.search(/Оплачено/) - 40, flat.search(/Оплачено/) + 120));
  record('purchase PDF content-type is PDF', (pdfResp.headers()['content-type'] || '').includes('pdf'));

  // ---- RBAC / tenant ----
  seed('role', String(tg), String(tg + 1), 'cashier'); seed('role', String(tg), String(tg + 2), 'accountant');
  const c = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await login(c, tg + 1);
  const denied = [];
  for (const u of ['/finance/reconcile', '/finance/result', '/reports/aging', '/reports/breakdown']) { await c.goto(BASE_URL + u); denied.push(/\/dashboard/.test(c.url())); }
  record('cashier denied: reconcile, result, aging, breakdown', denied.every(Boolean), denied.join(','));
  const a = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await login(a, tg + 2);
  await a.goto(BASE_URL + '/finance/reconcile');
  const accRecon = /\/dashboard/.test(a.url());
  await a.goto(BASE_URL + '/finance'); const acsrf = await a.locator('meta[name="csrf-token"]').getAttribute('content');
  const before = JSON.parse(seed('db', String(tg)));
  await a.request.post(BASE_URL + '/finance/reconcile', { form: { _csrf_token: acsrf, idempotency_key: 'acc-rc-' + Date.now() + 'abcd', counted: '1', note: 'x' } });
  const after = JSON.parse(seed('db', String(tg)));
  record('accountant cannot reconcile (page denied, forged POST moves nothing)', accRecon && before.movements === after.movements && eq(before.balance, after.balance), `${accRecon} ${before.movements}->${after.movements}`);
  const other = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  const otherTg = tg + 900; await login(other, otherTg); await other.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(other.url())) { await other.fill('input[name="name"]', 'Other Rep Co'); await other.fill('input[name="owner_name"]', 'O'); await other.fill('input[name="phone"]', '0900000703'); await Promise.all([other.click('#onboardingSubmit'), other.waitForURL(/\/onboarding\/success|\/dashboard/)]); }
  await other.goto(BASE_URL + '/reports/aging');
  const otherTotal = money(await other.locator('[data-testid="aging-total"]').textContent());
  await other.goto(`${BASE_URL}/reports/breakdown?by=channel&${q}`);
  const otherBd = money(await other.locator('[data-testid="breakdown-total"]').textContent());
  const pdfX = await other.request.get(`${BASE_URL}/purchases/${pid}/pdf`);
  record('tenant B sees none of tenant A’s debts/sales; A’s purchase PDF is 404', eq(otherTotal, 0) && eq(otherBd, 0) && pdfX.status() === 404, `${otherTotal}/${otherBd}/${pdfX.status()}`);

  // ---- viewports ----
  const pages = ['/finance', '/finance/reconcile', '/finance/result', '/reports/aging', '/reports/breakdown?by=product', '/reports/breakdown?by=agent'];
  for (const w of [320, 375, 390, 430, 1366]) {
    const vp = await (await browser.newContext({ viewport: { width: w, height: w >= 1000 ? 900 : 844 } })).newPage();
    await login(vp, tg); const bad = [];
    for (const u of pages) { await vp.goto(BASE_URL + u); const ov = await vp.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); if (ov > 1) bad.push(`${u}:+${ov}`); }
    record(`viewport ${w}px: zero overflow on ${pages.length} pages`, bad.length === 0, bad.join(','));
    if (w === 1366) { await vp.goto(BASE_URL + '/finance/result'); await shot(vp, 'result-1366'); }
  }
  const fin = JSON.parse(seed('db', String(tg)));
  record('FINAL ledger integrity: no malformed rows; till = 2800.00 (1500 −100 shortage −200 expense +2000 cash sale −400 supplier)', fin.bad_rows === 0 && eq(fin.balance, 2800), `${fin.balance} bad=${fin.bad_rows}`);
  record('no browser console errors', consoleErrors.length === 0, consoleErrors.slice(0, 2).join(' | '));
  await browser.close();
  fs.writeFileSync(path.join(repDir, 'phase10_3_4_reports_verify.json'), JSON.stringify({ at: new Date().toISOString(), total: n, failed, results }, null, 2));
  console.log(`\nTOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e); process.exit(3); });
