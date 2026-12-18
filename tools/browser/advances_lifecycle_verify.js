#!/usr/bin/env node
/**
 * PHASE 07.4 — Client Advances & Cash Refunds real-browser E2E.
 *
 * Scenarios:
 *   A — deposit advance → sell → allocate advance → invoice paid, no cash_in delta
 *   B — sell → full return with overflow_strategy=cash_refund + confirmer → REF-xxxx
 *   C — safety: refuse strategy still blocks overflow; no advance balance can go
 *       negative; concurrent allocation of one advance only wins once.
 *
 * Real browser (headless Chrome), real CSRF, real routes. Scratch DB only.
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

const outDir = path.join(__dirname, 'screenshots', 'advances');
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
  await page.screenshot({ path: path.join(outDir, `adv-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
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
    const r = await fetch(u, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(b),
    });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, { t: token, u: url, b: body });
}
async function getJson(page, url) {
  return page.evaluate(async (u) => {
    const r = await fetch(u, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, url);
}
async function dashCashIn(page) {
  const d = await page.evaluate(async () => {
    const r = await fetch('/api/dashboard/summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    return r.ok ? r.json() : null;
  });
  return Number((d?.data?.metrics || d?.metrics || {}).total_cash_in || 0);
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox', '--disable-gpu'] });
  const context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await context.newPage();
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) report.net404.push(r.url()); });

  let clientId = 0, productId = 0, productName = '', confirmerId = 0;

  try {
    // 1. login
    {
      const h = await page.goto(BASE_URL + '/health'); record('health', h.status() === 200);
      const r = await page.request.post(BASE_URL + '/auth/mock-login', { form: {} });
      record('mock-login primary', r.status() === 200);
    }
    // 2. dashboard / onboarding
    {
      await page.goto(BASE_URL + '/dashboard');
      if (/\/onboarding/.test(page.url())) {
        await page.fill('input[name="name"]', 'Phase074-' + Date.now().toString(36));
        await page.fill('input[name="owner_name"]', 'P074 Owner');
        await page.fill('input[name="phone"]', '+992900000740');
        await page.fill('textarea[name="address"]', 'addr');
        await Promise.all([page.waitForURL(/dashboard/, { timeout: 15000 }).catch(() => {}), page.click('button[type="submit"]')]);
      }
      record('dashboard', /dashboard/.test(page.url()), page.url());
    }
    // 3. Confirmer is injected via env (preflight PDO probe keeps this script out of DB).
    confirmerId = Number(process.env.CONFIRMER_USER_ID || 1);
    record('confirmer-user from env', confirmerId > 0, `confirmerId=${confirmerId}`);
    // 4. client
    {
      await page.goto(BASE_URL + '/clients/create');
      const nm = 'Клиент-074-' + Date.now().toString(36);
      await page.fill('input[name="name"]', nm);
      await page.fill('input[name="phone"]', '+992900000741');
      await page.fill('textarea[name="address"]', 'c');
      await Promise.all([page.waitForURL(/\/clients(\/|$|\?)/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      clientId = await page.evaluate(async (q) => {
        const r = await fetch('/api/clients/search?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        const d = await r.json().catch(() => []); const list = Array.isArray(d) ? d : (d.items || d.clients || []);
        const h = list.find((x) => x.name === q); return h ? Number(h.id) : 0;
      }, nm);
      record('client created', clientId > 0, `id=${clientId}`);
    }
    // 5. product
    {
      await page.goto(BASE_URL + '/products/create');
      productName = 'Насос-074-' + Date.now().toString(36);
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
      record('product Насос stock=50 sale=1000', productId > 0, `id=${productId}`);
    }

    // =========================================================================
    // SCENARIO A — deposit advance → sell → allocate → invoice paid
    // =========================================================================
    let advanceId = 0, invA = 0;
    {
      const token = await csrf(page);
      const dep = await postJson(page, token, '/api/advances', {
        client_id: clientId, amount: 2500, payment_method: 'cash', note: 'Scenario A deposit',
        idempotency_key: 'advA-dep-' + Date.now(),
      });
      advanceId = Number(dep.body.id || 0);
      record('A.1 deposit advance 2500', dep.status === 201 && advanceId > 0 && dep.body.remaining === '2500.00', `id=${advanceId} rem=${dep.body.remaining}`);
      await shot(page, 'A-deposit');
    }
    {
      const token = await csrf(page);
      const uniqKey = 'advA-dupkey-' + Date.now();
      const same = await postJson(page, token, '/api/advances', {
        client_id: clientId, amount: 2500, payment_method: 'cash', idempotency_key: uniqKey,
      });
      const dup = await postJson(page, token, '/api/advances', {
        client_id: clientId, amount: 2500, payment_method: 'cash', idempotency_key: uniqKey,
      });
      record('A.2 deposit idempotency: second request returns duplicate',
        same.status === 201 && dup.status === 200 && dup.body.duplicate === true && dup.body.id === same.body.id,
        `a=${same.body.id} b=${dup.body.id} dup=${dup.body.duplicate}`);
    }
    {
      const q = await getJson(page, `/api/clients/${clientId}/advances`);
      record('A.3 balance endpoint', q.status === 200 && Number(q.body.balance) >= 2500, `balance=${q.body.balance}`);
    }
    {
      // Sell 1 unit for 1000.
      const token = await csrf(page);
      const sale = await postJson(page, token, '/api/invoices', {
        client_id: clientId,
        items: [{ product_id: productId, quantity: 1, unit_price: 1000, discount: 0 }],
        discount: 0, paid_amount: 0, payment_method: 'cash', status: 'unpaid',
        invoice_date: new Date().toISOString().slice(0, 10),
        idempotency_key: 'advA-sale-' + Date.now(),
      });
      invA = Number(sale.body.id || 0);
      record('A.4 sell 1 unit (debt=1000)', sale.status === 201 && invA > 0, `id=${invA}`);
    }
    const cashBeforeAlloc = await dashCashIn(page);
    {
      const token = await csrf(page);
      const alloc = await postJson(page, token, `/api/advances/${advanceId}/allocate`, {
        invoice_id: invA, amount: 1000, idempotency_key: 'advA-alloc-' + Date.now(),
      });
      record('A.5 allocate 1000 from advance → invoice paid, advance remaining 1500',
        alloc.status === 201 && alloc.body.new_remaining === '1500.00' && alloc.body.invoice_status === 'paid',
        `rem=${alloc.body.new_remaining} invStatus=${alloc.body.invoice_status}`);
      await shot(page, 'A-allocate');
    }
    {
      const cashAfter = await dashCashIn(page);
      record('A.6 advance_use is ledger-only (cash_in Δ=0)',
        Math.abs(cashAfter - cashBeforeAlloc) < 0.01, `Δ=${cashAfter - cashBeforeAlloc}`);
    }
    {
      // Concurrent allocation of same advance for same invoice: second must be either idempotent-dup
      // or rejected (overpayment / insufficient). Invoice already paid, so overpayment is expected.
      const token = await csrf(page);
      const [r1, r2] = await Promise.all([
        postJson(page, token, `/api/advances/${advanceId}/allocate`, { invoice_id: invA, amount: 100, idempotency_key: 'advA-race-' + Date.now() }),
        postJson(page, token, `/api/advances/${advanceId}/allocate`, { invoice_id: invA, amount: 100, idempotency_key: 'advA-race-' + Date.now() + '2' }),
      ]);
      // Invoice is already paid so debt=0 — both should refuse with OVERPAYMENT.
      const bothRefuse = r1.status === 422 && r2.status === 422;
      record('A.7 safety: cannot over-allocate on a paid invoice',
        bothRefuse, `r1=${r1.status}/${r1.body.error} r2=${r2.status}/${r2.body.error}`);
    }

    // =========================================================================
    // SCENARIO B — return with overflow routed into cash refund
    // =========================================================================
    let invB = 0, retB = null;
    {
      const token = await csrf(page);
      // Sell 2 units paid in full (cash=2000) so debt=0.
      const sale = await postJson(page, token, '/api/invoices', {
        client_id: clientId,
        items: [{ product_id: productId, quantity: 2, unit_price: 1000, discount: 0 }],
        discount: 0, paid_amount: 2000, payment_method: 'cash', status: 'paid',
        invoice_date: new Date().toISOString().slice(0, 10),
        idempotency_key: 'advB-sale-' + Date.now(),
      });
      invB = Number(sale.body.id || 0);
      record('B.1 sell 2 units paid-in-full (debt=0)', sale.status === 201 && invB > 0, `id=${invB}`);
    }
    {
      const token = await csrf(page);
      // Find the invoice line id via /api/invoices/{id}
      const inv = await getJson(page, `/api/invoices/${invB}`);
      const items = inv.body?.items || inv.body?.invoice?.items || [];
      const itemId = Number(items[0]?.id || 0);

      const payload = {
        source_invoice_id: invB,
        items: [{ source_invoice_item_id: itemId, quantity: 1, condition: 'intact' }],
        overflow_strategy: 'cash_refund',
        refund_confirmed_by: confirmerId || 1,
        refund_reason: 'Клиент попросил наличный возврат (E2E)',
        refund_method: 'bank',
        idempotency_key: 'advB-ret-' + Date.now(),
      };
      const r = await postJson(page, token, '/api/returns', payload);
      retB = r;
      const okNum = /^REF-/.test(String(r.body.refund_number || ''));
      record('B.2 return 1 unit with cash_refund overflow → REF-xxxx',
        r.status === 201 && r.body.overflow_strategy === 'cash_refund' && r.body.overflow_amount === '1000.00' && okNum,
        `status=${r.status} REF=${r.body.refund_number} overflow=${r.body.overflow_amount}`);
      await shot(page, 'B-cash-refund');
    }
    {
      const token = await csrf(page);
      const inv = await getJson(page, `/api/invoices/${invB}`);
      const items = inv.body?.items || inv.body?.invoice?.items || [];
      const itemId = Number(items[0]?.id || 0);
      // Self-confirm must refuse.
      const r = await postJson(page, token, '/api/returns', {
        source_invoice_id: invB,
        items: [{ source_invoice_item_id: itemId, quantity: 1, condition: 'intact' }],
        overflow_strategy: 'cash_refund',
        refund_confirmed_by: 0,   // missing
        refund_reason: 'Self confirm attempt',
        idempotency_key: 'advB-self-' + Date.now(),
      });
      record('B.3 cash_refund without confirmer refused (422 REFUND_CONFIRMER_REQUIRED)',
        r.status === 422 && r.body.error === 'REFUND_CONFIRMER_REQUIRED', `status=${r.status} err=${r.body.error}`);
    }
    {
      // PHASE 10.1 — R-075 lifted: a cash refund is allowed only against the real till and debits it exactly once.
      const token = await csrf(page);
      const tillOf = (pg) => pg.evaluate(async () => {
        const h = await (await fetch('/finance')).text();
        const m = h.match(/data-testid="company-cash-balance">([^<]+)</);
        return m ? (m[1].replace(/[\s\u00a0]/g, '').match(/\d+(?:\.\d+)?/) || [null])[0] : null;
      });
      const tillBefore = await tillOf(page);
      const inv = await getJson(page, `/api/invoices/${invB}`);
      const items = inv.body?.items || inv.body?.invoice?.items || [];
      const itemId = Number(items[0]?.id || 0);
      const r = await postJson(page, token, '/api/returns', {
        source_invoice_id: invB,
        items: [{ source_invoice_item_id: itemId, quantity: 1, condition: 'intact' }],
        overflow_strategy: 'cash_refund',
        refund_confirmed_by: confirmerId || 1,
        refund_reason: 'E2E: trying physical cash payout',
        refund_method: 'cash',
        idempotency_key: 'advB-kassa-' + Date.now(),
      });
      const tillAfter = await tillOf(page);
      const refunded = Number(r.body.overflow_amount || 0);
      record('B.4 R-075 lifted: cash refund paid out of the till (201) and till debited by exactly the refund',
        r.status === 201 && refunded > 0 && Math.abs(Number(tillBefore) - Number(tillAfter) - refunded) < 0.005,
        `status=${r.status} till ${tillBefore}->${tillAfter} refund=${refunded} err=${r.body.error}`);
    }
    // =========================================================================
    // SCENARIO C — safety: refuse strategy still blocks overflow, no negatives
    // =========================================================================
    {
      const token = await csrf(page);
      // Sell another and pay in full.
      const sale = await postJson(page, token, '/api/invoices', {
        client_id: clientId,
        items: [{ product_id: productId, quantity: 1, unit_price: 1000, discount: 0 }],
        discount: 0, paid_amount: 1000, payment_method: 'cash', status: 'paid',
        invoice_date: new Date().toISOString().slice(0, 10),
        idempotency_key: 'advC-sale-' + Date.now(),
      });
      const invC = Number(sale.body.id || 0);
      const inv = await getJson(page, `/api/invoices/${invC}`);
      const itemId = Number((inv.body?.items || inv.body?.invoice?.items || [])[0]?.id || 0);

      const r = await postJson(page, token, '/api/returns', {
        source_invoice_id: invC,
        items: [{ source_invoice_item_id: itemId, quantity: 1, condition: 'intact' }],
        overflow_strategy: 'refuse',
        idempotency_key: 'advC-refuse-' + Date.now(),
      });
      record('C.1 overflow with strategy=refuse still blocks (CREDIT_EXCEEDS_DEBT)',
        r.status === 422 && r.body.error === 'CREDIT_EXCEEDS_DEBT', `status=${r.status} err=${r.body.error}`);
    }
    {
      // Balance never negative.
      const q = await getJson(page, `/api/clients/${clientId}/advances`);
      const bal = Number(q.body.balance || 0);
      record('C.2 client advance balance ≥ 0', bal >= 0, `balance=${bal}`);
    }
    {
      // Allocate more than remaining → refused.
      const token = await csrf(page);
      const r = await postJson(page, token, `/api/advances/${advanceId}/allocate`, { invoice_id: invA, amount: 99999 });
      record('C.3 allocate > remaining refused (INSUFFICIENT_ADVANCE/OVERPAYMENT)',
        r.status === 422 && (r.body.error === 'INSUFFICIENT_ADVANCE' || r.body.error === 'OVERPAYMENT'),
        `status=${r.status} err=${r.body.error}`);
    }
    {
      // Permissions probe: an anonymous session cannot post a cash refund.
      // Use Playwright's own request client (no document context needed).
      const anonCtx = await browser.newContext();
      const resp = await anonCtx.request.post(BASE_URL + '/api/cash-refunds', {
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        data: {},
      });
      const code = resp.status();
      await anonCtx.close();
      record('C.4 anonymous POST /api/cash-refunds rejected',
        code === 401 || code === 403 || code === 302 || code === 419, `status=${code}`);
    }
  } catch (e) {
    record('fatal: ' + e.message, false, String(e.stack || e).slice(0, 300));
  } finally {
    await browser.close();
    const net404 = report.net404.length;
    const passed = report.steps.filter((s) => s.ok).length;
    const total  = report.steps.length;
    report.finished_at = new Date().toISOString();
    report.summary = { passed, total, net404 };
    const reportPath = path.join(reportDir, 'advances_lifecycle_verify.json');
    fs.writeFileSync(reportPath, JSON.stringify(report, null, 2));
    console.log(`\n==> Phase 07.4 Advances & Refunds: ${passed}/${total} PASS, net404=${net404}`);
    console.log(`    Report: ${reportPath}`);
    process.exit(passed === total && net404 === 0 ? 0 : 1);
  }
})();
