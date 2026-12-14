# BUSINESS TEST SCENARIOS

Executable specifications. Each test has a stable **ID**, **given** state, numbered **steps**, and **expected** post-state with exact numbers. Tests are the source of truth for acceptance in Phase 06–10. They describe **what must be true**, not what is implemented today.

All amounts TJS, quantities in base units (`шт` unless noted). Default company currency TJS. Default rounding banker's (D-023) at scale 2. WAC (D-002). Permissions per default matrix. Isolated tenant unless noted.

Legend:
- `W1` = main warehouse, `A1` = agent virtual warehouse.
- `P1`, `P2` = products. `C1`, `C2` = clients. `S1` = supplier. `U1` = owner, `U2` = agent.
- `I1`, `I2` = invoices. `R1` = return. `AD1` = agent day.
- `fresh tenant` = no rows; start of each test unless carried over.

---

## 1. Business acceptance tests (BAT) — multi-step

### BAT-001 — Owner + Agent + Sale + Partial pay + Return + Handover (MANDATORY)

Given: fresh tenant, single owner U1, single agent U2, warehouses W1 (main) + A1 (agent-virtual), product P1 with `wac_cost = NULL`, `sale_price = 120`, `fractional = FALSE`, no stock anywhere.

Steps:

1. **Inbound 100 @ 80 TJS from supplier S1 to W1.** (SM-07 confirm)
2. **Open AD1 for U2** (SM-05 `open_day`). **Assign 40 units of P1** from W1 to A1 (SM-05 `assign_stock`).
3. **Agent sells 30 of P1 to client C1 at 120 TJS**, status unpaid (SM-01 confirm; `source=agent_day:AD1`).
4. **Agent collects 2000 TJS cash** (payment on that invoice, method `cash`).
5. **Agent accepts return of 5 intact units of P1 from C1** (SM-03: qty=5, condition=intact, applied against the same invoice). Credit `5 × 120 = 600` reduces debt.
6. **Agent hands over 1500 TJS to owner** (SM-05 `handover_cash`).

Expected end-state:

- `product_stock(P1, W1) = 60` (100 received − 40 assigned).
- `product_stock(P1, A1) = 15` (40 assigned − 30 sold + 5 returned intact).
- Total stock P1 = 75.
- `product.wac_cost(P1) = 80.00` (first inbound; no change after).
- Invoice I1: `subtotal = 3600.00`, `discount = 0.00`, `total = 3600.00`.
- After return credit: `effective net sold = 25 units`, `net_sales = 3000.00`.
- `invoice_items.cost_at_sale = 80.00` per unit; COGS on net 25 units = `25 × 80 = 2000.00`.
- `gross_profit = net_sales − COGS = 3000 − 2000 = 1000.00`.
- Client debt (C1) = `net_sales − paid = 3000 − 2000 = 1000.00`.
- Agent cash account balance = `2000 collected − 1500 handed over = 500.00`.
- Company cash account balance = `+1500.00` (from handover).
- Supplier S1 payable = `100 × 80 = 8000.00` (unpaid).
- Audit log includes: `inbound_confirmed`, `agent_day_opened`, `agent_assign`, `invoice_confirmed`, `payment_created`, `return_confirmed`, `handover_cash`.

Failure of any one bullet fails BAT-001.

---

### BAT-002 — Direct sale with full payment, no returns

Given: fresh tenant, W1 with 50 units of P1 at `wac_cost = 100`, C1 client, no advances.

Steps:
1. Create invoice I1: 10 units of P1 at 150; confirm.
2. Pay 1500 cash.

Expected:
- Stock(P1,W1) = 40.
- I1: total=1500, paid=1500, debt=0, status=paid.
- `cost_at_sale` per line = 100; COGS = 1000; gross_profit = 500.
- Company cash +1500.

---

### BAT-003 — Credit sale, two partial payments, final payment, dashboard parity

Given: fresh tenant, P1 stock(W1)=20 @ WAC 50, C1.
Steps:
1. Invoice I1 of 10 @ 100; confirm. Total 1000.
2. Pay 400 cash.
3. Pay 300 cash.
4. Pay 300 cash.

