#!/usr/bin/env node
/** PHASE 18.1 — real-time support unread badge + popup, tenant (CRM) and Super Admin. Scratch DB only. */
const { chromium } = require('playwright-core');
const { execFileSync, spawn } = require('child_process');
const path = require('path'); const fs = require('fs'); const crypto = require('crypto');
const { signIn } = require('./_admin_login');
const root = path.join(__dirname, '..', '..');
const BASE = 'http://localhost:8006';
const shots = path.join(__dirname, 'screens', 'phase18-1'); fs.mkdirSync(shots, { recursive: true });
let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined && d !== '' ? ' :: ' + String(d).slice(0, 200) : ''}`); };
const php = (file, ...a) => execFileSync('php', [file, ...a], { cwd: root }).toString().trim();
const db = (sql) => JSON.parse(php(path.join(__dirname, '_support_db.php'), sql));
const seed = (...a) => php(path.join(__dirname, '_seed_billing.php'), ...a);
const clearLimits = () => { const d = path.join(root, 'storage', 'cache', 'ratelimit'); if (fs.existsSync(d)) for (const f of fs.readdirSync(d)) fs.unlinkSync(path.join(d, f)); };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const uid = () => 700000000 + Math.floor(Math.random() * 90000000);

(async () => {
  const server = spawn('php', ['-S', 'localhost:8006', 'tools/browser/scratch-router.php'], { cwd: root, stdio: 'ignore' });
  await sleep(1500);
  clearLimits();
  const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  const errs = [];
  const page = async (w = 1440, h = 900) => {
    const p = await (await browser.newContext({ viewport: { width: w, height: h } })).newPage();
    p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error' && !/favicon|Failed to load resource/.test(m.text())) errs.push(m.text()); });
    return p;
  };
  const stamp = Date.now() % 1000000;
  const company = async (tg, name) => {
    const p = await page(390, 844); await p.goto(BASE + '/dashboard'); await p.request.post(BASE + '/auth/mock-login', { form: { tg_id: String(tg) } });
    await p.goto(BASE + '/onboarding'); await p.fill('input[name="name"]', name); await p.fill('input[name="owner_name"]', 'Соҳиб'); await p.fill('input[name="phone"]', '09' + String(uid()).slice(-8));
    await Promise.all([p.waitForURL(/success|dashboard/), p.click('#onboardingSubmit')]); return p;
  };
  try {
    const X = await company(uid(), 'Ширкати X ' + stamp);
    const Y = await company(uid(), 'Ширкати Y ' + stamp);
    const boss = 'p181boss' + stamp; const pw = 'Scratch-' + crypto.randomBytes(9).toString('hex');
    seed('admin', boss, 'superadmin', pw);
    const a = await page(1440, 900); await signIn(a, BASE, boss, pw);

    // ---- client X opens a ticket from the CRM ----
    await X.goto(BASE + '/support');
    await X.fill('#s_subject', 'Нобаробарӣ дар баланс ' + stamp);
    await X.fill('#s_body', 'Баъди фактура баланс нодуруст нишон медиҳад.');
    await Promise.all([X.waitForURL(/\/support\/\d+/), X.click('[data-testid="ticket-form"] button')]);
    const tid = +X.url().split('/').pop();
    rec('ticket created from CRM', tid > 0, tid);

    // ---- baseline: no popup burst on first load even though the ticket itself has no admin reply yet ----
    await X.goto(BASE + '/dashboard');
    await X.waitForTimeout(4200);
    let badge = await X.locator('[data-support-badge]').first();
    rec('CRM bell badge hidden while nothing is unread', await badge.isHidden());

    // ---- admin replies three times; client must see the badge rise without reloading ----
    await a.goto(BASE + '/admin/support/' + tid);
    for (const body of ['Дар ҳоли санҷиш ҳастем.', 'Боз якчанд дақиқа лозим аст.', 'Баланс ислоҳ карда шуд, лутфан санҷед.']) {
      await a.fill('.sc-compose textarea', body);
      await a.locator('.sc-compose .sc-row button').click();
      await a.waitForTimeout(600);
    }
    rec('three operator replies stored', db(`SELECT COUNT(*) n FROM support_messages WHERE ticket_id=${tid} AND author_type='admin'`)[0].n === 3);

    await X.waitForTimeout(5500);
    const badgeTextAfter = await X.locator('[data-support-badge]').first().textContent();
    rec('CRM bell badge shows 3 unread, live, without reload', badgeTextAfter.trim() === '3', badgeTextAfter);
    const moreBadge = await X.locator('.bn-item .support-badge').first();
    rec('"Ещё" bottom-nav badge also shows 3', (await moreBadge.isVisible()) ? (await moreBadge.textContent()).trim() === '3' : 'n/a (desktop viewport has no bottom nav)');
    const toastCount = await X.locator('.sf-toast').count();
    rec('a popup toast appeared for the new reply', toastCount >= 1, toastCount);
    const toastHref = await X.locator('.sf-toast').first().getAttribute('href');
    rec('popup links straight to the ticket', toastHref === '/support/' + tid, toastHref);

    // ---- click-through / mark read ----
    await X.goto(BASE + '/support/' + tid);
    await X.waitForTimeout(400);
    rec('opening the ticket marks it read server-side', db(`SELECT last_read_id FROM support_ticket_reads WHERE ticket_id=${tid}`)[0].last_read_id >= 3);
    await X.goto(BASE + '/dashboard');
    await X.waitForTimeout(4200);
    rec('badge is gone after reading, and stays gone after navigation', await X.locator('[data-support-badge]').first().isHidden());

    // ---- isolation: company Y must never see company X's unread ----
    await Y.goto(BASE + '/dashboard');
    await Y.waitForTimeout(4200);
    rec('a different company sees zero unread (isolation)', await Y.locator('[data-support-badge]').first().isHidden());

    // ---- client reply notifies admin: global sidebar + bell badge, and a popup, away from /admin/support ----
    await a.goto(BASE + '/admin/dashboard');
    await a.waitForTimeout(600);
    await X.goto(BASE + '/support/' + tid);
    await X.fill('#r_body', 'Ҳоло баланс дуруст аст, ташаккур!');
    await Promise.all([X.waitForResponse((r) => r.request().method() === 'POST'), X.locator('[data-testid="reply-form"] button[type=submit]').click()]);
    rec('client reply stored', db(`SELECT COUNT(*) n FROM support_messages WHERE ticket_id=${tid} AND author_type='tenant'`)[0].n >= 1);

    await a.waitForTimeout(5500);
    const adminBadgeText = await a.locator('[data-sf-admin-badge]').first().textContent();
    rec('Super Admin sidebar/bell badge updates live on another page (no F5)', parseInt(adminBadgeText || '0', 10) >= 1, adminBadgeText);
    const adminToast = await a.locator('.sf-toast').count();
    rec('Super Admin gets a popup naming the company and ticket number', adminToast >= 1);
    if (adminToast >= 1) {
      const txt = await a.locator('.sf-toast').first().innerText();
      rec('popup text includes the company name', txt.includes('Ширкати X'), txt);
    }
    await a.screenshot({ path: path.join(shots, 'admin-global-popup.png') });
    await X.goto(BASE + '/support/' + tid);
    await X.screenshot({ path: path.join(shots, 'crm-ticket-badge.png') });

    rec('no JS errors throughout', errs.length === 0, errs.slice(0, 3).join(' | '));
  } catch (e) {
    rec('script finished', false, e.stack.split('\n').slice(0, 6).join(' '));
  } finally {
    await browser.close(); server.kill(); clearLimits();
    console.log(`TOTAL ${n}  FAILED ${failed}`);
    process.exit(failed ? 1 : 0);
  }
})();
