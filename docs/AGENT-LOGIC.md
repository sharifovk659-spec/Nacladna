# AGENT LOGIC

Covers FR-16 (sales agents / van sales). State machine: SM-05. Relies on SALES-AND-DEBT-LOGIC (invoices, payments) and INVENTORY-LOGIC (virtual warehouse). Separates agent cash from company cash until settlement (principle 11, I-09).

---

## 1. Model

An **agent** is a tenant user with role `sales_agent`. Each day the agent operates in an `agent_day` scope:

- Morning: agent gets a stock allotment from a warehouse (virtual transfer into `agent_virtual` warehouse owned by the agent for that day).
- During the day: agent creates invoices for their visited clients; accepts cash; accepts returns.
- Evening: agent counts unsold stock and collected cash; settles with the owner.

Agent cash sits in a dedicated `cash_account` with `owner_type='agent', owner_id=<user_id>`. Company cash is a separate `cash_account` with `owner_type='company'`.

---

## 2. Agent inventory

A virtual warehouse per agent (`warehouse.kind='agent_virtual'`). Stock movements for that warehouse are agent inventory. The warehouse `on_hand` is the physical goods the agent currently carries.

Assignment (SM-05 `assign_stock`): two stock movements in one tx:
```
stock_movements  src_warehouse  qty_delta = -N  reason=agent_assign
stock_movements  agent_virtual  qty_delta = +N  reason=agent_assign
```

Return to warehouse at end of day (unsold intact):
```
stock_movements  agent_virtual  qty_delta = -M  reason=agent_return
stock_movements  src_warehouse  qty_delta = +M  reason=agent_return
```

Damaged unsold → `write_off` with reason `agent_damaged` at WAC cost.

---

## 3. Sales flow by agent

Same as regular invoice (SALES-AND-DEBT §6) with:
- `source=agent_day:<day_id>`.
- Stock pulled from `agent_virtual` warehouse of that day.
- Cash collection goes to agent's cash account (not company).

Agent may accept partial payment too; the leftover is debt on the customer, booked identically to office sales.

Customer return accepted by agent during the day:
- Intact → back to `agent_virtual` stock.
- Damaged → write-off.
- Credit applied to customer per SALES-AND-DEBT §5.3.

---

## 4. Settlement (SM-05 `settling` → `closed`)

End-of-day flow:

1. **Stop sales:** `start_settle` locks agent inventory and cash.
2. **Return unsold to warehouse** (optional step).
3. **Count cash:** agent declares `cash_counted`.
4. **Expected cash:**
```
expected_cash = Σ payments on agent_day with method='cash'
              − Σ cash refunds issued on agent_day
```
5. **Hand over cash:** `handover_cash(amount)` creates a double-entry:
   - `cash_movements` row on agent's cash account: `amount_out = +amount` (debit).
   - `cash_movements` row on company cash account: `amount_in = +amount` (credit).
   - Both rows share `transfer_id` for traceability.
6. **Shortage / surplus (D-036):**
   - `delta = cash_counted − expected_cash`.
   - `delta < 0` (shortage) → adjustment: `agent_shortage` posted as a **receivable from agent** in the agent's cash account (keeps balance positive, meaning agent owes company); until repaid the balance is non-zero.
   - `delta > 0` (surplus) → `agent_surplus`, posted as a credit to agent (negative balance meaning company owes agent) or as miscellaneous income (company choice; default: credit to agent for future offset).
7. **Close day:** `close` requires `agent_virtual.qty = 0` (all returned to warehouse or formally held as "overnight carry") and `agent_cash_account.balance = 0` (post-adjustment). Then `agent_days.status = closed`.

Permissions: only `owner`/`admin` can confirm shortage/surplus adjustments. The agent sees the discrepancy but cannot clear it unilaterally.

---

## 5. Overnight carry

Owner setting: `agent.overnight_carry = TRUE | FALSE`.
- If `FALSE` (default): agent inventory must be empty at close. Everything returns to warehouse.
- If `TRUE`: unsold stock stays in `agent_virtual` for the next day; next day's `assign_stock` adds on top.

Cash is **never** carried over — settlement must hand over all collected cash (or document a shortage) before `close`.

---

## 6. Agent balance visible in UI

Agent sees:
- Today's assigned stock vs. remaining.
- Today's sales vs. collections vs. uncollected (debt created).
- Cash on hand (= cash account balance).
- Historical days.
- Open shortage balance across days.

Owner sees aggregate: per-agent cash on hand, per-agent sales for a period, per-agent shortages ever.

---

## 7. Edge cases

- **Agent creates an invoice with a product not in agent inventory:** rejected (NEGATIVE_STOCK on agent_virtual). Must get assignment first.
- **Agent accepts cash > invoice total:** rejected (OVERPAYMENT) or routed through advance flow (SALES-AND-DEBT §4.2).
- **Agent gives change:** the invoice total is fixed; change is handled off-system or as `cash_refund` tied to the receipt.
- **Agent's phone battery dies mid-day:** data is server-side after last successful request; local draft (if any) is on their device only. No special recovery. Mitigation: encourage frequent syncs.
- **Day forgotten (not settled by midnight):** next-day `open_day` is blocked for that agent (D-021). Owner must settle the prior day first.
- **Agent leaves company with open shortage:** shortage stays as a receivable in agent's account; hiding the agent user does not erase it.

---

## 8. Reports relevant to agent

- Per-agent sales report for a period.
- Per-agent cash collection and handover log.
- Per-agent shortages (open and historical).
- Agent inventory movement (assigned, sold, returned to warehouse).

---

## 9. Invariants rooted here

- **I-AGT-01:** `cash_account(owner=agent).balance = Σ cash in − Σ cash out` since opening; never computed indirectly.
- **I-AGT-02:** On `agent_days.closed`, `agent_virtual.qty = 0` (unless overnight_carry) and `agent_cash_account.balance = 0` (post adjustments).
- **I-AGT-03:** A payment created by an agent is linked both to the invoice and to the agent day.
- **I-AGT-04:** No `handover_cash` exceeds current agent cash balance (no synthetic money).
- **I-AGT-05:** Agent money never counted inside company cash balance until a `handover_cash` posts.