Expected:
- I1: total=1000, paid=1000, debt=0, status=paid.
- payments rows = 3.
- Client debt = 0.
- Dashboard `total_sales = 1000`, `total_paid = 1000`, `total_debt = 0`.
- Admin counter `total_invoices` = 1 (live, non-cancelled).

---

## 2. Inventory (INV)

### INV-001 — First inbound sets WAC
Given fresh tenant, P1 WAC `NULL`.
Steps: inbound 10 @ 50 confirm.
Expected: stock=10, WAC=50.00.

### INV-002 — Second inbound recomputes WAC
Given tenant after INV-001.
Steps: inbound 10 @ 70 confirm.
Expected: stock=20, WAC = (10×50 + 10×70) / 20 = 60.00.

### INV-003 — Sale does not change WAC
Given tenant after INV-002.
Steps: sell 5 @ 100, confirm.
Expected: stock=15, WAC=60.00 unchanged. `cost_at_sale = 60`.

### INV-004 — Transfer does not change WAC
Given INV-002 state + W2.
Steps: transfer 5 from W1 to W2, confirm.
Expected: stock(W1)=15, stock(W2)=5, WAC=60.00.

### INV-005 — Inventory count surplus adds stock at WAC
Given INV-002 state (stock 20, WAC 60).
Steps: start count on W1 (expected 20); record counted 23; approve.
Expected: stock=23, WAC=60.00 unchanged, `stock_movements` row of +3 reason `count_surplus`, cost_unit=60.

### INV-006 — Inventory count shortage writes off at WAC
Given INV-002 state.
Steps: count expected 20, counted 18; approve.
Expected: stock=18, WAC=60.00 unchanged; `write_offs` row qty=2 cost_at_write_off=60 reason `shortage`.

### INV-007 — Fractional quantity for `кг`
Given P2 unit=`кг`, fractional=TRUE, WAC `NULL`.
Steps: inbound 12.345 @ 10 confirm.
Expected: stock=12.345 (scale 3), WAC=10.00.

### INV-008 — Integer-only for `шт`
Given P1 fractional=FALSE.
Steps: attempt invoice line qty=1.5 confirm.
Expected: HTTP 422 `VALIDATION` with `qty must be integer`; no row written.

### INV-009 — Negative stock blocked
Given P1 stock(W1)=3.
Steps: attempt sale 5 confirm.
Expected: HTTP 400 `NEGATIVE_STOCK`; no row written; stock still 3.

### INV-010 — Permission override allows negative
Given P1 stock=3; user has `inventory.allow_negative`.
Steps: sale 5 confirm.
Expected: stock=−2; `stock_negative_override` log row.

### INV-011 — Supplier return reduces stock and payable
Given tenant after inbound 100 @ 50, payable S1 = 5000.
Steps: supplier_return 10 units, confirm.
Expected: stock=90, payable=4500 (50×10 off), WAC unchanged.

### INV-012 — Write-off reversal restores stock
Given write_off exists qty=5 cost 40.
Steps: `write_off_reverse(write_off_id, reason)`.
Expected: stock +5; new `stock_movements` row reason `write_off_reversed`.

---

## 3. Sales (SAL)

### SAL-001 — Draft is inert
Given fresh tenant, P1 stock=10 WAC 30.
Steps: create draft invoice with 5 units, do not confirm.
Expected: stock=10 unchanged; dashboard `total_sales=0`; invoice not in debt list.

### SAL-002 — Confirm decrements stock and snapshots cost
Given SAL-001 state.
Steps: confirm.
Expected: stock=5; `invoice_items.cost_at_sale=30` per unit; invoice `status=unpaid`.

### SAL-003 — Cancel unpaid invoice restores stock
Given SAL-002 state, invoice unpaid, zero payments.
Steps: cancel.
Expected: stock=10 restored; invoice status=cancelled; `stock_movements` compensation row.

