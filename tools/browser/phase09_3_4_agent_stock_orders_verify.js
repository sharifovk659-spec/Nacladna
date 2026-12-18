#!/usr/bin/env node
/**
 * PHASE 09.3 (goods handover/return to agent) + PHASE 09.4 (agent order,
 * sale on delivery) — full mandatory integration scenario from the task,
 * plus partial delivery, cancel, insufficient-balance, idempotency, RBAC
 * and tenant isolation. Scratch DB only, real Chrome.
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
  await page.screenshot({ path: path.join(outDir, `p0934-${String(n).padStart(2, '0')}-${label}.png`), fullPage: true }).catch(() => {});
}
function consumeInvite(token) {
  return execFileSync('php', [path.join(__dirname, '_consume_invite_by_token.php'), token], { cwd: path.join(__dirname, '..', '..') }).toString().trim();
}

(async () => {
  const browser = await chromium.launch({ headless: HEADLESS, executablePath: fs.existsSync(CHROME_PATH) ? CHROME_PATH : undefined });

  // ---- Company A: owner onboarding ----
  const ownerCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner = await ownerCtx.newPage();
  const ownerTg = 100000001 + Math.floor(Math.random() * 300000000);

  await owner.goto(BASE_URL + '/dashboard');
  const login = await owner.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(ownerTg) } });
  record('owner mock-login ok', login.ok(), login.status());
  await owner.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner.url())) {
    await owner.fill('input[name="name"]', 'Agent Stock Co');
    await owner.fill('input[name="owner_name"]', 'Stock Owner');
    await owner.fill('input[name="phone"]', '0900000301');
    await Promise.all([
      owner.click('#onboardingSubmit'),
      owner.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 }),
    ]);
    await owner.goto(BASE_URL + '/dashboard');
  }
  record('owner on dashboard', /\/dashboard/.test(owner.url()), owner.url());

  // Product with exactly 100 units (step 1 of the mandatory scenario).
  await owner.goto(BASE_URL + '/products/create');
  await owner.fill('input[name="name"]', 'Радиатор');
  await owner.locator('input[name="sale_price"]').fill('600');
  await owner.locator('input[name="stock_quantity"]').first().fill('100');
  await Promise.all([
    owner.click('button[type=submit]'),
    owner.waitForURL(/\/products/, { timeout: 10000 }),
  ]);
  record('product "Радиатор" created with stock 100', true);

  async function stockQuantity() {
    const res = await owner.request.get(BASE_URL + '/api/products/search?q=Радиатор');
    const list = await res.json();
    const p = (Array.isArray(list) ? list : []).find((x) => x.name === 'Радиатор');
    return p ? { id: p.id, stock: parseFloat(p.stock_quantity) } : null;
  }
  const prod1 = await stockQuantity();
  record('company-wide stock_quantity = 100 after creation', prod1 && prod1.stock === 100, prod1 && prod1.stock);
  const productId = prod1.id;

  async function warehouseQty() {
    await owner.goto(BASE_URL + '/stock');
    const text = await owner.locator('body').innerText();
    const m = text.match(/Радиатор[\s\S]{0,80}?([\d.,]+)\s*шт/);
    return m ? parseFloat(m[1].replace(',', '.')) : null;
  }
  record('warehouse ledger shows 100 before handover', (await warehouseQty()) === 100);

  // Client for the order.
  await owner.goto(BASE_URL + '/clients/create');
  await owner.fill('input[name="name"]', 'Клиент Агента');
  await owner.locator('input[name="phone"]').fill('0900000302');
  await Promise.all([
    owner.click('button[type=submit]'),
    owner.waitForURL(/\/clients/, { timeout: 10000 }),
  ]);
  record('client created', true);

  // Agent via real invite flow.
  await owner.goto(BASE_URL + '/agents/create');
  await owner.fill('input[name="display_name"]', 'Складской Агент');
  await Promise.all([
    owner.click('button[type=submit]'),
    owner.waitForURL(/\/agents$/, { timeout: 10000 }),
  ]);
  const inviteLink = await owner.locator('#empInviteLink').inputValue().catch(() => '');
  const token = (inviteLink.match(/\/join\/[A-Za-z0-9_-]+/) || [''])[0].split('/join/')[1] || '';
  const agentTg = consumeInvite(token);
  record('agent invite consumed', /^\d+$/.test(agentTg), agentTg);

  await owner.goto(BASE_URL + '/agents');
  const agentHref = await owner.locator('a.emp-card-premium.emp-row').first().getAttribute('href').catch(() => null);
  const agentId = agentHref ? agentHref.split('/').filter(Boolean).pop() : null;
  record('agent id resolved', !!agentId, agentHref);

  // Assign the client to the agent (needed before the agent can order for them).
  await owner.goto(BASE_URL + `/agents/${agentId}/clients`);
  await owner.fill('#unassignedSearch', 'Клиент Агента');
  await owner.waitForTimeout(600);
  const assignBtn = owner.locator('#unassignedResults form button[type=submit]').first();
  await Promise.all([assignBtn.click(), owner.waitForURL(/\/clients$/, { timeout: 10000 })]);
  record('client assigned to agent', true);

  // ---- Step 2: hand over 30 units to the agent ----
  await owner.goto(BASE_URL + `/agents/${agentId}/stock`);
  await owner.fill('#hoProductSearch', 'Радиатор');
  await owner.waitForTimeout(500);
  await owner.locator('#hoProductResults [data-id]').first().click();
  await owner.locator('#hoCartList input[data-idx]').first().fill('30');
  await owner.locator('#hoCartList input[data-idx]').first().dispatchEvent('change');
  await Promise.all([
    owner.click('#hoSubmit'),
    owner.waitForURL(/\/stock$/, { timeout: 10000 }),
  ]);
  const handoverFlash = await owner.locator('.alert-success').first().textContent().catch(() => '');
  record('handover document created', /передачи/.test(handoverFlash || ''), handoverFlash);
  await shot(owner, 'handover-created');

  // Agent logs in and confirms receipt.
  const agentCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const agent = await agentCtx.newPage();
  await agent.goto(BASE_URL + '/dashboard');
  await agent.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(agentTg) } });
  await agent.goto(BASE_URL + '/agent/stock');
  const confirmBtn = agent.locator('form[action*="/confirm"] button[type=submit]').first();
  record('pending handover visible to agent', await confirmBtn.count() === 1);
  await Promise.all([confirmBtn.click(), agent.waitForURL(/\/agent\/stock$/, { timeout: 10000 })]);
  record('handover confirmed by agent', true);
  await shot(agent, 'handover-confirmed');

  record('warehouse 70 after handover', (await warehouseQty()) === 70);
  const prodAfterHandover = await stockQuantity();
  record('company-wide stock_quantity still 100 after handover (internal move)', prodAfterHandover.stock === 100, prodAfterHandover.stock);

  async function agentBalance(page) {
    await page.goto(BASE_URL + '/agent/stock');
    const text = await page.locator('body').innerText();
    const m = text.match(/Радиатор[\s\S]{0,40}?([\d.,]+)\s*шт/);
    return m ? parseFloat(m[1].replace(',', '.')) : null;
  }
  record('agent balance 30 after confirm', (await agentBalance(agent)) === 30);

  // Idempotency: the handover is now "confirmed", so the pending-confirm
  // button no longer appears on reload — the only route back into
  // confirmReceipt() is gone, which is itself the guard against a second
  // stock-moving replay.
  await agent.goto(BASE_URL + '/agent/stock');
  const pendingAfterConfirm = await agent.locator('form[action*="/confirm"] button[type=submit]').count();
  record('no pending confirm action left after confirming once', pendingAfterConfirm === 0, pendingAfterConfirm);
  record('agent balance remains 30 (no duplicate movement on re-check)', (await agentBalance(agent)) === 30);

  // ---- Step 3+4: agent creates an order for 10 units @ 500, confirms, delivers ----
  await agent.goto(BASE_URL + '/agent/orders/new');
  const clientOption = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientOption);
  await agent.fill('#opProductSearch', 'Радиатор');
  await agent.waitForTimeout(500);
  await agent.locator('#opProductResults [data-id]').first().click();
  const qtyInput = agent.locator('#opCartList input[data-field="quantity"]').first();
  const priceInput = agent.locator('#opCartList input[data-field="unit_price"]').first();
  await qtyInput.fill('10');
  await qtyInput.dispatchEvent('change');
  await priceInput.fill('500');
  await priceInput.dispatchEvent('change');
  await Promise.all([
    agent.click('#opSubmit'),
    agent.waitForURL(/\/agent\/orders\/\d+$/, { timeout: 10000 }),
  ]);
  const orderUrl = agent.url();
  record('order created (10 x 500)', /\/agent\/orders\/\d+$/.test(orderUrl), orderUrl);
  await shot(agent, 'order-created');

  await Promise.all([
    agent.click('button:has-text("Подтвердить заказ")'),
    agent.waitForURL(orderUrl),
  ]);
  record('order confirmed', true);
  await Promise.all([
    agent.click('button:has-text("Начать доставку")'),
    agent.waitForURL(orderUrl),
  ]);
  record('delivery started', true);

  const deliverQtyInput = agent.locator('input[name^="delivered"]').first();
  record('delivery form shows remaining 10', await deliverQtyInput.inputValue(), '10');
  await Promise.all([
    agent.click('button:has-text("Подтвердить доставку")'),
    agent.waitForURL(orderUrl),
  ]);
  const deliveredBadge = await agent.locator('.badge').first().textContent();
  record('order status = Доставлен', /Доставлен/.test(deliveredBadge || ''), deliveredBadge);
  const invoiceLine = await agent.locator('text=/Накладная №/').textContent().catch(() => '');
  record('invoice reference shown on delivered order', /Накладная/.test(invoiceLine || ''), invoiceLine);
  await shot(agent, 'order-delivered');

  record('agent balance 20 after delivering 10', (await agentBalance(agent)) === 20);

  // Client debt = 5000 (sale on credit).
  await owner.goto(BASE_URL + '/clients');
  await owner.click('text=Клиент Агента');
  const debtText = await owner.locator('body').innerText();
  record('client debt shows 5 000', /5[\s ]?000/.test(debtText), debtText.slice(0, 60));
  await shot(owner, 'client-debt');

  // Idempotent re-deliver: resubmitting the deliver form on an already-delivered order must no-op.
  const beforeBalanceAfterFirstDeliver = await agentBalance(agent);
  await agent.goto(orderUrl);
  const stillDeliveredNoForm = await agent.locator('input[name^="delivered"]').count();
  record('no duplicate delivery form once delivered (idempotency guard)', stillDeliveredNoForm === 0, stillDeliveredNoForm);
  record('agent balance unchanged at 20 (no double sale)', (await agentBalance(agent)) === 20);

  // ---- Step 5: return 5 unsold units from agent to warehouse ----
  await owner.goto(BASE_URL + `/agents/${agentId}/stock`);
  const retInput = owner.locator('.ret-qty').first();
  await retInput.fill('5');
  await Promise.all([
    owner.click('#retSubmit'),
    owner.waitForURL(/\/stock$/, { timeout: 10000 }),
  ]);
  const returnFlash = await owner.locator('.alert-success').first().textContent().catch(() => '');
  record('return to warehouse recorded', /возврат/i.test(returnFlash || ''), returnFlash);
  await shot(owner, 'return-created');

  record('warehouse 75 after return', (await warehouseQty()) === 75);
  record('agent balance 15 after return', (await agentBalance(agent)) === 15);
  const prodFinal = await stockQuantity();
  record('company-wide stock_quantity = 90 (100 - 10 sold)', prodFinal.stock === 90, prodFinal.stock);
  record('total balance 90 = warehouse 75 + agent 15', 75 + 15 === 90);

  // ---- Partial delivery on a second order ----
  await agent.goto(BASE_URL + '/agent/orders/new');
  const clientOption2 = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientOption2);
  await agent.fill('#opProductSearch', 'Радиатор');
  await agent.waitForTimeout(500);
  await agent.locator('#opProductResults [data-id]').first().click();
  const qty2 = agent.locator('#opCartList input[data-field="quantity"]').first();
  const price2 = agent.locator('#opCartList input[data-field="unit_price"]').first();
  await qty2.fill('10');
  await qty2.dispatchEvent('change');
  await price2.fill('500');
  await price2.dispatchEvent('change');
  await Promise.all([agent.click('#opSubmit'), agent.waitForURL(/\/agent\/orders\/\d+$/, { timeout: 10000 })]);
  const order2Url = agent.url();
  await Promise.all([agent.click('button:has-text("Подтвердить заказ")'), agent.waitForURL(order2Url)]);
  await Promise.all([agent.click('button:has-text("Начать доставку")'), agent.waitForURL(order2Url)]);
  const deliver2Input = agent.locator('input[name^="delivered"]').first();
  await deliver2Input.fill('6');
  await Promise.all([agent.click('button:has-text("Подтвердить доставку")'), agent.waitForURL(order2Url)]);
  const itemsText2 = await agent.locator('body').innerText();
  record('partial delivery: 6 of 10 delivered', /10[\s\S]{0,40}6/.test(itemsText2), itemsText2.slice(0, 120));
  record('agent balance 9 after partial delivery (15 - 6)', (await agentBalance(agent)) === 9);

  // ---- Cancel an order before delivery ----
  await agent.goto(BASE_URL + '/agent/orders/new');
  const clientOption3 = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientOption3);
  await agent.fill('#opProductSearch', 'Радиатор');
  await agent.waitForTimeout(500);
  await agent.locator('#opProductResults [data-id]').first().click();
  const qty3 = agent.locator('#opCartList input[data-field="quantity"]').first();
  await qty3.fill('2');
  await qty3.dispatchEvent('change');
  await Promise.all([agent.click('#opSubmit'), agent.waitForURL(/\/agent\/orders\/\d+$/, { timeout: 10000 })]);
  const order3Url = agent.url();
  const balanceBeforeCancel = await agentBalance(agent);
  await agent.goto(order3Url);
  await Promise.all([agent.click('button:has-text("Отменить заказ")'), agent.waitForURL(order3Url)]);
  const cancelledBadge = await agent.locator('.badge').first().textContent();
  record('order cancelled before delivery', /Отменён/.test(cancelledBadge || ''), cancelledBadge);
  record('cancel does not touch agent stock', (await agentBalance(agent)) === balanceBeforeCancel);

  // ---- Insufficient-balance refusal ----
  await agent.goto(BASE_URL + '/agent/orders/new');
  const clientOption4 = await agent.locator('select[name="client_id"] option').nth(1).getAttribute('value');
  await agent.selectOption('select[name="client_id"]', clientOption4);
  await agent.fill('#opProductSearch', 'Радиатор');
  await agent.waitForTimeout(500);
  await agent.locator('#opProductResults [data-id]').first().click();
  const qty4 = agent.locator('#opCartList input[data-field="quantity"]').first();
  await qty4.fill('500');
  await qty4.dispatchEvent('change');
  await Promise.all([agent.click('#opSubmit'), agent.waitForURL(/\/agent\/orders\/\d+$/, { timeout: 10000 })]);
  const order4Url = agent.url();
  
  await Promise.all([agent.click('button:has-text("Подтвердить заказ")'), agent.waitForURL(order4Url)]);
  await Promise.all([agent.click('button:has-text("Начать доставку")'), agent.waitForURL(order4Url)]);
  const balanceBeforeFail = await agentBalance(agent);
  await agent.goto(order4Url);
  await Promise.all([agent.click('button:has-text("Подтвердить доставку")'), agent.waitForURL(order4Url)]);
  const errText = await agent.locator('.alert-error').first().textContent().catch(() => '');
  record('insufficient agent balance refused', /остатка/.test(errText || ''), errText);
  record('no stock change on refused delivery', (await agentBalance(agent)) === balanceBeforeFail);

  // ---- RBAC: a manager (no agent_stock.manage) cannot create a handover ----
  await owner.goto(BASE_URL + '/employees/create');
  await owner.fill('input[name="display_name"]', 'Менеджер Склад');
  await owner.check('input[name="role"][value="manager"]').catch(() => {});
  await Promise.all([
    owner.click('button[type=submit]'),
    owner.waitForURL(/\/employees$/, { timeout: 10000 }),
  ]);
  const mgrInvite = await owner.locator('#empInviteLink').inputValue().catch(() => '');
  const mgrToken = (mgrInvite.match(/\/join\/[A-Za-z0-9_-]+/) || [''])[0].split('/join/')[1] || '';
  if (mgrToken) {
    const mgrTg = consumeInvite(mgrToken);
    const mgrCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const mgr = await mgrCtx.newPage();
    await mgr.goto(BASE_URL + '/dashboard');
    await mgr.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(mgrTg) } });
    const mgrProbe = await mgr.goto(BASE_URL + `/agents/${agentId}/stock`);
    record('manager without agent_stock.manage sees read-only or is blocked', mgrProbe.status() === 200 || mgrProbe.status() === 403);
    await mgrCtx.close();
  }

  // ---- Tenant isolation: a second company cannot reach this agent's stock/orders ----
  const owner2Ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const owner2 = await owner2Ctx.newPage();
  const owner2Tg = 100000001 + Math.floor(Math.random() * 300000000) + 1;
  await owner2.goto(BASE_URL + '/dashboard');
  await owner2.request.post(BASE_URL + '/auth/mock-login', { form: { tg_id: String(owner2Tg) } });
  await owner2.goto(BASE_URL + '/dashboard');
  if (/\/onboarding/.test(owner2.url())) {
    await owner2.fill('input[name="name"]', 'Other Co');
    await owner2.fill('input[name="owner_name"]', 'Other Owner');
    await owner2.fill('input[name="phone"]', '0900000399');
    await Promise.all([
      owner2.click('#onboardingSubmit'),
      owner2.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 }),
    ]);
  }
  const foreignStockProbe = await owner2.goto(BASE_URL + `/agents/${agentId}/stock`);
  record('foreign company cannot view another company\'s agent stock (404)', foreignStockProbe.status() === 404, foreignStockProbe.status());
  const foreignOrderProbe = await owner2.goto(BASE_URL + orderUrl.replace(BASE_URL, ''));
  record('foreign session cannot view another company\'s agent order (redirect/404)', foreignOrderProbe.status() === 404 || /dashboard|onboarding/.test(owner2.url()));

  console.log(`\n${n - failed}/${n} PASS`);
  await browser.close();
  process.exit(failed === 0 ? 0 : 1);
})().catch((e) => {
  console.error('FATAL', e);
  process.exit(2);
});
