# DATABASE ERD

Mermaid diagrams. Open in any Markdown preview that renders Mermaid (GitHub, VSCode extension).

Four diagrams: **overview**, **sales & debt domain**, **inventory & supply domain**, **finance & agents domain**.

Entity lines show the minimum fields needed to reason about relations; the full field list is in `DATA-DICTIONARY.md`.

---

## 1. Overview

```mermaid
erDiagram
    companies ||--o{ company_users : "has"
    users ||--o{ company_users : "member of"
    companies ||--o{ clients : "tenant owns"
    companies ||--o{ products : "tenant owns"
    companies ||--o{ warehouses : "tenant owns"
    companies ||--o{ suppliers : "tenant owns"
    companies ||--o{ invoices : "tenant owns"
    companies ||--o{ payments : "tenant owns"
    companies ||--o{ returns : "tenant owns"
    companies ||--o{ client_advances : "tenant owns"
    companies ||--o{ cash_accounts : "tenant owns"
    companies ||--o{ cash_movements : "tenant owns"
    companies ||--o{ expenses : "tenant owns"
    companies ||--o{ subscriptions : "has"
    companies ||--o{ activity_logs : "has"
    companies ||--o{ fiscal_events : "has"
    companies ||--o{ notifications : "has"
    company_users }o--|| permissions : "via role_permissions"
    permissions ||--o{ role_permissions : ""
    permissions ||--o{ company_user_permissions : "override"
```

---

## 2. Sales & debt domain

```mermaid
erDiagram
    clients ||--o{ invoices : "customer of"
    clients ||--o{ client_advances : "paid in advance"
    clients ||--o{ payments : "pays"
    orders ||--o{ order_lines : "has"
    orders ||--o| invoices : "fulfilled by"
    invoices ||--o{ invoice_items : "has lines"
    invoices ||--o{ payments : "collects"
    invoices ||--o{ returns : "may have returns"
    returns ||--o{ return_lines : "has lines"
    invoice_items ||--o{ return_lines : "returned via"
    client_advances ||--o{ advance_allocations : "distributes"
    advance_allocations ||--|| payments : "materialises as"
    invoices ||--o| invoice_qr_codes : "public share"
    products ||--o{ invoice_items : "sold as"
    warehouses ||--o{ invoice_items : "from"
    users ||--o{ invoices : "created by"
    users ||--o{ payments : "created by"
```

Key rules on this diagram:

- `payments.adjustment_of` is a self-FK (not shown); it marks a reversal row.
- `payments.source` disambiguates between cash, advance-allocation and return-credit origins.
- `returns` must point to a confirmed `invoices` row.

---

## 3. Inventory & supply domain

```mermaid
erDiagram
    suppliers ||--o{ inbound_receipts : "supplies"
    suppliers ||--o{ supplier_payments : "paid"
    suppliers ||--o{ supplier_returns : "returned to"
    inbound_receipts ||--o{ inbound_lines : "has"
    supplier_returns ||--o{ supplier_return_lines : "has"
    products ||--o{ inbound_lines : "received as"
    products ||--o{ supplier_return_lines : "returned as"
    products ||--o{ product_stock : "measured per warehouse"
    warehouses ||--o{ product_stock : "holds"
    products }o--|| categories : "classified"
    products }o--|| product_units : "measured in"
    warehouses ||--o{ inventory_transfers : "source"
    warehouses ||--o{ inventory_transfers : "destination"
    inventory_transfers ||--o{ inventory_transfer_lines : "has"
    warehouses ||--o{ inventory_counts : "scoped to"
    inventory_counts ||--o{ inventory_count_lines : "has"
    products ||--o{ write_offs : "written off"
    products ||--o{ stock_movements : "appears in ledger"
    warehouses ||--o{ stock_movements : "at"
    stock_movements }o--|| products : ""
```

- `stock_movements` is the single append-only ledger. Every stock change in every module routes through it.
- `product_stock.qty = SUM(stock_movements.qty_delta)` per `(product, warehouse)` by invariant I-INV-01.
- `product.wac_cost` is recomputed only on inbound confirm.

---

## 4. Finance & agents

```mermaid
erDiagram
    cash_accounts ||--o{ cash_movements : "has"
    cash_accounts ||--o{ cash_transfers : "source or dest"
    cash_transfers ||--o{ cash_movements : "2 rows per transfer"
    cash_accounts ||--o{ expenses : "funds"
    expenses ||--o{ cash_movements : "payment_out"
    payments ||--o{ cash_movements : "payment_in (if cash)"
    returns ||--o{ cash_movements : "refund (explicit)"
    users ||--o{ cash_accounts : "owns if agent"
    users ||--o{ agent_days : "runs"
    companies ||--o{ agent_days : "has"
    agent_days ||--o{ agent_assignments : "assigns stock"
    agent_days ||--o{ invoices : "sources"
    agent_days ||--o{ payments : "collects"
    agent_assignments ||--o{ stock_movements : "via"
    period_locks }o--|| companies : "scopes"
```

- Every agent has their own `cash_accounts` row (`owner_type='agent'`) + a virtual warehouse (`warehouses.kind='agent_virtual'`).
- An `agent_days` row ties together the day's inventory, invoices, payments, and the eventual settlement.
- `fiscal_events` (not drawn) hangs off any confirmed invoice/return/refund/expense.

---

## 5. Legend

- `||--o{` one-to-many.
- `||--o|` one-to-optional-one.
- `}o--||` many-to-one.

Every FK in the design is `ON DELETE CASCADE` back to `companies(id)`. Cross-tenant FKs do not exist; this is enforced at the application layer because MariaDB cannot express "FK target must share `company_id`" natively.

---

## 6. Open questions reflected in ERD

- `product_segments` (D-020) — would attach between `clients`/`products`; not drawn until accepted.
- Line-level discount (D-037 PROPOSED) — current ERD keeps `invoices.discount` only.
- Multi-currency (D-003) — `cash_accounts.currency` is a design hook; today all rows are TJS.
