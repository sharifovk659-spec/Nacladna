# UI SCREENS

Полный каталог экранов для четырёх поверхностей. Каждая строка: **layout | данные | действия | права | состояния**.

Права — slugs из `docs/ROLES-PERMISSIONS.md`. Таблицы данных предполагают server-side pagination/sort/filter.

Легенда состояний (сокращение): `D` default · `L` loading · `E` empty · `Er` error · `R` read-only (если роль не разрешает действия) · `P` period-locked.

---

## A. Web CRM (28 экранов)

### A-01 Dashboard

- **Layout:** 4 KPI карточки + ряд графиков (выручка/долг/остаток/прибыль за 30 дней) + "Today list": новые заказы, просроченные долги, низкий остаток.
- **Данные:** `invoices, payments, debts, product_stock, orders`.
- **Действия:** переход в модули, "Создать накладную" primary.
- **Права:** `reports.view` базовый; агенту показывается упрощённая версия.
- **States:** D L E Er.

### A-02 Заказы (Orders)

- **Layout:** фильтр-бар (статус, клиент, даты, склад) + data table.
- **Columns:** №, Дата, Клиент, Сумма, Статус (draft/confirmed/fulfilled/cancelled), Агент.
- **Actions:** `+ Создать заказ`, row click → детали; bulk → подтвердить.
- **Права:** `orders.view` / `orders.create` / `orders.confirm`.
- **States:** D L E Er R.

### A-03 Накладные (Invoices)

- **Layout:** filter bar + table.
- **Columns:** №, Дата, Клиент, Сумма, Оплачено, Долг, Статус, Склад.
- **Actions:** `+ Создать`, exp CSV, печать PDF.
- **Права:** `invoices.view`, `invoices.create`, `invoices.cancel`.
- **States:** D L E Er R P.

### A-04 Создание накладной (Invoice builder)

- **Layout:** two-column drawer-page (см. UI-COMPONENTS §17.1).
- **Данные:** `products, clients, warehouses, cost(wac)`.
- **Actions:** save draft / confirm / confirm+print / confirm+send Telegram.
- **Права:** `invoices.create`, `invoices.confirm`.
- **States:** D L Er — неопубликованная форма имеет "Несохранённые изменения" guard.

### A-05 Клиенты (Clients)

- **Layout:** table + filter + search.
- **Columns:** Имя, Телефон, Долг, Последняя накладная, Агент.
- **Actions:** `+ Клиент`, экспорт.
- **Права:** `clients.view / clients.create`.

### A-06 Карточка клиента

- **Layout:** header (имя, телефон, долг, баланс аванса) + табы: Накладные | Платежи | Авансы | Возвраты | История контактов.
- **Actions:** Создать накладную, Погасить, Внести аванс.
- **Права:** `clients.view`; редактирование — `clients.edit`.

### A-07 Задолженность (Debt report)

- **Layout:** summary (общий долг, overdue, aging 0–30/31–60/61–90/90+) + таблица клиентов с долгами.
- **Actions:** сортировка по сумме/сроку, экспорт.
- **Права:** `reports.debt`.

### A-08 Платежи (Payments)

- **Layout:** table.
- **Columns:** Дата, Клиент, Накладная, Сумма, Касса, Источник, Агент.
- **Actions:** `+ Платёж` (payment form), корректировка (adjustment).
- **Права:** `payments.view / payments.create / payments.adjust`.
- **States:** P — period-locked период не позволяет создание.

### A-09 Товары (Products)

- **Layout:** table + sidebar категорий (collapsible).
- **Columns:** Артикул, Название, Категория, Остаток (сумма по складам), WAC, Цена продажи.
- **Actions:** `+ Товар`, bulk edit price, import CSV.
- **Права:** `products.view / products.edit`.

### A-10 Категории

- **Layout:** tree (collapsible) + right-panel detail.
- **Actions:** `+ Категория`, перемещение drag-drop.
- **Права:** `products.edit`.

### A-11 Склады (Warehouses)

- **Layout:** cards grid (по 1 на склад) + статистика (SKU, объём, стоимость).
- **Actions:** `+ Склад`, назначить агента.
- **Права:** `warehouses.manage`.

### A-12 Приход (Inbound receipts)

- **Layout:** table + filter (поставщик, даты, склад).
- **Actions:** `+ Приход` (supplier, lines, cost).
- **Права:** `inbound.create`.

### A-13 Закупки (сводная)

- **Layout:** KPI (всего закуплено за период, средний чек, топ-поставщики) + table.
- **Права:** `reports.purchases`.

