# TRANSACTION STRATEGY

How Nakladna Cloud opens, commits, and locks the database. One source of truth; every repository/service follows it.

---

## 1. Isolation level

Default: **REPEATABLE READ** (InnoDB default). We rely on gap locks for some reservations; do not lower to READ COMMITTED without an ADR.

## 2. Transaction size rule

A transaction spans **one user-visible action** — confirm invoice, record payment, submit inventory count, close agent day. Never span HTTP requests. Never span long computation. If a long job needs atomicity, split into reservation + finalisation with an idempotency key.

## 3. Lock order (deadlock avoidance)

Locks are always acquired in the same order, from the most-shared (tenant root) down to the most-specific (ledger row). Any transaction that needs several of these rows takes them in this order, never upward:

```
companies → warehouses → clients/suppliers → products → product_stock
        → invoices → invoice_items → payments
        → cash_accounts → cash_movements
        → agent_days → agent_assignments
```

When two transactions each need two resources, they will always wait on the same one first. This is the only deadlock-avoidance mechanism we rely on.

## 4. Locking primitives

- Row-level pessimistic: `SELECT ... FOR UPDATE` before any decrement or state transition that must be exclusive.
- Shared reads for consistent snapshots: `SELECT ... LOCK IN SHARE MODE` rarely — prefer plain reads under RR.
- Table locks: forbidden except in migration scripts.

## 5. Mandatory FOR UPDATE sites

| Operation | Rows locked (in order) |
|-----------|-------------------------|
| Confirm invoice | `products` (by id), `product_stock` (by product+warehouse) — per line |
| Record payment | `invoices` (by id), `cash_accounts` (by id) |
| Allocate advance | `client_advances` (by id), `invoices` (by id) |
| Transfer stock | `product_stock` (source), `product_stock` (dest) — in product_id order |
| Close agent day | `agent_days` (by id), `cash_accounts` (agent + company) |
| Cash transfer | `cash_accounts` (from), `cash_accounts` (to) — in id order |
| Inventory count post | `product_stock` (every line), `products` (WAC) |
| Supplier inbound | `product_stock`, `products` (WAC), `suppliers` |

## 6. Idempotency pattern

Two-tier:

1. **Volatile (api_idempotency, 24 h):** on every POST that mutates, the controller computes an idempotency key (header `Idempotency-Key` or canonical body hash) and inserts `(company_id, key, response_hash)`. Duplicate insert hits the UNIQUE index → controller returns the cached response.
2. **Permanent (resource-level):** every financial row (`payments, stock_movements, cash_movements, inbound_lines, returns`) carries `idempotency_key` with filtered UNIQUE. The row insert itself is the gate — no window between check and write.

The permanent tier is the only one trusted for money. The volatile tier is a convenience that saves clients from repeating work.

## 7. Double-submit protection

The UI cannot be trusted. For every "confirm" button:

- Button disables immediately on click.
- Request includes `Idempotency-Key: <uuid-v4 generated on first render>`.
- Server deduplicates on the permanent key, not the volatile one.

## 8. Concurrent-last-stock scenario

Two users click "Confirm" on the last 10 units:

```
T1: BEGIN;
    SELECT qty FROM product_stock WHERE product_id=? AND warehouse_id=? FOR UPDATE;  -- qty=10
    ...
T2: BEGIN;
    SELECT qty FROM product_stock WHERE product_id=? AND warehouse_id=? FOR UPDATE;  -- WAITS
T1:     UPDATE product_stock SET qty=qty-10 ...;
        INSERT stock_movements ...;
    COMMIT;
T2:     -- now reads qty=0, fails CHECK or app guard, raises OUT_OF_STOCK;
    ROLLBACK;
```

The second user sees error `STOCK_EXHAUSTED` with product name and remaining qty.

## 9. Retry policy

- Retry on `40001` (deadlock) up to 3 times with 10 ms / 50 ms / 200 ms backoff, only if the transaction is read-mostly or idempotent.
- Do not retry on `23000` (duplicate key) — surface to caller; this is the idempotency gate catching a dup.
- Do not retry on business-rule failures; those are user-facing errors.

## 10. Advisory serialisation (reports)

Reports that aggregate huge ranges (`GET /reports/revenue?from=&to=`) read without transactions, using consistent-read snapshots. They never block writes.

## 11. Append-only tables

`payments, stock_movements, cash_movements, fiscal_events, activity_logs`:

- No `UPDATE` except whitelisted columns (`notes`, `batch_id` on `payments`).
- No `DELETE`. Corrections go through adjustment rows.
- The app layer is the enforcer; DB triggers may be added in Phase 06 if bandwidth allows.

## 12. Period lock

Before every write whose effective date falls inside a locked period, the service runs:

```sql
SELECT locked FROM period_locks
 WHERE company_id = :cid AND year_month = :ym
 FOR UPDATE;
```

If `locked=1` → raise `PERIOD_CLOSED`.

## 13. Soft-delete semantics

- `clients, products, companies, users, subscriptions, invoices`: `deleted_at` supported.
- Financial rows (`payments, cash_movements, stock_movements`) **never** soft-delete; they adjust.
- Every `deleted_at` write is accompanied by an `activity_logs` entry.

## 14. Transactions across services

For flows that cross service boundaries (invoice → stock → payment → cash), we use a **single DB transaction** — the service layer is a façade over one `beginTransaction`. We do not use the saga pattern here.

## 15. Telegram webhook

Processing one webhook is one transaction, keyed by `(bot_token_hash, update_id)`. If the transaction fails, the update stays unprocessed and the next poll retries.

## 16. Example: full invoice confirm

```
BEGIN;
  SELECT * FROM invoices WHERE id=? AND company_id=:cid FOR UPDATE;
  -- status transitions draft → confirmed
  FOR EACH line:
    SELECT qty FROM product_stock WHERE product_id=? AND warehouse_id=? FOR UPDATE;
    SELECT wac_cost FROM products WHERE id=? AND company_id=:cid FOR UPDATE;  -- read lock
    UPDATE product_stock SET qty = qty - :q WHERE ...;
    INSERT stock_movements(... reason='sale', qty_delta=-:q, cost_unit=:wac);
    UPDATE invoice_items SET cost_at_sale=:wac, cost_unknown=FALSE WHERE id=?;
  UPDATE invoices SET status='confirmed', confirmed_at=NOW(), debt_amount=total WHERE id=?;
  INSERT activity_logs(...);
COMMIT;
```

If the first line says `qty < requested`, raise `OUT_OF_STOCK`, rollback, no partial write.
