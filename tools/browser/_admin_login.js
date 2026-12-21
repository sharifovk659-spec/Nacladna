// Super Admin sign-in for E2E: password, then TOTP (first login enrols the secret shown on screen).
const crypto = require('crypto');
const secrets = new Map(); // username -> { secret, step }

function totp(secret, step) {
  const abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  const bits = [...secret].map((c) => abc.indexOf(c).toString(2).padStart(5, '0')).join('');
  const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const msg = Buffer.alloc(8); msg.writeBigUInt64BE(BigInt(step));
  const h = crypto.createHmac('sha1', key).update(msg).digest(); const o = h[19] & 15;
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1000000).padStart(6, '0');
}

async function signIn(page, base, user, pass) {
  await page.goto(base + '/admin');
  await page.fill('input[name="username"]', user); await page.fill('input[name="password"]', pass);
  await Promise.all([page.waitForURL(/\/admin\/(mfa|dashboard)/), page.click('button[type=submit]')]);
  if (/\/admin\/mfa/.test(page.url())) {
    let entry = secrets.get(user);
    if (!entry) { entry = { secret: (await page.locator('[data-testid="mfa-secret"]').innerText()).trim(), step: 0 }; secrets.set(user, entry); }
    // A time step is single-use: wait for the next one when this user already burned the current window.
    while (Math.floor(Date.now() / 30000) + 1 <= entry.step) await page.waitForTimeout(1000);
    entry.step = Math.max(Math.floor(Date.now() / 30000), entry.step + 1);
    await page.fill('#code', totp(entry.secret, entry.step));
    await Promise.all([page.waitForURL(/\/admin\/dashboard/), page.click('button[type=submit]')]);
  }
  return page;
}
module.exports = { signIn, totp, secrets };