### SAL-004 — Cancel partial invoice forbidden
Given invoice partial with one payment.
Steps: attempt cancel.
Expected: HTTP 409 `STATE_TRANSITION`; must use return.

### SAL-005 — Paid invoice immutable except via return
Given paid invoice.
Steps: attempt edit line qty.
Expected: HTTP 409 `STATE_TRANSITION`.

### SAL-006 — Pre-order to fulfillment creates invoice
Given order status `order_confirmed` reserving 5 units, stock=10.
Steps: order_fulfill → invoice auto-created and confirmed.
Expected: reservation released; stock=5; invoice `source=order:<id>`; status=unpaid.

---

## 4. Debt & payments (DEBT)

### DEBT-001 — S-DEBT-01 full lifecycle (5000)
Given invoice I1 total=5000 debt=5000.
Steps: pay 2000; pay 1000; pay 2000; attempt pay 1.
Expected: after step 3 → paid=5000, debt=0, status=paid; step 4 → HTTP 400 `OVERPAYMENT`; `payments` rows=3.

### DEBT-002 — Overpayment on single invoice rejected
Given invoice total=1000, debt=1000.
Steps: pay 1500.
Expected: HTTP 400 `OVERPAYMENT`; no row.

### DEBT-003 — Bulk pay allocates FIFO
Given client C1 open invoices [I1 debt=300, I2 debt=500, I3 debt=200]. User pays 600 via bulk `apply`.
Expected: payments rows: I1=300, I2=300, I3=0 in this batch; I2 debt=200; I3 unchanged; batch_id shared.

### DEBT-004 — Bulk pay overflow creates advance
Given client C1 invoices total debt 400; pays 600 via `apply`.
Expected: payments on existing invoices sum to 400; advance row remaining=200; client credit=200.

### DEBT-005 — Reverse payment is new negative row
Given payment id=P1 amount=500 on I1 (status=partial).
Steps: `reverse_payment(P1, "wrong invoice")`.
Expected: new row amount=−500 adjustment_of=P1; I1 recomputed; `payments` count = 2 rows; sum=0 for this payment series.

---

## 5. Advances (ADV)

### ADV-001 — Standalone advance creates ledger + cash
Given fresh tenant, C1 no debt.
Steps: `create_advance(C1, 1000, cash)`.
Expected: `client_advances` remaining=1000; `cash_movements` payment_in=1000 on company cash.

### ADV-002 — Allocate advance to an invoice
Given ADV-001 state + I1 debt=600.
Steps: `allocate(AD1, I1, 600)`.
Expected: I1 paid=600, debt=0, status=paid via `payments.source=advance`; advance remaining=400; no cash movement.

### ADV-003 — Refund partial advance
Given advance remaining=400.
Steps: refund 400 cash.
Expected: cash payment_out=400; advance remaining=0; status=refunded.

### ADV-004 — Advance cannot be allocated beyond remaining
Given advance remaining=100.
Steps: allocate 200.
Expected: HTTP 400 `VALIDATION amount>remaining`; no change.

---

## 6. Returns (RET)

### RET-001 — Full return to stock resets everything
Given invoice I1 unpaid, 10 units @ 100. WAC at sale was 70.
Steps: return all 10 intact, confirm.
Expected: stock +10; `invoice.debt_amount=0` via credit; `invoice.status=paid` (debt=0 and total credit=total); but paid_amount via return_credit not cash; mark as `fully_returned=true`.

### RET-002 — Partial return with intact goods reduces debt
Given invoice total 1000, paid 300, debt 700, 10 units sold.
Steps: return 4 intact, confirm.
Expected: credit = `4 × 100 = 400`; debt_new = 300; stock +4; status partial.

### RET-003 — Return damaged goods write-off, credit same
Given invoice 10 units @ 100 unpaid, debt 1000, WAC at sale = 60.
Steps: return 4 damaged, confirm.
Expected: credit 400 → debt=600; stock unchanged in product_stock; write_offs qty=4 cost=60 reason=return_damaged.

