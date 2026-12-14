# FINANCIAL LOGIC

Covers FR-17 (finance & cash movement), FR-18 (expenses), FR-19 (reports — gross and management net profit), part of FR-12 (advances), part of FR-22 (subscription writes-blocked semantics), and fiscal-architecture hook (D-004). State machines: SM-02, SM-06, SM-09, SM-10.

Single source for: cash ledger, expenses, internal transfers, period P&L, idempotency on financial writes, fiscal hook.

---

## 1. Entities

- **Cash account** `cash_accounts(id, company_id, name, owner_type, owner_id, currency, opening_balance, status)`. `owner_type ∈ {company, agent}`.
- **Cash movement** `cash_movements(id, company_id, account_id, amount_in, amount_out, direction, role, ref_type, ref_id, batch_id, transfer_id, created_by, created_at, idempotency_key)`. **Append-only**. Either `amount_in > 0` or `amount_out > 0`, not both.
- **Expense** `expenses(id, company_id, cash_account_id, amount, category, expense_date, note, created_by, idempotency_key)`. **Append-only**; reversal via mirror row with `adjustment_of`.
- **Supplier payment** `supplier_payments(id, ...)` — same shape as `payments`, append-only.
- **Transfer** between accounts: two `cash_movements` rows with the same `transfer_id`.

Every money mutation touches one of: `payments`, `cash_movements`, `expenses`, `supplier_payments`, `client_advances`. No orphan ledger entry.

---

## 2. Balance formulas

```
cash_account.balance =
      cash_account.opening_balance
    + Σ cash_movements.amount_in    WHERE account_id = :aid
    − Σ cash_movements.amount_out   WHERE account_id = :aid
```

Computed on demand; no materialized balance column (correctness over speed; cached per report query if needed).

Supplier payable (INVENTORY §9), client debt (SALES-AND-DEBT §3) live in their own docs.

---

## 3. Cash flow mapping

| Source event | Cash rows |
|---|---|
| Customer payment (cash method) on invoice | 1 `cash_movements` `payment_in` on company cash account |
| Customer payment (bank/card/transfer) | **No cash movement** — only a `payments` row with `method=bank` etc.; bank ledger integration deferred (D-004 analog) |
| Return cash refund | 1 `cash_movements` `payment_out`, `role=return_refund`, `ref=return_id` |
| Expense posted | 1 `cash_movements` `payment_out`, `role=expense`, `ref=expense_id` |
| Supplier payment (cash) | 1 `cash_movements` `payment_out`, `role=supplier_payment` |
| Agent cash collection (customer pays agent) | 1 `cash_movements` `payment_in` on **agent** cash account |
| Agent-to-owner handover | 2 rows sharing `transfer_id`: `amount_out` on agent account, `amount_in` on company account, `role=handover` |
| Agent shortage/surplus adjustment | 1 or 2 rows with `role=agent_shortage` / `agent_surplus` |
| Reverse of any of the above | Mirror row with opposite sign and `adjustment_of` reference |

Rule: **a payment is not a sale; a sale is not a cash inflow** (principle 12).

---

## 4. Client advances (D-030)

Already specified in SALES-AND-DEBT §4.3. Financial lens:
- `create_advance` → `cash_movements payment_in` (if cash) OR no cash movement (if bank/card/transfer); plus `client_advances` row.
- `allocate` → `payments` row with `source=advance` against the invoice; NO cash movement (money already landed when advance was created).
- `refund` → `cash_movements payment_out` + decrement advance.

This separates the money moment from the application moment — crucial for reports.

---

## 5. Expenses (FR-18, SM-10)

- `expenses` row created by `cashier` or above (`permissions.expenses.create`); category from a per-tenant list; cash account chosen (defaults to primary).
- Posting creates a `cash_movements payment_out` with `role=expense`.
- Reversal is `reverse_expense(id, reason)` → new row with `amount = -orig` plus mirror cash movement.
- No negative-amount expense at creation time; reversal only.
- Period-locked expenses (D-039, PROPOSED) can only be reversed in a later open period via a new adjustment in that period.

---

## 6. Internal transfers between company cash accounts

`transfer(from_id, to_id, amount)` → two rows, same `transfer_id`, one `amount_out` on `from`, one `amount_in` on `to`. Permission `cash.transfer`. Reversible via mirror transfer.

---

## 7. Gross vs. management net profit (D-040)

### 7.1 Gross profit per period

```
gross_sales(period)   = Σ invoices.total                   where invoice_date ∈ period AND status ≠ 'cancelled' AND NOT deleted
discounts(period)     = Σ invoices.discount                where ... (already deducted from total; kept for display)
returns_credit(period)= Σ return.credit_applied            where return_date ∈ period
net_sales(period)     = gross_sales − returns_credit       # sales net of returns, same period rule
cogs(period)          = Σ invoice_items.cost_at_sale × qty − Σ returns.cost_restored
                        (only lines with known cost; lines with COST_UNKNOWN reported separately)
gross_profit(period)  = net_sales − cogs
```

