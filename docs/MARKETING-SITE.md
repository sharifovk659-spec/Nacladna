# Marketing website — PHASE 14 redesign (2026-12-20)

Source archive: `SAVFIN(1).zip` (804 PNG), extracted to `design-reference/Marketing-Website/` (not in Git, not in releases).
Assets: `python tools/site/build_assets.py` → `public/assets/images/site/*.webp` (about 700 KB, with half-size variants).

## Selected visuals (22)

| File | Archive source | Used on |
|---|---|---|
| hero-devices | Desktop/01_Hero | home hero, og:image |
| laptop | Desktop/14_All_Features | /features |
| icon-invoices, icon-clients, icon-stock, icon-agents, icon-finance | Desktop/14_All_Features | categories, lessons |
| icon-team | Desktop/38_Employees | categories, /features/team |
| printer | Desktop/17_Invoice_PDF | home invoices, /features/sales |
| shelves | Mobile-HD/85 | home stock, /solutions, /features/warehouse |
| photo-agent | Desktop/07_Agents | home agents, /features/agents |
| photo-delivery | Desktop/51_Distribution | /solutions |
| photo-stocktake | Desktop/28_Inventory | /solutions |
| photo-warehouse | Desktop/52_Warehouse | /solutions hero |
| chart-3d | Mobile-HD/87 | home finance, /features/finance |
| telegram | Mobile-HD/88 | home Telegram, /connect-telegram, /help |
| academy | Mobile-HD/96 | /academy, home, /help |
| headset | Mobile-HD/98 | /help |
| question | Mobile-HD/100 | /faq, /help |
| store | Mobile-HD/94 | CTA, /register |
| door | Mobile-HD/95 | /login, /recover, /help |
| calendar | Mobile-HD/93 | /pricing |

Only text-free parts of the mockups are used; headings, menus, tables, prices and forms are real HTML.

## Rules kept

- Only functions that exist in the CRM; no statistics, ratings or testimonials.
- Prices and trial length come from the billing tables.
- The demo runs in the browser only and sends nothing.
- Example figures are marked «Пример данных».
- Public help page is `/help` (`/support` belongs to the CRM).
- Privacy and Terms still need a lawyer's review before commercial launch (R-086). The Privacy page shows the owner's text without the draft note; Terms keeps its note.

## Verification

`node tools/browser/phase14_redesign_verify.js` (scratch server on 8001): 21 pages × ru/tj × 8 widths, links, demo arithmetic, menu, Chrome, Edge, Firefox, WebKit. Screenshots: `tools/browser/screens/site-redesign/`.

## Contact page and lead forms (2026-12-20)

- `/contacts`: two columns, no person photo, floating labels; `/register` and `/recover` share the same fields (`views/site/_form.php`).
- Contact cards appear only for configured values: `CONTACT_TELEGRAM` (@name or t.me link), `CONTACT_WHATSAPP`, `CONTACT_PHONE`, `CONTACT_EMAIL` in `.env`. The Super Admin "support channel" setting fills one missing Telegram, phone or e-mail card. With nothing configured the page links to `/help` and `/faq`.
- Check: `node tools/browser/phase14_contact_verify.js` (21 checks; set `CARDS_URL` to a scratch server with sample `CONTACT_*` values to include the card checks). Screenshots: `tools/browser/screens/contact-redesign/`.
