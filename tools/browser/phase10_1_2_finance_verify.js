#!/usr/bin/env node
/**
 * PHASE 10.1 (company cash register ledger: manual in/out, client cash
 * payments, cash refunds, agent handover credit) + PHASE 10.2 (expenses,
 * supplier payments). Scratch DB only, real Chrome. Every UI result is
 * reconciled against the database via _seed_finance.php db.
 */
const { chromium } = require('playwright-core');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const HEADLESS = String(process.env.HEADLESS || 'true') !== 'false';

if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) {
  console.error('REFUSING: BASE_URL must be local. Got: ' + BASE_URL);
  process.exit(2);
}

const outDir = path.join(__dirname, 'screenshots');
const repDir = path.join(__dirname, 'reports');
fs.mkdirSync(outDir, { recursive: true });
fs.mkdirSync(repDir, { recursive: true });

const results = [];
let n = 0;
let failed = 0;
function record(name, ok, detail) {
  n += 1;
  if (!ok) failed += 1;
  results.push({ n, name, ok, detail: detail === undefined ? '' : String(detail).slice(0, 300) });
  console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}` + (detail !== undefined ? ' :: ' + String(detail).slice(0, 220) : ''));
}
async function shot(page, label) {
  await page.screenshot({ path: path.join(outDir, `p101-${String(n).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
function seed(...args) {
  return execFileSync('php', [path.join(__dirname, '_seed_finance.php'), ...args], { cwd: path.join(__dirname, '..', '..') }).toString().trim();
}
const money = (t) => {
  const m = String(t || '').replace(/[\u00a0\s]/g, '').match(/(-?\d+(?:[.,]\d+)?)/);
  return m ? m[1].replace(',', '.') : null;
};
const eq = (a, b) => a !== null && Math.abs(Number(a) - Number(b)) < 0.005;

async function csrfToken(page) {
  return page.evaluate(async () => {
    const html = await (await fetch('/invoices/create')).text();
    const m = html.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/);
    return m ? m[1] : null;
  });
}
async function postJson(page, token, url, body) {
  return page.evaluate(async ({ t, u, b }) => {
    const r = await fetch(u, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(b),
    });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, { t: token, u: url, b: body });
}
async function login(page, tg) {
  await page.goto(BASE_URL + '/dashboard');
  await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(tg) } });
}
async function tillUi(page) {
  await page.goto(BASE_URL + '/finance');
  return money(await page.locator('[data-testid="company-cash-balance"]').textContent());
}

