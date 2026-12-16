#!/usr/bin/env node
/**
 * Hotfix verify: bottom-nav "+" FAB restore, invoice product-picker immediate
 * list + search + pagination, and full invoice-creation flow start-to-finish.
 * Scratch DB only, real Chrome.
 */
const { chromium } = require('playwright-core');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const HEADLESS = String(process.env.HEADLESS || 'true') !== 'false';

if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) {
  console.error('REFUSING: BASE_URL must be local. Got: ' + BASE_URL);
  process.exit(2);
}

const outDir = path.join(__dirname, 'screenshots');
fs.mkdirSync(outDir, { recursive: true });

let n = 0;
let failed = 0;
function record(name, ok, detail) {
  n += 1;
  if (!ok) failed += 1;
  console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}` + (detail ? ' :: ' + String(detail).slice(0, 200) : ''));
}
async function shot(page, label) {
  await page.screenshot({ path: path.join(outDir, `hotfix-${String(n).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}

(async () => {
  const browser = await chromium.launch({ headless: HEADLESS, executablePath: fs.existsSync(CHROME_PATH) ? CHROME_PATH : undefined });
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();

  const tgId = 100000001 + Math.floor(Math.random() * 800000000);
  await page.goto(BASE_URL + '/dashboard');
  const login = await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(tgId) } });
  record('mock-login ok', login.ok(), login.status());
  await page.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(page.url())) {

    
    await page.fill('input[name="name"]', 'Hotfix Test Co');
    await page.fill('input[name="owner_name"]', 'Hotfix Owner');
    await page.fill('input[name="phone"]', '0900000099');
    await Promise.all([
      page.click('#onboardingSubmit'),
      page.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 }),
    ]);
    await page.goto(BASE_URL + '/dashboard');
  }
  record('on dashboard after onboarding', /\/dashboard/.test(page.url()), page.url());

  // Seed enough products to exercise pagination (>20).
  async function createProduct(name, price, stock) {
    await page.goto(BASE_URL + '/products/create');
    await page.fill('input[name="name"]', name);
    const priceInput = page.locator('input[name="sale_price"]');
    if (await priceInput.count()) await priceInput.fill(String(price));
    const stockInput = page.locator('input[name="stock_quantity"]');
    if (await stockInput.count()) await stockInput.first().fill(String(stock));
    await Promise.all([
      page.click('button[type=submit]'),
      page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}),
    ]);
  }

  for (let i = 1; i <= 22; i += 1) {
    await createProduct(`Товар Hotfix ${String(i).padStart(2, '0')}`, 10 + i, 50 + i);
  }
  const countAfterSeed = await page.evaluate(async () => {
    const r = await fetch('/api/products/search?q=Hotfix&page=2', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const items = await r.json();
    const total = r.headers.get('X-Total-Count');
    return { len: items.length, total };
  });
  record('seeded 22 products', countAfterSeed.total === '22', JSON.stringify(countAfterSeed));

  // ---- 1. Bottom-nav "+" FAB ----
  await page.goto(BASE_URL + '/dashboard');
  const fab = page.locator('.bn-fab');
  record('bn-fab present', await fab.count() === 1);
  const fabHref = await fab.getAttribute('href').catch(() => null);
  record('bn-fab points to /invoices/create', fabHref === '/invoices/create', fabHref);
  const iconSize = await page.locator('.bn-icon svg').first().evaluate((el) => getComputedStyle(el).width).catch(() => null);
  record('bn-icon enlarged (>=24px)', iconSize && parseFloat(iconSize) >= 24, iconSize);
  await shot(page, 'dashboard-nav');

  await Promise.all([
    page.click('.bn-fab'),
    page.waitForURL(/\/invoices\/create/, { timeout: 10000 }),
  ]);
  record('tap + navigates to /invoices/create', /\/invoices\/create/.test(page.url()), page.url());
  await shot(page, 'invoice-create-landed');

  // ---- 2. Product picker shows immediately, search, pagination ----
  await page.click('button:has-text("Новый клиент")');
  await page.fill('#newClientName', 'Hotfix Client');
  await page.fill('#newClientPhone', '0900000001');
  await Promise.all([
    page.click('button:has-text("Сохранить клиента")'),
    page.waitForTimeout(500),
  ]);
  record('client created and selected', await page.locator('#selectedClientName').innerText().then((t) => /Hotfix Client/.test(t)).catch(() => false));
  await page.click('.wiz-next');
  await page.waitForTimeout(300);
  await shot(page, 'after-client-step');

  const addProductBtn = page.locator('#toggleProductSearch');
  if (await addProductBtn.count()) {
    await addProductBtn.click();
    await page.waitForTimeout(600);
    const resultCountImmediate = await page.locator('#productResults .product-result').count();
    record('product list shows immediately with no typed query', resultCountImmediate > 0, resultCountImmediate);
    await shot(page, 'product-picker-immediate');

    await page.fill('#productSearch', 'Hotfix 01');
    await page.waitForTimeout(600);
    const searchResults = await page.locator('#productResults .product-result').count();
    record('search narrows results', searchResults >= 1 && searchResults <= 3, searchResults);

    await page.fill('#productSearch', '');
    await page.waitForTimeout(600);
    const hasLoadMore = await page.locator('#productLoadMore').count();
    record('pagination "Показать ещё" present for >20 products', hasLoadMore === 1, hasLoadMore);
    if (hasLoadMore) {
      const before = await page.locator('#productResults .product-result').count();
      await page.click('#productLoadMore');
      await page.waitForTimeout(600);
      const after = await page.locator('#productResults .product-result').count();
      record('load more appends additional products', after > before, `${before} -> ${after}`);
    }

    const firstPrice = await page.locator('#productResults .product-result .fw-700').first().innerText().catch(() => '');
    record('product price visible in list', /\d/.test(firstPrice), firstPrice);
    const firstStock = await page.locator('#productResults .product-result small').first().innerText().catch(() => '');
    record('product stock visible in list', /Остаток/.test(firstStock), firstStock);

    await page.locator('#productResults .product-result').first().click();
    await page.waitForTimeout(400);
    const cartCount = await page.locator('#cartItems .cart-row').count();
    record('clicking product adds it to cart', cartCount >= 1, cartCount);
    await shot(page, 'product-added-to-cart');

    // ---- 3. Complete the flow: payment + finish ----
    await page.click('.actions-row .btn-primary'); // goStep(3)
    await page.waitForTimeout(300);
    await page.click('button[data-mode="debt"]');
    const submitRes = await Promise.all([
      page.waitForResponse((r) => r.url().includes('/invoices') && r.request().method() === 'POST', { timeout: 10000 }).catch(() => null),
      page.click('#submitBtn'),
    ]);
    await page.waitForTimeout(800);
    const createdOk = submitRes[0] && submitRes[0].status() >= 200 && submitRes[0].status() < 400;
    record('invoice submit POST succeeds', !!createdOk, submitRes[0] ? submitRes[0].status() : 'no response seen');
    const doneVisible = await page.locator('#step4').isVisible().catch(() => false);
    record('wizard reaches step 4 (done)', doneVisible);
    await shot(page, 'invoice-done');
  } else {
    record('toggleProductSearch button found', false, 'not on step2 / selector missing');
  }

  await browser.close();
  console.log(`\n${n - failed}/${n} PASS`);
  process.exit(failed ? 1 : 0);
})().catch((e) => {
  console.error('FATAL', e);
  process.exit(1);
});
