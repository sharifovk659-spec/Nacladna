# ROLES & PERMISSIONS

Single source for FR-20 (employees, roles, permissions) and tenant isolation. Supersedes the draft matrix in `BUSINESS-LOGIC.md` §7.

---

## 1. Principles

- **Tenant isolation first.** Permission check is only evaluated after a `company_id` filter has already excluded all other tenants. No permission grants cross-tenant access (except platform `super_admin`).
- **Default deny.** Any permission not listed for a role is denied.
- **Overrides are additive, per user.** `company_user_permissions(company_user_id, permission_slug, granted)` lets an owner add or remove a specific permission for a specific user beyond their role's defaults.
- **Permissions are slugs.** Modules prefix the slug (`invoices.create`, `payments.adjust`).
- **Super admin** is platform-level, distinct from `owner`. Super admin never automatically has tenant write access; cross-tenant reads log a `super_admin_cross_tenant_read` row.

---

## 2. Tenant roles

| Slug | Intent |
|---|---|
| `owner` | Company founder; cannot be removed; one per company at launch. |
| `admin` | Full day-to-day admin; can manage employees and settings. |
| `manager` | Operations lead; sells, buys, adjusts debt, views reports. |
| `cashier` | Front-desk; records sales and payments. |
| `accountant` | Finances; adjusts, reconciles, views reports; no stock changes. |
| `sales_agent` | Field agent; operates agent day flow. |

Role is stored on `company_users.role`. A user may belong to multiple companies, each with a different role.

---

## 3. Permission catalog (initial)

Grouped by module. Each permission is a tenant-scoped check unless noted.

### Access & meta
- `dashboard.view`
- `profile.view`
- `profile.update`

### Clients (FR-04)
- `clients.view`
- `clients.create`
- `clients.update`
- `clients.delete` — soft-delete only

### Products, categories, warehouses (FR-05, FR-06)
- `products.view`
- `products.manage` — create/update/archive
- `categories.manage`
- `warehouses.view`
- `warehouses.manage`

### Suppliers & purchases (FR-07, FR-08)
- `suppliers.view`
- `suppliers.manage`
- `purchases.view`
- `purchases.create`
- `purchases.confirm`
- `supplier_payments.create`
- `supplier_payments.adjust`

### Inventory (FR-14, FR-15)
- `inventory.transfer`
- `inventory.count.start`
- `inventory.count.approve`
- `inventory.write_off`
- `inventory.allow_negative` — **not granted** to any default role

### Orders (FR-09)
- `orders.view`
- `orders.create`
- `orders.confirm`
- `orders.fulfill`
- `orders.cancel`

### Invoices (FR-10)
- `invoices.view`
- `invoices.create` — create drafts and confirm
- `invoices.create_draft_only` — can only save drafts; confirmation gated
- `invoices.confirm`
- `invoices.cancel`
- `invoices.delete_draft`
- `invoices.pdf`
- `invoices.share`

### Debts & payments (FR-11, FR-12)
- `debts.view`
- `debts.manage` — multi-invoice apply, advance operations
- `payments.create`
- `payments.adjust` — reversal, refund
- `advances.create`
- `advances.allocate`
- `advances.refund`

### Returns (FR-13)
- `returns.view`
- `returns.create`
- `returns.confirm`
- `returns.refund_cash` — initiating a cash refund

### Finance (FR-17, FR-18)
- `cash.view`
- `cash.transfer`
- `expenses.view`
- `expenses.create`
- `expenses.adjust`

### Reports (FR-19)
- `reports.sales`
- `reports.debtors`
- `reports.cash`
- `reports.profit`

### Agent (FR-16)
- `agent.operate_day` — open/assign/sell/settle on their own day
- `agent.view_own` — restrict to own entities
- `agent.settle_confirm` — owner-side confirmation of settlement
- `agent.shortage_adjust`

### Employees (FR-20)
- `employees.view`
- `employees.invite`
- `employees.update`
- `employees.remove`

### Subscription & billing (FR-22)
- `subscription.view`
- `subscription.request_renewal`

### Settings (FR-23)
- `settings.view`
- `settings.update`

### Audit (FR-24)
- `audit.view`

### Platform (super admin)
- `platform.companies.view`
- `platform.companies.suspend`
- `platform.companies.extend`
- `platform.audit.view`
- `platform.impersonate` — OFF by default (D-012)

---

## 4. Default matrix

Tick = granted by default. "own" = scoped to entities created by or assigned to this user.

