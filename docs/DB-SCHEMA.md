# DB-SCHEMA

SQL-flavored DDL sketches of every projected table, grouped by domain. These are **design notes**, not executable migrations — the executable sequence is in `MIGRATION-PLAN.md`.

Conventions:
- `INT UNSIGNED` surrogate PKs; `BIGINT UNSIGNED` for `telegram_id`.
- Money: `DECIMAL(15,2)`. Quantity: `DECIMAL(15,3)`. Cost: `DECIMAL(15,2)`.
- Timestamps: `DATETIME NOT NULL DEFAULT current_timestamp()` for created-at; `updated_at` with ON UPDATE where it exists.
- Enums kept narrow; extend via migration when needed.
- Every tenant table: `FK → companies(id) ON DELETE CASCADE` + composite index `(company_id, …)`.

Existing tables are listed first for reference; new/extended tables after.

---

## A. Existing (as of migrations 001–018)

See `SHOW CREATE TABLE` output in `DATA-DICTIONARY.md` §Existing. Preserved as-is. Notable columns relevant to design:

- `companies(id, name, owner_name, phone, address, logo_path, currency, timezone, language, invoice_prefix, next_invoice_number, status, created_at, updated_at)` — PK `id`.
- `users(id, telegram_id UNIQUE, telegram_username, first_name, last_name, photo_url, phone, status, last_login_at, ts)`.
- `company_users(id, company_id FK, user_id FK, display_name, role ENUM, status, created_at)` with `UNIQUE (company_id, user_id)`.
- `permissions(slug PK, label, module)`.
- `role_permissions(role, permission_slug) PK composite`.
- `company_user_permissions(company_user_id, permission_slug, granted TINYINT) PK composite`.
- `employee_invites(id, company_id FK, token_hash UNIQUE, display_name, role, created_by_user_id FK, expires_at, used_at, used_by_user_id, status, created_at)`.
- `clients(id, company_id FK, name, phone, address, opening_debt DEC(15,2), status, ts)`.
- `products(id, company_id FK, name, sku, barcode, unit ENUM, purchase_price DEC(15,2), sale_price DEC(15,2) NOT NULL, stock_quantity DEC(15,3), status, ts)`.
- `invoices(id, company_id FK, client_id FK NULL, created_by FK, invoice_number, invoice_date, subtotal, discount, total, paid_amount, debt_amount, payment_status, notes, status ENUM, pdf_path, idempotency_key, deleted_at, deleted_by, ts)` with UNIQUE `(company_id, invoice_number)`.
- `invoice_items(id, invoice_id FK, product_id FK NULL, product_name, unit, quantity, unit_price, discount, line_total, created_at)`.
- `invoice_qr_codes(id, invoice_id FK UNIQUE, company_id FK, public_uuid CHAR(36) UNIQUE, public_url, qr_image_path, scan_count, last_scanned_at, is_active, ts)`.
- `payments(id, company_id FK, invoice_id FK, client_id FK NULL, amount, payment_method ENUM, note, created_by FK, created_at)`.
- `subscriptions(id, company_id FK, plan ENUM, period_months, trial_start, trial_end, starts_at, ends_at, status ENUM, ts)`.
- `subscription_history(id, company_id FK, subscription_id, action, plan, period_months, price_som DEC(10,2), starts_at, ends_at, status, actor_type, actor_id, notes, created_at)`.
- `activity_logs(id, company_id, user_id, action, entity_type, entity_id, metadata_json LONGTEXT, ip_address, created_at)`.
- `migrations(id, migration UNIQUE, executed_at)`.

---

## B. Catalog domain (new)

### `categories`
```
id              INT UNSIGNED PK AUTO_INCREMENT
company_id      INT UNSIGNED NOT NULL  FK → companies(id)
parent_id       INT UNSIGNED NULL      FK → categories(id)
name            VARCHAR(200) NOT NULL
slug            VARCHAR(200) NULL
created_at, updated_at
UNIQUE (company_id, name, parent_id)
INDEX (company_id, parent_id)
```

