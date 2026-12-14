# PRODUCT REQUIREMENTS — SAVFIN Wholesale

Scope: full commercial SaaS CRM for wholesale distribution in Tajikistan. Successor name of the current `nakladna.inovaauto.com` product. This document is the single source of truth for scope.

Statuses used per-FR:
- **IMPLEMENTED** — code + migration + manual check passed.
- **PARTIAL** — code exists, acceptance criteria incomplete.
- **PLANNED** — not yet started; design or code pending.
- **NOT VERIFIED** — code present but cannot be confirmed without production or browser access.

---

## 1. Product one-liner

A cloud CRM that lets a wholesaler issue goods to shops on credit, track per-shop debt, accept partial payments, manage sales reps, and see cash and goods movement — all via a web panel and a Telegram Mini App.

## 2. Users and parts

Four parts, shared backend:

1. **Web CRM** — primary interface for owners, managers, accountants.
2. **Telegram Mini App** — fast mobile-first interface tied to Telegram identity.
3. **Super Admin** — platform operators (tenant management, billing, support).
4. **Marketing Website** — public-facing product site and pilot funnel.

User roles (tenant level): `owner`, `admin`, `manager`, `cashier`, `accountant`, `sales_agent` (new). Platform level: `super_admin`.

## 3. Trade models supported

- **Direct-from-warehouse sale** — standard invoice from current stock.
- **Pre-order** — invoice promises delivery; stock reserved; later fulfilled.
- **Van sales** — sales agent carries pre-assigned stock, sells, returns unsold, settles cash.

## 4. Functional requirements

Each FR below carries a stable id. Current state reflects the HEAD of `master` (commit `9b3a8ca`) with migrations 014–018 applied locally.

### FR-01 — Authorization
- **Purpose:** Secure identification of a user, mapping to a tenant.
- **Users:** All tenant roles.
- **Capabilities:** Telegram WebApp login (initData HMAC-SHA256); session cookie; logout; mock login (local only, gated).
- **Links:** FR-02 (tenant binding), FR-20 (roles), FR-24 (audit).
- **Limits:** No password-based login for end-users; admin login for super admin only.
- **Acceptance:** Fresh Telegram user → first login creates `users` row; subsequent logins update; session invalidates on logout; mock login never activates when `APP_ENV=production`.
- **Current state:** **IMPLEMENTED** (needs real browser E2E in Telegram Web — see Phase 12).

### FR-02 — Companies & multi-tenancy
- **Purpose:** Isolate data per tenant.
- **Users:** owner, admin.
- **Capabilities:** Onboarding (company create), owner role assignment, locale, currency, timezone.
- **Links:** every tenant table carries `company_id`; FR-20 ties users to companies.
- **Limits:** One active owner per company; cross-tenant reads forbidden.
- **Acceptance:** User B cannot read, update, or delete entities of Company A (HTTP 404); admin panel shows aggregated but role-respecting data.
- **Current state:** **IMPLEMENTED** (isolation confirmed by audit).

### FR-03 — Dashboard
- **Purpose:** At-a-glance tenant KPIs.
- **Users:** owner, admin, manager.
- **Capabilities:** invoice count, client count, product count, total sales, total paid, total debt, subscription status.
- **Links:** FR-10, FR-11, FR-12, FR-22.
- **Limits:** Excludes cancelled and soft-deleted.
- **Acceptance:** Counters reconcile with the raw ledger within the same filters used in `/invoices`.
- **Current state:** **PARTIAL** (works; alignment with admin view fixed locally; needs cross-view parity test in Phase 06).

### FR-04 — Clients (shops)
- **Purpose:** Catalog of shops a wholesaler sells to on credit.
- **Capabilities:** CRUD, opening debt, phone/address, soft status (`active|inactive`).
- **Links:** FR-10, FR-11, FR-16.
- **Limits:** Phone uniqueness per company (recommended, not yet enforced — PLANNED).
- **Acceptance:** Client created in Company A invisible to Company B.
- **Current state:** **IMPLEMENTED**.

### FR-05 — Products, categories, units
- **Purpose:** Catalog of goods.
- **Capabilities:** CRUD; SKU; barcode; unit (enum); purchase price; sale price; stock quantity; status.
- **Links:** FR-06 (warehouse), FR-08, FR-10.
- **Limits:** Current schema has no `categories` table yet.
- **Acceptance:** Product sellable; price/stock editable; category filter available on list.
- **Current state:** **PARTIAL** (products IMPLEMENTED; categories PLANNED in Phase 08).

### FR-06 — Warehouses
- **Purpose:** Stock per physical location.
- **Capabilities:** Multiple warehouses per company; stock per (product, warehouse).
- **Links:** FR-08, FR-10, FR-14, FR-15.
- **Limits:** Not present in current schema.
- **Acceptance:** Transfer A→B reduces A, increases B, audit trail.
- **Current state:** **PLANNED**.

