# STATE MACHINES — single source of truth

Every state machine in SAVFIN Wholesale lives here. Other docs may **reference** these transitions, never redefine them.

Legend: `→` transition; `[guard]` precondition; `{action}` side effects; `⚠` forbidden.

---

## SM-01 Invoice (FR-10)

**States:** `draft | unpaid | partial | paid | cancelled`.

| From | Event | To | Guard | Actions | Reverse |
|---|---|---|---|---|---|
| — | `create_draft` | `draft` | — | insert row, stock untouched | — |
| `draft` | `edit` | `draft` | tenant+permission | mutate lines | — |
| `draft` | `confirm` | `unpaid` | items.count ≥ 1 ∧ stock available ∧ no negative stock (I-07) | assign `invoice_number`, decrement stock, snapshot `cost_at_sale` per line (I-06), write `confirmed_at`, log `invoice_confirmed` | `cancel` |
| `draft` | `delete` | — | permission `invoices.delete_draft` | hard delete | — |
| `unpaid` | `pay(<total)` | `partial` | `amount ≤ debt_amount` (I-02) | append `payments` row, recompute `paid_amount`, `debt_amount`, `status` | reverse payment |
| `unpaid` | `pay(=total)` | `paid` | ditto | same | reverse payment |
| `unpaid` | `cancel` | `cancelled` | `Σ payments = 0` (D-007) | restore stock, log `invoice_cancelled` | ⚠ (no reopen) |
| `partial` | `pay(<debt)` | `partial` | `amount ≤ debt` | append, recompute | reverse |
| `partial` | `pay(=debt)` | `paid` | ditto | append, recompute | reverse |
| `partial` | `cancel` | ⚠ | — | **forbidden** — use return + refund | — |
| `paid` | any mutation except `return` | ⚠ | — | **forbidden** | — |
| `unpaid`/`partial` | `return_confirm` | `partial` or `paid` | SM-03 guards | apply credit; recompute debt (see SALES-AND-DEBT §4) | adjustment |
| `cancelled` | `reopen` | ⚠ | — | **forbidden** — duplicate as new draft | — |

Numbering: `invoice_number` assigned once on `confirm`. Never reused, never changed (D-032).

---

## SM-02 Payment (FR-12)

**States:** `payment | adjustment` (both are the same table row; `adjustment_of IS NOT NULL` marks an adjustment).

`payment` is append-only (I-03, D-031). No UPDATE. No DELETE.

| Event | Precondition | Effect |
|---|---|---|
| `create_payment(invoice_id, amount>0, method)` | invoice in `{unpaid, partial}` ∧ `amount ≤ debt_amount` | insert row; recompute invoice (SM-01); if `method=cash` → `cash_movements` `payment_in`; log `payment_created` |
| `reverse_payment(payment_id, reason)` | referenced row is a plain payment (not already-adjusted) ∧ permission `payments.adjust` | insert row with `amount = −orig.amount`, `adjustment_of = orig.id`, `note = reason`; recompute invoice; mirror cash movement reversal | 
| Any other mutation on an existing payment row | — | ⚠ |

Never: hard delete a `payment` row. Never: change `amount`, `method`, `invoice_id`.

---

## SM-03 Return (FR-13)

**States:** `draft | confirmed | cancelled`.

| From | Event | To | Guard | Actions |
|---|---|---|---|---|
| — | `create` | `draft` | source invoice `∈ {unpaid, partial, paid}` ∧ permission `returns.create` | insert header + lines; stock untouched |
| `draft` | `edit` | `draft` | — | mutate |
| `draft` | `confirm` | `confirmed` | for each line: `qty_return ≤ qty_sold − Σ prior confirmed returns of this line` (no over-return, I-08-analog); all lines resolved | for each line: if `condition=intact` → stock `+= qty`; if `damaged` → `write_offs += qty` with reason `return_damaged` (D-035); compute `credit_amount` = Σ line price × qty; apply credit per SALES-AND-DEBT §4; log `return_confirmed` |
| `draft` | `cancel` | `cancelled` | permission | log |
| `confirmed` | any mutation | ⚠ | — | forbidden; create a negative return (adjustment) only if permitted |

