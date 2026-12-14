# IMAGE MOCKUP PLAN — Phase 05

Последовательный список изображений, которые будут созданы в PHASE 05 как профессиональные визуальные mock-ups. Phase 04 — только планирование; никаких изображений здесь не генерируется.

Правила для каждого мокапа:
- Размер — абсолютный, в пикселях.
- Содержит реалистичные данные (но не настоящих клиентов; имена placeholder: «Клиент 001», «Товар А»).
- Валюта TJS, двуязычие ru/tj (минимум в tooltip).
- Light Mode по умолчанию; для ключевых — также Dark Mode вариант.
- Обязательные элементы указаны отдельно.
- Стиль: SAVFIN Design System, per [DESIGN-TOKENS.md](DESIGN-TOKENS.md).

Приоритет: M (Must), S (Should), C (Could). В Phase 05 начать с M, затем S.

---

## Section 1 — Web CRM (28 screens × ≥ 1 state = 36 изображений)

### 1.1 Base screens (1 × каждый = 28)

| # | Screen | File | Size | Theme | Priority | Must-include |
|---|--------|------|------|-------|----------|--------------|
| 1 | A-01 Dashboard | crm-01-dashboard.png | 1920×1080 | light | M | 4 KPI cards, 2 charts, Today list, sidebar expanded |
| 2 | A-02 Заказы | crm-02-orders.png | 1920×1080 | light | M | Filter bar, table, pagination, bulk action |
| 3 | A-03 Накладные | crm-03-invoices.png | 1920×1080 | light | M | Columns incl. Debt badge with color |
| 4 | A-04 Создание накладной | crm-04-invoice-builder.png | 1920×1080 | light | M | Two-column, product selector dropdown open |
| 5 | A-05 Клиенты | crm-05-clients.png | 1920×1080 | light | M | Search focused, debt column highlighted |
| 6 | A-06 Карточка клиента | crm-06-client-detail.png | 1920×1080 | light | M | Header debt, 5 tabs, Invoices tab content |
| 7 | A-07 Задолженность | crm-07-debt.png | 1920×1080 | light | M | Aging buckets donut, table with overdue colors |
| 8 | A-08 Платежи | crm-08-payments.png | 1920×1080 | light | M | Table + payment form drawer open on right |
| 9 | A-09 Товары | crm-09-products.png | 1920×1080 | light | M | Category tree, low-stock badges |
| 10 | A-10 Категории | crm-10-categories.png | 1920×1080 | light | S | Tree + right pane |
| 11 | A-11 Склады | crm-11-warehouses.png | 1920×1080 | light | S | Cards grid |
| 12 | A-12 Приход | crm-12-inbound.png | 1920×1080 | light | M | Create modal open with supplier select |
| 13 | A-13 Закупки | crm-13-purchases.png | 1920×1080 | light | S | KPIs + table |
| 14 | A-14 Перемещения | crm-14-transfers.png | 1920×1080 | light | S | Two-column from/to, status timeline |
| 15 | A-15 Инвентаризация | crm-15-inventory.png | 1920×1080 | light | M | Count mode screen with diff column |
| 16 | A-16 Возвраты | crm-16-returns.png | 1920×1080 | light | S | Table with condition column |
| 17 | A-17 Поставщики | crm-17-suppliers.png | 1920×1080 | light | S | Table + drawer |
| 18 | A-18 Торговые агенты | crm-18-agents.png | 1920×1080 | light | M | Cards for each agent with day status |
| 19 | A-19 Передача товаров | crm-19-agent-transfer.png | 1920×1080 | light | S | Form in modal |
| 20 | A-20 Приём денег | crm-20-reconcile.png | 1920×1080 | light | M | Open days list + reconciliation modal |
| 21 | A-21 Финансы | crm-21-cash.png | 1920×1080 | light | M | Account tabs, movements table, KPI balances |
| 22 | A-22 Расходы | crm-22-expenses.png | 1920×1080 | light | S | Table + category filter |
| 23 | A-23 Отчёты hub | crm-23-reports-hub.png | 1920×1080 | light | M | Card grid 4×2 |
| 24 | A-24 Сотрудники | crm-24-users.png | 1920×1080 | light | S | Table + invite drawer |
| 25 | A-25 Роли | crm-25-roles.png | 1920×1080 | light | M | Permissions matrix |
| 26 | A-26 Подписка | crm-26-subscription.png | 1920×1080 | light | S | Plan card + usage chart |
| 27 | A-27 Настройки | crm-27-settings.png | 1920×1080 | light | S | Section navigation + Company Profile tab |
| 28 | A-28 Audit Log | crm-28-audit.png | 1920×1080 | light | S | Table with diff expanded |

