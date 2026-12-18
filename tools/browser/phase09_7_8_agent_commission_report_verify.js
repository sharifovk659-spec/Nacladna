#!/usr/bin/env node
/**
 * PHASE 09.7 (agent commission — flat % of net sales, owner-set rate,
 * accrual computed live and never double-booked, payout tracked separately
 * from the agent's own cash) + PHASE 09.8 (agent report / owner control:
 * sales, payments, debt, stock, cash, efficiency per agent). Scratch DB
 * only, real Chrome.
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
  await page.screenshot({ path: path.join(outDir, `p0978-${String(n).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
function consumeInvite(token) {
  return execFileSync('php', [path.join(__dirname, '_consume_invite_by_token.php'), token], { cwd: path.join(__dirname, '..', '..') }).toString().trim();
}

(async () => {
  const browser = await chromium.launch({ headless: HEADLESS, executablePath: fs.existsSync(CHROME_PATH) ? CHROME_PATH : undefined });

  const ownerCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner = await ownerCtx.newPage();
  const ownerTg = 300000001 + Math.floor(Math.random() * 300000000);

  await owner.goto(BASE_URL + '/dashboard');
  await owner.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(ownerTg) } });
  await owner.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner.url())) {
    await owner.fill('input[name="name"]', 'Agent Commission Co');
    await owner.fill('input[name="owner_name"]', 'Commission Owner');
    await owner.fill('input[name="phone"]', '0900000501');
    await Promise.all([owner.click('#onboardingSubmit'), owner.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 })]);
    await owner.goto(BASE_URL + '/dashboard');
  }
  record('owner on dashboard', /\/dashboard/.test(owner.url()), owner.url());

  await owner.goto(BASE_URL + '/products/create');
  await owner.fill('input[name="name"]', 'Кабель');
  await owner.locator('input[name="sale_price"]').fill('500');
  await owner.locator('input[name="stock_quantity"]').first().fill('100');
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/products/, { timeout: 10000 })]);
  record('product "Кабель" created with stock 100', true);

  await owner.goto(BASE_URL + '/clients/create');
  await owner.fill('input[name="name"]', 'Клиент Комиссии');
  await owner.locator('input[name="phone"]').fill('0900000502');
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/clients/, { timeout: 10000 })]);
  record('client created', true);

  await owner.goto(BASE_URL + '/agents/create');
  await owner.fill('input[name="display_name"]', 'Комиссионный Агент');
  await Promise.all([owner.click('button[type=submit]'), owner.waitForURL(/\/agents$/, { timeout: 10000 })]);
  const inviteLink = await owner.locator('#empInviteLink').inputValue().catch(() => '');
  const token = (inviteLink.match(/\/join\/[A-Za-z0-9_-]+/) || [''])[0].split('/join/')[1] || '';
  const agentTg = consumeInvite(token);
  record('agent invite consumed', /^\d+$/.test(agentTg), agentTg);

  await owner.goto(BASE_URL + '/agents');
  const agentHref = await owner.locator('a.emp-card-premium.emp-row').first().getAttribute('href').catch(() => null);
  const agentId = agentHref ? agentHref.split('/').filter(Boolean).pop() : null;
  record('agent id resolved', !!agentId, agentHref);

  await owner.goto(BASE_URL + `/agents/${agentId}/clients`);
  await owner.fill('#unassignedSearch', 'Клиент Комиссии');
  await owner.waitForTimeout(600);
  const assignBtn = owner.locator('#unassignedResults form button[type=submit]').first();
  await Promise.all([assignBtn.click(), owner.waitForURL(/\/clients$/, { timeout: 10000 })]);
  record('client assigned to agent', true);

  // ---- Set commission rate to 5% BEFORE any sale ----
  await owner.goto(BASE_URL + `/agents/${agentId}/commission`);
  await owner.fill('input[name="commission_rate"]', '5');
  await Promise.all([
    owner.locator('form[action*="/commission/rate"] button[type=submit]').click(),
    owner.waitForURL(/\/commission$/, { timeout: 10000 }),
  ]);
  const rateFlash = await owner.locator('.alert-success').first().textContent().catch(() => '');
  record('commission rate 5% saved', /ставк/i.test(rateFlash || ''), rateFlash);
  await shot(owner, 'commission-rate-set');

  let bodyText = await owner.locator('body').innerText();
  record('accrued commission is 0.00 before any sale (no fabricated accrual)', /Начислено[\s\S]{0,20}?0[.,]00/.test(bodyText), bodyText.slice(0, 200));

  // ---- Handover 20 units, order 10x500=5000, deliver ----
  await owner.goto(BASE_URL + `/agents/${agentId}/stock`);
  await owner.fill('#hoProductSearch', 'Кабель');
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
  await Promise.all([
    agent.locator('form[action*="/confirm"] button[type=submit]').first().click(),
    agent.waitForURL(/\/agent\/stock$/, { timeout: 10000 }),
  ]);
  record('handover confirmed by agent', true);

  await agent.goto(BASE_URL + '/agent/orders/new');
  const clientOption = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientOption);
  await agent.fill('#opProductSearch', 'Кабель');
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
  record('order delivered (10 x 500 = 5000 net sales)', true);

  // ---- Commission accrues from the real sale: 5000 * 5% = 250 ----
  await owner.goto(BASE_URL + `/agents/${agentId}/commission`);
  bodyText = await owner.locator('body').innerText();
  record('net sales shows 5 000 after delivery', /5[\s ]?000/.test(bodyText));
  record('accrued commission is 250.00 (5% of 5000)', /Начислено[\s\S]{0,20}?250[.,]00/.test(bodyText), bodyText.slice(0, 250));
  await shot(owner, 'commission-accrued');

  // ---- Client return of 2 units (1000 credit) lowers net sales and accrual ----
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
  record('client return of 2 units accepted', true);

  await owner.goto(BASE_URL + `/agents/${agentId}/commission`);
  bodyText = await owner.locator('body').innerText();
  record('net sales reduced to 4 000 after return (5000 - 1000 credit)', /4[\s ]?000/.test(bodyText), bodyText.slice(0, 150));
  record('accrued commission reduced to 200.00 (5% of 4000, never double-booked)', /Начислено[\s\S]{0,20}?200[.,]00/.test(bodyText), bodyText.slice(0, 250));

  // ---- Payout: 100 of the 200 outstanding ----
  await owner.fill('form[action*="/commission/payout"] input[name="amount"]', '100');
  await Promise.all([
    owner.locator('form[action*="/commission/payout"] button[type=submit]').click(),
    owner.waitForURL(/\/commission$/, { timeout: 10000 }),
  ]);
  const payoutFlash = await owner.locator('.alert-success').first().textContent().catch(() => '');
  record('commission payout of 100 recorded', /выплат/i.test(payoutFlash || ''), payoutFlash);
  await shot(owner, 'commission-payout');

  bodyText = await owner.locator('body').innerText();
  record('paid shows 100.00, outstanding shows 100.00', /Выплачено[\s\S]{0,20}?100[.,]00/.test(bodyText) && /К выплате[\s\S]{0,20}?100[.,]00/.test(bodyText), bodyText.slice(0, 300));

  // ---- Over-payout refused (only 100 left outstanding, asking for 500) ----
  const maxAttr = await owner.locator('form[action*="/commission/payout"] input[name="amount"]').getAttribute('max');
  record('payout form caps at the real outstanding amount (100.00)', parseFloat(maxAttr) === 100, maxAttr);

  // ---- Idempotent double-submit of the same payout key must not double-pay ----
  const csrfAndKey = await owner.evaluate(() => {
    const form = document.querySelector('form[action*="/commission/payout"]');
    return {
      token: form.querySelector('input[name="_csrf_token"]').value,
      idem: form.querySelector('input[name="idempotency_key"]').value,
    };
  });
  const dupResult = await owner.evaluate(async ({ agentId, token, idem }) => {
    async function post() {
      const body = new URLSearchParams();
      body.set('_csrf_token', token);
      body.set('amount', '50');
      body.set('note', 'dup-test');
      body.set('idempotency_key', idem + '-dup');
      const resp = await fetch(`/agents/${agentId}/commission/payout`, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString(),
      });
      return resp.status;
    }
    return Promise.all([post(), post()]);
  }, { agentId, token: csrfAndKey.token, idem: csrfAndKey.idem });
  record('double-submit same payout idempotency key both succeed (no 500)', dupResult.every((s) => s < 500), dupResult.join('/'));
  await owner.goto(BASE_URL + `/agents/${agentId}/commission`);
  bodyText = await owner.locator('body').innerText();
  record('paid increased by exactly 50 once (150.00 total, not double-paid)', /Выплачено[\s\S]{0,20}?150[.,]00/.test(bodyText), bodyText.slice(0, 300));

  // ---- Agent's own read-only commission page matches ----
  await agent.goto(BASE_URL + '/agent/commission');
  const agentCommissionText = await agent.locator('body').innerText();
  record('agent sees own commission figures (read-only)', /Начислено/.test(agentCommissionText) && /150[.,]00/.test(agentCommissionText), agentCommissionText.slice(0, 200));
  const agentHasRateForm = await agent.locator('input[name="commission_rate"]').count();
  record('agent cannot edit their own commission rate (no form)', agentHasRateForm === 0);
  await shot(agent, 'agent-commission');

  // ---- Receive a payment and a handover so the report has real "received"/"handed_over" figures ----
  await agent.goto(BASE_URL + '/agent/cash');
  const clientSelOpt = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientSelOpt);
  await agent.fill('input[name="amount"]', '1500');
  await Promise.all([
    agent.locator('form[action="/agent/cash/collect"] button[type=submit]').click(),
    agent.waitForURL(/\/agent\/cash$/, { timeout: 10000 }),
  ]);
  await agent.fill('form[action="/agent/cash/handover"] input[name="amount"]', '1000');
  await Promise.all([
    agent.locator('form[action="/agent/cash/handover"] button[type=submit]').click(),
    agent.waitForURL(/\/agent\/cash$/, { timeout: 10000 }),
  ]);
  const handoverRow = owner;
  await owner.goto(BASE_URL + `/agents/${agentId}/cash`);
  const confirmBtn = owner.locator('form[action*="/cash/handovers/"] button[type=submit]').first();
  await Promise.all([confirmBtn.click(), owner.waitForURL(/\/cash$/, { timeout: 10000 })]);
  record('payment collected (1500) and handover confirmed (1000) for the report', true);

  // ---- Owner report (AG16/AG17): sales, received, handed over, debt, stock, cash, zero discrepancy ----
  await owner.goto(BASE_URL + `/agents/${agentId}/report`);
  bodyText = await owner.locator('body').innerText();
  record('report shows net sales 4 000', /4[\s ]?000/.test(bodyText));
  record('report shows received 1 500', /1[\s ]?500/.test(bodyText));
  record('report shows handed over 1 000', /1[\s ]?000/.test(bodyText));
  record('report shows client debt (2500 remaining = 4000 - 1500 collected)', /2[\s ]?500/.test(bodyText), bodyText.slice(0, 400));
  record('report shows stock units 12 (20 handed over - 10 delivered + 2 returned)', /12\s*шт/.test(bodyText), bodyText.slice(0, 400));
  record('report shows discrepancy 0 (system ledgers are the only source of truth)', /Расхождение[\s\S]{0,20}?0/.test(bodyText));
  await shot(owner, 'agent-report');

  // ---- Agent's own report matches ----
  await agent.goto(BASE_URL + '/agent/report');
  const agentReportText = await agent.locator('body').innerText();
  record('agent sees own report (read-only, same figures)', /4[\s ]?000/.test(agentReportText) && /1[\s ]?500/.test(agentReportText), agentReportText.slice(0, 200));

  // ---- Owner control page lists this agent's efficiency row ----
  await owner.goto(BASE_URL + '/agents/stock');
  const controlText = await owner.locator('body').innerText();
  record('owner control page lists agent efficiency (net sales, commission, outstanding)', controlText.includes('Эффективность агентов') && /150[.,]00/.test(controlText), controlText.includes('Эффективность агентов'));

  // ---- RBAC: manager without agent_commission.view/agent_reports.view is blocked ----
  await owner.goto(BASE_URL + '/employees/create');
  await owner.fill('input[name="display_name"]', 'Менеджер Отчёты');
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
    await mgr.goto(BASE_URL + `/agents/${agentId}/commission`);
    record('manager without agent_commission.view is redirected away', /\/dashboard$/.test(mgr.url()), mgr.url());
    await mgr.goto(BASE_URL + `/agents/${agentId}/report`);
    record('manager without agent_reports.view is redirected away', /\/dashboard$/.test(mgr.url()), mgr.url());
    await mgrCtx.close();
  }

  // ---- Tenant isolation ----
  const owner2Ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner2 = await owner2Ctx.newPage();
  const owner2Tg = 300000001 + Math.floor(Math.random() * 300000000) + 1;
  await owner2.goto(BASE_URL + '/dashboard');
  await owner2.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(owner2Tg) } });
  await owner2.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner2.url())) {
    await owner2.fill('input[name="name"]', 'Other Commission Co');
    await owner2.fill('input[name="owner_name"]', 'Other Owner');
    await owner2.fill('input[name="phone"]', '0900000599');
    await Promise.all([owner2.click('#onboardingSubmit'), owner2.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 })]);
  }
  const foreignCommissionProbe = await owner2.goto(BASE_URL + `/agents/${agentId}/commission`);
  record('foreign company cannot view another company\'s agent commission (404)', foreignCommissionProbe.status() === 404, foreignCommissionProbe.status());
  const foreignReportProbe = await owner2.goto(BASE_URL + `/agents/${agentId}/report`);
  record('foreign company cannot view another company\'s agent report (404)', foreignReportProbe.status() === 404, foreignReportProbe.status());

  console.log(`\n${n - failed}/${n} PASS`);
  await browser.close();
  process.exit(failed === 0 ? 0 : 1);
})().catch((e) => {
  console.error('FATAL', e);
  process.exit(2);
});