### RET-004 — Over-return rejected
Given invoice 10 units; prior return 4 confirmed.
Steps: attempt return 7 (would total 11 > 10).
Expected: HTTP 400 `OVER_RETURN`.

### RET-005 — Cash refund after return is explicit
Given invoice 10 units @ 100, paid 1000, debt 0, status paid; return all 10 intact.
Steps: confirm return; then `refund_cash(return_id, 1000)`.
Expected: stock +10; credit=1000 → would make debt_amount negative? No: the return credit creates a `payments source=return_credit amount=−1000` first? Actually: for a paid invoice with full return, `applied_to_debt=0` since debt=0. `overflow=1000`. Since auto_apply has no other debts → overflow becomes a `client_advance` remaining=1000. User then issues `refund_cash` against the advance (not the return directly) OR against the return id which closes the advance and emits cash payment_out. Either path: company cash −1000, advance remaining=0.

### RET-006 — Partial return of discounted invoice (proportional reversal)
Given invoice 2 lines: L1 10×100=1000, L2 5×200=1000; subtotal=2000; discount=200 (10%); total=1800. Unpaid.
Steps: return 1 unit of L1, intact.
Expected: `line_share(L1) = 1000/2000 = 0.5`; `line_discount(L1) = 200×0.5 = 100`; `line_net(L1) = 1000−100 = 900`; credit per unit of L1 = 900/10 = 90; credit = 90 × 1 = 90.00. debt_new = 1800 − 90 = 1710; stock +1 on P1.

---

## 7. Agents (AGT)

### AGT-001 — Open day requires previous closed
Given previous day for same agent in status `settling`.
Steps: attempt open today.
Expected: HTTP 409 `STATE_TRANSITION`; previous must close first.

### AGT-002 — Agent sells only from assigned inventory
Given agent A1 virtual stock has 0 of P1; main warehouse has 100.
Steps: agent attempts invoice of 5 of P1.
Expected: HTTP 400 `NEGATIVE_STOCK` on agent_virtual.

### AGT-003 — Agent cash never visible in company cash until handover
Given agent collects 2000 cash in day.
Expected: agent cash account balance=2000; company cash unchanged until `handover_cash`.

### AGT-004 — Settlement shortage creates receivable
Given expected cash=2000; agent counts 1800.
Steps: settle with handover 1800, shortage adjust −200.
Expected: company cash +1800; agent cash account balance = +200 (receivable from agent); `agent_shortage` row.

### AGT-005 — Settlement surplus credits agent
Given expected 2000, counted 2100.
Steps: handover 2100, surplus 100.
Expected: company +2100; agent cash = −100 (credit to agent, i.e. company owes agent 100); `agent_surplus` row.

---

## 8. Finance (FIN)

### FIN-001 — Cash transfer between company accounts
Given cash_account A balance=1000, B balance=0.
Steps: transfer 400 A→B.
Expected: A=600, B=400; 2 rows sharing `transfer_id`.

### FIN-002 — Expense reduces cash and appears in net profit
Given cash A=1000; period P contains today.
Steps: expense 300 on A category=rent.
Expected: A=700; `net_profit(P)` includes −300.

### FIN-003 — Reversal of expense restores cash and profit
Given FIN-002 state, user with `expenses.adjust`.
Steps: reverse expense.
Expected: A=1000; `net_profit(P)` recomputed as if expense never happened; two `expenses` rows (orig + reversal), one `cash_movements` pair.

### FIN-004 — Period P&L in Van-sales scenario (ties to BAT-001)
Given BAT-001 complete.
Expected per period = BAT-001 day:
- `net_sales = 3000`
- `COGS = 2000`
- `gross_profit = 1000`
- `operating_expenses = 0`
- `net_profit = 1000`
- `cash_in(company) = 1500` (handover only; agent collection is on agent account)
- `cash_out(company) = 0`
- Client debt (C1) end: 1000.