### FR-07 — Suppliers
- **Purpose:** Vendors from whom goods are purchased.
- **Capabilities:** CRUD; purchase history; payables.
- **Links:** FR-08.
- **Current state:** **PLANNED**.

### FR-08 — Purchases / inbound
- **Purpose:** Record receipt of goods into a warehouse; update stock & costs.
- **Links:** FR-05 (cost), FR-07, FR-06.
- **Acceptance:** Inbound increases stock; historical purchase price kept per lot or rolling average (to decide in Phase 02).
- **Current state:** **PLANNED**.

### FR-09 — Orders
- **Purpose:** Pre-order / reservation lifecycle.
- **Capabilities:** Order → fulfilled → invoiced.
- **Links:** FR-05 (reservation), FR-10, FR-16.
- **Current state:** **PLANNED**.

### FR-10 — Invoices (накладные)
- **Purpose:** The sale document, the heart of debt tracking.
- **Capabilities:** CRUD; numbering (`NK-XXXXXX`); items; subtotal; discount; total; paid_amount; debt_amount; statuses `draft|unpaid|partial|paid|cancelled`; PDF; public QR share; duplicate; cancel; soft-delete.
- **Links:** FR-04, FR-05, FR-11, FR-12, FR-13.
- **Limits:** `draft` must not change stock (to enforce in Phase 02/08); `cancelled` reverses stock (to formalize in Phase 02/08).
- **Acceptance:** 5-step debt lifecycle test passes (see §6); overpayment blocked; duplicate submit blocked by idempotency key (not yet wired).
- **Current state:** **PARTIAL** (CRUD + PDF + QR work; `idempotency_key` column exists but unused; stock interaction not implemented).

### FR-11 — Debt (debts)
- **Purpose:** Per-client debt view & payment acceptance.
- **Capabilities:** Debtors list; per-client detail; pay per-invoice.
- **Links:** FR-10, FR-12.
- **Acceptance:** Debt per invoice = total − paid; per client = sum + opening_debt; status recomputed on every payment.
- **Current state:** **IMPLEMENTED** (functional check in audit: 5000 → 2000 → 1000 → 2000 → 0 ✅).

### FR-12 — Payments & advances
- **Purpose:** Accept money against an invoice or as advance.
- **Capabilities:** Methods `cash|card|bank|transfer|other`; linked to invoice & client; within transaction; overpayment blocked.
- **Links:** FR-11, FR-17.
- **Limits:** Pure advances (no invoice) not yet modelled.
- **Acceptance:** No double-posting; concurrent payments produce correct final debt.
- **Current state:** **PARTIAL** (per-invoice payment IMPLEMENTED; advances PLANNED).

### FR-13 — Returns
- **Purpose:** Return goods against a specific invoice.
- **Capabilities:** Full or partial return; reverse stock; reduce debt or refund.
- **Links:** FR-10, FR-11, FR-12.
- **Current state:** **PLANNED**.

### FR-14 — Transfers between warehouses
- **Current state:** **PLANNED**.

### FR-15 — Inventory counts & write-offs
- **Current state:** **PLANNED**.

### FR-16 — Sales agents (torg. predstaviteli)
- **Purpose:** Field reps with assigned stock and collected cash.
- **Capabilities:** Assign stock morning; register sales/invoices from mobile; register collections; evening settlement; agent cash separate from company cash until settlement.
- **Links:** FR-05, FR-10, FR-12, FR-17.
- **Current state:** **PLANNED**.

### FR-17 — Finance & cash movement
- **Capabilities:** Cash accounts; incoming (payments, returns-to-cash); outgoing (expenses, refunds); balance.
- **Current state:** **PLANNED**.

### FR-18 — Expenses
- **Capabilities:** Operational expense recording linked to cash accounts.
- **Current state:** **PLANNED**.

### FR-19 — Reports
- **Capabilities:** Sales by period/client/product/agent; debtors aging; cash movement; P&L (gross).
- **Links:** every transactional module.
- **Current state:** **PARTIAL** (dashboard summary only).

### FR-20 — Employees, roles, permissions
- **Capabilities:** Invite via Telegram deep link `/start join_<token>`; role assignment; per-permission override.
- **Links:** FR-01, FR-24.
- **Roles:** `owner`, `admin`, `manager`, `cashier`, `accountant` (+ `sales_agent` in Phase 09).
- **Current state:** **IMPLEMENTED** (RBAC migration 017 applied; UI partial per earlier uncommitted work).

