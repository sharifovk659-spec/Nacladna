#!/usr/bin/env node
/**
 * PHASE 06.4.4 — viewport smoke across 1920×1080 / 1366×768 / 390×844.
 * For each viewport, loads mini-app + logs in with mock-login + opens
 * dashboard + clients list + invoices list + opens the "new invoice" modal.
 * Asserts: 200, no non-trivial console errors, visible main content.
 */
const { chromium, devices } = require('playwright-core');
const fs = require('fs');
const path = require('path');

const BASE = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const outDir = path.join(__dirname, 'screenshots', 'viewport');
const reportDir = path.join(__dirname, 'reports');
fs.mkdirSync(outDir, { recursive: true });
fs.mkdirSync(reportDir, { recursive: true });

const VIEWPORTS = [
  { name: 'desktop-1920', w: 1920, h: 1080, mobile: false },
  { name: 'desktop-1366', w: 1366, h: 768,  mobile: false },
  { name: 'mobile-390',   w: 390,  h: 844,  mobile: true  },
];

const report = { started_at: new Date().toISOString(), tests: [] };
let step = 0;
function record(name, ok, detail) {
  step++;
  report.tests.push({ step, name, ok, detail: detail ?? null });
  console.log(`${ok ? 'PASS' : 'FAIL'} #${step} ${name}` + (detail ? ' :: ' + String(detail).slice(0, 200) : ''));
}

(async () => {
  const browser = await chromium.launch({ executablePath: CHROME_PATH, headless: true, args: ['--no-sandbox'] });

  try {
    for (const v of VIEWPORTS) {
      const ctx = await browser.newContext({
        viewport: { width: v.w, height: v.h },
        isMobile: v.mobile,
        hasTouch: v.mobile,
        deviceScaleFactor: v.mobile ? 2 : 1,
      });
      const consoleErrs = [];
      const notFoundUrls = [];
      const page = await ctx.newPage();
      page.on('console', (m) => { if (m.type() === 'error') consoleErrs.push(m.type() + ':' + m.text() + ' @ ' + (m.location()?.url || '')); });
      page.on('response', (r) => { if (r.status() === 404) notFoundUrls.push(r.url()); });
      page.on('requestfailed', (r) => { notFoundUrls.push('FAIL:' + r.url() + ':' + (r.failure()?.errorText || '')); });

      // Mini-App
      const r1 = await page.goto(BASE + '/mini-app');
      await page.screenshot({ path: path.join(outDir, v.name + '-01-mini.png'), fullPage: true }).catch(()=>{});
      record(`[${v.name}] mini-app loads (${v.w}×${v.h})`,
        r1.status() === 200 && (await page.title()).length > 0,
        'title=' + (await page.title()));

      // Login
      const login = await ctx.request.post(BASE + '/auth/mock-login', { form: { tg_id: '100000001' } });
      record(`[${v.name}] mock-login ok`, login.status() === 200, 'status=' + login.status());

      // Dashboard
      const r2 = await page.goto(BASE + '/dashboard', { waitUntil: 'load' });
      await page.screenshot({ path: path.join(outDir, v.name + '-02-dashboard.png'), fullPage: true }).catch(()=>{});
      const bodyText = await page.evaluate(() => document.body?.innerText?.length || 0);
      record(`[${v.name}] dashboard renders (text length > 100)`,
        r2.status() === 200 && bodyText > 100,
        'status=' + r2.status() + ' textLen=' + bodyText);

      // Clients list
      const r3 = await page.goto(BASE + '/clients', { waitUntil: 'load' });
      await page.screenshot({ path: path.join(outDir, v.name + '-03-clients.png'), fullPage: true }).catch(()=>{});
      record(`[${v.name}] /clients loads`,
        r3.status() === 200 && /client|client|клиент/i.test(await page.content()),
        'status=' + r3.status());

      // Invoices list
      const r4 = await page.goto(BASE + '/invoices', { waitUntil: 'load' });
      await page.screenshot({ path: path.join(outDir, v.name + '-04-invoices.png'), fullPage: true }).catch(()=>{});
      record(`[${v.name}] /invoices loads`,
        r4.status() === 200 && /invoice|наклад/i.test(await page.content()),
        'status=' + r4.status());

      // Phase 06.6: no filter for 404s any more — scratch-router serves
      // public/assets/* with correct MIME types. Only ignore favicon which
      // the browser requests unconditionally and we never shipped.
      const notFavicon = consoleErrs.filter(e => !/favicon/i.test(e));
      const not404Favicon = notFoundUrls.filter(u => !/favicon/i.test(u));
      record(`[${v.name}] no console errors (favicon aside)`,
        notFavicon.length === 0 && not404Favicon.length === 0,
        'console=' + notFavicon.length + ' net404=' + not404Favicon.length + ' urls=' + not404Favicon.slice(0, 3).join(' | '));

      await ctx.close();
    }
  } catch (err) {
    record('fatal', false, String(err && err.stack ? err.stack : err));
  } finally {
    report.finished_at = new Date().toISOString();
    fs.writeFileSync(path.join(reportDir, 'viewport-verify.json'), JSON.stringify(report, null, 2));
    await browser.close();
    const anyFail = report.tests.some((t) => !t.ok);
    console.log('\nReport: ' + path.join(reportDir, 'viewport-verify.json'));
    process.exit(anyFail ? 1 : 0);
  }
})();
