const { chromium } = require('playwright-core');
const path = require('path');
const fs = require('fs');
const BASE = 'http://localhost:8001';
const outDir = 'tools/browser/screenshots/redesign-final';
fs.mkdirSync(outDir, { recursive: true });
const VIEWPORTS = [320, 375, 390, 430, 1366];
const PAGES = ['/dashboard', '/clients', '/invoices', '/debts'];
const results = [];
function record(name, pass, detail) { results.push({name, pass, detail}); console.log(`${pass?'PASS':'FAIL'} ${name} :: ${detail||''}`); }
(async () => {
  const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
  const consoleErrors = [];
  for (const vw of VIEWPORTS) {
    const context = await browser.newContext({ viewport: { width: vw, height: vw < 1000 ? 844 : 900 } });
    const page = await context.newPage();
    page.on('console', (msg) => { if (msg.type() === 'error' && !/favicon/i.test(msg.text())) consoleErrors.push(`[${vw}] ${msg.text()}`); });
    await page.request.post(`${BASE}/auth/mock-login`, { data: { telegram_id: 950000000 + vw, first_name: 'Red', username: 'red'+vw } });
    for (const p of PAGES) {
      await page.goto(`${BASE}${p}`, { waitUntil: 'networkidle' });
      const scrollW = await page.evaluate(() => document.documentElement.scrollWidth);
      const clientW = await page.evaluate(() => document.documentElement.clientWidth);
      record(`${p} ${vw}px no overflow`, scrollW <= clientW + 2, `scrollW=${scrollW} clientW=${clientW}`);
      const fname = p.replace(/\//g,'_') || '_root';
      await page.screenshot({ path: path.join(outDir, `after${fname}-${vw}.png`), fullPage: true });
    }
    await context.close();
  }
  record('no console errors', consoleErrors.length === 0, consoleErrors.slice(0,5).join(' | '));
  const passCount = results.filter(r=>r.pass).length;
  console.log(`\n==> REDESIGN FINAL: ${passCount}/${results.length} PASS`);
  await browser.close();
  process.exit(results.every(r=>r.pass) ? 0 : 1);
})();
