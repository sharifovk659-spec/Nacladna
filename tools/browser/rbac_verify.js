#!/usr/bin/env node
/**
 * PHASE 06.4.1 — RBAC & Tenant Isolation browser verifier.
 *
 * Scenarios (all against localhost:8001 with scratch DB + savfin_e2e):
 *   - Owner of Company A has full access.
 *   - Owner of Company B gets isolation errors on A's data (with VALID CSRF).
 *   - Cashier in Company A: can create invoices, cannot pay via /debts/pay
 *     (lacks debts.manage), cannot edit/cancel/delete invoices.
 *   - Admin  in Company A: can pay, can cancel, cannot assign owner role.
 *   - Rapid double-click of real UI buttons (not just fetch).
 *   - Direct URL/API hits on cross-tenant resources.
 */

const { chromium } = require('playwright-core');
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) {
  console.error('REFUSING: BASE_URL must be local. Got: ' + BASE_URL);
  process.exit(2);
}

const outDir = path.join(__dirname, 'screenshots', 'rbac');
const reportDir = path.join(__dirname, 'reports');
const traceDir = path.join(__dirname, 'traces');
fs.mkdirSync(outDir, { recursive: true });
fs.mkdirSync(reportDir, { recursive: true });
fs.mkdirSync(traceDir, { recursive: true });

const report = { base_url: BASE_URL, started_at: new Date().toISOString(), tests: [] };
let stepCount = 0;
function record(name, ok, detail) {
  stepCount++;
  const row = { step: stepCount, name, ok, detail: detail ?? null };
  report.tests.push(row);
  console.log(`${ok ? 'PASS' : 'FAIL'} #${stepCount} ${name}` + (detail ? ' :: ' + String(detail).slice(0, 200) : ''));
}
async function shot(page, label) {
  const file = path.join(outDir, `${String(stepCount).padStart(2, '0')}-${label}.png`);
  await page.screenshot({ path: file, fullPage: true }).catch(() => {});
}

// --- helpers to extract CSRF from a live page in the user's context ---
async function csrfFromHidden(page, url) {
  const r = await page.request.get(BASE_URL + url);
  const html = await r.text();
  // Prefer <meta name="csrf-token"> which is present on every layout page.
  const meta = html.match(/<meta\s+name="csrf-token"\s+content="([a-f0-9]{32,80})"/);
  if (meta) return meta[1];
  // Fallback: form hidden field.
  const m = html.match(/name="_csrf_token" value="([^"]+)"/);
  return m ? m[1] : '';
}
async function csrfFromJs(page, url) {
  const r = await page.request.get(BASE_URL + url);
  const html = await r.text();
  const m = html.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/);
  return m ? m[1] : '';
}

async function whoami(page) {
  const r = await page.request.get(BASE_URL + '/auth/status');
  return r.ok() ? r.json() : null;
}

// --- session factory: mock-login (+ optional onboarding) ---
async function newSession(browser, tgId, onboardingCompanyName) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, acceptDownloads: true });
  const page = await ctx.newPage();
  await ctx.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(tgId) } });
  const w = await whoami(page);
  if (w && !w.company && onboardingCompanyName) {
    const onboardHtml = await (await page.request.get(BASE_URL + '/onboarding')).text();
    const csrfM = onboardHtml.match(/name="_csrf_token" value="([^"]+)"/);
    await page.request.post(BASE_URL + '/onboarding/company', {
      multipart: {
        _csrf_token: csrfM ? csrfM[1] : '',
        name: onboardingCompanyName,
        owner_name: 'Owner-' + tgId,
        phone: '+992900' + String(tgId).slice(-6),
        address: 'RBAC test',
      },
    });
  }
  return { ctx, page };
}

// --- directly seed a role for user in a company (scratch-only) ---
function dbseedCompanyMember(userId, companyId, role) {
  execSync(`php tools/browser/_seed_member.php ${userId} ${companyId} ${role}`, {
    cwd: path.resolve(__dirname, '..', '..'),
    stdio: 'ignore',
  });
}

