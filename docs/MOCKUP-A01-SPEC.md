# MOCKUP SPEC — IMG-001 · A-01 Dashboard (Web CRM)

Детальное ТЗ для первого профессионального изображения Phase 05. Файл: `docs/mockups/phase-05/crm-01-dashboard.png`.

Все значения токенов — из [DESIGN-TOKENS.md](DESIGN-TOKENS.md). Все элементы структуры — из [UI-COMPONENTS.md](UI-COMPONENTS.md) и [UI-SCREENS.md](UI-SCREENS.md) §A-01. Этот файл — единственный источник истины при рендере.

---

## 1. Canvas

| Property | Value |
|----------|-------|
| Primary size | **1920 × 1080** px |
| Secondary (required adaptation) | **1366 × 768** px (separate file `crm-01-1366.png` — not part of IMG-001 but referenced in §9) |
| DPI | 72 |
| Colour space | sRGB |
| Background | `#F4F6F9` (`--background`, light theme) |
| Theme | Light (Dark version — IMG-029) |

## 2. Grid

- 12-column fluid grid, gutter 24 px, margin 24 px.
- После sidebar 240 px остаётся content area 1656 px.
- Vertical rhythm: 8 px.

## 3. Sidebar — left 240 px

Position: `left: 0; top: 0; width: 240; height: 1080;`
Background: `#142B25` (`--brand-800`).
Text colour: `#E6EDEB` (inactive), `#FFFFFF` (active).
Padding: 16 px vertical, 12 px horizontal.

### 3.1 Logo block (0–72 px)

- Квадратная монограмма 40×40 (`#16845B` плашка с `SF` в Inter 700, белый).
- Справа wordmark "SAVFIN" 16/24/700 белый + «Wholesale» 12/16/400 `#8FE1C1`.

### 3.2 Current company switcher (72–120 px)

- Chip 216×36 с радиусом 8, фон `#1F3A32`, текст "ООО Афсона" 13/18/500.
- Chevron-down 16×16 справа.

### 3.3 Menu — items height 40 px, radius 8

Активный пункт — Dashboard — фон `#16845B` + левая граница 2 px `#22C58B`.

Группы с заголовками (uppercase, 11/16/600, `#8FE1C1`, letter-spacing 1):

**Dashboard** `●` (active)

**ПРОДАЖИ**
- Заказы `[48]` (bage серый)
- Накладные
- Клиенты
- Задолженность `[7]` danger badge
- Платежи
- Возвраты

**СКЛАД**
- Товары
- Категории
- Склады
- Приход
- Поставщики
- Перемещения
- Инвентаризация

**АГЕНТЫ**
- Торговые агенты
- Передача товаров
- Приём денег

**ФИНАНСЫ**
- Кассы и движение
- Расходы
- Отчёты

**НАСТРОЙКИ**
- Сотрудники
- Роли и доступы
- Подписка
- Настройки
- Audit Log

Внизу sidebar (fixed) — секция "Поддержка" с иконкой и ссылка "Помощь · docs".

Иконки Lucide 20×20, stroke 1.5, `currentColor`.

## 4. Header — top 56 px

Position: `left: 240; top: 0; width: 1680; height: 56;`
Background: `#FFFFFF` (`--surface`).
Border-bottom: 1 px `#E5E7EB`.

Содержимое слева направо:

1. Breadcrumb/title — `Dashboard` 16/24/600 `#0F172A`.
2. Разделитель (vertical rule 1 × 20 `#E5E7EB`).
3. **Warehouse switcher** — chip 180×36, "Склад: Основной", `#F3F4F6` фон.
4. Space (flex-grow).
5. **Global search** — input 320×36, placeholder "Поиск по накладным, клиентам, товарам", leading icon search 16, trailing hint `⌘K` 12/16 `#6B7280`.
6. **Notifications** — иконка-кнопка 36×36 с бейджем `3` danger.
7. **User menu** — avatar 32×32 (инициалы "АС" на `#DFF6EC`, текст `#16845B`), chevron-down.

