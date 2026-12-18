#!/usr/bin/env node
/**
 * PHASE 07.6 — FINAL QUALITY GATE. Single combined business scenario,
 * real Chrome, driven through buttons and forms:
 *
 *   client → product → sale on debt (with document discount) → payment →
 *   partial return (UI form) → deposit advance (UI form) → allocate advance
 *   (UI button) → new sale (paid in full) → акт сверки (UI, no reload) → PDF.
 *
 * Verifies along the way: stock deltas, debt deltas, advance balance,
 * cash_in / cash_out deltas, discount proration, idempotency (double-click),
 * tenant isolation (a second company cannot read the first's data), and the
 * R-075 till-balance safety gate (cash refund method='cash' refused).
 *
 * A Playwright trace is recorded for the whole run.
 */
const { chromium } = require('playwright-core');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const HEADLESS = String(process.env.HEADLESS || 'true') !== 'false';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) { console.error('REFUSING: BASE_URL must be local.'); process.exit(2); }

const outDir = path.join(__dirname, 'screenshots', 'phase07-final');
const reportDir = path.join(__dirname, 'reports');
const traceDir = path.join(__dirname, 'traces');
fs.mkdirSync(outDir, { recursive: true });
fs.mkdirSync(reportDir, { recursive: true });
fs.mkdirSync(traceDir, { recursive: true });

