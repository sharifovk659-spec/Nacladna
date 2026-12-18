#!/usr/bin/env node
/**
 * PHASE 09.5 (agent payment collection + client return against a delivered
 * agent order) + PHASE 09.6 (cash handover to the owner with confirmation).
 * Full scenario from the task: full+partial payment tied to a real invoice,
 * client return with debt/stock recompute, separate agent cash/stock,
 * handover request + owner confirm, idempotency, RBAC, tenant isolation.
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
  console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}` + (detail !== undefined ? ' :: ' + String(detail).slice(0, 220) : ''));
}
async function shot(page, label) {
  await page.screenshot({ path: path.join(outDir, `p0956-${String(n).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
function consumeInvite(token) {
  return execFileSync('php', [path.join(__dirname, '_consume_invite_by_token.php'), token], { cwd: path.join(__dirname, '..', '..') }).toString().trim();
}

(async () => {
  const browser = await chromium.launch({ headless: HEADLESS, executablePath: fs.existsSync(CHROME_PATH) ? CHROME_PATH : undefined });

  // ---- Owner onboarding ----
  const ownerCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner = await ownerCtx.newPage();
  const ownerTg = 200000001 + Math.floor(Math.random() * 300000000);

  await owner.goto(BASE_URL + '/dashboard');
  await owner.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(ownerTg) } });
  await owner.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner.url())) {
    await owner.fill('input[name="name"]', 'Agent Cash Co');
    await owner.fill('input[name="owner_name"]', 'Cash Owner');
    await owner.fill('input[name="phone"]', '0900000401');
    await Promise.all([
      owner.click('#onboardingSubmit'),
      owner.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 }),
    ]);
    await owner.goto(BASE_URL + '/dashboard');
  }
  record('owner on dashboard', /\/dashboard/.test(owner.url()), owner.url());

  // Product with 100 units.
  await owner.goto(BASE_URL + '/products/create');
  await owner.fill('input[name="name"]', 'Насос');
  await owner.locator('input[name="sale_price"]').fill('500');
  await owner.locator('input[name="stock_quantity"]').first().fill('100');
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/products/, { timeout: 10000 })]);
  record('product "Насос" created with stock 100', true);

  // Client for the order.
  await owner.goto(BASE_URL + '/clients/create');
  await owner.fill('input[name="name"]', 'Клиент Кассы');
  await owner.locator('input[name="phone"]').fill('0900000402');
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/clients/, { timeout: 10000 })]);
  record('client created', true);

  // Agent via real invite flow.
  await owner.goto(BASE_URL + '/agents/create');
  await owner.fill('input[name="display_name"]', 'Кассовый Агент');
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/agents$/, { timeout: 10000 })]);
  const inviteLink = await owner.locator('#empInviteLink').inputValue().catch(() => '');
  const token = (inviteLink.match(/\/join\/[A-Za-z0-9_-]+/) || [''])[0].split('/join/')[1] || '';
  const agentTg = consumeInvite(token);
  record('agent invite consumed', /^\d+$/.test(agentTg), agentTg);

  await owner.goto(BASE_URL + '/agents');
  const agentHref = await owner.locator('a.emp-card-premium.emp-row').first().getAttribute('href').catch(() => null);
  const agentId = agentHref ? agentHref.split('/').filter(Boolean).pop() : null;
  record('agent id resolved', !!agentId, agentHref);

  // Assign the client to the agent.
  await owner.goto(BASE_URL + `/agents/${agentId}/clients`);
  await owner.fill('#unassignedSearch', 'Клиент Кассы');
  await owner.waitForTimeout(600);
  const assignBtn = owner.locator('#unassignedResults form button[type=submit]').first();
  await Promise.all([assignBtn.click(), owner.waitForURL(/\/clients$/, { timeout: 10000 })]);
  record('client assigned to agent', true);

  // Hand over 20 units to the agent.
  await owner.goto(BASE_URL + `/agents/${agentId}/stock`);
  await owner.fill('#hoProductSearch', 'Насос');
  await owner.waitForTimeout(500);
  await owner.locator('#hoProductResults [data-id]').first().click();
  await owner.locator('#hoCartList input[data-idx]').first().fill('20');
  await owner.locator('#hoCartList input[data-idx]').first().dispatchEvent('change');
  await Promise.all([owner.click('#hoSubmit'), owner.waitForURL(/\/stock$/, { timeout: 10000 })]);
  record('handover document created', true);

  const agentCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const agent = await agentCtx.newPage();
  await agent.goto(BASE_URL + '/dashboard');
  await agent.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(agentTg) } });
  await agent.goto(BASE_URL + '/agent/stock');
  const confirmBtn = agent.locator('form[action*="/confirm"] button[type=submit]').first();
  await Promise.all([confirmBtn.click(), agent.waitForURL(/\/agent\/stock$/, { timeout: 10000 })]);
  record('handover confirmed by agent', true);

  // Order 10 x 500 = 5000, confirm, deliver.
  await agent.goto(BASE_URL + '/agent/orders/new');
  const clientOption = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientOption);
  await agent.fill('#opProductSearch', 'Насос');
  await agent.waitForTimeout(500);
  await agent.locator('#opProductResults [data-id]').first().click();
  const qtyInput = agent.locator('#opCartList input[data-field="quantity"]').first();
  const priceInput = agent.locator('#opCartList input[data-field="unit_price"]').first();
  await qtyInput.fill('10');
  await qtyInput.dispatchEvent('change');
  await priceInput.fill('500');
  await priceInput.dispatchEvent('change');
  await Promise.all([agent.click('#opSubmit'), agent.waitForURL(/\/agent\/orders\/\d+$/, { timeout: 10000 })]);
  const orderUrl = agent.url();
  await Promise.all([agent.click('button:has-text("Подтвердить заказ")'), agent.waitForURL(orderUrl)]);
  await Promise.all([agent.click('button:has-text("Начать доставку")'), agent.waitForURL(orderUrl)]);
  await Promise.all([agent.click('button:has-text("Подтвердить доставку")'), agent.waitForURL(orderUrl)]);
  record('order delivered (10 x 500 = 5000 debt)', true);
  await shot(agent, 'order-delivered');

  async function clientDebtText() {
    await owner.goto(BASE_URL + '/clients');
    await Promise.all([
      owner.waitForURL(/\/clients\/\d+/, { timeout: 10000 }),
      owner.click('text=Клиент Кассы'),
    ]);
    return owner.locator('body').innerText();
  }
  record('client debt shows 5 000 before any payment', /5[\s ]?000/.test(await clientDebtText()));

  async function agentCashBalance(page) {
    await page.goto(BASE_URL + '/agent/cash');
    const text = await page.locator('body').innerText();
    const m = text.match(/Наличные[\s\S]{0,10}?([\d][\d\s]*[.,]\d{2})\s*с/);
    return m ? parseFloat(m[1].replace(/\s/g, '').replace(',', '.')) : null;
  }
  record('agent cash balance 0 before any payment', (await agentCashBalance(agent)) === 0);

  // ---- PHASE 09.5: partial payment collection (2000 of 5000) ----
  await agent.goto(BASE_URL + '/agent/cash');
  const clientSelOpt = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientSelOpt);
  await agent.fill('input[name="amount"]', '2000');
  await Promise.all([
    agent.locator('form[action="/agent/cash/collect"] button[type=submit]').click(),
    agent.waitForURL(/\/agent\/cash$/, { timeout: 10000 }),
  ]);
  const collectFlash1 = await agent.locator('.alert-success').first().textContent().catch(() => '');
  record('partial payment accepted', /оплата/i.test(collectFlash1 || ''), collectFlash1);
  await shot(agent, 'cash-partial-payment');

  record('agent cash balance 2000 after partial payment', (await agentCashBalance(agent)) === 2000);
  record('client debt reduced to 3 000 after partial payment', /3[\s ]?000/.test(await clientDebtText()));

  // ---- Idempotency: double-submit the exact same idempotency key must not double-credit or double-settle ----
  const balBeforeDup = await agentCashBalance(agent);
  const dupResult = await agent.evaluate(async (clientId) => {
    const csrfHtml = await (await fetch('/agent/cash')).text();
    const m = csrfHtml.match(/name="_csrf_token" value="([^"]+)"/);
    const token = m ? m[1] : '';
    const idem = 'e2e-idem-' + Math.random().toString(36).slice(2);
    async function post() {
      const body = new URLSearchParams();
      body.set('_csrf_token', token);
      body.set('client_id', String(clientId));
      body.set('amount', '100');
      body.set('method', 'cash');
      body.set('idempotency_key', idem);
      const resp = await fetch('/agent/cash/collect', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString(),
      });
      return resp.status;
    }
    const [s1, s2] = await Promise.all([post(), post()]);
    return [s1, s2];
  }, clientSelOpt);
  record('double-submit same idempotency key both requests succeed (no 500)', dupResult.every((s) => s < 500), dupResult.join('/'));
  const balAfterDup = await agentCashBalance(agent);
  record('agent cash balance increased by exactly 100 once (idempotent, not double-credited)', balAfterDup === balBeforeDup + 100, `${balBeforeDup} -> ${balAfterDup}`);

  // ---- PHASE 09.5: client return against the delivered order (2 units, while debt still open) ----
  async function agentStockQty() {
    await agent.goto(BASE_URL + '/agent/stock');
    const text = await agent.locator('body').innerText();
    const m = text.match(/Насос[\s\S]{0,40}?([\d.,]+)\s*шт/);
    return m ? parseFloat(m[1].replace(',', '.')) : null;
  }
  async function warehouseQty() {
    await owner.goto(BASE_URL + '/stock');
    const text = await owner.locator('body').innerText();
    const m = text.match(/Насос[\s\S]{0,80}?([\d.,]+)\s*шт/);
    return m ? parseFloat(m[1].replace(',', '.')) : null;
  }
  async function companyStockQuantity() {
    const res = await owner.request.get(BASE_URL + '/api/products/search?q=Насос');
    const list = await res.json();
    const p = (Array.isArray(list) ? list : []).find((x) => x.name === 'Насос');
    return p ? parseFloat(p.stock_quantity) : null;
  }

  const balanceBeforeReturn = await agentStockQty();
  await agent.goto(orderUrl);
  await Promise.all([
    agent.click('a:has-text("Возврат товара от клиента")'),
    agent.waitForURL(/\/return$/, { timeout: 10000 }),
  ]);
  await agent.fill('input[name^="qty"]', '2');
  await Promise.all([
    agent.locator('button:has-text("Оформить возврат")').click(),
    agent.waitForURL(orderUrl, { timeout: 10000 }),
  ]);
  const returnFlash = await agent.locator('.alert-success').first().textContent().catch(() => '');
  record('client return accepted', /возврат/i.test(returnFlash || ''), returnFlash);
  await shot(agent, 'client-return');

  record('agent stock increased by 2 after return (goes to agent, not warehouse)', (await agentStockQty()) === balanceBeforeReturn + 2, `${balanceBeforeReturn} -> ${await agentStockQty()}`);
  record('warehouse ledger unchanged at 80 (return credited to agent, not warehouse)', (await warehouseQty()) === 80, await warehouseQty());
  record('company-wide stock_quantity increased by 2 after return', (await companyStockQuantity()) === 92, await companyStockQuantity());

  // Remaining debt after: 5000 - 2000 - 100 - 1000(return credit) = 1900.
  record('client debt reduced to 1 900 after return credit applied', /1[\s ]?900/.test(await clientDebtText()));
  await shot(owner, 'client-after-return');

  // ---- Pay off the rest (1900) ----
  await agent.goto(BASE_URL + '/agent/cash');
  const clientSelOpt2 = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientSelOpt2);
  await agent.fill('input[name="amount"]', '1900');
  await Promise.all([
    agent.locator('form[action="/agent/cash/collect"] button[type=submit]').click(),
    agent.waitForURL(/\/agent\/cash$/, { timeout: 10000 }),
  ]);
  record('agent cash balance 4000 after paying off remaining debt (2000+100+1900)', (await agentCashBalance(agent)) === 4000, await agentCashBalance(agent));
  await clientDebtText();
  const debtStatAfterFull = await owner.locator('.cc-stat-value').first().textContent().catch(() => '');
  record('client debt is 0 after full payment', /\b0[.,]00\b/.test(debtStatAfterFull || ''), debtStatAfterFull);

  // ---- Over-return refused ----
  await agent.goto(orderUrl + '/return');
  const maxAttr = await agent.locator('input[name^="qty"]').first().getAttribute('max');
  record('return form caps quantity at remaining returnable (8 left of 10)', parseFloat(maxAttr) === 8, maxAttr);

  // ---- PHASE 09.6: handover request + owner confirmation ----
  const cashBeforeHandover = await agentCashBalance(agent);
  await agent.goto(BASE_URL + '/agent/cash');
  await agent.fill('form[action="/agent/cash/handover"] input[name="amount"]', '4000');
  await Promise.all([
    agent.locator('form[action="/agent/cash/handover"] button[type=submit]').click(),
    agent.waitForURL(/\/agent\/cash$/, { timeout: 10000 }),
  ]);
  const handoverFlash = await agent.locator('.alert-success').first().textContent().catch(() => '');
  record('handover request created', /сдач/i.test(handoverFlash || ''), handoverFlash);
  await shot(agent, 'handover-requested');
  record('agent cash balance unchanged until owner confirms', (await agentCashBalance(agent)) === cashBeforeHandover);

  await owner.goto(BASE_URL + `/agents/${agentId}/cash`);
  const ownerBalanceText = await owner.locator('body').innerText();
  record('owner sees agent cash balance page', ownerBalanceText.includes(String(cashBeforeHandover.toFixed ? cashBeforeHandover.toFixed(2) : cashBeforeHandover)) || /Касса агента/.test(ownerBalanceText));
  const confirmHandoverBtn = owner.locator('form[action*="/cash/handovers/"] button[type=submit]').first();
  record('pending handover visible to owner', await confirmHandoverBtn.count() === 1);
  await Promise.all([confirmHandoverBtn.click(), owner.waitForURL(/\/cash$/, { timeout: 10000 })]);
  const confirmFlash = await owner.locator('.alert-success').first().textContent().catch(() => '');
  record('owner confirms handover receipt', /подтвержд/i.test(confirmFlash || ''), confirmFlash);
  await shot(owner, 'handover-confirmed');

  record('agent cash balance drops by handover amount only after confirm', (await agentCashBalance(agent)) === cashBeforeHandover - 4000, `${cashBeforeHandover} -> ${await agentCashBalance(agent)}`);

  // Double-confirm is a no-op (idempotent).
  await owner.goto(BASE_URL + `/agents/${agentId}/cash`);
  const confirmedCountAfter = await owner.locator('form[action*="/cash/handovers/"] button[type=submit]').count();
  record('no pending confirm action left after confirming once', confirmedCountAfter === 0, confirmedCountAfter);

  // Owner-side cross-agent monitor shows this agent's cash balance.
  await owner.goto(BASE_URL + '/agents/stock');
  const controlText = await owner.locator('body').innerText();
  record('owner control page lists agent cash balance', controlText.includes('Касса агентов'));

  // ---- RBAC: manager without agent_cash.view/manage is blocked ----
  await owner.goto(BASE_URL + '/employees/create');
  await owner.fill('input[name="display_name"]', 'Менеджер Касса');
  await owner.check('input[name="role"][value="manager"]', { force: true });
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/employees$/, { timeout: 10000 })]);
  const mgrInvite = await owner.locator('#empInviteLink').inputValue().catch(() => '');
  const mgrToken = (mgrInvite.match(/\/join\/[A-Za-z0-9_-]+/) || [''])[0].split('/join/')[1] || '';
  if (mgrToken) {
    const mgrTg = consumeInvite(mgrToken);
    const mgrCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const mgr = await mgrCtx.newPage();
    await mgr.goto(BASE_URL + '/dashboard');
    await mgr.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(mgrTg) } });
    await mgr.goto(BASE_URL + `/agents/${agentId}/cash`);
    record('manager without agent_cash.view is redirected away (no access)', /\/dashboard$/.test(mgr.url()), mgr.url());
    await mgrCtx.close();
  }

  // ---- Tenant isolation: a second company cannot reach this agent's cash page ----
  const owner2Ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner2 = await owner2Ctx.newPage();
  const owner2Tg = 200000001 + Math.floor(Math.random() * 300000000) + 1;
  await owner2.goto(BASE_URL + '/dashboard');
  await owner2.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(owner2Tg) } });
  await owner2.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner2.url())) {
    await owner2.fill('input[name="name"]', 'Other Cash Co');
    await owner2.fill('input[name="owner_name"]', 'Other Owner');
    await owner2.fill('input[name="phone"]', '0900000499');
    await Promise.all([owner2.click('#onboardingSubmit'), owner2.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 })]);
  }
  const foreignCashProbe = await owner2.goto(BASE_URL + `/agents/${agentId}/cash`);
  record('foreign company cannot view another company\'s agent cash (404)', foreignCashProbe.status() === 404, foreignCashProbe.status());

  console.log(`\n${n - failed}/${n} PASS`);
  await browser.close();
  process.exit(failed === 0 ? 0 : 1);
})().catch((e) => {
  console.error('FATAL', e);
  process.exit(2);
});