| Permission | owner | admin | manager | cashier | accountant | sales_agent |
|---|---|---|---|---|---|---|
| `dashboard.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `clients.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `clients.create` | ✓ | ✓ | ✓ | ✓ | – | ✓ |
| `clients.update` | ✓ | ✓ | ✓ | – | – | – |
| `clients.delete` | ✓ | ✓ | – | – | – | – |
| `products.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `products.manage` | ✓ | ✓ | – | – | – | – |
| `categories.manage` | ✓ | ✓ | – | – | – | – |
| `warehouses.view` | ✓ | ✓ | ✓ | ✓ | ✓ | – |
| `warehouses.manage` | ✓ | ✓ | – | – | – | – |
| `suppliers.view` | ✓ | ✓ | ✓ | – | ✓ | – |
| `suppliers.manage` | ✓ | ✓ | – | – | – | – |
| `purchases.view` | ✓ | ✓ | ✓ | – | ✓ | – |
| `purchases.create` | ✓ | ✓ | ✓ | – | – | – |
| `purchases.confirm` | ✓ | ✓ | ✓ | – | – | – |
| `supplier_payments.create` | ✓ | ✓ | ✓ | ✓ | ✓ | – |
| `supplier_payments.adjust` | ✓ | ✓ | – | – | ✓ | – |
| `inventory.transfer` | ✓ | ✓ | ✓ | – | – | – |
| `inventory.count.start` | ✓ | ✓ | ✓ | – | – | – |
| `inventory.count.approve` | ✓ | ✓ | – | – | – | – |
| `inventory.write_off` | ✓ | ✓ | – | – | – | – |
| `inventory.allow_negative` | – | – | – | – | – | – |
| `orders.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `orders.create` | ✓ | ✓ | ✓ | ✓ | – | ✓ |
| `orders.confirm` | ✓ | ✓ | ✓ | – | – | – |
| `orders.fulfill` | ✓ | ✓ | ✓ | – | – | ✓ |
| `orders.cancel` | ✓ | ✓ | ✓ | – | – | – |
| `invoices.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `invoices.create` | ✓ | ✓ | ✓ | ✓ | – | ✓ |
| `invoices.confirm` | ✓ | ✓ | ✓ | ✓ | – | ✓ |
| `invoices.cancel` | ✓ | ✓ | ✓ | – | – | – |
| `invoices.delete_draft` | ✓ | ✓ | – | – | – | – |
| `invoices.pdf` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `invoices.share` | ✓ | ✓ | ✓ | ✓ | – | own |
| `debts.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `debts.manage` | ✓ | ✓ | ✓ | – | ✓ | – |
| `payments.create` | ✓ | ✓ | ✓ | ✓ | – | ✓ |
| `payments.adjust` | ✓ | ✓ | – | – | ✓ | – |
| `advances.create` | ✓ | ✓ | ✓ | ✓ | – | ✓ |
| `advances.allocate` | ✓ | ✓ | ✓ | – | ✓ | – |
| `advances.refund` | ✓ | ✓ | – | – | ✓ | – |
| `returns.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `returns.create` | ✓ | ✓ | ✓ | – | – | ✓ |
| `returns.confirm` | ✓ | ✓ | ✓ | – | – | – |
| `returns.refund_cash` | ✓ | ✓ | – | – | ✓ | – |
| `cash.view` | ✓ | ✓ | ✓ | ✓ | ✓ | own |
| `cash.transfer` | ✓ | ✓ | – | – | ✓ | – |
| `expenses.view` | ✓ | ✓ | ✓ | – | ✓ | – |
| `expenses.create` | ✓ | ✓ | ✓ | ✓ | ✓ | – |
| `expenses.adjust` | ✓ | ✓ | – | – | ✓ | – |
| `reports.sales` | ✓ | ✓ | ✓ | – | ✓ | own |
| `reports.debtors` | ✓ | ✓ | ✓ | – | ✓ | own |
| `reports.cash` | ✓ | ✓ | – | – | ✓ | – |
| `reports.profit` | ✓ | ✓ | – | – | ✓ | – |
| `agent.operate_day` | – | – | – | – | – | ✓ |
| `agent.view_own` | – | – | – | – | – | ✓ |
| `agent.settle_confirm` | ✓ | ✓ | ✓ | – | ✓ | – |
| `agent.shortage_adjust` | ✓ | ✓ | – | – | ✓ | – |
| `employees.view` | ✓ | ✓ | – | – | – | – |
| `employees.invite` | ✓ | ✓ | – | – | – | – |
| `employees.update` | ✓ | ✓ | – | – | – | – |
| `employees.remove` | ✓ | – | – | – | – | – |
| `subscription.view` | ✓ | ✓ | – | – | ✓ | – |
| `subscription.request_renewal` | ✓ | – | – | – | – | – |
| `settings.view` | ✓ | ✓ | – | – | ✓ | – |
| `settings.update` | ✓ | ✓ | – | – | – | – |
| `audit.view` | ✓ | ✓ | – | – | ✓ | – |

---

## 5. Enforcement

- Every HTTP route runs `CompanyMiddleware` → `PermissionMiddleware::require(<slug>)`.
- Writes additionally check `SubscriptionMiddleware::requireWrite()`.
- Permission denial on write returns HTTP 403 `FORBIDDEN` with `details.permission=<slug>`.
- Over-ride table checked after role lookup:
```
effective_allowed(user, slug) =
     company_user_permissions.granted             if row exists for (user, slug)
  else role_permissions includes slug             # from role_permissions table
```

---

## 6. Super admin boundaries

- `super_admin` can view any tenant, suspend/renew subscriptions, read audit logs.
- `super_admin` cannot create/update/delete tenant-domain rows by default (no impersonation).
- Impersonation (D-012) is opt-in per platform instance; when enabled, a short-lived "impersonation session" is granted and every mutation is logged with both actor ids (platform user + impersonated tenant user).

---

## 7. Invariants rooted here

- **I-ROLE-01:** No query returns a tenant row without a `company_id = ?` filter or an explicit super-admin cross-tenant permission check.
- **I-ROLE-02:** `inventory.allow_negative` is not granted by default to any role; grant is per-user and time-bounded if possible.
- **I-ROLE-03:** Super admin writes to tenant data require impersonation and leave both actor ids in audit log.
- **I-ROLE-04:** Employee removal does not hard-delete historical rows the user created; it only sets `company_users.status='removed'`.
