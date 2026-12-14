# SALES & DEBT LOGIC

Covers FR-04 (clients), FR-09 (orders / pre-orders), FR-10 (invoices), FR-11 (debt), FR-12 (payments & advances), FR-13 (returns). State machines: SM-01, SM-02, SM-03, SM-09.

Single source for: invoice totals, debt computation, payment allocation, advances, returns (intact and damaged).

---

## 1. Trade models supported

Three models share one `invoices` table with a `source` discriminator:

- `source=direct` — direct-from-warehouse sale.
- `source=order:<order_id>` — invoice issued from a pre-order.
- `source=agent_day:<day_id>` — Van sale by an agent.

Business logic for `confirm → stock decrement → cost snapshot → debt` is identical across all three; differences are **where stock comes from** (main warehouse vs. agent virtual) and **who creates the row**.

---

## 2. Invoice totals (FR-10)

```
subtotal     = Σ (line.qty × line.unit_price)             # full precision, round at store (scale 2)
discount     = explicit value in TJS or percent of subtotal
total        = subtotal − discount                        # scale 2
paid_amount  = Σ payments.amount for this invoice         # append-only; adjustments included
debt_amount  = max(0, total − paid_amount)                # never negative; overpay blocked separately
```

Discount is **invoice-level** by default (D-037). On partial return, discount is proportionally reversed:
```
line_share    = line.qty × line.unit_price / subtotal
line_discount = discount × line_share
line_net      = line.qty × line.unit_price − line_discount
```
Return credit for `qty_return` on line L: `line_net × qty_return / line.qty`.

---

## 3. Debt computation (FR-11)

Client debt at any moment:
```
client_debt(client_id) =
    client.opening_debt
  + Σ invoices.debt_amount
        WHERE client_id = :cid
          AND deleted_at IS NULL
          AND status IN ('unpaid','partial')
  − Σ client_advances.remaining
```

Negative → client is in credit (net advance balance). UI shows the breakdown: positive debt vs. available advance.

Per-invoice debt lives on the invoice row; aggregation is recomputed on demand but the per-invoice `debt_amount` is the source of truth for that invoice.

---

## 4. Payment application and overflow

### 4.1 Single-invoice payment

Standard `POST /debts/pay` — one payment, one invoice.
- Guard: `0 < amount ≤ debt_amount` (I-02). Overpay → HTTP 400 `OVERPAYMENT`.
- Insert into `payments`; recompute SM-01; if `method=cash` → `cash_movements payment_in` on company cash account.

### 4.2 Multi-invoice payment (bulk pay)

`POST /debts/apply` — one received cash, applied across multiple invoices in FIFO order (`invoice_date ASC, id ASC`), creating one `payments` row per invoice.

Algorithm:
```
remaining = amount_received
for inv in open_invoices(client_id) ordered by (invoice_date, id):
  if remaining <= 0: break
  take = min(remaining, inv.debt_amount)
  insert payments(invoice=inv, amount=take, method=method, batch_id=B)
  remaining -= take
if remaining > 0:
  create_advance(client_id, amount=remaining, method=method, batch_id=B)
```

The resulting rows share a `batch_id` for audit traceability.

### 4.3 Advance (D-030, SM-09)

Standalone client advance. Lifecycle:
- `create_advance(client_id, amount, method)` → `active`; `cash_movements payment_in`.
- `allocate(advance_id, invoice_id, amount)` → pulls from advance remaining, inserts a `payments` row with `source=advance`, decrements advance.
- `refund(amount)` → `cash_movements payment_out`, decreases remaining.
- `reverse(advance_id)` → if no allocation yet, mirror reversal.

Advance is **not** a pseudo-invoice. It has no `total`, no `paid_amount`. Its state is `(amount_initial, remaining)`.

---

## 5. Returns (FR-13, SM-03)

### 5.1 Scope

A return is **always** linked to a confirmed source invoice. No orphan returns.

Line-level:
```
qty_returnable(line) = line.qty − Σ prior confirmed returns of this line
return.qty_line ≤ qty_returnable
```
Over-return → HTTP 400 `OVER_RETURN`.

### 5.2 Intact vs. damaged (D-035)

Per return line, `condition ∈ {intact, damaged}`:
- `intact` → stock `+= qty` on confirm.
- `damaged` → `write_offs(reason=return_damaged)` with cost `product.wac_cost` at that moment. Stock NOT increased.

Either way, customer credit = `line_net × qty_return / line.qty` (invoice-share-adjusted).

### 5.3 Credit application

On return `confirm`:
```
credit = Σ line credits
apply_to = source_invoice
applied = min(apply_to.debt_amount, credit)
apply_to.paid_amount += applied                  # via a synthetic payments row with source=return_credit
apply_to.debt_amount  = max(0, apply_to.total − apply_to.paid_amount)
overflow = credit − applied
if overflow > 0:
  if settings.return_credit_auto_apply (default true):
    distribute overflow FIFO across other open invoices of same client
    remainder → new advance (D-030)
  else:
    remainder → new advance
```

A **cash refund** is explicit, not automatic: after return confirm, user can click "refund cash" which creates a `cash_movements payment_out` tied to the return id. This requires `payments.adjust`.

### 5.4 Full return vs. partial

- Full return: all lines, qty equal to sold.
- Partial return: subset of lines or qty.
- Both go through the same SM-03.

---

## 6. Invoice lifecycle guards (consolidation of SM-01)

- Draft invoice: zero effect on stock, debt, reports (I-04).
- Confirmed invoice: stock decremented (INVENTORY §5), `cost_at_sale` snapshot (INVENTORY §3.3), debt starts at `total`.
- Pay: SM-02 payment; recompute `paid_amount`, `debt_amount`, `status`.
- Cancel allowed only if `Σ payments = 0`. Otherwise use return path.
- Paid invoice: immutable except via return.

---

## 7. Pre-orders (FR-09)

Two states: `order_draft | order_confirmed | order_fulfilled | order_cancelled`.

- `order_confirmed`: creates **reservation** on stock (INVENTORY §4). No invoice yet.
- `order_fulfilled`: triggers invoice `create → confirm` consuming the reservation (reservation released, stock decremented in one tx).
- `order_cancelled`: reservation released, no invoice.

Invoice derived from an order carries `source=order:<id>` and the same discount rules as direct.

---

## 8. Rate-sensitive operations

- Per-user rate-limit on `POST /invoices` and `POST /debts/pay`: 20 req / 60 s (rough; tune in Phase 06).
- On exceeded → HTTP 429 `RATE_LIMITED`.

---

## 9. Invariants rooted here

- **I-SAL-01:** `invoice.debt_amount = invoice.total − invoice.paid_amount` and `invoice.debt_amount ≥ 0` after every write.
- **I-SAL-02:** `invoice.paid_amount = Σ payments.amount` for that invoice (including adjustments).
- **I-SAL-03:** A `return` is always linked to a non-deleted invoice.
- **I-SAL-04:** `qty_returned(line) ≤ qty_sold(line)` at all times.
- **I-SAL-05:** An `advance.remaining ≥ 0` after every allocation or refund.
- **I-SAL-06:** A `paid` invoice has `debt_amount = 0`, and any subsequent payment is rejected.
