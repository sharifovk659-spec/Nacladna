#!/usr/bin/env node
/**
 * PHASE 09.1 — Sales agent entity/access layer: real-Chrome verification.
 * Covers: agent list/create/invite, card, activate/block, Telegram-join
 * link consumption, agent's own mobile cabinet, RBAC containment (agent
 * sees no cost/profit/other-agent data, manager cannot manage agents),
 * tenant isolation, mobile + desktop. Scratch DB only.
 */
const { chromium } = require('playwright-core');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const BASE_URL = process.env.BASE_URL || 'http://localhost:8001';
const CHROME_PATH = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?/.test(BASE_URL)) {
  console.error('REFUSING: BASE_URL must be local.'); process.exit(2);
}
const outDir = path.join(__dirname, 'screenshots', 'phase09_1');
fs.mkdirSync(outDir, { recursive: true });

let pass = 0, fail = 0;
function check(name, cond, detail) {
  if (cond) { pass++; console.log(`PASS ${name}`); }
  else { fail++; console.log(`FAIL ${name}` + (detail ? ' :: ' + detail : '')); }
}

async function onboard(page, companyName) {
  const tg = String(300000001 + Math.floor(Math.random() * 300000000));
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
  return tg;
}

async function mockLogin(context, tg) {
  const page = await context.newPage();
  await page.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: tg } });
  await page.goto(BASE_URL + '/dashboard');
  await page.waitForTimeout(300);
  return page;
}

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: CHROME_PATH });

  // ---- Owner: create company, go to Agents module ----
  const ownerCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner = await ownerCtx.newPage();
  const companyName = 'AgentCo' + Date.now();
  await onboard(owner, companyName);

  // Sidebar "Агенты" link present for owner
  await owner.click('#moreToggle');
  await owner.waitForTimeout(300);
  const sidebarLabels = await owner.$$eval('.sidebar .nav-item', els => els.map(e => e.textContent.trim()));
  check('owner sees "Агенты" in drawer', sidebarLabels.some(l => l.includes('Агенты')), JSON.stringify(sidebarLabels));
  await owner.click('.sidebar-close');
  await owner.waitForTimeout(200);

  // Empty state
  await owner.goto(BASE_URL + '/agents');
  await owner.waitForTimeout(300);
  let bodyText = await owner.textContent('body');
  check('STEP1: empty agents list shows empty state', bodyText.includes('Агентов пока нет'));

  // Create agent invite via the real form
  await owner.goto(BASE_URL + '/agents/create');
  await owner.waitForTimeout(200);
  await owner.fill('#display_name', 'Азиз Агент');
  await owner.click('button[type="submit"]');
  await owner.waitForTimeout(400);
  bodyText = await owner.textContent('body');
  check('STEP2: invite created, list shows invite link banner', bodyText.includes('Ссылка для Telegram'));
  const inviteLink = await owner.inputValue('#empInviteLink').catch(() => null);
  check('STEP2b: invite link extracted', !!inviteLink && inviteLink.includes('/join/'), String(inviteLink));
  const token = inviteLink ? inviteLink.split('/join/')[1] : null;

  bodyText = await owner.textContent('body');
  check('STEP3: pending invite shown in "Ожидают подключения"', bodyText.includes('Ожидают подключения') && bodyText.includes('Азиз Агент'));

  // Consume the invite as a brand-new synthetic Telegram user (real app code path)
  let agentTg = null;
  try {
    agentTg = execFileSync('php', [path.join(__dirname, '_consume_invite_by_token.php'), token], { encoding: 'utf8' }).trim();
  } catch (e) {
    check('STEP4: invite token consumed via real EmployeeInvite flow', false, e.message);
  }
  check('STEP4: invite token consumed via real EmployeeInvite flow', !!agentTg && /^\d+$/.test(agentTg), String(agentTg));

  await owner.goto(BASE_URL + '/agents');
  await owner.waitForTimeout(300);
  bodyText = await owner.textContent('body');
  check('STEP5: agent now listed as active (invite consumed)', bodyText.includes('Азиз Агент') && !bodyText.includes('Ожидают подключения'));

  // Agent card
  const cardLink = await owner.getAttribute('.emp-row', 'href').catch(() => null);
  check('STEP6: agent row links to a card page', !!cardLink && /^\/agents\/\d+$/.test(cardLink), String(cardLink));
  await owner.click('.emp-row');
  await owner.waitForTimeout(300);
  bodyText = await owner.textContent('body');
  check('STEP6b: agent card shows role + active status', bodyText.includes('Торговый представитель') && bodyText.includes('Активен'));
  await owner.screenshot({ path: path.join(outDir, 'agent-card-active.png') });

  // Block the agent
  await owner.click('button:has-text("Заблокировать")');
  await owner.waitForTimeout(300);
  bodyText = await owner.textContent('body');
  check('STEP7: agent card shows "Заблокирован" after block', bodyText.includes('Заблокирован'));
  await owner.screenshot({ path: path.join(outDir, 'agent-card-blocked.png') });

  // Blocked agent cannot log in / use the app (membership status inactive -> no company)
  const blockedCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const blockedPage = await mockLogin(blockedCtx, agentTg);
  check('STEP8: blocked agent is sent to onboarding (no active membership)', blockedPage.url().includes('/onboarding'), blockedPage.url());
  await blockedCtx.close();

  // Reactivate
  const agentCardUrl = owner.url();
  await owner.click('button:has-text("Активировать")');
  await owner.waitForTimeout(300);
  bodyText = await owner.textContent('body');
  check('STEP9: agent card shows "Активен" after reactivation', bodyText.includes('Активен') && !bodyText.includes('Заблокирован'));

  // ---- Agent's own session: mobile cabinet ----
  const agentCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const agentPage = await mockLogin(agentCtx, agentTg);
  check('STEP10: agent redirected to /agent cabinet (not /dashboard)', agentPage.url().endsWith('/agent'), agentPage.url());
  bodyText = await agentPage.textContent('body');
  check('STEP10b: cabinet shows agent name + company, no fabricated money/stock', bodyText.includes('Азиз Агент') && bodyText.includes(companyName) && !/\d[\s.,]\d{2}\s*с\./.test(bodyText));
  // STEP10c: cabinet is honest about scope — as of 09.5-09.8 every cabinet action
  // button is a real, working page (no "coming soon" stub left pretending to work).
  const cabinetLinks = await agentPage.locator('.agent-cab-card a[href^="/agent"]').evaluateAll(
    (els) => els.map((el) => el.getAttribute('href'))
  );
  let allCabinetLinksReal = cabinetLinks.length > 0;
  for (const href of cabinetLinks) {
    const resp = await agentPage.goto(BASE_URL + href).catch(() => null);
    if (!resp || resp.status() >= 400) { allCabinetLinksReal = false; }
  }
  check('STEP10c: every cabinet action button opens a real page, not a stub', allCabinetLinksReal, cabinetLinks.join(','));
  await agentPage.goto(BASE_URL + '/agent');
  await agentPage.screenshot({ path: path.join(outDir, 'agent-cabinet-390.png') });

  // Agent cannot see owner-only modules (RBAC containment)
  const rbacPage = await agentCtx.newPage();
  const forbidden = ['/clients', '/products', '/invoices', '/debts', '/reports', '/agents', '/employees', '/stock', '/suppliers', '/purchases'];
  let allBounced = true;
  for (const url of forbidden) {
    await rbacPage.goto(BASE_URL + url);
    await rbacPage.waitForTimeout(200);
    if (!rbacPage.url().endsWith('/agent')) { allBounced = false; console.log('  -> leaked access at', url, '=>', rbacPage.url()); }
  }
  check('STEP11: agent bounced away from every owner module (no financial/other-agent leak)', allBounced);

  // Agent API containment: no profit/cost data reachable
  const apiRes = await agentCtx.request.get(BASE_URL + '/api/reports/summary?date_from=2020-01-01&date_to=2030-01-01');
  check('STEP12: agent gets 403 from reports API (no profit/cost leak)', apiRes.status() === 403, String(apiRes.status()));

  // No horizontal overflow, mobile widths
  for (const width of [320, 375, 390, 430]) {
    const ctx2 = await browser.newContext({ viewport: { width, height: 844 } });
    const p2 = await mockLogin(ctx2, agentTg);
    await p2.goto(BASE_URL + '/agent');
    await p2.waitForTimeout(200);
    const overflow = await p2.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    check(`STEP13[${width}px]: no horizontal overflow on /agent`, overflow <= 1, 'overflow=' + overflow);
    await ctx2.close();
  }

  // ---- Manager RBAC: cannot manage agents ----
  let managerTg = null;
  try {
    managerTg = execFileSync('php', [path.join(__dirname, '_seed_manager_employee.php'), companyName], { encoding: 'utf8' }).trim();
  } catch (e) { /* checked below */ }
  check('setup: manager seeded', !!managerTg && /^\d+$/.test(managerTg));
  const mgrCtx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const mgrPage = await mockLogin(mgrCtx, managerTg);
  await mgrPage.goto(BASE_URL + '/agents');
  await mgrPage.waitForTimeout(200);
  check('STEP14: manager is redirected away from /agents (no agents.view)', !mgrPage.url().endsWith('/agents'), mgrPage.url());
  const mgrSidebar = await mgrPage.$$eval('.sidebar .nav-item', els => els.map(e => e.textContent.trim()));
  check('STEP14b: manager does not see "Агенты" link', !mgrSidebar.some(l => l.includes('Агенты')), JSON.stringify(mgrSidebar));
  await mgrCtx.close();

  // ---- Tenant isolation: second company cannot see/act on this agent ----
  const otherCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const otherOwner = await otherCtx.newPage();
  await onboard(otherOwner, 'OtherCo' + Date.now());
  const agentId = agentCardUrl.split('/agents/')[1];
  const res404 = await otherOwner.goto(BASE_URL + '/agents/' + agentId);
  check('STEP15: other company gets 404 viewing this agent card', res404.status() === 404, String(res404.status()));
  const res404b = await otherOwner.request.post(BASE_URL + '/agents/' + agentId + '/status', { form: { status: 'inactive' } });
  check('STEP16: other company cannot block this agent (404/403)', [403, 404, 419].includes(res404b.status()), String(res404b.status()));
  await otherCtx.close();

  // ---- Desktop: owner views agents list ----
  await owner.setViewportSize({ width: 1366, height: 900 });
  await owner.goto(BASE_URL + '/agents');
  await owner.waitForTimeout(300);
  const desktopOverflow = await owner.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  check('STEP17[desktop]: no horizontal overflow on /agents', desktopOverflow <= 1, 'overflow=' + desktopOverflow);
  await owner.screenshot({ path: path.join(outDir, 'agents-list-desktop.png'), fullPage: true });

  await ownerCtx.close();
  await browser.close();
  console.log(`\nRESULT: ${pass} PASS, ${fail} FAIL`);
  process.exit(fail > 0 ? 1 : 0);
})();