### A-14 Перемещения (Transfers)

- **Layout:** table (from → to, товары, статус).
- **Actions:** `+ Перемещение`, подтверждение приёмки.
- **Права:** `transfers.create / transfers.receive`.

### A-15 Инвентаризация (Counts)

- **Layout:** table of counts + статусы (draft/counted/posted).
- **Actions:** `+ Инвентаризация`, scan mode, post.
- **Права:** `inventory.count`.

### A-16 Возвраты (Returns)

- **Layout:** table + фильтр.
- **Actions:** `+ Возврат`, привязка к накладной.
- **Права:** `returns.create`.

### A-17 Поставщики

- **Layout:** table + карточка поставщика.
- **Данные:** суммарный долг поставщику, последние поступления.
- **Права:** `suppliers.view / suppliers.edit`.

### A-18 Торговые агенты

- **Layout:** table агентов + cтатистика (день открыт/закрыт, товары на руках, деньги на руках).
- **Actions:** передать товар, принять деньги, закрыть день за агента.
- **Права:** `agents.manage`.

### A-19 Передача товаров агентам

- **Layout:** форма: агент → склад → строки с qty.
- **Права:** `agents.transfer_stock`.

### A-20 Приём / Передача денег

- **Layout:** список открытых agent_days с чекбоксами на закрытие.
- **Actions:** принять наличные, сформировать отчёт дня.
- **Права:** `agents.reconcile`.

### A-21 Финансы (Cashbook)

- **Layout:** фильтр касс + table движений (in/out).
- **KPI:** балансы касс.
- **Actions:** `+ Движение`, `+ Перевод между кассами`.
- **Права:** `finance.cash`.

### A-22 Расходы (Expenses)

- **Layout:** table (категория, сумма, касса, дата, прикрепление).
- **Actions:** `+ Расход`.
- **Права:** `finance.expenses`.

### A-23 Отчёты (Reports hub)

- **Layout:** сетка карточек со ссылками: Выручка, Прибыль, Долги, Остатки, Движение денег, Агенты, Товары-ABC, Клиенты-ABC.
- **Права:** `reports.view` + под-пермишны.

### A-24 Сотрудники (Users of this company)

- **Layout:** table + invite flow.
- **Columns:** Имя, Email/Telegram, Роль, Статус.
- **Actions:** пригласить, изменить роль, деактивировать.
- **Права:** `users.manage`.

### A-25 Роли и permissions

- **Layout:** матрица роль × разрешение (checkbox).
- **Actions:** override per user → отдельный pane.
- **Права:** `roles.manage`.

### A-26 Подписка

- **Layout:** карточка плана + история платежей + график использования лимитов.
- **Actions:** Upgrade plan, продлить.
- **Права:** `subscription.manage` (owner only).

### A-27 Настройки

- **Layout:** секции: Профиль компании, Валюта, Налоги, Печатные формы, Интеграции (Telegram, SMS), Безопасность, Backup.
- **Права:** `settings.manage`.

### A-28 Audit Log

- **Layout:** table с filter (user, action, entity, date).
- **Columns:** When, Who, Action, Entity, Diff.
- **Права:** `audit.view` (owner, admin).

---

## B. Telegram Mini App (10 экранов)

### M-01 Панель владельца (Home)

- **Layout:** компактные KPI (сегодня: выручка, долг, касса) + последние накладные + alerts (просрочки, низкий остаток).
- **Actions:** big `+` button (new invoice).
- **Safe-area:** top + bottom insets учтены.

### M-02 Панель торгового агента

- **Layout:** цифровой день (товар у меня, продано, деньги у меня, передано), timeline сегодняшних операций.
- **Actions:** `+ Накладная (агент)`, `+ Платёж`, Закрыть день.

### M-03 Создание заказа

- **Layout:** вертикальный flow (клиент → товары → итог → подтвердить).
- **Keyboard-aware:** поля не перекрываются клавиатурой (`scrollIntoView`).
- **BackButton:** Telegram BackButton закрывает экран с guard.

### M-04 Создание накладной (Mini App)

- Аналогично M-03 + подписание / отправка PDF ссылкой в чат.

### M-05 Приём платежей

- **Layout:** выбор клиента → сумма → касса → Подтвердить.
- **Idempotency:** кнопка блокируется, request с UUID key.

### M-06 Клиенты и долги

- **Layout:** список клиентов с бейджами долга (сорт по убыванию долга).
- Tap → карточка клиента (M-06.1) с кнопкой "Погасить".

### M-07 Товары и остатки

- Список с поиском, остатки, цена; tap → детали товара.

