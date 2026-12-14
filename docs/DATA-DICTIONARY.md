# DATA DICTIONARY

Per-table field reference. Short description + full-list links on the big tables. Existing columns sourced from live `SHOW CREATE TABLE` on the local DB (MariaDB 10.4.32) on 2026-12-13.

Conventions in the "Type" column: `PK` primary key, `FK→t` foreign key, `U` part of a unique index, `I` indexed, `NN` not null, `D=x` default x.

---

## Existing tables (migrations 001–018)

### `companies`
| Field | Type | Notes |
|---|---|---|
| id | INT UNSIGNED, PK, AI | tenant surrogate |
| name | VARCHAR(200), NN | |
| owner_name | VARCHAR(200), NN | |
| phone | VARCHAR(30), NULL | |
| address | TEXT, NULL | |
| logo_path | VARCHAR(512), NULL | storage-rel path |
| currency | VARCHAR(10), NN, D='TJS' | D-003 ACCEPTED |
| timezone | VARCHAR(60), NN, D='Asia/Dushanbe' | D-014 |
| language | VARCHAR(10), NN, D='ru' | D-015 ACCEPTED |
| invoice_prefix | VARCHAR(20), NN, D='INV' | overwritten per code to 'NK'; migration can normalize later |
| next_invoice_number | INT UNSIGNED, NN, D=1 | monotonic per company; row-lock on `confirm` (D-032) |
| status | ENUM('active','suspended'), NN, D='active' | tenant kill-switch |
| created_at, updated_at | DATETIME, NN | |

### `users`
| Field | Type | Notes |
|---|---|---|
| id | INT UNSIGNED, PK, AI | |
| telegram_id | BIGINT UNSIGNED, NN, U | identity |
| telegram_username | VARCHAR(100), NULL | |
| first_name, last_name | VARCHAR(100), NN, D='' | |
| photo_url | VARCHAR(512), NULL | |
| phone | VARCHAR(30), NULL | |
| status | ENUM('active','blocked'), NN, D='active' | |
| last_login_at | DATETIME, NULL | |
| ts | | |

### `company_users`
| Field | Type | Notes |
|---|---|---|
| id | INT UNSIGNED, PK, AI | |
| company_id | FK→companies, NN | |
| user_id | FK→users, NN | |
| display_name | VARCHAR(200), NULL | role 017 added |
| role | ENUM('owner','admin','manager','cashier','accountant'), NN, D='cashier' | `sales_agent` added in Phase 03 migration |
| status | ENUM('active','inactive'), NN, D='active' | |
| created_at | | |
| U | (company_id, user_id) | one membership per tenant |

### `permissions`
| slug (PK, VARCHAR 64) | label | module |

### `role_permissions`
| role | permission_slug (FK→permissions) | PK composite |

### `company_user_permissions`
| company_user_id (FK) | permission_slug (FK) | granted TINYINT(1) D=1 | PK composite |

### `employee_invites`
| id, company_id FK, token_hash CHAR(64) U, display_name, role ENUM, created_by_user_id FK, expires_at, used_at, used_by_user_id FK NULL, status ENUM('pending','used','revoked','expired'), created_at |

### `clients`
| Field | Type | Notes |
|---|---|---|
| id | INT UNSIGNED, PK | |
| company_id | FK, NN | |
| name | VARCHAR(200), NN | I (company_id, name) |
| phone | VARCHAR(30), NULL | I (company_id, phone) |
| address | TEXT, NULL | |
| opening_debt | DECIMAL(15,2), NN, D=0 | brought-forward balance |
| status | ENUM('active','inactive'), NN, D='active' | |
| ts | | |

### `products`
| id, company_id FK, name, sku, barcode, unit ENUM (Mojibake — Phase 06 cleanup), purchase_price DEC(15,2) NULL, sale_price DEC(15,2) NN D=0, stock_quantity DEC(15,3) NN D=0, status ENUM('active','inactive') NN D='active', ts |

Phase 03 extensions: `category_id FK NULL`, `fractional TINYINT(1) NN D=0`, `pack_size DEC(15,3) NULL`, `wac_cost DEC(15,2) NULL`, `cost_unknown_flag TINYINT(1) NN D=1`, `default_warehouse_id FK NULL`, `unit_code VARCHAR(20) NN D='шт'`.

### `invoices`
| id, company_id FK, client_id FK NULL, created_by FK, invoice_number U(company_id,invoice_number), invoice_date DATE NN, subtotal DEC(15,2), discount DEC(15,2), total DEC(15,2), paid_amount DEC(15,2), debt_amount DEC(15,2), payment_status ENUM('unpaid','partial','paid'), notes TEXT NULL, status ENUM('draft','unpaid','partial','paid','cancelled'), pdf_path, idempotency_key VARCHAR(64) NULL (currently non-unique index — Phase 03 to make unique per company), deleted_at, deleted_by, ts |

Phase 03 additions: `source VARCHAR(40) D='direct'`, `order_id FK NULL`, `agent_day_id FK NULL`, `warehouse_id FK NULL`, `confirmed_at NULL`, `cancelled_at NULL`, `flags INT UNSIGNED D=0`.

