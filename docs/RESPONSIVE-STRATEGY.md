# RESPONSIVE STRATEGY

Правила адаптации интерфейсов по размерам экранов. Опирается на breakpoints из [DESIGN-TOKENS.md](DESIGN-TOKENS.md) §6.

---

## 1. Surface × viewport matrix

| Surface | xs <480 | sm 480–767 | md 768–1023 | lg 1024–1365 | xl 1366–1919 | 2xl ≥1920 |
|---------|---------|------------|-------------|--------------|--------------|-----------|
| CRM     | redirect to Mini App | redirect to Mini App | compact table, drawer nav | full | full (**target**) | full (**target**, wider cards) |
| Mini App | **target** | **target** | n/a | n/a | n/a | n/a |
| Super Admin | n/a | n/a | compact, warn "best on desktop" | full | full | full |
| Marketing | full | full | full | full | full | full |

CRM на телефоне: только read-only Dashboard + редирект в Mini App с подсказкой "Для продаж на ходу используйте Mini App".

## 2. Grid

12-column fluid grid, gutter 24 px (md+), 16 px (sm), 12 px (xs). Max container width:

| Breakpoint | Max width |
|------------|-----------|
| md | 720 |
| lg | 960 |
| xl | 1280 |
| 2xl | 1536 |

Marketing hero — full-bleed 100 vw.

## 3. Sidebar behaviour

- `≥ 1024`: raised sidebar persists; user can collapse to 64 px (icon-only).
- `768–1023`: sidebar свёрнут по умолчанию.
- `< 768`: sidebar скрыт; drawer по burger.

## 4. Data tables

| Viewport | Behaviour |
|----------|-----------|
| ≥ 1024 | Full columns; sticky header; fixed actions column |
| 768–1023 | Secondary columns скрыты за expandable row; sort/filter в toolbar |
| < 768 | Card list instead of table: каждый row рендерится в карточку с title + key fields + swipe-actions (edit, delete) |

## 5. Forms

- `≥ 1024`: two-column form; labels слева.
- `768–1023`: single-column; labels сверху.
- `< 768`: single-column; поля full-width; submit — sticky bottom bar.

## 6. Modals vs sheets

| Viewport | Overlay type |
|----------|--------------|
| ≥ 768 | Modal centered |
| < 768 | Bottom-sheet (slide-up), drag-handle |

## 7. Mini App specifics

- Viewport: `env(safe-area-inset-top/bottom/left/right)`.
- Telegram sends `viewportHeight` / `viewportStableHeight` — компоненты используют стабильную высоту для sticky элементов.
- Keyboard-aware: input `scrollIntoView` на focus + bottom bar подъём через `visualViewport` API.
- Theme auto-follow: `Telegram.WebApp.themeParams` → токены переопределяются динамически.
- BackButton: `Telegram.WebApp.BackButton` показывается на всех экранах кроме M-01/M-02.
- MainButton: primary CTA на M-03, M-04, M-05, M-09.

## 8. CRM target resolutions

Два якоря:

- **1366×768** (ноутбук, low-end Windows). Sidebar 240, content ≥ 1072 px. Таблица на 8 колонок без скролла.
- **1920×1080** (desktop). Sidebar 240, content ≥ 1680 px. KPI cards 4 в ряд с gap 24.

Проверка каждого экрана на оба якоря.

## 9. Touch targets

- Минимум 44×44 на touch viewports.
- На Mini App — 48×48 primary, 44×44 secondary.
- Расстояние между clickable элементами ≥ 8 px.

## 10. Images & assets

- Все статические изображения — WebP + PNG fallback.
- Retina: `srcset` 1× / 2×.
- Иллюстрации пустых состояний — inline SVG (лёгкие, с currentColor).

## 11. Print styles

- Экраны с действием "Печать" (A-03, A-04 detail) имеют `@media print` CSS: hide sidebar/header/actions, развернуть таблицы, повернуть на portrait.
- Используется стандартный Chrome print → PDF; никакой внешний print-сервис.

## 12. Edge cases

- **Offline в Mini App:** показываем баннер "Нет сети. Операция не подтверждена." — кнопка Submit заблокирована до восстановления. **Никогда не "фейкаем" success.** (UX-safety, D-040).
- **Ultra-wide (> 2xl):** контейнер не растягивается больше 1680, лишнее — gutter.
- **Short viewport (< 600 h):** sticky header скрывается при scroll-down, появляется при scroll-up.
- **High-zoom (200 %):** всё остаётся функциональным; сетка свалится к `md`.

## 13. Testing matrix (for Phase 16)

| Device | Viewport | Surface |
|--------|----------|---------|
| iPhone 13 Mini | 375×812 | Mini App |
| iPhone 14 Pro | 393×852 | Mini App |
| Samsung A54 | 360×800 | Mini App |
| iPad | 768×1024 | CRM compact |
| MacBook 13 | 1366×768 | CRM full |
| 24" monitor | 1920×1080 | CRM wide |
| 27" monitor | 2560×1440 | CRM wide |
