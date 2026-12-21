#!/usr/bin/env node
/** Support bot + Super Admin support console. Scratch DB and a FAKE Telegram Bot API only: nothing reaches Telegram. */
const { chromium } = require('playwright-core');
const { execFileSync, spawn } = require('child_process');
const http = require('http'); const crypto = require('crypto'); const fs = require('fs'); const path = require('path');
const { signIn } = require('./_admin_login');
const root = path.join(__dirname, '..', '..');
const BASE = 'http://localhost:8004'; const FAKE = 9911;
const shots = path.join(__dirname, 'screens', 'support-center'); fs.mkdirSync(shots, { recursive: true });
let n = 0, failed = 0;
const rec = (name, ok, d) => { n++; if (!ok) failed++; console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${d !== undefined && d !== '' ? ' :: ' + String(d).slice(0, 260) : ''}`); };
const php = (file, ...a) => execFileSync('php', [file, ...a], { cwd: root }).toString().trim();
const db = (sql) => JSON.parse(php(path.join(__dirname, '_support_db.php'), sql));
const seed = (...a) => php(path.join(__dirname, '_seed_billing.php'), ...a);
const clearLimits = () => { const d = path.join(root, 'storage', 'cache', 'ratelimit'); if (fs.existsSync(d)) for (const f of fs.readdirSync(d)) fs.unlinkSync(path.join(d, f)); };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

// ---- fake Bot API ----
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAKAAAABgCAIAAAAVRe7OAAAA+klEQVR4nO3RAQkAIQDAQP0QlrOOwT+FCOMuwWBznT3o+l4HcJfBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQbHGRxncJzBcQaPth8EMAG1XSBYUgAAAABJRU5ErkJggg==', 'base64');
const FILES = { photo1: PNG, shot: PNG, voice1: Buffer.concat([Buffer.from('OggS'), Buffer.alloc(200)]), doc1: Buffer.from('%PDF-1.4\n% test\n'),
  video1: Buffer.concat([Buffer.from([0, 0, 0, 24]), Buffer.from('ftypmp42'), Buffer.alloc(100)]), fakepng: Buffer.from('<?php echo 1;') };
const calls = []; let failMode = 0;
const fake = http.createServer((req, res) => {
  const chunks = [];
  req.on('data', (c) => chunks.push(c));
  req.on('end', () => {
    const body = Buffer.concat(chunks).toString('utf8');
    if (req.url.startsWith('/file/bot')) { res.end(FILES[req.url.split('/').pop()] || ''); return; }
    const method = req.url.split('/').pop();
    let p = {};
    if ((req.headers['content-type'] || '').includes('multipart')) { for (const m of body.matchAll(/name="(\w+)"\r\n\r\n([\s\S]*?)\r\n--/g)) p[m[1]] = m[2]; }
    else p = Object.fromEntries(new URLSearchParams(body));
    const send = (code, o) => { res.writeHead(code, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(o)); };
    if (failMode && method.startsWith('send')) { calls.push({ method, p, failed: true }); return send(failMode, { ok: false, error_code: failMode, description: 'fake failure ' + failMode }); }
    calls.push({ method, p });
    if (method === 'getFile') return send(200, { ok: true, result: { file_path: 'files/' + p.file_id } });
    send(200, { ok: true, result: { message_id: calls.length } });
  });
});

// ---- Telegram updates posted to the webhook ----
let updateId = 1000000 + Math.floor(Math.random() * 1e8);
const hook = async (update, secret = 'e2e-support-secret') => (await fetch(BASE + '/bot/support-webhook', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Telegram-Bot-Api-Secret-Token': secret }, body: JSON.stringify(update) })).status;
const person = (id, first, username) => ({ id, first_name: first, username });
const say = async (who, fields) => { const u = { update_id: ++updateId, message: { message_id: updateId, from: who, chat: { id: who.id, type: 'private' }, ...(typeof fields === 'string' ? { text: fields } : fields) } }; await hook(u); return u; };
const press = async (who, data) => hook({ update_id: ++updateId, callback_query: { id: 'cb' + updateId, from: who, data, message: { message_id: 1, chat: { id: who.id, type: 'private' } } } });
const sends = () => calls.filter((c) => c.method.startsWith('send'));
const lastTo = (chat) => [...sends()].reverse().find((c) => String(c.p.chat_id) === String(chat));
const sinceTo = (mark, chat) => calls.slice(mark).filter((c) => c.method.startsWith('send') && String(c.p.chat_id) === String(chat));
const ticketsOf = (tg) => db(`SELECT * FROM support_tickets WHERE tg_user_id=${tg} ORDER BY id`);
const msgsOf = (t) => db(`SELECT * FROM support_messages WHERE ticket_id=${t} ORDER BY id`);
const uid = () => 700000000 + Math.floor(Math.random() * 90000000);

(async () => {
  await new Promise((r) => fake.listen(FAKE, '127.0.0.1', r));
  const server = spawn('php', ['-S', 'localhost:8004', 'tools/browser/scratch-router.php'], { cwd: root, env: { ...process.env, SUPPORT_FAKE_API: `http://127.0.0.1:${FAKE}` }, stdio: 'ignore' });
  await sleep(1500);
  clearLimits(); db('DELETE FROM support_admin_links'); db("UPDATE support_messages SET delivery='none' WHERE delivery IN ('pending','sending')");
  const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  const errs = [];
  const page = async (w = 1440, h = 900) => {
    const p = await (await browser.newContext({ viewport: { width: w, height: h } })).newPage();
    p.on('pageerror', (e) => errs.push(e.message)); p.on('console', (m) => { if (m.type() === 'error' && !/favicon|Failed to load resource/.test(m.text())) errs.push(m.text()); });
    return p;
  };
  const submit = async (p, loc) => { await Promise.all([p.waitForResponse((r) => r.request().method() === 'POST'), loc.click()]); await p.waitForLoadState('load'); await p.waitForTimeout(300); };
  const overflow = (p) => p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  const stamp = Date.now() % 1000000;
  try {
    // ===== bot =====
    const A = person(uid(), 'Алиҷон ' + stamp, 'alijon_test'), B = person(uid(), 'Борис <img src=x onerror=window.__x=1>', 'boris_test');
    rec('webhook refuses a missing or wrong secret', (await hook({ update_id: ++updateId }, '')) === 403 && (await hook({ update_id: ++updateId }, 'nope')) === 403);
    await say(A, '/start');
    let c = lastTo(A.id);
    rec('/start: greeting and two language buttons', !!c && c.p.text.startsWith('Хуш омадед ба SAVFIN Support! 👋') && /lang:tj/.test(c.p.reply_markup) && /lang:ru/.test(c.p.reply_markup), c && c.p.text.slice(0, 60));
    await press(A, 'lang:tj');
    const kb = JSON.parse(lastTo(A.id).p.reply_markup).keyboard.flat().map((b) => b.text);
    rec('TJ menu has the seven buttons', kb.length === 7 && kb.includes('💬 Навиштан ба оператор') && kb.includes('🌐 Иваз кардани забон'), kb.join(' | '));
    await say(A, '💳 Тарифҳо ва пардохт');
    rec('tariffs button answers with the prices from the database', /100 с\./.test(lastTo(A.id).p.text) && /900 с\./.test(lastTo(A.id).p.text), lastTo(A.id).p.text.replace(/\n/g, ' '));
    await say(A, '📚 Дарсҳои истифода'); const lessons = JSON.parse(lastTo(A.id).p.reply_markup).inline_keyboard.length; await press(A, 'lesson:1');
    rec('lessons button lists six lessons and opens one', lessons === 6 && /Илова кардани мол/.test(lastTo(A.id).p.text));
    await say(A, '❓ Саволҳои маъмул'); await press(A, 'faq:0');
    rec('FAQ button lists questions and answers one', /«\+»-ро пахш кунед/.test(lastTo(A.id).p.text));
    await say(A, '📋 Муроҷиатҳои ман');
    rec('"my requests" says there are none yet', /надоред/.test(lastTo(A.id).p.text));
    await say(A, '🌐 Иваз кардани забон');
    rec('language button offers the choice again', /lang:ru/.test(lastTo(A.id).p.reply_markup));
    await press(A, 'lang:tj'); clearLimits();
    await say(A, '💬 Навиштан ба оператор');
    const askSubject = lastTo(A.id).p.text;
    await say(A, 'Фактура сабт намешавад'); const askMessage = lastTo(A.id).p.text;
    const first = await say(A, 'Ҳангоми сабт хато мебарояд <script>window.__x=1</script>');
    let t = ticketsOf(A.id); const tid = +t[0].id; const no = 'SF-' + String(tid).padStart(6, '0');
    rec('operator flow: subject, then message, then the numbered confirmation', /Мавзӯи/.test(askSubject) && /Саволро/.test(askMessage) && lastTo(A.id).p.text === `Муроҷиати №${no} қабул шуд.\nМутахассиси мо ба шумо ҷавоб медиҳад.`, lastTo(A.id).p.text);
    rec('request is stored with source, language, subject and no unverified company link', t.length === 1 && t[0].source === 'telegram' && t[0].lang === 'tj' && t[0].subject === 'Фактура сабт намешавад' && t[0].company_id === null && t[0].user_id === null);
    const before = calls.length; await hook(first);
    rec('the same update_id delivered twice adds nothing', msgsOf(tid).length === 1 && calls.length === before);
    await say(A, { photo: [{ file_id: 'photo1', file_size: PNG.length }], caption: 'Сурат' });
    await say(A, { voice: { file_id: 'voice1', file_size: 204 } });
    await say(A, { document: { file_id: 'doc1', file_name: 'hisob.pdf', file_size: 16 } });
    await say(A, { video: { file_id: 'video1', file_size: 112 } });
    await say(A, { document: { file_id: 'shot', file_name: 'screenshot.png', file_size: PNG.length } });
    let m = msgsOf(tid);
    rec('photo, voice, document, video and screenshot join the same request', m.length === 6 && ticketsOf(A.id).length === 1 && m.slice(1).map((x) => x.kind).join() === 'photo,voice,document,video,document', m.map((x) => x.kind).join());
    const stored = m.filter((x) => x.file_path).map((x) => path.join(root, 'storage', 'support', x.file_path));
    rec('files are stored under random names outside public/', stored.length === 5 && stored.every((f) => fs.existsSync(f) && f.endsWith('.bin')) && !fs.existsSync(path.join(root, 'public', 'support')));
    await say(A, { document: { file_id: 'doc1', file_name: 'virus.exe', file_size: 16 } }); const bad1 = lastTo(A.id).p.text;
    await say(A, { document: { file_id: 'fakepng', file_name: 'x.png', file_size: 12 } }); const bad2 = lastTo(A.id).p.text;
    await say(A, { document: { file_id: 'doc1', file_name: 'big.pdf', file_size: 30 * 1024 * 1024 } }); const bad3 = lastTo(A.id).p.text;
    rec('wrong format, disguised script and oversize file are refused', msgsOf(tid).length === 6 && /формат/.test(bad1) && /формат/.test(bad2) && /калон/.test(bad3), [bad1, bad2, bad3].join(' / '));

    clearLimits();
    await say(B, '/start'); await press(B, 'lang:ru'); await say(B, '🛠 Техническая проблема'); await say(B, 'Не открывается приложение');
    const tb = ticketsOf(B.id)[0]; const bid = +tb.id;
    rec('RU: technical problem flow creates its own request', tb.topic === 'tech' && tb.lang === 'ru' && /Обращение №SF-\d{6} принято\./.test(lastTo(B.id).p.text), lastTo(B.id).p.text);
    clearLimits(); const spam = calls.length;
    const S = person(uid(), 'Спам', 'spam_test'); for (let i = 0; i < 26; i++) await say(S, 'x');
    rec('flood from one user is cut off (20 per minute)', sinceTo(spam, S.id).length <= 21, sinceTo(spam, S.id).length);
    clearLimits();

    // ===== console =====
    const pw = 'Scratch-' + crypto.randomBytes(9).toString('hex');
    const boss = 'xsboss' + stamp, sup = 'xssupp' + stamp, bill = 'xsbill' + stamp;
    seed('admin', boss, 'superadmin', pw); seed('admin', sup, 'support', pw); seed('admin', bill, 'billing', pw);
    const a = await page(); await signIn(a, BASE, boss, pw);
    await a.goto(BASE + '/admin/support');
    const row = (id) => a.locator(`[data-testid="ticket-row"][href*="/admin/support/${id}"]`).first();
    rec('console lists the request with source, status and unread counter', (await row(tid).innerText()).includes('Telegram') && (await row(tid).locator('[data-testid="unread"]').innerText()) === '6' && +(await a.locator('[data-testid="unread-total"]').innerText()) >= 7);
    await a.screenshot({ path: path.join(shots, 'console-list-1440.png') });
    await a.goto(BASE + '/admin/support/' + tid); await a.waitForTimeout(1200);
    rec('opening the chat shows the whole history and clears its counter', (await a.locator('[data-testid="msg"]').count()) === 6 && (await row(tid).locator('[data-testid="unread"]').count()) === 0);
    const media = await a.evaluate(async () => {
      const i = document.querySelector('.sc-msg img'); i.loading = 'eager';
      for (let k = 0; k < 50 && !(i.complete && i.naturalWidth); k++) await new Promise((r) => setTimeout(r, 100));
      const c = (x) => document.querySelectorAll(x).length;
      return { width: i.naturalWidth, img: c('.sc-msg img'), audio: c('.sc-msg audio'), video: c('.sc-msg video'), file: c('.sc-file') };
    });
    rec('pictures, voice, video and document are shown in the chat', media.width > 0 && media.img === 2 && media.audio === 1 && media.video === 1 && media.file === 1, JSON.stringify(media));
    rec('client markup is shown as text, never executed', (await a.evaluate(() => window.__x)) === undefined);

    let mark = calls.length;
    await a.selectOption('[data-ready]', { index: 1 }); await a.locator('.sc-emoji summary').click(); await a.locator('[data-emoji="👍"]').click();
    const typed = await a.inputValue('.sc-compose textarea');
    await a.locator('.sc-compose .sc-row button').click(); await a.waitForTimeout(1500);
    c = sinceTo(mark, A.id)[0];
    rec('ready reply + emoji is sent from the console to the client in the bot', typed.startsWith('Салом!') && typed.endsWith('👍') && !!c && c.method === 'sendMessage' && c.p.text.includes(no) && c.p.text.includes(typed), c && c.p.text.replace(/\n/g, ' '));
    rec('the reply appears without a page reload with "delivered" status; request waits for the client', (await a.locator('[data-testid="delivery"]').last().innerText()) === 'Доставлено в Telegram' && ticketsOf(A.id)[0].status === 'answered' && (await a.inputValue('.sc-compose textarea')) === '');

    mark = calls.length;
    await a.setInputFiles('.sc-compose input[type=file]', { name: 'javob.png', mimeType: 'image/png', buffer: PNG });
    await a.fill('.sc-compose textarea', 'Инро бинед');
    await a.locator('.sc-compose .sc-row button').click(); await a.waitForTimeout(1500);
    rec('operator attachment goes to the client as a photo', sinceTo(mark, A.id).some((x) => x.method === 'sendPhoto' && /Инро бинед/.test(x.p.caption)));

    const count = msgsOf(tid).length; mark = calls.length;
    await a.evaluate(async () => { const f = document.querySelector('.sc-compose'); f.elements.body.value = 'Як маротиба'; const d = new FormData(f);
      await Promise.all([fetch(f.action, { method: 'POST', body: d }), fetch(f.action, { method: 'POST', body: d })]); f.elements.body.value = ''; });
    rec('the same reply submitted twice is stored and sent once', msgsOf(tid).length === count + 1 && sinceTo(mark, A.id).length === 1, `${msgsOf(tid).length - count}/${sinceTo(mark, A.id).length}`);

    clearLimits(); await a.goto(BASE + '/admin/support/' + tid); await a.waitForTimeout(3500);
    await say(A, 'Паёми нав бе refresh'); await say(B, 'Ещё одно сообщение');
    await a.waitForFunction(() => document.querySelector('#sc-msgs').textContent.includes('Паёми нав бе refresh'), null, { timeout: 9000 }).catch(() => {});
    await a.waitForTimeout(3500);
    rec('new client message arrives live; other chat gets an unread counter and a notice', (await a.locator('#sc-msgs').innerText()).includes('Паёми нав бе refresh') && +(await row(bid).locator('[data-testid="unread"]').innerText()) >= 2 && /^\(\d+\)/.test(await a.title()), await a.title());
    rec('a client message puts an answered request back to work', ticketsOf(A.id)[0].status === 'in_progress');
    await a.screenshot({ path: path.join(shots, 'console-chat-1440.png') });

    // ===== delivery errors =====
    failMode = 500; await a.fill('.sc-compose textarea', 'Санҷиши retry'); await a.locator('.sc-compose .sc-row button').click(); await a.waitForTimeout(1500);
    const last = msgsOf(tid).pop();
    rec('temporary Telegram error keeps the reply queued', last.delivery === 'pending' && +last.attempts >= 1, `${last.delivery}/${last.attempts}`);
    failMode = 0; db(`UPDATE support_messages SET next_attempt_at = NOW() - INTERVAL 1 SECOND WHERE id=${last.id}`); await a.waitForTimeout(5000);
    rec('the queued reply is delivered automatically on retry', msgsOf(tid).pop().delivery === 'sent');
    failMode = 403; await a.fill('.sc-compose textarea', 'Санҷиши хато'); await a.locator('.sc-compose .sc-row button').click(); await a.waitForTimeout(1500);
    failMode = 0; await a.waitForTimeout(3500);
    const failedShown = (await a.locator('[data-testid="delivery"]').last().innerText()) === 'Не доставлено';
    await submit(a, a.locator('[data-testid="retry"]').last());
    rec('permanent error is shown as not delivered and can be resent by hand', failedShown && msgsOf(tid).pop().delivery === 'sent');

    // ===== statuses, close, reopen =====
    await Promise.all([a.waitForNavigation(), a.selectOption('[data-testid="status-form"] select', 'resolved')]);
    const resolved = ticketsOf(A.id)[0].status === 'resolved';
    clearLimits(); await say(A, 'Боз ҳамон мушкилӣ');
    rec('resolved request reopens when the client writes again', resolved && ticketsOf(A.id)[0].status === 'in_progress' && ticketsOf(A.id).length === 1);
    await a.goto(BASE + '/admin/support/' + tid); await Promise.all([a.waitForNavigation(), a.selectOption('[data-testid="status-form"] select', 'closed')]);
    rec('closing hides the reply form', (await a.locator('[data-testid="admin-reply"]').count()) === 0 && ticketsOf(A.id)[0].status === 'closed');
    await say(A, 'Салом'); const hint = lastTo(A.id).p.text;
    await say(A, '📋 Муроҷиатҳои ман'); const listed = lastTo(A.id).p.reply_markup;
    await press(A, 'ticket:' + tid); const offer = lastTo(A.id).p.reply_markup; await press(A, 'reopen:' + tid);
    rec('client sees the closed request in the bot and reopens it', /Навиштан ба оператор/.test(hint) && listed.includes('ticket:' + tid) && offer.includes('reopen:' + tid) && ticketsOf(A.id)[0].status === 'open');
    await press(A, 'close:' + tid);
    rec('client closes the request from the bot', ticketsOf(A.id)[0].status === 'closed');
    await press(B, 'ticket:' + tid);
    rec('another Telegram user cannot open a foreign request', !(lastTo(B.id).p.text || '').includes(no));

    // ===== roles =====
    const sp = await page(); await signIn(sp, BASE, sup, pw); await sp.goto(BASE + '/admin/support/' + bid);
    rec('support role can answer but sees no tariff data', (await sp.locator('[data-testid="admin-reply"]').count()) === 1 && (await sp.locator('[data-testid="tariff"]').count()) === 0);
    const bp = await page(); await signIn(bp, BASE, bill, pw); await bp.goto(BASE + '/admin/support/' + bid);
    const token = await bp.locator('input[name="_csrf_token"]').first().getAttribute('value');
    const forbidden = await bp.request.post(BASE + `/admin/support/${bid}/reply`, { form: { _csrf_token: token, body: 'нет' }, maxRedirects: 0 });
    rec('billing role is read-only in the console (403 on reply)', (await bp.locator('[data-testid="admin-reply"]').count()) === 0 && forbidden.status() === 403, forbidden.status());
    const fileId = msgsOf(tid).find((x) => x.file_path).id;
    const anon = await page();
    const r1 = await anon.request.get(BASE + '/admin/support/file/' + fileId, { maxRedirects: 0 }); const r2 = await anon.request.get(BASE + '/admin/support/poll', { maxRedirects: 0 });
    const r3 = await anon.request.get(BASE + '/support/file/' + fileId, { maxRedirects: 0 });
    rec('files and live data need a session', r1.status() === 302 && r2.status() === 302 && r3.status() === 302, [r1.status(), r2.status(), r3.status()].join());
    const nocsrf = await a.request.post(BASE + `/admin/support/${bid}/reply`, { form: { body: 'без токена' }, maxRedirects: 0 });
    rec('reply without CSRF token is refused', nocsrf.status() === 403, nocsrf.status());

    // ===== tenant side =====
    const company = async (tg, name) => {
      const p = await page(390, 844); await p.goto(BASE + '/dashboard'); await p.request.post(BASE + '/auth/mock-login', { form: { tg_id: String(tg) } });
      await p.goto(BASE + '/onboarding'); await p.fill('input[name="name"]', name); await p.fill('input[name="owner_name"]', 'Соҳиб'); await p.fill('input[name="phone"]', '09' + String(uid()).slice(-8));
      await Promise.all([p.waitForURL(/success|dashboard/), p.click('#onboardingSubmit')]); return p;
    };
    const C = person(uid(), 'Ҳаким ' + stamp, 'hakim_test');
    const own = await company(C.id, 'Ширкати Ҳаким ' + stamp), other = await company(uid(), 'Бегона ' + stamp);
    clearLimits(); await say(C, '/start'); await press(C, 'lang:tj'); await say(C, '🛠 Мушкилии техникӣ'); await say(C, { photo: [{ file_id: 'photo1', file_size: PNG.length }], caption: 'Аз корбари CRM' });
    const cid = +ticketsOf(C.id)[0].id, cfile = msgsOf(cid)[0].id;
    const res = await a.goto(BASE + '/admin/support/' + cid);
    rec('company ticket page renders completely (200, right column to the end)', res.status() === 200 && (await a.locator('.sc-info').innerText()).includes('ДРУГИЕ ОБРАЩЕНИЯ') && (await a.locator('.sc-compose').count()) === 1, res.status());
    rec('verified CRM user: company and tariff shown to a permitted admin', (await a.locator('.sc-info').innerText()).includes('Ширкати Ҳаким ' + stamp) && (await a.locator('[data-testid="tariff"]').count()) === 1);
    await own.goto(BASE + '/support');
    const mine = await own.locator('[data-testid="tickets"]').innerText();
    const ownFile = await own.request.get(BASE + '/support/file/' + cfile);
    rec('CRM "Support" shows the user\'s own bot request and file, plus the Telegram button', mine.includes('SF-' + String(cid).padStart(6, '0')) && ownFile.status() === 200 && (await own.locator('[data-testid="support-bot"]').count()) === 1 && (await overflow(own)) <= 1);
    await own.screenshot({ path: path.join(shots, 'crm-support-390.png'), fullPage: true });
    const x1 = await other.request.get(BASE + '/support/' + cid, { maxRedirects: 0 }), x2 = await other.request.get(BASE + '/support/file/' + cfile, { maxRedirects: 0 }), x3 = await own.request.get(BASE + '/support/' + bid, { maxRedirects: 0 });
    rec('tenant isolation: another company gets 404 on ticket and file', x1.status() === 404 && x2.status() === 404 && x3.status() === 404, [x1.status(), x2.status(), x3.status()].join());
    await own.goto(BASE + '/support'); await own.fill('#s_subject', 'Аз CRM ' + stamp); await own.fill('#s_body', 'Муроҷиат аз дохили CRM');
    await Promise.all([own.waitForURL(/\/support\/\d+/), own.click('[data-testid="ticket-form"] button')]);
    const crmId = +own.url().split('/').pop();
    await a.goto(BASE + '/admin/support?source=crm');
    rec('CRM request is in the console with source CRM; source filter works', (await row(crmId).innerText()).includes('CRM') && (await a.locator('.sc-tags .src-telegram').count()) === 0);
    await a.goto(BASE + '/admin/support?q=' + encodeURIComponent('Алиҷон ' + stamp));
    rec('search finds a request by client name', (await a.locator('[data-testid="ticket-row"]').count()) === 1);
    await a.goto(BASE + '/admin/support?unread=1');
    rec('"unread" filter leaves only unread conversations', (await a.locator('[data-testid="ticket-row"]').count()) === (await a.locator('[data-testid="unread"]').count()));

    // ===== website =====
    const v = await page(390, 844);
    await v.goto(BASE + '/site?lang=tj');
    const wcfg = JSON.parse(await v.locator('#savfin-support-config').evaluate((e) => e.textContent));
    rec('website has the floating support widget whose Telegram item opens the bot', wcfg.items.find((i) => i.id === 'telegram').href === 'https://t.me/savfin_fake_support_bot' && (await v.locator('[data-testid="support-fab"]').count()) === 1 && (await overflow(v)) === 0);
    await v.screenshot({ path: path.join(shots, 'site-fab-390.png') });
    await v.goto(BASE + '/contacts?lang=tj');
    rec('/contacts Telegram card opens the support bot', (await v.getAttribute('[data-testid="channel-telegram"]', 'href')) === 'https://t.me/savfin_fake_support_bot');
    const visitor = 'Меҳмон ' + stamp;
    clearLimits(); await v.fill('#f_name', visitor); await v.fill('#f_contact', '+992 000 55 44 33'); await v.fill('#f_message', 'Паём аз сайт'); await v.check('input[name=consent]');
    await Promise.all([v.waitForURL(/sent=1/), v.locator('[data-testid="lead-form"] button').click()]);
    const st = db(`SELECT * FROM support_tickets WHERE contact_name='${visitor}'`);
    await a.goto(BASE + '/admin/support/' + st[0].id);
    rec('website request appears in the console with source "site" and a no-delivery warning', st.length === 1 && st[0].source === 'site' && (await a.locator('.sc-note').innerText()).includes('+992 000 55 44 33'));
    await a.goto(BASE + '/admin/leads'); const lr = a.locator('[data-testid="leads"] tr', { hasText: visitor });
    a.once('dialog', (d) => d.accept()); await submit(a, lr.locator('button[data-act=delete]'));
    rec('erasing the lead also erases its support copy', +db(`SELECT COUNT(*) n FROM support_tickets WHERE contact_name='${visitor}'`)[0].n === 0);

    // ===== admin alerts =====
    await a.goto(BASE + '/admin/support'); await a.locator('.sc-tg summary').click(); await submit(a, a.locator('[data-testid="tg-new"]'));
    const link = await a.locator('[data-testid="tg-link"]').getAttribute('href'); const tk = link.split('start=')[1];
    const bossTg = person(uid(), 'Admin', 'admin_test');
    await say(bossTg, '/start ' + tk);
    await a.goto(BASE + '/admin/support');
    const pending = await a.locator('[data-testid="tg-pending"]').innerText();
    const linkRow = () => db(`SELECT chat_id FROM support_admin_links WHERE admin_username='${boss}'`)[0].chat_id;
    const early = linkRow();
    await submit(a, a.locator('[data-testid="tg-confirm"]'));
    rec('one-time link needs confirmation in the console before alerts are enabled', /admin_test/.test(pending) && early === null && +linkRow() === bossTg.id);
    const intruder = person(uid(), 'Intruder', 'bad_test');
    await say(intruder, '/start ' + tk);
    rec('the link cannot be used a second time', /нодуруст/.test(lastTo(intruder.id).p.text) && +linkRow() === bossTg.id);
    clearLimits(); mark = calls.length;
    const D = person(uid(), 'Далер Махфӣ', 'daler_secret'); await say(D, '/start'); await press(D, 'lang:tj'); await say(D, '🛠 Мушкилии техникӣ'); await say(D, 'РАМЗИ МАХФӢ 12345');
    const alert = sinceTo(mark, bossTg.id)[0];
    rec('new request alerts the linked admin with number and topic only', !!alert && alert.p.text.startsWith('🔔 Муроҷиати нав\n№SF-') && alert.p.text.includes('Мавзӯъ: Мушкилии техникӣ') && !/МАХФӢ|Махфӣ|daler|12345/.test(alert.p.text), alert && alert.p.text.replace(/\n/g, ' '));
    const audit = db(`SELECT DISTINCT action FROM admin_audit_log WHERE admin_username='${boss}' AND action LIKE 'support%'`).map((x) => x.action);
    rec('console actions are in the audit log', ['support_reply', 'support_status', 'support_retry', 'support_telegram_link', 'support_telegram_confirm'].every((x) => audit.includes(x)), audit.join());

    // ===== layout =====
    const bad = [];
    for (const [w, h] of [[1920, 1000], [1440, 900], [1024, 800], [390, 844], [320, 700]]) {
      const p = await page(w, h); await signIn(p, BASE, sup, pw);
      for (const u of ['/admin/support', '/admin/support/' + tid]) { await p.goto(BASE + u); await p.waitForTimeout(400); if ((await overflow(p)) > 0) bad.push(`${w}${u}:${await overflow(p)}`); }
      if (w === 390) {
        await p.screenshot({ path: path.join(shots, 'console-chat-390.png') });
        const chatOnly = !(await p.locator('.sc-left').isVisible()) && (await p.locator('.sc-chat').isVisible());
        await p.locator('.sc-back').click(); await p.waitForLoadState('load');
        rec('mobile: chat opens full width and "back" returns to the list', chatOnly && (await p.locator('.sc-left').isVisible()) && !(await p.locator('.sc-chat').isVisible()));
        await p.screenshot({ path: path.join(shots, 'console-list-390.png') });
      }
      if (w === 1440) { await p.goto(BASE + '/admin/support/' + cid); await p.waitForTimeout(500); await p.screenshot({ path: path.join(shots, 'console-company-1440.png') }); }
      await p.context().close();
    }
    rec('console has no horizontal overflow at 320–1920', bad.length === 0, bad.join(' '));
    rec('no JS errors', errs.length === 0, errs.slice(0, 3).join(' | '));
  } catch (e) { rec('script finished', false, e.stack.split('\n').slice(0, 5).join(' ')); }
  finally {
    db('DELETE FROM support_admin_links'); db("UPDATE support_messages SET delivery='none' WHERE delivery IN ('pending','sending')");
    await browser.close(); server.kill(); fake.close(); clearLimits();
    console.log(`TOTAL ${n}  FAILED ${failed}`); process.exit(failed ? 1 : 0);
  }
})();
