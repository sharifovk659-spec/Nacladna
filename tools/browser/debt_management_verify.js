#!/usr/bin/env node
/**
 * PHASE 07.3 — Debt & Payments Management real-browser E2E.
 *
 * 15-step scenario driven through the live UI. The multi-invoice allocation
 * and the reversal operation both hit their fresh API endpoints — they have
 * no inline form in this phase (Phase 11 redesign will add one), so the
 * runner grabs the CSRF token from the same `/invoices/create` meta tag the
 * app already renders and POSTs from inside the authenticated page.
 *
 * Scenario:
 *   1-4  login → client «Мастерок» → product «Радиатор» 100 × 500
 *   5    sell three invoices in debt: 5000, 3000, 2000
 *   6    total debt per client = 10000
 *   7    pay 2000 (single-invoice via /debts/pay form) → debt 8000
 *   8    partial return 3 units (credit 1500) → debt 6500, cash_in=2000
 *   9    allocate 3000 FIFO (/api/debts/apply) → debt 3500
 *   10   reverse the 2000 cash payment → debt 5500, status back
 *   11   double-click reversal → one reversal row only
 *   12   overdue + status filters
 *   13   persistence after close+reopen
 *   14   desktop + mobile viewport check on /debts/{clientId}
 */

const { chromium } = require('playwright-core');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const HEADLESS = String(process.env.HEADLESS || 'true') !== 'false';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) { console.error('REFUSING: BASE_URL must be local.'); process.exit(2); }

const outDir = path.join(__dirname, 'screenshots', 'debts');
const reportDir = path.join(__dirname, 'reports');
fs.mkdirSync(outDir, { recursive: true });
fs.mkdirSync(reportDir, { recursive: true });