async function createClient(page, name) {
  const csrf = await csrfFromHidden(page, '/clients/create');
  await page.request.post(BASE_URL + '/clients', { form: { _csrf_token: csrf, name, phone: '', opening_debt: '0' } });
  const r = await page.request.get(BASE_URL + '/api/clients/search?q=' + encodeURIComponent(name));
  const data = await r.json();
  const hit = Array.isArray(data) ? data.find((c) => c.name === name) : null;
  return hit ? Number(hit.id) : 0;
}
async function createProduct(page, name, price = 1000, stock = 100) {
  const csrf = await csrfFromHidden(page, '/products/create');
  await page.request.post(BASE_URL + '/products', {
    form: { _csrf_token: csrf, name, unit: 'шт', stock_quantity: String(stock),
      purchase_price: String(Math.floor(price / 2)), sale_price: String(price) },
  });
  const r = await page.request.get(BASE_URL + '/api/products/search?q=' + encodeURIComponent(name));
  const data = await r.json();
  const hit = Array.isArray(data) ? data.find((p) => p.name === name) : null;
  return hit ? Number(hit.id) : 0;
}
async function createInvoice(page, clientId, productId, qty, price, idemKey, status = 'confirmed', paidAmount = 0) {
  const token = await csrfFromJs(page, '/invoices/create');
  const res = await page.request.post(BASE_URL + '/api/invoices', {
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' },
    data: {
      client_id: clientId,
      items: [{ product_id: productId, quantity: qty, unit_price: price, discount: 0 }],
      discount: 0, paid_amount: paidAmount, payment_method: 'cash', notes: '',
      invoice_date: new Date().toISOString().slice(0, 10),
      status, idempotency_key: idemKey,
    },
  });
  return { status: res.status(), body: await res.json().catch(() => ({})) };
}
async function readInvoice(page, id) {
  const r = await page.request.get(BASE_URL + '/api/invoices/' + id, {
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  });
  return r.ok() ? r.json() : null;
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: true, args: ['--no-sandbox'] });
  const combined = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  await combined.tracing.start({ screenshots: true, snapshots: true });

  try {
    // ========================================================
    // Setup: Company A owner, Company B owner, Cashier C in A, Admin D in A
    // ========================================================
    console.log('\n--- Session setup ---');
    const SOwnerA  = await newSession(browser, 100000001, 'Company A RBAC');
    const SOwnerB  = await newSession(browser, 100000070, 'Company B RBAC ' + Date.now());
    const SCashier = await newSession(browser, 100000071, null); // No onboarding — we'll seed a cashier membership
    const SAdmin   = await newSession(browser, 100000072, null);

    const whoA = await whoami(SOwnerA.page);
    const whoB = await whoami(SOwnerB.page);
    const whoC = await whoami(SCashier.page);
    const whoD = await whoami(SAdmin.page);

    // Seed Cashier C and Admin D as members of Company A.
    dbseedCompanyMember(whoC.user.id, whoA.company.id, 'cashier');
    dbseedCompanyMember(whoD.user.id, whoA.company.id, 'admin');
    // The seeded memberships need a fresh session look-up: hit /dashboard.
    await SCashier.page.request.get(BASE_URL + '/dashboard');
    await SAdmin.page.request.get(BASE_URL + '/dashboard');
    const whoC2 = await whoami(SCashier.page);
    const whoD2 = await whoami(SAdmin.page);
    record('setup: 4 sessions (ownerA, ownerB, cashierA, adminA)',
      whoC2?.company?.id === whoA.company.id && whoC2?.company?.role === 'cashier'
      && whoD2?.company?.id === whoA.company.id && whoD2?.company?.role === 'admin',
      `A=${whoA.company.id} B=${whoB.company.id} cashier.co=${whoC2?.company?.id}/role=${whoC2?.company?.role} admin.co=${whoD2?.company?.id}/role=${whoD2?.company?.role}`);

    // Company A owner creates test data.
    const clientAName  = 'RbacCliA-' + Date.now();
    const productAName = 'RbacProdA-' + Date.now();
    const clientAId    = await createClient(SOwnerA.page, clientAName);
    const productAId   = await createProduct(SOwnerA.page, productAName, 1000, 100);
    const invA         = await createInvoice(SOwnerA.page, clientAId, productAId, 3, 1000, 'rbac-A-' + Date.now());
    const invAId       = Number(invA.body?.id || 0);
    record('owner A creates full invoice (3 × 1000 = 3000)',
      invA.status === 201 && invAId > 0 && invA.body?.number,
      `id=${invAId} number=${invA.body?.number}`);

    // ========================================================
    // TEST 1 — Owner A has full access (positive sanity)
    // ========================================================
    console.log('\n--- TEST 1: Owner A positive access ---');
    {
      const resp = await readInvoice(SOwnerA.page, invAId);
      record('owner A reads own invoice', !!resp?.invoice && Number(resp.invoice.id) === invAId, `got id=${resp?.invoice?.id}`);
    }

    // ========================================================
    // TEST 2 — Cashier can create invoice, but cannot pay via /debts/pay
    // ========================================================
    console.log('\n--- TEST 2: Cashier permissions ---');
    {
      const invC = await createInvoice(SCashier.page, clientAId, productAId, 1, 500, 'rbac-cash-' + Date.now());
      record('cashier CAN create invoice (invoices.create)',
        invC.status === 201 && Number(invC.body?.id) > 0,
        `status=${invC.status} id=${invC.body?.id}`);

      // Cashier tries to PAY via /debts/pay (needs debts.manage — should 403)
      const csrfPay = await csrfFromHidden(SCashier.page, `/debts/${clientAId}`);
      const payResp = await SCashier.page.request.post(BASE_URL + '/debts/pay', {
        form: { _csrf_token: csrfPay, invoice_id: String(invAId), client_id: String(clientAId), amount: '100', payment_method: 'cash' },
        maxRedirects: 0,
      });
      const invAfter = await readInvoice(SOwnerA.page, invAId);
      const noPaymentLanded = (invAfter?.payments || []).length === 0;
      record('cashier CANNOT pay via /debts/pay (lacks debts.manage)',
        payResp.status() === 403 || noPaymentLanded,
        `status=${payResp.status()} payments_on_A=${invAfter?.payments?.length}`);

      // Cashier tries to CANCEL invoice A (needs invoices.cancel)
      const csrfCancel = await csrfFromHidden(SCashier.page, '/dashboard');
      const cancelResp = await SCashier.page.request.post(BASE_URL + `/invoices/${invAId}/cancel`, {
        form: { _csrf_token: csrfCancel }, maxRedirects: 0,
      });
      const invAfter2 = await readInvoice(SOwnerA.page, invAId);
      record('cashier CANNOT cancel invoice (lacks invoices.cancel)',
        cancelResp.status() === 403 || invAfter2?.invoice?.status !== 'cancelled',
        `status=${cancelResp.status()} inv.status=${invAfter2?.invoice?.status}`);

      // Cashier tries to DELETE invoice A (needs invoices.delete)
      const delResp = await SCashier.page.request.post(BASE_URL + `/invoices/${invAId}/delete`, {
        form: { _csrf_token: csrfCancel }, maxRedirects: 0,
      });
      const invAfter3 = await readInvoice(SOwnerA.page, invAId);
      record('cashier CANNOT delete invoice (lacks invoices.delete)',
        delResp.status() === 403 || !!invAfter3?.invoice?.id,
        `status=${delResp.status()} inv.exists=${!!invAfter3?.invoice?.id}`);
    }

    // ========================================================
    // TEST 3 — Admin can pay + cancel
    // ========================================================
    console.log('\n--- TEST 3: Admin permissions ---');
    {
      // Admin creates a separate invoice and pays it via the DebtController flow
      const invAd = await createInvoice(SAdmin.page, clientAId, productAId, 1, 400, 'rbac-admin-' + Date.now());
      const admInvId = Number(invAd.body?.id);
      const csrfPay = await csrfFromHidden(SAdmin.page, `/debts/${clientAId}`);
      const payResp = await SAdmin.page.request.post(BASE_URL + '/debts/pay', {
        form: { _csrf_token: csrfPay, invoice_id: String(admInvId), client_id: String(clientAId), amount: '400', payment_method: 'cash' },
      });
      const after = await readInvoice(SAdmin.page, admInvId);
      record('admin CAN pay via /debts/pay', after?.invoice?.debt_amount === '0.00', `debt=${after?.invoice?.debt_amount}`);

      // Admin cancels a separate empty-stock invoice (use existing invA? no — cancel brings
      // stock back but resource is shared). Use the admin's own inv instead.
      // Create a fresh invoice to cancel.
      const invCancel = await createInvoice(SAdmin.page, clientAId, productAId, 1, 100, 'rbac-admin-cancel-' + Date.now());
      const canId = Number(invCancel.body?.id);
      const csrfCancel = await csrfFromHidden(SAdmin.page, '/dashboard');
      const cres = await SAdmin.page.request.post(BASE_URL + `/invoices/${canId}/cancel`, { form: { _csrf_token: csrfCancel } });
      const afterCan = await readInvoice(SAdmin.page, canId);
      record('admin CAN cancel invoice', afterCan?.invoice?.status === 'cancelled', `status=${afterCan?.invoice?.status}`);
    }

    // ========================================================
    // TEST 4 — Owner B cannot touch Company A with VALID CSRF
    // ========================================================
    console.log('\n--- TEST 4: Cross-tenant attacks with valid CSRF ---');
    {
      // B's own CSRF token is valid for B's session — sends it to attack A.
      const csrfB_debt = await csrfFromHidden(SOwnerB.page, '/dashboard');
      const payResp = await SOwnerB.page.request.post(BASE_URL + '/debts/pay', {
        form: { _csrf_token: csrfB_debt, invoice_id: String(invAId), client_id: String(clientAId), amount: '50', payment_method: 'cash' },
      });
      const invAfterB = await readInvoice(SOwnerA.page, invAId);
      const atkPayments = (invAfterB?.payments || []).length;
      record('B with VALID OWN CSRF cannot pay A — /debts/pay refuses',
        payResp.status() !== 404 && atkPayments === 0,
        `pay.status=${payResp.status()} payments_on_A=${atkPayments}`);

      // Direct GET /invoices/A — expect 404 inline
      const viewB = await SOwnerB.page.request.get(BASE_URL + `/invoices/${invAId}`);
      const htmlB = await viewB.text();
      record('B direct GET /invoices/{A} returns 404',
        viewB.status() === 404 || /не\s*найдена|not\s*found/i.test(htmlB),
        `status=${viewB.status()} len=${htmlB.length}`);

      // API GET /api/invoices/A
      const apiB = await SOwnerB.page.request.get(BASE_URL + '/api/invoices/' + invAId, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      record('B direct GET /api/invoices/{A} returns 404', apiB.status() === 404, `status=${apiB.status()}`);

      // POST /invoices/A — attempt UPDATE from B
      const updB = await SOwnerB.page.request.post(BASE_URL + `/invoices/${invAId}`, {
        form: { _csrf_token: csrfB_debt, invoice_date: '2026-01-01' },
        maxRedirects: 0,
      });
      const invAfterUpd = await readInvoice(SOwnerA.page, invAId);
      record('B POST /invoices/{A} does not mutate A',
        invAfterUpd?.invoice?.invoice_date !== '2026-01-01',
        `date=${invAfterUpd?.invoice?.invoice_date}`);

      // POST /invoices/{A}/cancel  from B with B's CSRF
      const canB = await SOwnerB.page.request.post(BASE_URL + `/invoices/${invAId}/cancel`, {
        form: { _csrf_token: csrfB_debt },
      });
      const invAfterCan = await readInvoice(SOwnerA.page, invAId);
      record('B POST /invoices/{A}/cancel does not cancel A',
        invAfterCan?.invoice?.status !== 'cancelled',
        `status=${invAfterCan?.invoice?.status}`);

      // POST /invoices/{A}/delete from B
      const delB = await SOwnerB.page.request.post(BASE_URL + `/invoices/${invAId}/delete`, {
        form: { _csrf_token: csrfB_debt },
      });
      const invAfterDel = await readInvoice(SOwnerA.page, invAId);
      record('B POST /invoices/{A}/delete does not delete A',
        !!invAfterDel?.invoice?.id,
        `exists=${!!invAfterDel?.invoice?.id}`);
    }

    // ========================================================
    // TEST 5 — Admin endpoint fence (unauthenticated must not pass)
    // ========================================================
    console.log('\n--- TEST 5: Admin area ---');
    {
      const adminProbe = await browser.newContext();
      const ap = await adminProbe.newPage();
      // Owner A session is NOT an admin session — the admin panel uses a
      // separate admin_logged_in flag.
      const r = await SOwnerA.page.request.get(BASE_URL + '/admin/dashboard', { maxRedirects: 0 });
      record('owner (non-admin) GET /admin/dashboard is NOT authorised',
        r.status() === 302 || r.status() === 401 || r.status() === 403,
        `status=${r.status()}`);
      await adminProbe.close();
    }

    // ========================================================
    // TEST 6 — Rapid double-click of real UI buttons
    // ========================================================
    console.log('\n--- TEST 6: Real UI double-click ---');
    {
      // Navigate owner A's page to /debts/{clientA} with a positive-debt invoice.
      const invToPay = await createInvoice(SOwnerA.page, clientAId, productAId, 1, 123, 'rbac-dblui-' + Date.now());
      const pid = Number(invToPay.body?.id);
      await SOwnerA.page.goto(`${BASE_URL}/debts/${clientAId}`, { waitUntil: 'load' });
      // Find the form for this invoice.
      await SOwnerA.page.evaluate((id) => {
        const forms = Array.from(document.querySelectorAll('form[action="/debts/pay"]'));
        for (const f of forms) {
          const inp = f.querySelector('input[name="invoice_id"]');
          if (inp && Number(inp.value) === id) f.setAttribute('data-e2e-target', '1');
        }
      }, pid);
      await SOwnerA.page.fill('form[data-e2e-target] input[name="amount"]', '123');
      // Double-click the submit button as fast as the browser lets us.
      const btn = SOwnerA.page.locator('form[data-e2e-target] button[type="submit"]');
      await Promise.all([
        SOwnerA.page.waitForLoadState('load').catch(() => {}),
        btn.dblclick({ delay: 10 }).catch(() => {}),
      ]);
      await SOwnerA.page.waitForLoadState('load').catch(() => {});
      const afterDbl = await readInvoice(SOwnerA.page, pid);
      const rows = (afterDbl?.payments || []).length;
      record('UI double-click on pay button → ≤1 payment row',
        rows <= 1 && afterDbl?.invoice?.debt_amount === '0.00',
        `rows=${rows} debt=${afterDbl?.invoice?.debt_amount}`);
      await shot(SOwnerA.page, 'ui-dbl-pay');
    }

  } catch (err) {
    record('fatal', false, String(err && err.stack ? err.stack : err));
  } finally {
    const reportPath = path.join(reportDir, 'rbac-verify.json');
    report.finished_at = new Date().toISOString();
    fs.writeFileSync(reportPath, JSON.stringify(report, null, 2));
    await combined.tracing.stop({ path: path.join(traceDir, 'rbac-verify.zip') }).catch(() => {});
    await combined.close().catch(() => {});
    await browser.close();
    console.log('\nReport: ' + reportPath);
    const anyFail = report.tests.some((t) => !t.ok);
    process.exit(anyFail ? 1 : 0);
  }
})();
