#!/usr/bin/env node
/**
 * PHASE 08.3 — Warehouse Stock Movements real-browser E2E.
 *
 * Scratch only. Follows the owner's exact 7-step scenario:
 *   1. Purchase 100 radiators -> stock 100
 *   2. Sale 10 -> stock 90
 *   3. Return 3 intact -> stock 93
 *   4. Transfer 20 to a second warehouse -> 73 and 20
 *   5. Re-confirm the same document -> stock unchanged (idempotency)
 *   6. Cancellation, insufficient-stock refusal, company isolation
 *   7. Close + reopen browser -> data persisted
 */

const { chromium } = require('playwright-core');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const HEADLESS = String(process.env.HEADLESS || 'true') !== 'false';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) {
  console.error('REFUSING: BASE_URL must be local.'); process.exit(2);
}

const outDir = path.join(__dirname, 'screenshots', 'phase08_3');
const reportDir = path.join(__dirname, 'reports');
fs.mkdirSync(outDir, { recursive: true });
fs.mkdirSync(reportDir, { recursive: true });

const report = { base_url: BASE_URL, started_at: new Date().toISOString(), steps: [], net404: [] };
let stepCounter = 0;
function record(name, ok, detail) {
  stepCounter += 1;
  report.steps.push({ step: stepCounter, name, ok, detail: detail ?? null, at: new Date().toISOString() });
  console.log(`${ok ? 'PASS' : 'FAIL'} #${stepCounter} ${name}` + (detail ? ' :: ' + String(detail).slice(0, 220) : ''));
}
async function shot(page, label) {
  await page.screenshot({ path: path.join(outDir, `stk-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}

async function mockLogin(context) {
  const page = await context.newPage();
  const tg = String(100000001 + Math.floor(Math.random() * 400000000));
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
async function productStockQuantity(page, pid, nm) {
  const r = await apiGet(page, '/api/products/search?q=' + encodeURIComponent(nm));
  const hit = Array.isArray(r.body) ? r.body.find((p) => Number(p.id) === Number(pid)) : null;
  return hit ? Number(hit.stock_quantity ?? 0) : null;
}
async function warehouseBalances(page, pid) {
  const r = await apiGet(page, '/api/stock/products/' + pid + '/balances');
  return r.body.balances || [];
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox', '--disable-gpu'] });
  let context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  let { page } = await mockLogin(context);
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) report.net404.push(r.url()); });
  page.on('dialog', (d) => d.accept());

  let clientId = 0, clientName = '';
  let productId = 0, productName = '';
  let supplierId = 0;
  let mainWarehouseId = 0, secondWarehouseId = 0, mainWhName = '', secondWhName = '';
  let purchaseId = 0;
  let saleId = 0;
  let transferId = 0;

  try {
    await onboard(page, 'StockCo ' + Date.now());

    // ---- 0. a second warehouse (the default/main one is identified later via
    //      balancesForProduct, since its list row has no href to scrape an id from) ----
    {
      await page.goto(BASE_URL + '/warehouses/create');
      secondWhName = 'Склад-2 ' + Date.now().toString(36);
      await page.fill('input[name="name"]', secondWhName);
      await Promise.all([
        page.waitForURL(/\/warehouses$/, { timeout: 10000 }).catch(() => {}),
        page.click('button[type="submit"]'),
      ]);
      record('second warehouse created', page.url().endsWith('/warehouses'), secondWhName);
    }

    // ---- supplier + product ----
    {
      await page.goto(BASE_URL + '/suppliers/create');
      await page.fill('input[name="name"]', 'Радиатор Снаб ' + Date.now().toString(36));
      await Promise.all([
        page.waitForURL(/\/suppliers$/, { timeout: 10000 }).catch(() => {}),
        page.click('button[type="submit"]'),
      ]);
      const supLink = await page.$('a.list-item');
      supplierId = Number((await supLink.getAttribute('href')).split('/').pop());

      await page.goto(BASE_URL + '/products/create');
      productName = 'Радиатор-' + Date.now().toString(36);
      await page.fill('input[name="name"]', productName);
      await page.fill('input[name="sale_price"]', '500');
      await Promise.all([
        page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}),
        page.click('button[type="submit"]'),
      ]);
      const search = await apiGet(page, '/api/products/search?q=' + encodeURIComponent(productName));
      const hit = Array.isArray(search.body) ? search.body.find((p) => p.name === productName) : null;
      productId = hit ? Number(hit.id) : 0;
      record('supplier + product created', supplierId > 0 && productId > 0, `supplier=${supplierId} product=${productId}`);

      const balances = await warehouseBalances(page, productId);
      const secondRow = balances.find((b) => b.warehouse_name === secondWhName);
      const mainRow = balances.find((b) => b.warehouse_name !== secondWhName);
      secondWarehouseId = secondRow ? Number(secondRow.warehouse_id) : 0;
      mainWarehouseId = mainRow ? Number(mainRow.warehouse_id) : 0;
      mainWhName = mainRow ? mainRow.warehouse_name : '';
      record('two warehouses resolved via balancesForProduct', mainWarehouseId > 0 && secondWarehouseId > 0, `main=${mainWarehouseId}(${mainWhName}) second=${secondWarehouseId}`);
    }

    // ---- STEP 1: purchase 100 radiators -> stock 100 ----
    {
      await page.goto(BASE_URL + '/purchases/create');
      await page.fill('#supplierSearch', 'Радиатор Снаб');
      const supResult = page.locator('.supplier-result').first();
      await supResult.waitFor({ state: 'visible', timeout: 10000 });
      await supResult.click();

      await page.click('button:has-text("Добавить товар")');
      await page.fill('#productSearch', productName);
      const prodResult = page.locator('.product-result').first();
      await prodResult.waitFor({ state: 'visible', timeout: 10000 });
      await prodResult.click();

      await page.evaluate(() => {
        const id = Object.keys(cart)[0];
        updateQty(Number(id), '100');
        updateCost(Number(id), '300');
      });
      await Promise.all([
        page.waitForURL(/\/purchases\/\d+$/, { timeout: 10000 }),
        page.click('#submitBtn'),
      ]);
      purchaseId = Number(page.url().split('/').pop());

      await Promise.all([
        page.waitForNavigation({ timeout: 10000 }),
        page.click('#confirmBtn'),
      ]);

      const stockQty = await productStockQuantity(page, productId, productName);
      const balances = await warehouseBalances(page, productId);
      const mainBal = balances.find((b) => Number(b.warehouse_id) === mainWarehouseId);
      record('STEP1: purchase 100 confirmed -> stock_quantity=100', stockQty === 100, `got=${stockQty}`);
      record('STEP1: product_stocks main warehouse = 100', mainBal && Number(mainBal.quantity) === 100, JSON.stringify(mainBal));
      await shot(page, 'purchase-confirmed');
    }

    // ---- STEP 2: sale 10 -> stock 90 ----
    {
      await page.goto(BASE_URL + '/clients/create');
      clientName = 'Клиент-' + Date.now().toString(36);
      await page.fill('input[name="name"]', clientName);
      await Promise.all([
        page.waitForURL(/\/clients/, { timeout: 10000 }).catch(() => {}),
        page.click('button[type="submit"]'),
      ]);

      await page.goto(BASE_URL + '/invoices/create');
      await page.fill('#clientSearch', clientName);
      const clientRow = page.locator('#clientResults .client-result').filter({ hasText: clientName }).first();
      await clientRow.waitFor({ state: 'visible', timeout: 10000 });
      await clientRow.click();
      await page.click('#step1 .wiz-next');
      await page.waitForSelector('#step2', { state: 'visible' });
      await page.click('#toggleProductSearch');
      await page.fill('#productSearch', productName);
      const prodRow = page.locator('#productResults .product-result').filter({ hasText: productName }).first();
      await prodRow.waitFor({ state: 'visible', timeout: 10000 });
      await prodRow.click();
      await page.locator('#cartItems .cart-item, #cartItems .qty-input').first().waitFor({ state: 'visible', timeout: 5000 });
      const plusBtn = page.locator('#cartItems .qty-btn[aria-label="plus"]').first();
      for (let i = 1; i < 10; i++) await plusBtn.click();
      await page.waitForTimeout(100);
      await page.click('#step2 .actions-row .btn-primary');
      await page.waitForSelector('#step3', { state: 'visible' });
      // "cash" pill is active by default = full immediate payment, no stock-only draft.
      const respPromise = page.waitForResponse((r) => r.url().endsWith('/api/invoices') && r.request().method() === 'POST', { timeout: 15000 });
      await page.click('#submitBtn');
      const resp = await respPromise;
      const body = await resp.json().catch(() => ({}));
      saleId = Number(body.id || 0);

      const stockQty = await productStockQuantity(page, productId, productName);
      const balances = await warehouseBalances(page, productId);
      const mainBal = balances.find((b) => Number(b.warehouse_id) === mainWarehouseId);
      record('STEP2: sale of 10 created', saleId > 0, `id=${saleId}`);
      record('STEP2: stock_quantity=90 after sale', stockQty === 90, `got=${stockQty}`);
      record('STEP2: product_stocks main warehouse = 90', mainBal && Number(mainBal.quantity) === 90, JSON.stringify(mainBal));
      await shot(page, 'sale-10');
    }

    // ---- STEP 3: return 3 intact -> stock 93 ----
    {
      const invResp = await apiGet(page, '/api/invoices/' + saleId);
      const item = (invResp.body.items || [])[0];
      const token = await csrfToken(page);
      const ret = await apiPost(page, '/api/returns', token, {
        source_invoice_id: saleId,
        items: [{ source_invoice_item_id: item.id, quantity: 3, condition: 'intact' }],
        idempotency_key: 'stock83-return-' + Date.now(),
      });
      const stockQty = await productStockQuantity(page, productId, productName);
      const balances = await warehouseBalances(page, productId);
      const mainBal = balances.find((b) => Number(b.warehouse_id) === mainWarehouseId);
      record('STEP3: return of 3 intact accepted', ret.status === 201 || ret.status === 200, `status=${ret.status}`);
      record('STEP3: stock_quantity=93 after return', stockQty === 93, `got=${stockQty}`);
      record('STEP3: product_stocks main warehouse = 93', mainBal && Number(mainBal.quantity) === 93, JSON.stringify(mainBal));
      await shot(page, 'return-3-intact');
    }

    // ---- STEP 4: transfer 20 to second warehouse -> 73 and 20 ----
    {
      await page.goto(BASE_URL + '/stock/transfer/create');
      await page.selectOption('#fromWarehouse', String(mainWarehouseId));
      await page.selectOption('#toWarehouse', String(secondWarehouseId));
      await page.fill('#productSearch', productName);
      const prodResult = page.locator('.product-result').first();
      await prodResult.waitFor({ state: 'visible', timeout: 10000 });
      await prodResult.click();
      await page.waitForTimeout(300);
      await page.fill('#quantity', '20');
      await page.waitForTimeout(200);
      await shot(page, 'transfer-preview');

      const respPromise = page.waitForResponse((r) => r.url().endsWith('/api/stock/transfers') && r.request().method() === 'POST', { timeout: 15000 });
      await page.click('#submitBtn');
      const resp = await respPromise;
      const transferStatus = resp.status();
      await page.waitForURL(/\/stock$/, { timeout: 10000 }).catch(() => {});

      const balances = await warehouseBalances(page, productId);
      const mainBal = balances.find((b) => Number(b.warehouse_id) === mainWarehouseId);
      const secondBal = balances.find((b) => Number(b.warehouse_id) === secondWarehouseId);
      const stockQty = await productStockQuantity(page, productId, productName);
      record('STEP4: transfer 20 created', transferStatus === 201, `status=${transferStatus}`);
      record('STEP4: main warehouse = 73', mainBal && Number(mainBal.quantity) === 73, JSON.stringify(mainBal));
      record('STEP4: second warehouse = 20', secondBal && Number(secondBal.quantity) === 20, JSON.stringify(secondBal));
      record('STEP4: company-wide stock_quantity unchanged by transfer (still 93)', stockQty === 93, `got=${stockQty}`);
    }

    // ---- STEP 5: re-confirm same purchase -> stock unchanged ----
    {
      const token = await csrfToken(page);
      const reconfirm = await apiPost(page, '/api/purchases/' + purchaseId + '/confirm', token, {});
      const stockQty = await productStockQuantity(page, productId, productName);
      const balances = await warehouseBalances(page, productId);
      const mainBal = balances.find((b) => Number(b.warehouse_id) === mainWarehouseId);
      record('STEP5: re-confirm already-confirmed purchase rejected or no-op', reconfirm.status === 422 || reconfirm.status === 200, `status=${reconfirm.status}`);
      record('STEP5: stock unchanged after re-confirm (still 93 total, 73 main)', stockQty === 93 && mainBal && Number(mainBal.quantity) === 73, `stockQty=${stockQty} main=${JSON.stringify(mainBal)}`);

      // Same idempotency key posted twice -> second call is a no-op duplicate,
      // balances must not move a second time.
      const idemKey = 'stock83-idem-' + Date.now();
      const first = await apiPost(page, '/api/stock/transfers', token, {
        from_warehouse_id: mainWarehouseId, to_warehouse_id: secondWarehouseId,
        product_id: productId, quantity: 5, idempotency_key: idemKey,
      });
      const afterFirst = await warehouseBalances(page, productId);
      const mainAfterFirst = afterFirst.find((b) => Number(b.warehouse_id) === mainWarehouseId);

      const second = await apiPost(page, '/api/stock/transfers', token, {
        from_warehouse_id: mainWarehouseId, to_warehouse_id: secondWarehouseId,
        product_id: productId, quantity: 5, idempotency_key: idemKey,
      });
      const afterSecond = await warehouseBalances(page, productId);
      const mainAfterSecond = afterSecond.find((b) => Number(b.warehouse_id) === mainWarehouseId);

      record('STEP5(idempotency): first transfer with key succeeds', first.status === 201 && first.body.duplicate === false, JSON.stringify(first.body));
      record('STEP5(idempotency): replay with same key reports duplicate, no 2nd deduction', second.body.duplicate === true && Number(mainAfterSecond.quantity) === Number(mainAfterFirst.quantity), `first=${JSON.stringify(mainAfterFirst)} second=${JSON.stringify(mainAfterSecond)}`);

      // restore the 5 units moved above so later assertions (73/20) still hold
      const restoreToken = await csrfToken(page);
      await apiPost(page, '/api/stock/transfers', restoreToken, {
        from_warehouse_id: secondWarehouseId, to_warehouse_id: mainWarehouseId,
        product_id: productId, quantity: 5, idempotency_key: 'stock83-restore-' + Date.now(),
      });
    }

    // ---- STEP 6a: cancellation (cancel the draft-adjust is n/a; cancel purchase refused since confirmed) ----
    {
      const token = await csrfToken(page);
      const cancelResp = await apiPost(page, '/api/purchases/' + purchaseId + '/cancel', token, {});
      record('STEP6a: cancelling an already-confirmed purchase is refused', cancelResp.status === 422, `status=${cancelResp.status}`);
    }

    // ---- STEP 6b: insufficient stock refusal (adjust-out more than available) ----
    {
      const token = await csrfToken(page);
      const balances = await warehouseBalances(page, productId);
      const secondBal = balances.find((b) => Number(b.warehouse_id) === secondWarehouseId);
      const over = Number(secondBal.quantity) + 1000;
      const adj = await apiPost(page, '/api/stock/adjust', token, {
        direction: 'out', warehouse_id: secondWarehouseId, product_id: productId,
        quantity: over, reason: 'Списание',
      });
      record('STEP6b: adjust-out beyond available stock refused', adj.status === 422, `status=${adj.status} body=${JSON.stringify(adj.body)}`);

      const overTransfer = await apiPost(page, '/api/stock/transfers', token, {
        from_warehouse_id: secondWarehouseId, to_warehouse_id: mainWarehouseId,
        product_id: productId, quantity: 999999, idempotency_key: 'stock83-overtransfer-' + Date.now(),
      });
      record('STEP6b: transfer beyond available stock refused', overTransfer.status === 422, `status=${overTransfer.status}`);
    }

    // ---- STEP 6c: tenant isolation ----
    {
      const ctx2 = await browser.newContext({ viewport: { width: 1366, height: 900 } });
      const other = await mockLogin(ctx2);
      other.page.on('dialog', (d) => d.accept());
      await onboard(other.page, 'OtherCo ' + Date.now());
      const direct = await other.page.goto(BASE_URL + '/stock/products/' + productId + '/movements');
      const status = direct.status();
      const token2 = await csrfToken(other.page);
      const crossAdjust = await apiPost(other.page, '/api/stock/adjust', token2, {
        direction: 'in', warehouse_id: mainWarehouseId, product_id: productId, quantity: 5, reason: 'Приход',
      });
      record('STEP6c: other company cannot view this product\'s stock page (404)', status === 404, `status=${status}`);
      record('STEP6c: other company cannot adjust this product/warehouse (422/404)', crossAdjust.status === 422 || crossAdjust.status === 404, `status=${crossAdjust.status}`);
      await ctx2.close();
    }

    // ---- 320px mobile check of stock pages ----
    {
      await page.setViewportSize({ width: 320, height: 800 });
      await page.goto(BASE_URL + '/stock');
      await page.waitForTimeout(200);
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 2);
      record('320px /stock: no horizontal overflow', !overflow, '');
      await shot(page, '320-stock-index');
      await page.goto(BASE_URL + '/stock/products/' + productId + '/movements');
      await page.waitForTimeout(200);
      const overflow2 = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 2);
      record('320px /stock/.../movements: no horizontal overflow', !overflow2, '');
      await shot(page, '320-stock-movements');
      await page.setViewportSize({ width: 1366, height: 900 });
    }

    // ---- STEP 7: close + reopen browser -> persistence ----
    {
      const statePath = path.join(outDir, 'session-state.json');
      await context.storageState({ path: statePath });
      await context.close();

      context = await browser.newContext({ viewport: { width: 1366, height: 900 }, storageState: statePath });
      page = await context.newPage();
      await page.goto(BASE_URL + '/stock');

      const balances = await warehouseBalances(page, productId);
      const mainBal = balances.find((b) => Number(b.warehouse_id) === mainWarehouseId);
      const secondBal = balances.find((b) => Number(b.warehouse_id) === secondWarehouseId);
      const stockQty = await productStockQuantity(page, productId, productName);
      record('STEP7: data persisted after browser close+reopen (main=73)', mainBal && Number(mainBal.quantity) === 73, JSON.stringify(mainBal));
      record('STEP7: data persisted after browser close+reopen (second=20)', secondBal && Number(secondBal.quantity) === 20, JSON.stringify(secondBal));
      record('STEP7: data persisted after browser close+reopen (total=93)', stockQty === 93, `got=${stockQty}`);
      fs.unlinkSync(statePath);
      page.on('dialog', (d) => d.accept());
    }

    // ---- UI check: F04 Приход / F05 Расход forms (manual adjustment), isolated on a fresh product ----
    {
      await page.goto(BASE_URL + '/products/create');
      const adjProductName = 'Клапан-' + Date.now().toString(36);
      await page.fill('input[name="name"]', adjProductName);
      await page.fill('input[name="sale_price"]', '200');
      await Promise.all([
        page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}),
        page.click('button[type="submit"]'),
      ]);
      const search = await apiGet(page, '/api/products/search?q=' + encodeURIComponent(adjProductName));
      const hit = Array.isArray(search.body) ? search.body.find((p) => p.name === adjProductName) : null;
      const adjProductId = hit ? Number(hit.id) : 0;

      // F04: приход (adjust-in) 15 units into the main warehouse
      await page.goto(BASE_URL + '/stock/adjust/create?direction=in');
      await page.selectOption('#warehouseSel', String(mainWarehouseId));
      await page.fill('#productSearch', adjProductName);
      const prodResult = page.locator('.product-result').first();
      await prodResult.waitFor({ state: 'visible', timeout: 10000 });
      await prodResult.click();
      await page.waitForTimeout(300);
      await page.fill('#quantity', '15');
      await page.waitForTimeout(200);
      await shot(page, 'f04-adjust-in-preview');
      const inRespPromise = page.waitForResponse((r) => r.url().endsWith('/api/stock/adjust') && r.request().method() === 'POST', { timeout: 15000 });
      await page.click('#submitBtn');
      const inResp = await inRespPromise;
      const inStatus = inResp.status();
      await page.waitForURL(/\/stock\/products\/\d+\/movements$/, { timeout: 10000 }).catch(() => {});

      const balAfterIn = await warehouseBalances(page, adjProductId);
      const mainAfterIn = balAfterIn.find((b) => Number(b.warehouse_id) === mainWarehouseId);
      record('F04: приход 15 via UI succeeds', inStatus === 200, `status=${inStatus}`);
      record('F04: main warehouse balance = 15 after приход', mainAfterIn && Number(mainAfterIn.quantity) === 15, JSON.stringify(mainAfterIn));

      // F05: расход (adjust-out) 4 units, with "Причина"
      await page.goto(BASE_URL + '/stock/adjust/create?direction=out');
      await page.selectOption('#warehouseSel', String(mainWarehouseId));
      await page.fill('#productSearch', adjProductName);
      const prodResult2 = page.locator('.product-result').first();
      await prodResult2.waitFor({ state: 'visible', timeout: 10000 });
      await prodResult2.click();
      await page.waitForTimeout(300);
      await page.fill('#quantity', '4');
      await page.selectOption('#reason', { label: 'Повреждение' });
      await page.waitForTimeout(200);
      await shot(page, 'f05-adjust-out-preview');
      const outRespPromise = page.waitForResponse((r) => r.url().endsWith('/api/stock/adjust') && r.request().method() === 'POST', { timeout: 15000 });
      await page.click('#submitBtn');
      const outResp = await outRespPromise;
      const outStatus = outResp.status();
      await page.waitForURL(/\/stock\/products\/\d+\/movements$/, { timeout: 10000 }).catch(() => {});

      const balAfterOut = await warehouseBalances(page, adjProductId);
      const mainAfterOut = balAfterOut.find((b) => Number(b.warehouse_id) === mainWarehouseId);
      record('F05: расход 4 via UI succeeds', outStatus === 200, `status=${outStatus}`);
      record('F05: main warehouse balance = 11 after расход', mainAfterOut && Number(mainAfterOut.quantity) === 11, JSON.stringify(mainAfterOut));
    }

    fs.writeFileSync(path.join(reportDir, 'phase08_3_stock_verify.json'), JSON.stringify(report, null, 2));
  } catch (e) {
    record('UNCAUGHT EXCEPTION', false, e.message);
    fs.writeFileSync(path.join(reportDir, 'phase08_3_stock_verify.json'), JSON.stringify(report, null, 2));
  } finally {
    await browser.close();
  }

  const fails = report.steps.filter((s) => !s.ok).length;
  console.log(`\n${report.steps.length - fails}/${report.steps.length} PASS`);
  if (report.net404.length) console.log('404s:', report.net404);
  process.exit(fails ? 1 : 0);
})();