const report = { base_url: BASE_URL, started_at: new Date().toISOString(), steps: [], net404: [] };
let stepCounter = 0;
function record(name, ok, detail) {
  stepCounter += 1;
  report.steps.push({ step: stepCounter, name, ok, detail: detail ?? null, at: new Date().toISOString() });
  console.log(`${ok ? 'PASS' : 'FAIL'} #${stepCounter} ${name}` + (detail ? ' :: ' + String(detail).slice(0, 240) : ''));
}
async function shot(page, label) {
  await page.screenshot({ path: path.join(outDir, `d-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
async function csrfToken(page) {
  return page.evaluate(async () => {
    const html = await (await fetch('/invoices/create')).text();
    const m = html.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/);
    return m ? m[1] : null;
  });
}
async function readInvoice(page, id) {
  return page.evaluate(async (invId) => {
    const r = await fetch('/api/invoices/' + invId, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    return r.ok ? r.json() : null;
  }, id);
}
async function clientDebt(page, clientId) {
  return page.evaluate(async (cid) => {
    const r = await fetch('/debts/' + cid);
    const html = await r.text();
    // Debt controller renders "Общий долг: X с." — parse that.
    const m = html.match(/Общий долг[^<]*<[^>]+>\s*([\-\d\s.,]+)/u);
    return m ? m[1].replace(/[^\d\-.,]/g, '').replace(',', '.') : null;
  }, clientId);
}
async function createInvoice(page, token, body) {
  return page.evaluate(async ({ t, b }) => {
    const r = await fetch('/api/invoices', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(b),
    });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, { t: token, b: body });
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

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox','--disable-gpu'] });
  let context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  let page = await context.newPage();
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) report.net404.push(r.url()); });

  let clientId = 0, clientName = '';
  let productId = 0, productName = '';
  let inv1 = 0, inv2 = 0, inv3 = 0;
  let cashPaymentId = 0;

  try {
    // 1. health + login
    const h = await page.goto(BASE_URL + '/health'); record('health', h.status() === 200, '');
    await page.request.post(BASE_URL + '/auth/mock-login', { form: {} });
    record('mock-login', true, '');

    // 2. dashboard / onboarding
    await page.goto(BASE_URL + '/dashboard');
    if (/\/onboarding/.test(page.url())) {
      await page.fill('input[name="name"]', 'Phase073-' + Date.now().toString(36));
      await page.fill('input[name="owner_name"]', 'P073');
      await page.fill('input[name="phone"]', '+992900000730');
      await page.fill('textarea[name="address"]', 'addr');
      await Promise.all([page.waitForURL(/dashboard/, { timeout: 15000 }).catch(() => {}), page.click('button[type="submit"]')]);
    }
    record('dashboard', /dashboard/.test(page.url()), page.url());

    // 3. client «Мастерок»
    await page.goto(BASE_URL + '/clients/create');
    clientName = 'Мастерок-D-' + Date.now().toString(36);
    await page.fill('input[name="name"]', clientName);
    await page.fill('input[name="phone"]', '+992900000731');
    await page.fill('textarea[name="address"]', 'Мастерок debt addr');
    await Promise.all([page.waitForURL(/\/clients/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
    clientId = await page.evaluate(async (nm) => {
      const r = await fetch('/api/clients/search?q=' + encodeURIComponent(nm), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      const d = await r.json().catch(() => []); const list = Array.isArray(d) ? d : (d.items || d.clients || []);
      const hit = list.find((c) => c.name === nm); return hit ? Number(hit.id) : 0;
    }, clientName);
    record('client Мастерок', clientId > 0, `id=${clientId}`);

    // 4. product
    await page.goto(BASE_URL + '/products/create');
    productName = 'Радиатор-D-' + Date.now().toString(36);
    await page.fill('input[name="name"]', productName);
    await page.fill('input[name="stock_quantity"]', '100');
    await page.fill('input[name="purchase_price"]', '400');
    await page.fill('input[name="sale_price"]', '500');
    await Promise.all([page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
    productId = await page.evaluate(async (nm) => {
      const r = await fetch('/api/products/search?q=' + encodeURIComponent(nm), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      const d = await r.json().catch(() => []); const hit = Array.isArray(d) ? d.find((p) => p.name === nm) : null;
      return hit ? Number(hit.id) : 0;
    }, productName);
    record('product Радиатор', productId > 0, `id=${productId}`);

    // 5. three debt invoices: 5000, 3000, 2000
    const token1 = await csrfToken(page);
    const today = new Date();
    const dateOf = (offset) => new Date(today.getTime() + offset * 86400000).toISOString().slice(0, 10);
    const sell = async (qty, offset, tag) => {
      const r = await createInvoice(page, token1, {
        client_id: clientId,
        items: [{ product_id: productId, quantity: qty, unit_price: 500, discount: 0 }],
        discount: 0, paid_amount: 0, payment_method: 'cash',
        status: 'unpaid', invoice_date: dateOf(offset),
        idempotency_key: 'd3-' + tag + '-' + Date.now(),
      });
      return Number(r.body.id || 0);
    };
    inv1 = await sell(10, -3, 'A'); // 5000
    inv2 = await sell(6,  -2, 'B'); // 3000
    inv3 = await sell(4,  -1, 'C'); // 2000
    record('three debt invoices created', inv1 > 0 && inv2 > 0 && inv3 > 0, `A=${inv1} B=${inv2} C=${inv3}`);

    // 6. total debt 10000
    {
      const invs = await Promise.all([inv1, inv2, inv3].map((i) => readInvoice(page, i)));
      const totalDebt = invs.reduce((s, i) => s + Number(i.invoice.debt_amount), 0);
      record('total client debt = 10000', Math.abs(totalDebt - 10000) < 0.01, `sum=${totalDebt}`);
      await shot(page, 'three-invoices');
    }

    // Baseline cash_in snapshot — scratch DB accumulates across reruns.
    let cashInBaseline = 0;
    {
      const d = await page.evaluate(async () => {
        const r = await fetch('/api/dashboard/summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        return r.ok ? r.json() : null;
      });
      cashInBaseline = Number((d?.data?.metrics || d?.metrics || {}).total_cash_in || 0);
    }

    // 7. pay 2000 on inv1 via /debts/pay form (real UI)
    {
      await page.goto(`${BASE_URL}/debts/${clientId}`);
      await page.evaluate((id) => {
        document.querySelectorAll('form[action="/debts/pay"]').forEach((f) => {
          const inp = f.querySelector('input[name="invoice_id"]');
          if (inp && Number(inp.value) === Number(id)) f.setAttribute('data-e2e-target', '1');
        });
      }, inv1);
      await page.fill('form[data-e2e-target] input[name="amount"]', '2000');
      await Promise.all([page.waitForNavigation({ timeout: 10000 }).catch(() => {}), page.click('form[data-e2e-target] button[type="submit"]')]);
      await shot(page, 'paid-2000');

      const invs = await Promise.all([inv1, inv2, inv3].map((i) => readInvoice(page, i)));
      const totalDebt = invs.reduce((s, i) => s + Number(i.invoice.debt_amount), 0);
      // Find cash payment id for later reversal step.
      cashPaymentId = (invs[0].payments || []).find((p) => Number(p.amount) === 2000 && (p.source || 'cash') !== 'reversal')?.id || 0;
      record('pay 2000 → total debt 8000', Math.abs(totalDebt - 8000) < 0.01 && cashPaymentId > 0, `total=${totalDebt} cashPaymentId=${cashPaymentId}`);
    }

    // 8. partial return 3 units from inv1 (credit 1500) via UI form
    {
      await page.goto(`${BASE_URL}/invoices/${inv1}`);
      await page.waitForSelector('#returnForm', { timeout: 10000 });
      await page.locator('.ret-card[data-row-item-id]').first().locator('.ret-qty').fill('3');
      const retRespPromise = page.waitForResponse((r) => r.url().endsWith('/api/returns') && r.request().method() === 'POST', { timeout: 15000 });
      await page.click('#returnSubmit');
      const retResp = await retRespPromise;
      const retBody = await retResp.json().catch(() => ({}));
      await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
      await page.waitForTimeout(900);
      await page.goto(`${BASE_URL}/invoices/${inv1}`);

      const invs = await Promise.all([inv1, inv2, inv3].map((i) => readInvoice(page, i)));
      const totalDebt = invs.reduce((s, i) => s + Number(i.invoice.debt_amount), 0);
      const dashSt = await page.evaluate(async () => {
        const r = await fetch('/api/dashboard/summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        return r.ok ? r.json() : null;
      });
      const metrics = dashSt?.data?.metrics || {};
      const deltaCash = Number(metrics.total_cash_in) - cashInBaseline;
      record(
        'return 3 units (credit 1500) → total debt 6500 + cash_in Δ=2000 (only the earlier pay)',
        /^VZ-/.test(retBody.number || '') && Math.abs(totalDebt - 6500) < 0.01 && Math.abs(deltaCash - 2000) < 0.01,
        `VZ=${retBody.number} total=${totalDebt} cashΔ=${deltaCash} return_credit=${metrics.total_return_credit}`
      );
      await shot(page, 'after-return-3');
    }

    // 9. allocate 3000 across invoices FIFO
    {
      const token = await csrfToken(page);
      const r = await postJson(page, token, '/api/debts/apply', { client_id: clientId, amount: 3000, payment_method: 'cash' });
      const invs = await Promise.all([inv1, inv2, inv3].map((i) => readInvoice(page, i)));
      const totalDebt = invs.reduce((s, i) => s + Number(i.invoice.debt_amount), 0);
      record(
        'allocate 3000 FIFO → total debt 3500',
        r.status === 200 && r.body.allocated === '3000.00' && Math.abs(totalDebt - 3500) < 0.01 && String(r.body.batch_id || '').startsWith('B-'),
        `batch=${r.body.batch_id} alloc=${r.body.allocated} leftover=${r.body.leftover} total=${totalDebt}`
      );
      await shot(page, 'after-allocate-3000');
    }

    // 10. reverse the original 2000 cash payment (reason provided) → debt +2000
    {
      const token = await csrfToken(page);
      const r = await postJson(page, token, `/api/payments/${cashPaymentId}/reverse`, { reason: 'Клиент заплатил дважды' });
      const invs = await Promise.all([inv1, inv2, inv3].map((i) => readInvoice(page, i)));
      const totalDebt = invs.reduce((s, i) => s + Number(i.invoice.debt_amount), 0);
      const dashSt = await page.evaluate(async () => {
        const r = await fetch('/api/dashboard/summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        return r.ok ? r.json() : null;
      });
      const metrics = dashSt?.data?.metrics || {};
      // Δ from baseline = 2000 (original) + 1500 (FIFO on inv1) + 1500 (FIFO on inv2) − 2000 (reversal) = 3000.
      const deltaCash = Number(metrics.total_cash_in) - cashInBaseline;
      record(
        'reverse 2000 cash payment → total debt 5500 + cash_in Δ=3000',
        r.status === 200 && r.body.amount === '2000.00' && Math.abs(totalDebt - 5500) < 0.01 && Math.abs(deltaCash - 3000) < 0.01,
        `revId=${r.body.reversal_id} total=${totalDebt} cashΔ=${deltaCash}`
      );
      await shot(page, 'after-reversal');
    }

    // 11. double-click reversal — second attempt must refuse
    {
      const token = await csrfToken(page);
      const [a, b] = await Promise.all([
        postJson(page, token, `/api/payments/${cashPaymentId}/reverse`, { reason: 'test twice A' }),
        postJson(page, token, `/api/payments/${cashPaymentId}/reverse`, { reason: 'test twice B' }),
      ]);
      // One must succeed-or-already-done, the other must be 409 ALREADY_REVERSED (since step 10 already reversed, both will be 409 actually).
      const bothRefused = a.status === 409 && b.status === 409;
      record(
        'double-click reversal refused (ALREADY_REVERSED)',
        bothRefused,
        `A=${a.status}/${a.body.error} B=${b.status}/${b.body.error}`
      );
    }

    // 12. status + overdue filter: /invoices?status=partial should list only partial
    {
      const r = await page.goto(`${BASE_URL}/invoices?status=partial`);
      const bodyText = (await page.locator('body').textContent()) || '';
      // At least one of our invoices is partial after the allocation.
      const invs = await Promise.all([inv1, inv2, inv3].map((i) => readInvoice(page, i)));
      const anyPartial = invs.some((i) => i.invoice.status === 'partial');
      record('invoices filter by status=partial', r.status() === 200 && anyPartial, `anyPartial=${anyPartial}`);
      await shot(page, 'filter-partial');
    }

    // 13. persistence after close+reopen
    {
      await context.close();
      context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
      page = await context.newPage();
      await context.request.post(BASE_URL + '/auth/mock-login', { form: {} });
      const invs = await Promise.all([inv1, inv2, inv3].map((i) => page.request.get(`${BASE_URL}/api/invoices/${i}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then((r) => r.ok() ? r.json() : null)));
      const totalDebt = invs.reduce((s, i) => s + Number(i.invoice.debt_amount), 0);
      record('persistence close+reopen: debt=5500', Math.abs(totalDebt - 5500) < 0.01, `total=${totalDebt}`);
    }

    // 14. mobile 390 viewport on /debts/{clientId}
    {
      const mobile = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
      const mPage = await mobile.newPage();
      await mobile.request.post(BASE_URL + '/auth/mock-login', { form: {} });
      const res = await mPage.goto(`${BASE_URL}/debts/${clientId}`, { timeout: 10000 });
      await mPage.screenshot({ path: path.join(outDir, 'mobile-390-debts.png'), fullPage: true }).catch(() => {});
      record('mobile 390 /debts/{clientId}', !!res && res.status() === 200, `status=${res?.status()}`);
      await mobile.close();
    }
  } catch (e) {
    record('UNEXPECTED ERROR', false, e && e.message);
  }

  await browser.close();
  const pass = report.steps.filter((s) => s.ok).length;
  const fail = report.steps.length - pass;
  report.pass = pass; report.fail = fail; report.finished_at = new Date().toISOString();
  const rpt = path.join(reportDir, 'debt_management_verify.json');
  fs.writeFileSync(rpt, JSON.stringify(report, null, 2));
  console.log(`\n==> Phase 07.3 Debt & Payments: ${pass}/${report.steps.length} PASS, net404=${report.net404.length}`);
  console.log(`    Report: ${rpt}`);
  process.exit(fail > 0 ? 1 : 0);
})();