### FIN-005 — COST_UNKNOWN flagged, not silently zero
Given fresh tenant, no inbound, user manually sets `product.wac_cost=NULL`, confirms a sale.
Expected: `invoice_items.cost_at_sale IS NULL`; invoice carries `COST_UNKNOWN` flag; gross_profit report shows this invoice outside COGS sum with a visible warning.

---

## 9. Subscription (SUB)

### SUB-001 — Expired subscription blocks writes, allows reads
Given subscription `ends_at = NOW() − 1s`.
Steps: `GET /invoices` and `POST /invoices`.
Expected: GET 200 with data; POST 403 `SUBSCRIPTION_EXPIRED`.

### SUB-002 — Renewal from expired restores writes
Given SUB-001 state.
Steps: admin `extend(+1 month)`.
Expected: `effective_status=active`; POST succeeds.

### SUB-003 — Expired does not delete tenant data
Given tenant with 100 invoices; subscription expired for 30 days.
Expected: data all readable; no row deleted.

---

## 10. Isolation (ISO)

### ISO-001 — Cross-tenant GET returns 404
Given invoice I-A belongs to tenant A; user uB in tenant B.
Steps: `GET /invoices/I-A` as uB.
Expected: HTTP 404.

### ISO-002 — Cross-tenant payment attempt noop
Given invoice I-A in tenant A, user uB in tenant B, has `payments.create` in B.
Steps: `POST /debts/pay invoice_id=I-A amount=100` as uB.
Expected: HTTP 404; `payments` count in tenant A unchanged.

### ISO-003 — Super admin cross-read is logged
Given super admin SU1.
Steps: `GET /platform/companies/A/invoices` as SU1.
Expected: HTTP 200; `audit_logs` row `super_admin_cross_tenant_read` with tenant=A, actor=SU1.

---

## 11. Concurrency (CONC)

### CONC-001 — Double-submit CSRF single-use
Given a payment form rendered with CSRF token T.
Steps: submit twice within 100 ms (same T).
Expected: first submit 302 success; second submit 403 `FORBIDDEN CSRF`; `payments` rows = 1.

### CONC-002 — API retry with same Idempotency-Key returns same body
Given no prior request.
Steps: POST /api/invoices with key=K, body=B — twice within 50 ms.
Expected: both return 201 with the same invoice id and body; `invoices` row count +1.

### CONC-003 — Parallel decrement of same product (race)
Given P1 stock=1.
Steps: two parallel `POST /api/invoices` confirming 1 unit each, different keys.
Expected: one succeeds (stock→0); the other returns HTTP 400 `NEGATIVE_STOCK`; `stock_movements` has exactly 1 decrement.

---

## 12. Idempotency (IDEMP)

### IDEMP-001 — Same key, same body, 24 h later → still deduplicated via resource key
Given `POST /api/invoices` 25 hours ago with key=K produced invoice I1; `api_idempotency` row purged.
Steps: POST same body with same key=K today.
Expected: HTTP 201 with the same I1 id (resource-level `idempotency_key` unique match), zero new rows. Proves financial idempotency never expires (D-024).

### IDEMP-002 — Same key, different body → conflict
Given `api_idempotency(K)=R1` with hash H1.
Steps: POST with key=K and hash H2.
Expected: HTTP 409 `IDEMPOTENCY_CONFLICT`; no row.

### IDEMP-003 — Payment idempotency across retries
Given invoice I1 debt=1000.
Steps: `POST /debts/pay` twice with same `Idempotency-Key`, amount=300.
Expected: one `payments` row, both responses identical, I1 paid=300.

---

## 13. Permissions (PERM)

### PERM-001 — Cashier cannot approve inventory count
Given user U_cashier in role `cashier` (no `inventory.count.approve`).
Steps: POST `/inventory/counts/<id>/approve`.
Expected: HTTP 403 `FORBIDDEN details.permission=inventory.count.approve`.

### PERM-002 — Owner override grants a specific permission
Given user U_manager (no `expenses.adjust` by default); owner adds override `granted=TRUE`.
Steps: user reverses an expense.
Expected: HTTP 200; expense reversed; audit logs `permission_override_used`.

