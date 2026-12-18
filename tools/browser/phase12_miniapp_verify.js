#!/usr/bin/env node
/** PHASE 12 — Telegram Mini App (local, scratch). Signs initData with the scratch bot token (never printed), runs the real
 *  /mini-app → /api/auth/telegram → app flow in a Telegram-like mobile viewport with a window.Telegram.WebApp stub, completes a sale,
 *  and verifies signature rejection cases, iframe/CSP policy and cookie flags. NOT verifiable here: real Telegram Web/Android/iOS clients. */
const { chromium } = require('playwright-core');
const crypto = require('crypto'); const fs = require('fs'); const path = require('path'); const http = require('http');
const BASE = process.env.BASE_URL || 'http://localhost:8001'; const OTHER = 'http://localhost:8000';
if (!/localhost|127\.0\.0\.1/.test(BASE)) { process.exit(2); }
const TOKEN = process.env.TELEGRAM_BOT_TOKEN || '999999:E2E_SYNTHETIC_BOT_TOKEN'; // scratch-router.php's synthetic token (not a real bot) if (!TOKEN) { console.error('no scratch bot token in env'); process.exit(2); }
const results = []; let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; results.push({ n, name, ok, d: String(d ?? '').slice(0, 200) }); console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined ? ' :: ' + String(d).slice(0, 140) : ''}`); };
function sign(user, { authDate = Math.floor(Date.now() / 1000), token = TOKEN, tamper = false } = {}) {
  const params = { auth_date: String(authDate), query_id: 'AAH' + crypto.randomBytes(6).toString('hex'), user: JSON.stringify(user) };
  const check = Object.keys(params).sort().map((k) => `${k}=${params[k]}`).join('\n');
  const secret = crypto.createHmac('sha256', 'WebAppData').update(token).digest();
  const hash = crypto.createHmac('sha256', secret).update(check).digest('hex');
  if (tamper) params.user = JSON.stringify({ ...user, id: user.id + 1 });
  return new URLSearchParams({ ...params, hash }).toString();
}
const tgUser = () => ({ id: 700000000 + Math.floor(Math.random() * 99999999), first_name: 'Мини', last_name: 'Апп', username: 'mini' + Date.now() % 100000, language_code: 'ru' });
const login = (page, initData) => page.request.post(BASE + '/api/auth/telegram', { form: { initData } });

(async () => {
  const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  // ---- signature policy (server) ----
  const u = tgUser(); const ctx0 = await browser.newContext(); const p0 = await ctx0.newPage();
  const bad = [
    ['tampered payload', sign(u, { tamper: true })],
    ['signed with a different bot token', sign(u, { token: '123456:WRONG' })],
    ['expired (2 h old)', sign(u, { authDate: Math.floor(Date.now() / 1000) - 7200 })],
    ['empty initData', ''],
  ];
  const codes = []; for (const [, d] of bad) { const r = await login(p0, d); codes.push(r.status()); }
  rec('initData rejected (401): tampered / wrong bot / expired / empty', codes.every((c) => c === 401), codes.join(','));
  const noSess = await p0.request.get(BASE + '/dashboard', { maxRedirects: 0 }); rec('rejected login leaves no session (dashboard redirects)', [301, 302, 303].includes(noSess.status()), noSess.status());
  const good = sign(u); const r1 = await login(p0, good); const j1 = await r1.json().catch(() => ({}));
  rec('valid signed initData accepted; new user routed to onboarding', r1.status() === 200 && j1.success === true && j1.onboarding_required === true, `${r1.status()} onb=${j1.onboarding_required}`);
  const r2 = await login(p0, good); rec('replay of the same initData refused (401)', r2.status() === 401, r2.status());
  await ctx0.close();

  // ---- headers / cookie policy ----
  const h = {}; for (const url of ['/mini-app', '/dashboard', '/invoices', '/admin', '/admin/dashboard']) { const r = await fetch(BASE + url, { redirect: 'manual' }); h[url] = { xfo: r.headers.get('x-frame-options'), csp: r.headers.get('content-security-policy') || '' }; }
  rec('Mini App + CRM pages: CSP frame-ancestors = Telegram origins + self, NO X-Frame-Options', ['/mini-app', '/dashboard', '/invoices'].every((k) => !h[k].xfo && /frame-ancestors https:\/\/web\.telegram\.org https:\/\/\*\.telegram\.org 'self'/.test(h[k].csp)), JSON.stringify(Object.fromEntries(Object.entries(h).slice(0, 3).map(([k, v]) => [k, !!v.xfo]))));
  rec('super-admin panel stays X-Frame-Options: SAMEORIGIN (no Telegram embedding)', h['/admin'].xfo === 'SAMEORIGIN' && h['/admin/dashboard'].xfo === 'SAMEORIGIN', `${h['/admin'].xfo}/${h['/admin/dashboard'].xfo}`);

  // ---- real flow in a Telegram-like phone viewport ----
  const mu = tgUser(); const initData = sign(mu);
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36 Telegram-Android/10.9' });
  await ctx.addInitScript((d) => { window.Telegram = { WebApp: { initData: d, initDataUnsafe: { user: JSON.parse(new URLSearchParams(d).get('user')) }, ready() {}, expand() {}, close() {}, disableVerticalSwipes() {}, setHeaderColor() {}, themeParams: {}, safeAreaInset: { top: 0, bottom: 0 }, platform: 'android', version: '7.10', HapticFeedback: { impactOccurred() {}, notificationOccurred() {} }, MainButton: { show() {}, hide() {}, setText() {}, onClick() {}, offClick() {} }, BackButton: { show() {}, hide() {}, onClick() {}, offClick() {} } } }; }, initData);
  await ctx.route(/telegram\.org\/js\/telegram-web-app\.js/, (r) => r.fulfill({ status: 200, contentType: 'application/javascript', body: '/* SDK replaced by the test stub */' }));
  const page = await ctx.newPage(); const errs = []; page.on('pageerror', (e) => errs.push(e.message.slice(0, 80)));
  await page.goto(BASE + '/mini-app');
  await page.waitForURL(/\/onboarding|\/dashboard/, { timeout: 15000 }).catch(() => {});
  rec('/mini-app auto-logs in via window.Telegram.WebApp.initData (new user → onboarding)', /\/onboarding/.test(page.url()), page.url().replace(BASE, ''));
  const ck = (await ctx.cookies()).find((c) => /sess/i.test(c.name)); rec('session cookie is HttpOnly (SameSite=None;Secure only applies over HTTPS — NOT VERIFIED locally)', !!ck && ck.httpOnly, ck ? `httpOnly=${ck.httpOnly} sameSite=${ck.sameSite}` : 'no cookie');
  await page.fill('input[name="name"]', 'Mini Wholesale'); await page.fill('input[name="owner_name"]', 'Мини Владелец'); await page.fill('input[name="phone"]', '0900000801');
  await Promise.all([page.click('#onboardingSubmit'), page.waitForURL(/\/onboarding\/success|\/dashboard/, { timeout: 10000 })]);
  await page.goto(BASE + '/products/create'); await page.fill('input[name="name"]', 'Мини-товар'); await page.locator('input[name="sale_price"]').fill('250'); await page.locator('input[name="stock_quantity"]').first().fill('40'); await page.locator('input[name="purchase_price"]').first().fill('100').catch(() => {});
  await Promise.all([page.click('button[type=submit]'), page.waitForURL(/\/products/, { timeout: 10000 })]);
  await page.goto(BASE + '/clients/create'); await page.fill('input[name="name"]', 'Клиент Мини'); await page.locator('input[name="phone"]').fill('0900000802');
  await Promise.all([page.click('button[type=submit]'), page.waitForURL(/\/clients/, { timeout: 10000 })]);
  const ids = await page.evaluate(async () => { const g = async (u) => { const d = await (await fetch(u, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json().catch(() => []); return (Array.isArray(d) ? d : (d.data || []))[0]?.id; }; return { c: await g('/api/clients/search?q=' + encodeURIComponent('Клиент Мини')), p: await g('/api/products/search?q=' + encodeURIComponent('Мини-товар')) }; });
  await page.goto(BASE + '/invoices/create'); const tok = await page.evaluate(() => (document.documentElement.innerHTML.match(/csrfToken\s*=\s*"([a-f0-9]{32,80})"/) || [])[1]);
  const sale = await page.evaluate(async ({ ids, tok }) => { const r = await fetch('/api/invoices', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': tok, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ client_id: Number(ids.c), items: [{ product_id: Number(ids.p), quantity: 4, unit_price: 250, discount: 0 }], discount: 0, paid_amount: 400, payment_method: 'cash', status: 'partial', invoice_date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dushanbe' }).format(new Date()), idempotency_key: 'p12-' + Date.now() }) }); return { s: r.status, b: await r.json().catch(() => ({})) }; }, { ids, tok });
  rec('sale created inside the Mini App session (4×250, paid 400 → debt 600)', sale.s === 201 && Number(sale.b.id) > 0, `${sale.s} id=${sale.b.id}`);
  await page.goto(BASE + '/debts'); const debtTxt = (await page.locator('body').innerText()).replace(/\s+/g, ' ');
  rec('debt view shows 600.00 for the client', /Клиент Мини/.test(debtTxt) && /600[.,]00/.test(debtTxt), debtTxt.match(/Клиент Мини.{0,40}/)?.[0]);
  await page.goto(BASE + '/debts'); const pay = await page.evaluate(async ({ ids, tok }) => { const r = await fetch('/api/debts/apply', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': tok, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ client_id: Number(ids.c), amount: 200, method: 'cash', idempotency_key: 'p12pay-' + Date.now() }) }); return { s: r.status }; }, { ids, tok });
  await page.goto(BASE + '/debts'); const after = (await page.locator('body').innerText()).replace(/\s+/g, ' ');
  rec('payment 200 accepted; debt drops to 400.00', pay.s < 300 && /400[.,]00/.test(after), `${pay.s} ${after.match(/Клиент Мини.{0,30}/)?.[0]}`);
  const ov = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); rec('phone viewport: no horizontal overflow on /debts; bottom «+» footer present', ov <= 1 && (await page.locator('.bn-fab').count()) === 1, `overflow=${ov}`);
  rec('no uncaught JS errors in the Mini App flow', errs.length === 0, errs.join('|'));

  // ---- iframe policy: simulate an embedding page on a foreign origin (8000) and same-origin ----
  const hostSrv = http.createServer((req, res) => { res.setHeader('Content-Type', 'text/html'); res.end(`<iframe id="f" src="${BASE}${req.url.slice(1) ? '/' + req.url.slice(1) : '/mini-app'}" width="400" height="600"></iframe>`); }).listen(8099);
  const fp = await (await browser.newContext()).newPage(); const blocked = {};
  for (const target of ['mini-app', 'admin']) { await fp.goto('http://localhost:8099/' + target); await fp.waitForTimeout(1200); const f = fp.frames().find((x) => x !== fp.mainFrame()); blocked[target] = f ? (/refused to connect|не позволяет установить соединение|blocked/i.test(await f.evaluate(() => document.body.innerText).catch(() => '')) ? 'blocked' : 'LOADED') : 'no-frame'; }

  rec('foreign origin (localhost:8099, not Telegram) cannot embed /mini-app or /admin (Chrome shows its blocked-frame error page; Telegram origins are allowed only by the header test above)', blocked['mini-app'] === 'blocked' && blocked['admin'] === 'blocked', JSON.stringify(blocked));
  hostSrv.close(); await browser.close();
  fs.mkdirSync(path.join(__dirname, 'reports'), { recursive: true }); fs.writeFileSync(path.join(__dirname, 'reports', 'phase12_miniapp_verify.json'), JSON.stringify({ at: new Date().toISOString(), total: n, failed, results }, null, 2));
  console.log(`TOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e.message); process.exit(3); });
