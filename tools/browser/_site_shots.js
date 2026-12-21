// Review shots: Tajik home, open mobile menu and first screen at 1366.
const { chromium } = require('playwright-core');
const path = require('path');
(async () => {
  const dir = path.join(__dirname, 'screens', 'site-redesign');
  const b = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
  for (const [name, w, h, url, menu] of [['fold-1366', 1366, 700, '/site?lang=ru', 0], ['fold-tj-1366', 1366, 700, '/site?lang=tj', 0], ['fold-tj-390', 390, 844, '/site?lang=tj', 0], ['menu-390', 390, 844, '/site?lang=tj', 1], ['fold-320', 320, 640, '/site?lang=tj', 0]]) {
    const p = await (await b.newContext({ viewport: { width: w, height: h }, reducedMotion: 'reduce' })).newPage();
    await p.goto('http://localhost:8001' + url, { waitUntil: 'load' });
    await p.evaluate(() => document.fonts.ready);
    if (menu) await p.click('.menu-btn');
    await p.screenshot({ path: path.join(dir, name + '.png') });
  }
  await b.close();
})();
