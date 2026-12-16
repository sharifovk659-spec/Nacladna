#!/usr/bin/env node
// One-off: confirms the rebuilt hamburger drawer hides manager-ungated items
// (employees.view, settings.view) per PermissionMiddleware::can(), without
// hiding items the manager does have. Scratch DB only.
const { chromium } = require('playwright-core');
const BASE_URL = 'http://localhost:8001';
const TG = process.argv[2];
if (!TG) { console.error('usage: nav_rbac_check.js <telegram_id>'); process.exit(2); }

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const page = await context.newPage();
  await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: TG } });
  await page.goto(BASE_URL + '/dashboard');
  await page.waitForTimeout(300);
  await page.click('#moreToggle');
  await page.waitForTimeout(300);
  const labels = await page.$$eval('.sidebar .nav-item', els => els.map(e => e.textContent.trim()));
  console.log('manager sees:', JSON.stringify(labels));
  const hasEmployees = labels.some(l => l.includes('Сотрудники'));
  const hasSettings = labels.some(l => l.includes('Настройки'));
  const hasProducts = labels.some(l => l.includes('Товары'));
  const hasDebts = labels.some(l => l.includes('Долги'));
  console.log(hasEmployees ? 'FAIL manager sees Сотрудники (should be hidden)' : 'PASS Сотрудники hidden for manager');
  console.log(hasSettings ? 'FAIL manager sees Настройки (should be hidden)' : 'PASS Настройки hidden for manager');
  console.log(hasProducts ? 'PASS Товары visible for manager' : 'FAIL Товары missing for manager');
  console.log(hasDebts ? 'PASS Долги visible for manager' : 'FAIL Долги missing for manager');
  await browser.close();
})();