### `product_units` (lookup; tenant-scoped for custom units later)
```
id, company_id FK (nullable for global), code VARCHAR(20), label VARCHAR(80),
is_fractional TINYINT(1), scale TINYINT UNSIGNED, pack_size DECIMAL(15,3) NULL
UNIQUE (company_id, code)
```
Global defaults (company_id IS NULL): `шт` scale 0, `кг` scale 3, `л` scale 3, `упак` with per-product `pack_size` override.

### `warehouses`
```
id, company_id FK, name VARCHAR(200), kind ENUM('main','branch','agent_virtual') DEFAULT 'main',
owner_user_id INT UNSIGNED NULL  FK → users(id)   -- only for 'agent_virtual'
status ENUM('active','archived') DEFAULT 'active',
created_at, updated_at
UNIQUE (company_id, name)
INDEX (company_id, kind)
INDEX (company_id, owner_user_id)
```

### `product_stock` (materialized qty per product × warehouse)
```
product_id INT UNSIGNED FK,
warehouse_id INT UNSIGNED FK,
company_id INT UNSIGNED NOT NULL,     -- redundant for isolation
qty DECIMAL(15,3) NOT NULL DEFAULT 0,
updated_at,
PRIMARY KEY (product_id, warehouse_id)
INDEX (company_id, warehouse_id)
CHECK (qty >= 0)   -- blocks negative unless explicitly removed
```

### Extensions to `products`
```
ALTER TABLE products ADD COLUMN category_id INT UNSIGNED NULL  FK → categories(id);
ALTER TABLE products ADD COLUMN fractional TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE products ADD COLUMN pack_size DECIMAL(15,3) NULL;
ALTER TABLE products ADD COLUMN wac_cost DECIMAL(15,2) NULL;
ALTER TABLE products ADD COLUMN cost_unknown_flag TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE products ADD COLUMN default_warehouse_id INT UNSIGNED NULL  FK → warehouses(id);
ALTER TABLE products ADD COLUMN unit_code VARCHAR(20) NOT NULL DEFAULT 'шт';  -- replacement for garbled ENUM
```
Legacy `unit` ENUM stays until Phase 06 cleanup.

---

## C. Supply domain

### `suppliers`
```
id, company_id FK, name VARCHAR(200), phone VARCHAR(30), address TEXT,
opening_payable DECIMAL(15,2) NOT NULL DEFAULT 0,
status ENUM('active','archived') DEFAULT 'active', ts
INDEX (company_id, name)
```

### `inbound_receipts`
```
id, company_id FK, supplier_id FK, warehouse_id FK,
receipt_number VARCHAR(50), receipt_date DATE,
subtotal, discount, total DECIMAL(15,2),
status ENUM('draft','confirmed','cancelled') DEFAULT 'draft',
confirmed_at, cancelled_at, created_by FK, idempotency_key VARCHAR(64) NULL,
notes TEXT,
ts
UNIQUE (company_id, receipt_number)
UNIQUE (company_id, idempotency_key)   -- partial via WHERE idempotency_key IS NOT NULL
INDEX (company_id, receipt_date)
INDEX (company_id, supplier_id)
```

### `inbound_lines`
```
id, receipt_id FK, product_id FK NULL,
product_name VARCHAR(200),
qty DECIMAL(15,3) NOT NULL,
cost_unit DECIMAL(15,2) NOT NULL,
line_total DECIMAL(15,2) NOT NULL,
INDEX (receipt_id)
```

### `supplier_payments`  (append-only; adjust via `adjustment_of`)
```
id, company_id FK, supplier_id FK, amount DECIMAL(15,2) NOT NULL,
method ENUM('cash','bank','transfer','other') DEFAULT 'cash',
cash_account_id INT UNSIGNED NULL  FK → cash_accounts(id),
note TEXT, created_by FK, created_at,
adjustment_of INT UNSIGNED NULL  FK → supplier_payments(id),
idempotency_key VARCHAR(64) NULL,
UNIQUE (company_id, idempotency_key)   -- partial
INDEX (company_id, supplier_id, created_at)
```

