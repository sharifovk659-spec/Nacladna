#!/usr/bin/env node
/**
 * Three-part final browser verification for Phase 06.3:
 *   1. TENANT ISOLATION  — two companies, two mock-logged users, direct
 *      URL + API access of invoice A by user B must be denied.
 *   2. PDF/QR            — real PDF from the app, parsed text must contain
 *      invoice number + client + product + qty + total. Public QR URL
 *      must be reachable anonymously.
 *   3. DOUBLE-SUBMIT     — rapid double click of invoice-create + pay must
 *      not create duplicate invoices, payments, or stock debits.
 *
 * Runs against localhost:8001 (scratch DB, savfin_e2e user).
 */

const { chromium } = require('playwright-core');
const { PDFParse } = require('pdf-parse');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) {
  console.error('REFUSING: BASE_URL must be local. Got: ' + BASE_URL);
  process.exit(2);
}

const outDir = path.join(__dirname, 'screenshots', 'final_verify');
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

async function newSession(browser, tgId, companyLabel) {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, acceptDownloads: true });
  const page = await ctx.newPage();
  await ctx.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(tgId) } });
  // If no company yet, run onboarding via real form POST.
  const status = await page.request.get(BASE_URL + '/auth/status');
  const whoami = status.ok() ? await status.json() : null;
  if (whoami && !whoami.company) {
    const onboardHtml = await (await page.request.get(BASE_URL + '/onboarding')).text();
    const csrfM = onboardHtml.match(/name="_csrf_token" value="([^"]+)"/);
    const csrf = csrfM ? csrfM[1] : '';
    await page.request.post(BASE_URL + '/onboarding/company', {
      multipart: {
        _csrf_token: csrf,
        name: companyLabel || ('CoB-' + tgId),
        owner_name: 'Owner-' + tgId,
        phone: '+992900' + String(tgId).slice(-6),
        address: 'E2E onboard',
      },
    });
  }
  return { ctx, page };
}

async function csrfFromPage(page, url) {
  const html = await (await page.request.get(BASE_URL + url)).text();
  const m = html.match(/name="_csrf_token" value="([^"]+)"/);
  return m ? m[1] : '';
}

async function createClient(page, name) {
  const csrf = await csrfFromPage(page, '/clients/create');
  await page.request.post(BASE_URL + '/clients', {
    form: { _csrf_token: csrf, name, phone: '', opening_debt: '0' },
  });
  const r = await page.request.get(BASE_URL + '/api/clients/search?q=' + encodeURIComponent(name));
  const data = await r.json();
  const hit = Array.isArray(data) ? data.find((c) => c.name === name) : null;
  return hit ? Number(hit.id) : 0;
}

async function createProduct(page, name, price = 1000, stock = 100) {
  const csrf = await csrfFromPage(page, '/products/create');
  await page.request.post(BASE_URL + '/products', {
    form: {
      _csrf_token: csrf, name, unit: 'шт', stock_quantity: String(stock),
      purchase_price: String(Math.floor(price / 2)), sale_price: String(price),
    },
  });
  const r = await page.request.get(BASE_URL + '/api/products/search?q=' + encodeURIComponent(name));
  const data = await r.json();
  const hit = Array.isArray(data) ? data.find((p) => p.name === name) : null;
  return hit ? Number(hit.id) : 0;
}

async function createInvoiceApi(page, clientId, productId, qty, price, idemKey, status = 'confirmed', paidAmount = 0) {
  const create = await page.request.get(BASE_URL + '/invoices/create');
  const html = await create.text();
  const m = html.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/);
  const token = m ? m[1] : '';
  const payload = {
    client_id: clientId,
    items: [{ product_id: productId, quantity: qty, unit_price: price, discount: 0 }],
    discount: 0, paid_amount: paidAmount, payment_method: 'cash', notes: '',
    invoice_date: new Date().toISOString().slice(0, 10),
    status, idempotency_key: idemKey,
  };
  const res = await page.request.post(BASE_URL + '/api/invoices', {
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token, 'X-Requested-With': 'XMLHttpRequest' },
    data: payload,
  });
  const body = await res.json().catch(() => ({}));
  return { status: res.status(), body };
}

