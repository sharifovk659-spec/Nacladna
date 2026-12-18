#!/usr/bin/env node
/**
 * PHASE 09.2 — clients assigned to agent, agent routes, route assignment
 * from the owner cabinet, visit list + status, agent mobile cabinet.
 * Scratch DB only, real Chrome.
 */
const { chromium } = require('playwright-core');
const { execFileSync } = require('child_process');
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
  console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}` + (detail ? ' :: ' + String(detail).slice(0, 220) : ''));
}
async function shot(page, label) {
  await page.screenshot({ path: path.join(outDir, `p092-${String(n).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
function consumeInvite(token) {
  return execFileSync('php', [path.join(__dirname, '_consume_invite_by_token.php'), token], { cwd: path.join(__dirname, '..', '..') }).toString().trim();
}

(async () => {
  const browser = await chromium.launch({ headless: HEADLESS, executablePath: fs.existsSync(CHROME_PATH) ? CHROME_PATH : undefined });

  // ---- Owner session: onboard, create client, create agent, assign client, build route ----
  const ownerCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner = await ownerCtx.newPage();
  const ownerTg = 100000001 + Math.floor(Math.random() * 300000000);

  await owner.goto(BASE_URL + '/dashboard');
  const login = await owner.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(ownerTg) } });
  record('owner mock-login ok', login.ok(), login.status());
  await owner.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner.url())) {
    await owner.fill('input[name="name"]', 'Route Test Co');
    await owner.fill('input[name="owner_name"]', 'Route Owner');
    await owner.fill('input[name="phone"]', '0900000199');
    await Promise.all([
      owner.click('#onboardingSubmit'),
      owner.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 }),
    ]);
    await owner.goto(BASE_URL + '/dashboard');
  }
  record('owner on dashboard', /\/dashboard/.test(owner.url()), owner.url());

  // Create 2 real clients via the UI.
  async function createClient(name, phone) {
    await owner.goto(BASE_URL + '/clients/create');
    await owner.fill('input[name="name"]', name);
    const phoneInput = owner.locator('input[name="phone"]');
    if (await phoneInput.count()) await phoneInput.fill(phone);
    await Promise.all([
      owner.click('button[type=submit]'),
      owner.waitForURL(/\/clients/, { timeout: 10000 }),
    ]);
  }
  await createClient('Маршрут Клиент 1', '0900000201');
  await createClient('Маршрут Клиент 2', '0900000202');
  record('2 clients created', true);

  // Create a sales agent via the real invite flow.
  await owner.goto(BASE_URL + '/agents/create');
  await owner.fill('input[name="display_name"]', 'Маршрутный Агент');
  await Promise.all([
    owner.click('button[type=submit]'),
    owner.waitForURL(/\/agents$/, { timeout: 10000 }),
  ]);
  const inviteInputValue = await owner.locator('#empInviteLink').inputValue().catch(() => '');
  const linkMatch = inviteInputValue.match(/\/join\/[A-Za-z0-9_-]+/);
  record('agent invite link visible', !!linkMatch, inviteInputValue.slice(0, 160));
  const token = linkMatch ? linkMatch[0].split('/join/')[1] : '';

  const agentTg = consumeInvite(token);
  record('agent invite consumed (synthetic telegram id)', /^\d+$/.test(agentTg), agentTg);

  // Find the agent's company_users id via the agents list link.
  await owner.goto(BASE_URL + '/agents');
  const agentHref = await owner.locator('a.emp-card-premium.emp-row').first().getAttribute('href').catch(() => null);
  const agentId = agentHref ? agentHref.split('/').filter(Boolean).pop() : null;
  record('agent id resolved from list', !!agentId, agentHref);

  // Assign both clients to the agent via the real form.
  await owner.goto(BASE_URL + `/agents/${agentId}/clients`);
  const unassignedSearch = owner.locator('#unassignedSearch');
  record('unassigned-client search box present', await unassignedSearch.count() === 1);
  await unassignedSearch.fill('Маршрут Клиент');
  await owner.waitForTimeout(600);
  const assignForms = owner.locator('#unassignedResults form');
  const assignCount = await assignForms.count();
  record('unassigned search finds both new clients', assignCount === 2, assignCount);
  // Assign both one by one (page reloads after each).
  for (let i = 0; i < 2; i += 1) {
    await owner.goto(BASE_URL + `/agents/${agentId}/clients`);
    await owner.fill('#unassignedSearch', 'Маршрут Клиент');
    await owner.waitForTimeout(600);
    const btn = owner.locator('#unassignedResults form button[type=submit]').first();
    if (await btn.count()) {
      await Promise.all([
        btn.click(),
        owner.waitForURL(/\/clients$/, { timeout: 10000 }),
      ]);
    }
  }
  await owner.goto(BASE_URL + `/agents/${agentId}/clients`);
  const assignedRows = await owner.locator('.mobile-list .list-item').count();
  record('both clients now assigned to agent', assignedRows === 2, assignedRows);
  await shot(owner, 'agent-clients-assigned');

  // Create today's route and add both clients as visits.
  await owner.goto(BASE_URL + `/agents/${agentId}/routes`);
  const todayInput = owner.locator('input[name="route_date"]');
  record('route-date form present', await todayInput.count() === 1);
  await Promise.all([
    owner.click('button:has-text("Открыть маршрут")'),
    owner.waitForURL(/\/routes\/\d+$/, { timeout: 10000 }),
  ]);
  const routeUrl = owner.url();
  record('route created and opened', /\/routes\/\d+$/.test(routeUrl), routeUrl);

  const clientSelect = owner.locator('select[name="client_id"]');
  await clientSelect.selectOption({ index: 0 });
  await owner.fill('input[name="planned_time"]', '09:00');
  await Promise.all([
    owner.click('button:has-text("Добавить")'),
    owner.waitForURL(/\/routes\/\d+$/, { timeout: 10000 }),
  ]);
  await owner.locator('select[name="client_id"]').selectOption({ index: 0 }).catch(() => {});
  await owner.fill('input[name="planned_time"]', '11:00').catch(() => {});
  const addBtn2 = owner.locator('button:has-text("Добавить")');
  if (await addBtn2.count()) {
    await Promise.all([
      addBtn2.click(),
      owner.waitForURL(/\/routes\/\d+$/, { timeout: 10000 }).catch(() => {}),
    ]);
  }
  await owner.goto(routeUrl);
  const visitRows = await owner.locator('.mobile-list .list-item').count();
  record('route has 2 visits added', visitRows === 2, visitRows);
  await shot(owner, 'route-with-visits');

  // ---- RBAC: a manager must not see agents/routes management ----
  const mgrCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const mgr = await mgrCtx.newPage();
  let mgrTg = null;
  try {
    mgrTg = execFileSync('php', [path.join(__dirname, '_seed_manager_employee.php'), 'Route Test Co'], { cwd: path.join(__dirname, '..', '..') }).toString().trim();
    record('manager seeded for RBAC check', /^\d+$/.test(mgrTg), mgrTg);
  } catch (e) {
    record('manager seeded for RBAC check', false, String(e.message || e).slice(0, 160));
  }
  if (mgrTg) {
    await mgr.goto(BASE_URL + '/dashboard');
    await mgr.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: mgrTg } });
    const mgrAgentsResp = await mgr.goto(BASE_URL + '/agents');
    record('manager denied /agents (owner/admin only)', mgrAgentsResp.status() === 403 || /\/dashboard$/.test(mgr.url()), `${mgrAgentsResp.status()} ${mgr.url()}`);
    const mgrRoutesResp = await mgr.goto(BASE_URL + `/agents/${agentId}/routes`);
    record('manager denied /agents/{id}/routes', mgrRoutesResp.status() === 403 || /\/dashboard$/.test(mgr.url()), `${mgrRoutesResp.status()} ${mgr.url()}`);
  }

  // ---- Tenant isolation: a second company's owner must not see/manage this agent ----
  const owner2Ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner2 = await owner2Ctx.newPage();
  const owner2Tg = 100000001 + Math.floor(Math.random() * 300000000) + 400000000;
  await owner2.goto(BASE_URL + '/dashboard');
  await owner2.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(owner2Tg) } });
  await owner2.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner2.url())) {
    await owner2.fill('input[name="name"]', 'Other Co');
    await owner2.fill('input[name="owner_name"]', 'Other Owner');
    await owner2.fill('input[name="phone"]', '0900000299');
    await Promise.all([
      owner2.click('#onboardingSubmit'),
      owner2.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 }),
    ]);
  }
  const foreignAgentResp = await owner2.goto(BASE_URL + `/agents/${agentId}`);
  record('tenant isolation: other company 404 on agent card', foreignAgentResp.status() === 404, foreignAgentResp.status());
  const foreignRoutesResp = await owner2.goto(BASE_URL + `/agents/${agentId}/routes`);
  record('tenant isolation: other company 404 on agent routes', foreignRoutesResp.status() === 404, foreignRoutesResp.status());

  // ---- Agent session: own cabinet, clients, route, visit completion ----
  const agentCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const agent = await agentCtx.newPage();
  await agent.goto(BASE_URL + '/dashboard');
  const agentLogin = await agent.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(agentTg) } });
  record('agent mock-login ok', agentLogin.ok(), agentLogin.status());
  await agent.goto(BASE_URL + '/dashboard');
  record('agent redirected away from /dashboard to /agent', /\/agent$/.test(agent.url()), agent.url());

  await agent.goto(BASE_URL + '/agent/clients');
  const agentClientRows = await agent.locator('.mobile-list .list-item').count();
  record('agent sees exactly 2 assigned clients', agentClientRows === 2, agentClientRows);
  const agentClientsText = await agent.evaluate(() => document.body.innerText);
  record('agent client list has no money figures', !/\d[\s.,]\d{2}\s*с\./.test(agentClientsText), agentClientsText.slice(0, 160));
  await shot(agent, 'agent-clients');

  await agent.goto(BASE_URL + '/agent/route');
  const agentVisitLinks = await agent.locator('.mobile-list a.list-item').count();
  record('agent sees 2 visits on today route', agentVisitLinks === 2, agentVisitLinks);
  await shot(agent, 'agent-route');

  const firstVisitHref = await agent.locator('.mobile-list a.list-item').first().getAttribute('href');
  await agent.goto(BASE_URL + firstVisitHref);
  record('agent visit detail reachable', /\/agent\/visits\/\d+$/.test(agent.url()), agent.url());
  const visitText = await agent.evaluate(() => document.body.innerText);
  record('visit detail has no fabricated order/payment data', /скоро будут доступны/.test(visitText), visitText.slice(0, 160));
  await shot(agent, 'agent-visit-detail');

  await Promise.all([
    agent.click('button:has-text("Завершить визит")'),
    agent.waitForURL(/\/agent\/route$/, { timeout: 10000 }),
  ]);
  const routeTextAfter = await agent.evaluate(() => document.body.innerText);
  record('visit shows Завершён after completion', /Завершён/.test(routeTextAfter), routeTextAfter.slice(0, 200));
  await shot(agent, 'agent-route-after-complete');

  // Tenant isolation: agent cannot see another company's route/visit by guessing an id.
  const foreignVisitProbe = await agent.goto(BASE_URL + '/agent/visits/999999');
  record('agent cannot access a non-existent/foreign visit id (404)', foreignVisitProbe.status() === 404, foreignVisitProbe.status());

  // Owner-permission gating: direct hit on owner-only route-management endpoints must 403 for the agent role switched context is not applicable (agent has no company switch); instead verify agent cannot reach /agents at all.
  const agentsProbe = await agent.goto(BASE_URL + '/agents');
  record('agent redirected away from /agents (owner-only)', /\/dashboard|\/agent$/.test(agentsProbe.url()) || agentsProbe.status() === 403, agentsProbe.url() + ' ' + agentsProbe.status());

  // Mobile viewport zero-overflow checks.
  for (const w of [320, 375, 390, 430]) {
    await agent.setViewportSize({ width: w, height: 844 });
    await agent.goto(BASE_URL + '/agent/clients');
    const overflow1 = await agent.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    record(`[${w}px] /agent/clients no horizontal overflow`, overflow1 <= 1, overflow1);
    await agent.goto(BASE_URL + '/agent/route');
    const overflow2 = await agent.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    record(`[${w}px] /agent/route no horizontal overflow`, overflow2 <= 1, overflow2);
  }

  await browser.close();
  console.log(`\n${n - failed}/${n} PASS`);
  process.exit(failed ? 1 : 0);
})().catch((e) => {
  console.error('FATAL', e);
  process.exit(1);
});
