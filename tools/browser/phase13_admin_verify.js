#!/usr/bin/env node
/** PHASE 13 + session hotfix. Scratch only. Needs: scratch-router on 8001, a second one with SESSION_SECURE=true on 8002, _https_proxy.js 8443→8002. */
const { chromium } = require('playwright-core');
const { execFileSync } = require('child_process');
const crypto = require('crypto'); const fs = require('fs'); const path = require('path'); const http = require('http');
const { signIn } = require('./_admin_login');
const BASE = 'http://localhost:8001', TLS = 'https://localhost:8443', TOKEN = '999999:E2E_SYNTHETIC_BOT_TOKEN';
const results = []; let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; results.push({ n, name, ok, d: String(d ?? '').slice(0, 200) }); console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined ? ' :: ' + String(d).slice(0, 120) : ''}`); };
const root = path.join(__dirname, '..', '..');
const seed = (...a) => execFileSync('php', [path.join(__dirname, '_seed_billing.php'), ...a], { cwd: root }).toString().trim();
const shots = path.join(__dirname, 'screenshots'); fs.mkdirSync(shots, { recursive: true });
const sign = (user) => { const p = { auth_date: String(Math.floor(Date.now() / 1000)), query_id: crypto.randomBytes(8).toString('hex'), user: JSON.stringify(user) }; const s = crypto.createHmac('sha256', 'WebAppData').update(TOKEN).digest(); const hash = crypto.createHmac('sha256', s).update(Object.keys(p).sort().map((k) => `${k}=${p[k]}`).join('\n')).digest('hex'); return new URLSearchParams({ ...p, hash }).toString(); };
const uid = () => 600000000 + Math.floor(Math.random() * 90000000);
const money = (t) => Number(String(t).replace(/[^\d.,-]/g, '').replace(/[.,]$/, '').replace(',', '.'));

async function mkTenant(browser, name, errs) {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } }); const p = await ctx.newPage(); p.on('pageerror', (e) => errs.push(e.message));
  const tg = uid(); await p.goto(BASE + '/dashboard'); await p.request.post(BASE + '/auth/mock-login', { form: { tg_id: String(tg) } }); await p.goto(BASE + '/dashboard');
  await p.fill('input[name="name"]', name); await p.fill('input[name="owner_name"]', 'Owner ' + name); await p.fill('input[name="phone"]', '09' + String(tg).slice(-8));
  await Promise.all([p.click('#onboardingSubmit'), p.waitForURL(/\/onboarding\/success|\/dashboard/)]);
  return p;
}
async function adminLogin(browser, user, pass, errs, width = 1366) {
  const p = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage(); p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error' && !/favicon|403|Failed to load resource/.test(m.text())) errs.push(m.text()); });
  await signIn(p, BASE, user, pass); return p;
}
const addClient = async (p, name) => { await p.goto(BASE + '/clients/create'); if (!/clients\/create/.test(p.url())) return false; await p.fill('input[name="name"]', name); await p.locator('input[name="phone"]').fill('09' + String(uid()).slice(-8)); await Promise.all([p.waitForLoadState('load'), p.click('button[type=submit]')]); await p.waitForTimeout(400); return true; };
const submit = async (p, locator) => { await Promise.all([p.waitForResponse((r) => r.request().method() === 'POST'), locator.click()]); await p.waitForLoadState('load'); await p.waitForTimeout(250); };

(async () => {
  seed('reset');
  const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', args: ['--ignore-certificate-errors', '--disable-features=PrivateNetworkAccessChecks,LocalNetworkAccessChecks,BlockInsecurePrivateNetworkRequests'] });
  const errs = []; const stamp = Date.now() % 1000000;

  // ===== HOTFIX: HTTPS session inside a real cross-site Telegram-origin iframe =====
  const tctx = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 420, height: 800 } });
  const initData = sign({ id: uid(), first_name: 'Frame' });
  await tctx.addInitScript((d) => { window.Telegram = { WebApp: { initData: d, initDataUnsafe: {}, ready() {}, expand() {}, themeParams: {}, safeAreaInset: {}, disableVerticalSwipes() {}, setHeaderColor() {}, setBackgroundColor() {} } }; }, initData);
  await tctx.route(/telegram\.org\/js\/telegram-web-app\.js/, (r) => r.fulfill({ contentType: 'application/javascript', body: '' }));
  await tctx.route('https://web.telegram.org/savfin-test', (r) => r.fulfill({ contentType: 'text/html', body: `<iframe src="${TLS}/mini-app" width="400" height="700"></iframe>` }));
  const tp = await tctx.newPage(); let setCookie = '';
  tp.on('response', async (r) => { if (/api\/auth\/telegram/.test(r.url())) setCookie = (await r.allHeaders())['set-cookie'] || ''; });
  await tp.goto('https://web.telegram.org/savfin-test');
  let frame = null; for (let i = 0; i < 40; i++) { frame = tp.frames().find((f) => /localhost:8443\/(onboarding|dashboard)/.test(f.url())); if (frame) break; await tp.waitForTimeout(250); }
  rec('cross-site iframe (origin web.telegram.org): Mini App logs in and the session SURVIVES navigation to the next page', !!frame, tp.frames().map((f) => f.url()).join(' '));
  rec('CRM session cookie over HTTPS: Secure; HttpOnly; SameSite=None (with SESSION_SAME_SITE=Lax set, as in production)', /^[a-z0-9_]+=/.test(setCookie) && !/_admin=/.test(setCookie) && /secure/i.test(setCookie) && /httponly/i.test(setCookie) && /samesite=none/i.test(setCookie), setCookie.replace(/=[^;]+/, '=<v>'));
  const hdr = async (u) => { const r = await tctx.request.get(TLS + u, { maxRedirects: 0 }); return r.headers(); };
  const fresh = await (await browser.newContext({ ignoreHTTPSErrors: true })).request.get(TLS + '/admin');
  const ac = fresh.headers()['set-cookie'] || '';
  rec('admin cookie is separate and stays strict: *_admin; Secure; HttpOnly; SameSite=Lax; XFO SAMEORIGIN', /_admin=/.test(ac) && /samesite=lax/i.test(ac) && /secure/i.test(ac) && /httponly/i.test(ac) && fresh.headers()['x-frame-options'] === 'SAMEORIGIN', ac.replace(/=[^;]+/, '=<v>'));
  const h = await hdr('/mini-app');
  rec('CSP frame-ancestors limited to Telegram origins', /frame-ancestors https:\/\/web\.telegram\.org https:\/\/\*\.telegram\.org 'self'/.test(h['content-security-policy'] || '') && !h['x-frame-options'], h['content-security-policy']);
  if (frame) {
    const forged = await frame.evaluate(async () => [(await fetch('/onboarding', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'name=x' })).status, (await fetch('/auth/logout', { method: 'POST' })).status]);
    rec('with a SameSite=None cookie, POST without CSRF token is refused (create company, logout)', forged[0] === 403 && forged[1] === 403, forged.join(','));
  } else rec('CSRF check inside iframe', false, 'no frame');

  // ===== PHASE 13 =====
  const pw = 'Scratch-' + crypto.randomBytes(9).toString('hex');
  const boss = 'boss' + stamp, bill = 'bill' + stamp, supp = 'supp' + stamp;
  seed('admin', boss, 'superadmin', pw); seed('admin', bill, 'billing', pw); seed('admin', supp, 'support', pw);
  const A = 'Биллинг А ' + stamp, Bn = 'Биллинг Б ' + stamp;
  const a = await mkTenant(browser, A, errs); const b = await mkTenant(browser, Bn, errs);
  await addClient(a, 'Клиент до истечения');
  rec('trial company can write (client created)', JSON.parse(seed('company', A)).clients === 1);
  seed('expire', A);
  await a.goto(BASE + '/clients');
  rec('expired: data still readable and an expiry banner is shown', /Клиент до истечения/.test(await a.content()) && (await a.locator('[data-testid="sub-banner"]').count()) === 1);
  const blocked = await a.evaluate(async () => { const t = document.querySelector('meta[name="csrf-token"]')?.content || ''; const post = (u) => fetch(u, { method: 'POST', headers: { 'X-CSRF-Token': t, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'Content-Type': 'application/json' }, body: '{}' }).then(async (r) => r.status + ':' + ((await r.json().catch(() => ({}))).code || '')); return Promise.all(['/api/stock/adjust', '/api/purchases', '/api/inventory', '/api/invoices', '/api/advances'].map(post)); });
  rec('expired: write APIs (stock, purchases, inventory, invoices, advances) refused centrally', blocked.every((s) => s.startsWith('403')), blocked.join(' '));
  await a.goto(BASE + '/subscription');
  await a.selectOption('#period_months', '3'); await submit(a, a.locator('.sub-submit-btn'));
  let row = JSON.parse(seed('company', A));
  rec('expired company can request payment (pending, nothing activated)', row.payments === 1 && row.confirmed === 0 && /Ожидает/.test(await a.locator('[data-testid="my-payments"]').innerText()), JSON.stringify(row));
  await a.selectOption('#period_months', '3'); await submit(a, a.locator('.sub-submit-btn'));
  rec('repeat request does not create a second payment', JSON.parse(seed('company', A)).payments === 1);

  const before = JSON.parse(seed('stats'));
  const o = await adminLogin(browser, boss, pw, errs);
  await o.goto(BASE + '/admin/dashboard');
  rec('dashboard: company count and platform revenue equal the DB', money(await o.locator('[data-testid="kpi-all"]').innerText()) === before.companies && Math.abs(money((await o.locator('[data-testid="kpi-total"]').innerText()).replace(/\s|с\./g, '')) - Number(before.revenue)) < 0.005, before.revenue);
  await o.screenshot({ path: path.join(shots, 'p13-dashboard.png'), fullPage: true });
  await o.goto(BASE + '/admin/companies?q=' + encodeURIComponent(A) + '&state=expired');
  rec('companies: search + «Истекла» filter finds exactly company A', (await o.locator('[data-testid="companies"] tr').count()) === 2 && (await o.content()).includes(A));
  await o.goto(BASE + '/admin/payments?status=pending&q=' + encodeURIComponent(A));
  await o.locator('[data-testid="payments"] input[name="reference"]').first().fill('BANK-' + stamp);
  await Promise.all([o.waitForResponse((r) => r.request().method() === 'POST'), o.locator('button[data-act="confirm"]').first().dblclick()]); await o.waitForLoadState('load'); await o.waitForTimeout(800);
  row = JSON.parse(seed('company', A));
  rec('confirm (double-click) activates once: ~3 months, one confirmed payment', row.confirmed === 1 && row.sub_status === 'active' && row.days >= 88 && row.days <= 93, JSON.stringify(row));
  rec('platform revenue grew by exactly 270.00', Math.abs(Number(JSON.parse(seed('stats')).revenue) - Number(before.revenue) - 270) < 0.005);
  await addClient(a, 'Клиент после оплаты');
  row = JSON.parse(seed('company', A));
  rec('renewed company writes again; old data preserved (2 clients)', row.clients === 2, row.clients);
  const end1 = row.ends_at;
  await o.goto(BASE + '/admin/companies/' + row.id);
  await o.locator('[data-testid="pay-form"] select[name="period_months"]').selectOption('1'); await submit(o, o.locator('[data-testid="pay-form"] button'));
  row = JSON.parse(seed('company', A));
  rec('renewal mid-cycle extends from the current end (+1 month)', row.confirmed === 2 && new Date(row.ends_at) - new Date(end1) > 27 * 864e5, `${end1} → ${row.ends_at}`);
  await o.screenshot({ path: path.join(shots, 'p13-company.png'), fullPage: true });

  // suspend / restore
  await o.locator('[data-testid="suspend-form"] input[name="reason"]').fill('проверка'); await submit(o, o.locator('[data-testid="suspend-form"] button'));
  await a.goto(BASE + '/clients');
  rec('suspended: owner sees the «Доступ приостановлен» page, not onboarding', /\/suspended/.test(a.url()), a.url());
  await submit(o, o.locator('[data-testid="restore-form"] button'));
  await a.goto(BASE + '/clients');
  rec('restored: access and data are back', /Клиент до истечения/.test(await a.content()) && /Клиент после оплаты/.test(await a.content()));

  // reject
  await b.goto(BASE + '/subscription'); await b.selectOption('#period_months', '1'); await submit(b, b.locator('.sub-submit-btn'));
  await o.goto(BASE + '/admin/payments?status=pending&q=' + encodeURIComponent(Bn));
  await o.locator('input[name="reason"]').first().fill('нет поступления'); await submit(o, o.locator('button[data-act="reject"]').first());
  await b.goto(BASE + '/subscription');
  rec('rejected request shows the reason to the tenant and activates nothing', /Отклонено/.test(await b.content()) && /нет поступления/.test(await b.content()) && JSON.parse(seed('company', Bn)).confirmed === 0);

  // tariffs & settings are data
  await o.goto(BASE + '/admin/plans'); await o.locator('[data-testid="plans"] tr', { hasText: '1 месяц' }).first().locator('a').click(); await o.waitForLoadState('load');
  await o.fill('#f_price_som', '111'); await submit(o, o.locator('[data-testid="plan-form"] button[type=submit]'));
  await b.goto(BASE + '/subscription');
  rec('tariff price changed in Super Admin is what the tenant sees (111 с.)', /111 с\./.test(await b.content()));
  seed('reset');
  await o.goto(BASE + '/admin/settings'); await o.fill('#s_trial_days', '7'); await o.fill('#s_pi', 'Перевод на счёт SAVFIN (тест)'); await submit(o, o.locator('[data-testid="settings-form"] button'));
  const Cn = 'Биллинг В ' + stamp; const c = await mkTenant(browser, Cn, errs);
  const days = JSON.parse(seed('company', Cn)).days;
  await c.goto(BASE + '/subscription');
  rec('settings apply: new trial = 7 days, payment instructions visible to the tenant', days >= 6 && days <= 7 && /Перевод на счёт SAVFIN/.test(await c.content()), days);
  seed('reset');

  // RBAC + audit
  const s = await adminLogin(browser, supp, pw, errs);
  const tok = async (p) => { await p.goto(BASE + '/admin/settings'); return p.locator('input[name="_csrf_token"]').first().getAttribute('value'); };
  const st = await tok(s); const cid = JSON.parse(seed('company', Bn)).id;
  const code = async (p, t, u, form) => (await p.request.post(BASE + u, { form: { _csrf_token: t, ...form }, maxRedirects: 0 })).status();
  const sres = [await code(s, st, `/admin/companies/${cid}/suspend`, { reason: 'xxx' }), await code(s, st, `/admin/companies/${cid}/payments`, { period_months: '1' }), await code(s, st, '/admin/settings', { trial_days: '1' }), (await s.request.get(BASE + '/admin/revenue', { maxRedirects: 0 })).status()];
  rec('support role is read-only (suspend, payment, settings, revenue → 403)', sres.every((x) => x === 403), sres.join(','));
  const bl = await adminLogin(browser, bill, pw, errs); const bt = await tok(bl);
  const bres = [await code(bl, bt, `/admin/companies/${cid}/suspend`, { reason: 'xxx' }), await code(bl, bt, '/admin/plans', { name: 'z', months: '2', price_som: '1' }), await code(bl, bt, '/admin/admins', { username: 'zz' + stamp, password: pw, role: 'superadmin' }), (await bl.request.get(BASE + '/admin/revenue', { maxRedirects: 0 })).status()];
  rec('billing role: revenue yes; suspend / tariffs / admins → 403', bres[0] === 403 && bres[1] === 403 && bres[2] === 403 && bres[3] === 200, bres.join(','));
  const nocsrf = (await o.request.post(BASE + `/admin/companies/${cid}/suspend`, { form: { reason: 'xxx' }, maxRedirects: 0 })).status();
  rec('admin POST without CSRF refused', nocsrf === 403 && JSON.parse(seed('company', Bn)).status === 'active', nocsrf);
  const t = [(await a.request.get(BASE + '/admin/dashboard', { maxRedirects: 0 })).status(), (await a.request.get(BASE + '/admin/companies/' + cid, { maxRedirects: 0 })).status()];
  rec('a tenant owner cannot open the admin console or another company', t.every((x) => x === 302), t.join(','));
  await a.goto(BASE + '/subscription');
  rec('tenant isolation: A sees only its own payments', !(await a.content()).includes(Bn) && (await a.locator('[data-testid="my-payments"] .list-item').count()) === 2);
  await o.goto(BASE + '/admin/logs?q=' + encodeURIComponent(boss));
  const log = await o.locator('[data-testid="audit"]').innerText();
  rec('audit log has confirm, payment, suspend, restore, reject, plan, settings', ['payment_confirm', 'payment_record', 'company_suspend', 'company_restore', 'payment_reject', 'plan_update', 'settings_update'].every((k) => log.includes(k)));
  await o.goto(BASE + '/admin/revenue');
  rec('revenue page equals DB and keeps tenant turnover separate', Math.abs(money((await o.locator('[data-testid="rev-total"]').innerText()).replace(/\s|с\./g, '')) - Number(JSON.parse(seed('stats')).revenue)) < 0.005 && (await o.locator('[data-testid="rev-turnover"]').count()) === 1);

  // pages, viewports, links
  const pages = ['dashboard', 'companies', 'companies/' + cid, 'users', 'subscriptions', 'plans', 'payments', 'revenue', 'promos', 'support', 'leads', 'register', 'notifications', 'logs', 'backups', 'security', 'settings'];
  for (const w of [1366, 390]) {
    await o.setViewportSize({ width: w, height: 900 }); const bad = [];
    for (const u of pages) { const r = await o.goto(BASE + '/admin/' + u); const ov = await o.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); const unl = await o.evaluate(() => [...document.querySelectorAll('input:not([type=hidden]),select,textarea')].filter((e) => !e.labels?.length && !e.getAttribute('aria-label') && !e.placeholder).length); if (r.status() !== 200 || ov > 1 || unl) bad.push(`${u}:${r.status()}/+${ov}/u${unl}`); if (w === 390 && u === 'companies') await o.screenshot({ path: path.join(shots, 'p13-companies-390.png') }); }
    rec(`${w}px: all ${pages.length} admin pages 200, no page overflow, fields labelled`, bad.length === 0, bad.join(' '));
  }
  await o.setViewportSize({ width: 1366, height: 900 }); await o.goto(BASE + '/admin/dashboard');
  const links = await o.$$eval('a[href^="/admin"]', (els) => [...new Set(els.map((e) => e.getAttribute('href')))]); const dead = [];
  for (const l of links) { const r = await o.request.get(BASE + l); if (r.status() !== 200) dead.push(l); }
  rec(`every dashboard link resolves (${links.length})`, dead.length === 0, dead.join(' '));
  rec('no JS errors', errs.length === 0, errs.slice(0, 3).join(' | '));
  await browser.close();
  fs.writeFileSync(path.join(__dirname, 'reports', 'phase13_admin_verify.json'), JSON.stringify({ at: new Date().toISOString(), total: n, failed, results }, null, 2));
  console.log(`TOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e.message.slice(0, 400)); process.exit(3); });