### `invoice_items`
| id, invoice_id FK, product_id FK NULL ON DELETE SET NULL (preserves history when product deleted), product_name VARCHAR(200), unit (Mojibake — Phase 06), quantity DEC(15,3), unit_price DEC(15,2), discount DEC(15,2), line_total DEC(15,2), created_at |

Phase 03 additions: `cost_at_sale DEC(15,2) NULL`, `cost_unknown TINYINT(1) D=0`, `warehouse_id FK NULL`.

### `invoice_qr_codes`
| id, invoice_id FK U, company_id FK, public_uuid CHAR(36) U, public_url VARCHAR(512), qr_image_path NULL, scan_count INT UNSIGNED D=0, last_scanned_at NULL, is_active TINYINT(1) D=1, ts |

### `payments`
| id, company_id FK, invoice_id FK, client_id FK NULL, amount DEC(15,2) NN, payment_method ENUM('cash','card','bank','transfer','other') D='cash', note TEXT NULL, created_by FK, created_at |

Phase 03 additions: `adjustment_of FK NULL`, `idempotency_key VARCHAR(64) NULL`, `cash_account_id FK NULL`, `source ENUM('cash','advance','return_credit','adjustment') D='cash'`, `batch_id CHAR(36) NULL`, `agent_day_id FK NULL`.

### `subscriptions`
| id, company_id FK, plan ENUM('trial','business') D='trial', period_months TINYINT UNSIGNED NULL, trial_start NULL, trial_end NULL, starts_at NULL, ends_at NULL, status ENUM('trial','active','expired','cancelled') D='trial', ts |

### `subscription_history`
| id, company_id FK, subscription_id NULL, action VARCHAR(40), plan VARCHAR(32), period_months, price_som DEC(10,2) NULL, starts_at, ends_at, status VARCHAR(32), actor_type ENUM('system','admin','user') D='system', actor_id NULL, notes VARCHAR(500) NULL, created_at |

### `activity_logs`
| id, company_id FK NULL, user_id FK NULL, action VARCHAR(100), entity_type VARCHAR(50) NULL, entity_id INT UNSIGNED NULL, metadata_json LONGTEXT (JSON valid), ip_address VARCHAR(45) NULL, created_at |

### `migrations`
| id, migration VARCHAR(255) U, executed_at |

---

## New tables (Phase 03 design)

### `categories`
`id, company_id FK, parent_id FK NULL, name, slug, ts` — U (company_id, name, parent_id).

### `product_units`
`id, company_id FK NULL (global if NULL), code VARCHAR(20), label VARCHAR(80), is_fractional TINYINT(1), scale TINYINT, pack_size DEC(15,3) NULL` — U (company_id, code).

### `warehouses`
`id, company_id FK, name, kind ENUM('main','branch','agent_virtual') D='main', owner_user_id FK NULL, status ENUM('active','archived') D='active', ts` — U (company_id, name), I (company_id, kind), I (company_id, owner_user_id).

### `product_stock`
`product_id FK, warehouse_id FK, company_id NN (redundant), qty DEC(15,3) NN D=0, updated_at` — PK (product_id, warehouse_id), CHECK (qty >= 0).

### `suppliers`
`id, company_id FK, name, phone, address TEXT, opening_payable DEC(15,2) D=0, status, ts`.

### `inbound_receipts`
`id, company_id FK, supplier_id FK, warehouse_id FK, receipt_number, receipt_date, subtotal, discount, total DEC(15,2), status ENUM('draft','confirmed','cancelled'), confirmed_at, cancelled_at, created_by FK, idempotency_key NULL, notes, ts` — U (company_id, receipt_number), U (company_id, idempotency_key).

### `inbound_lines`
`id, receipt_id FK, product_id FK NULL, product_name, qty DEC(15,3), cost_unit DEC(15,2), line_total DEC(15,2)`.

### `supplier_payments`
`id, company_id FK, supplier_id FK, amount DEC(15,2), method ENUM, cash_account_id FK NULL, note, created_by FK, created_at, adjustment_of FK NULL, idempotency_key NULL` — U (company_id, idempotency_key).

### `supplier_returns` + `supplier_return_lines`
Shape as inbound.

### `stock_movements`
`id BIGINT PK, company_id FK, product_id FK, warehouse_id FK, qty_delta DEC(15,3) NN, reason VARCHAR(40), cost_unit DEC(15,2) NULL, ref_type VARCHAR(40) NULL, ref_id BIGINT NULL, created_by FK NULL, created_at`.

### `write_offs`
`id, company_id FK, product_id FK, warehouse_id FK, qty, cost_at_write_off DEC(15,2), reason ENUM('shortage','damage','expired','return_damaged','other'), ref_type, ref_id, created_by, created_at`.

### `inventory_counts`
`id, company_id FK, warehouse_id FK, status ENUM('draft','approved','cancelled'), started_at, approved_at NULL, approved_by FK NULL, notes TEXT`.

### `inventory_count_lines`
`id, count_id FK, product_id FK, expected DEC(15,3), counted DEC(15,3)`.