### 1.2 Additional states (8 images)

| # | Screen | File | Description | Priority |
|---|--------|------|-------------|----------|
| 29 | A-01 Dashboard — Dark | crm-01-dashboard-dark.png | Полный аналог 1920×1080 dark theme | M |
| 30 | A-04 Builder — Error OUT_OF_STOCK | crm-04-error.png | Toast error на подтверждении | S |
| 31 | A-04 Builder — Compact 1366 | crm-04-1366.png | 1366×768 версия | M |
| 32 | A-07 Debt — Empty | crm-07-empty.png | Empty state illustration | S |
| 33 | A-03 Invoices — Loading | crm-03-loading.png | Skeleton rows | C |
| 34 | A-15 Inventory — Confirmation | crm-15-confirm.png | Typing "ЗАКРЫТЬ" dialog | M |
| 35 | A-04 Builder — Dark | crm-04-dark.png | Dark theme | S |
| 36 | A-01 Mobile view | crm-01-mobile.png | 390×844 read-only version with redirect banner | S |

## Section 2 — Mini App (10 screens × 1.5 state avg = 15 изображений)

| # | Screen | File | Size | Theme | Priority | Must-include |
|---|--------|------|------|-------|----------|--------------|
| 37 | M-01 Home (owner) | mini-01-home-owner.png | 390×844 | light | M | KPI compact, alerts, + button |
| 38 | M-02 Home (agent) | mini-02-home-agent.png | 390×844 | light | M | Day timer, items on hand, timeline |
| 39 | M-03 Create order | mini-03-order.png | 390×844 | light | M | 3-step layout, keyboard-aware |
| 40 | M-04 Create invoice | mini-04-invoice.png | 390×844 | light | M | Similar to M-03 + sign |
| 41 | M-05 Payment | mini-05-payment.png | 390×844 | light | M | Form + MainButton |
| 42 | M-06 Clients & debt | mini-06-clients.png | 390×844 | light | M | List with debt badges |
| 43 | M-07 Products | mini-07-products.png | 390×844 | light | M | Search + grid |
| 44 | M-08 Agent cash | mini-08-cash.png | 390×844 | light | M | Balance + operations |
| 45 | M-09 Transfer money | mini-09-transfer.png | 390×844 | light | S | Form |
| 46 | M-10 Day report | mini-10-report.png | 390×844 | light | M | Report with share button |
| 47 | M-01 Home — Dark | mini-01-dark.png | 390×844 | dark | S | Follow Telegram theme |
| 48 | M-03 Order — Keyboard open | mini-03-keyboard.png | 390×844 | light | S | Keyboard inset handling |
| 49 | M-05 Payment — Offline | mini-05-offline.png | 390×844 | light | M | Offline banner, Submit disabled |
| 50 | M-02 Home — Dark | mini-02-dark.png | 390×844 | dark | S | — |
| 51 | M-06 Client detail | mini-06-detail.png | 390×844 | light | S | Карточка клиента в TMA |

## Section 3 — Super Admin (10 screens = 10 изображений)

| # | Screen | File | Size | Theme | Priority |
|---|--------|------|------|-------|----------|
| 52 | SA-01 Dashboard | sa-01-dashboard.png | 1920×1080 | light | M |
| 53 | SA-02 Компании | sa-02-companies.png | 1920×1080 | light | M |
| 54 | SA-03 Users | sa-03-users.png | 1920×1080 | light | S |
| 55 | SA-04 Тарифы | sa-04-plans.png | 1920×1080 | light | M |
| 56 | SA-05 Subscriptions | sa-05-subscriptions.png | 1920×1080 | light | M |
| 57 | SA-06 Payments | sa-06-payments.png | 1920×1080 | light | S |
| 58 | SA-07 Statistics | sa-07-stats.png | 1920×1080 | light | S |
| 59 | SA-08 System logs | sa-08-logs.png | 1920×1080 | light | S |
| 60 | SA-09 Support | sa-09-support.png | 1920×1080 | light | C |
| 61 | SA-10 Platform settings | sa-10-settings.png | 1920×1080 | light | S |

