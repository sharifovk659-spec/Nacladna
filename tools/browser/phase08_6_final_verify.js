#!/usr/bin/env node
/**
 * PHASE 08.6 — FINAL QUALITY GATE for Phases 08.1–08.5.
 *
 * One continuous real-browser flow through the whole warehouse module:
 *   supplier -> purchase -> receipt -> sale (on debt) -> payment -> return
 *   -> transfer -> inventory (stocktaking) -> WAC -> gross profit.
 * Verifies stock and financial consistency at every step, RBAC + tenant
 * isolation, double-submit idempotency, mobile (390px) + desktop viewports,
 * and persistence after browser close+reopen. Scratch DB only.
 *
 * Per-module edge cases (negative-stock refusal, exact rounding, unknown-cost
 * handling, etc.) are already proven by phase08_1..5 suites and are not
 * re-litigated here — this gate is about the END-TO-END chain staying
 * consistent when all five modules act on the SAME product/company together.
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

const outDir = path.join(__dirname, 'screenshots', 'phase08_6');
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
  await page.screenshot({ path: path.join(outDir, `final-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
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
async function productInfo(page, pid, nm) {
  const r = await apiGet(page, '/api/products/search?q=' + encodeURIComponent(nm));
  const hit = Array.isArray(r.body) ? r.body.find((p) => Number(p.id) === Number(pid)) : null;
  return hit ? { stock: Number(hit.stock_quantity), wac: hit.purchase_price === null ? null : Number(hit.purchase_price) } : null;
}
async function productBalance(page, productId, warehouseId) {
  const r = await apiGet(page, `/api/stock/products/${productId}/balances`);
  const row = (r.body.balances || []).find((b) => Number(b.warehouse_id) === Number(warehouseId));
  return row ? Number(row.quantity) : null;
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox', '--disable-gpu'] });
  let context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  let { page } = await mockLogin(context);
  page.on('dialog', (d) => d.accept());
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) console.log('404:', r.url()); });

  const companyName = 'FinalCo ' + Date.now();
  let supplierId = 0, productId = 0, productName = '';
  let mainWhId = 0, secondWhId = 0;
  let clientId = 0, clientName = '';
  let saleId = 0;

  try {
    await onboard(page, companyName);

    // ================= Supplier + product + second warehouse =================
    await page.goto(BASE_URL + '/suppliers/create');
    await page.fill('input[name="name"]', 'Финал Снаб ' + Date.now().toString(36));
    await Promise.all([page.waitForURL(/\/suppliers$/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
    const supLink = await page.$('a.list-item');
    supplierId = Number((await supLink.getAttribute('href')).split('/').pop());

    await page.goto(BASE_URL + '/products/create');
    productName = 'Товар-FINAL-' + Date.now().toString(36);
    await page.fill('input[name="name"]', productName);
    await page.fill('input[name="sale_price"]', '150');
    await Promise.all([page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
    productId = (await apiGet(page, '/api/products/search?q=' + encodeURIComponent(productName))).body.find((p) => p.name === productName)?.id;

    await page.goto(BASE_URL + '/warehouses/create');
    await page.fill('input[name="name"]', 'Склад-2-FINAL-' + Date.now().toString(36));
    await Promise.all([page.waitForNavigation({ timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);

    const balResp = await apiGet(page, `/api/stock/products/${productId}/balances`);
    const whRows = balResp.body.balances || [];
    mainWhId = whRows.find((w) => /Основной/.test(w.warehouse_name))?.warehouse_id;
    secondWhId = whRows.find((w) => /Склад-2-FINAL/.test(w.warehouse_name))?.warehouse_id;
    record('setup: supplier + product + 2 warehouses ready', supplierId > 0 && productId > 0 && mainWhId > 0 && secondWhId > 0, `sup=${supplierId} prod=${productId} wh1=${mainWhId} wh2=${secondWhId}`);

    // ================= PURCHASE + RECEIPT (x2 -> WAC=50) =================
    async function purchase(qty, cost) {
      await page.goto(BASE_URL + '/purchases/create');
      await page.fill('#supplierSearch', 'Финал Снаб');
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
      await Promise.all([page.waitForURL(/\/purchases\/\d+$/, { timeout: 10000 }), page.click('#submitBtn')]);
      await Promise.all([page.waitForNavigation({ timeout: 10000 }), page.click('#confirmBtn')]);
    }
    await purchase(100, 40);
    await purchase(100, 60);
    let info = await productInfo(page, productId, productName);
    record('PURCHASE+RECEIPT: 100x40 + 100x60 -> stock=200, WAC=50.00', info.stock === 200 && info.wac === 50, JSON.stringify(info));
    await shot(page, 'after-purchases');

    // ================= SALE on debt (real wizard + real client) =================
    await page.goto(BASE_URL + '/clients/create');
    clientName = 'Клиент-FINAL-' + Date.now().toString(36);
    await page.fill('input[name="name"]', clientName);
    await Promise.all([page.waitForURL(/\/clients/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
    {
      const r = await apiGet(page, '/api/clients/search?q=' + encodeURIComponent(clientName));
      clientId = Array.isArray(r.body) ? r.body[0]?.id : null;
    }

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
    for (let i = 1; i < 20; i++) await plusBtn.click();
    await page.waitForTimeout(100);
    await page.click('#step2 .actions-row .btn-primary');
    await page.waitForSelector('#step3', { state: 'visible' });
    await shot(page, 'sale-wizard-step3');
    const respPromise = page.waitForResponse((r) => r.url().endsWith('/api/invoices') && r.request().method() === 'POST', { timeout: 15000 });
    await page.click('#submitBtn');
    const resp = await respPromise;
    const saleBody = await resp.json().catch(() => ({}));
    saleId = Number(saleBody.id || 0);

    info = await productInfo(page, productId, productName);
    const saleInv = (await apiGet(page, '/api/invoices/' + saleId)).body;
    record('SALE: 20 units on debt -> stock=180, debt=3000, cost snapshot=50.00',
      saleId > 0 && info.stock === 180 && saleInv?.invoice?.debt_amount === '3000.00' && Number(saleInv.items[0].cost_price) === 50,
      `stock=${info.stock} debt=${saleInv?.invoice?.debt_amount} cost=${saleInv?.items?.[0]?.cost_price}`);
    await shot(page, 'after-sale');

    // ================= PAYMENT (real form on /debts/{clientId}) =================
    await page.goto(`${BASE_URL}/debts/${clientId}`);
    const formFound = await page.evaluate((id) => {
      const forms = Array.from(document.querySelectorAll('form[action="/debts/pay"]'));
      for (const f of forms) {
        const inp = f.querySelector('input[name="invoice_id"]');
        if (inp && Number(inp.value) === Number(id)) { f.setAttribute('data-e2e-target', '1'); return true; }
      }
      return false;
    }, saleId);
    if (formFound) {
      await page.fill('form[data-e2e-target] input[name="amount"]', '1000');
      await Promise.all([page.waitForNavigation({ timeout: 15000 }).catch(() => {}), page.click('form[data-e2e-target] button[type="submit"]')]);
    }
    await shot(page, 'after-payment');
    const afterPay = (await apiGet(page, '/api/invoices/' + saleId)).body;
    record('PAYMENT: 1000 via real form -> debt 2000', formFound && afterPay?.invoice?.debt_amount === '2000.00' && afterPay?.invoice?.status === 'partial', `debt=${afterPay?.invoice?.debt_amount}`);

    // ================= RETURN (5 intact units) =================
    const token = await csrfToken(page);
    const ret = await apiPost(page, '/api/returns', token, {
      source_invoice_id: saleId,
      items: [{ source_invoice_item_id: saleInv.items[0].id, quantity: 5, condition: 'intact' }],
      idempotency_key: 'final86-return-' + Date.now(),
    });
    info = await productInfo(page, productId, productName);
    const afterReturn = (await apiGet(page, '/api/invoices/' + saleId)).body;
    record('RETURN: 5 intact -> stock=185, debt credited to 1250, WAC unchanged (50.00)',
      ret.status === 201 && info.stock === 185 && info.wac === 50 && afterReturn?.invoice?.debt_amount === '1250.00',
      `status=${ret.status} stock=${info.stock} wac=${info.wac} debt=${afterReturn?.invoice?.debt_amount}`);
    await shot(page, 'after-return');

    // ================= TRANSFER (30 units to second warehouse) =================
    // The transfer UI form itself was already exhaustively button-tested in
    // phase08_3_stock_verify; here the chain only needs the resulting state.
    const transferIdemKey = 'final86-transfer-' + Date.now();
    const tr = await apiPost(page, '/api/stock/transfers', token, {
      from_warehouse_id: mainWhId, to_warehouse_id: secondWhId, product_id: productId, quantity: '30',
      idempotency_key: transferIdemKey,
    });
    const mainBal = await productBalance(page, productId, mainWhId);
    const secondBal = await productBalance(page, productId, secondWhId);
    info = await productInfo(page, productId, productName);
    record('TRANSFER: 30 units -> main=155, second=30, company total unchanged (185)',
      tr.status === 201 && mainBal === 155 && secondBal === 30 && info.stock === 185,
      `main=${mainBal} second=${secondBal} total=${info.stock}`);
    await shot(page, 'after-transfer');

    // ================= INVENTORY (stocktaking: shortfall of 5 on main warehouse) =================
    const invCreate = await apiPost(page, '/api/inventory', token, { warehouse_id: mainWhId, scope: 'partial', product_ids: [productId] });
    await page.goto(BASE_URL + `/inventory/${invCreate.body.id}`);
    const itemLink = await page.$('a.list-item');
    const itemId = Number((await itemLink.getAttribute('href')).split('/').pop());
    await page.goto(BASE_URL + `/inventory/${invCreate.body.id}/items/${itemId}`);
    await page.fill('#actualQty', '150');
    await page.fill('#reason', 'Недостача при сверке');
    await shot(page, 'inventory-recount-form');
    await Promise.all([page.waitForURL(new RegExp(`/inventory/${invCreate.body.id}$`), { timeout: 10000 }), page.click('#saveBtn')]);
    await page.goto(BASE_URL + `/inventory/${invCreate.body.id}/confirm`);
    await shot(page, 'inventory-confirm-page');
    await Promise.all([page.waitForNavigation({ timeout: 10000 }).catch(() => {}), page.click('#confirmBtn')]);
    await page.waitForTimeout(300);

    const mainBalAfterInv = await productBalance(page, productId, mainWhId);
    info = await productInfo(page, productId, productName);
    record('INVENTORY: shortfall 155->150 on main warehouse -> company total 180, WAC unchanged (50.00)',
      mainBalAfterInv === 150 && info.stock === 180 && info.wac === 50,
      `main=${mainBalAfterInv} total=${info.stock} wac=${info.wac}`);
    await shot(page, 'after-inventory');

    // ================= GROSS PROFIT (period report) =================
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dushanbe' }).format(new Date()); // app timezone, not UTC
    const profit = (await apiGet(page, `/api/reports/summary?date_from=${today}&date_to=${today}`)).body.profit;
    // net_sales = 3000(sale) - 750(return credit 5x150) = 2250; net_cogs = 1000(20x50) - 250(5x50) = 750; gross_profit = 1500.
    record('PROFIT: net_sales=2250.00, net_cogs=750.00, gross_profit=1500.00 (inventory adjustment correctly excluded)',
      profit && Number(profit.net_sales) === 2250 && Number(profit.net_cogs) === 750 && Number(profit.gross_profit) === 1500,
      JSON.stringify(profit));

    // ================= Consistency check: stock_quantity vs sum(product_stocks) =================
    const consistency = mainBalAfterInv + secondBal === info.stock;
    record('CONSISTENCY: products.stock_quantity === sum(product_stocks) across both warehouses', consistency, `main=${mainBalAfterInv}+second=${secondBal}=${mainBalAfterInv + secondBal} vs total=${info.stock}`);

    // ================= Idempotency: replay the SAME transfer idempotency_key =================
    const replay = await apiPost(page, '/api/stock/transfers', token, {
      from_warehouse_id: mainWhId, to_warehouse_id: secondWhId, product_id: productId, quantity: '30',
      idempotency_key: transferIdemKey,
    });
    const mainBalAfterReplay = await productBalance(page, productId, mainWhId);
    record('IDEMPOTENCY: replaying the original transfer idempotency_key reports duplicate, no extra deduction',
      replay.body.duplicate === true && mainBalAfterReplay === mainBalAfterInv, JSON.stringify(replay.body) + ` main=${mainBalAfterReplay}`);

    // ================= RBAC + tenant isolation =================
    {
      const tg = execSync(`php tools/browser/_seed_manager_employee.php "${companyName}"`, { cwd: path.join(__dirname, '..', '..') }).toString().trim();
      const ctx2 = await browser.newContext({ viewport: { width: 1366, height: 900 } });
      const mgr = await mockLogin(ctx2, tg);
      mgr.page.on('dialog', (d) => d.accept());
      await mgr.page.goto(BASE_URL + '/dashboard');
      const mgrSummary = await apiGet(mgr.page, `/api/reports/summary?date_from=${today}&date_to=${today}`);
      record('RBAC: manager has no profit key in reports API', !('profit' in mgrSummary.body), JSON.stringify(Object.keys(mgrSummary.body)));
      const mgrInvConfirm = await apiPost(mgr.page, `/api/inventory/${invCreate.body.id}/confirm`, await csrfToken(mgr.page), {});
      record('RBAC: manager cannot confirm inventory (403)', mgrInvConfirm.status === 403, `status=${mgrInvConfirm.status}`);

      const other = await mockLogin(ctx2);
      other.page.on('dialog', (d) => d.accept());
      await onboard(other.page, 'OtherFinalCo ' + Date.now());
      const otherShow = await other.page.goto(BASE_URL + `/inventory/${invCreate.body.id}`);
      record('TENANT ISOLATION: other company cannot open this inventory session (404)', otherShow.status() === 404, `status=${otherShow.status()}`);
      const otherInvoice = await apiGet(other.page, '/api/invoices/' + saleId);
      record('TENANT ISOLATION: other company cannot read this invoice (404)', otherInvoice.status === 404, `status=${otherInvoice.status}`);
      await ctx2.close();
    }

    // ================= Mobile viewport (390px) =================
    {
      await page.setViewportSize({ width: 390, height: 844 });
      for (const url of ['/stock', `/inventory/${invCreate.body.id}`, '/reports', '/purchases']) {
        await page.goto(BASE_URL + url);
        await page.waitForTimeout(150);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 2);
        record(`MOBILE 390px: ${url} no horizontal overflow`, !overflow, '');
      }
      await shot(page, '390-stock');
      await page.setViewportSize({ width: 1366, height: 900 });
    }

    // ================= Persistence after browser close+reopen =================
    {
      const statePath = path.join(outDir, 'session-state.json');
      await context.storageState({ path: statePath });
      await context.close();
      context = await browser.newContext({ viewport: { width: 1366, height: 900 }, storageState: statePath });
      page = await context.newPage();
      await page.goto(BASE_URL + '/dashboard');
      const finalInfo = await productInfo(page, productId, productName);
      const finalMain = await productBalance(page, productId, mainWhId);
      record('PERSISTENCE: WAC=50.00, total stock=180, main warehouse=150 all survive reopen',
        finalInfo.wac === 50 && finalInfo.stock === 180 && finalMain === 150,
        JSON.stringify(finalInfo) + ` main=${finalMain}`);
      await shot(page, 'reopen-persistence');
      fs.unlinkSync(statePath);
    }

    fs.writeFileSync(path.join(reportDir, 'phase08_6_final_verify.json'), JSON.stringify(report, null, 2));
  } catch (e) {
    record('UNCAUGHT EXCEPTION', false, e.message);
    fs.writeFileSync(path.join(reportDir, 'phase08_6_final_verify.json'), JSON.stringify(report, null, 2));
  } finally {
    await browser.close();
  }

  const fails = report.steps.filter((s) => !s.ok).length;
  console.log(`\n${report.steps.length - fails}/${report.steps.length} PASS`);
  process.exit(fails ? 1 : 0);
})();
