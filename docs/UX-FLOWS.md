# UX FLOWS

Главные сквозные сценарии. Каждый поток — упорядоченная последовательность экранов с решениями, валидациями и safety-механизмами. Ссылки `A-NN` / `M-NN` — экраны из [UI-SCREENS.md](UI-SCREENS.md).

---

## F-01 Создание накладной с подтверждением (CRM, owner)

```
A-03 Накладные
  → click "+ Создать"
A-04 Invoice builder (draft)
  - выбор клиента (autocomplete, server search)
  - выбор склада (default = user preference)
  - добавление строк: product selector → qty → price
  - автоматический расчёт: total, discount, debt_amount
  - кнопка "Подтвердить" (disabled если нет строк / нет клиента)
  → click "Подтвердить"
    - UI блокирует кнопку на 2 с (double-submit guard)
    - запрос с `Idempotency-Key: <uuid>`
    - сервер: BEGIN tx, FOR UPDATE products+stock, INSERT stock_movements, UPDATE product_stock, SET invoice confirmed, COMMIT
  → Toast success → переход на detail
  OR
  → Toast error (OUT_OF_STOCK / PERIOD_CLOSED / NETWORK)
    - форма сохранена как draft, пользователь не теряет работу
```

Guardrails: "Несохранённые изменения" diaolog при попытке покинуть экран с незаподтверждённым draft.

## F-02 Погашение долга частично (CRM)

```
A-06 Карточка клиента → клик "Погасить"
  → Payment form drawer
     - select invoice (prefilled by largest overdue)
     - amount (prefilled = debt_amount, editable)
     - cash account (default = company main)
     - "Подтвердить"
  → сервер INSERT payments with idempotency_key
  → UPDATE invoices.debt_amount = debt - amount
  → Toast success → карточка обновляется
Edge: amount > debt → warning "Остаток будет как аванс клиента" → OK → INSERT client_advance
```

## F-03 Day cycle агента (Mini App)

```
morning:
  M-02 Home → день автоматически open (первое действие дня)
  A-19 Owner передаёт товары агенту
    → INSERT inventory_transfer (company_wh → agent_wh)
    → agent видит свой остаток в M-07
during day:
  M-05 agent создаёт накладные → stock decrements agent_wh
  M-05 agent принимает платежи → cash goes to agent_cash_account
evening:
  M-10 Отчёт за день
  M-09 Передача денег → cash_transfer agent_cash → company_cash
  M-02 "Закрыть день"
    → валидация: все накладные confirmed? deals reconciled?
    → UPDATE agent_days.status='closed'
    → INSERT cash_movement если осталась разница (shortage = receivable on agent)
owner A-20:
  видит closed day, принимает деньги, подтверждает reconciliation
```

## F-04 Inbound receipt + WAC update (CRM, owner)

```
A-12 Приход → "+ Приход"
  - supplier select
  - date
  - lines: product + qty + cost_per_unit
  → Подтвердить
    - BEGIN tx
    - FOR UPDATE on products + product_stock
    - INSERT inbound_receipt + lines
    - INSERT stock_movements (reason='inbound', qty_delta=+qty, cost_unit=cost)
    - UPDATE product_stock.qty
    - UPDATE products.wac_cost = (old_wac*old_qty + new_cost*new_qty)/(old_qty+new_qty)
    - COMMIT
  → Toast success
Warning banner: если cost пустой → `cost_unknown_flag=TRUE` на связанных последующих продажах.
```

## F-05 Inventory count (A-15)

```
A-15 → "+ Инвентаризация"
  - выбор склада, даты, типа (полная/частичная)
  - "Начать"
→ режим подсчёта: список товаров склада + input "фактический qty"
  - UI показывает ожидаемое vs фактическое + разницу
→ "Закрыть" (пользователь должен ввести "ЗАКРЫТЬ" в подтверждение)
  - BEGIN tx
  - FOR UPDATE on each product_stock
  - for diff > 0 → INSERT stock_movements reason='inventory_adjust_up'
  - for diff < 0 → INSERT stock_movements reason='inventory_adjust_down'
  - UPDATE product_stock.qty
  - INSERT inventory_count status='posted'
  - COMMIT
```