## 5. Page title row — top 56 → 120

Padding: 24 px.
Левый блок:
- h1 "Главная" 24/32/700 `#0F172A`.
- caption под h1: "Понедельник, 13 декабря 2026 · 10:42" 13/18/400 `#6B7280`.

Правый блок (кнопки):
- Secondary 40 "Экспорт" + иконка download.
- **Primary 40 "+ Создать накладную"** — `#16845B` → `#1A9B6B` hover.

## 6. KPI row — top 120 → 232

4 карточки одинакового размера: ширина `(1656 - 3×24)/4 = 396` × высота 112.
Radius 16, shadow `--sh-1`, padding 20, фон `#FFFFFF`.

| # | Title (12/16/500 uppercase `#6B7280`) | Value (28/36/700 tnum `#0F172A`) | Delta | Icon |
|---|---------------------------------------|----------------------------------|-------|------|
| 1 | ВЫРУЧКА ЗА 30 ДНЕЙ | `248 500,00 TJS` | `+12,4 % к пред. периоду` success | trending-up |
| 2 | ДОЛГ КЛИЕНТОВ | `62 350,00 TJS` | `12 клиентов с просрочкой` danger-600 | wallet |
| 3 | ОСТАТОК ТОВАРОВ | `184 920,00 TJS` | `342 SKU · 7 низкий остаток` warning-600 | package |
| 4 | ПРИБЫЛЬ ЗА 30 ДНЕЙ | `71 240,00 TJS` | `маржа 28,7 %` success-600 | percent |

Валюта `TJS` — `--gray-500`, полупрозрачная.

## 7. Charts row — top 232 → 536 (304 px high)

Две карточки по горизонтали:

### 7.1 Левая — "Выручка и платежи за 30 дней" (1104 px width)

- Card radius 12, padding 20, фон `#FFFFFF`, shadow `--sh-1`.
- Title "Выручка и платежи" 16/24/600 + caption "Последние 30 дней".
- В правом верхнем углу — tabs: `30 дней` активен / `90 дней` / `Год`.
- График: two-series bar (Выручка `#16845B`) + line (Платежи `#1D4ED8`).
- Ось X: даты раз в 5 дней, 12/16 `#6B7280`.
- Ось Y: `0`, `20 000`, `40 000`, `60 000`, формат tnum с разделителем группы.
- Grid lines `#E5E7EB` горизонтальные, вертикальных нет.
- Легенда внизу центрирована.

### 7.2 Правая — "Долг по срокам" (528 px width)

- Donut chart.
- 4 сегмента:
  - 0–30 дней: `#22C58B` · `34 200,00 TJS` · 55 %
  - 31–60 дней: `#B45309` · `18 450,00 TJS` · 30 %
  - 61–90 дней: `#B91C1C` · `6 800,00 TJS` · 11 %
  - 90+ дней: `#7C2D12` · `2 900,00 TJS` · 4 %
- В центре — число `62 350` + подпись "TJS общий долг".

## 8. Lists row — top 536 → 1056

Три карточки по 1/3 ширины (528 × 496):

### 8.1 "Новые заказы" (левая)

Columns: "№" · "Клиент" · "Сумма" · "Статус".
Строк 6, последняя row-hover для демонстрации.
Данные-примеры:
- #2041 · Клиент 014 · `4 820,00 TJS` · Draft (gray badge)
- #2040 · Клиент 073 · `11 300,00 TJS` · Confirmed (brand-100 bg)
- #2039 · Клиент 022 · `2 450,00 TJS` · Confirmed
- #2038 · Клиент 005 · `8 970,00 TJS` · Draft
- #2037 · Клиент 048 · `15 240,00 TJS` · Confirmed
- #2036 · Клиент 011 · `6 100,00 TJS` · Fulfilled (success-50 bg)