Return cost restoration: when a return goes back to stock as `intact`, the cost of returned goods is restored (not sold), so COGS is reduced by `qty_returned × cost_at_sale_of_original_line`. If the original line was `COST_UNKNOWN`, the restoration carries no cost either.

### 7.2 Management net profit per period

```
operating_expenses(period) = Σ expenses.amount             where expense_date ∈ period AND NOT reversed
net_profit(period)         = gross_profit − operating_expenses
```

No tax, no depreciation, no cost of capital — this is management-level, not accounting.

### 7.3 Cash inflow (separate from profit)

```
cash_in(period)  = Σ cash_movements.amount_in  where created_at ∈ period AND role='payment_in' AND account owner=company
cash_out(period) = Σ cash_movements.amount_out where created_at ∈ period AND role∈{expense, supplier_payment, return_refund, handover_out_misc}
```

Cash inflow ≠ sales. A credit sale increases debt but not cash. A payment on a prior-period invoice increases cash now, not sales now.

### 7.4 Debtors aging

Buckets by `invoice_date` vs. current date: `0–30, 31–60, 61–90, 90+`. For each bucket, Σ `debt_amount`.

---

## 8. Financial idempotency (D-024)

Two-tier model:

### 8.1 Volatile request cache
`api_idempotency(company_id, user_id, key, request_hash, response_code, response_body, expires_at)`. TTL 24 h. Protects against short-term network retries on non-financial endpoints (and on financial endpoints for fast replays).

### 8.2 Permanent financial keys
Every financial row (invoices, payments, cash_movements, expenses, returns, advances, supplier_payments, write_offs) carries a nullable `idempotency_key` with a **partial unique index** `(company_id, idempotency_key) WHERE idempotency_key IS NOT NULL`.

- The resource key **never expires**. A client retrying any `POST` with the same `Idempotency-Key` after 24 h, after 1 year — still deduplicated.
- If the volatile cache row has expired but the resource key is present, insert fails on the unique index → server returns the existing row (lookup by `idempotency_key`) with the appropriate status code.
- Mismatched request body with same key → 409 `IDEMPOTENCY_CONFLICT` (checked in volatile cache; if cache expired, fall back to "resource exists" which returns the original resource — a safer default than creating a duplicate).

Rule: **financial idempotency MUST NOT vanish**. Losing cache is acceptable; losing a `payments` row's unique key is not.

---

## 9. Fiscalization hook (D-004)

- `fiscal_events(id, company_id, event_type, ref_type, ref_id, payload_json, status, provider, provider_tx_id, submitted_at, acknowledged_at, error)` — **append-only**.
- Every `invoice.confirm`, every `return.confirm`, every `cash_refund`, every `expense.confirm` writes a `fiscal_events` row with `status='pending'`.
- A "fiscal dispatcher" interface `FiscalProvider` reads pending events and, when configured, calls the provider. No provider configured today → status stays `pending`, no network call; provider-level test uses a `NoopProvider`.
- Design keeps the shape ready. No fiscal UX, no fiscal numbers on the invoice, until the owner enables a provider and tests on staging.

This is what "architecture must accommodate integration" means in practice.

---

## 10. Reporting rules

- **Period definition:** closed interval in tenant timezone.
- **Draft invoices:** excluded (I-04).
- **Cancelled invoices:** excluded.
- **Deleted invoices:** excluded.
- **Reversed expenses:** excluded.
- **COST_UNKNOWN invoices:** included in net_sales but excluded from gross_profit's COGS line; shown as a separate warning count.
- **Rounding:** all aggregates are summed at full precision, rounded at display only, scale 2.

---

## 11. Period close (D-039, PROPOSED)

Owner may "close period" for a date interval; resulting rows in that range become read-only. Adjustments post into a later open period. Not blocking MVP; design-ready via `period_locks(company_id, from, to, locked_at, locked_by)`.

---

## 12. Invariants rooted here

- **I-FIN-01:** Every `cash_movements` row belongs to exactly one account and has either `amount_in>0` or `amount_out>0`, not both.
- **I-FIN-02:** For every transfer `T` with `transfer_id = t`, there are exactly 2 cash_movements rows summing to zero across accounts.
- **I-FIN-03:** `cash_account.balance ≥ 0` for `owner_type=company` by convention; for `owner_type=agent`, negative balance is allowed and represents an agent shortage (unrepaid receivable).
- **I-FIN-04:** `Σ payments on company cash by period` = `Σ cash_movements payment_in on company by period` (equality after reversals).
- **I-FIN-05:** Financial `idempotency_key` never collides within `(company_id, idempotency_key)` scope.
- **I-FIN-06:** `net_sales − cogs = gross_profit` by construction; `gross_profit − operating_expenses = net_profit`.