### `inventory_transfers`
`id, company_id FK, src_warehouse_id FK, dst_warehouse_id FK, mode ENUM('immediate','two_phase') D='immediate', status ENUM('draft','confirmed','in_transit','received','cancelled'), ts`.

### `inventory_transfer_lines`
`id, transfer_id FK, product_id FK, qty DEC(15,3), received_qty DEC(15,3) NULL`.

### `orders`
`id, company_id FK, client_id FK, status ENUM('draft','confirmed','fulfilled','cancelled'), order_date, promised_date NULL, warehouse_id FK, created_by FK, notes, ts`.

### `order_lines`
`id, order_id FK, product_id FK, qty DEC(15,3), unit_price DEC(15,2)`.

### `client_advances`
`id, company_id FK, client_id FK, amount_initial DEC(15,2), amount_remaining DEC(15,2), method ENUM, cash_account_id FK NULL, status ENUM('active','fully_applied','refunded','reversed'), idempotency_key VARCHAR(64) NULL, created_by FK, created_at` — U (company_id, idempotency_key).

### `advance_allocations`
`id, advance_id FK, invoice_id FK, amount DEC(15,2), created_by FK, created_at`.

### `returns`
`id, company_id FK, invoice_id FK, status ENUM('draft','confirmed','cancelled'), return_date, credit_amount DEC(15,2) D=0, created_by FK, idempotency_key NULL, ts`.

### `return_lines`
`id, return_id FK, invoice_item_id FK, product_id FK NULL, qty DEC(15,3), condition ENUM('intact','damaged') D='intact', unit_price DEC(15,2), line_credit DEC(15,2), cost_restore DEC(15,2) NULL`.

### `agent_days`
`id, company_id FK, agent_user_id FK, agent_virtual_warehouse_id FK, day_date DATE, status ENUM('open','sales','settling','closed'), opened_at, closed_at NULL, closed_by FK NULL` — U (company_id, agent_user_id, day_date).

### `agent_assignments`
`id, company_id FK, agent_day_id FK, product_id FK, qty DEC(15,3), src_warehouse_id FK, created_at`.

### `cash_accounts`
`id, company_id FK, name, owner_type ENUM('company','agent'), owner_user_id FK NULL, currency CHAR(3) D='TJS', opening_balance DEC(15,2) D=0, status ENUM('active','archived') D='active', ts` — U (company_id, name, owner_type, owner_user_id).

### `cash_movements`
`id BIGINT PK, company_id FK, cash_account_id FK, amount_in DEC(15,2) D=0, amount_out DEC(15,2) D=0, role ENUM(...), ref_type, ref_id, transfer_id CHAR(36) NULL, batch_id CHAR(36) NULL, idempotency_key VARCHAR(64) NULL, adjustment_of BIGINT FK NULL, created_by FK, created_at` — U (company_id, idempotency_key), CHECK (one of in/out > 0, other = 0).

### `cash_transfers`
`id, company_id FK, transfer_id CHAR(36) U, from_cash_account_id FK, to_cash_account_id FK, amount DEC(15,2), note, created_by FK, created_at`.

### `expenses`
`id, company_id FK, cash_account_id FK, amount DEC(15,2), category VARCHAR(80), note TEXT, expense_date DATE, adjustment_of FK NULL, idempotency_key NULL, created_by FK, created_at` — U (company_id, idempotency_key).

### `period_locks`
`id, company_id FK, locked_from DATE, locked_to DATE, locked_at, locked_by FK, reason VARCHAR(200)` — U (company_id, locked_from, locked_to).

### `telegram_updates`
`update_id BIGINT PK, received_at`.

### `api_idempotency`
`id, company_id FK, user_id FK NULL, idempotency_key VARCHAR(64), request_hash CHAR(64), response_code SMALLINT UNSIGNED, response_body MEDIUMTEXT, created_at, expires_at` — U (company_id, user_id, idempotency_key).

### `fiscal_events`
`id, company_id FK, event_type VARCHAR(40), ref_type, ref_id, payload_json JSON, status ENUM('pending','submitted','acknowledged','failed','skipped') D='pending', provider VARCHAR(40) NULL, provider_tx_id NULL, submitted_at, acknowledged_at, error_message TEXT, created_at`.

### `notifications`
`id, company_id FK NULL, user_id FK NULL, channel ENUM('telegram','in_app','email','sms') D='telegram', topic VARCHAR(40), title VARCHAR(200), body TEXT, payload_json JSON NULL, status ENUM('queued','sent','failed','read') D='queued', scheduled_at, sent_at, read_at, idempotency_key NULL, created_at` — U (company_id, idempotency_key).

---

## Column-level invariants worth repeating

- `payments.amount` is allowed to be negative only when `adjustment_of IS NOT NULL` (reversal). App-level check; also intend a `CHECK` in Phase 15.
- `cash_movements` has `CHECK (amount_in > 0 XOR amount_out > 0)`.
- `product_stock.qty` has `CHECK (qty >= 0)`; override only via app-level permission.
- `invoices.debt_amount = invoices.total − invoices.paid_amount` is enforced at application layer; a periodic job compares and alerts.