Footer: ссылка "Все заказы →" справа `--brand-700`.

### 8.2 "Просроченные долги" (центральная)

Columns: "Клиент" · "Сумма" · "Дней".
- Клиент 073 · `18 400,00 TJS` · **94** days (danger badge)
- Клиент 041 · `12 950,00 TJS` · **67** days (warning)
- Клиент 019 · `8 220,00 TJS` · **43** days (warning)
- Клиент 008 · `6 100,00 TJS` · **31** days (warning)
- Клиент 052 · `4 820,00 TJS` · **28** days (gray)
- Клиент 029 · `2 950,00 TJS` · **12** days (gray)

### 8.3 "Низкий остаток" (правая)

Columns: "Товар" · "Остаток" · "Мин".
- Товар А-21 · 7 шт · 10 шт (danger)
- Товар B-04 · 12 шт · 20 шт (warning)
- Товар C-11 · 3 кг · 5 кг (danger)
- Товар D-06 · 18 упак · 25 упак (warning)
- Товар E-02 · 22 шт · 30 шт (warning)
- Товар F-19 · 9 л · 15 л (warning)

## 9. Arithmetic consistency (importantly reviewed)

Сходимость чисел (демо-данные, но согласованные между собой):

- Выручка = 248 500,00 TJS.
- Платежи поступившие за 30 дней = 186 150,00 TJS (из графика).
- Разница = **62 350,00 TJS** = Долг клиентов (KPI #2) ✅.
- Donut сумма: 34 200 + 18 450 + 6 800 + 2 900 = **62 350,00 TJS** ✅.
- Прибыль = Выручка 248 500 − COGS 177 260 = **71 240,00 TJS**.
- Маржа = 71 240 / 248 500 = **28,67 %** → округлено до 28,7 % ✅.
- Остаток по складу = 184 920,00 TJS (независимая метрика, не связанная с выручкой).
- 342 SKU · 7 низкий остаток — согласовано с §8.3 (6 строк показаны + 1 скрыт).

## 10. Adaptation to 1366 × 768

Файл: `crm-04-1366.png` для builder'a уже в плане; отдельно для dashboard создаётся в составе IMG-031 как «builder», но описание адаптации важно и здесь:

- Sidebar 240 → 64 (icon-only; чипы скрыты, tooltip при hover).
- Content area → 1302 px.
- KPI row: 4 карточки по `(1302-3×16)/4 = 313` × 100; шрифт value 24/32.
- Charts row: оба в одном столбце (друг под другом) или bar занимает 60 %, donut 40 %; высота 240 каждый.
- Lists row: только 2 карточки в ряд, 3-ю ("Низкий остаток") переносим под.
- Общая высота страницы ≥ 1250 (появляется vertical scroll — это нормально для low-end ноутбуков).

## 11. Typography & colour specs (recap)

- Family: Inter (fallback Noto Sans).
- Headings: `#0F172A`.
- Body: `#374151`.
- Muted: `#6B7280`.
- Money: tabular-nums, text `#0F172A`, валюта `TJS` в `#6B7280`.
- Primary accent: `#16845B` (brand-700) — кнопка "Создать накладную", активный sidebar item, bar в графике.
- Dark accent only at logo & active decorations: `#22C58B`.

## 12. Visual safety checks

- Все карточки имеют 1 px border `#E5E7EB` и/или shadow `--sh-1` — не оба одновременно.
- Числа выровнены по правому краю, если стоят в столбце "Сумма".
- Бейджи статусов и сроков используют только семантические цвета (success / warning / danger / info / gray), нет произвольных оттенков.
- Avatars инициалов должны иметь контраст text/bg ≥ 4.5:1.

## 13. Explicit NO list (для рендерера)

- Нет градиентов на карточках.
- Нет теней больше `--sh-2`.
- Нет декоративных иконок без смысла (например, фоновых паттернов).
- Нет emoji.
- Нет логотипов реальных брендов.
- Нет реальных ФИО/телефонов клиентов — только «Клиент NNN».
- Нет анимации (это PNG).
- Нет watermark.

## 14. Deliverable checklist

- [ ] Файл `docs/mockups/phase-05/crm-01-dashboard.png` 1920×1080, sRGB, < 500 KB.
- [ ] Числа в карточках и в графиках согласованы (§9).
- [ ] Шрифт Inter использован повсеместно; таджикская проверка — не требуется для A-01.
- [ ] Контраст текста к фону ≥ 4.5:1 (body), ≥ 7:1 (money).
- [ ] Sidebar, header и page-title совпадают с §3–5.
- [ ] Владельцем принят и помечен `FINAL` в MOCKUP-REGISTRY.

---

## 15. Image-generation prompt (English, standalone)

Этот prompt — автономный. UI-текст остаётся на русском языке; prompt описывает его для рендерера.

```
Produce a professional, high-fidelity screenshot mockup of a SaaS wholesale-CRM dashboard page, exactly 1920 by 1080 pixels, PNG, light theme, sRGB, no extra elements outside the frame.

Overall style: premium enterprise B2B SaaS, clean, modern, airy but information-dense, flat design, no gradients, no 3D effects, no stock-photo illustrations, no emojis. Use the Inter font family throughout (fall back to a similar sans-serif if unavailable), with tabular numerals for all money values. Follow WCAG 2.1 AA contrast. The page background is #F4F6F9; cards are #FFFFFF with 1px border #E5E7EB and a very subtle drop shadow (0 1px 2px rgba(15,23,42,.06)).

LEFT SIDEBAR — 240 pixels wide, full height, background #142B25, white text.
- At the top: a 40x40 rounded-square logo mark with "SF" monogram in white on #16845B, and the brand wordmark "SAVFIN" (white, bold) with a muted "Wholesale" caption (#8FE1C1) next to it.
- Below the logo, a company switcher chip reading "ООО Афсона" with a down-chevron.
- A vertical menu with grouped sections. Group titles are small uppercase labels in muted green (#8FE1C1).
    Groups and items (in Russian):
      • "Dashboard" (this item is the active one — background #16845B, left 2px accent bar #22C58B)
      • "ПРОДАЖИ": Заказы (grey badge "48"), Накладные, Клиенты, Задолженность (red badge "7"), Платежи, Возвраты
      • "СКЛАД": Товары, Категории, Склады, Приход, Поставщики, Перемещения, Инвентаризация
      • "АГЕНТЫ": Торговые агенты, Передача товаров, Приём денег
      • "ФИНАНСЫ": Кассы и движение, Расходы, Отчёты
      • "НАСТРОЙКИ": Сотрудники, Роли и доступы, Подписка, Настройки, Audit Log
  All menu items are 40px tall with 20x20 line icons on the left (Lucide-style, stroke 1.5).

TOP HEADER — 56 pixels tall, white background, 1px #E5E7EB bottom border, starting right of the sidebar and spanning the remaining 1680 pixels.
Contents from left to right: page title "Dashboard" in dark 16/600; a vertical divider; a warehouse switcher chip "Склад: Основной" with chevron; flexible space; a global search input (320 wide) with placeholder "Поиск по накладным, клиентам, товарам" and a trailing "⌘K" hint; a bell notifications button with a red badge "3"; a user avatar with initials "АС" on soft green.

PAGE TITLE ROW — just below the header. Left side: a large heading "Главная" with a sub-caption "Понедельник, 13 декабря 2026 · 10:42". Right side: a secondary button "Экспорт" with a download icon and a primary green button "+ Создать накладную" (background #16845B, white text).

KPI ROW — four equal cards side by side, each 396x112, white, radius 16, soft shadow. For each card: a small uppercase label on top, a large tabular number below, and a delta sub-caption.
  1. "ВЫРУЧКА ЗА 30 ДНЕЙ" · "248 500,00 TJS" · "+12,4 % к пред. периоду" (green trend icon)
  2. "ДОЛГ КЛИЕНТОВ" · "62 350,00 TJS" · "12 клиентов с просрочкой" (red text)
  3. "ОСТАТОК ТОВАРОВ" · "184 920,00 TJS" · "342 SKU · 7 низкий остаток" (amber)
  4. "ПРИБЫЛЬ ЗА 30 ДНЕЙ" · "71 240,00 TJS" · "маржа 28,7 %" (green)
The currency "TJS" appears in muted grey next to each amount.

CHARTS ROW — two cards side by side.
  LEFT CARD, roughly 2/3 width: title "Выручка и платежи" with a small caption "Последние 30 дней"; in the top-right corner, three tabs "30 дней | 90 дней | Год" (first tab active). The chart is a combined bar (series "Выручка" in #16845B) and line (series "Платежи" in #1D4ED8) over 30 daily points. Y-axis labels "0", "20 000", "40 000", "60 000" with thousand separator space. X-axis labels at intervals of five days. Light horizontal grid lines #E5E7EB. A small legend at the bottom.
  RIGHT CARD, roughly 1/3 width: title "Долг по срокам". A donut chart with four segments: 0–30 days 55% in #22C58B, 31–60 days 30% in #B45309, 61–90 days 11% in #B91C1C, 90+ days 4% in #7C2D12. In the center of the donut, a large number "62 350" and a sub-label "TJS общий долг". A legend to the right listing each bucket with its amount.

THREE-COLUMN LISTS ROW at the bottom — three white cards of equal width, each with a title and a compact table of six rows:
  1) "Новые заказы" — columns: №, Клиент, Сумма, Статус. Example rows: "#2041 · Клиент 014 · 4 820,00 TJS · Draft (grey badge)", "#2040 · Клиент 073 · 11 300,00 TJS · Confirmed (soft-green badge)", "#2039 · Клиент 022 · 2 450,00 TJS · Confirmed", "#2038 · Клиент 005 · 8 970,00 TJS · Draft", "#2037 · Клиент 048 · 15 240,00 TJS · Confirmed", "#2036 · Клиент 011 · 6 100,00 TJS · Fulfilled (green badge)". Bottom-right link "Все заказы →" in #16845B.
  2) "Просроченные долги" — columns: Клиент, Сумма, Дней. Rows: "Клиент 073 · 18 400,00 TJS · 94 (red badge)", "Клиент 041 · 12 950,00 TJS · 67 (amber)", "Клиент 019 · 8 220,00 TJS · 43 (amber)", "Клиент 008 · 6 100,00 TJS · 31 (amber)", "Клиент 052 · 4 820,00 TJS · 28 (grey)", "Клиент 029 · 2 950,00 TJS · 12 (grey)".
  3) "Низкий остаток" — columns: Товар, Остаток, Мин. Rows: "Товар А-21 · 7 шт · 10 шт (red)", "Товар B-04 · 12 шт · 20 шт (amber)", "Товар C-11 · 3 кг · 5 кг (red)", "Товар D-06 · 18 упак · 25 упак (amber)", "Товар E-02 · 22 шт · 30 шт (amber)", "Товар F-19 · 9 л · 15 л (amber)".

STRICT CONSTRAINTS:
- Render all UI strings exactly as given, in Russian, with the exact spelling and spacing above. Do not translate, abbreviate, or substitute characters.
- All amounts use a space as the thousands separator and a comma as the decimal separator.
- Use ONLY these colours: background #F4F6F9, surface #FFFFFF, sidebar #142B25, primary #16845B, hover #1A9B6B, accent #22C58B, success #15803D, success soft #DCFCE7, warning #B45309, warning soft #FEF3C7, danger #B91C1C, danger soft #FEE2E2, info #1D4ED8, text primary #0F172A, text secondary #374151, muted #6B7280, border #E5E7EB, soft-brand #DFF6EC.
- No photographs. No user avatars other than initials "АС" on a soft green chip.
- No logos of real companies or any third-party brand marks.
- No decorative background patterns. No shadows stronger than 0 2px 8px rgba(15,23,42,.08).
- No emoji anywhere.
- No watermark, no border frame, no device mock-up (do not place it inside a laptop or monitor frame).
- The dashboard must be the full image — edge-to-edge, 1920x1080.
```

## 16. Still requires owner approval (decisions NOT auto-accepted)

Эти решения пока **PROPOSED**, они **не** приняты автоматически этим ТЗ. Phase 05.1 оставляет их на подпись владельца:

1. **D-OWNER-01 (Dashboard default period = 30 дней).** В ТЗ используется "Последние 30 дней" как первичная вкладка. Альтернатива — 7 или 90.
2. **D-OWNER-02 (Donut сегментация долга 0–30 / 31–60 / 61–90 / 90+).** В бизнес-логике (`SALES-AND-DEBT-LOGIC`) явный aging bucket ещё не зафиксирован.
3. **D-OWNER-03 (Валюта по умолчанию: TJS).** Согласно D-003 — принято. Phase 05.1 использует TJS без переспроса; но если планируется мультивалютный плацдарм — надо решать.
4. **D-OWNER-04 (Отображение "маржи %" на Dashboard).** Открывает маржу всем ролям с `reports.view`; альтернатива — ограничить owner/admin.
5. **D-OWNER-05 (Вывод "7 низкий остаток" KPI).** Порог "низкий" определяется по `min_stock` per product — поля ещё нет в текущих 18 миграциях; его добавление планируется в Phase 06 (`products.min_stock` nullable).
6. **D-OWNER-06 (Dashboard показывает номер версии платформы в sidebar footer).** В ТЗ не включено; возможно для Phase 06.
7. **D-OWNER-07 (Браузерная авторизация на мобильных).** См. §17 ниже.

Phase 05 **не** начинает рендер до того, как эти пункты закрыты или явно помечены "defer к Phase 06".

## 17. Mobile redirect × web auth — проверка противоречия

Вопрос: мобильный redirect из CRM → Mini App противоречит ли возможности обычного веб-входа?

Ответ: **нет**, если смотреть по текущим правилам.

- Публичные маркетинговые страницы (`/`, `/features`, `/pricing`, `/signup`, `/login`) **открываются** на любом размере. Mobile redirect применяется только к **аутентифицированному CRM** (`/dashboard` и далее).
- Пользователь с мобильного браузера может: (а) открыть сайт, (б) залогиниться в `/login`, (в) быть переадресован на `/dashboard`. **На этапе (в)** CRM даёт баннер "Для продаж на ходу используйте Mini App" с двумя кнопками: "Открыть Mini App" и "**Продолжить в веб-версии**". Веб-версия даёт **read-only** Dashboard (без форм). Только активные операции (создание, оплата) блокируются с рекомендацией.

Это зафиксировано в [RESPONSIVE-STRATEGY §1](RESPONSIVE-STRATEGY.md), но формулировка «redirect» была слишком жёсткой — следует уточнить как «soft redirect + баннер», без принудительной переадресации. **Правка документации** в Phase 05.1 (ниже).

### Патч формулировки

В `docs/RESPONSIVE-STRATEGY.md` §1 заменить «redirect to Mini App» → «read-only + banner "Открыть Mini App" / "Продолжить в веб-версии"».

Это сделано в этом ТЗ, но сам файл будет отредактирован в отдельном шаге, если владелец подтвердит формулировку.

## 18. Acceptance

Mockup IMG-001 принимается, если:

1. §9 арифметика совпадает.
2. §§3–8 присутствуют с правильной иерархией.
3. Шрифт Inter, палитра строго из §11.
4. Нет элементов из §13.
5. Текст Ru без ошибок.
6. Файл строго 1920×1080, < 500 KB.