### `supplier_returns` + `supplier_return_lines`
Same shape as inbounds but with a `reason` and a `status ENUM('draft','confirmed','cancelled')`. Confirm reduces stock, reduces supplier payable; does not change WAC.

---

## D. Inventory ledger (append-only)

### `stock_movements`
```
id BIGINT UNSIGNED PK AUTO_INCREMENT,
company_id INT UNSIGNED NOT NULL  FK → companies(id),
product_id INT UNSIGNED NOT NULL  FK → products(id),
warehouse_id INT UNSIGNED NOT NULL  FK → warehouses(id),
qty_delta DECIMAL(15,3) NOT NULL,       -- positive or negative
reason VARCHAR(40) NOT NULL,            -- 'inbound','sale','return_intact','return_damaged','transfer_in','transfer_out','write_off','count_surplus','count_shortage','write_off_reversed','agent_assign','agent_return'
cost_unit DECIMAL(15,2) NULL,            -- cost for +inbound and + for cost-carrying events
ref_type VARCHAR(40) NULL,               -- 'inbound_line','invoice_item','return_line','write_off','inventory_count_line','transfer_line','agent_assignment'
ref_id BIGINT UNSIGNED NULL,
created_by INT UNSIGNED NULL  FK → users(id),
created_at DATETIME NOT NULL DEFAULT current_timestamp(),
INDEX (company_id, product_id, warehouse_id, created_at),
INDEX (ref_type, ref_id)
```

### `write_offs`
```
id, company_id FK, product_id FK, warehouse_id FK,
qty DECIMAL(15,3), cost_at_write_off DECIMAL(15,2),
reason ENUM('shortage','damage','expired','return_damaged','other') NOT NULL,
ref_type, ref_id, created_by FK, created_at
INDEX (company_id, created_at)
```

### `inventory_counts` + `inventory_count_lines`
```
inventory_counts(id, company_id FK, warehouse_id FK, status ENUM('draft','approved','cancelled'), started_at, approved_at, approved_by, notes)
inventory_count_lines(id, count_id FK, product_id FK, expected DECIMAL(15,3), counted DECIMAL(15,3))
```

### `inventory_transfers` + `inventory_transfer_lines`
```
inventory_transfers(id, company_id FK, src_warehouse_id FK, dst_warehouse_id FK,
  mode ENUM('immediate','two_phase'), status ENUM('draft','confirmed','in_transit','received','cancelled'), ts)
inventory_transfer_lines(id, transfer_id FK, product_id FK, qty DEC(15,3), received_qty DEC(15,3) NULL)
```

---

## E. Sales & debt extensions

### `orders` + `order_lines` (FR-09)
```
orders(id, company_id FK, client_id FK, status ENUM('draft','confirmed','fulfilled','cancelled'),
  order_date, promised_date NULL, warehouse_id FK, created_by FK, notes, ts)
order_lines(id, order_id FK, product_id FK, qty DEC(15,3), unit_price DEC(15,2))
```

### `invoices` extensions
```
ALTER TABLE invoices ADD COLUMN source VARCHAR(40) NOT NULL DEFAULT 'direct';
ALTER TABLE invoices ADD COLUMN order_id INT UNSIGNED NULL  FK → orders(id);
ALTER TABLE invoices ADD COLUMN agent_day_id INT UNSIGNED NULL  FK → agent_days(id);
ALTER TABLE invoices ADD COLUMN warehouse_id INT UNSIGNED NULL  FK → warehouses(id);
ALTER TABLE invoices ADD COLUMN confirmed_at DATETIME NULL;
ALTER TABLE invoices ADD COLUMN cancelled_at DATETIME NULL;
ALTER TABLE invoices ADD COLUMN flags INT UNSIGNED NOT NULL DEFAULT 0;  -- bitmask; bit 0 = COST_UNKNOWN
```