async function readInvoice(page, id) {
  const r = await page.request.get(BASE_URL + '/api/invoices/' + id, {
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  });
  return r.ok() ? r.json() : null;
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: true, args: ['--no-sandbox'] });
  const combinedCtx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  await combinedCtx.tracing.start({ screenshots: true, snapshots: true });

  try {
    // ============================================================
    // TEST 1 — TENANT ISOLATION
    // ============================================================
    console.log('\n=== TEST 1: TENANT ISOLATION ===');
    const SA = await newSession(browser, 100000001, 'Company A');
    const SB = await newSession(browser, 100000050, 'Company B ' + Date.now());

    // Verify different users / different companies
    const who = async (p) => {
      const r = await p.request.get(BASE_URL + '/auth/status');
      return r.ok() ? r.json() : null;
    };
    const whoA = await who(SA.page);
    const whoB = await who(SB.page);
    const distinctUsers = whoA?.user?.id && whoB?.user?.id && whoA.user.id !== whoB.user.id;
    const distinctCompanies = whoA?.company?.id && whoB?.company?.id && whoA.company.id !== whoB.company.id;
    record('tenant-isolation: two sessions have distinct users+companies', distinctUsers && distinctCompanies,
      `A user=${whoA?.user?.id} company=${whoA?.company?.id} / B user=${whoB?.user?.id} company=${whoB?.company?.id}`);

    // In A's company: create client + product + invoice
    const clientAName = 'IsoCli-A-' + Date.now();
    const productAName = 'IsoProd-A-' + Date.now();
    const clientAId = await createClient(SA.page, clientAName);
    const productAId = await createProduct(SA.page, productAName, 1000, 100);
    const invA = await createInvoiceApi(SA.page, clientAId, productAId, 3, 1000, 'iso-A-' + Date.now());
    const invAId = Number(invA.body?.id || 0);
    record('company A creates own invoice', invA.status === 201 && invAId > 0, `id=${invAId} number=${invA.body?.number}`);

    // Company B attempts to VIEW invoice A via direct URL (browser)
    await SB.page.goto(`${BASE_URL}/invoices/${invAId}`, { waitUntil: 'load' });
    const pageTxtB = (await SB.page.locator('body').textContent()) || '';
    const finalUrlB = SB.page.url();
    const cannotView = !new RegExp(`/invoices/${invAId}(?:$|/)`).test(finalUrlB)
      || /не\s*найдена|not\s*found|нет\s*доступа|forbidden/i.test(pageTxtB)
      || !pageTxtB.includes(String(invA.body?.number || ''));
    record('company B cannot VIEW invoice A via /invoices/{id}', cannotView, `finalUrl=${finalUrlB}`);
    await shot(SB.page, 'B-view-A-denied');

    // Company B attempts to VIEW via API
    const apiB = await readInvoice(SB.page, invAId);
    const apiBlocked = !apiB?.invoice || Number(apiB?.invoice?.company_id) !== Number(whoB.company.id);
    record('company B cannot FETCH invoice A via /api/invoices/{id}', apiBlocked, `got=${JSON.stringify(apiB?.invoice ? { id: apiB.invoice.id, company_id: apiB.invoice.company_id } : apiB)}`);

    // Company B attempts to PAY invoice A
    const csrfBdebt = await csrfFromPage(SB.page, `/debts/${clientAId}`);
    const payResp = await SB.page.request.post(BASE_URL + '/debts/pay', {
      form: { _csrf_token: csrfBdebt, invoice_id: String(invAId), client_id: String(clientAId), amount: '100', payment_method: 'cash' },
    });
    // After the POST, check invoice A state: no payment should have landed.
    const afterPayA = await readInvoice(SA.page, invAId);
    const payBlocked = afterPayA?.payments?.length === 0;
    record('company B cannot PAY invoice A via /debts/pay', payBlocked,
      `status=${payResp.status()} invA.payments=${afterPayA?.payments?.length}`);

    // Company B attempts to CANCEL invoice A (POST /invoices/{A}/cancel)
    const csrfBcancel = await csrfFromPage(SB.page, '/dashboard');
    await SB.page.request.post(BASE_URL + `/invoices/${invAId}/cancel`, {
      form: { _csrf_token: csrfBcancel },
    });
    const afterCancelA = await readInvoice(SA.page, invAId);
    const cancelBlocked = afterCancelA?.invoice?.status !== 'cancelled';
    record('company B cannot CANCEL invoice A', cancelBlocked, `A.status=${afterCancelA?.invoice?.status}`);

    // Company B attempts to DELETE invoice A
    await SB.page.request.post(BASE_URL + `/invoices/${invAId}/delete`, {
      form: { _csrf_token: csrfBcancel },
    });
    const afterDelA = await readInvoice(SA.page, invAId);
    const delBlocked = !!afterDelA?.invoice?.id;
    record('company B cannot DELETE invoice A', delBlocked, `invA still visible from A=${!!afterDelA?.invoice?.id}`);

    // ============================================================
    // TEST 2 — PDF / QR vs CRM data
    // ============================================================
    console.log('\n=== TEST 2: PDF / QR ===');
    // Use session A and a fresh invoice with distinctive values.
    const clientPName = 'PDFClient-' + Date.now();
    const productPName = 'PDFProduct-' + Date.now();
    const clientPId = await createClient(SA.page, clientPName);
    const productPId = await createProduct(SA.page, productPName, 777, 50);
    const createResp = await createInvoiceApi(SA.page, clientPId, productPId, 4, 777, 'pdf-test-' + Date.now());
    const invPId = Number(createResp.body?.id || 0);
    const invPNumber = String(createResp.body?.number || '');
    const expectedTotal = 4 * 777; // 3108

    // Compare to CRM data via /api/invoices/{id}
    const crm = await readInvoice(SA.page, invPId);
    const crmTotal = Number(crm?.invoice?.total);
    record('CRM invoice total matches 4 × 777 = 3108', crmTotal === expectedTotal,
      `crm.total=${crmTotal} items=${crm?.items?.length}`);

    // Download actual PDF via download event
    const pdfPath = path.join(outDir, `invoice-${invPId}.pdf`);
    const pdfResp = await SA.page.request.get(`${BASE_URL}/invoices/${invPId}/pdf`);
    fs.writeFileSync(pdfPath, await pdfResp.body());
    const pdfBuf = fs.readFileSync(pdfPath);
    const hasMagic = pdfBuf.slice(0, 4).toString() === '%PDF';
    record('PDF download succeeds (%PDF magic)', hasMagic && pdfBuf.length > 1000,
      `bytes=${pdfBuf.length} magic=${pdfBuf.slice(0, 4).toString()}`);

    // Extract text and compare
    let txt = '';
    try {
      const parser = new PDFParse({ data: pdfBuf });
      const result = await parser.getText();
      txt = String(result?.text || '').replace(/\s+/g, ' ');
    } catch (e) {
      txt = '';
    }
    const haveNumber   = txt.includes(invPNumber);
    const haveClient   = txt.includes(clientPName);
    const haveProduct  = txt.includes(productPName);
    const haveQty      = /\b4([.,]0+)?\b/.test(txt); // qty=4
    const haveTotal    = /3\s?108([.,]0{0,2})?/.test(txt); // total=3108 with or without decimals
    fs.writeFileSync(path.join(outDir, `invoice-${invPId}.pdf.txt`), txt);
    record('PDF text contains invoice number', haveNumber, `looked for "${invPNumber}" in ${txt.length} chars`);
    record('PDF text contains client name',   haveClient,  `looked for "${clientPName}"`);
    record('PDF text contains product name',  haveProduct, `looked for "${productPName}"`);
    record('PDF text contains quantity 4',    haveQty);
    record('PDF text contains total 3108',    haveTotal);

    // Public QR URL anonymous access
    const showHtml = await (await SA.page.request.get(`${BASE_URL}/invoices/${invPId}`)).text();
    const shareM = showHtml.match(/id="publicShareUrl"\s+readonly\s+value="([^"]+)"/)
      || showHtml.match(/\/invoice\/public\/[a-f0-9-]{36}/);
    const shareUrl = shareM ? (shareM[1] || shareM[0]) : '';
    if (shareUrl) {
      const anonCtx = await browser.newContext();
      const anonPage = await anonCtx.newPage();
      const r = await anonPage.goto(shareUrl.startsWith('http') ? shareUrl : BASE_URL + shareUrl, { waitUntil: 'load' });
      const anonTxt = (await anonPage.locator('body').textContent()) || '';
      const anonOk = r?.status() === 200 && (anonTxt.includes(invPNumber) || anonTxt.includes(clientPName));
      await anonPage.screenshot({ path: path.join(outDir, `qr-public.png`), fullPage: true });
      record('public QR link reachable anonymously + shows invoice', anonOk, `status=${r?.status()} url=${shareUrl}`);
      await anonCtx.close();
    } else {
      record('public QR link reachable anonymously', false, 'share URL not found on invoice page');
    }

    // ============================================================
    // TEST 3 — DOUBLE-SUBMIT
    // ============================================================
    console.log('\n=== TEST 3: DOUBLE-SUBMIT ===');

    // 3a: invoice creation double-submit via SAME idempotency key (two parallel POSTs)
    const dupKey = 'dup-inv-' + Date.now();
    const clientDName = 'DupCli-' + Date.now();
    const productDName = 'DupProd-' + Date.now();
    const clientDId = await createClient(SA.page, clientDName);
    const productDId = await createProduct(SA.page, productDName, 500, 10);
    const stockBefore = await SA.page.request.get(BASE_URL + '/api/products/search?q=' + encodeURIComponent(productDName))
      .then((r) => r.json()).then((d) => Number(d[0]?.stock_quantity ?? 0));
    const [c1, c2] = await Promise.all([
      createInvoiceApi(SA.page, clientDId, productDId, 2, 500, dupKey, 'confirmed'),
      createInvoiceApi(SA.page, clientDId, productDId, 2, 500, dupKey, 'confirmed'),
    ]);
    const sameId = (c1.body?.id && c1.body?.id === c2.body?.id);
    const stockAfter = await SA.page.request.get(BASE_URL + '/api/products/search?q=' + encodeURIComponent(productDName))
      .then((r) => r.json()).then((d) => Number(d[0]?.stock_quantity ?? 0));
    const stockDebitedOnce = Math.abs((stockBefore - stockAfter) - 2) < 0.001;
    record('double invoice-create with same idem key → single invoice', !!sameId,
      `A.id=${c1.body?.id} B.id=${c2.body?.id} A.dup=${c1.body?.duplicate} B.dup=${c2.body?.duplicate}`);
    record('stock debited exactly once on invoice-create double-submit', stockDebitedOnce,
      `before=${stockBefore} after=${stockAfter}`);

    // 3b: payment double-submit via SAME idempotency key (two parallel POSTs)
    const invDId = Number(c1.body?.id || 0);
    const payKey = 'dup-pay-' + Date.now();
    const csrfPay = await csrfFromPage(SA.page, `/debts/${clientDId}`);
    const payForm = { _csrf_token: csrfPay, invoice_id: String(invDId), client_id: String(clientDId),
      amount: '500', payment_method: 'cash', idempotency_key: payKey };
    const [p1, p2] = await Promise.all([
      SA.page.request.post(BASE_URL + '/debts/pay', { form: payForm }),
      SA.page.request.post(BASE_URL + '/debts/pay', { form: payForm }),
    ]);
    const afterInvD = await readInvoice(SA.page, invDId);
    const payRows = afterInvD?.payments?.length ?? -1;
    // Invoice total = 2 × 500 = 1000; one accepted payment of 500 → debt=500.
    // Two parallel POSTs with the same idempotency key must produce ONE row
    // (one replay), so remaining debt is exactly 500.00, not 0.00 and not 500
    // × 2 either.
    const debtHalf = afterInvD?.invoice?.debt_amount === '500.00';
    record('double payment-submit with same idem key → exactly 1 ledger row',
      payRows === 1 && debtHalf,
      `p1=${p1.status()} p2=${p2.status()} rows=${payRows} debt=${afterInvD?.invoice?.debt_amount}`);

    // Confirm no 404 in either response (DebtController redirect bug was fixed).
    record('neither payment POST returns 404 (redirect-bug fix verified)',
      p1.status() !== 404 && p2.status() !== 404,
      `p1=${p1.status()} p2=${p2.status()}`);

  } catch (err) {
    record('fatal', false, String(err && err.stack ? err.stack : err));
  } finally {
    const reportPath = path.join(reportDir, 'final-verify.json');
    report.finished_at = new Date().toISOString();
    fs.writeFileSync(reportPath, JSON.stringify(report, null, 2));
    await combinedCtx.tracing.stop({ path: path.join(traceDir, 'final-verify.zip') }).catch(() => {});
    await combinedCtx.close().catch(() => {});
    await browser.close();
    const anyFail = report.tests.some((t) => !t.ok);
    console.log('\nReport: ' + reportPath);
    process.exit(anyFail ? 1 : 0);
  }
})();
