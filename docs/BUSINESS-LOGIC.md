# BUSINESS LOGIC — SAVFIN Wholesale (index)

Phase 02 starter. As of Phase 02.1, the detailed rules live in dedicated domain docs; this file is now an **index + conventions** so there is a single source of truth for every rule and no contradictory duplication.

| Domain | Primary doc |
|---|---|
| State machines (all) | `STATE-MACHINES.md` |
| Inventory, WAC, warehouses, suppliers, counts | `INVENTORY-LOGIC.md` |
| Invoices, debt, payments, advances, returns | `SALES-AND-DEBT-LOGIC.md` |
| Agents, van sales, settlement | `AGENT-LOGIC.md` |
| Cash ledger, expenses, transfers, P&L, idempotency, fiscal hook | `FINANCIAL-LOGIC.md` |
| Roles, permissions, isolation | `ROLES-PERMISSIONS.md` |
| Business tests (specifications) | `BUSINESS-TEST-SCENARIOS.md` |
| Decisions & open items | `DECISIONS.md` |
| Risks | `RISK-REGISTER.md` |

Sections §1 state machines through §7 permissions in this file are **superseded** by the above. The cross-cutting content kept below is:

- §0 Conventions (money type, rounding, qty scale, timezone, tenant/user guards) — still canonical.
- §3 Invariants — still canonical (I-01…I-13).
- §9 Error codes — still canonical.
- §8 Worked examples — kept for the original 7 PRD scenarios. For the full 60-test spec, see `BUSINESS-TEST-SCENARIOS.md`.
- §11 Verification plan — still canonical.
- §12 Sign-off checklist — still canonical.

Scope: translates the principles in `PRODUCT-REQUIREMENTS.md` §5 into operational rules.

---

## 0. Conventions

