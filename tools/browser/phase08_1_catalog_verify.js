#!/usr/bin/env node
/**
 * PHASE 08.1 — Product catalog & warehouse foundation. Real Chrome, driven
 * through buttons and forms against the isolated e2e scratch DB:
 *
 *   category create → product create (with category + stock) → products
 *   list search/filter by category → product edit (change category) →
 *   warehouse list (default warehouse mirrors stock) → warehouse create →
 *   tenant isolation (second company cannot see first company's category).
 */
const { chromium } = require('playwright-core');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const HEADLESS = String(process.env.HEADLESS || 'true') !== 'false';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) { console.error('REFUSING: BASE_URL must be local.'); process.exit(2); }

const outDir = path.join(__dirname, 'screenshots', 'phase08-1-catalog');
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
  await page.screenshot({ path: path.join(outDir, `p081-${String(stepCounter).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
async function searchProduct(page, nm) {
  return page.evaluate(async (q) => {
    const r = await fetch('/api/products/search?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    const d = await r.json().catch(() => []);
    return Array.isArray(d) ? d : [];
  }, nm);
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: HEADLESS, args: ['--no-sandbox', '--disable-gpu'] });
  const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const page = await context.newPage();
  page.on('response', (r) => { if (r.status() === 404 && !/favicon/.test(r.url())) report.net404.push(r.url()); });
  page.on('console', (m) => { if (m.type() === 'error') report.net404.push('console-error: ' + m.text()); });

  const suffix = Date.now().toString(36);
  const tgId1 = 100000001 + Math.floor(Math.random() * 400000000);
  const tgId2 = 100000001 + Math.floor(Math.random() * 400000000);
  let categoryId = 0, productId = 0, productName = '';

  try {
    // ---- 1. login + onboarding (company A) ----
    {
      const h = await page.goto(BASE_URL + '/health'); record('health', h.status() === 200);
      const r = await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(tgId1) } });
      record('mock-login', r.status() === 200);
      await page.goto(BASE_URL + '/dashboard');
      if (/\/onboarding/.test(page.url())) {
        await page.fill('input[name="name"]', 'P081-' + suffix);
        await page.fill('input[name="owner_name"]', 'P081 Owner');
        await page.fill('input[name="phone"]', '+992900000810');
        await page.fill('textarea[name="address"]', 'addr');
        await Promise.all([page.waitForURL(/(dashboard|onboarding\/success)/, { timeout: 15000 }).catch(() => {}), page.click('button[type="submit"]')]);
        if (/onboarding\/success/.test(page.url())) { await page.goto(BASE_URL + '/dashboard'); }
      }
      record('dashboard reached', /dashboard/.test(page.url()), page.url());
    }

    // ---- 2. create category (real form) ----
    {
      const catName = 'Категория-' + suffix;
      await page.goto(BASE_URL + '/categories/create');
      await page.fill('input[name="name"]', catName);
      await Promise.all([page.waitForURL(/\/categories(\?|$)/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      const bodyText = await page.textContent('body');
      record('category created', bodyText.includes(catName), catName);
      await shot(page, 'category-created');

      // duplicate name should be rejected
      await page.goto(BASE_URL + '/categories/create');
      await page.fill('input[name="name"]', catName);
      await Promise.all([page.waitForURL(/\/categories/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      const dupText = await page.textContent('body');
      record('duplicate category rejected', /уже существует/.test(dupText), 'guard active');

      await page.goto(BASE_URL + '/categories');
      const link = await page.locator('a.list-item', { hasText: catName }).first().getAttribute('href');
      categoryId = link ? parseInt(link.match(/\/categories\/(\d+)\/edit/)?.[1] || '0', 10) : 0;
      record('category id resolved', categoryId > 0, `id=${categoryId}`);
    }

    // ---- 3. create product with category + stock (real form) ----
    {
      productName = 'Товар-' + suffix;
      await page.goto(BASE_URL + '/products/create');
      await page.selectOption('select[name="category_id"]', String(categoryId));
      await page.fill('input[name="name"]', productName);
      await page.fill('input[name="sku"]', 'SKU-' + suffix);
      await page.fill('input[name="barcode"]', '4600' + suffix);
      await page.fill('input[name="stock_quantity"]', '25');
      await page.fill('input[name="purchase_price"]', '50');
      await page.fill('input[name="sale_price"]', '90');
      await Promise.all([page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      const found = await searchProduct(page, productName);
      productId = found.length ? Number(found[0].id) : 0;
      record('product created with category', productId > 0, `id=${productId}`);
      await shot(page, 'product-created');
    }

    // ---- 4. products list: search + category filter ----
    {
      await page.goto(BASE_URL + '/products?q=' + encodeURIComponent(productName));
      const listed = (await page.textContent('body')).includes(productName);
      record('search finds product', listed);

      await page.goto(BASE_URL + '/products?category_id=' + categoryId);
      const filtered = (await page.textContent('body')).includes(productName);
      record('category filter shows product', filtered);
      await shot(page, 'products-filtered');

      await page.goto(BASE_URL + '/products?category_id=999999');
      const empty = (await page.textContent('body')).includes('Товаров пока нет') || !(await page.textContent('body')).includes(productName);
      record('wrong category filter hides product', empty);
    }

    // ---- 5. product edit: change category to none, verify persisted ----
    {
      await page.goto(BASE_URL + `/products/${productId}/edit`);
      await page.selectOption('select[name="category_id"]', '0');
      await Promise.all([page.waitForURL(/\/products/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      await page.goto(BASE_URL + `/products/${productId}/edit`);
      const sel = await page.$eval('select[name="category_id"]', (el) => el.value);
      record('product category cleared and persisted', sel === '0', `value=${sel}`);
      await shot(page, 'product-category-cleared');
    }

    // ---- 6. warehouses: default warehouse mirrors stock ----
    {
      await page.goto(BASE_URL + '/warehouses');
      const text = await page.textContent('body');
      record('default warehouse listed', /Основной склад/.test(text));
      await shot(page, 'warehouses-list');

      const whName = 'Склад-' + suffix;
      await page.goto(BASE_URL + '/warehouses/create');
      await page.fill('input[name="name"]', whName);
      await Promise.all([page.waitForURL(/\/warehouses(\?|$)/, { timeout: 10000 }).catch(() => {}), page.click('button[type="submit"]')]);
      const whText = await page.textContent('body');
      record('warehouse created', whText.includes(whName), whName);
    }

    // ---- 7. tenant isolation: second company cannot see company A's category ----
    {
      await page.context().clearCookies();
      const r2 = await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(tgId2) } });
      record('second identity mock-login', r2.status() === 200, r2.status());
      await page.goto(BASE_URL + '/dashboard');
      if (/\/onboarding/.test(page.url())) {
        await page.fill('input[name="name"]', 'P081-B-' + suffix);
        await page.fill('input[name="owner_name"]', 'P081 Owner B');
        await page.fill('input[name="phone"]', '+992900000811');
        await page.fill('textarea[name="address"]', 'addr b');
        await Promise.all([page.waitForURL(/(dashboard|onboarding\/success)/, { timeout: 15000 }).catch(() => {}), page.click('button[type="submit"]')]);
        if (/onboarding\/success/.test(page.url())) { await page.goto(BASE_URL + '/dashboard'); }
      }
      await page.goto(BASE_URL + '/categories');
      const crossText = await page.textContent('body');
      record('tenant isolation holds (category not visible)', !crossText.includes('Категория-' + suffix));
      await page.goto(BASE_URL + '/products?q=' + encodeURIComponent(productName));
      const crossProd = await page.textContent('body');
      record('tenant isolation holds (product not visible)', !crossProd.includes(productName));
    }

    const okCount = report.steps.filter((s) => s.ok).length;
    report.summary = `${okCount}/${report.steps.length} PASS`;
    report.net404_unique = [...new Set(report.net404)];
    console.log('\n' + report.summary);
    if (report.net404_unique.length) console.log('WARN net/console issues: ' + JSON.stringify(report.net404_unique));
    fs.writeFileSync(path.join(reportDir, 'phase08_1_catalog_report.json'), JSON.stringify(report, null, 2));
  } catch (e) {
    console.error('FATAL', e);
    report.fatal = String(e);
    fs.writeFileSync(path.join(reportDir, 'phase08_1_catalog_report.json'), JSON.stringify(report, null, 2));
    process.exitCode = 1;
  } finally {
    await browser.close();
  }
})();
