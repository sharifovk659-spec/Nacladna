/** PHASE 14 redesign — public site: all pages, ru/tj, 8 widths, 4 engines, demo arithmetic, menu, links, images. */
const fs = require('fs');
const path = require('path');
const { chromium, firefox, webkit } = require('playwright-core');

const BASE = process.env.SITE_BASE || 'http://localhost:8001';
const PAGES = ['/site', '/features', '/features/sales', '/features/clients', '/features/warehouse', '/features/agents', '/features/finance', '/features/team',
  '/solutions', '/pricing', '/demo', '/academy', '/help', '/faq', '/register', '/login', '/recover', '/contacts', '/connect-telegram', '/privacy', '/terms'];
const WIDTHS = [320, 375, 390, 430, 768, 1366, 1440, 1920];
const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const SHOTS = path.join(__dirname, 'screens', 'site-redesign');
let n = 0, failed = 0;
const results = [];
function rec(name, ok, detail = '') { n++; if (!ok) failed++; results.push({ name, ok: !!ok, detail: String(detail) }); console.log(`${ok ? 'PASS' : 'FAIL'} #${n} ${name}${ok ? '' : ' :: ' + detail}`); }

function watch(page, errs) {
  page.on('pageerror', (e) => errs.push(e.message));
  page.on('console', (m) => { if (m.type() === 'error' && !/features\/nope/.test(m.text())) errs.push(m.text() + ' @ ' + page.url()); });
  return page;
}
/** Load every lazy image and finish reveal animations so checks and screenshots see the whole page. */
async function settle(page) {
  await page.evaluate(async () => {
    document.querySelectorAll('img[loading=lazy]').forEach((i) => { i.loading = 'eager'; });
    for (let y = 0; y < document.body.scrollHeight; y += 500) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 15)); }
    window.scrollTo(0, 0);
    await Promise.all([...document.images].map((i) => i.complete && i.naturalWidth ? 1 : new Promise((r) => { i.onload = i.onerror = r; })));
    await Promise.all([...document.images].map((i) => i.decode().catch(() => 0)));
    await document.fonts.ready;
  });
}
async function layout(page) {
  return page.evaluate(() => {
    const vw = document.documentElement.clientWidth;
    const over = [...document.querySelectorAll('main *, header *, footer *')].filter((e) => {
      const r = e.getBoundingClientRect();
      if (!r.width || r.right <= vw + 1) return false;
      for (let p = e.parentElement; p && p !== document.body; p = p.parentElement) { if (/hidden|auto|clip/.test(getComputedStyle(p).overflowX)) return false; }
      return true;
    }).slice(0, 3).map((e) => e.tagName + '.' + e.className);
    return {
      over,
      h1: document.querySelectorAll('h1').length,
      broken: [...document.images].filter((i) => !i.naturalWidth).map((i) => i.getAttribute('src')),
      noalt: [...document.images].filter((i) => !i.hasAttribute('alt')).length,
      unlabelled: [...document.querySelectorAll('input:not([type=hidden]),textarea,select')].filter((e) => !e.labels?.length && !e.getAttribute('aria-label')).length,
    };
  });
}

