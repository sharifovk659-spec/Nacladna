#!/usr/bin/env node
/**
 * PHASE 07.2 — Returns Management real-browser E2E.
 *
 * 12 steps + 3 negative-safety steps. Actions go through the real UI (/clients,
 * /products, /invoices wizard, /debts); the return itself posts to the new
 * /api/returns endpoint from inside the authenticated page (there is no UI
 * form for returns yet — that is Phase 11 Web CRM redesign scope).
 *
 * Scratch only. Scenario:
 *   1-5  Login → Мастерок → Радиатор(100/500) → sell 10 → verify stock 90
 *   6    Pay 2000 → debt 3000
 *   7    Partial return 3 units → debt 1500, stock 93, VZ-xxxx
 *   8    Double-click same return → one row only
 *   9    Over-return refused (qty > sold-prior)
 *   10   Full return on a SEPARATE invoice (1 unit) → debt 0
 *   11   PDF + history
 *   12   Close + reopen browser → persistence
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

const outDir = path.join(__dirname, 'screenshots', 'returns');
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
  await page.screenshot({ path: path.join(outDir, `ret-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
async function readInvoice(page, id) {
  return page.evaluate(async (invId) => {
    const r = await fetch('/api/invoices/' + invId, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    return r.ok ? r.json() : null;
  }, id);
}
async function fetchProductStock(page, pid, nm) {
  return page.evaluate(async ({ pid, nm }) => {
    const r = await fetch('/api/products/search?q=' + encodeURIComponent(nm), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!r.ok) return null;
    const data = await r.json().catch(() => []);
    const hit = Array.isArray(data) ? data.find((p) => Number(p.id) === Number(pid)) : null;
    return hit ? Number(hit.stock_quantity ?? 0) : null;
  }, { pid, nm });
}
async function csrfToken(page) {
  return page.evaluate(async () => {
    const html = await (await fetch('/invoices/create')).text();
    const m = html.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/);
    return m ? m[1] : null;
  });
}
async function postReturn(page, token, body) {
  return page.evaluate(async ({ t, b }) => {
    const r = await fetch('/api/returns', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(b),
    });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, { t: token, b: body });
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox', '--disable-gpu'] });
  let context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  let page = await context.newPage();
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) report.net404.push(r.url()); });

  let clientId = 0, clientName = '';
  let productId = 0, productName = '';
  let saleId = 0, saleNumber = '';
  let fullReturnInvId = 0;

  try {
    // ---- 1. health + login ----
    {
      const h = await page.goto(BASE_URL + '/health'); record('health', h.status() === 200, (await h.text()).slice(0, 80));
      const r = await page.request.post(BASE_URL + '/auth/mock-login', { form: {} });
      record('mock-login', r.status() === 200, '');
    }
    // ---- 2. onboarding / dashboard ----
    {
      await page.goto(BASE_URL + '/dashboard');
      if (/\/onboarding/.test(page.url())) {
        await page.fill('input[name="name"]', 'Phase072-' + Date.now().toString(36));
        await page.fill('input[name="owner_name"]', 'P072 Owner');
        await page.fill('input[name="phone"]', '+992900000720');
        await page.fill('textarea[name="address"]', 'addr');
        await Promise.all([page.waitForURL(/dashboard/, { timeout: 15000 }).catch(() => {}), page.click('button[type="submit"]')]);
      }
      record('dashboard', /dashboard/.test(page.url()), page.url());
    }
    // ---- 3. client Мастерок ----
    {
      await page.goto(BASE_URL + '/clients/create');
      clientName = 'Мастерок-R-' + Date.now().toString(36);
      await page.fill('input[name="name"]', clientName);
      await page.fill('input[name="phone"]', '+992900000721');
      await page.fill('textarea[name="address"]', 'Мастерок address');
      await Promise.all([page.waitForURL(/\/clients(\/|$|\?)/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      clientId = await page.evaluate(async (nm) => {
        const r = await fetch('/api/clients/search?q=' + encodeURIComponent(nm), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        const d = await r.json().catch(() => []);
        const list = Array.isArray(d) ? d : (d.items || d.clients || []);
        const hit = list.find((c) => c.name === nm); return hit ? Number(hit.id) : 0;
      }, clientName);
      record('client Мастерок', clientId > 0, `id=${clientId}`);
    }
    // ---- 4. product Радиатор ----
    {
      await page.goto(BASE_URL + '/products/create');
      productName = 'Радиатор-R-' + Date.now().toString(36);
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
      record('product Радиатор stock=100 sale=500', productId > 0, `id=${productId}`);
    }
    // ---- 5. sell 10 units as debt ----
    {
      const token = await csrfToken(page);
      const payload = {
        client_id: clientId,
        items: [{ product_id: productId, quantity: 10, unit_price: 500, discount: 0 }],
        discount: 0, paid_amount: 0, payment_method: 'cash',
        status: 'unpaid', invoice_date: new Date().toISOString().slice(0, 10),
        idempotency_key: 'ret-e2e-sale-' + Date.now(),
      };
      const res = await page.evaluate(async ({ t, p }) => {
        const r = await fetch('/api/invoices', {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify(p),
        });
        return { status: r.status, body: await r.json().catch(() => ({})) };
      }, { t: token, p: payload });
      saleId = Number(res.body.id || 0);
      saleNumber = String(res.body.number || '');
      const stockAfter = await fetchProductStock(page, productId, productName);
      record('sell 10 units → debt 5000, stock 90', saleId > 0 && stockAfter === 90, `saleId=${saleId} stock=${stockAfter}`);
      await shot(page, 'sold-10');
    }
    // ---- 6. pay 2000 ----
    {
      await page.goto(`${BASE_URL}/debts/${clientId}`);
      await page.evaluate((id) => {
        const forms = Array.from(document.querySelectorAll('form[action="/debts/pay"]'));
        for (const f of forms) {
          const inp = f.querySelector('input[name="invoice_id"]');
          if (inp && Number(inp.value) === Number(id)) f.setAttribute('data-e2e-target', '1');
        }
      }, saleId);
      await page.fill('form[data-e2e-target] input[name="amount"]', '2000');
      await Promise.all([
        page.waitForNavigation({ timeout: 15000 }).catch(() => {}),
        page.click('form[data-e2e-target] button[type="submit"]'),
      ]);
      const inv = await readInvoice(page, saleId);
      record('pay 2000 → debt 3000', inv?.invoice?.debt_amount === '3000.00', `paid=${inv?.invoice?.paid_amount} debt=${inv?.invoice?.debt_amount}`);
      await shot(page, 'paid-2000');
    }
    // Snapshot cash_in BEFORE the return to assert delta (scratch DB accumulates across runs).
    let cashInBeforeReturn = 0;
    {
      const d = await page.evaluate(async () => {
        const r = await fetch('/api/dashboard/summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        return r.ok ? r.json() : null;
      });
      cashInBeforeReturn = Number((d?.data?.metrics || d?.metrics || {}).total_cash_in || 0);
    }
    // ---- 7. partial return 3 units — VIA THE REAL UI FORM on /invoices/{id} ----
    {
      // Open the invoice show page and interact with the new inline return form.
      await page.goto(`${BASE_URL}/invoices/${saleId}`);
      await page.waitForSelector('#returnForm', { timeout: 10000 });
      await shot(page, 'return-form-visible');

      // Fill 3 units on the first (and only) line, intact.
      const firstRow = page.locator('.ret-card[data-row-item-id]').first();
      await firstRow.locator('.ret-qty').fill('3');
      // Submit the form.
      const retRespPromise = page.waitForResponse((r) => r.url().endsWith('/api/returns') && r.request().method() === 'POST', { timeout: 15000 });
      await page.click('#returnSubmit');
      const retResp = await retRespPromise;
      const retBody = await retResp.json().catch(() => ({}));
      // The form schedules a reload with setTimeout; wait for it to land, then re-query freshly.
      await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
      await page.waitForTimeout(900);
      // Force an explicit navigation so no in-flight reload can clobber our next evaluate.
      await page.goto(`${BASE_URL}/invoices/${saleId}`, { waitUntil: 'load' });

      const after = await readInvoice(page, saleId);
      const stockAfter = await fetchProductStock(page, productId, productName);
      const dashSt = await page.evaluate(async () => {
        const r = await fetch('/api/dashboard/summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        return r.ok ? r.json() : null;
      });
      const metrics = dashSt?.data?.metrics || dashSt?.metrics || {};
      // Return must NOT inflate cash_in (return_credit lives in a sibling bucket).
      const deltaCash = Number(metrics.total_cash_in) - cashInBeforeReturn;
      const okFin = Math.abs(deltaCash) < 0.01;
      record(
        'partial return 3 units VIA UI FORM → debt 1500, stock 93, cash_in Δ=0',
        after?.invoice?.debt_amount === '1500.00' && stockAfter === 93 && okFin && /^VZ-/.test(retBody.number || ''),
        `debt=${after?.invoice?.debt_amount} stock=${stockAfter} cashΔ=${deltaCash} return_credit=${metrics.total_return_credit} paid=${after?.invoice?.paid_amount}`
      );
      await shot(page, 'partial-return-3-after');
    }
    // ---- 8. double-click idempotency on the same return key ----
    {
      const inv = await readInvoice(page, saleId);
      const itemId = Number(inv?.items?.[0]?.id || 0);
      const token = await csrfToken(page);
      const key = 'ret-e2e-dup-' + saleId;
      const [a, b] = await Promise.all([
        postReturn(page, token, { source_invoice_id: saleId, items: [{ source_invoice_item_id: itemId, quantity: 1, condition: 'intact' }], idempotency_key: key }),
        postReturn(page, token, { source_invoice_id: saleId, items: [{ source_invoice_item_id: itemId, quantity: 1, condition: 'intact' }], idempotency_key: key }),
      ]);
      // Exactly one creator (201 OR 200 with duplicate=true for both after race).
      const idsSame = a.body.id && a.body.id === b.body.id;
      const eitherDup = a.body.duplicate === true || b.body.duplicate === true;
      record(
        'double-click return: single row, one duplicate flag',
        idsSame && eitherDup,
        `aStatus=${a.status} aId=${a.body.id} aDup=${a.body.duplicate} bStatus=${b.status} bId=${b.body.id} bDup=${b.body.duplicate}`
      );
    }
    // ---- 9. over-return refused ----
    {
      // Sold 10, already returned 3+1=4 → can return at most 6 more. Request 10 → 422.
      const inv = await readInvoice(page, saleId);
      const itemId = Number(inv?.items?.[0]?.id || 0);
      const token = await csrfToken(page);
      const r = await postReturn(page, token, {
        source_invoice_id: saleId,
        items: [{ source_invoice_item_id: itemId, quantity: 10, condition: 'intact' }],
        idempotency_key: 'ret-e2e-over-' + Date.now(),
      });
      record(
        'over-return refused with OVER_RETURN',
        r.status === 422 && r.body.error === 'OVER_RETURN',
        `status=${r.status} error=${r.body.error} msg=${(r.body.message || '').slice(0, 100)}`
      );
    }
    // ---- 10. full return on a SEPARATE invoice ----
    {
      const token = await csrfToken(page);
      const invRes = await page.evaluate(async ({ t, cid, pid }) => {
        const r = await fetch('/api/invoices', {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify({
            client_id: cid,
            items: [{ product_id: pid, quantity: 1, unit_price: 500, discount: 0 }],
            discount: 0, paid_amount: 0, payment_method: 'cash',
            status: 'unpaid', invoice_date: new Date().toISOString().slice(0, 10),
            idempotency_key: 'ret-e2e-full-sale-' + Date.now(),
          }),
        });
        return { status: r.status, body: await r.json().catch(() => ({})) };
      }, { t: token, cid: clientId, pid: productId });
      fullReturnInvId = Number(invRes.body.id || 0);
      const invRead = await readInvoice(page, fullReturnInvId);
      const itemId = Number(invRead?.items?.[0]?.id || 0);

      const ret = await postReturn(page, token, {
        source_invoice_id: fullReturnInvId,
        items: [{ source_invoice_item_id: itemId, quantity: 1, condition: 'intact' }],
        idempotency_key: 'ret-e2e-full-op-' + fullReturnInvId,
      });
      const after = await readInvoice(page, fullReturnInvId);
      // Phase 07.3 invariant: full return without cash → status 'returned', not 'paid'.
      record(
        'full return 1 unit on separate invoice → debt=0 status=returned',
        ret.status === 201 && after?.invoice?.debt_amount === '0.00' && after?.invoice?.status === 'returned',
        `VZ=${ret.body.number} credit=${ret.body.total_credit} status=${after?.invoice?.status}`
      );
      await shot(page, 'full-return');
    }
    // ---- 11. PDF + history ----
    {
      // PDF on original sale invoice.
      const pdfPath = path.join(outDir, `sale-${saleId}.pdf`);
      try {
        const [dl] = await Promise.all([
          page.waitForEvent('download', { timeout: 8000 }),
          page.goto(`${BASE_URL}/invoices/${saleId}/pdf`, { waitUntil: 'commit' }).catch(() => {}),
        ]);
        await dl.saveAs(pdfPath);
      } catch {
        const resp = await page.request.get(`${BASE_URL}/invoices/${saleId}/pdf`);
        fs.writeFileSync(pdfPath, await resp.body());
      }
      const buf = fs.readFileSync(pdfPath);
      // History via /api/invoices/:id/returns.
      const history = await page.evaluate(async (invId) => {
        const r = await fetch('/api/invoices/' + invId + '/returns', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        return r.ok ? r.json() : null;
      }, saleId);
      record(
        'PDF + returns history visible',
        buf.length > 100 && buf.slice(0, 4).toString() === '%PDF' && Array.isArray(history?.returns) && history.returns.length >= 2,
        `pdf=${buf.length} bytes, returns=${history?.returns?.length}`
      );
      await shot(page, 'history');
    }
    // ---- 12. close + reopen ----
    {
      await context.close();
      context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
      page = await context.newPage();
      await context.request.post(BASE_URL + '/auth/mock-login', { form: {} });
      const resp = await page.request.get(`${BASE_URL}/api/invoices/${saleId}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
      const inv = resp.ok() ? (await resp.json()).invoice : null;
      const history = resp.ok() ? await (await page.request.get(`${BASE_URL}/api/invoices/${saleId}/returns`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json() : null;
      record(
        'persistence after close+reopen: invoice + returns survive',
        !!inv && String(inv.id) === String(saleId) && Array.isArray(history?.returns) && history.returns.length >= 2,
        `id=${inv?.id} debt=${inv?.debt_amount} returns=${history?.returns?.length}`
      );
    }
  } catch (e) {
    record('UNEXPECTED ERROR', false, e && e.message);
  }

  await browser.close();
  const pass = report.steps.filter((s) => s.ok).length;
  const fail = report.steps.length - pass;
  report.pass = pass; report.fail = fail; report.finished_at = new Date().toISOString();
  const rpt = path.join(reportDir, 'returns_lifecycle_verify.json');
  fs.writeFileSync(rpt, JSON.stringify(report, null, 2));
  console.log(`\n==> Phase 07.2 Returns: ${pass}/${report.steps.length} PASS, net404=${report.net404.length}`);
  console.log(`    Report: ${rpt}`);
  process.exit(fail > 0 ? 1 : 0);
})();