### M-08 Деньги у агента

- Баланс агентской кассы, последние операции, кнопка "Передать деньги".

### M-09 Передача денег

- Форма: сумма → касса назначения → подтвердить.

### M-10 Отчёт за день

- Генерация PDF + Telegram share button.

---

## C. Super Admin (10 экранов)

### SA-01 Dashboard платформы

- KPI: активные компании, trial, выручка SaaS, churn, MRR. Графики 90 дней.
- **Права:** `platform.admin`.

### SA-02 Компании

- Table всех tenant'ов с поиском, фильтр по плану, статусу.
- **Actions:** detail, deactivate, extend trial. **Нет impersonation** (D-012).

### SA-03 Пользователи (платформы)

- Все users across tenants; search by email/telegram id.

### SA-04 Тарифы (Plans)

- CRUD планов: лимиты, цена, включённые модули.

### SA-05 Подписки

- Table + фильтры; история, start/end/next_bill.

### SA-06 Платежи за подписки

- Входящие платежи SaaS, статусы.

### SA-07 Статистика использования

- По компаниям: кол-во накладных/мес, SKU, активные юзеры.

### SA-08 Системные логи

- `activity_logs` + `notifications` с error severity; фильтр по типу.

### SA-09 Поддержка (Tickets)

- Список обращений (внешняя интеграция в Phase 13).

### SA-10 Настройки платформы

- Backup, feature flags, system-wide баннеры.

---

## D. Marketing Website (10 экранов)

### W-01 Главная

- Hero (headline + CTA "Попробовать бесплатно"), показатели доверия, ключевые возможности, скриншоты CRM/Mini App, отзывы, тарифы, FAQ, CTA footer.

### W-02 Возможности системы

- Grid 2×N функций с иллюстрациями: накладные, долг, агенты, Mini App, отчёты.

### W-03 Решения для оптовиков

- Длинная сторителлинг-страница с конкретной выгодой + CTA.

### W-04 Решения для дистрибьюторов

- Акцент на агентах, передаче денег, маршрутах.

### W-05 Telegram Mini App (сайт)

- Mock-ups Mini App, видео/анимации, QR-код бота.

### W-06 Тарифы

- 3 плана (Start, Business, Enterprise), таблица фичей, FAQ по биллингу.

### W-07 Демо

- Форма заявки (имя, телефон, оборот/мес) + слоты календаря.

### W-08 Регистрация

- Email/Телефон + Telegram login (TMA deep-link); trial 14 дней.

### W-09 FAQ

- Аккордеон по категориям.

### W-10 Контакты

- Адрес, телефон, email; форма; карта.

---

## E. Count summary

| Surface | Screens |
|---------|---------|
| Web CRM | 28 |
| Mini App | 10 |
| Super Admin | 10 |
| Marketing Website | 10 |
| **Total** | **58** |

## F. FR coverage check

| FR | Screen(s) |
|----|-----------|
| FR-01 Multi-tenant | A-24, A-25, SA-02, W-08 |
| FR-02 Auth & roles | A-24, A-25, W-08 |
| FR-03 Clients | A-05, A-06, M-06 |
| FR-04 Products | A-09, A-10, M-07 |
| FR-05 Warehouses | A-11 |
| FR-06 Inbound / supply | A-12, A-17 |
| FR-07 Transfers | A-14 |
| FR-08 Inventory count | A-15 |
| FR-09 Orders | A-02, M-03 |
| FR-10 Invoices | A-03, A-04, M-04 |
| FR-11 Payments | A-08, M-05 |
| FR-12 Debt | A-07, A-06, M-06 |
| FR-13 Advances | A-06 (tab), M-05 overpay |
| FR-14 Returns | A-16 |
| FR-15 Agents | A-18, A-19, A-20, M-02, M-08, M-09 |
| FR-16 Agent-day | A-18, M-02, M-10 |
| FR-17 Cash | A-21, M-08 |
| FR-18 Expenses | A-22 |
| FR-19 Reports | A-23, A-07, A-13 |
| FR-20 Printable docs | A-04 action, M-04 action |
| FR-21 Audit | A-28 |
| FR-22 Subscription | A-26, SA-04, SA-05, SA-06, W-06 |
| FR-23 Telegram bot | M-01..M-10 |
| FR-24 Notifications | A-01 alerts, M-01 alerts |
| FR-25 Fiscal (deferred) | — (no UI; backend hook) |
| FR-26 Backup | A-27 Backup, SA-10 |
| FR-27 Period close | A-21 lock button, A-27 close period |

**27/27 FR покрыты экранами.**