(async () => {
  fs.mkdirSync(SHOTS, { recursive: true });
  const browser = await chromium.launch({ executablePath: CHROME });
  const errs = [];
  const links = new Set();

  for (const w of WIDTHS) {
    const ctx = await browser.newContext({ viewport: { width: w, height: w < 800 ? 844 : 900 }, reducedMotion: 'reduce' });
    const page = watch(await ctx.newPage(), errs);
    const bad = [];
    for (const lang of ['ru', 'tj']) {
      for (const u of PAGES) {
        const r = await page.goto(BASE + u + '?lang=' + lang);
        await settle(page);
        const x = await layout(page);
        if (r.status() !== 200 || x.h1 !== 1 || x.over.length || x.broken.length || x.noalt || x.unlabelled) bad.push(`${u}:${lang} ${r.status()} ${JSON.stringify(x)}`);
        (await page.$$eval('a[href^="/"]', (els) => els.map((e) => e.getAttribute('href')))).forEach((l) => links.add(l));
        if ((w === 1440 || w === 390) && lang === 'ru') await page.screenshot({ path: path.join(SHOTS, `${u.slice(1).replace(/\//g, '-')}-${w}.png`), fullPage: true });
        if ((w === 1440 || w === 390) && lang === 'tj' && u === '/site') await page.screenshot({ path: path.join(SHOTS, `site-tj-${w}.png`), fullPage: true });
      }
    }
    rec(`${w}px: ${PAGES.length} pages × ru/tj — one h1, images load, labelled, nothing overflows`, bad.length === 0, bad.slice(0, 4).join(' | '));
    await ctx.close();
  }

  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const page = watch(await ctx.newPage(), errs);
  const dead = [];
  for (const l of links) { const r = await page.request.get(BASE + l, { maxRedirects: 0 }); if (r.status() >= 400 || (r.status() >= 300 && !/dashboard|subscription/.test(l))) dead.push(l + ':' + r.status()); }
  rec(`${links.size} distinct internal links, none dead`, links.size > 20 && dead.length === 0, dead.join(' '));

  await page.goto(BASE + '/site?lang=ru');
  await page.click('.menu-btn');
  rec('mobile menu opens with all entries and login', await page.locator('.links a:visible').count() >= 9);
  await page.keyboard.press('Escape');
  rec('Escape closes the menu', !(await page.locator('.links').isVisible()));
  await page.click('.menu-btn');
  await page.click('.links a[href="/pricing"]');
  await page.waitForURL(/pricing/);
  rec('menu link navigates; tariffs come from the database', /900/.test(await page.locator('[data-testid=price-12]').innerText()));
  const small = await page.evaluate(() => [...document.querySelectorAll('main .btn, .menu-btn, .faq summary')].filter((e) => e.offsetParent && e.getBoundingClientRect().height < 40).length);
  rec('touch targets are at least 40 px high', small === 0, small);

  const sent = [];
  await page.goto(BASE + '/demo?lang=ru');
  page.on('request', (r) => sent.push(r.method() + ' ' + r.url()));
  const read = () => page.evaluate(() => ['demo-total', 'demo-paid', 'demo-debt'].map((id) => document.querySelector(`[data-testid=${id}]`).textContent).join(' | '));
  rec('demo starts at 5000 / 3000 / 2000', await read() === '5 000,00 с. | 3 000,00 с. | 2 000,00 с.', await read());
  const lines = page.locator('[data-line]');
  await lines.nth(0).locator('[data-qty]').fill('6');
  await lines.nth(1).locator('[data-price]').fill('1499.99');
  rec('demo recalculates to the diram', await read() === '5 999,98 с. | 3 000,00 с. | 2 999,98 с.', await read());
  await page.fill('[data-paid-input]', '999999');
  rec('overpayment is capped at the total with a message', await read() === '5 999,98 с. | 5 999,98 с. | 0,00 с.' && await page.locator('[data-warn]').isVisible(), await read());
  await lines.nth(0).locator('[data-qty]').fill('-5');
  await page.fill('[data-paid-input]', '');
  rec('negative and empty input count as zero', await read() === '2 999,98 с. | 0,00 с. | 2 999,98 с.', await read());
  await page.click('[data-reset]');
  rec('reset restores the example', await read() === '5 000,00 с. | 3 000,00 с. | 2 000,00 с.', await read());
  rec('the demo sends nothing to the server', sent.length === 0, sent.join(' '));

  await page.goto(BASE + '/faq?lang=tj');
  await page.locator('.faq summary').first().click();
  rec('FAQ answer opens', await page.locator('.faq[open] p').first().isVisible());
  await page.goto(BASE + '/site?lang=ru');
  await page.click('.menu-btn');
  await page.click('.langs a[hreflang=tg]');
  await page.waitForLoadState();
  rec('TJ switch works and is remembered', await page.getAttribute('html', 'lang') === 'tg' && (await page.goto(BASE + '/pricing'), await page.getAttribute('html', 'lang')) === 'tg');
  await ctx.close();

  const calm = await (await browser.newContext({ viewport: { width: 1366, height: 800 } })).newPage();
  await calm.goto(BASE + '/site?lang=ru');
  await calm.locator('#pricing .plan').first().scrollIntoViewIfNeeded();
  await calm.waitForTimeout(900);
  rec('scroll reveal shows sections with animation on', Number(await calm.locator('#pricing .plan').first().evaluate((e) => getComputedStyle(e).opacity)) > 0.95);
  const nojs = await (await browser.newContext({ javaScriptEnabled: false })).newPage();
  await nojs.goto(BASE + '/site?lang=ru');
  rec('without JavaScript all content is visible', await nojs.locator('#pricing .plan').first().evaluate((e) => getComputedStyle(e).opacity) === '1');
  await browser.close();
  rec('no console or script errors (Chrome)', errs.length === 0, errs.slice(0, 3).join(' | '));

  for (const [name, type, opts] of [['Edge', chromium, { channel: 'msedge' }], ['Firefox', firefox, {}], ['WebKit', webkit, {}]]) {
    try {
      const b = await type.launch(opts);
      const e = [], bad = [];
      for (const w of [375, 1366]) {
        const p = watch(await (await b.newContext({ viewport: { width: w, height: 850 }, reducedMotion: 'reduce' })).newPage(), e);
        for (const u of PAGES) {
          const r = await p.goto(BASE + u + '?lang=' + (w === 375 ? 'tj' : 'ru'));
          await settle(p);
          const x = await layout(p);
          if (r.status() !== 200 || x.over.length || x.broken.length) bad.push(`${u}@${w} ${JSON.stringify(x)}`);
        }
        await p.goto(BASE + '/demo?lang=ru');
        await p.fill('[data-paid-input]', '1000');
        const debt = await p.locator('[data-testid=demo-debt]').innerText();
        if (debt !== '4 000,00 с.') bad.push('demo ' + debt);
      }
      rec(`${name}: all pages and demo`, bad.length === 0 && e.length === 0, [...bad, ...e].slice(0, 3).join(' | '));
      await b.close();
    } catch (err) { rec(`${name}: launch`, false, err.message.slice(0, 200)); }
  }
  fs.writeFileSync(path.join(__dirname, 'reports', 'phase14_redesign_verify.json'), JSON.stringify({ at: new Date().toISOString(), total: n, failed, results }, null, 2));
  console.log(`TOTAL ${n}  FAILED ${failed}`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error('FATAL', e.message.slice(0, 500)); process.exit(3); });