Cash refund is **not** automatic on return. It is a separate `cash_movements` `payment_out` tied to the return id, requiring permission `payments.adjust` and a cash account.

---

## SM-04 Subscription (FR-22)

**States:** `trial | active | expired`. Effective state is a function of `status` **and** `COALESCE(ends_at, trial_end)`.

```
effective_status =
  'expired'  if COALESCE(ends_at, trial_end) < NOW()
  'active'   if status = 'active'
  'trial'    if status = 'trial'
```

| From | Event | To | Guard | Actions |
|---|---|---|---|---|
| (new company) | `create_trial` | `trial` | — | trial_end = NOW() + 3 days (default; configurable); row inserted |
| `trial` | `renew(period_months)` | `active` | permission super-admin or billing | `starts_at=NOW()`, `ends_at=starts_at+period`, insert `subscription_history` |
| `trial` | `expire` | `expired` | `trial_end < NOW()` | log |
| `active` | `renew(period_months)` | `active` | — | extend `ends_at`; append history |
| `active` | `expire` | `expired` | `ends_at < NOW()` | log |
| `expired` | `renew` | `active` | — | `starts_at=NOW()`; append history |
| `expired` | write attempt | ⚠ | — | 403 `SUBSCRIPTION_EXPIRED`; **data preserved** (I-10) |

---

## SM-05 Agent Day (FR-16)

**States:** `open | sales | settling | closed`.

| From | Event | To | Guard | Actions |
|---|---|---|---|---|
| — | `open_day(agent_id, date)` | `open` | previous day `closed` (D-021) ∧ no concurrent open day for this agent | insert `agent_days` row |
| `open` | `assign_stock(product, qty)` | `open` | permission ∧ sufficient warehouse stock | move qty from warehouse to `agent_inventory` |
| `open` | first `agent_invoice` | `sales` | — | on first sale, status → `sales` |
| `sales` | `agent_invoice` | `sales` | sufficient `agent_inventory` | invoice with `source=agent_day:<id>`; cash → `cash_account{owner=agent}` |
| `sales` | `agent_return_from_customer` | `sales` | — | stock back to `agent_inventory` if `intact`, else to `write_offs`; credit customer |
| `sales` | `agent_return_to_warehouse` | `sales` | — | move unsold from agent inventory back to warehouse |
| `sales` | `start_settle` | `settling` | — | lock agent cash and inventory |
| `settling` | `handover_cash(amount)` | `settling` | `amount ≤ cash_account{agent}.balance + tolerance` | double-entry: debit agent cash, credit company cash |
| `settling` | `record_shortage/surplus` | `settling` | counted vs. expected delta | adjustment row (D-036) |
| `settling` | `close` | `closed` | agent inventory = 0 ∧ cash account = 0 (post-adjustment) | log `agent_day_closed` |
| `closed` | any mutation | ⚠ | — | create next day instead |

---

## SM-06 Cash Movement (FR-17)

Cash movements are append-only. States: `posted | reversed`.

- `posted` created by: payment (in), return refund (out), expense (out), transfer (in/out pair), agent handover (in/out pair), shortage/surplus adjustment.
- `reverse_posted(id, reason)`: creates a mirror movement with opposite sign and `adjustment_of = id`.

No other transitions.

---

## SM-07 Purchase / Inbound Receipt (FR-08)

**States:** `draft | confirmed | cancelled`.

| From | Event | To | Guard | Actions |
|---|---|---|---|---|
| — | `create` | `draft` | — | |
| `draft` | `confirm` | `confirmed` | permission | increment stock per line; recompute WAC per product (INVENTORY-LOGIC §3); increase supplier payable; log |
| `confirmed` | `cancel` | `cancelled` | no sale has consumed any of this inbound's cost (soft guard: WAC compensable)? → otherwise forbidden | compensate stock and WAC; decrease supplier payable |
| `draft` | `delete` | — | permission | hard delete |