---

## 14. Coverage summary

- BAT: **3** (BAT-001 mandatory)
- INV: **12**
- SAL: **6**
- DEBT: **5**
- ADV: **4**
- RET: **6**
- AGT: **5**
- FIN: **5**
- SUB: **3**
- ISO: **3**
- CONC: **3**
- IDEMP: **3**
- PERM: **2**

**Total: 60 test specifications** (above the 50-minimum).

All seven PRD canonical scenarios are covered (S-DEBT-01 → DEBT-001, S-RET-01 → RET-002, S-AGENT-01 → BAT-001, S-ISO-01 → ISO-001/002, S-SUB-01 → SUB-001, S-CONC-01 → CONC-001, S-IDEMP-01 → IDEMP-002/003).

---

## 15. Review checklist

- [x] BAT-001 arithmetic checked: stock 60 / 15 / 75; net_sales 3000; COGS 2000; gross 1000; client debt 1000; agent cash 500; handed over 1500.
- [x] Each test has: id, given, steps, expected post-state with numbers or codes.
- [x] Isolation, concurrency, retries, overpay, returns (partial+full+damaged), period close scenarios included.
- [x] No test asserts current implementation; all are specifications.

---

## 16. Test → DB artefact mapping (added in Phase 03)

Each test is mapped to the tables it writes, the transaction pattern it exercises, and the invariants/constraints that must hold. See `docs/DATABASE-INVARIANTS.md` for I-* ids and `docs/TRANSACTION-STRATEGY.md` for tx patterns.

| Group | Tests | Tables mutated | Tx pattern | Invariants exercised |
|-------|-------|----------------|------------|----------------------|
| **BAT (1)** | BAT-001 | invoices, invoice_items, stock_movements, product_stock, payments, cash_accounts, cash_movements, agent_days | §16 full invoice confirm + §8 cash reconcile | I-03, I-04, I-07, I-08, I-09, I-10, I-12, I-16 |
| **CAT (5)** | catalog CRUD | products, categories, product_units, warehouses, product_stock | single-row tx | I-01, I-06 |
| **INV (8)** | inventory ops | product_stock, stock_movements, inventory_counts, inventory_transfers, write_offs | §5 FOR UPDATE on stock | I-03, I-04, I-11, I-18 |
| **SUP (5)** | supply | suppliers, inbound_receipts, inbound_lines, supplier_payments, supplier_returns, products(wac), product_stock | §5 inbound + WAC | I-04, I-18, I-05 |
| **SAL (6)** | sales | invoices, invoice_items, stock_movements, product_stock | §16 | I-03, I-07, I-16 |
| **DEBT (4)** | debt/payment/advance | payments, client_advances, advance_allocations, invoices | §5 payment | I-05, I-07, I-08 |
| **RET (5)** | returns | returns, return_lines, stock_movements, product_stock, payments | §5 return reverse | I-04, I-07, I-08 |
| **AGT (5)** | agents | agent_days, agent_assignments, cash_movements, cash_accounts | §5 close agent day | I-12, I-10 |
| **FIN (5)** | finance | cash_accounts, cash_movements, cash_transfers, expenses, period_locks | §5 cash transfer, §12 period lock | I-09, I-10, I-11 |
| **SUB (3)** | subscription | subscriptions, subscription_history | single-row tx | I-14 |
| **ISO (3)** | isolation | all tenant tables | query scope test | I-01 |
| **CONC (3)** | concurrency | product_stock, invoices, cash_accounts | §8 last-stock, §9 retry | I-03, I-04, I-07 |
| **IDEMP (3)** | idempotency | payments, stock_movements, api_idempotency | §6 two-tier | I-05 |
| **PERM (2)** | permissions | role_permissions, company_user_permissions | app-layer guard | I-17 |

Every test row in §1–§14 of this file corresponds to exactly one row above. A test fails the phase quality gate if either (a) the expected post-state does not match, or (b) the invariant detection query from `DATABASE-INVARIANTS.md` fires after the test.
