# UI COMPONENTS

Каталог компонентов SAVFIN Design System. Каждый компонент: **назначение → варианты → размеры → состояния → responsive → accessibility**. Все числовые значения — через токены из [DESIGN-TOKENS.md](DESIGN-TOKENS.md).

Легенда состояний: `default | hover | active | focus | disabled | loading | error`.

---

## 1. Navigation

### 1.1 Sidebar (CRM, Super Admin)

- Ширина: 240 px раскрытый, 64 px свёрнутый. Collapsible.
- Фон: `--brand-800`; текст: `#E6EDEB`; активный пункт: `--brand-700` подложкой + `--brand-500` 2 px left border.
- Разделы с иконкой 20×20 + текст 14/20; при свёрнутом только иконка с tooltip.
- Группировка: "Операции", "Склад", "Финансы", "Настройки" (см. NAVIGATION-MAP).
- Responsive: ≥ 1024 — sidebar; `<1024` — скрыт, открывается drawer по burger.
- a11y: `<nav aria-label="Primary">`, пункты — `<a>` с `aria-current="page"`.

### 1.2 Header (CRM, Super Admin)

- Высота: 56 px.
- Содержимое: company switcher | warehouse switcher | global search | notifications | user menu.
- Фон: `--surface`; граница snizu: `--gray-200`.
- Sticky `--z-sticky`.

### 1.3 Bottom nav (Mini App)

- Высота: 64 px + safe-area-inset-bottom.
- 5 слотов: Главная / Клиенты / + / Товары / Профиль (владелец) или Главная / Клиенты / + / Касса / Профиль (агент).
- Центральный "+" — большая кнопка 56×56 для нового заказа/накладной/платежа.
- Active: `--brand-700` иконка + подпись; inactive: `--gray-500`.
- Фон: `--surface` + граница сверху `--gray-200`.

## 2. Buttons

Variants: `primary | secondary | ghost | danger | link`.

Sizes: `sm` 32 px / `md` 40 px / `lg` 48 px.

| Variant | Default | Hover | Active | Disabled |
|---------|---------|-------|--------|----------|
| primary | bg `--brand-700`, text white | bg `--brand-600` | bg `--brand-800` | bg `--disabled-bg`, text `--disabled-fg` |
| secondary | bg `--surface`, border `--gray-300`, text `--gray-900` | bg `--gray-50` | bg `--gray-100` | — |
| ghost | transparent, text `--gray-700` | bg `--gray-50` | — | — |
| danger | bg `--danger-600`, text white | darken 5 % | — | — |
| link | text `--brand-700`, underline on hover | — | — | — |

- Radius `--r-md`, padding `--s-2 --s-4` (md).
- Иконка-only кнопка: квадрат равной высоты; `aria-label` обязателен.
- `loading`: spinner 16 px слева, текст сохраняется; клики заблокированы; **защита от двойного нажатия** (`disabled` на 1-й клик).

## 3. Inputs

### 3.1 Text / Number / Email / Password

- Высота: `md` 40, `lg` 48.
- Padding `--s-3`. Border `1px --gray-300`, focus `--brand-500`.
- Error: border `--danger-600`, helper text под полем.
- Variants: `with-leading-icon`, `with-trailing-action`, `with-prefix` (например, `TJS`).
- Number: `tnum`, `inputmode="decimal"`, двуязычная интерпретация запятой и точки.

### 3.2 Select / Autocomplete

- Триггер — как текстовое поле + chevron.
- Open panel `--z-dropdown`, max-height 320, scroll, multi-select с чипами.
- Клавиатура: `↑/↓` навигация, `Enter` выбор, `Esc` закрытие, набирать для фильтрации.
- Server-side search при наборе ≥ 2 символа, debounce 200 ms.

### 3.3 Search

- Размер `lg`, icon leading, placeholder "Поиск по накладным, клиентам, товарам".
- Global: `Cmd/Ctrl + K` открывает палитру.
- Результаты сгруппированы (Клиент, Накладная, Товар, Платёж).

### 3.4 Filters (bar)

- Горизонтальная лента чипов. Каждый чип — `label: value ×`. Добавление: `+ Фильтр` → dropdown с полями.
- Сохранение фильтров в URL query.

## 4. Data table

- Row height 48 (comfy) / 40 (compact).
- Sticky header, sticky first column опционально.
- Колонки с числом: `tnum`, правый align.
- Row hover: `--gray-100`. Selected: `--brand-50` left border `--brand-500`.
- Actions column fixed right.
- Пагинация под таблицей (см. 4.1). Empty state внутри таблицы.
- Sort: индикатор стрелки, server-side sort приоритет.
- Bulk-select: checkbox col + batch bar появляется сверху при выборе.

### 4.1 Pagination

- Форма: `‹ 1 2 3 … 12 ›` + `Строк на странице: 25/50/100`.
- Клавиатура: `←/→` при фокусе.

## 5. Cards

### 5.1 KPI Card

- Высота 112, padding `--s-5`, radius `--r-xl`.
- Структура: подпись 12 / 16 → число 28 / 36 (tnum) → дельта (`+8% vs прошлая неделя`, цвет success/danger).
- На dashboard — 4 карточки в ряд (desktop) / 2 (tablet) / 1 (mobile).

### 5.2 Regular card

- Padding `--s-4..5`, shadow `--sh-1`, border `1px --gray-200`.
- Section header сверху (title + optional actions).

## 6. Charts