Cancellation of a confirmed inbound is restricted: if WAC changed due to later inbounds and sales have happened, cancelling can produce negative stock or inconsistent WAC. The safe path is a **supplier return** (SM-08).

---

## SM-08 Supplier Return (FR-08 extension)

**States:** `draft | confirmed | cancelled`.

| From | Event | To | Guard | Actions |
|---|---|---|---|---|
| — | `create` | `draft` | — | |
| `draft` | `confirm` | `confirmed` | current stock ≥ return qty | stock `−= qty`; **do not** change WAC (treat as supplier credit, not cost adjustment); supplier payable `−= value` or receivable `+=` |
| `confirmed` | — | ⚠ | — | |

---

## SM-09 Advance (FR-12, D-030)

**States:** `active | fully_applied | refunded | reversed`.

| From | Event | To | Guard | Actions |
|---|---|---|---|---|
| — | `create_advance(client_id, amount>0, method)` | `active` | permission `payments.create` | insert `client_advances` row; `cash_movements` `payment_in` |
| `active` | `allocate(advance_id, invoice_id, amount)` | `active` or `fully_applied` | `amount ≤ remaining_advance ∧ amount ≤ invoice.debt` | insert `advance_allocations`; treat as payment on invoice (append `payments` row with `source=advance`); recompute invoice; decrement advance remaining |
| `active` | `refund(amount)` | partial | permission | insert cash `payment_out`; reduce remaining |
| `active` | `reverse(advance_id)` | `reversed` | no allocation yet | append a negative-amount row; cash reversed |
| `fully_applied` | — | — | — | immutable |

---

## SM-10 Expense (FR-18)

Append-only. States: `posted | reversed`.

- `create_expense(cash_account_id, amount>0, category, date)` → `posted`; `cash_movements` `payment_out`.
- `reverse_expense(id, reason)` → `reversed` on original; new reversing row.

---

## SM-11 Inventory count (FR-15)

**States:** `draft | approved | cancelled`.

| From | Event | To | Guard | Actions |
|---|---|---|---|---|
| — | `start_count(warehouse_id)` | `draft` | permission; snapshot taken of expected quantities | lock product edits for that warehouse (optional) |
| `draft` | `record_line(product, counted)` | `draft` | — | |
| `draft` | `approve` | `approved` | all lines closed | for each delta `counted − expected`: if `<0` → `write_off` `reason=shortage`; if `>0` → `receipt_adjustment` with `cost=WAC` (does not change WAC) |
| `draft` | `cancel` | `cancelled` | — | no stock change |

---

## SM-12 Transfer between warehouses (FR-14)

**States:** `draft | confirmed | cancelled | in_transit` (optional).

| From | Event | To | Guard | Actions |
|---|---|---|---|---|
| — | `create(src, dst, lines)` | `draft` | permission | |
| `draft` | `confirm` | `confirmed` or `in_transit` | source warehouse has stock | decrement src; if `two_phase=true` → status `in_transit` (dst not yet incremented); else increment dst in same tx |
| `in_transit` | `receive(line, qty_received)` | `confirmed` (when all received) | — | increment dst by received; if shortage → `write_off` on src or dispute |
| `confirmed` | `cancel` | `cancelled` | — | compensate both warehouses |

WAC not affected by transfers (same product, same owner).

---

## Illegal transitions summary

- Invoice `paid → unpaid` (except via return).
- Invoice `cancelled → *`.
- Payment UPDATE or DELETE.
- Return `confirmed → *` (except adjustment via a new negative return, if permitted).
- Agent day `closed → *`.
- Advance `fully_applied → *` or `refunded → *`.
- Expense UPDATE or DELETE.
- Inventory count `approved → *`.
