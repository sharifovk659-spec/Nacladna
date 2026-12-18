#!/usr/bin/env node
/**
 * PHASE 08.4 — WAC costing & gross profit real-browser E2E.
 *
 * Scratch only. Follows the owner's exact scenario:
 *   Purchase 100x50 + 100x70 = 12000 TJS -> WAC = 60 TJS.
 *   Sale 10x100: revenue 1000, COGS 600, gross profit 400.
 *   Return 3 intact: revenue after return 700, COGS 420, gross profit 280.
 * Plus: idempotent re-confirm, unknown-cost product excluded (not cost=0),
 * RBAC (manager has no reports.profit.view), persistence after reopen.
 */

const { chromium } = require('playwright-core');
const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const HEADLESS = String(process.env.HEADLESS || 'true') !== 'false';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) {
  console.error('REFUSING: BASE_URL must be local.'); process.exit(2);
}

const outDir = path.join(__dirname, 'screenshots', 'phase08_4');
const reportDir = path.join(__dirname, 'reports');
fs.mkdirSync(outDir, { recursive: true });
fs.mkdirSync(reportDir, { recursive: true });

const report = { base_url: BASE_URL, started_at: new Date().toISOString(), steps: [] };
let stepCounter = 0;
function record(name, ok, detail) {
  stepCounter += 1;
  report.steps.push({ step: stepCounter, name, ok, detail: detail ?? null });
  console.log(`${ok ? 'PASS' : 'FAIL'} #${stepCounter} ${name}` + (detail ? ' :: ' + String(detail).slice(0, 220) : ''));
}
async function shot(page, label) {
  await page.screenshot({ path: path.join(outDir, `wac-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}

async function mockLogin(context, tgOverride) {
  const page = await context.newPage();
  const tg = tgOverride || String(100000001 + Math.floor(Math.random() * 400000000));
  await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: tg } });
  return { page, tg };
}
async function onboard(page, companyName) {
  await page.goto(BASE_URL + '/dashboard');
  await page.waitForTimeout(300);
  if (page.url().includes('/onboarding')) {
    await page.fill('input[name="name"]', companyName);
    await page.fill('input[name="owner_name"]', 'Owner Test');
    await page.fill('input[name="phone"]', '0' + String(900000000 + Math.floor(Math.random() * 90000000)));
    await page.click('button[type="submit"]');
    await page.waitForTimeout(500);
  }
}
async function csrfToken(page) {
  return page.evaluate(async () => {
    const html = await (await fetch('/invoices/create')).text();
    const m = html.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/);
    return m ? m[1] : null;
  });
}
async function apiGet(page, url) {
  return page.evaluate(async (u) => {
    const r = await fetch(u, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, url);
}
async function apiPost(page, url, token, body) {
  return page.evaluate(async ({ u, t, b }) => {
    const r = await fetch(u, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(b),
    });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, { u: url, t: token, b: body });
}
async function productWac(page, pid, nm) {
  const r = await apiGet(page, '/api/products/search?q=' + encodeURIComponent(nm));
  const hit = Array.isArray(r.body) ? r.body.find((p) => Number(p.id) === Number(pid)) : null;
  return hit ? (hit.purchase_price === null || hit.purchase_price === undefined ? null : Number(hit.purchase_price)) : null;
}
(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox', '--disable-gpu'] });
  let context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  let { page } = await mockLogin(context);
  page.on('dialog', (d) => d.accept());
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) console.log('404:', r.url()); });

  let supplierId = 0;
  let productId = 0, productName = '';
  let unknownProductId = 0, unknownProductName = '';
  let clientId = 0, clientName = '';
  let saleId = 0;
  const companyName = 'WacCo ' + Date.now();

  try {
    await onboard(page, companyName);

    // ---- supplier + product (no initial cost, no initial stock) ----
    await page.goto(BASE_URL + '/suppliers/create');
    await page.fill('input[name="name"]', 'ВАС Снаб ' + Date.now().toString(36));
    await Promise.all([
      page.waitForURL(/\/suppliers$/, { timeout: 10000 }).catch(() => {}),
      page.click('button[type="submit"]'),
    ]);
    const supLink = await page.$('a.list-item');
    supplierId = Number((await supLink.getAttribute('href')).split('/').pop());

    await page.goto(BASE_URL + '/products/create');
    productName = 'Товар-WAC-' + Date.now().toString(36);
    await page.fill('input[name="name"]', productName);
    await page.fill('input[name="sale_price"]', '100');
    await Promise.all([
      page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}),
      page.click('button[type="submit"]'),
    ]);
    {
      const s = await apiGet(page, '/api/products/search?q=' + encodeURIComponent(productName));
      const hit = Array.isArray(s.body) ? s.body.find((p) => p.name === productName) : null;
      productId = hit ? Number(hit.id) : 0;
    }
    record('supplier + product (no initial cost) created', supplierId > 0 && productId > 0, `supplier=${supplierId} product=${productId}`);

    const wacInitial = await productWac(page, productId, productName);
    record('new product starts with unknown cost (purchase_price NULL)', wacInitial === null, `wac=${wacInitial}`);

    // ---- Purchase #1: 100 x 50 -> WAC = 50 (first known receipt) ----
    async function purchase(qty, cost) {
      await page.goto(BASE_URL + '/purchases/create');
      await page.fill('#supplierSearch', 'ВАС Снаб');
      const supResult = page.locator('.supplier-result').first();
      await supResult.waitFor({ state: 'visible', timeout: 10000 });
      await supResult.click();
      await page.click('button:has-text("Добавить товар")');
      await page.fill('#productSearch', productName);
      const prodResult = page.locator('.product-result').first();
      await prodResult.waitFor({ state: 'visible', timeout: 10000 });
      await prodResult.click();
      await page.evaluate(({ qty, cost }) => {
        const id = Object.keys(cart)[0];
        updateQty(Number(id), String(qty));
        updateCost(Number(id), String(cost));
      }, { qty, cost });
      await Promise.all([
        page.waitForURL(/\/purchases\/\d+$/, { timeout: 10000 }),
        page.click('#submitBtn'),
      ]);
      const pid = Number(page.url().split('/').pop());
      await Promise.all([
        page.waitForNavigation({ timeout: 10000 }),
        page.click('#confirmBtn'),
      ]);
      return pid;
    }

    const purchase1Id = await purchase(100, 50);
    const wac1 = await productWac(page, productId, productName);
    record('Purchase 1: 100x50 -> WAC = 50.00', wac1 === 50, `wac=${wac1}`);

    await purchase(100, 70);
    const wac2 = await productWac(page, productId, productName);
    record('Purchase 2: +100x70 -> WAC = 60.00 (BUSINESS-LOGIC.md formula)', wac2 === 60, `wac=${wac2}`);

    // ---- Sale 10 x 100 (sale price), cost snapshot should freeze at WAC=60 ----
    await page.goto(BASE_URL + '/clients/create');
    clientName = 'Клиент-WAC-' + Date.now().toString(36);
    await page.fill('input[name="name"]', clientName);
    await Promise.all([
      page.waitForURL(/\/clients/, { timeout: 10000 }).catch(() => {}),
      page.click('button[type="submit"]'),
    ]);

    async function sellViaWizard(prodName, qty) {
      await page.goto(BASE_URL + '/invoices/create');
      await page.fill('#clientSearch', clientName);
      const clientRow = page.locator('#clientResults .client-result').filter({ hasText: clientName }).first();
      await clientRow.waitFor({ state: 'visible', timeout: 10000 });
      await clientRow.click();
      await page.click('#step1 .wiz-next');
      await page.waitForSelector('#step2', { state: 'visible' });
      await page.click('#toggleProductSearch');
      await page.fill('#productSearch', prodName);
      const prodRow = page.locator('#productResults .product-result').filter({ hasText: prodName }).first();
      await prodRow.waitFor({ state: 'visible', timeout: 10000 });
      await prodRow.click();
      await page.locator('#cartItems .cart-item, #cartItems .qty-input').first().waitFor({ state: 'visible', timeout: 5000 });
      const plusBtn = page.locator('#cartItems .qty-btn[aria-label="plus"]').first();
      for (let i = 1; i < qty; i++) await plusBtn.click();
      await page.waitForTimeout(100);
      await page.click('#step2 .actions-row .btn-primary');
      await page.waitForSelector('#step3', { state: 'visible' });
      const respPromise = page.waitForResponse((r) => r.url().endsWith('/api/invoices') && r.request().method() === 'POST', { timeout: 15000 });
      await page.click('#submitBtn');
      const resp = await respPromise;
      const body = await resp.json().catch(() => ({}));
      return Number(body.id || 0);
    }

    saleId = await sellViaWizard(productName, 10);
    record('Sale 10 units created', saleId > 0, `id=${saleId}`);

    const invData = await apiGet(page, '/api/invoices/' + saleId);
    const soldItem = (invData.body.items || [])[0];
    record('invoice_items.cost_price frozen at WAC=60.00 at sale time', soldItem && Number(soldItem.cost_price) === 60, JSON.stringify(soldItem));

    // ---- Profit report: net_sales=1000, net_cogs=600, gross_profit=400 ----
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dushanbe' }).format(new Date()); // app timezone, not UTC
    async function fetchProfit() {
      const r = await apiGet(page, `/api/reports/summary?date_from=${today}&date_to=${today}`);
      return r.body.profit;
    }
    let profit = await fetchProfit();
    record('Profit after sale: net_sales=1000.00', profit && Number(profit.net_sales) === 1000, JSON.stringify(profit));
    record('Profit after sale: net_cogs=600.00', profit && Number(profit.net_cogs) === 600, JSON.stringify(profit));
    record('Profit after sale: gross_profit=400.00', profit && Number(profit.gross_profit) === 400, JSON.stringify(profit));

    await page.goto(BASE_URL + '/reports');
    await page.waitForTimeout(200);
    const pageText1 = await page.textContent('body');
    record('UI /reports shows "Отчёт по прибыли" card', pageText1.includes('Отчёт по прибыли'), '');
    await shot(page, 'reports-after-sale');

    // ---- Return 3 intact -> revenue 700, cogs 420, gross profit 280 ----
    const token = await csrfToken(page);
    const ret = await apiPost(page, '/api/returns', token, {
      source_invoice_id: saleId,
      items: [{ source_invoice_item_id: soldItem.id, quantity: 3, condition: 'intact' }],
      idempotency_key: 'wac84-return-' + Date.now(),
    });
    record('Return of 3 intact accepted', ret.status === 201 || ret.status === 200, `status=${ret.status}`);

    profit = await fetchProfit();
    record('Profit after return: net_sales=700.00', profit && Number(profit.net_sales) === 700, JSON.stringify(profit));
    record('Profit after return: net_cogs=420.00', profit && Number(profit.net_cogs) === 420, JSON.stringify(profit));
    record('Profit after return: gross_profit=280.00', profit && Number(profit.gross_profit) === 280, JSON.stringify(profit));

    await page.goto(BASE_URL + '/reports');
    await page.waitForTimeout(200);
    const pageText2 = await page.textContent('body');
    record('UI /reports reflects post-return profit (280.00)', pageText2.includes('280.00') || pageText2.includes('280,00'), '');
    await shot(page, 'reports-after-return');

    // ---- Idempotent re-confirm: WAC must not double-apply ----
    {
      const wacBefore = await productWac(page, productId, productName);
      await page.goto(BASE_URL + '/purchases/' + purchase1Id);
      const tok = await csrfToken(page);
      const reconfirm = await apiPost(page, '/api/purchases/' + purchase1Id + '/confirm', tok, {});
      const wacAfter = await productWac(page, productId, productName);
      record('Re-confirm an already-confirmed purchase: WAC unchanged', wacBefore === wacAfter && reconfirm.status === 200 && reconfirm.body.duplicate === true, `before=${wacBefore} after=${wacAfter} status=${reconfirm.status} body=${JSON.stringify(reconfirm.body)}`);
    }

    // ---- Unknown-cost product: sold without ever being purchased (no WAC) ----
    {
      await page.goto(BASE_URL + '/products/create');
      unknownProductName = 'Без-себестоимости-' + Date.now().toString(36);
      await page.fill('input[name="name"]', unknownProductName);
      await page.fill('input[name="sale_price"]', '200');
      await page.fill('input[name="stock_quantity"]', '50');
      await Promise.all([
        page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}),
        page.click('button[type="submit"]'),
      ]);
      const s = await apiGet(page, '/api/products/search?q=' + encodeURIComponent(unknownProductName));
      const hit = Array.isArray(s.body) ? s.body.find((p) => p.name === unknownProductName) : null;
      unknownProductId = hit ? Number(hit.id) : 0;

      const unknownSaleId = await sellViaWizard(unknownProductName, 2);
      record('Sale of unknown-cost product created', unknownSaleId > 0, `id=${unknownSaleId}`);

      const invData2 = await apiGet(page, '/api/invoices/' + unknownSaleId);
      const item2 = (invData2.body.items || [])[0];
      record('cost_price stays NULL for a never-purchased product (not 0)', item2 && (item2.cost_price === null || item2.cost_price === undefined), JSON.stringify(item2));

      const profitAfterUnknown = await fetchProfit();
      record('Unknown-cost sale excluded from profit totals (gross_profit still 280.00)', Number(profitAfterUnknown.gross_profit) === 280, JSON.stringify(profitAfterUnknown));
      record('Unknown-cost sale flagged via has_unknown_cost + excluded_sales', profitAfterUnknown.has_unknown_cost === true && Number(profitAfterUnknown.excluded_sales) === 400, JSON.stringify(profitAfterUnknown));

      await page.goto(BASE_URL + '/reports');
      await page.waitForTimeout(200);
      const pageText3 = await page.textContent('body');
      record('UI shows the unknown-cost warning banner', pageText3.includes('себестоимость неизвестна'), '');
      await shot(page, 'reports-unknown-cost-banner');
    }

    // ---- RBAC: manager has no reports.profit.view ----
    {
      const tg = execSync(`php tools/browser/_seed_manager_employee.php "${companyName}"`, { cwd: path.join(__dirname, '..', '..') }).toString().trim();
      const ctx2 = await browser.newContext({ viewport: { width: 1366, height: 900 } });
      const mgr = await mockLogin(ctx2, tg);
      mgr.page.on('dialog', (d) => d.accept());
      await mgr.page.goto(BASE_URL + '/reports');
      const mgrBody = await apiGet(mgr.page, `/api/reports/summary?date_from=${today}&date_to=${today}`);
      record('RBAC: manager API response has no "profit" key', !('profit' in mgrBody.body), JSON.stringify(Object.keys(mgrBody.body)));
      const mgrText = await mgr.page.textContent('body');
      record('RBAC: manager /reports page has no "Отчёт по прибыли" section', !mgrText.includes('Отчёт по прибыли'), '');
      await ctx2.close();
    }

    // ---- 320px mobile check ----
    {
      await page.setViewportSize({ width: 320, height: 800 });
      await page.goto(BASE_URL + '/reports');
      await page.waitForTimeout(200);
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 2);
      record('320px /reports with profit card: no horizontal overflow', !overflow, '');
      await shot(page, '320-reports-profit');
      await page.setViewportSize({ width: 1366, height: 900 });
    }

    // ---- persistence after browser close+reopen ----
    {
      const statePath = path.join(outDir, 'session-state.json');
      await context.storageState({ path: statePath });
      await context.close();
      context = await browser.newContext({ viewport: { width: 1366, height: 900 }, storageState: statePath });
      page = await context.newPage();
      await page.goto(BASE_URL + '/reports');
      const finalProfit = await fetchProfit();
      record('Persistence after reopen: gross_profit still 280.00', Number(finalProfit.gross_profit) === 280, JSON.stringify(finalProfit));
      const finalWac = await productWac(page, productId, productName);
      record('Persistence after reopen: WAC still 60.00', finalWac === 60, `wac=${finalWac}`);
      fs.unlinkSync(statePath);
    }

    fs.writeFileSync(path.join(reportDir, 'phase08_4_wac_verify.json'), JSON.stringify(report, null, 2));
  } catch (e) {
    record('UNCAUGHT EXCEPTION', false, e.message);
    fs.writeFileSync(path.join(reportDir, 'phase08_4_wac_verify.json'), JSON.stringify(report, null, 2));
  } finally {
    await browser.close();
  }

  const fails = report.steps.filter((s) => !s.ok).length;
  console.log(`\n${report.steps.length - fails}/${report.steps.length} PASS`);
  process.exit(fails ? 1 : 0);
})();
