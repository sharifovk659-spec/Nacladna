#!/usr/bin/env node
/**
 * Verifies the rebuilt Bottom Nav / Header / Hamburger drawer against the
 * approved design-reference mockups (M01/M21 bottom-nav layout, 5 tabs,
 * no floating "+"). Scratch DB only. UI/navigation only — no backend checks.
 */
const { chromium } = require('playwright-core');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) {
  console.error('REFUSING: BASE_URL must be local.'); process.exit(2);
}
const outDir = path.join(__dirname, 'screenshots', 'nav_fix');
fs.mkdirSync(outDir, { recursive: true });

let pass = 0, fail = 0;
function check(name, cond, detail) {
  if (cond) { pass++; console.log(`PASS ${name}`); }
  else { fail++; console.log(`FAIL ${name}` + (detail ? ' :: ' + detail : '')); }
}

async function onboard(page, companyName) {
  const tg = String(200000001 + Math.floor(Math.random() * 400000000));
  await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: tg } });
  await page.goto(BASE_URL + '/dashboard');
  await page.waitForTimeout(300);
  if (page.url().includes('/onboarding')) {
    await page.fill('input[name="name"]', companyName);
    await page.fill('input[name="owner_name"]', 'Owner Test');
    await page.fill('input[name="phone"]', '0' + String(900000000 + Math.floor(Math.random() * 90000000)));
    await page.click('button[type="submit"]');
    await page.waitForTimeout(500);
  }
  await page.goto(BASE_URL + '/dashboard');
  await page.waitForTimeout(300);
}

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: CHROME_PATH });

  // ---- Mobile viewports: 320, 375, 390, 430 ----
  for (const width of [320, 375, 390, 430]) {
    const context = await browser.newContext({ viewport: { width, height: 844 } });
    const page = await context.newPage();
    await onboard(page, 'NavCo' + width);

    const items = await page.$$eval('.bottom-nav .bn-item', els => els.map(e => e.querySelector('.bn-label')?.textContent.trim()));
    check(`[${width}px] bottom-nav has exactly 5 items`, items.length === 5, JSON.stringify(items));
    check(`[${width}px] bottom-nav order matches mockup`, JSON.stringify(items) === JSON.stringify(['Главная','Клиенты','Накладные','Отчёты','Ещё']), JSON.stringify(items));

    const hasPlus = await page.$('.bn-plus, .bn-create');
    check(`[${width}px] no floating "+" button in bottom nav`, hasPlus === null);

    const homeActive = await page.$eval('.bottom-nav .bn-item:nth-child(1)', e => e.classList.contains('active'));
    check(`[${width}px] "Главная" marked active on /dashboard`, homeActive === true);

    // no horizontal overflow
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    check(`[${width}px] no horizontal overflow on /dashboard`, overflow <= 1, 'overflow=' + overflow);

    // header has no hamburger, has bell svg + avatar link
    const hasHamburger = await page.$('.menu-toggle, #menuToggle');
    check(`[${width}px] header has no hamburger button`, hasHamburger === null);
    const bellSvg = await page.$('.notif-btn svg');
    check(`[${width}px] header bell is SVG (no emoji)`, bellSvg !== null);
    const avatarLink = await page.$('a.avatar-link[href="/profile"]');
    check(`[${width}px] header avatar links to /profile`, avatarLink !== null);

    await page.screenshot({ path: path.join(outDir, `mobile-${width}-dashboard.png`) });

    // open "Ещё" drawer
    await page.click('#moreToggle');
    await page.waitForTimeout(350);
    const sidebarOpen = await page.$eval('#sidebar', e => e.classList.contains('open'));
    check(`[${width}px] "Ещё" opens sidebar drawer`, sidebarOpen === true);
    const expanded = await page.$eval('#moreToggle', e => e.getAttribute('aria-expanded'));
    check(`[${width}px] "Ещё" aria-expanded=true when open`, expanded === 'true');
    const groupLabels = await page.$$eval('.nav-group-label', els => els.map(e => e.textContent.trim()));
    check(`[${width}px] drawer has grouped sections`, groupLabels.includes('Торговля') && groupLabels.includes('Финансы') && groupLabels.includes('Управление'), JSON.stringify(groupLabels));
    const drawerOverflow = await page.evaluate(() => {
      const el = document.getElementById('sidebar');
      return el.scrollWidth - el.clientWidth;
    });
    check(`[${width}px] drawer content fits width (no internal overflow)`, drawerOverflow <= 1, 'overflow=' + drawerOverflow);
    await page.screenshot({ path: path.join(outDir, `mobile-${width}-drawer-open.png`) });

    // click outside closes it
    await page.mouse.click(width - 5, 400);
    await page.waitForTimeout(350);
    const sidebarClosedAfterOutsideClick = await page.$eval('#sidebar', e => !e.classList.contains('open'));
    check(`[${width}px] clicking outside closes drawer`, sidebarClosedAfterOutsideClick === true);

    // reopen, then close via the X button
    await page.click('#moreToggle');
    await page.waitForTimeout(350);
    await page.click('.sidebar-close');
    await page.waitForTimeout(350);
    const closedViaButton = await page.$eval('#sidebar', e => !e.classList.contains('open'));
    check(`[${width}px] close (X) button closes drawer`, closedViaButton === true);

    // navigate to /reports and confirm active state + no floating "+"
    await page.goto(BASE_URL + '/reports');
    await page.waitForTimeout(250);
    const reportsActive = await page.$eval('.bottom-nav .bn-item:nth-child(4)', e => e.classList.contains('active'));
    check(`[${width}px] "Отчёты" marked active on /reports`, reportsActive === true);
    const reportsOverflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    check(`[${width}px] no horizontal overflow on /reports`, reportsOverflow <= 1, 'overflow=' + reportsOverflow);

    // navigate to a drawer-only page (e.g. /stock) and confirm "Ещё" is active
    await page.goto(BASE_URL + '/stock');
    await page.waitForTimeout(250);
    const moreActiveOnStock = await page.$eval('#moreToggle', e => e.classList.contains('active'));
    check(`[${width}px] "Ещё" marked active on /stock (drawer-only page)`, moreActiveOnStock === true);

    await context.close();
  }

  // ---- Desktop: sidebar always visible, no bottom nav ----
  {
    const context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
    const page = await context.newPage();
    await onboard(page, 'NavCoDesktop');
    const sidebarVisible = await page.$eval('.sidebar', e => getComputedStyle(e).display !== 'none');
    check('[desktop] sidebar always visible', sidebarVisible === true);
    const bottomNavHidden = await page.$eval('.bottom-nav', e => getComputedStyle(e).display === 'none');
    check('[desktop] bottom nav hidden', bottomNavHidden === true);
    const groupLabels = await page.$$eval('.nav-group-label', els => els.map(e => e.textContent.trim()));
    check('[desktop] sidebar has grouped sections', groupLabels.includes('Торговля') && groupLabels.includes('Финансы') && groupLabels.includes('Управление'));
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    check('[desktop] no horizontal overflow', overflow <= 1, 'overflow=' + overflow);
    await page.screenshot({ path: path.join(outDir, 'desktop-dashboard.png'), fullPage: true });
    await context.close();
  }

  await browser.close();
  console.log(`\nRESULT: ${pass} PASS, ${fail} FAIL`);
  process.exit(fail > 0 ? 1 : 0);
})();