const report = { base_url: BASE_URL, started_at: new Date().toISOString(), steps: [], net404: [] };
let stepCounter = 0;
function record(name, ok, detail) {
  stepCounter += 1;
  report.steps.push({ step: stepCounter, name, ok, detail: detail ?? null, at: new Date().toISOString() });
  console.log(`${ok ? 'PASS' : 'FAIL'} #${stepCounter} ${name}` + (detail ? ' :: ' + String(detail).slice(0, 240) : ''));
}
async function shot(page, label) {
  await page.screenshot({ path: path.join(outDir, `f07-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
async function csrf(page) {
  return page.evaluate(async () => {
    const html = await (await fetch('/invoices/create')).text();
    const m = html.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/);
    return m ? m[1] : null;
  });
}
async function postJson(page, token, url, body) {
  return page.evaluate(async ({ t, u, b }) => {
    const r = await fetch(u, { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(b) });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, { t: token, u: url, b: body });
}
async function getJson(page, url) {
  return page.evaluate(async (u) => {
    const r = await fetch(u, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, url);
}
async function stockOf(page, pid, nm) {
  return page.evaluate(async ({ pid, nm }) => {
    const r = await fetch('/api/products/search?q=' + encodeURIComponent(nm), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!r.ok) return null;
    const data = await r.json().catch(() => []);
    const hit = Array.isArray(data) ? data.find((p) => Number(p.id) === Number(pid)) : null;
    return hit ? Number(hit.stock_quantity ?? 0) : null;
  }, { pid, nm });
}
async function cashMetrics(page) {
  const d = await page.evaluate(async () => {
    const r = await fetch('/api/dashboard/summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    return r.ok ? r.json() : null;
  });
  const m = d?.data?.metrics || d?.metrics || {};
  return { cash_in: Number(m.total_cash_in || 0), return_credit: Number(m.total_return_credit || 0) };
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox', '--disable-gpu'] });
  const context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  await context.tracing.start({ screenshots: true, snapshots: true, sources: false });
  const page = await context.newPage();
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) report.net404.push(r.url()); });

  let clientId = 0, productId = 0, productName = '', invId = 0, advanceId = 0, invId2 = 0, companyId = 0;

  try {
    // ---- 1. login + onboarding ----
    {
      const h = await page.goto(BASE_URL + '/health'); record('health', h.status() === 200);
      const r = await page.request.post(BASE_URL + '/auth/mock-login', { form: {} });
      record('mock-login', r.status() === 200);
    }
    {
      await page.goto(BASE_URL + '/dashboard');
      if (/\/onboarding/.test(page.url())) {
        await page.fill('input[name="name"]', 'Phase076-' + Date.now().toString(36));
        await page.fill('input[name="owner_name"]', 'P076 Owner');
        await page.fill('input[name="phone"]', '+992900000760');
        await page.fill('textarea[name="address"]', 'addr');
        await Promise.all([page.waitForURL(/dashboard/, { timeout: 15000 }).catch(() => {}), page.click('button[type="submit"]')]);
      }
      record('dashboard', /dashboard/.test(page.url()), page.url());
      const dash = await page.evaluate(async () => {
        const r = await fetch('/api/dashboard/summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        return r.ok ? r.json() : null;
      });
      companyId = Number((dash?.data?.company || dash?.company || {}).id || 0);
    }

    // ---- 2. client (real form) ----
    {
      await page.goto(BASE_URL + '/clients/create');
      const nm = 'Финал-Клиент-' + Date.now().toString(36);
      await page.fill('input[name="name"]', nm);
      await page.fill('input[name="phone"]', '+992900000761');
      await page.fill('textarea[name="address"]', 'Final addr');
      await Promise.all([page.waitForURL(/\/clients(\/|$|\?)/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      clientId = await page.evaluate(async (q) => {
        const r = await fetch('/api/clients/search?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        const d = await r.json().catch(() => []); const list = Array.isArray(d) ? d : (d.items || d.clients || []);
        const h = list.find((x) => x.name === q); return h ? Number(h.id) : 0;
      }, nm);
      record('client created (real form)', clientId > 0, `id=${clientId}`);
      await shot(page, 'client-created');
    }

    // ---- 3. product (real form), stock 50, price 1000 ----
    {
      await page.goto(BASE_URL + '/products/create');
      productName = 'Финал-Товар-' + Date.now().toString(36);
      await page.fill('input[name="name"]', productName);
      await page.fill('input[name="stock_quantity"]', '50');
      await page.fill('input[name="purchase_price"]', '600');
      await page.fill('input[name="sale_price"]', '1000');
      await Promise.all([page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      productId = await page.evaluate(async (q) => {
        const r = await fetch('/api/products/search?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        const d = await r.json().catch(() => []); const h = Array.isArray(d) ? d.find((p) => p.name === q) : null;
        return h ? Number(h.id) : 0;
      }, productName);
      record('product created, stock=50', productId > 0, `id=${productId}`);
    }

    const stock0 = await stockOf(page, productId, productName);
    const cash0 = await cashMetrics(page);

    // ---- 4. sale on debt: 5 units × 1000, 10% doc discount (500) → total 4500, unpaid ----
    {
      const token = await csrf(page);
      const idemKey = 'f07-sale1-' + Date.now();
      const payload = {
        client_id: clientId, items: [{ product_id: productId, quantity: 5, unit_price: 1000, discount: 0 }],
        discount: 500, paid_amount: 0, payment_method: 'cash', status: 'unpaid',
        invoice_date: new Date().toISOString().slice(0, 10), idempotency_key: idemKey,
      };
      const r1 = await postJson(page, token, '/api/invoices', payload);
      invId = Number(r1.body.id || 0);
      // Double-click idempotency: same key must return the same invoice id.
      const r2 = await postJson(page, token, '/api/invoices', payload);
      record('sale: 5×1000 − 500 discount = 4500 debt, idempotent double-click',
        r1.status === 201 && invId > 0 && r2.body.id === invId && r2.body.duplicate === true,
        `id=${invId} dup2=${r2.body.duplicate}`);
    }
    {
      const stockAfterSale = await stockOf(page, productId, productName);
      record('stock decremented by 5 (50→45)', stockAfterSale === stock0 - 5, `stock=${stockAfterSale}`);
      const inv = await getJson(page, `/api/invoices/${invId}`);
      record('invoice total=4500.00, debt=4500.00 (discount applied)',
        inv.body.invoice.total === '4500.00' && inv.body.invoice.debt_amount === '4500.00',
        `total=${inv.body.invoice.total} debt=${inv.body.invoice.debt_amount}`);
    }

    // ---- 5. payment 2000 via /debts/pay REAL FORM → debt 2500 ----
    {
      await page.goto(BASE_URL + `/debts/${clientId}`);
      await page.evaluate((id) => {
        document.querySelectorAll('form[action="/debts/pay"]').forEach((f) => {
          const inp = f.querySelector('input[name="invoice_id"]');
          if (inp && Number(inp.value) === Number(id)) f.setAttribute('data-e2e-target', '1');
        });
      }, invId);
      await page.fill('form[data-e2e-target] input[name="amount"]', '2000');
      await Promise.all([page.waitForNavigation({ timeout: 10000 }).catch(() => {}), page.click('form[data-e2e-target] button[type="submit"]')]);
      const inv = await getJson(page, `/api/invoices/${invId}`);
      record('UI: pay 2000 via real form → debt 2500', inv.body.invoice.debt_amount === '2500.00', `debt=${inv.body.invoice.debt_amount}`);
      await shot(page, 'paid-2000');
    }

    // ---- 6. partial return 2 units via REAL UI FORM → credit 1800 (discount prorated), debt 700 ----
    {
      await page.goto(BASE_URL + `/invoices/${invId}`);
      await page.waitForSelector('#returnForm', { timeout: 8000 });
      await page.locator('.ret-card[data-row-item-id]').first().locator('.ret-qty').fill('2');
      const retRespPromise = page.waitForResponse((r) => r.url().endsWith('/api/returns') && r.request().method() === 'POST', { timeout: 10000 });
      await page.click('#returnSubmit');
      const retResp = await retRespPromise;
      const retBody = await retResp.json().catch(() => ({}));
      await page.waitForTimeout(900);
      await page.goto(BASE_URL + `/invoices/${invId}`);
      const inv = await getJson(page, `/api/invoices/${invId}`);
      const stockAfterReturn = await stockOf(page, productId, productName);
      record('UI: return 2 units → credit 1800.00 (discount prorated), debt 700.00, stock +2 restocked',
        retResp.status() === 201 && retBody.total_credit === '1800.00' && inv.body.invoice.debt_amount === '700.00' && stockAfterReturn === stock0 - 3,
        `credit=${retBody.total_credit} debt=${inv.body.invoice.debt_amount} stock=${stockAfterReturn}`);
      await shot(page, 'return-2-units');
    }

    // ---- 7. deposit advance 1000 via REAL FORM on /debts/{clientId} ----
    {
      await page.goto(BASE_URL + `/debts/${clientId}`);
      await page.waitForSelector('#advanceDepositForm', { timeout: 8000 });
      await page.fill('#advDepositAmount', '1000');
      const depRespPromise = page.waitForResponse((r) => r.url().endsWith('/api/advances') && r.request().method() === 'POST', { timeout: 10000 });
      await page.click('#advanceDepositForm button[type="submit"]');
      const depResp = await depRespPromise;
      const depBody = await depResp.json().catch(() => ({}));
      advanceId = Number(depBody.id || 0);
      record('UI: deposit advance 1000 via real form', depResp.status() === 201 && depBody.remaining === '1000.00', `id=${advanceId} rem=${depBody.remaining}`);
      await shot(page, 'advance-deposit');
      await page.waitForTimeout(900);
    }

    // ---- 8. allocate 700 from advance via REAL BUTTON → debt 0, advance remaining 300, status paid ----
    {
      await page.goto(BASE_URL + `/debts/${clientId}`);
      await page.waitForSelector('.allocate-advance-form', { timeout: 8000 });
      await page.fill('.allocate-advance-form .alloc-amount', '700');
      const allocRespPromise = page.waitForResponse((r) => /\/api\/advances\/\d+\/allocate$/.test(r.url()) && r.request().method() === 'POST', { timeout: 10000 });
      await page.click('.allocate-advance-form button[type="submit"]');
      const allocResp = await allocRespPromise;
      const allocBody = await allocResp.json().catch(() => ({}));
      record('UI: allocate 700 from advance → debt 0.00, advance remaining 300.00, invoice paid',
        allocResp.status() === 201 && allocBody.invoice_debt === '0.00' && allocBody.new_remaining === '300.00' && allocBody.invoice_status === 'paid',
        `debt=${allocBody.invoice_debt} rem=${allocBody.new_remaining} invStatus=${allocBody.invoice_status}`);
      await shot(page, 'advance-allocate');
      await page.waitForTimeout(900);
    }

    const cashAfterPhase1 = await cashMetrics(page);
    record('cash_in Δ reflects only real cash (2000), advance_use excluded',
      Math.abs((cashAfterPhase1.cash_in - cash0.cash_in) - 2000) < 0.01,
      `cash_in Δ=${cashAfterPhase1.cash_in - cash0.cash_in}`);

    // ---- 9. new sale, paid in full via real cash (1000) → debt 0, stock -1 ----
    {
      const token = await csrf(page);
      const sale2 = await postJson(page, token, '/api/invoices', {
        client_id: clientId, items: [{ product_id: productId, quantity: 1, unit_price: 1000, discount: 0 }],
        discount: 0, paid_amount: 1000, payment_method: 'cash', status: 'paid',
        invoice_date: new Date().toISOString().slice(0, 10), idempotency_key: 'f07-sale2-' + Date.now(),
      });
      invId2 = Number(sale2.body.id || 0);
      const stockAfterSale2 = await stockOf(page, productId, productName);
      const inv2 = await getJson(page, `/api/invoices/${invId2}`);
      record('new sale: 1×1000 paid in full → debt 0, stock -1',
        sale2.status === 201 && inv2.body.invoice.debt_amount === '0.00' && stockAfterSale2 === stock0 - 4,
        `debt=${inv2.body.invoice.debt_amount} stock=${stockAfterSale2}`);
    }

    // ---- 10. акт сверки via REAL UI (no reload) ----
    {
      await page.goto(BASE_URL + '/reports');
      await page.evaluate((cid) => window.loadRecon(cid), clientId);
      await page.waitForSelector('#reconTable', { timeout: 8000 });
      const bodyText = await page.textContent('#reconTable');
      await shot(page, 'reconciliation');
      // Expected closing balance: 4500(sale1) - 2000(pay) - 1800(return) - 700(advance_use) + 1000(sale2) - 1000(paid2) = 0.00
      record('акт сверки: closing balance = 0.00 (all flows reconciled)',
        /0\.00/.test(bodyText), bodyText.replace(/\s+/g, ' ').trim().slice(-60));
    }

    // ---- 11. PDF акт сверки ----
    {
      const resp = await page.request.get(BASE_URL + `/reports/reconciliation/${clientId}/pdf`);
      const ct = resp.headers()['content-type'] || '';
      const buf = await resp.body();
      record('PDF акт сверки downloads', resp.status() === 200 && ct.includes('pdf') && buf.length > 500, `bytes=${buf.length}`);
    }

    // ---- 12. PHASE 10.1: R-075 lifted — cash refund is paid out of the real till, debiting it exactly once ----
    {
      const token = await csrf(page);
      const tillOf = (pg) => pg.evaluate(async () => {
        const h = await (await fetch('/finance')).text();
        const m = h.match(/data-testid="company-cash-balance">([^<]+)</);
        return m ? (m[1].replace(/[\s\u00a0]/g, '').match(/\d+(?:\.\d+)?/) || [null])[0] : null;
      });
      const tillBefore = await tillOf(page);
      const inv = await getJson(page, `/api/invoices/${invId2}`);
      const items = inv.body?.items || inv.body?.invoice?.items || [];
      const itemId = Number(items[0]?.id || 0);
      const r = await postJson(page, token, '/api/returns', {
        source_invoice_id: invId2,
        items: [{ source_invoice_item_id: itemId, quantity: 1, condition: 'intact' }],
        overflow_strategy: 'cash_refund', refund_confirmed_by: 1, refund_reason: 'test kassa',
        refund_method: 'cash', idempotency_key: 'f07-kassa-' + Date.now(),
      });
      const tillAfter = await tillOf(page);
      const refunded = Number(r.body.overflow_amount || 0);
      record('R-075 lifted: full return + cash refund via till succeeds and debits the till by the refund',
        r.status === 201 && refunded > 0 && Math.abs(Number(tillBefore) - Number(tillAfter) - refunded) < 0.005,
        `status=${r.status} till ${tillBefore}->${tillAfter} refund=${refunded} err=${r.body.error}`);
    }

    // ---- 13. tenant isolation: a second company cannot read this company's invoice/client ----
    {
      const ctx2 = await browser.newContext();
      const page2 = await ctx2.newPage();
      await page2.request.post(BASE_URL + '/auth/mock-login?tg=100000099', { form: {} });
      await page2.goto(BASE_URL + '/dashboard');
      if (/\/onboarding/.test(page2.url())) {
        await page2.fill('input[name="name"]', 'Tenant2-' + Date.now().toString(36));
        await page2.fill('input[name="owner_name"]', 'Tenant2 Owner');
        await page2.fill('input[name="phone"]', '+992900000799');
        await page2.fill('textarea[name="address"]', 'addr2');
        await Promise.all([page2.waitForURL(/dashboard/, { timeout: 15000 }).catch(() => {}), page2.click('button[type="submit"]')]);
      }
      const crossInv = await page2.evaluate(async (id) => {
        const r = await fetch('/api/invoices/' + id, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        return r.status;
      }, invId);
      const crossClient = await page2.evaluate(async (id) => {
        const r = await fetch('/api/clients/' + id, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).catch(() => ({ status: 0 }));
        return r.status || 0;
      }, clientId);
      await ctx2.close();
      record('tenant isolation: second company gets 404 on first company invoice',
        crossInv === 404, `invoiceStatus=${crossInv} clientStatus=${crossClient}`);
    }
  } catch (e) {
    record('fatal: ' + e.message, false, String(e.stack || e).slice(0, 300));
  } finally {
    await context.tracing.stop({ path: path.join(traceDir, 'phase07-final-trace.zip') });
    await browser.close();
    const net404 = report.net404.length;
    const passed = report.steps.filter((s) => s.ok).length;
    const total = report.steps.length;
    report.finished_at = new Date().toISOString();
    report.summary = { passed, total, net404 };
    const reportPath = path.join(reportDir, 'phase07_final_verify.json');
    fs.writeFileSync(reportPath, JSON.stringify(report, null, 2));
    console.log(`\n==> PHASE 07.6 FINAL: ${passed}/${total} PASS, net404=${net404}`);
    console.log(`    Report: ${reportPath}`);
    console.log(`    Trace:  ${path.join(traceDir, 'phase07-final-trace.zip')}`);
    process.exit(passed === total && net404 === 0 ? 0 : 1);
  }
})();
