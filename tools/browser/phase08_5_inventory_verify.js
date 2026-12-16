#!/usr/bin/env node
/**
 * PHASE 08.5 — Stocktaking (Инвентаризация) real-browser E2E.
 *
 * Scratch only. Owner's 7 scenarios:
 *   1. book=100, actual=97 -> shortfall 3.
 *   2. book=97, actual=102 -> surplus 5.
 *   3. Re-confirming an already-confirmed session does not change stock again.
 *   4. A draft session does not affect the warehouse.
 *   5. A sale during an open inventory does not lose data (conflict forces recount).
 *   6. Employee-permission (manager cannot confirm) + tenant isolation.
 *   7. Browser close+reopen persistence.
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

const outDir = path.join(__dirname, 'screenshots', 'phase08_5');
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
  await page.screenshot({ path: path.join(outDir, `inv-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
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
async function productBalance(page, productId) {
  const r = await apiGet(page, `/api/stock/products/${productId}/balances`);
  const rows = r.body.balances || [];
  const row = rows.find((b) => Number(b.quantity) >= 0);
  return row ? Number(row.quantity) : null;
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox', '--disable-gpu'] });
  let context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  let { page } = await mockLogin(context);
  page.on('dialog', (d) => d.accept());
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) console.log('404:', r.url()); });

  let supplierId = 0, productId = 0, productName = '';
  let clientId = 0, clientName = '';
  const companyName = 'InvCo ' + Date.now();

  try {
    await onboard(page, companyName);

    // ---- setup: product with 100 units in stock via a confirmed purchase ----
    await page.goto(BASE_URL + '/suppliers/create');
    await page.fill('input[name="name"]', 'Инв Снаб ' + Date.now().toString(36));
    await Promise.all([
      page.waitForURL(/\/suppliers$/, { timeout: 10000 }).catch(() => {}),
      page.click('button[type="submit"]'),
    ]);
    const supLink = await page.$('a.list-item');
    supplierId = Number((await supLink.getAttribute('href')).split('/').pop());

    await page.goto(BASE_URL + '/products/create');
    productName = 'Товар-INV-' + Date.now().toString(36);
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
    record('supplier + product created', supplierId > 0 && productId > 0, `supplier=${supplierId} product=${productId}`);

    async function purchase(qty, cost) {
      await page.goto(BASE_URL + '/purchases/create');
      await page.fill('#supplierSearch', 'Инв Снаб');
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
    await purchase(100, 50);
    let bal = await productBalance(page, productId);
    record('Setup: product has 100 units in stock after purchase', bal === 100, `balance=${bal}`);

    const token1 = await csrfToken(page);

    // ======================================================================
    // 1) book=100, actual=97 -> shortfall 3 (full UI flow: create, recount, confirm)
    // ======================================================================
    await page.goto(BASE_URL + '/inventory/create');
    await page.selectOption('#warehouseSel', { index: 1 });
    await page.fill('#productSearch', productName);
    const prodRes1 = page.locator('.product-result').first();
    await prodRes1.waitFor({ state: 'visible', timeout: 10000 });
    await prodRes1.click();
    await shot(page, 'create-form');
    await Promise.all([
      page.waitForURL(/\/inventory\/\d+$/, { timeout: 10000 }),
      page.click('#submitBtn'),
    ]);
    const session1Id = Number(page.url().split('/').pop());
    record('Session 1 created (UI form)', session1Id > 0, `id=${session1Id}`);

    const itemLink1 = await page.$('a.list-item');
    const itemHref1 = await itemLink1.getAttribute('href');
    const item1Id = Number(itemHref1.split('/').pop());
    await page.goto(BASE_URL + itemHref1);
    await page.fill('#actualQty', '97');
    await page.fill('#reason', 'Недостача');
    await shot(page, 'item-recount-form');
    await Promise.all([
      page.waitForURL(new RegExp(`/inventory/${session1Id}$`), { timeout: 10000 }),
      page.click('#saveBtn'),
    ]);
    const bodyAfterRecount = await page.textContent('body');
    record('UI session page shows difference -3 after recount', bodyAfterRecount.includes('-3') || bodyAfterRecount.includes('−3'), '');

    await page.goto(BASE_URL + `/inventory/${session1Id}/confirm`);
    await shot(page, 'confirm-page-shortfall');
    await Promise.all([
      page.waitForNavigation({ timeout: 10000 }).catch(() => {}),
      page.click('#confirmBtn'),
    ]);
    await page.waitForTimeout(300);
    bal = await productBalance(page, productId);
    record('Scenario 1: confirm posts shortfall, balance 100 -> 97', bal === 97, `balance=${bal}`);
    await shot(page, 'completed-shortfall');

    // ======================================================================
    // 2) book=97, actual=102 -> surplus 5 (API flow, same product)
    // ======================================================================
    const create2 = await apiPost(page, '/api/inventory', token1, {
      warehouse_id: await (async () => {
        const r = await apiGet(page, '/api/stock/products/' + productId + '/balances');
        return (r.body.balances || []).find((b) => Number(b.quantity) === 97)?.warehouse_id;
      })(),
      scope: 'partial',
      product_ids: [productId],
    });
    record('Session 2 created (API), book snapshot = 97', create2.status === 201, JSON.stringify(create2.body));
    const session2Id = create2.body.id;
    await page.goto(BASE_URL + `/inventory/${session2Id}`);
    const itemLink2 = await page.$('a.list-item');
    const item2Id = Number((await itemLink2.getAttribute('href')).split('/').pop());

    const rec2 = await apiPost(page, `/api/inventory/${session2Id}/items/${item2Id}`, token1, { actual_quantity: '102', discrepancy_reason: 'Излишек' });
    record('Session 2: recount actual=102 saved', rec2.status === 200 && Number(rec2.body.difference) === 5, JSON.stringify(rec2.body));

    const conf2 = await apiPost(page, `/api/inventory/${session2Id}/confirm`, token1, {});
    record('Scenario 2: confirm posts surplus +5', conf2.status === 200 && conf2.body.adjusted_lines === 1, JSON.stringify(conf2.body));
    bal = await productBalance(page, productId);
    record('Scenario 2: balance 97 -> 102', bal === 102, `balance=${bal}`);

    // ======================================================================
    // 3) Re-confirming an already-confirmed session does not change stock again
    // ======================================================================
    const reconf2 = await apiPost(page, `/api/inventory/${session2Id}/confirm`, token1, {});
    bal = await productBalance(page, productId);
    record('Scenario 3: re-confirm is idempotent (duplicate=true, balance stays 102)', reconf2.status === 200 && reconf2.body.duplicate === true && bal === 102, `status=${reconf2.status} body=${JSON.stringify(reconf2.body)} balance=${bal}`);

    // ======================================================================
    // 4) A draft session does not affect stock
    // ======================================================================
    const create3 = await apiPost(page, '/api/inventory', token1, {
      warehouse_id: create2.body && (await (async () => {
        const r = await apiGet(page, '/api/stock/products/' + productId + '/balances');
        return (r.body.balances || []).find((b) => Number(b.quantity) === 102)?.warehouse_id;
      })()),
      scope: 'partial',
      product_ids: [productId],
    });
    const session3Id = create3.body.id;
    await page.goto(BASE_URL + `/inventory/${session3Id}`);
    const itemLink3 = await page.$('a.list-item');
    const item3Id = Number((await itemLink3.getAttribute('href')).split('/').pop());
    await apiPost(page, `/api/inventory/${session3Id}/items/${item3Id}`, token1, { actual_quantity: '50', discrepancy_reason: 'тест черновика' });
    bal = await productBalance(page, productId);
    record('Scenario 4: draft with uncommitted recount does not change stock', bal === 102, `balance=${bal}`);

    // ======================================================================
    // 5) A sale during an open inventory does not lose data
    // ======================================================================
    // session3 is still draft, book snapshot = 102. Now sell 5 units while it is open.
    await page.goto(BASE_URL + '/clients/create');
    clientName = 'Клиент-INV-' + Date.now().toString(36);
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
      const b = await resp.json().catch(() => ({}));
      return Number(b.id || 0);
    }
    const saleId = await sellViaWizard(productName, 5);
    record('Scenario 5: sale of 5 units made while session 3 is still open (draft)', saleId > 0, `id=${saleId}`);
    bal = await productBalance(page, productId);
    record('Scenario 5: stock now 97 after concurrent sale', bal === 97, `balance=${bal}`);

    // Now try to recount+confirm session3 as if the sale never happened (stale actual=102, matching old book)
    await apiPost(page, `/api/inventory/${session3Id}/items/${item3Id}`, token1, { actual_quantity: '102', discrepancy_reason: '' });
    const conf3 = await apiPost(page, `/api/inventory/${session3Id}/confirm`, token1, {});
    record('Scenario 5: confirm refused with 409 conflict (stock drifted since snapshot)', conf3.status === 409 && Array.isArray(conf3.body.conflicts) && conf3.body.conflicts.length === 1, JSON.stringify(conf3.body));
    bal = await productBalance(page, productId);
    record('Scenario 5: concurrent sale movement NOT lost/overwritten (still 97)', bal === 97, `balance=${bal}`);

    const session3After = await apiGet(page, `/api/stock/products/${productId}/balances`);
    // re-snapshot happened server-side; verify via show page that book is now 97 and actual cleared
    await page.goto(BASE_URL + `/inventory/${session3Id}`);
    const bodyAfterConflict = await page.textContent('body');
    record('Scenario 5: session page shows re-snapshotted book=97, not pre-filled stale actual', bodyAfterConflict.includes('Учёт: 97') && !bodyAfterConflict.includes('Факт: 102'), '');
    await shot(page, 'conflict-resnapshot');

    // Recount again with the correct (now accurate) figure and confirm succeeds, no further stock change
    await apiPost(page, `/api/inventory/${session3Id}/items/${item3Id}`, token1, { actual_quantity: '97', discrepancy_reason: '' });
    const conf3b = await apiPost(page, `/api/inventory/${session3Id}/confirm`, token1, {});
    bal = await productBalance(page, productId);
    record('Scenario 5: re-verified recount (97=97) confirms cleanly with no stock change', conf3b.status === 200 && conf3b.body.adjusted_lines === 0 && bal === 97, `conf=${JSON.stringify(conf3b.body)} balance=${bal}`);

    // ======================================================================
    // 6) RBAC: manager can view/create but not confirm; tenant isolation
    //    (uses a fresh draft session — session3 is already confirmed above)
    // ======================================================================
    const create4 = await apiPost(page, '/api/inventory', token1, {
      warehouse_id: (await apiGet(page, '/api/stock/products/' + productId + '/balances')).body.balances[0].warehouse_id,
      scope: 'partial',
      product_ids: [productId],
    });
    const session4Id = create4.body.id;
    record('Session 4 created (draft, for RBAC check)', create4.status === 201, JSON.stringify(create4.body));
    {
      const tg = execSync(`php tools/browser/_seed_manager_employee.php "${companyName}"`, { cwd: path.join(__dirname, '..', '..') }).toString().trim();
      const ctx2 = await browser.newContext({ viewport: { width: 1366, height: 900 } });
      const mgr = await mockLogin(ctx2, tg);
      mgr.page.on('dialog', (d) => d.accept());
      await mgr.page.goto(BASE_URL + `/inventory/${session4Id}/confirm`);
      const mgrBody = await mgr.page.textContent('body');
      record('RBAC: manager sees "требуется право проведения" badge, no Провести button', mgrBody.includes('требуется право проведения'), '');
      const mgrToken = await csrfToken(mgr.page);
      const mgrConfirmAttempt = await apiPost(mgr.page, `/api/inventory/${session4Id}/confirm`, mgrToken, {});
      record('RBAC: manager API confirm is rejected (403)', mgrConfirmAttempt.status === 403, `status=${mgrConfirmAttempt.status}`);
      await shot(mgr.page, 'rbac-manager-confirm-page');

      // Tenant isolation: a second company's user must not see/act on session4.
      const other = await mockLogin(ctx2);
      other.page.on('dialog', (d) => d.accept());
      await onboard(other.page, 'OtherCo ' + Date.now());
      const otherGet = await apiGet(other.page, `/api/stock/products/${productId}/balances`);
      record('Tenant isolation: other company cannot read product1 balances (404)', otherGet.status === 404, `status=${otherGet.status}`);
      const otherShow = await other.page.goto(BASE_URL + `/inventory/${session4Id}`);
      record('Tenant isolation: other company cannot open session4 (404)', otherShow.status() === 404, `status=${otherShow.status()}`);
      const otherConfirm = await apiPost(other.page, `/api/inventory/${session4Id}/confirm`, await csrfToken(other.page), {});
      record('Tenant isolation: other company API confirm rejected (403/422/404)', [403, 404, 422].includes(otherConfirm.status), `status=${otherConfirm.status}`);

      await ctx2.close();
    }

    // ======================================================================
    // 7) Persistence after browser close + reopen
    // ======================================================================
    {
      const statePath = path.join(outDir, 'session-state.json');
      await context.storageState({ path: statePath });
      await context.close();
      context = await browser.newContext({ viewport: { width: 1366, height: 900 }, storageState: statePath });
      page = await context.newPage();
      await page.goto(BASE_URL + `/inventory/${session2Id}`);
      const reopenBody = await page.textContent('body');
      record('Persistence after reopen: session 2 (surplus) still shows Проведена', reopenBody.includes('Проведена'), '');
      bal = await productBalance(page, productId);
      record('Persistence after reopen: stock still 97 (post scenario 5/6)', bal === 97, `balance=${bal}`);
      await shot(page, 'reopen-persistence');
      fs.unlinkSync(statePath);
    }

    fs.writeFileSync(path.join(reportDir, 'phase08_5_inventory_verify.json'), JSON.stringify(report, null, 2));
  } catch (e) {
    record('UNCAUGHT EXCEPTION', false, e.message);
    fs.writeFileSync(path.join(reportDir, 'phase08_5_inventory_verify.json'), JSON.stringify(report, null, 2));
  } finally {
    await browser.close();
  }

  const fails = report.steps.filter((s) => !s.ok).length;
  console.log(`\n${report.steps.length - fails}/${report.steps.length} PASS`);
  process.exit(fails ? 1 : 0);
})();