### `invoice_items` extensions
```
ALTER TABLE invoice_items ADD COLUMN cost_at_sale DECIMAL(15,2) NULL;
ALTER TABLE invoice_items ADD COLUMN cost_unknown TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE invoice_items ADD COLUMN warehouse_id INT UNSIGNED NULL  FK → warehouses(id);
```

### `payments` extensions (append-only semantics preserved)
```
ALTER TABLE payments ADD COLUMN adjustment_of INT UNSIGNED NULL  FK → payments(id);
ALTER TABLE payments ADD COLUMN idempotency_key VARCHAR(64) NULL;
ALTER TABLE payments ADD COLUMN cash_account_id INT UNSIGNED NULL  FK → cash_accounts(id);
ALTER TABLE payments ADD COLUMN source ENUM('cash','advance','return_credit','adjustment') NOT NULL DEFAULT 'cash';
ALTER TABLE payments ADD COLUMN batch_id CHAR(36) NULL;
ALTER TABLE payments ADD COLUMN agent_day_id INT UNSIGNED NULL  FK → agent_days(id);
CREATE UNIQUE INDEX uq_pay_idem ON payments (company_id, idempotency_key);  -- partial via NOT NULL at DB layer effectively
```

### `client_advances` + `advance_allocations`
```
client_advances(id, company_id FK, client_id FK, amount_initial DEC(15,2),
  amount_remaining DEC(15,2),
  method ENUM('cash','card','bank','transfer','other'),
  cash_account_id FK NULL,
  status ENUM('active','fully_applied','refunded','reversed'),
  idempotency_key VARCHAR(64) NULL,
  created_by FK, created_at,
  UNIQUE (company_id, idempotency_key))
advance_allocations(id, advance_id FK, invoice_id FK, amount DEC(15,2), created_by FK, created_at)
```

### `returns` + `return_lines`
```
returns(id, company_id FK, invoice_id FK, status ENUM('draft','confirmed','cancelled'),
  return_date, credit_amount DEC(15,2) DEFAULT 0, created_by FK, idempotency_key NULL, ts,
  UNIQUE (company_id, idempotency_key))
return_lines(id, return_id FK, invoice_item_id FK, product_id FK NULL,
  qty DEC(15,3), condition ENUM('intact','damaged') DEFAULT 'intact',
  unit_price DEC(15,2), line_credit DEC(15,2), cost_restore DEC(15,2) NULL)
```

---

## F. Agents

### `agent_days`
```
id, company_id FK, agent_user_id FK, agent_virtual_warehouse_id FK,
day_date DATE NOT NULL,
status ENUM('open','sales','settling','closed') DEFAULT 'open',
opened_at, closed_at, closed_by FK NULL,
UNIQUE (company_id, agent_user_id, day_date)
INDEX (company_id, agent_user_id, status)
```

### `agent_assignments` (inbound stock to agent inventory)
```
id, company_id FK, agent_day_id FK, product_id FK,
qty DEC(15,3), src_warehouse_id FK, created_at,
INDEX (agent_day_id)
```

Outbound/return via the universal `stock_movements` ledger (reason=`agent_assign`/`agent_return`) with `ref_type='agent_assignment'`.

---

## G. Finance

### `cash_accounts`
```
id, company_id FK, name VARCHAR(100),
owner_type ENUM('company','agent') NOT NULL,
owner_user_id INT UNSIGNED NULL  FK → users(id),   -- only for 'agent'
currency CHAR(3) NOT NULL DEFAULT 'TJS',
opening_balance DEC(15,2) NOT NULL DEFAULT 0,
status ENUM('active','archived') DEFAULT 'active',
ts,
UNIQUE (company_id, name, owner_type, owner_user_id)
INDEX (company_id, owner_type)
```