(async () => {
  const browser = await chromium.launch({ headless: HEADLESS, executablePath: fs.existsSync(CHROME_PATH) ? CHROME_PATH : undefined });
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner = await ctx.newPage();
  const consoleErrors = [];
  const net404 = [];
  owner.on('console', (m) => { if (m.type() === 'error' && !/favicon|Failed to load resource/.test(m.text())) consoleErrors.push(m.text()); });
  owner.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) net404.push(r.url()); });

  const ownerTg = 400000001 + Math.floor(Math.random() * 300000000);
  await login(owner, ownerTg);
  await owner.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner.url())) {
    await owner.fill('input[name="name"]', 'Finance Co');
    await owner.fill('input[name="owner_name"]', 'Finance Owner');
    await owner.fill('input[name="phone"]', '0900000601');
    await Promise.all([owner.click('#onboardingSubmit'), owner.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 })]);
    await owner.goto(BASE_URL + '/dashboard');
  }
  record('owner on dashboard', /\/dashboard/.test(owner.url()), owner.url());

  // ---------------- 10.1 foundation ----------------
  let till = await tillUi(owner);
  record('K01 «Касса и счета» opens; owner till starts at 0.00', eq(till, 0), till);
  await shot(owner, 'finance-empty');
  let db = JSON.parse(seed('db', String(ownerTg)));
  record('DB: exactly one default company account, zero movements', db.accounts === 1 && db.movements === 0, JSON.stringify(db));
  const links = await owner.locator('[data-testid="action-deposit"], [data-testid="action-withdraw"], [data-testid="action-expenses"]').count();
  record('all three action links present and real (deposit/withdraw/expenses)', links === 3, links);

  // Withdraw from an empty till.
  await owner.goto(BASE_URL + '/finance/withdraw');
  await owner.fill('input[name="amount"]', '100');
  await owner.fill('input[name="note"]', 'пробная выдача');
  await Promise.all([owner.waitForURL(/\/finance\/withdraw$/, { timeout: 10000 }), owner.click('button[type=submit]')]);
  const wErr = await owner.locator('[data-testid="finance-error"]').textContent().catch(() => '');
  record('withdraw from empty till refused ("Недостаточно")', /Недостаточно/.test(wErr || ''), wErr);
  db = JSON.parse(seed('db', String(ownerTg)));
  record('DB: refused withdrawal left no movement', db.movements === 0, db.movements);

  // Deposit 1500 with a real double click.
  await owner.goto(BASE_URL + '/finance/deposit');
  await owner.fill('input[name="amount"]', '1500');
  await owner.fill('input[name="note"]', 'стартовый капитал');
  const depKey = await owner.locator('input[name="idempotency_key"]').inputValue();
  const depCsrf = await owner.locator('input[name="_csrf_token"]').inputValue();
  await Promise.all([owner.waitForURL(/\/finance$/, { timeout: 10000 }), owner.locator('button[type=submit]').dblclick()]);
  till = money(await owner.locator('[data-testid="company-cash-balance"]').textContent());
  record('deposit 1500 → till 1500.00 (double-click)', eq(till, 1500), till);
  db = JSON.parse(seed('db', String(ownerTg)));
  record('DB: double-click created exactly ONE movement; balance 1500.00', db.movements === 1 && eq(db.balance, 1500), JSON.stringify(db));
  // Replay of the very same request (same idempotency key + CSRF) is a no-op.
  const replay = await owner.request.post(BASE_URL + '/finance/deposit', { form: { _csrf_token: depCsrf, idempotency_key: depKey, amount: '1500', note: 'replay' } });
  db = JSON.parse(seed('db', String(ownerTg)));
  record('DB: replay of same idempotency key adds nothing', db.movements === 1 && eq(db.balance, 1500), `status=${replay.status()} ${JSON.stringify(db)}`);

  await owner.goto(BASE_URL + '/finance/ledger');
  const ledgerBal = money(await owner.locator('[data-testid="ledger-balance"]').textContent());
  const ledgerRows = await owner.locator('[data-testid="ledger-list"] .list-item').count();
  record('K06 ledger: balance 1500.00 and one +1500 row', eq(ledgerBal, 1500) && ledgerRows === 1, `${ledgerBal}/${ledgerRows}`);
  await shot(owner, 'ledger-1500');

  // Withdraw 200 with a reason; and an empty reason straight through the server.
  await owner.goto(BASE_URL + '/finance/withdraw');
  await owner.fill('input[name="amount"]', '200');
  await owner.fill('input[name="note"]', 'личные нужды владельца');
  await Promise.all([owner.waitForURL(/\/finance$/, { timeout: 10000 }), owner.click('button[type=submit]')]);
  till = money(await owner.locator('[data-testid="company-cash-balance"]').textContent());
  record('withdraw 200 with reason → till 1300.00', eq(till, 1300), till);
  await owner.goto(BASE_URL + '/finance/withdraw');
  const wCsrf = await owner.locator('input[name="_csrf_token"]').inputValue();
  await owner.request.post(BASE_URL + '/finance/withdraw', { form: { _csrf_token: wCsrf, idempotency_key: 'noreason-' + Date.now() + 'abcd', amount: '10', note: '' } });
  db = JSON.parse(seed('db', String(ownerTg)));
  record('withdrawal without a reason rejected server-side', db.movements === 2 && eq(db.balance, 1300), JSON.stringify(db));
  const badAmt = await owner.request.post(BASE_URL + '/finance/deposit', { form: { _csrf_token: wCsrf, idempotency_key: 'neg-' + Date.now() + 'abcd', amount: '-50', note: 'x' } });
  db = JSON.parse(seed('db', String(ownerTg)));
  record('negative / zero deposit rejected', db.movements === 2, badAmt.status());
  const noCsrf = await owner.request.post(BASE_URL + '/finance/deposit', { form: { idempotency_key: 'nocsrf-' + Date.now() + 'abcd', amount: '50', note: 'x' } });
  db = JSON.parse(seed('db', String(ownerTg)));
  record('POST without CSRF token cannot move money', db.movements === 2 && eq(db.balance, 1300), noCsrf.status());

  // ---------------- 10.2 expenses ----------------
  await owner.goto(BASE_URL + '/expenses');
  record('K07 expenses list opens, empty', (await owner.locator('[data-testid="expense-list"]').count()) === 0);
  await owner.goto(BASE_URL + '/expenses/create');
  await owner.selectOption('select[name="category"]', 'Транспорт');
  await owner.fill('input[name="amount"]', '200');
  await owner.fill('input[name="note"]', 'бензин');
  await Promise.all([owner.waitForURL(/\/expenses\/\d+$/, { timeout: 10000 }), owner.locator('button[type=submit]').dblclick()]);
  const expUrl = owner.url();
  const expId = expUrl.split('/').pop();
  const expStatus = (await owner.locator('[data-testid="expense-status"]').textContent()).trim();
  record('K08 expense document EXP-… «Проведён», 200.00, Транспорт', /Проведён/.test(expStatus) && /200/.test(await owner.locator('[data-testid="expense-details"]').textContent()) && /Транспорт/.test(await owner.locator('[data-testid="expense-details"]').textContent()), expStatus);
  await shot(owner, 'expense-doc');
  db = JSON.parse(seed('db', String(ownerTg)));
  record('DB: ONE expense (double-click), till 1100.00, expenses_net 200.00', db.expense_rows === 1 && eq(db.expenses_net, 200) && eq(db.balance, 1100), JSON.stringify(db));
  till = await tillUi(owner);
  record('UI till equals DB ledger (1100.00)', eq(till, 1100), till);

  await owner.goto(BASE_URL + '/expenses/create');
  await owner.fill('input[name="amount"]', '5000');
  await Promise.all([owner.waitForURL(/\/expenses\/create$/, { timeout: 10000 }), owner.click('button[type=submit]')]);
  const eErr = await owner.locator('[data-testid="expense-error"]').textContent().catch(() => '');
  db = JSON.parse(seed('db', String(ownerTg)));
  record('expense above till refused; nothing written', /Недостаточно/.test(eErr || '') && db.expense_rows === 1 && eq(db.balance, 1100), eErr);

  owner.once('dialog', (d) => d.accept());
  await owner.goto(expUrl);
  await Promise.all([owner.waitForLoadState('load'), owner.locator('[data-testid="reverse-expense"]').click()]);
  await owner.waitForURL(/\/expenses\/\d+$/);
  const st2 = (await owner.locator('[data-testid="expense-status"]').textContent()).trim();
  db = JSON.parse(seed('db', String(ownerTg)));
  record('storno: status «Сторнирован», cash returns to 1300.00, net expenses 0.00 (2 rows, no delete)', /Сторнирован/.test(st2) && eq(db.balance, 1300) && eq(db.expenses_net, 0) && db.expense_rows === 2, `${st2} ${JSON.stringify(db)}`);
  const revBtn = await owner.locator('[data-testid="reverse-expense"]').count();
  record('storno button gone for a reversed expense', revBtn === 0, revBtn);
  const csrfE = await owner.locator('meta[name="csrf-token"]').getAttribute('content');
  await owner.request.post(`${BASE_URL}/expenses/${expId}/reverse`, { form: { _csrf_token: csrfE } });
  db = JSON.parse(seed('db', String(ownerTg)));
  record('second storno attempt (direct POST) writes nothing', db.expense_rows === 2 && eq(db.balance, 1300), JSON.stringify(db));

  // A second real expense stays for the list / filter checks.
  await owner.goto(BASE_URL + '/expenses/create');
  await owner.selectOption('select[name="category"]', 'Связь');
  await owner.fill('input[name="amount"]', '50');
  await Promise.all([owner.waitForURL(/\/expenses\/\d+$/, { timeout: 10000 }), owner.click('button[type=submit]')]);
  await owner.goto(BASE_URL + '/expenses?category=' + encodeURIComponent('Связь'));
  const filtered = await owner.locator('[data-testid="expense-list"] .list-item').count();
  const fTotal = money(await owner.locator('[data-testid="expense-total"]').textContent());
  record('category filter «Связь»: 1 row, total 50.00', filtered === 1 && eq(fTotal, 50), `${filtered}/${fTotal}`);
  await owner.goto(BASE_URL + '/expenses');
  const allTotal = money(await owner.locator('[data-testid="expense-total"]').textContent());
  record('unfiltered total is NET of the reversal (50.00)', eq(allTotal, 50), allTotal);
  await shot(owner, 'expense-list');

  // ---------------- link to sales ----------------
  await owner.goto(BASE_URL + '/products/create');
  await owner.fill('input[name="name"]', 'Финансовый товар');
  await owner.locator('input[name="sale_price"]').fill('500');
  await owner.locator('input[name="stock_quantity"]').first().fill('100');
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/products/, { timeout: 10000 })]);
  await owner.goto(BASE_URL + '/clients/create');
  await owner.fill('input[name="name"]', 'Клиент Финансов');
  await owner.locator('input[name="phone"]').fill('0900000602');
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/clients/, { timeout: 10000 })]);
  const ids = await owner.evaluate(async () => {
    const c = await (await fetch('/api/clients/search?q=' + encodeURIComponent('Клиент Финансов'), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json().catch(() => []);
    const p = await (await fetch('/api/products/search?q=' + encodeURIComponent('Финансовый товар'), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json().catch(() => []);
    return { client: (Array.isArray(c) ? c : (c.data || []))[0]?.id, product: (Array.isArray(p) ? p : (p.data || []))[0]?.id };
  });
  record('fixtures: client and product resolved', !!ids.client && !!ids.product, JSON.stringify(ids));
  const tok = await csrfToken(owner);
  const mkInvoice = (qty, paid, tag) => postJson(owner, tok, '/api/invoices', {
    client_id: Number(ids.client),
    items: [{ product_id: Number(ids.product), quantity: qty, unit_price: 500, discount: 0 }],
    discount: 0, paid_amount: paid, payment_method: 'cash',
    status: paid >= qty * 500 ? 'paid' : (paid > 0 ? 'partial' : 'unpaid'),
    invoice_date: new Date().toISOString().slice(0, 10), idempotency_key: 'p10-' + tag + '-' + Date.now(),
  });

  const invA = await mkInvoice(3, 0, 'A'); // 1500 unpaid
  const invAId = Number(invA.body.id || 0);
  record('unpaid invoice 3×500 created; till untouched (1250.00)', invAId > 0 && eq(await tillUi(owner), 1250), invAId);

  await owner.goto(`${BASE_URL}/debts/${ids.client}`);
  await owner.evaluate((id) => {
    document.querySelectorAll('form[action="/debts/pay"]').forEach((f) => {
      const inp = f.querySelector('input[name="invoice_id"]');
      if (inp && Number(inp.value) === Number(id)) f.setAttribute('data-e2e-target', '1');
    });
  }, invAId);
  await owner.fill('form[data-e2e-target] input[name="amount"]', '1000');
  await Promise.all([owner.waitForNavigation({ timeout: 10000 }).catch(() => {}), owner.click('form[data-e2e-target] button[type="submit"]')]);
  till = await tillUi(owner);
  db = JSON.parse(seed('db', String(ownerTg)));
  record('office cash payment 1000 via /debts/pay → till 2250.00 (DB agrees)', eq(till, 2250) && eq(db.balance, 2250) && db.payment_in_rows === 1, `${till} ${JSON.stringify(db)}`);

  const invAfter = await owner.evaluate(async (id) => (await (await fetch('/api/invoices/' + id, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json()), invAId);
  const payId = ((invAfter.payments || []).find((p) => Number(p.amount) === 1000) || {}).id;
  const rev = await postJson(owner, tok, `/api/payments/${payId}/reverse`, { reason: 'ошибочный ввод' });
  db = JSON.parse(seed('db', String(ownerTg)));
  record('reversal of that cash payment takes the cash back out → 1250.00', rev.status < 300 && eq(db.balance, 1250), `${rev.status} ${JSON.stringify(db)}`);

  // ---------------- link to returns (R-075 lifted) ----------------
  const confirmerTg = ownerTg + 1;
  const confirmerId = Number(seed('role', String(ownerTg), String(confirmerTg), 'admin'));
  const invP = await mkInvoice(2, 1000, 'P'); // paid 1000 cash at sale → till 2250
  const invPId = Number(invP.body.id || 0);
  till = await tillUi(owner);
  record('paid-in-cash invoice 2×500 → till 2250.00', invPId > 0 && eq(till, 2250), `${invPId} ${till}`);
  // Leave only 100 in the till.
  await owner.goto(BASE_URL + '/finance/withdraw');
  await owner.fill('input[name="amount"]', '2150');
  await owner.fill('input[name="note"]', 'изъятие перед проверкой возврата');
  await Promise.all([owner.waitForURL(/\/finance$/, { timeout: 10000 }), owner.click('button[type=submit]')]);
  till = money(await owner.locator('[data-testid="company-cash-balance"]').textContent());
  record('till drawn down to 100.00', eq(till, 100), till);

  const itemId = (await owner.evaluate(async (id) => (await (await fetch('/api/invoices/' + id, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json()), invPId)).items[0].id;
  const refundBody = (key) => ({
    source_invoice_id: invPId,
    items: [{ source_invoice_item_id: Number(itemId), quantity: 1, condition: 'intact' }],
    overflow_strategy: 'cash_refund', refund_confirmed_by: confirmerId,
    refund_reason: 'клиент просит наличные', refund_method: 'cash', idempotency_key: key,
  });
  const r1 = await postJson(owner, tok, '/api/returns', refundBody('p10-ret-a-' + Date.now()));
  db = JSON.parse(seed('db', String(ownerTg)));
  record('cash refund 500 with only 100 in till → 422 KASSA_INSUFFICIENT, till still 100.00', r1.status === 422 && r1.body.error === 'KASSA_INSUFFICIENT' && eq(db.balance, 100), `${r1.status} ${r1.body.error} ${db.balance}`);
  const invChk = await owner.evaluate(async (id) => (await (await fetch('/api/invoices/' + id, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json()), invPId);
  record('failed refund rolled back fully: invoice untouched (paid 1000, debt 0)', eq(invChk.invoice.paid_amount, 1000) && eq(invChk.invoice.debt_amount, 0), `${invChk.invoice.paid_amount}/${invChk.invoice.debt_amount}`);

  await owner.goto(BASE_URL + '/finance/deposit');
  await owner.fill('input[name="amount"]', '900');
  await Promise.all([owner.waitForURL(/\/finance$/, { timeout: 10000 }), owner.click('button[type=submit]')]);
  const retKey = 'p10-ret-b-' + Date.now();
  const r2 = await postJson(owner, tok, '/api/returns', refundBody(retKey));
  const r2b = await postJson(owner, tok, '/api/returns', refundBody(retKey));
  db = JSON.parse(seed('db', String(ownerTg)));
  record('after topping up to 1000: cash refund 500 succeeds (201) and replay is a duplicate (200)', r2.status === 201 && r2b.status === 200, `${r2.status}/${r2b.status}`);
  record('DB: till 500.00 — refund debited EXACTLY once', eq(db.balance, 500) && db.bad_rows === 0, JSON.stringify(db));
  await owner.goto(BASE_URL + '/finance/ledger');
  const roles = await owner.locator('[data-testid="ledger-list"] [data-role="return_refund"]').count();
  record('ledger shows the «Возврат денег клиенту» row', roles === 1, roles);
  await shot(owner, 'ledger-after-refund');

  // ---------------- supplier payments ----------------
  const supplierId = seed('supplier', String(ownerTg), '1000');
  await owner.goto(`${BASE_URL}/suppliers/${supplierId}`);
  const payable0 = money(await owner.locator('.stat-banner-value').textContent());
  record('supplier shows К оплате 1000.00 (confirmed credit purchase)', eq(payable0, 1000), payable0);
  await owner.fill('form[data-testid="supplier-pay-form"] input[name="amount"]', '400');
  await Promise.all([
    owner.waitForResponse((r) => /\/suppliers\/\d+\/pay$/.test(r.url()) && r.request().method() === 'POST'),
    owner.locator('form[data-testid="supplier-pay-form"] button[type=submit]').dblclick(),
  ]);
  await owner.waitForLoadState('load');
  const payable1 = money(await owner.locator('.stat-banner-value').textContent());
  db = JSON.parse(seed('db', String(ownerTg)));
  record('pay 400 (double-click): К оплате 600.00, till 100.00, ONE payment row', eq(payable1, 600) && eq(db.balance, 100) && db.supplier_rows === 1 && eq(db.supplier_paid, 400), `${payable1} ${JSON.stringify(db)}`);
  await shot(owner, 'supplier-paid');

  await owner.fill('form[data-testid="supplier-pay-form"] input[name="amount"]', '700');
  await Promise.all([owner.waitForResponse((r) => /\/suppliers\/\d+\/pay$/.test(r.url())), owner.click('form[data-testid="supplier-pay-form"] button[type=submit]')]);
  await owner.waitForLoadState('load');
  const ovErr = await owner.locator('[data-testid="supplier-pay-error"]').textContent().catch(() => '');
  record('paying more than the debt is refused', /больше долга/.test(ovErr || ''), ovErr);
  await owner.fill('form[data-testid="supplier-pay-form"] input[name="amount"]', '600');
  await Promise.all([owner.waitForResponse((r) => /\/suppliers\/\d+\/pay$/.test(r.url())), owner.click('form[data-testid="supplier-pay-form"] button[type=submit]')]);
  await owner.waitForLoadState('load');
  const tillErr = await owner.locator('[data-testid="supplier-pay-error"]').textContent().catch(() => '');
  db = JSON.parse(seed('db', String(ownerTg)));
  record('paying more than the till holds is refused; nothing written', /Недостаточно/.test(tillErr || '') && db.supplier_rows === 1 && eq(db.balance, 100), `${tillErr} ${JSON.stringify(db)}`);

  owner.once('dialog', (d) => d.accept());
  await Promise.all([
    owner.waitForResponse((r) => /\/payments\/\d+\/reverse$/.test(r.url())),
    owner.locator('[data-testid="reverse-supplier-payment"]').first().click(),
  ]);
  await owner.waitForLoadState('load');
  const payable2 = money(await owner.locator('.stat-banner-value').textContent());
  db = JSON.parse(seed('db', String(ownerTg)));
  record('storno of the supplier payment: К оплате back to 1000.00, till 500.00', eq(payable2, 1000) && eq(db.balance, 500) && eq(db.supplier_paid, 0) && db.supplier_rows === 2, `${payable2} ${JSON.stringify(db)}`);

  // Supplier list uses the same net figure.
  await owner.goto(`${BASE_URL}/suppliers`);
  const listText = await owner.locator('body').innerText();
  record('suppliers list shows the same net payable (1 000.00)', /1[\s\u00a0]?000[.,]00/.test(listText), 'matched');

  // ---------------- RBAC + tenant isolation ----------------
  const accTg = ownerTg + 10;
  seed('role', String(ownerTg), String(accTg), 'accountant');
  const cashTg = ownerTg + 11;
  seed('role', String(ownerTg), String(cashTg), 'cashier');
  const mgrTg = ownerTg + 12;
  seed('role', String(ownerTg), String(mgrTg), 'manager');

  const accCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const acc = await accCtx.newPage();
  await login(acc, accTg);
  await acc.goto(BASE_URL + '/finance');
  const accSees = (await acc.locator('[data-testid="company-cash-balance"]').count()) === 1;
  const accNoManage = (await acc.locator('[data-testid="action-deposit"], [data-testid="action-withdraw"]').count()) === 0;
  record('accountant: sees cash balance, has NO deposit/withdraw actions', accSees && accNoManage, `${accSees}/${accNoManage}`);
  await acc.goto(BASE_URL + '/finance/deposit');
  record('accountant: /finance/deposit denied', /\/dashboard/.test(acc.url()), acc.url());
  await acc.goto(BASE_URL + '/expenses');
  const accList = (await acc.locator('[data-testid="new-expense"]').count()) === 0;
  record('accountant: expenses readable but no «Новый расход» button', /\/expenses$/.test(acc.url()) && accList, acc.url());
  await acc.goto(BASE_URL + '/expenses/create');
  record('accountant: /expenses/create denied', /\/dashboard/.test(acc.url()), acc.url());
  await acc.goto(`${BASE_URL}/suppliers/${supplierId}`);
  record('accountant: supplier pages stay closed (no suppliers.view)', /\/dashboard/.test(acc.url()), acc.url());
  await acc.goto(BASE_URL + '/finance');
  const accCsrf = await acc.locator('meta[name="csrf-token"]').getAttribute('content');
  const before = JSON.parse(seed('db', String(ownerTg)));
  await acc.request.post(BASE_URL + '/finance/withdraw', { form: { _csrf_token: accCsrf, idempotency_key: 'acc-w-' + Date.now() + 'abcd', amount: '10', note: 'x' } });
  await acc.request.post(`${BASE_URL}/suppliers/${supplierId}/pay`, { form: { _csrf_token: accCsrf, idempotency_key: 'acc-s-' + Date.now() + 'abcd', amount: '10' } });
  const after = JSON.parse(seed('db', String(ownerTg)));
  record('accountant: forged POSTs (withdraw, supplier pay) move no money', before.movements === after.movements && eq(before.balance, after.balance), `${before.movements}->${after.movements}`);

  for (const [label, tg] of [['cashier', cashTg], ['manager', mgrTg]]) {
    const c = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const p = await c.newPage();
    await login(p, tg);
    await p.goto(BASE_URL + '/finance');
    const a = /\/dashboard/.test(p.url());
    await p.goto(BASE_URL + '/expenses');
    const b = /\/dashboard/.test(p.url());
    record(`${label}: /finance and /expenses denied by default`, a && b, `${a}/${b}`);
    if (label === 'manager') {
      await p.goto(`${BASE_URL}/suppliers/${supplierId}`);
      const seesPage = /\/suppliers\/\d+$/.test(p.url());
      record('manager: sees supplier page (suppliers.view) but has NO pay form / no payment history actions', seesPage && (await p.locator('form[data-testid="supplier-pay-form"]').count()) === 0, p.url());
    }
    await c.close();
  }

  // Second tenant.
  const otherTg = ownerTg + 500;
  const otherCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const other = await otherCtx.newPage();
  await login(other, otherTg);
  await other.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(other.url())) {
    await other.fill('input[name="name"]', 'Other Fin Co');
    await other.fill('input[name="owner_name"]', 'Other Owner');
    await other.fill('input[name="phone"]', '0900000603');
    await Promise.all([other.click('#onboardingSubmit'), other.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 })]);
  }
  const otherTill = await tillUi(other);
  record('tenant B sees its own empty till (0.00), not tenant A\'s', eq(otherTill, 0), otherTill);
  const r404 = await other.goto(`${BASE_URL}/expenses/${expId}`);
  record('tenant B cannot open tenant A\'s expense (404)', r404.status() === 404, r404.status());
  const r404s = await other.goto(`${BASE_URL}/suppliers/${supplierId}`);
  record('tenant B cannot open tenant A\'s supplier (404)', r404s.status() === 404, r404s.status());
  await other.goto(BASE_URL + '/finance');
  const otherCsrf = await other.locator('meta[name="csrf-token"]').getAttribute('content');
  const beforeA = JSON.parse(seed('db', String(ownerTg)));
  await other.request.post(`${BASE_URL}/suppliers/${supplierId}/pay`, { form: { _csrf_token: otherCsrf, idempotency_key: 'x-s-' + Date.now() + 'abcd', amount: '10' } });
  await other.request.post(`${BASE_URL}/expenses/${expId}/reverse`, { form: { _csrf_token: otherCsrf } });
  const afterA = JSON.parse(seed('db', String(ownerTg)));
  record('tenant B forged POSTs against tenant A change nothing', beforeA.movements === afterA.movements && beforeA.expense_rows === afterA.expense_rows && beforeA.supplier_rows === afterA.supplier_rows, `${beforeA.movements}->${afterA.movements}`);

  // ---------------- final reconciliation ----------------
  const fin = JSON.parse(seed('db', String(ownerTg)));
  const uiFinal = await tillUi(owner);
  record('FINAL: UI till == DB ledger; zero malformed movement rows', eq(uiFinal, fin.balance) && fin.bad_rows === 0, `${uiFinal} vs ${fin.balance}`);
  // Hand-computed ledger: +1500 −200 −200 +200 −50 +1000 −1000 +1000 −2150 +900 −500 −400 +400
  const hand = [1500, -200, -200, 200, -50, 1000, -1000, 1000, -2150, 900, -500, -400, 400].reduce((x, y) => x + y, 0);
  record('FINAL: DB balance equals the independently hand-computed ledger (500.00)', eq(fin.balance, hand) && eq(hand, 500), `ledger=${fin.balance} hand=${hand}`);

  // ---------------- viewports ----------------
  const pages = ['/finance', '/finance/ledger', '/finance/deposit', '/expenses', '/expenses/create', '/expenses/' + expId, '/suppliers/' + supplierId];
  for (const w of [320, 375, 390, 430, 1366]) {
    const vctx = await browser.newContext({ viewport: { width: w, height: w >= 1000 ? 900 : 844 } });
    const vp = await vctx.newPage();
    await login(vp, ownerTg);
    const bad = [];
    for (const u of pages) {
      await vp.goto(BASE_URL + u);
      const o = await vp.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      if (o > 1) bad.push(`${u}:+${o}`);
    }
    record(`viewport ${w}px: zero horizontal overflow on ${pages.length} finance pages`, bad.length === 0, bad.join(', '));
    if (w === 390 || w === 1366) {
      await vp.goto(BASE_URL + '/finance'); await shot(vp, `finance-${w}`);
      await vp.goto(BASE_URL + '/expenses'); await shot(vp, `expenses-${w}`);
    }
    await vctx.close();
  }

  record('no browser console errors across the run', consoleErrors.length === 0, consoleErrors.slice(0, 3).join(' | '));
  record('no unexpected 404 responses (excluding the intentional cross-tenant ones)', net404.filter((u) => !/expenses\/\d+|suppliers\/\d+/.test(u)).length === 0, net404.slice(0, 3).join(' | '));

  await browser.close();
  fs.writeFileSync(path.join(repDir, 'phase10_1_2_finance_verify.json'), JSON.stringify({ at: new Date().toISOString(), total: n, failed, results }, null, 2));
  console.log(`\nTOTAL ${n}  FAILED ${failed}`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e); process.exit(3); });