### FR-21 — Notifications
- **Capabilities:** Telegram push; later in-app; later email/SMS. Triggers: subscription expiring, payment received, large debt.
- **Current state:** **PLANNED**.

### FR-22 — Subscriptions & tariffs
- **Capabilities:** Trial; active; expired; renewal; price history; admin extend. Read-only mode after expiry preserves data.
- **Links:** FR-02, FR-26.
- **Current state:** **IMPLEMENTED** (migrations 014, 015, 018 present; expired-trial correctly marked after audit fix).

### FR-23 — Company settings
- **Capabilities:** Name, phone, address, logo, locale (ru/tj), timezone, currency.
- **Links:** FR-02, FR-10 (branding on PDF).
- **Current state:** **IMPLEMENTED**.

### FR-24 — Audit Log
- **Capabilities:** Every significant action logged (`activity_logs`): actor, action, entity, metadata, IP, timestamp.
- **Current state:** **PARTIAL** (table + logger exist; coverage incomplete).

### FR-25 — Import / Export
- **Capabilities:** CSV/XLSX import for clients, products; export of invoices, debts, reports.
- **Current state:** **PLANNED**.

### FR-26 — Super Admin
- **Capabilities:** Company list; suspend; extend subscription; view activity logs; impersonation (optional, flagged).
- **Links:** FR-02, FR-22, FR-24.
- **Current state:** **PARTIAL** (basic admin dashboard present; cross-tenant drilldown and billing UI to expand in Phase 13).

### FR-27 — Marketing website
- **Capabilities:** Public pages; pricing; pilot signup; localization.
- **Current state:** **PLANNED**.

---

## 5. Non-negotiable business principles

1. **Strict tenant isolation.** Every query on tenant data filters by `company_id`.
2. **Drafts are inert.** A draft invoice does not consume stock, nor appear in financial reports.
3. **A confirmed sale is counted once.** Status transitions must be idempotent.
4. **A payment is not a sale.** Payments reduce debt; they never create revenue twice.
5. **A return is linked to the source invoice.** Orphan returns are not allowed.
6. **Confirmed financial operations are not silently deletable.** Only adjustment entries reverse them, with full audit.
7. **Negative stock is blocked by default.** An explicit permission can override.
8. **Money math on backend with DECIMAL.** Never in JavaScript; never in float.
9. **Double-submit protection.** Every state-changing request carries an idempotency key or a form token.
10. **Historical cost is preserved on sale.** Later price changes do not rewrite past profit.
11. **Agent money is separate from company cash.** Until settlement reconciles, agent debt is a receivable.
12. **Sales, cash inflows, debt, and profit are separate concepts.** No single counter represents all four.
13. **Subscription expiry freezes writes, preserves reads.** No data is deleted on expiry.
14. **Every significant action goes to the Audit Log.**
15. **Web and Telegram share the same business logic.** Shared backend; UI differs.
16. **An internal invoice is not a fiscal receipt.** Fiscal integration is designed later (Phase after 18) once official Tajikistan requirements are confirmed.

These are principles, not implementation. Formulas and exceptions are derived in Phase 02.

## 6. Canonical acceptance scenarios (used repeatedly)

- **S-DEBT-01 — 5 000 TJS debt lifecycle:** create invoice 5 000 → pay 2 000 → pay 1 000 → pay 2 000 → debt=0 and status=paid. Overpayment of 1 TJS must be rejected.
- **S-RET-01 — Return after partial pay:** invoice 1 000, paid 300, return 1 unit worth 400 → debt adjusted to 300 (= 600 − 300 already paid? decision in Phase 02); stock returns.
- **S-AGENT-01 — Van sale day:** assign stock → 10 sales (5 cash, 5 credit) → return unsold → settle cash → agent balance = 0.
- **S-ISO-01 — Two companies:** user of Company A cannot read, write, or enumerate Company B entities.
- **S-SUB-01 — Expiry during work:** write attempt after `ends_at < NOW()` → 403 with "Подписка истекла", read still works, data preserved.
- **S-CONC-01 — Double-click pay:** two identical payment requests within 300 ms → only one payment row created.
- **S-IDEMP-01 — API retry:** two POST `/api/invoices` with same idempotency key → one invoice, two 200 responses.

Each scenario appears as an automated test by Phase 16.

## 7. Open product questions

Captured in `docs/DECISIONS.md` with status PROPOSED. Highlights:
- Cost method (FIFO vs. moving average)?
- Multi-currency scope? (currently TJS only).
- Fiscalization API binding — provider, when, cost.
- Agent commission scheme (per-invoice, per-period, per-product).
- Price lists per client segment vs. per client.
- Email/SMS channel vs. Telegram-only MVP.

These are blockers for Phase 02 unless the owner provides direction or accepts defaults.
