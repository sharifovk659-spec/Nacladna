# INVENTORY LOGIC

Covers FR-05 (products, categories, units), FR-06 (warehouses), FR-07 (suppliers), FR-08 (inbound receipts and supplier returns), FR-14 (transfers), FR-15 (inventory counts & write-offs). State machines: SM-07, SM-08, SM-11, SM-12.

Single source for: stock ledger, WAC cost, reservations, write-offs.

---

## 1. Entities

- **Product** `(id, company_id, name, sku, barcode, unit, fractional, pack_size, category_id, wac_cost, sale_price, status)`.
- **Category** `(id, company_id, name, parent_id)`.
- **Warehouse** `(id, company_id, name, kind)` — `kind ∈ {main, branch, agent_virtual}`.
- **Supplier** `(id, company_id, name, phone, address, opening_payable)`.
- **Stock ledger** `stock_movements (id, company_id, product_id, warehouse_id, qty_delta, reason, ref_type, ref_id, cost_unit, created_at, created_by)` — **append-only**; every physical change goes through here.
- **Current stock** is `SUM(qty_delta)` per `(product_id, warehouse_id)` — or materialized in `product_stock(product_id, warehouse_id, qty)` kept in sync via triggers or application code.
- **Purchase order / Inbound receipt** `inbound_receipts(id, company_id, supplier_id, warehouse_id, status, total_cost, created_at, ...)` + `inbound_lines(id, receipt_id, product_id, qty, cost_unit)`.
- **Write-off** `write_offs(id, company_id, product_id, warehouse_id, qty, reason, cost_at_write_off, ref_type, ref_id)`.

Every stock change appears in `stock_movements`. There is no silent stock mutation.

---

## 2. Units and packaging (D-038)

- `шт` — scale 0 (integer). Fractional disallowed unless `product.fractional = TRUE`.
- `кг`, `л` — scale 3 (quantity `DECIMAL(15,3)`). Fractional always allowed.
- `упак` — a logical unit referencing `pack_size`. Internally stored in **base units**; `pack_size` is the multiplier.
- Sale by pack: UI shows pack quantity; backend decomposes to base: `base_qty = pack_qty × pack_size`.
- If a product sold by pack has leftover smaller than one pack, it is still valid stock measured in base units; a later pack-sale consumes it.

Validator rules:
- `qty > 0` always.
- For `product.fractional = FALSE` → `qty` must be an integer.
- Negative qty: forbidden at line level; use returns or write-offs.

---

## 3. Weighted Average Cost (WAC) (D-002)

### 3.1 Definition

Each product has `wac_cost` recomputed on every **inbound receipt confirm**.

```
Let:
  s0 = current stock across all company warehouses for the product
  c0 = current product.wac_cost
  sr = received qty from this receipt line
  cr = cost_unit of this receipt line
Then:
  new_stock  = s0 + sr
  new_wac    = (s0 * c0 + sr * cr) / new_stock         if new_stock > 0
  new_wac    = cr                                       if s0 = 0 (first inbound)
  new_wac    = c0                                       if sr = 0 (no-op)
```

Precision: computed at full precision (bcmath scale 6), stored at scale 2 TJS. Rounding banker's (D-023).

### 3.2 When WAC changes

- ✅ Inbound receipt `confirm` (SM-07) → increases stock at `cr`, recomputes WAC.
- ❌ Inbound receipt `cancel` → compensates stock, **does not** retro-adjust past WAC (too destructive if sales already happened). Instead, treat as supplier return SM-08.
- ❌ Sale `confirm` → stock down, WAC unchanged.
- ❌ Transfer between warehouses → WAC unchanged.
- ❌ Customer return (intact) → stock up by `product.wac_cost` (current), WAC unchanged — treated as a return to stock at current cost; the credit to customer uses `invoice_items.cost_at_sale`, not current WAC.
- ❌ Inventory count surplus → stock up at current WAC, WAC unchanged.
- ❌ Inventory count shortage → write-off at current WAC, WAC unchanged.
- ❌ Supplier return (SM-08) → stock down, WAC unchanged.

### 3.3 Cost snapshot on sale (D-034)

On invoice `confirm`:
```
for each line L:
  L.cost_at_sale = product.wac_cost        (as of the moment of confirm, under row lock)
  if product.wac_cost IS NULL:
    L.cost_at_sale = NULL
    invoice.flags |= COST_UNKNOWN
    activity_logs: 'cost_unknown_sale', product_id
```

Reports with `COST_UNKNOWN` lines expose them explicitly; gross profit is computed only on lines with known cost; a separate "unknown-cost sales" counter is shown.

### 3.4 Legacy / imported stock

