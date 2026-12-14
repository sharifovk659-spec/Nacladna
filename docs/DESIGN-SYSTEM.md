# DESIGN SYSTEM — SAVFIN Wholesale

Единая визуальная и взаимодействующая система для четырёх поверхностей продукта: **Web CRM**, **Telegram Mini App**, **Super Admin**, **Marketing Website**. Внутреннее имя — SAVFIN Wholesale; публичное — Nakladna Cloud (переименование — Phase 14).

Этот документ — верхний уровень. Детали: [DESIGN-TOKENS.md](DESIGN-TOKENS.md), [UI-COMPONENTS.md](UI-COMPONENTS.md), [UI-SCREENS.md](UI-SCREENS.md), [NAVIGATION-MAP.md](NAVIGATION-MAP.md), [RESPONSIVE-STRATEGY.md](RESPONSIVE-STRATEGY.md), [UX-FLOWS.md](UX-FLOWS.md), [IMAGE-MOCKUP-PLAN.md](IMAGE-MOCKUP-PLAN.md).

---

## 1. Design principles

1. **Clarity over cleverness.** Числа читаются с первого взгляда. Деньги, долг, остаток, прибыль не смешиваются визуально.
2. **Density without crowding.** Enterprise-плотность: 12/14 px базы, но с air между блоками ≥ 16 px.
3. **One truth per number.** Одно и то же значение (например, `debt_amount`) выводится одним типом бейджа/цвета во всём продукте.
4. **No cosmetic colour.** Цвет несёт семантику (success, warning, danger, info, neutral). Primary используется только для действия пользователя, не для декора.
5. **Keyboard-first on web; thumb-first on mobile.** Desktop: все основные действия имеют горячую клавишу. Mobile: нижняя 1/3 экрана — зона действия.
6. **Reversibility visible.** Операция, которую нельзя отменить, выделена; подтверждение требуется только для необратимых.
7. **Brand neutral until Phase 14.** Логотип и домен — placeholders; стиль может быть унаследован маркетинг-сайтом без слома.

## 2. Surfaces & scope

| Поверхность | Primary device | Вход | Navigation pattern |
|-------------|----------------|------|--------------------|
| Web CRM | Desktop 1366×768 и 1920×1080 | `/dashboard` после login | Sidebar + top bar |
| Mini App | Mobile 360–430 px | Telegram WebApp | Bottom nav + context header |
| Super Admin | Desktop 1366×768 | `/admin` | Отдельный sidebar (другой цвет шапки) |
| Marketing | Любой | `/` (публичный домен) | Top nav + sticky CTA |

Общий Design Token слой; каждая поверхность имеет свой compositional preset (plot, mini, admin, marketing), но не свою палитру.

## 3. Brand identity (placeholder)

- **Name:** SAVFIN Wholesale
- **Mark:** монограмма «SF» в квадрате 40×40 с радиусом 10; на светлом — `--primary-700` на белом; на тёмном — белый на `--primary-700`.
- **Wordmark:** Inter 700, трекинг −1 %.
- **Favicon:** 32×32 версия монограммы.

До Phase 14 это все внутренние placeholder'ы. Не вводить в реальный продакшн.

## 4. Light & Dark themes

Обе темы обязательны и равнозначны. Super Admin и Mini App по умолчанию следуют теме устройства/Telegram; Web CRM — пользователь выбирает (persist в `users.preferences.theme`).

Контраст: **WCAG 2.1 AA** минимум для body text (`4.5:1`), **AAA** для чисел в финансовых отчётах (`7:1`).

## 5. Languages

Русский и таджикский. Все строки — через ключи; никаких жёстко прошитых надписей в компонентах. Шрифт Inter покрывает кириллицу и таджикские символы (ҷ, ғ, ҳ, қ, ӯ, ӣ).

Длина строк в таджикском может быть на 15–20 % больше русской — layout компонентов всегда предусматривает эту headroom.

## 6. Accessibility

- Focus ring 2 px `--accent-500` на всех интерактивах.
- `tabindex` логический, визуальный порядок = DOM-порядок.
- Контраст иконок к фону ≥ 3:1.
- Все формы — `aria-label` + видимый `<label>`.
- Клавиатурные escape: `Esc` закрывает modal/drawer; `Enter` подтверждает primary; `Cmd/Ctrl+S` сохраняет.

## 7. Motion

- Длительности: 120 ms (micro), 200 ms (standard), 320 ms (large).
- Easing: `cubic-bezier(0.2, 0, 0, 1)` стандарт.
- Нет анимации у чисел — они появляются мгновенно, чтобы бухгалтер не ждал.
- `prefers-reduced-motion` — все анимации до 0.

## 8. Visual safety for money

Числа, выражающие деньги, рендерятся **tabular-nums**, с валютой `TJS` в сером оттенке. Долг клиента — красный фон бейджа; положительный баланс — зелёный; нулевой — серый.

Финансовые таблицы всегда правый-align по числовой колонке, moneys — `monospace`-tnum.

## 9. Governance

- Любое изменение токена или компонента регистрируется как решение (`D-NNN`).
- Никаких локальных цветов внутри модулей; всё — через CSS custom properties `--color-*`, `--space-*`, `--radius-*`.
- Phase 06+ при реализации проверяется автолинтером (StyleLint правило `declaration-property-value-allowed-list` для `color:`/`background:`).

## 10. Deliverables summary

| Documentation | Status Phase 04 |
|---------------|-----------------|
| DESIGN-SYSTEM.md | ✅ this file |
| DESIGN-TOKENS.md | ✅ |
| UI-COMPONENTS.md | ✅ |
| UI-SCREENS.md | ✅ |
| NAVIGATION-MAP.md | ✅ |
| RESPONSIVE-STRATEGY.md | ✅ |
| UX-FLOWS.md | ✅ |
| IMAGE-MOCKUP-PLAN.md | ✅ (Phase 05 input) |