- **Money type:** `DECIMAL(15, 2)` TJS (currency fixed by D-014). All arithmetic server-side with `bcmath` scale 2, rounding `ROUND_HALF_EVEN` (banker's rounding) — chosen over `HALF_UP` because it reduces cumulative bias across many partial payments. Rounding applies only at the boundaries (persist, display); intermediate sums stay full precision.
- **Quantities:** `DECIMAL(15, 3)` with up to 3 decimals, rounding `HALF_UP` (operational intuition).
- **Time:** `DATETIME` server-side, stored in UTC where supported; MariaDB session timezone set to `+05:00` (Asia/Dushanbe). All date-boundary reports use the tenant timezone.
- **Tenant guard:** every mutation checks `WHERE company_id = :cid`; any row returned without that filter is a bug.
- **User guard:** every mutation records `created_by` / `updated_by` and writes an `activity_logs` row.
- **Nullable money:** disallowed. Zero is `0.00`, not `NULL`.
- **Date of record:** financial transactions carry an explicit **business date** (`invoice_date`, `payment_date`, `expense_date`) separate from `created_at`. Reports use business date.

---

## 1. State machines

### 1.1 Invoice (FR-10)

States: `draft | unpaid | partial | paid | cancelled`.

Transitions (allowed):

```
            ┌─────────────────────────┐
            ▼                         │
          draft ─── confirm ──► unpaid ─── pay(<total) ──► partial ─── pay(remaining) ──► paid
            │                         │                        │
            │                         └── pay(=total) ─────────┼───────────────────────► paid
            │                         │                        │
            └── cancel ───► cancelled │                        │
                                       └── cancel* ─► cancelled (only if payments_sum = 0)
                                                               │
                                                               └── return(full) ─► paid   (debt=0 via return credit; see §1.4)
```

*Rules:*

- `draft`: edit freely; stock **not touched**; no `activity_logs` of type `invoice_confirmed`; does not appear in debt/dashboard/report totals.
- `confirm` is atomic: moves `draft → unpaid`, reserves/decrements stock per §2.2, assigns `invoice_number`, writes `confirmed_at`, logs `invoice_confirmed`.
- `pay` is additive; recomputes status by §1.1.rules.
- `cancel` is allowed from `draft` with zero payments, or from `unpaid`/`partial` **only if** `SUM(payments.amount) = 0`. Once any payment exists, cancellation is forbidden; use a `return` instead (D-007).
- A `cancelled` invoice reverses the stock decrement (compensating entry).
- A `paid` invoice is immutable except through a `return`.
- Reopening a `cancelled` or `paid` invoice is **not allowed**. Clone via "duplicate" to create a new draft.

Status rule after each payment (bcmath, scale 2):
```
paid_amount  := paid_amount + amount
debt_amount  := max(0, total - paid_amount)
status       := case
                  when debt_amount = 0 then 'paid'
                  when paid_amount > 0 then 'partial'
                  else 'unpaid'
                end
```

### 1.2 Payment (FR-12)

Payments are **append-only** rows in `payments`. No UPDATE, no DELETE. A mistaken payment is reversed by inserting a **negative** payment (`amount < 0`) called an **adjustment**, which carries `note` and `adjustment_of = <original_payment_id>`. Both rows remain in history; sums still work.

Lifecycle: `payment` and `adjustment` only; no draft state. A payment always carries an `invoice_id`. **Advance** (payment without invoice) is modelled by issuing an auto-created "credit note" invoice of type `advance`; keeps the invariant "payment always has an invoice".

### 1.3 Subscription (FR-22)

States: `trial | active | expired`. Transitions:
```
new company ─► trial ─ renew ──► active ─ expire ─► expired
                 │                │                   │
                 └── expire ──────┴──────► expired ◄──┘
expired ─ renew ─► active
```

- `expired` is computed state: `COALESCE(ends_at, trial_end) < NOW() ⇒ expired`, regardless of stored `status`.
- Entering `expired` **does not** delete any tenant data (principle 13).
- Writes are blocked in `expired`; reads work. API returns HTTP 403 with code `SUBSCRIPTION_EXPIRED`.
- `renew` extends `ends_at` by `period_months`; logs `subscription_renewed`; price stored on `subscription_history`.

### 1.4 Return (FR-13)

A `return` is a child document of a confirmed invoice. States: `draft | confirmed | cancelled`.

- `draft`: items editable; stock not touched.
- `confirm`: compensates stock per item (`stock += qty`); creates a **return credit** of value `credit_amount`.
- The credit applies against the source invoice's debt first:
  ```
  remaining_debt = max(0, debt_amount - credit_amount)
  applied_to_debt = min(debt_amount, credit_amount)
  overflow = credit_amount - applied_to_debt
  ```
  If `overflow > 0`:
    - if client has other open debt → auto-apply to oldest invoice (opt-in setting), else
    - held as a negative-balance invoice of type `credit` in the client's ledger.
- A return never produces a direct cash refund without an explicit "refund payment" (negative `payment`) following it.

### 1.5 Agent day (FR-16)

States of an **agent day**: `open | sales_in_progress | settling | closed`.

- `open` created by assigning stock (`agent_inventory`).
- `sales_in_progress`: agent creates invoices / collects payments; cash accumulates in agent's virtual `cash_account` of role `agent`.
- `settling`: agent returns unsold stock; counts cash; owner confirms.
- `closed`: agent cash transferred to a company `cash_account` of role `company`; stock reconciled. Next day cannot open until previous day is `closed` (D-021).

---

## 2. Formulas per module

### 2.1 Invoice totals (FR-10)

```
subtotal     = Σ ( item.qty × item.unit_price ), scale 2 after each line
discount     = explicit value or % of subtotal, scale 2
total        = subtotal − discount, scale 2
debt_amount  = total − paid_amount, scale 2
```

Line item price locked at `confirm` time (principle 10). Product price changes afterwards do not update confirmed invoice lines.

### 2.2 Stock on invoice lifecycle

- `draft → confirmed`: `product.stock_quantity -= sum of line qty per warehouse` under row lock.
- `confirmed → cancelled`: `product.stock_quantity += ...` (compensating).
- Return confirmed: `product.stock_quantity += return line qty`.
- Transfer: decrement source, increment destination, both in one transaction.

Negative stock blocked unless role has `inventory.allow_negative` (D-008).

### 2.3 Client debt (FR-11)

```
client_debt = client.opening_debt
            + Σ invoices.debt_amount
                WHERE invoices.company_id = :cid
                  AND invoices.client_id   = :clid
                  AND invoices.deleted_at IS NULL
                  AND invoices.status IN ('unpaid','partial')
            − Σ advances applied to this client
```

If `client_debt < 0`, the client is in **credit** (overpaid); displayed as advance balance.

### 2.4 Payment application order

When a payment is created against `invoice_id`, it applies only to that invoice (no silent cross-allocation). An explicit "apply to debts" UI may distribute across multiple invoices in FIFO order (`invoice_date ASC, id ASC`), and creates one `payments` row per invoice (so each invoice's `paid_amount` is self-contained). This preserves auditability.

Overpayment on a single invoice: rejected (HTTP 400 `OVERPAYMENT`). A larger sum must be entered via the multi-invoice "apply" flow.

### 2.5 Cost of goods sold (FR-05, FR-17)

Default: **moving average** per `(company_id, product_id)` (D-002 proposed default).

On inbound receipt:
```
new_cost = (current_stock * current_cost + received_qty * received_cost)
           / (current_stock + received_qty)
```
Stored as `products.moving_cost`. Per-line historical cost on confirmed invoice captured as `invoice_items.cost_at_sale` (principle 10) — this is the value used for profit reports, not the current cost.

If owner chooses FIFO later (D-002), add `lots` table and replace `cost_at_sale` computation; `invoice_items.cost_at_sale` is still the preserved truth per line.

### 2.6 Cash accounts (FR-17)

```
account.balance = account.opening_balance
                + Σ cash_movements.credit  WHERE account_id = :aid
                − Σ cash_movements.debit   WHERE account_id = :aid
```
A `payment` on `cash` method creates a `cash_movement` of role `payment_in` linked to the account. Returns-to-cash create `payment_out`. Expenses create `payment_out` of role `expense`.

Agent accounts and company accounts both live in `cash_accounts` with `owner_type ∈ {company, agent}`; the balance formula is the same; only transfer between them creates two rows (double entry).

### 2.7 Reports (FR-19)

- **Sales report:** `Σ total WHERE invoice_date BETWEEN :from AND :to AND status IN ('unpaid','partial','paid')`. Drafts and cancelled excluded.
- **Cash inflow:** `Σ payments.amount WHERE payment_date BETWEEN :from AND :to`.
- **Debtors aging:** `invoices.debt_amount` grouped by buckets `0-30, 31-60, 61-90, 90+` based on `invoice_date`.
- **Gross profit:** `Σ (line.qty × line.unit_price − line.qty × line.cost_at_sale)` for same filter as Sales.

All reports use the tenant timezone for bucket boundaries.

---

## 3. Invariants

The system must never violate these:

- **I-01 — Tenant isolation:** no SELECT or mutation returns a row of company A for a user of company B.
- **I-02 — Monetary conservation:** for any `invoice`, at any time:
  `paid_amount = Σ payments.amount for this invoice` AND `debt_amount = total − paid_amount` AND `debt_amount ≥ 0`.
- **I-03 — Append-only ledger:** no `payments` row is ever updated or deleted; adjustments are new negative rows.
- **I-04 — Draft inertia:** `draft` invoices and `draft` returns do not affect stock, debt, reports, or dashboards.
- **I-05 — Cancellation safety:** a cancelled or returned invoice line always restores stock atomically with the state change.
- **I-06 — Historical cost:** `invoice_items.cost_at_sale` is set on confirm and never updated.
- **I-07 — Stock floor:** `product.stock_quantity ≥ 0` unless the role carries `inventory.allow_negative`.
- **I-08 — Idempotent writes:** same `Idempotency-Key` within 24 h returns the same response and creates no second row.
- **I-09 — Agent segregation:** until an agent day is `closed`, agent cash is not counted toward company cash balance.
- **I-10 — Subscription read-only, not delete:** write APIs return 403 on expired; read APIs work; data is preserved.
- **I-11 — Audit coverage:** every state transition of invoice / payment / return / subscription / agent day writes an `activity_logs` entry.
- **I-12 — Deterministic numbering:** `invoice_number` is assigned at `confirm` time from `companies.next_invoice_number` under row lock; monotonic per company.
- **I-13 — Fiscal note:** no invoice carries a fiscal number; fiscal issue is a separate document (post-18).

Each invariant is a target for a property-based test by Phase 16.

---

## 4. Idempotency

### 4.1 Mutating HTTP APIs (FR-10, FR-12, FR-13)

All POST/PUT/DELETE that create or alter state accept an `Idempotency-Key` header (UUIDv4, client-generated — D-005).

Storage: `api_idempotency(company_id, key, request_hash, response_code, response_body, expires_at)` — TTL 24 h.

Behavior:
1. First request with key: process, store `response_code` + `response_body`, return it.
2. Repeat of key with **same `request_hash`** (sha256 of method+path+normalized body): return stored response. No side effect.
3. Repeat of key with **different `request_hash`**: HTTP 409 `IDEMPOTENCY_CONFLICT`. No side effect.
4. TTL expires: key becomes free. Clients must retry with a new key after 24 h.

Scope of key: per `(company_id, user_id)`; rotated on logout.

### 4.2 HTML form submissions

- CSRF token acts as a single-use token for state-changing forms (rotated per POST).
- For long-running forms (invoice create), add `_form_nonce` as an idempotency key.

### 4.3 Telegram webhook

`telegram_updates(update_id PK, received_at)`. On update:
```
INSERT IGNORE INTO telegram_updates(update_id) VALUES (?)
if affected_rows == 0 → ack 200, drop.
else → process, ack 200.
```

### 4.4 Invoice `idempotency_key` column (existing)

The already-present `invoices.idempotency_key` is wired as the "resource-level" key: a client that retries `POST /api/invoices` with the same key must receive the same invoice id. Enforced at insert via unique partial index on `(company_id, idempotency_key)` where `idempotency_key IS NOT NULL`.

---

## 5. Concurrency

### 5.1 Row locks

- **Invoice confirm, cancel, pay:** `SELECT invoice FOR UPDATE` by id + company; within one transaction update invoice and insert payment/compensation.
- **Stock change:** `SELECT product FOR UPDATE` by id + company + warehouse before increment/decrement.
- **Invoice numbering:** `SELECT companies FOR UPDATE WHERE id=:cid` → read `next_invoice_number` → update → release.
- **Agent settlement:** `SELECT agent_day FOR UPDATE` by id + company.

### 5.2 Deadlock avoidance

- Lock order inside one transaction: companies → warehouses → products → invoices → payments → cash_accounts → cash_movements. Always in this order.
- Transactions kept short; avoid any external I/O inside.

### 5.3 Double-click / repeat form

For HTML forms, the CSRF token is single-use within a short TTL (60 s); a second submit with the same token yields 403. For API, idempotency key handles it per §4.1.

### 5.4 Read consistency

Dashboard and report aggregates are read from the same transaction scope; stale reads within the same page are acceptable up to 1 s.

---

## 6. Reversal and adjustment rules

| Event | Reversal mechanism | Writes |
|---|---|---|
| Mistaken payment | Insert negative payment (`amount = −orig`, `adjustment_of = orig.id`, `note`) | +1 `payments` row + `activity_logs` |
| Wrong invoice (draft) | Delete draft (hard) or cancel-draft | `activity_logs` |
| Wrong invoice (confirmed, no pay) | `cancel` (compensates stock) | state transition + stock compensation |
| Wrong invoice (confirmed, with pay) | Refund-then-return path: issue `return`, then negative payment on each affected row | 2+ rows |
| Overpaid by customer | Store as advance (credit invoice of type `advance`) or refund payment | 1 payment + 1 adjustment |
| Stock mis-count | Inventory count (FR-15) with a write-off adjustment | `inventory_counts`, `activity_logs` |
| Expense recorded in error | Insert negative expense linked to original | `expenses` + `activity_logs` |

No hard delete of financial rows ever. A financial row that must "disappear" from UI gets a `voided_at`, `voided_by`, `voided_reason`; aggregates ignore voided rows; audit sees everything.

---

## 7. Permissions wiring (links to FR-20)

Permissions are evaluated **after** tenant isolation. Even with every permission, user cannot see another company.

Baseline matrix (initial draft; refined in Phase 07):

| Permission slug | owner | admin | manager | cashier | accountant | sales_agent |
|---|---|---|---|---|---|---|
| `dashboard.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `clients.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own route |
| `clients.manage` | ✓ | ✓ | ✓ | – | – | – |
| `products.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `products.manage` | ✓ | ✓ | – | – | – | – |
| `invoices.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `invoices.create` | ✓ | ✓ | ✓ | ✓ | – | ✓ (on agent route) |
| `invoices.cancel` | ✓ | ✓ | ✓ | – | – | – |
| `invoices.delete_draft` | ✓ | ✓ | – | – | – | – |
| `debts.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `debts.manage` | ✓ | ✓ | ✓ | – | ✓ | – |
| `payments.create` | ✓ | ✓ | ✓ | ✓ | – | ✓ |
| `payments.adjust` | ✓ | ✓ | – | – | ✓ | – |
| `returns.create` | ✓ | ✓ | ✓ | – | – | – |
| `inventory.allow_negative` | – | – | – | – | – | – |
| `settings.manage` | ✓ | ✓ | – | – | – | – |
| `employees.manage` | ✓ | ✓ | – | – | – | – |
| `reports.view` | ✓ | ✓ | ✓ | – | ✓ | own |
| `agent.operate_day` | – | – | – | – | – | ✓ |

"own" means the user sees only entities where they are the creator or the assigned agent.

---

## 8. Worked examples

The seven canonical scenarios from PRD §6.

### S-DEBT-01 — 5 000 TJS debt lifecycle

Given:
- Confirmed invoice `I1`, `total = 5000.00`, `paid_amount = 0`, `debt_amount = 5000.00`, `status = unpaid`.

Steps:

```
t1  POST /debts/pay invoice=I1 amount=2000.00
    tx: SELECT I1 FOR UPDATE
        INSERT payment amount=2000.00
        paid = 0.00 + 2000.00 = 2000.00
        debt = 5000.00 − 2000.00 = 3000.00
        status = partial
    activity_logs("debt_payment", amount=2000.00)
    -> post-state: I1 { paid=2000.00, debt=3000.00, status=partial }

t2  POST /debts/pay invoice=I1 amount=1000.00
    -> post-state: I1 { paid=3000.00, debt=2000.00, status=partial }

t3  POST /debts/pay invoice=I1 amount=2000.00
    -> post-state: I1 { paid=5000.00, debt=0.00, status=paid }

t4  POST /debts/pay invoice=I1 amount=1.00          [OVERPAY]
    guard: 1.00 > debt_amount(0.00)
    HTTP 400 { code: "OVERPAYMENT", max_allowed: 0.00 }
    no row written
```

Invariants after t4: I-02 holds, I-03 holds (no UPDATE/DELETE), I-11 holds (3 log rows for payments + 0 for rejection).

### S-RET-01 — Return after partial pay

Given:
- Confirmed `I2`, `total = 1000.00`, `paid_amount = 300.00`, `debt_amount = 700.00`, `status = partial`.
- Return `R2` of 1 unit worth `400.00` (line matches `I2` line).

On `R2.confirm`:
```
stock[I2.item.product] += 1          (I-05)
credit = 400.00
applied_to_debt = min(700.00, 400.00) = 400.00
debt_amount_new = 700.00 − 400.00 = 300.00
status recompute: paid=300, debt=300 → partial (I-02 holds)
overflow = 0.00
```
Post-state: I2 `{ paid=300.00, debt=300.00, status=partial }`, stock restored.

If return credit `650.00` instead:
```
applied_to_debt = min(700.00, 650.00) = 650.00
debt_amount_new = 50.00
overflow = 0.00
```
Post-state: debt=50.00. No cash refund.

If return credit `1200.00`:
```
applied_to_debt = min(700.00, 1200.00) = 700.00
debt_amount_new = 0.00, status = paid
overflow = 500.00 → auto-apply to next open invoice of same client (oldest) if setting enabled; else store as `credit` invoice.
```

### S-AGENT-01 — Van sale day

```
t1 open AgentDay(A, date=D)
   assign stock: 100 units of P@50 TJS → agent_inventory[A] += {P:100}
   cash_account[A].opening = 0
t2 ...invoice to client C1: 20 units @ 55 TJS cash 1100 TJS
   stock[P] unchanged (agent inventory domain)
   agent_inventory[A][P] = 100 − 20 = 80
   payment on I_C1, method=cash
   cash_movement into cash_account[A] +1100
t3 ...invoice to client C2: 30 units @ 55 TJS credit (no payment)
   agent_inventory[A][P] = 80 − 30 = 50
   debt[C2] += 1650
t4 ...more sales & collections
t5 settle: agent returns 50 units; cash counted 2900 TJS
   agent_inventory[A][P] = 0; the 50 units go back to warehouse
   cash_account[A].balance should equal collected cash; delta → shortage/surplus adjustment
t6 close: two cash_movements:
      cash_account[A] -2900 (payment_out, role=handover)
      cash_account[company] +2900 (payment_in, role=handover)
   agent_day.status = closed
Invariants: I-09 holds up to t6; I-02 holds for every invoice created.
```

### S-ISO-01 — Two companies

```
Given users uA ∈ CA, uB ∈ CB, invoice iA ∈ CA.
GET  /invoices/iA  as uB  → HTTP 404 (not "forbidden": we don't leak existence)
POST /debts/pay    as uB  invoice=iA → HTTP 404 and no payment row inserted
GET  /api/invoices/iA as uB → HTTP 404
```

The admin `super_admin` may query across tenants but every such query logs `admin_cross_tenant_read` with target `company_id`.

### S-SUB-01 — Expiry during work

```
At t,  ends_at = t − 1s → subscription computed as expired.
POST /invoices  → HTTP 403 { code: SUBSCRIPTION_EXPIRED }, no row written.
GET  /invoices  → HTTP 200, data visible.
Session flag sub_status = 'expired' set on next request.
On renew (admin or billing flow), ends_at = t + period_months → active, writes resume.
```

### S-CONC-01 — Double-click pay

Two identical POSTs arrive within 300 ms:

- With form CSRF single-use (§5.3): first POST succeeds (consumes token); second POST → HTTP 403 CSRF. One payment row.
- Without CSRF single-use (fallback): row lock on invoice serializes them. Second POST re-reads `debt_amount` after first commits; if it equals the original amount, second succeeds → double payment → **bug**. Mitigation: form-nonce (§4.2).
- With API + `Idempotency-Key`: second POST returns cached 200 response of the first. One payment row.

### S-IDEMP-01 — API retry

```
POST /api/invoices  Idempotency-Key: K1  body: B1
   → 201 Created, invoice id=I, response R1 stored in api_idempotency(K1, hash(B1)) = R1
POST /api/invoices  Idempotency-Key: K1  body: B1  (retry)
   → 201 R1 (same body), no second invoice.
POST /api/invoices  Idempotency-Key: K1  body: B1'  (different body)
   → 409 { code: IDEMPOTENCY_CONFLICT }, no second invoice.
After 24 h with K1 unused:
POST /api/invoices  Idempotency-Key: K1  body: B2
   → 201 new invoice.
```

Resource-level: additionally, `invoices.idempotency_key` carries the same key; the partial unique index guarantees a single row even if `api_idempotency` row was pruned.

---

## 9. Error codes (payload shape)

Standard JSON for API errors:
```json
{ "error": { "code": "STRING_CODE", "message": "human text", "details": { ... } } }
```

Known codes (growing list):

| Code | HTTP | Where |
|---|---|---|
| `UNAUTHENTICATED` | 401 | missing/invalid session |
| `FORBIDDEN` | 403 | permission denied |
| `SUBSCRIPTION_EXPIRED` | 403 | write after expiry |
| `NOT_FOUND` | 404 | resource missing or tenant-mismatch |
| `OVERPAYMENT` | 400 | pay > debt |
| `OVER_RETURN` | 400 | return qty > sold qty |
| `NEGATIVE_STOCK` | 400 | sale/transfer would push stock below zero |
| `IDEMPOTENCY_CONFLICT` | 409 | same key, different body |
| `STATE_TRANSITION` | 409 | invalid transition (e.g., pay on cancelled) |
| `VALIDATION` | 422 | field-level |
| `RATE_LIMITED` | 429 | too many requests |
| `CONFLICT` | 409 | concurrent write lost |
| `SERVER_ERROR` | 500 | unexpected |

---

## 10. Edge cases not covered yet

Open items that block tests:

- **O-01 — Partial return of a discounted invoice:** proportional vs. per-line discount reversal → **DECISION needed**.
- **O-02 — Multi-currency:** scope confirmed TJS-only (D-003 PROPOSED); but rounding rule stays.
- **O-03 — Rounding display vs. storage:** store 2-decimal, display 2-decimal; no 3-decimal intermediate state.
- **O-04 — Fiscal integration:** out of scope PHASE 02+ (D-004 OPEN).
- **O-05 — Multiple agents per invoice:** proposed: one creator per invoice; collaboration via roles, not shared ownership.
- **O-06 — Price history per client (segment pricing):** deferred (D-020 PROPOSED).
- **O-07 — Clock skew:** rely on server time; mobile/local times only displayed, never authoritative for `_at` fields.
- **O-08 — Fractional units for discrete products:** allow for weighted goods (unit `kg`), disallow for `шт`. Validator rule in Phase 07.

These tie into `docs/DECISIONS.md` (new rows will be appended when resolved).

---

## 11. Verification plan

Each rule above gets a test:
- **Unit tests** cover formulas (totals, debt, moving cost, agent balance) with fixture inputs.
- **State-machine tests** enumerate every allowed and forbidden transition for Invoice, Return, Subscription, AgentDay.
- **Invariant tests** (property-based) generate random sequences of operations and assert I-01…I-13 at every step.
- **Concurrency tests** use parallel workers on the same invoice/product.
- **Idempotency tests** cover retry, conflict, expiry.

Full test design lives in `docs/TEST-PLAN.md` (Phase 16). This document is its specification input.

---

## 12. Sign-off checklist (Phase 02 quality gate)

- [ ] Every FR in `PRODUCT-REQUIREMENTS.md` has at least one rule/formula referenced here or an explicit "N/A, no money".
- [ ] Every money-moving operation has a documented reversal.
- [ ] Every state transition has an allowed/forbidden table.
- [ ] Every one of I-01…I-13 is referenced in a worked example or is trivially structural (I-01 is structural).
- [ ] Open items O-01…O-08 either resolved or routed to DECISIONS.md.
- [ ] No contradiction with `PRODUCT-REQUIREMENTS.md` or `MASTER-PLAN.md`.
