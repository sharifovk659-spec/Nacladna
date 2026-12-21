#!/usr/bin/env node
/** PHASE 15 — HTTP/browser security checks against the scratch server on 8001. Scratch only. */
const { chromium } = require('playwright-core');
const { execFileSync } = require('child_process');
const fs = require('fs'); const path = require('path');
const BASE = 'http://localhost:8001';
const root = path.join(__dirname, '..', '..');
let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined ? ' :: ' + String(d).slice(0, 300) : ''}`); };
const clearLimits = () => { const d = path.join(root, 'storage', 'cache', 'ratelimit'); if (fs.existsSync(d)) for (const f of fs.readdirSync(d)) fs.unlinkSync(path.join(d, f)); };

(async () => {
  clearLimits();
  const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const p = await ctx.newPage(); const csp = []; let dialogs = 0;
  p.on('console', (m) => { if (/Content Security Policy/i.test(m.text())) csp.push(m.text()); });
  p.on('dialog', (d) => { dialogs++; d.accept(); });

  // headers
  const h = (await p.request.get(BASE + '/pricing')).headers();
  rec('security headers on public pages', /object-src 'none'/.test(h['content-security-policy']) && h['x-content-type-options'] === 'nosniff' && !!h['permissions-policy'] && !h['x-powered-by'] && !h['strict-transport-security'], h['x-powered-by'] || '');
  const a = (await p.request.get(BASE + '/admin')).headers();
  rec('admin is SAMEORIGIN only, separate Lax cookie', /frame-ancestors 'self'$/.test(a['content-security-policy']) && a['x-frame-options'] === 'SAMEORIGIN' && /_admin=.*SameSite=Lax/i.test(a['set-cookie'] || ''));
  const s = (await p.request.get(BASE + '/pricing', { headers: { 'X-Forwarded-Proto': 'https', Cookie: '' } })).headers();
  rec('HSTS is sent over HTTPS', /max-age=\d+/.test(s['strict-transport-security'] || ''));
  for (const f of ['/.env', '/composer.json', '/storage/.mfa_key', '/backups/auto/', '/../.env', '/config/app.php', '/database/migrations/001.sql']) {
    const r = await p.request.get(BASE + f, { maxRedirects: 0 }); const b = await r.text();
    if (r.status() === 200 && /DB_PASSWORD|"require"|<\?php|CREATE TABLE/.test(b)) rec('file not served: ' + f, false, r.status());
  }
  rec('no secrets or sources served from the web root', true);

  // tenant owner
  const tg = 600000000 + Math.floor(Math.random() * 90000000); const company = 'Амният ' + (Date.now() % 1000000);
  await p.goto(BASE + '/dashboard'); await p.request.post(BASE + '/auth/mock-login', { form: { tg_id: String(tg) } });
  const before = (await ctx.cookies()).find((c) => c.name.startsWith('savfin') && !c.name.endsWith('_admin'));
  await p.goto(BASE + '/onboarding');
  await p.fill('input[name="name"]', company); await p.fill('input[name="owner_name"]', 'Соҳиб'); await p.fill('input[name="phone"]', '09' + String(tg).slice(-8));
  await Promise.all([p.waitForURL(/success|dashboard/), p.click('#onboardingSubmit')]);
  rec('session cookie is HttpOnly', !!before && before.httpOnly);
  const chosen = 'attackerchosenid0123456789';
  const fixed = await browser.newContext(); await fixed.addCookies([{ name: before.name, value: chosen, url: BASE }]);
  await fixed.request.post(BASE + '/auth/mock-login', { form: { tg_id: String(tg) } });
  const rotated = (await fixed.cookies()).find((c) => c.name === before.name)?.value;
  const attacker = await browser.newContext(); await attacker.addCookies([{ name: before.name, value: chosen, url: BASE }]);
  const hijack = await attacker.request.get(BASE + '/dashboard', { maxRedirects: 0 });
  rec('session fixation: login rotates the id and the planted id stays anonymous', !!rotated && rotated !== chosen && hijack.status() === 302, `${hijack.status()}`);

  // CSRF: every state-changing route, logged in, without a token
  const routes = fs.readFileSync(path.join(root, 'routes', 'web.php'), 'utf8');
  const state = [...routes.matchAll(/\$router->(post|put|delete)\('([^']+)'/g)].map((m) => [m[1], m[2].replace(/\{[^}]+\}/g, '1')])
    .filter(([, u]) => !/^\/(bot|auth|api\/auth)|logout/.test(u));
  const accepted = [];
  for (const [verb, u] of state) {
    clearLimits();
    const r = await p.request.fetch(BASE + u, { method: verb.toUpperCase(), form: { name: 'x' }, maxRedirects: 0, headers: { Origin: 'https://evil.example' } });
    const loc = r.headers()['location'] || ''; const body = r.status() === 200 ? await r.text() : '';
    const ok = [401, 403, 404, 405, 419, 429].includes(r.status()) || (r.status() === 302 && /\/(admin|mini-app|login|subscription|dashboard)(\?|$)/.test(loc)) || /CSRF|csrf|Сессия формы|устарел/.test(body);
    if (!ok) accepted.push(`${verb} ${u} → ${r.status()} ${loc}`);
  }
  rec(`CSRF: ${state.length} forged requests all refused`, accepted.length === 0, accepted.join('; '));

  // tenant isolation: GET another company's records by id
  const foreign = JSON.parse(execFileSync('php', [path.join(__dirname, '_seed_foreign.php'), company], { cwd: root }).toString());
  const map = {
    clients: ['/clients/{id}', '/clients/{id}/edit', '/debts/{id}', '/api/clients/{id}/advances', '/api/reports/reconciliation/{id}', '/reports/reconciliation/{id}/pdf'],
    products: ['/products/{id}/edit', '/stock/products/{id}/movements', '/api/stock/products/{id}/balances'],
    categories: ['/categories/{id}/edit'], warehouses: ['/warehouses/{id}/edit'], suppliers: ['/suppliers/{id}', '/suppliers/{id}/edit'],
    purchases: ['/purchases/{id}', '/purchases/{id}/pdf'], inventory_sessions: ['/inventory/{id}', '/inventory/{id}/confirm'],
    invoices: ['/invoices/{id}', '/invoices/{id}/edit', '/invoices/{id}/pdf', '/invoices/{id}/pdf/download', '/invoices/{id}/print', '/api/invoices/{id}', '/api/invoices/{id}/share', '/api/invoices/{id}/returns'],
    expenses: ['/expenses/{id}'],
    sales_agents: ['/agents/{id}', '/agents/{id}/edit', '/agents/{id}/clients', '/agents/{id}/routes', '/agents/{id}/stock', '/agents/{id}/cash', '/agents/{id}/commission', '/agents/{id}/report'],
    agent_visits: ['/agent/visits/{id}'], agent_orders: ['/agent/orders/{id}', '/agent/orders/{id}/return'],
    returns: ['/api/returns/{id}', '/returns/{id}/pdf'], support_tickets: ['/support/{id}'],
  };
  const leaks = []; let probed = 0; const skipped = [];
  for (const [table, urls] of Object.entries(map)) {
    const row = foreign[table];
    if (!row) { skipped.push(table); continue; }
    const secrets = [row.name, row.invoice_number, row.purchase_number, row.return_number, row.subject, row.description].filter((v) => typeof v === 'string' && v.length > 5);
    for (const u of urls) {
      const url = u.replace('{id}', row.id); probed++;
      const r = await p.request.get(BASE + url, { maxRedirects: 0 });
      const type = r.headers()['content-type'] || ''; const body = r.status() === 200 ? await r.text() : '';
      const empty = /json/.test(type) && /^\s*(\[\]|\{[^{}]*(\[\])?[^{}]*\})\s*$/.test(body) && !secrets.some((v) => body.includes(v));
      if (r.status() === 200 && !empty) leaks.push(`${url} → 200 ${body.slice(0, 80).replace(/\s+/g, ' ')}`);
    }
  }
  rec(`tenant isolation: ${probed} cross-company reads refused`, probed > 25 && leaks.length === 0, leaks.join(' | ') || ('no foreign data for: ' + skipped.join(',')));

  // stored XSS payloads rendered by real Chrome
  const evil = '</script><img src=x onerror=alert(1)>"\'';
  await p.goto(BASE + '/clients/create'); await p.fill('input[name="name"]', evil);
  await Promise.all([p.waitForResponse((r) => r.request().method() === 'POST'), p.locator('main form button[type=submit], form[action="/clients"] button[type=submit]').first().click()]);
  await p.waitForLoadState('load');
  await p.goto(BASE + '/products/create'); await p.fill('input[name="name"]', evil); await p.fill('input[name="sale_price"]', '10');
  await Promise.all([p.waitForResponse((r) => r.request().method() === 'POST'), p.locator('form[action="/products"] button[type=submit]').first().click()]);
  await p.waitForLoadState('load');
  for (const u of ['/clients', '/products', '/debts', '/reports']) await p.goto(BASE + u);
  await p.goto(BASE + '/invoices/create'); await p.waitForTimeout(400);
  for (const sel of ['#clientSearch', '#productSearch']) {
    if (await p.locator(sel).isVisible()) { await p.fill(sel, 'onerror'); await p.waitForTimeout(900); }
  }
  const injected = await p.locator('img[src="x"]').count();
  rec('stored XSS payload stays text (lists, search results)', dialogs === 0 && injected === 0, `dialogs=${dialogs} img=${injected}`);
  rec('CSP does not block any app resource', csp.length === 0, csp.slice(0, 3).join(' | '));

  // rate limit on the public lead form
  clearLimits();
  const lead = await browser.newContext(); const l = await lead.newPage(); await l.goto(BASE + '/register');
  const token = await l.locator('input[name="_csrf_token"]').first().inputValue();
  const action = await l.locator('form:has(input[name="_csrf_token"])').first().getAttribute('action');
  let limited = false;
  for (let i = 0; i < 8 && !limited; i++) { const r = await lead.request.post(new URL(action || '/register', BASE).href, { form: { _csrf_token: token, name: 'x' } }); limited = r.status() === 429 || /Слишком много/.test(await r.text()); }
  rec('public lead form is rate limited', limited);
  clearLimits();

  await browser.close();
  console.log(`\n${n - failed}/${n} PASS`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