- Библиотека: Recharts (CRM) или Lightweight SVG renderer (Mini App).
- Типы: line (тренды), bar (периоды), donut (доли), sparkline (KPI).
- Цвета серий — из специальной "data-viz palette" (6 категорий): `#16845B, #1D4ED8, #B45309, #B91C1C, #7C3AED, #0891B2`. Монохромные варианты для печати.
- Оси: `tnum`; подписи — `text-xs --gray-600`.
- Tooltip: карточка `--surface` + `--sh-2`.

## 7. Badges

- Радиус `--r-full`, padding `2 8`, `text-xs`.
- Семантика:
  - PAID → success-50 bg / success-600 text
  - PARTIAL → warning
  - OVERDUE → danger
  - DRAFT → gray
  - CONFIRMED → brand-100 / brand-700

## 8. Tabs

- Underline style: active tab имеет `--brand-700` подчёркивание 2 px.
- Клавиатура: `←/→` переключение, `Home/End`.
- На mobile: scrollable horizontal.

## 9. Modals

- Overlay `rgba(15,23,42,.5)`, `--z-modal`.
- Max-width по размеру: `sm` 400 / `md` 560 / `lg` 800.
- Структура: Header (title + close) → body → footer (Cancel + Primary).
- Primary не активен до валидности формы.
- `Esc` закрывает; outside click закрывает только при чистой форме (иначе warn "Несохранённые изменения").

## 10. Drawer

- Side panel 400 px (desktop), full screen (mobile).
- Для большого контента (карточка клиента, накладная builder).
- Внутри — вложенная навигация tabs.

## 11. Dropdown / Menu

- `--z-dropdown`.
- Max-width 280, padding `--s-2`.
- Item: 40 px row, icon + label + optional shortcut hint right.
- Separator: `--gray-200`.

## 12. Toast

- Позиция: bottom-right (desktop), top (mobile).
- Длительность: 4 s (info), 6 s (error), ∞ (critical confirm).
- Варианты: success / info / warning / error.
- Содержит icon + title + optional action link + close.

## 13. Date picker

- Single-date / range.
- Поддержка клавиатуры (`Enter` выбор, `←/→` день, `↑/↓` неделя).
- Локализованный календарь (ru/tj); неделя начинается с понедельника.
- Shortcut: "Сегодня", "Вчера", "7 дней", "Этот месяц", "Прошлый месяц".

## 14. File upload

- Dropzone 160 px height, dashed border `--gray-300`, hover `--brand-500`.
- Progress bar inline; error — ссылка на retry.
- Accept: `image/*,.pdf` по умолчанию; override на экране.
- Max size визуально показан.

## 15. State components

### 15.1 Empty state

- Иллюстрация 120 × 120 (plain SVG), заголовок h3, описание 14/20, CTA primary.
- Текст конкретный: "У этого клиента нет накладных" + CTA "Создать накладную".

### 15.2 Loading state

- Skeleton: `--gray-100` блоки с shimmer.
- Для таблицы — 6 строк скелета.
- Для KPI — прямоугольник 28 × 120.

### 15.3 Error state

- Иконка warning + заголовок + описание + CTA "Повторить".

## 16. Confirmation dialog

- Для необратимых операций (удалить клиента, откатить платёж, подтвердить закрытие дня).
- Дополнительно requires typing: пользователь вводит "УДАЛИТЬ" для критичных действий.
- Primary → danger variant.

## 17. Domain components

### 17.1 Invoice builder

- Две колонки (desktop): слева — выбор клиента, склада, товаров; справа — итог.
- Таблица строк: product selector + qty + price + discount + sum.
- Поле "Скидка" на уровне документа (процент или сумма; взаимоисключающие).
- Итоги: `Сумма`, `Скидка`, `К оплате`, `Задолженность`.
- Actions: `Сохранить черновик`, `Подтвердить`, `Подтвердить и напечатать`, `Подтвердить и отправить`.
- Защита: кнопка `Подтвердить` отключается на 2 с после первого клика + идёт с `Idempotency-Key` header.

### 17.2 Product selector

- Overlay-search с клавиатурной навигацией.
- Отображает: название, остаток (с цветом), цена, единица.
- Если `stock = 0` — элемент выделен danger, но выбираем, если включена опция "позволить резерв" (нет; D-008 запрещает negative stock).

### 17.3 Payment form

- Поля: Клиент → привязка к накладной (или свободный платёж → аванс) → Сумма → Касса → Дата → Комментарий.
- Overpay warning: если сумма > debt → "Остаток пойдёт в аванс клиента".
- `Idempotency-Key` обязательна.

### 17.4 Debt summary (customer card block)

- Строки: Накладная X → Долг Y → Срок Z, с цветом по срокам (overdue → danger).
- Кнопка "Погасить" открывает payment form предзаполненной.

### 17.5 Mobile action panel (Mini App)

- Нижняя фиксированная панель с основным действием и вспомогательной иконкой.
- При открытой виртуальной клавиатуре — панель поднимается вместе с клавиатурой (`env(keyboard-inset-height)` fallback — JS).

## 18. Component inventory (count)

| Group | Count |
|-------|-------|
| Navigation | 3 |
| Buttons & links | 5 вариантов |
| Form controls | 7 |
| Data display | 7 (table, pagination, cards, KPI, charts, badges, tabs) |
| Overlays | 5 (modal, drawer, dropdown, toast, tooltip) |
| Pickers | 2 (date, file) |
| State | 3 (empty, loading, error) |
| Confirmation | 1 |
| Domain | 5 (invoice builder, product selector, payment form, debt summary, mobile action panel) |

**Итого спецификаций: 30 компонентов.**