### `cash_movements` (append-only)
```
id BIGINT UNSIGNED PK AUTO_INCREMENT,
company_id FK, cash_account_id FK,
amount_in DEC(15,2) NOT NULL DEFAULT 0,
amount_out DEC(15,2) NOT NULL DEFAULT 0,
role ENUM('payment_in','return_refund','expense','supplier_payment','handover_in','handover_out','agent_shortage','agent_surplus','adjustment') NOT NULL,
ref_type, ref_id,
transfer_id CHAR(36) NULL,       -- links the pair of a cash_transfer
batch_id CHAR(36) NULL,
idempotency_key VARCHAR(64) NULL,
adjustment_of BIGINT UNSIGNED NULL  FK → cash_movements(id),
created_by FK, created_at,
UNIQUE (company_id, idempotency_key),
CHECK ((amount_in > 0 AND amount_out = 0) OR (amount_out > 0 AND amount_in = 0)),
INDEX (company_id, cash_account_id, created_at),
INDEX (transfer_id)
```

### `cash_transfers`
```
id, company_id FK, transfer_id CHAR(36) UNIQUE,
from_cash_account_id FK, to_cash_account_id FK,
amount DEC(15,2), note, created_by FK, created_at
```

### `expenses` (append-only; reversal via `adjustment_of`)
```
id, company_id FK, cash_account_id FK,
amount DEC(15,2) NOT NULL,
category VARCHAR(80) NOT NULL, note TEXT,
expense_date DATE NOT NULL,
adjustment_of INT UNSIGNED NULL  FK → expenses(id),
idempotency_key VARCHAR(64) NULL,
created_by FK, created_at,
UNIQUE (company_id, idempotency_key)
INDEX (company_id, expense_date)
```

### `period_locks` (passive at launch)
```
id, company_id FK, locked_from DATE, locked_to DATE,
locked_at, locked_by FK, reason VARCHAR(200)
UNIQUE (company_id, locked_from, locked_to)
```

---

## H. Governance

### `telegram_updates` (dedup inbox)
```
update_id BIGINT UNSIGNED PRIMARY KEY,
received_at DATETIME NOT NULL DEFAULT current_timestamp()
```

### `api_idempotency` (volatile 24 h cache)
```
id BIGINT UNSIGNED PK,
company_id FK, user_id FK NULL,
idempotency_key VARCHAR(64) NOT NULL,
request_hash CHAR(64) NOT NULL,
response_code SMALLINT UNSIGNED NOT NULL,
response_body MEDIUMTEXT NOT NULL,
created_at, expires_at,
UNIQUE (company_id, user_id, idempotency_key),
INDEX (expires_at)
```

### `fiscal_events` (append-only)
```
id, company_id FK, event_type VARCHAR(40), ref_type, ref_id,
payload_json JSON NOT NULL,
status ENUM('pending','submitted','acknowledged','failed','skipped') DEFAULT 'pending',
provider VARCHAR(40) NULL,
provider_tx_id VARCHAR(80) NULL,
submitted_at, acknowledged_at, error_message TEXT,
created_at,
INDEX (company_id, status),
INDEX (ref_type, ref_id)
```

### `notifications` (FR-21)
```
id, company_id FK NULL, user_id FK NULL, channel ENUM('telegram','in_app','email','sms') DEFAULT 'telegram',
topic VARCHAR(40), title VARCHAR(200), body TEXT, payload_json JSON NULL,
status ENUM('queued','sent','failed','read') DEFAULT 'queued',
scheduled_at, sent_at, read_at, idempotency_key VARCHAR(64) NULL,
created_at,
UNIQUE (company_id, idempotency_key),
INDEX (status, scheduled_at)
```

---

## I. Rename / cleanup items (Phase 06, tracked here for visibility)

- `invoice_items.unit` ENUM has Mojibake values. Replace by ENUM values `'шт','кг','л','упак'` and backfill.
- `products.unit` same cleanup.
- `products.purchase_price` kept for history but no longer the authoritative cost source (that is `wac_cost` + `cost_at_sale`).
- `invoices.payment_status` duplicates `invoices.status` partially. Deprecate (keep writing both from app during transition; drop in a later migration after owner approval).
