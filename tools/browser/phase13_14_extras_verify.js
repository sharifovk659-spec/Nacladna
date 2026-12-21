#!/usr/bin/env node
/** PHASE 13 completion (MFA, promo, support, access grant, invite, backups, maintenance) + PHASE 14 site. Scratch only; scratch-router on 8001. */
const { chromium } = require('playwright-core');
const { execFileSync } = require('child_process');
const crypto = require('crypto'); const fs = require('fs'); const path = require('path');
const { signIn, totp, secrets } = require('./_admin_login');
const BASE = 'http://localhost:8001';
const results = []; let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; results.push({ n, name, ok, d: String(d ?? '').slice(0, 200) }); console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined ? ' :: ' + String(d).slice(0, 140) : ''}`); };
const root = path.join(__dirname, '..', '..');
const php = (file, ...a) => execFileSync('php', [file, ...a], { cwd: root }).toString().trim();
const seed = (...a) => php(path.join(__dirname, '_seed_billing.php'), ...a);
const shots = path.join(__dirname, 'screenshots', 'phase13_14'); fs.mkdirSync(shots, { recursive: true });
const uid = () => 600000000 + Math.floor(Math.random() * 90000000);
const clearLimits = () => { const d = path.join(root, 'storage', 'cache', 'ratelimit'); if (fs.existsSync(d)) for (const f of fs.readdirSync(d)) fs.unlinkSync(path.join(d, f)); };
const submit = async (p, locator) => { await Promise.all([p.waitForResponse((r) => r.request().method() === 'POST'), locator.click()]); await p.waitForLoadState('load'); await p.waitForTimeout(250); };
const overflow = (p) => p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

(async () => {
  clearLimits(); seed('reset');
  const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  const errs = []; const stamp = Date.now() % 1000000;
  const watch = (p) => { p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error' && !/favicon|403|404|429|Failed to load resource/.test(m.text())) errs.push(m.text()); }); p.on('dialog', (d) => d.accept()); return p; };
  const page = async (w = 1366, h = 900) => watch(await (await browser.newContext({ viewport: { width: w, height: h } })).newPage());

  const pw = 'Scratch-' + crypto.randomBytes(9).toString('hex'); const boss = 'xboss' + stamp, supp = 'xsupp' + stamp;
  seed('admin', boss, 'superadmin', pw); seed('admin', supp, 'support', pw);

  // ===== MFA =====
  const m = await page();
  await m.goto(BASE + '/admin'); await m.fill('input[name="username"]', boss); await m.fill('input[name="password"]', pw);
  await Promise.all([m.waitForURL(/\/admin\/mfa/), m.click('button[type=submit]')]);
  const r1 = await m.request.get(BASE + '/admin/dashboard', { maxRedirects: 0 });
  rec('password alone does not open the console (MFA step, dashboard redirects)', r1.status() === 302, r1.status());
  const secret = (await m.locator('[data-testid="mfa-secret"]').innerText()).trim();
  await m.fill('#code', '000000' === totp(secret, Math.floor(Date.now() / 30000)) ? '111111' : '000000'); await submit(m, m.locator('button[type=submit]'));
  rec('wrong TOTP code is refused', /mfa/.test(m.url()) && (await m.locator('[data-testid="mfa-error"]').count()) === 1);
  const step = Math.floor(Date.now() / 30000); const good = totp(secret, step); secrets.set(boss, { secret, step });
  await m.fill('#code', good); await Promise.all([m.waitForURL(/dashboard/), m.click('button[type=submit]')]);
  rec('first login enrols MFA and opens the console', /dashboard/.test(m.url()));
  const rp = await page();
  await rp.goto(BASE + '/admin'); await rp.fill('input[name="username"]', boss); await rp.fill('input[name="password"]', pw);
  await Promise.all([rp.waitForURL(/\/admin\/mfa/), rp.click('button[type=submit]')]);
  const noSecret = (await rp.locator('[data-testid="mfa-secret"]').count()) === 0;
  await rp.fill('#code', good); await submit(rp, rp.locator('button[type=submit]'));
  rec('enrolled secret is never shown again and a used code cannot be replayed', noSecret && /mfa/.test(rp.url()), rp.url());

  // ===== tenant =====
  const o = m;
  const t = await page(390, 844);
  const tg = uid(); await t.goto(BASE + '/dashboard'); await t.request.post(BASE + '/auth/mock-login', { form: { tg_id: String(tg) } });
  // SA05 invite
  const company = 'Даъват ' + stamp;
  await o.goto(BASE + '/admin/register'); await o.fill('#ic', company); await o.fill('#io', '+992900000000'); await submit(o, o.locator('[data-testid="invite-form"] button'));
  const link = await o.locator('[data-testid="invite-link"] input').inputValue();
  const token = link.split('/welcome/')[1];
  await t.goto(BASE + '/welcome/' + token); await t.goto(BASE + '/onboarding');
  const prefilled = await t.inputValue('input[name="name"]');
  await t.fill('input[name="owner_name"]', 'Соҳиб'); await t.fill('input[name="phone"]', '09' + String(tg).slice(-8));
  await Promise.all([t.waitForURL(/success|dashboard/), t.click('#onboardingSubmit')]);
  const reuse = await (await page()).request.get(BASE + '/welcome/' + token, { maxRedirects: 0 });
  rec('SA05: one-time invite prefills the company, creates it with trial, and cannot be reused', prefilled === company && JSON.parse(seed('company', company)).sub_status === 'trial' && reuse.status() === 404, `${prefilled} / reuse ${reuse.status()}`);

  // SA16 promo
  const code = 'START' + stamp; const tomorrow = new Date(Date.now() + 3 * 864e5).toISOString().slice(0, 10);
  await o.goto(BASE + '/admin/promos'); await o.fill('#p_code', code); await o.fill('#p_pct', '10'); await o.fill('#p_max', '1'); await o.fill('#p_until', tomorrow); await submit(o, o.locator('[data-testid="promo-form"] button'));
  await t.goto(BASE + '/subscription'); await t.selectOption('#period_months', '1'); await t.fill('#promo_code', 'NOSUCH'); await submit(t, t.locator('.sub-submit-btn'));
  const badMsg = /Промокод не действует/.test(await t.content()); const badRows = JSON.parse(seed('company', company)).payments; const bad = badMsg && badRows === 0; if (!bad) console.log('DEBUG promo', badMsg, badRows, (await t.locator('.alert').allInnerTexts()).join('|'));
  await t.selectOption('#period_months', '1'); await t.fill('#promo_code', code.toLowerCase()); await submit(t, t.locator('.sub-submit-btn'));
  const mine = await t.locator('[data-testid="my-payments"]').innerText();
  rec('SA16: invalid code refused with no request; 10% code turns 100 с. into 90 с.', bad && /90 с\./.test(mine), mine.slice(0, 80));
  await o.goto(BASE + '/admin/promos');
  rec('SA16: usage counted 1 / 1', /1 \/ 1/.test(await o.locator('[data-testid="promos"] tr', { hasText: code }).innerText()));

  // BL14 rejected banner + BL15 enterprise
  await o.goto(BASE + '/admin/payments?status=pending&q=' + encodeURIComponent(company)); await o.locator('input[name="reason"]').first().fill('нет поступления'); await submit(o, o.locator('button[data-act="reject"]').first());
  await t.goto(BASE + '/subscription');
  rec('BL14: rejected payment shows «не платите повторно»', (await t.locator('[data-testid="pay-rejected"]').count()) === 1);
  await t.locator('[data-testid="enterprise"] summary').click(); await t.fill('#e_staff', '50'); await t.fill('#e_wh', '12'); await t.fill('#e_contact', 'owner@example.test'); await submit(t, t.locator('[data-testid="enterprise"] button'));
  await o.goto(BASE + '/admin/leads');
  rec('BL15: Enterprise request reaches Super Admin leads', (await o.locator('[data-testid="leads"] tr', { hasText: company }).filter({ hasText: 'Enterprise' }).count()) === 1);

  // SA17/18/24 support + access grant
  await t.goto(BASE + '/support'); await t.fill('#s_subject', 'Не открывается Mini App <b>' + stamp); await t.fill('#s_body', 'Ошибка входа <script>window.__x=1</script>');
  await Promise.all([t.waitForURL(/\/support\/\d+/), t.click('[data-testid="ticket-form"] button')]);
  const tid = t.url().split('/').pop();
  rec('ticket created; markup is shown as text, never executed', (await t.evaluate(() => window.__x)) === undefined && /<script>/.test(await t.locator('[data-testid="msg"]').first().innerText()));
  const sp = await page(); await signIn(sp, BASE, supp, pw);
  await sp.goto(BASE + '/admin/support/' + tid);
  rec('support role: no diagnostics before the owner approves', (await sp.locator('[data-testid="diagnostics"]').count()) === 0);
  await sp.fill('[data-testid="admin-reply"] textarea', 'Проверьте повторный вход'); await submit(sp, sp.locator('[data-testid="admin-reply"] button[type=submit]'));
  await t.goto(BASE + '/support/' + tid);
  rec('admin reply reaches the tenant', /Проверьте повторный вход/.test(await t.content()) && /Отвечено/.test(await t.content()));
  await sp.fill('[data-testid="access-form"] input[name="reason"]', 'Диагностика входа'); await submit(sp, sp.locator('[data-testid="access-form"] button'));
  await t.goto(BASE + '/support');
  await t.screenshot({ path: path.join(shots, 'support-390.png'), fullPage: true });
  rec('owner sees the access request with its reason', /Диагностика входа/.test(await t.locator('[data-testid="access-request"]').innerText()) && (await overflow(t)) <= 1);
  await submit(t, t.locator('button[data-act="approve"]'));
  await sp.goto(BASE + '/admin/support/' + tid);
  const diag = await sp.locator('[data-testid="diagnostics"]').innerText().catch(() => '');
  rec('approved grant opens metadata only (no amounts, no documents)', /owner/i.test(diag) && !/с\.|TJS|NK-/.test(diag), diag.slice(0, 80));
  await submit(t, t.locator('button[data-act="revoke"]'));
  await sp.goto(BASE + '/admin/support/' + tid);
  rec('revoke closes the panel at once', (await sp.locator('[data-testid="diagnostics"]').count()) === 0);
  const other = await page(); await other.goto(BASE + '/dashboard'); await other.request.post(BASE + '/auth/mock-login', { form: { tg_id: String(uid()) } });
  await other.goto(BASE + '/onboarding'); await other.fill('input[name="name"]', 'Бегона ' + stamp); await other.fill('input[name="owner_name"]', 'X'); await other.fill('input[name="phone"]', '09' + String(uid()).slice(-8));
  await Promise.all([other.waitForURL(/success|dashboard/), other.click('#onboardingSubmit')]);
  const iso = await other.request.get(BASE + '/support/' + tid, { maxRedirects: 0 });
  rec('tenant isolation: another company gets 404 on the ticket', iso.status() === 404, iso.status());

  // SA20 logs, SA21/22 pages, maintenance
  await o.goto(BASE + '/admin/logs'); const logText = await o.locator('[data-testid="errors"]').innerText();
  rec('SA20: error log view has no bot token / password', !/999999:E2E|\$2y\$/.test(logText));
  await o.goto(BASE + '/admin/backups');
  rec('SA21/23: backups page lists verified copies and the last restore drill', /совпадает/.test(await o.locator('[data-testid="backups"]').innerText()) && /Успешно/.test(await o.locator('[data-testid="drill"]').innerText()));
  await o.screenshot({ path: path.join(shots, 'admin-backups.png'), fullPage: true });
  await o.goto(BASE + '/admin/security'); await o.screenshot({ path: path.join(shots, 'admin-security.png'), fullPage: true });
  rec('SA22: security page shows MFA list and grant counter', (await o.locator('[data-testid="mfa"]').innerText()).includes(boss) && (await o.locator('[data-testid="open-grants"]').innerText()) === '0');
  await o.goto(BASE + '/admin/settings');
  try {
    await submit(o, o.locator('[data-testid="maintenance-form"] button'));
    const [site, adm] = [(await t.request.get(BASE + '/clients', { maxRedirects: 0 })).status(), (await o.request.get(BASE + '/admin/dashboard', { maxRedirects: 0 })).status()];
    rec('maintenance mode: CRM 503, admin console stays usable', site === 503 && adm === 200, `${site}/${adm}`);
  } finally {
    await o.goto(BASE + '/admin/settings');
    if (/включён/.test(await o.locator('[data-testid="maintenance-state"]').innerText())) await submit(o, o.locator('[data-testid="maintenance-form"] button'));
  }
  rec('maintenance switched off again', (await t.request.get(BASE + '/clients', { maxRedirects: 0 })).status() === 200);

  // ===== PHASE 14 =====
  clearLimits();
  const sitePages = ['/site', '/features', '/solutions', '/pricing', '/demo', '/register', '/login', '/recover', '/contacts', '/faq', '/connect-telegram', '/privacy', '/terms'];
  for (const [w, h] of [[1440, 1000], [390, 844], [320, 700]]) {
    const s = await page(w, h); const bad = [];
    for (const lang of ['ru', 'tj']) for (const u of sitePages) {
      const r = await s.goto(BASE + u + '?lang=' + lang);
      const info = await s.evaluate(() => ({ h1: document.querySelectorAll('h1').length, desc: !!document.querySelector('meta[name=description]')?.content, canon: !!document.querySelector('link[rel=canonical]'), unl: [...document.querySelectorAll('input:not([type=hidden]),textarea')].filter((e) => !e.labels?.length && !e.getAttribute('aria-label')).length, lang: document.documentElement.lang }));
      const ov = await overflow(s);
      if (r.status() !== 200 || ov > 1 || info.h1 !== 1 || !info.desc || !info.canon || info.unl || info.lang !== (lang === 'tj' ? 'tg' : 'ru')) bad.push(`${u}${lang}:${r.status()}/+${ov}/${JSON.stringify(info)}`);
      if (lang === 'ru' && w !== 320 && ['/site', '/pricing', '/register', '/login'].includes(u)) await s.screenshot({ path: path.join(shots, `site-${u.slice(1)}-${w}.png`), fullPage: true });
      if (lang === 'tj' && w === 390 && u === '/site') await s.screenshot({ path: path.join(shots, 'site-tj-390.png'), fullPage: true });
    }
    rec(`${w}px: ${sitePages.length} pages × ru/tj — 200, one h1, SEO tags, labelled fields, no overflow`, bad.length === 0, bad.join(' '));
  }
  const v = await page(390, 844);
  await v.goto(BASE + '/site?lang=ru'); await v.locator('.menu-btn').click(); await v.locator('.links a[href="/pricing"]').click(); await v.waitForURL(/pricing/);
  const dbPrice = await v.locator('[data-testid="price-12"]').innerText();
  rec('mobile menu works; prices come from the DB tariffs', /900/.test(dbPrice), dbPrice);
  const links = await v.$$eval('a[href^="/"]', (els) => [...new Set(els.map((e) => e.getAttribute('href')))]); const dead = [];
  for (const l of links) { const r = await v.request.get(BASE + l); if (r.status() >= 400) dead.push(l + ':' + r.status()); }
  rec('no dead internal links on the site', dead.length === 0, dead.join(' '));

  const name = 'Пилот ' + stamp;
  await v.goto(BASE + '/register'); await v.fill('#f_name', name); await v.fill('#f_company', '<img src=x onerror=window.__y=1>'); await v.fill('#f_contact', 'abc'); await v.check('input[name=consent]');
  await submit(v, v.locator('[data-testid="lead-form"] button'));
  rec('invalid contact is refused with a message and typed values kept', (await v.locator('[data-testid="form-error"]').count()) === 1 && (await v.inputValue('#f_name')) === name);
  await v.fill('#f_contact', '+992 900 11 22 33'); await v.check('input[name=consent]');
  await Promise.all([v.waitForURL(/sent=1/), v.locator('[data-testid="lead-form"] button').dblclick()]);
  await o.goto(BASE + '/admin/leads');
  const rows = o.locator('[data-testid="leads"] tr', { hasText: name });
  rec('pilot signup lands exactly one lead in the CRM (double click)', (await rows.count()) === 1, await rows.count());
  rec('lead text is escaped in the admin table', (await o.evaluate(() => window.__y)) === undefined);
  await rows.locator('select[name=status]').selectOption('contacted'); await rows.locator('input[name=note]').fill('позвонили'); await submit(o, rows.locator('button[data-act=save]'));
  rec('lead can be processed', (await o.locator('[data-testid="leads"] tr', { hasText: name }).locator('select[name=status]').inputValue()) === 'contacted');
  await submit(o, o.locator('[data-testid="leads"] tr', { hasText: name }).locator('button[data-act=delete]'));
  rec('lead PII can be erased', (await o.locator('[data-testid="leads"] tr', { hasText: name }).count()) === 0);
  const sp2 = await sp.request.post(BASE + '/admin/leads/1/delete', { form: { _csrf_token: 'x' }, maxRedirects: 0 });
  rec('support role cannot delete leads', sp2.status() === 403, sp2.status());

  const nocsrf = await v.request.post(BASE + '/contacts', { form: { name: 'bot', contact: '+992900000001', consent: '1' }, maxRedirects: 0 });
  await v.goto(BASE + '/contacts'); const csrf = await v.locator('input[name="_csrf_token"]').getAttribute('value');
  const honey = await v.request.post(BASE + '/contacts', { form: { _csrf_token: csrf, name: 'HoneyBot' + stamp, contact: '+992900000002', consent: '1', website: 'http://spam' }, maxRedirects: 0 });
  const noConsent = await v.request.post(BASE + '/contacts', { form: { _csrf_token: csrf, name: 'NoConsent' + stamp, contact: '+992900000003' } });
  await o.goto(BASE + '/admin/leads'); const all = await o.locator('[data-testid="leads"]').innerText();
  rec('CSRF-less post refused; honeypot and no-consent posts store nothing', nocsrf.status() === 403 && honey.status() === 302 && /sent=1/.test(honey.headers().location) && !all.includes('HoneyBot' + stamp) && !all.includes('NoConsent' + stamp) && noConsent.status() === 200);
  clearLimits(); let last = '';
  for (let i = 0; i < 6; i++) last = (await v.request.post(BASE + '/contacts', { form: { _csrf_token: csrf, name: 'Flood' + stamp, contact: '+99290000100' + i, consent: '1' }, maxRedirects: 0 })).headers().location;
  rec('lead form is rate limited (6th request in 10 min refused)', last === '/contacts', last);
  await v.goto(BASE + '/site?lang=ru');
  rec('no analytics script and no consent banner while no analytics ID is configured', !(await v.content()).includes('googletagmanager') && (await v.locator('#consent').count()) === 0);

  rec('no JS errors', errs.length === 0, errs.slice(0, 3).join(' | '));
  await browser.close(); seed('reset'); clearLimits();
  fs.writeFileSync(path.join(__dirname, 'reports', 'phase13_14_extras_verify.json'), JSON.stringify({ at: new Date().toISOString(), total: n, failed, results }, null, 2));
  console.log(`TOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e.message.slice(0, 500)); process.exit(3); });
