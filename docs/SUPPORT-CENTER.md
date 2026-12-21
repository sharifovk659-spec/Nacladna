# SAVFIN Support Center (Telegram support bot + console)

Local scratch build, not deployed. The support bot is separate from the main bot: its own token, webhook route and secret.

## Parts

| Part | Where |
|---|---|
| Bot logic (menu, requests, files) | `app/Services/SupportBot.php` |
| Bot API, attachments, delivery and retry, admin alerts | `app/Services/SupportTelegram.php` |
| Tickets (CRM, Telegram, website) | `app/Services/SupportService.php`, migration `054_support_center.sql` |
| Console | `/admin/support` (`SupportCenterController`, `views/admin/support.php`) |
| Webhook | `POST /bot/support-webhook` (secret header required) |
| Attachments | `storage/support/` (outside `public/`, not in Git) |

## Settings (`.env`)

`SUPPORT_BOT_TOKEN` is entered by hand. `php bin/support_bot_setup.php` fills `SUPPORT_BOT_USERNAME` and `SUPPORT_WEBHOOK_SECRET` and sets the bot's name, descriptions and commands.

## Local use (scratch database)

1. `php bin/support_bot_setup.php --scratch`
2. `php bin/support_bot_poll.php --scratch` — keep it running; it receives messages and retries failed replies.
3. In Git Bash: `SUPPORT_LIVE=1 php -S localhost:8005 tools/browser/scratch-router.php`
4. Open `http://localhost:8005/admin/support`.

Without `SUPPORT_LIVE=1` the test router keeps the support bot silent, so automated tests never message real people.

## Production (only after the owner's approval)

1. Back up, then `php bin/migrate.php` (054).
2. Add `SUPPORT_BOT_TOKEN` to the server `.env`.
3. `php bin/support_bot_setup.php --webhook=https://<host>/bot/support-webhook`
4. Cron every minute: `php bin/support_bot_poll.php --once` (with a webhook it only resends undelivered replies).
5. Each admin connects Telegram: console → «Telegram-уведомления» → create link → Start in the bot → confirm in the console.

## Rules

- A company is linked to a bot user only when the Telegram ID equals the one the CRM verified at sign-in.
- Alerts carry the number, topic and source only.
- Tariff and expiry are shown to billing-capable admins only.
- Deleting or expiring a website lead removes its support copy.

## Checks

`node tools/browser/support_center_verify.js` (fake Bot API, port 8004/9911) and `tests/SupportCenterTest.php`.