## F-06 Return goods (full + damaged) (CRM)

```
A-16 → "+ Возврат"
  - выбор клиента → показ invoices
  - выбор invoice → показ lines
  - выбор line + qty + condition (intact/damaged)
  - сумма возврата (автомат, редактируемая только с причиной)
→ Подтвердить
  BEGIN tx:
    INSERT return + lines (condition)
    for intact: INSERT stock_movements reason='return_from_client' → UPDATE product_stock
    for damaged: INSERT write_offs (no stock recovery)
    REVERSE proportional part of invoice total (D-037)
    INSERT payment with negative amount, adjustment_of=original_payment OR increase debt
  COMMIT
```

## F-07 Period close (CRM, owner)

```
A-27 Backup → раздел "Закрытие периода"
  - выбор year_month
  - "Закрыть период"
  → confirmation: ввод "ЗАКРЫТЬ YYYY-MM"
  → UPDATE period_locks SET locked=1
  → с этого момента ВСЕ попытки записи в этот период отвергаются (PERIOD_CLOSED)
Reopen:
  - только owner (D-039 PROPOSED)
  - audit log запись обязательна
```

## F-08 Онбординг новой компании (Marketing → CRM)

```
W-08 Регистрация → email+Telegram
  → verify (link или code)
  → create user, create company (trial subscription 14 дней)
  → Setup wizard:
    - название компании + валюта (TJS default, D-003 ACCEPTED)
    - первый склад
    - первая категория + товар (optional)
    - приглашение сотрудников (optional)
  → A-01 Dashboard
Edge: если токен Telegram пуст в local — используем mock-login (existing).
```

## F-09 Создание платежа в оффлайне (Mini App) — critical safety

```
M-05 Payment form → click "Подтвердить"
  → UI показывает spinner, request sent
  → network down?
    → UI: "Нет сети. Платёж НЕ подтверждён. Повторите при подключении."
    → form остаётся заполненной, UUID key сохранён локально (localStorage)
  → network returns
    → auto-retry с тем же Idempotency-Key
    → сервер: duplicate → возвращает существующий платёж OR первый раз → создаёт
  → Toast success
```

Никогда не "фейкаем" success без сервер-ACK.

## F-10 Impersonation attempt (Super Admin)

```
SA-02 → row click на компании
→ opens SA panel for that company (metrics, subscription, usage)
→ NO button "Войти как владелец" (D-012 ACCEPTED)
→ если нужна поддержка — сотрудник компании инвайтит админа как Observer (future D-TBD).
```

## F-11 Two-tier idempotency (API)

```
Client POSTs /payments with Idempotency-Key: <uuid>
  → middleware: lookup api_idempotency
    - hit → return cached response (HTTP 200 w/ same body)
    - miss → INSERT row, pass to controller
  → controller: INSERT payments (company_id, idempotency_key, ...)
    - DB unique index gate
    - duplicate → fetch existing payment, return SAME response
  → middleware: cache response hash
Retry safety: both tiers must agree; the DB tier is the authoritative one.
```

---

## 12. Safety mechanisms per flow

| Flow | Safety measure |
|------|----------------|
| F-01 | Idempotency-Key, FOR UPDATE, OUT_OF_STOCK error |
| F-02 | Idempotency-Key, period lock check |
| F-03 | Mandatory reconciliation before day close |
| F-04 | FOR UPDATE on WAC update, cost_unknown flag |
| F-05 | Typing "ЗАКРЫТЬ" to confirm |
| F-06 | Damaged split (write_offs vs stock) |
| F-07 | Typing "ЗАКРЫТЬ YYYY-MM"; audit log |
| F-08 | Email/Telegram verification |
| F-09 | Offline-safe; never fake success |
| F-10 | No impersonation — policy-level safety |
| F-11 | Two-tier idempotency catches both app and client retries |
