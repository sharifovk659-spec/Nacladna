# NAVIGATION MAP

Информационная архитектура четырёх поверхностей. Упорядочено слева-направо = сверху-вниз в sidebar / bottom nav / main nav.

---

## 1. Web CRM sidebar

```
Dashboard              (A-01)

── Продажи ──
  Заказы               (A-02)
  Накладные            (A-03)
  Клиенты              (A-05)
  Задолженность        (A-07)
  Платежи              (A-08)
  Возвраты             (A-16)

── Склад ──
  Товары               (A-09)
  Категории            (A-10)
  Склады               (A-11)
  Приход               (A-12)
  Поставщики           (A-17)
  Перемещения          (A-14)
  Инвентаризация       (A-15)
  Закупки              (A-13)

── Агенты ──
  Торговые агенты      (A-18)
  Передача товаров     (A-19)
  Приём / Передача     (A-20)

── Финансы ──
  Кассы и движение     (A-21)
  Расходы              (A-22)
  Отчёты               (A-23)

── Настройки ──
  Сотрудники           (A-24)
  Роли и доступы       (A-25)
  Подписка             (A-26)
  Настройки            (A-27)
  Audit Log            (A-28)
```

Collapse rules: пункты, для которых у пользователя нет ни одного permission в группе, группа скрывается целиком.

Горячие клавиши (CRM):
- `G then D` — Dashboard
- `G then I` — Накладные
- `G then C` — Клиенты
- `G then P` — Платежи
- `N` — новая накладная
- `Cmd/Ctrl + K` — глобальный поиск

## 2. Web CRM header

```
[CompanySwitcher] [WarehouseSwitcher]      [Search]  [Notifications] [UserMenu]
```

- Company switcher скрыт, если у юзера одна компания.
- Warehouse switcher видим только на экранах, где актуален контекст склада (A-02, A-03, A-04, A-09, A-12, A-14, A-15, A-19, A-20).
- Notifications → drawer с последними 50 уведомлениями.
- UserMenu: Profile, Switch theme, Density, Language, Logout.

## 3. Mini App bottom nav

### Owner

```
[Home] [Clients] [+ Create] [Products] [Profile]
  M-01   M-06      overlay    M-07     Profile
```

### Agent

```
[Home] [Clients] [+ Create] [Cash] [Profile]
  M-02   M-06      overlay   M-08    Profile
```

`+ Create` открывает bottom-sheet: `Накладная`, `Платёж`, `Передача денег`.

Telegram BackButton:
- На M-01/M-02 — закрывает TMA.
- На всех других — возвращает на предыдущий.

MainButton (Telegram):
- M-03/M-04/M-05 primary action.

## 4. Super Admin sidebar

```
Dashboard              (SA-01)

── Tenants ──
  Компании             (SA-02)
  Пользователи         (SA-03)

── Billing ──
  Тарифы               (SA-04)
  Подписки             (SA-05)
  Платежи              (SA-06)

── Observability ──
  Статистика           (SA-07)
  Системные логи       (SA-08)

── Platform ──
  Поддержка            (SA-09)
  Настройки платформы  (SA-10)
```

Цвет шапки sidebar: `--brand-900` (на оттенок темнее CRM), чтобы было ясно "это админка платформы".

## 5. Marketing site top-nav

```
[Logo]        Возможности  Тарифы  Mini App  Демо        [Войти] [Попробовать]
                                                            CTA  primary
```

Mobile: гамбургер drawer справа.

Sticky header с прозрачностью → белым фоном при прокрутке > 40 px.

## 6. Deep-links / routes

| Route | Screen | Protected? |
|-------|--------|------------|
| `/` | W-01 | public |
| `/features` | W-02 | public |
| `/pricing` | W-06 | public |
| `/signup` | W-08 | public |
| `/login` | — | public |
| `/dashboard` | A-01 | yes |
| `/invoices` | A-03 | `invoices.view` |
| `/invoices/new` | A-04 | `invoices.create` |
| `/invoices/{id}` | A-04 detail | `invoices.view` |
| `/clients` | A-05 | `clients.view` |
| `/clients/{id}` | A-06 | `clients.view` |
| `/products` | A-09 | `products.view` |
| `/finance/cash` | A-21 | `finance.cash` |
| `/reports` | A-23 | `reports.view` |
| `/settings` | A-27 | `settings.manage` |
| `/admin` | SA-01 | super-admin |
| `/mini-app` | M-01/M-02 | Telegram init |

## 7. Context propagation

- `?company={id}&warehouse={id}` в URL — для shareable ссылок внутри компании.
- При восстановлении сессии: последний выбранный warehouse persists в `users.preferences.last_warehouse_id`.
- Super Admin открывает tenant's Super Admin pane — **не** CRM тенанта (D-012 impersonation OFF).