Imported products often arrive without known cost. Rules:
- `wac_cost` may be `NULL` after import.
- First inbound **confirms** WAC (`c0` not needed, `sr/cr` only).
- If a sale happens before any inbound, `cost_at_sale = NULL` and `COST_UNKNOWN` flag applies.
- An owner may run "cost backfill" (admin tool, Phase 10) — sets `wac_cost` to a chosen value with full audit; does NOT retro-update `invoice_items.cost_at_sale`.

---

## 4. Reserves

Reserved quantities (FR-09 orders, FR-16 agent assignments) reduce **available** stock but not **on-hand** stock.

```
available(product, warehouse) = on_hand − reserved
on_hand(product, warehouse)   = SUM(stock_movements.qty_delta)
```

Reservation rules:
- Pre-order (SM "order confirm") → `reserved += qty` for `(product, warehouse)`.
- Agent assignment (SM-05 `assign_stock`) → virtual transfer out of warehouse into `agent_virtual` warehouse; stops being a reservation.
- Sale confirmation on a reserved order → reservation released and stock decremented in one tx.

Reservations never go negative. A cancelled order releases its reservation.

---

## 5. Negative stock (D-033, I-07)

- DB: `CHECK (qty_delta IS NULL OR qty_delta IS NOT NULL)` cannot capture the aggregate; enforcement at application:
  - Before writing a stock-decreasing movement: `SELECT product_stock WHERE product_id=? AND warehouse_id=? FOR UPDATE`; check `on_hand − new_decrement ≥ 0`.
  - If violated → HTTP 400 `NEGATIVE_STOCK`.
- Exception: role with permission `inventory.allow_negative` (none by default) may override, which logs `stock_negative_override`.
- Scheduled consistency check (Phase 06): daily job detects any `product_stock.qty < 0` and raises an alert.

---

## 6. Transfers (FR-14, SM-12)

Two modes (per transfer):
- **Immediate:** source `−=qty`, destination `+=qty` in one tx. Two `stock_movements` rows.
- **Two-phase (in-transit):** source `−=qty` on confirm; destination `+=received_qty` on receive. Any gap is a "transit variance" posted as `write_off` or claim.

Transfers do not touch WAC.

---

## 7. Inventory count (FR-15, SM-11)

Workflow:
1. `start_count(warehouse_id)`: snapshot `expected = current on_hand per product` captured into `inventory_counts` + lines.
2. Counter records `counted` per product.
3. `approve`: for each line:
   - `counted = expected` → no movement.
   - `counted < expected` → `write_off` of delta at current WAC; reason `shortage`.
   - `counted > expected` → `stock_movements` `+delta` at current WAC; reason `count_surplus`. WAC unchanged.
4. Append-only afterwards.

Optional: lock product sales for that warehouse during active count (configurable).

---

## 8. Write-offs (FR-15)

Categories: `shortage`, `damage`, `expired`, `return_damaged`, `other`. Each row: `(company_id, product_id, warehouse_id, qty, cost_at_write_off, reason, ref_type, ref_id, created_by)`. Cost_at_write_off = current WAC at the moment.

Write-off is append-only; reversal is a new positive `stock_movements` with `reason=write_off_reversed` and a reference.

---

## 9. Suppliers and purchase ledger (FR-07, FR-08)

- Each supplier has a running **payable balance**:
  ```
  supplier.payable = supplier.opening_payable
                   + Σ inbound_receipts.total_cost for status=confirmed
                   − Σ supplier_payments.amount
                   − Σ supplier_returns.value
  ```
- `supplier_payments` is append-only, same rules as customer `payments` (SM-02 analog).
- Reports: "Payable aging" by supplier, "Purchases by period".

---

## 10. Interactions with other modules

- **Sales (SALES-AND-DEBT-LOGIC.md §2):** reads `on_hand` on draft (informational), locks on confirm, decrements.
- **Agent (AGENT-LOGIC.md §2):** agent's stock is a virtual warehouse; movements through agent assignments and sales touch the same ledger.
- **Finance (FINANCIAL-LOGIC.md §2):** inbound receipt confirm increases supplier payable; supplier payment reduces it; no direct cash movement without `supplier_payment`.
- **Permissions (ROLES-PERMISSIONS.md):** inventory operations gated by role.

---

## 11. Invariants rooted here

- **I-INV-01:** `SUM(stock_movements.qty_delta) = product_stock.qty` per `(product_id, warehouse_id)` at rest.
- **I-INV-02:** `product_stock.qty ≥ 0` unless `inventory.allow_negative` set at the time of the movement.
- **I-INV-03:** `product.wac_cost` is a monotonic function of inbounds only (unaffected by sales, returns, transfers, counts, write-offs).
- **I-INV-04:** For every confirmed invoice line L: `L.cost_at_sale = product.wac_cost` at `confirm` moment, or NULL with `COST_UNKNOWN`.