## Section 4 — Marketing (10 screens × 1.4 = 14 изображений)

| # | Screen | File | Size | Theme | Priority | Must-include |
|---|--------|------|------|-------|----------|--------------|
| 62 | W-01 Главная | web-01-home.png | 1920×1080 | light | M | Hero, CTA, trust bar, features |
| 63 | W-01 Mobile | web-01-mobile.png | 390×844 | light | M | Mobile hero |
| 64 | W-02 Возможности | web-02-features.png | 1920×2400 | light | M | Long page (tall) |
| 65 | W-03 Оптовики | web-03-wholesalers.png | 1920×2400 | light | S | — |
| 66 | W-04 Дистрибьюторы | web-04-distributors.png | 1920×2400 | light | S | — |
| 67 | W-05 Mini App | web-05-miniapp.png | 1920×1080 | light | M | Device frames, QR |
| 68 | W-06 Тарифы | web-06-pricing.png | 1920×1080 | light | M | 3 plans + FAQ |
| 69 | W-07 Демо | web-07-demo.png | 1920×1080 | light | S | — |
| 70 | W-08 Регистрация | web-08-signup.png | 1920×1080 | light | M | Form + Telegram login |
| 71 | W-09 FAQ | web-09-faq.png | 1920×2000 | light | S | Accordion |
| 72 | W-10 Контакты | web-10-contacts.png | 1920×1080 | light | S | Map + form |
| 73 | W-01 — Dark | web-01-dark.png | 1920×1080 | dark | S | — |
| 74 | W-06 Mobile | web-06-mobile.png | 390×844 | light | S | — |
| 75 | W-05 Mobile | web-05-mobile.png | 390×844 | light | S | — |

---

## Section 5 — Component sheets (10 изображений)

Отдельные иллюстративные листы (reference), не экраны:

| # | File | Content | Priority |
|---|------|---------|----------|
| 76 | ds-01-colors.png | Полная палитра (brand, neutrals, semantic, dark overrides) | M |
| 77 | ds-02-typography.png | Шкала типографики с примерами ru+tj | M |
| 78 | ds-03-spacing-radius.png | Шкалы spacing, radius, shadows | M |
| 79 | ds-04-buttons.png | Все кнопки × все состояния × все размеры | M |
| 80 | ds-05-forms.png | Inputs, selects, checkbox, radio, date, file | M |
| 81 | ds-06-tables.png | Data table variations | S |
| 82 | ds-07-cards.png | KPI, regular, product card variants | S |
| 83 | ds-08-badges-tags.png | Все семантические бейджи | S |
| 84 | ds-09-overlays.png | Modal, drawer, toast, tooltip | S |
| 85 | ds-10-empty-loading-error.png | 3 состояния рядом | M |

---

## Totals

| Section | Image count |
|---------|-------------|
| CRM | 36 |
| Mini App | 15 |
| Super Admin | 10 |
| Marketing | 14 |
| Component sheets | 10 |
| **Total** | **85** |

By priority:
- M (Must): 44
- S (Should): 35
- C (Could): 6

Phase 05 обязательно выпустить все `M`; `S` при возможности; `C` отложить, если не хватает времени.

## Delivery format

- Файлы PNG, 72 ppi, sRGB, оптимизированные (`pngquant -Q 80-95`).
- Бессерверный путь хранения: `docs/mockups/phase-05/<file>`.
- Index page `docs/mockups/README.md` с миниатюрами и ссылками.
- Figma export рекомендуется, но не обязателен.

## Acceptance

Mockup принят, если:
1. Использует только токены из DESIGN-TOKENS.
2. Содержит реалистичный, но fake контент.
3. Заявлены указанные "Must-include" элементы.
4. Проходит визуальный sanity-check владельца.
