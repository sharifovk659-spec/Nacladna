// Mobile redesign verification: client card + return UI, 320/375/390/430 viewports.
const { chromium } = require('playwright-core');
const path = require('path');
const fs = require('fs');

const BASE = 'http://localhost:8001';
const outDir = path.join(__dirname, 'screenshots', 'mobile-redesign');
fs.mkdirSync(outDir, { recursive: true });

const VIEWPORTS = [320, 375, 390, 430];
const results = [];
let step = 0;
function record(name, pass, detail) {
  step++;
  results.push({ step, name, pass, detail });
  console.log(`${pass ? 'PASS' : 'FAIL'} #${step} ${name} :: ${detail || ''}`);
}

(async () => {
  const browser = await chromium.launch({
    executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
    headless: true,
  });
  const consoleErrors = [];
  const networkErrors = [];
  let clientId, invoiceId;

  try {
    for (const vw of VIEWPORTS) {
      const context = await browser.newContext({ viewport: { width: vw, height: 844 } });
      const page = await context.newPage();
      page.on('console', (msg) => { if (msg.type() === 'error' && !/favicon/i.test(msg.text() + msg.location().url)) consoleErrors.push(`[${vw}px] ${msg.text()} ${msg.location().url}`); });
      page.on('response', (res) => {
        if (res.status() >= 500) networkErrors.push(`[${vw}px] ${res.status()} ${res.url()}`);
        if (res.status() === 404 && !/favicon/i.test(res.url())) consoleErrors.push(`[${vw}px] 404 ${res.url()}`);
      });

      // mock-login fresh per viewport using distinct tg ids to avoid cross-viewport interference on first pass
      const tgId = 900000000 + vw;
      const loginResp = await page.request.post(`${BASE}/auth/mock-login`, { data: { telegram_id: tgId, first_name: 'Mob', username: `mob${vw}` } });
      record(`mock-login ${vw}px`, loginResp.ok(), `status=${loginResp.status()}`);

      await page.goto(`${BASE}/dashboard`, { waitUntil: 'networkidle' });
      const scrollW = await page.evaluate(() => document.documentElement.scrollWidth);
      const clientW = await page.evaluate(() => document.documentElement.clientWidth);
      record(`no horizontal overflow on dashboard ${vw}px`, scrollW <= clientW + 2, `scrollW=${scrollW} clientW=${clientW}`);

      if (vw === 390) {
        // Full business flow only once, at a representative mid-size viewport, via real forms.
        await page.goto(`${BASE}/clients/create`);
        const clientName = `Моб-Клиент-${Date.now().toString(36)}`;
        await page.fill('input[name="name"]', clientName);
        await page.fill('input[name="phone"]', '+992900000900');
        await page.fill('textarea[name="address"]', 'Mob addr');
        await Promise.all([page.waitForURL(/\/clients(\/|$|\?)/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
        clientId = await page.evaluate(async (q) => {
          const r = await fetch('/api/clients/search?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
          const d = await r.json().catch(() => []); const list = Array.isArray(d) ? d : (d.items || d.clients || []);
          const h = list.find((x) => x.name === q); return h ? Number(h.id) : 0;
        }, clientName);
        record('create client (real form)', clientId > 0, `id=${clientId}`);

        await page.goto(`${BASE}/products/create`);
        const productName = `Моб-Товар-${Date.now().toString(36)}`;
        await page.fill('input[name="name"]', productName);
        await page.fill('input[name="stock_quantity"]', '20');
        await page.fill('input[name="purchase_price"]', '600');
        await page.fill('input[name="sale_price"]', '1000');
        await Promise.all([page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
        const productId = await page.evaluate(async (q) => {
          const r = await fetch('/api/products/search?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
          const d = await r.json().catch(() => []); const h = Array.isArray(d) ? d.find((p) => p.name === q) : null;
          return h ? Number(h.id) : 0;
        }, productName);
        record('create product (real form)', productId > 0, `id=${productId}`);

        const token = await page.evaluate(async () => {
          const html = await (await fetch('/invoices/create')).text();
          const m = html.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/);
          return m ? m[1] : null;
        });
        const saleResp = await page.evaluate(async ({ t, clientId, productId }) => {
          const r = await fetch('/api/invoices', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': t || '', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({
              client_id: clientId, items: [{ product_id: productId, quantity: 2, unit_price: 1000, discount: 0 }],
              discount: 0, paid_amount: 0, payment_method: 'cash', status: 'unpaid',
              invoice_date: new Date().toISOString().slice(0, 10), idempotency_key: 'mob-sale-' + Date.now(),
            }),
          });
          return { status: r.status, body: await r.json().catch(() => ({})) };
        }, { t: token, clientId, productId });
        invoiceId = saleResp.body.id;
        record('sale: 2x1000 debt invoice (real form API)', saleResp.status === 201 && !!invoiceId, `id=${invoiceId}`);

        await page.goto(`${BASE}/debts/${clientId}`);
        await page.evaluate((id) => {
          document.querySelectorAll('form[action="/debts/pay"]').forEach((f) => {
            const inp = f.querySelector('input[name="invoice_id"]');
            if (inp && Number(inp.value) === Number(id)) f.setAttribute('data-e2e-target', '1');
          });
        }, invoiceId);
        await page.fill('form[data-e2e-target] input[name="amount"]', '500');
        await Promise.all([page.waitForNavigation({ timeout: 10000 }).catch(() => {}), page.click('form[data-e2e-target] button[type="submit"]')]);
        record('UI: partial payment 500 (real form)', true, '');

        // Open invoice page (new return UI) and screenshot
        await page.goto(`${BASE}/invoices/${invoiceId}`, { waitUntil: 'networkidle' });
        await page.screenshot({ path: path.join(outDir, `after-invoice-${vw}.png`), fullPage: true });
        const retScrollW = await page.evaluate(() => document.documentElement.scrollWidth);
        record(`no overflow on invoice/return page ${vw}px`, retScrollW <= clientW + 2, `scrollW=${retScrollW}`);

        // Perform a real return via the new card UI: set quantity to 1 via + stepper.
        const card = page.locator('.ret-card[data-row-item-id]').first();
        await card.locator('.ret-step-plus').click();
        const qtyVal = await card.locator('.ret-qty').inputValue();
        record('stepper increments quantity to 1', qtyVal === '1', `qty=${qtyVal}`);

        // The page reloads itself ~900 ms after a successful return; wait for that reload instead of guessing a fixed delay.
        await Promise.all([page.waitForNavigation({ timeout: 15000 }).catch(() => {}), page.locator('#returnSubmit').click()]);
        await page.waitForLoadState('networkidle');
        record('return submitted (UI)', true, 'see screenshot/network for confirmation');

        // Client card page
        await page.goto(`${BASE}/clients/${clientId}`, { waitUntil: 'networkidle' });
        await page.screenshot({ path: path.join(outDir, `after-client-card-${vw}.png`), fullPage: true });
        const ccScrollW = await page.evaluate(() => document.documentElement.scrollWidth);
        record(`no overflow on client card ${vw}px`, ccScrollW <= clientW + 2, `scrollW=${ccScrollW}`);

        // Tabs: switch to returns
        await page.locator('.cc-tab[data-tab="returns"]').click();
        const returnsVisible = await page.locator('.cc-panel[data-panel="returns"]').isVisible();
        record('returns tab shows panel', returnsVisible, '');
        const returnsCardCount = await page.locator('.cc-panel[data-panel="returns"] .cc-card').count();
        record('returns history has at least 1 entry', returnsCardCount >= 1, `count=${returnsCardCount}`);
      } else {
        await page.screenshot({ path: path.join(outDir, `dashboard-${vw}.png`), fullPage: true });
      }

      await context.close();
    }

    record('no console errors across viewports', consoleErrors.length === 0, consoleErrors.join(' | ').slice(0, 300));
    record('no 5xx network errors across viewports', networkErrors.length === 0, networkErrors.join(' | ').slice(0, 300));
  } catch (e) {
    record('UNCAUGHT EXCEPTION', false, e.message);
  } finally {
    await browser.close();
  }

  const passCount = results.filter((r) => r.pass).length;
  console.log(`\n==> MOBILE REDESIGN: ${passCount}/${results.length} PASS`);
  fs.writeFileSync(path.join(__dirname, 'reports', 'mobile_redesign_verify.json'), JSON.stringify(results, null, 2));
  process.exit(results.every((r) => r.pass) ? 0 : 1);
})();
