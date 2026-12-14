# DECISIONS (ADR-lite)

One row per decision. Status: `PROPOSED | ACCEPTED | SUPERSEDED | REJECTED | OPEN`. "OPEN" means a blocker that requires owner input.

| # | Title | Status | Owner input needed? | Notes |
|---|---|---|---|---|
| D-001 | Product name "SAVFIN Wholesale" vs. "Nakladna Cloud" | PROPOSED | Yes | Code and domain stay unchanged until Phase 14. Internal docs use SAVFIN Wholesale. |
| D-002 | Stock cost method: FIFO vs. moving average | **ACCEPTED** | — | **Moving Weighted Average Cost (WAC)** per `(company_id, product_id)`. Recomputed on every inbound. Historical `cost_at_sale` snapshot preserved per invoice line (principle 10). Formula and edge cases in `INVENTORY-LOGIC.md` §3. |
| D-003 | Currency: TJS only vs. multi-currency | **ACCEPTED** | — | MVP: TJS only. Multi-currency deferred post-18. |
| D-004 | Fiscalization: provider & timing | **ACCEPTED (deferred)** | — | Fiscal-API binding deferred until Tajikistan requirements are confirmed. Architecture must leave a hook: an append-only `fiscal_events` table + a dispatcher interface that today writes a stub row and later calls the provider. Does not block MVP. See `FINANCIAL-LOGIC.md` §9. |
| D-005 | Idempotency key: client-generated vs. server-generated | PROPOSED | No | Client-generated UUID in header `Idempotency-Key`, stored in `invoices.idempotency_key`. Phase 06. |
| D-006 | Draft invoices and stock | PROPOSED | No | Drafts never touch stock; confirming a draft is an atomic reservation. |
| D-007 | Cancellation of a paid invoice | PROPOSED | Yes | Default: must be done through a return, not cancel. Cancel is allowed only for `draft` and `unpaid` with zero payments. |
| D-008 | Negative stock | **ACCEPTED** | — | Blocked by default. Override via per-role permission `inventory.allow_negative`. Consolidated with D-033. |
| D-009 | Agent cash separation | PROPOSED | No | Agent has a virtual cash account; settlement transfers to company cash. |
| D-010 | Mini App iframe policy | ACCEPTED (local) | Yes (for deploy) | Per-route CSP `frame-ancestors https://web.telegram.org https://*.telegram.org 'self'`; Admin keeps `X-Frame-Options: SAMEORIGIN`. Already in stabilization patch. |
| D-011 | Session cookie for Mini App context | ACCEPTED (local) | Yes (for deploy) | `SameSite=None; Secure` in Mini App routes under production. |
| D-012 | Super admin impersonation | **ACCEPTED** | — | OFF by default. Opt-in per platform; if enabled, every mutation logs both platform actor id and impersonated tenant user id. |
| D-013 | Backups: restore cadence | **ACCEPTED** | — | **Daily** DB dump + weekly automated restore drill into throwaway DB. Retention: 30 daily + 12 weekly. |
| D-014 | Timezone | ACCEPTED | — | `Asia/Dushanbe` fixed. |
| D-015 | Language scope | **ACCEPTED** | — | ru + tj at launch; en post-18. UI strings keyed via i18n; `companies.language` is tenant-level default; user-level preference layered on top. |
| D-016 | Payment methods ENUM | ACCEPTED | — | `cash|card|bank|transfer|other` as present. |
| D-017 | Role set | ACCEPTED | — | `owner|admin|manager|cashier|accountant` + `sales_agent` added in Phase 09. |
| D-018 | Fiscal receipt vs. invoice | ACCEPTED | — | Not equivalent. Fiscal flow designed post-18. |
| D-019 | Email / SMS notifications in MVP | PROPOSED | Yes | MVP: Telegram-only. Email/SMS deferred. |
| D-020 | Price lists | PROPOSED | Yes | MVP: one price per product per company. Segmented pricing deferred. |
| D-021 | Van-sale settlement timing | PROPOSED | Yes | Mandatory at end of day; next-day open blocked until previous day settled. |
| D-022 | Soft delete vs. tombstone | ACCEPTED | — | `deleted_at` is kept. No hard delete for financial rows. |
| D-023 | Monetary rounding mode | PROPOSED | No | `ROUND_HALF_EVEN` (banker's rounding) at persist/display boundaries; full precision mid-calc. Reduces cumulative bias across many partial payments. |
| D-024 | Idempotency: two-tier model (volatile cache + permanent resource keys) | **ACCEPTED** | — | Non-financial POST/PUT/DELETE: `Idempotency-Key` header stored in volatile `api_idempotency` with 24 h TTL. **Financial write endpoints** (invoices, payments, returns, cash movements, agent settlements): resource-level `idempotency_key` persisted on the row itself with a partial unique index `(company_id, idempotency_key) WHERE idempotency_key IS NOT NULL` — **never expires**, never falls back to "allow after TTL". See `FINANCIAL-LOGIC.md` §8. |
| D-025 | Advances modeled as `advance` invoice | **SUPERSEDED by D-030** | — | Earlier proposal replaced: an advance is a first-class financial operation on its own ledger, not a pseudo-invoice. |
| D-026 | Return credit overflow handling | PROPOSED | Yes | Default: auto-apply to oldest open invoice of same client; else store as `credit` invoice. Can be opt-out per company. |
| D-027 | Payment appendonly (no update/delete) | ACCEPTED | — | Reversal only via negative adjustment payment with `adjustment_of`. |
| D-028 | Invoice numbering lock | ACCEPTED | — | `SELECT companies FOR UPDATE` for monotonic `next_invoice_number` per tenant. |
| D-029 | Rounding mode for quantities | PROPOSED | No | `ROUND_HALF_UP` at scale 3 for stock quantities. |
| D-030 | Client advances as first-class financial operations | **ACCEPTED** | — | Advances live in a dedicated ledger (`client_advances`), not as ghost invoices. An advance can be: created standalone; applied to one or more invoices (allocations table); refunded. Advance balance appears in client ledger and dashboard. See `FINANCIAL-LOGIC.md` §4 and `SALES-AND-DEBT-LOGIC.md` §5. |
| D-031 | Payment reversal = append-only negative payment | **ACCEPTED** | — | Confirms D-027. No UPDATE/DELETE on confirmed payments. A reversal is a new `payments` row with negative `amount` and `adjustment_of` pointer. Preserves audit history. |
| D-032 | Invoice number uniqueness scope | **ACCEPTED** | — | `UNIQUE (company_id, invoice_number)`. Monotonic per company; pads with leading zeros (`NK-000001`). Assignment on `confirm` under row lock on `companies`. |
| D-033 | Negative stock default | **ACCEPTED** | — | Stock below zero blocked by DB check + application guard. Overridden only by permission `inventory.allow_negative` (none in default role matrix). See `INVENTORY-LOGIC.md` §5. |
| D-034 | Historical cost preserved per sale | **ACCEPTED** | — | `invoice_items.cost_at_sale` written at `confirm` from current `product.wac_cost`. Never updated afterwards. When WAC is **unknown** at sale time (legacy data, bad import), `cost_at_sale = NULL` and gross-profit reports flag the invoice as "COST_UNKNOWN". See `INVENTORY-LOGIC.md` §3.3. |
| D-035 | Return of damaged vs. intact goods | **ACCEPTED** | — | Return has a `condition` per line: `intact` → stock returns to inventory; `damaged` → stock written off into `write_offs` with reason `return_damaged`. Credit to customer the same either way (business decision: customer is not penalized for shipping damage; separate policy switch `returns.damaged_no_credit` can override per-company later). See `SALES-AND-DEBT-LOGIC.md` §6. |
| D-036 | Agent shortage and surplus on settlement | **ACCEPTED** | — | On `agent_day.settle`: cash counted vs. cash expected. If counted < expected → `agent_shortage` adjustment (owed by agent, posted to agent's cash account); if counted > expected → `agent_surplus` adjustment. Both logged and visible in agent balance. See `AGENT-LOGIC.md` §5. |
| D-037 | Invoice line discount | PROPOSED | Yes | Default: discount is at invoice level (single `discount` field), not per line. If per-line discount needed, FR-10 is extended in Phase 07. Resolves O-01: proportional reversal on return based on line's share of subtotal. |
| D-038 | Unit system and packaging | **ACCEPTED** | — | Core units: `шт` (piece, scale 0 — no fractional), `кг` (kg, scale 3), `л` (liter, scale 3), `упак` (pack, with a `pack_size` on product — sale by pack decomposes to units). Fractional allowed when `product.fractional = TRUE`. See `INVENTORY-LOGIC.md` §2. |
| D-039 | Period close and lock | PROPOSED | Yes | After "close period", financial rows (invoices, payments, cash movements, write-offs) in that period are read-only. Adjustments must be made in the following open period. Default: no automatic close; owner closes explicitly. |
| D-040 | Gross profit vs. management net profit | **ACCEPTED** | — | Gross = sales − COGS. Management net = Gross − operating expenses in the same period (FR-18). No tax deductions modelled. See `FINANCIAL-LOGIC.md` §7. |

Open items from Phase 02 BUSINESS-LOGIC §10 (route to DECISIONS when resolved):
- O-01 Partial return of a discounted invoice — **resolved by D-037** (proportional reversal).
- O-05 Multiple agents per invoice — default: single-creator model (ACCEPTED as default; re-open only if asked).
- O-06 Price history per client (segment pricing) — tied to D-020.
- O-04 Fiscal integration — **resolved by D-004** (deferred, architecture-ready).

Still OPEN requiring owner input:
- **D-003** multi-currency scope (PROPOSED — default TJS-only acceptable?).
- **D-015** language scope (PROPOSED — ru+tj acceptable at launch?).
- **D-020** segmented pricing (PROPOSED — single price per product at launch acceptable?).
- **D-037** line-level vs. invoice-level discount (PROPOSED — invoice-level default acceptable?).
- **D-039** period close policy (PROPOSED — manual-only acceptable at launch?).
- **D-012** super-admin impersonation (PROPOSED — OFF by default acceptable?).
- **D-013** DR cadence (PROPOSED — weekly acceptable?).
- **D-019** notification channels (PROPOSED — Telegram-only MVP acceptable?).
- **D-021** van-sale settlement timing (PROPOSED — mandatory end-of-day acceptable?).

## Phase 04 — Design System

| Id | Decision | Status |
|----|----------|--------|
| D-041 | Primary palette fixed: `#16845B` primary, `#142B25` sidebar, `#22C58B` accent, `#F4F6F9` background, `#FFFFFF` surface. Full scale with WCAG-verified contrasts documented in DESIGN-TOKENS §1. | ACCEPTED |
| D-042 | Typography: Inter (Noto Sans fallback) covers ru/tj; 10-step type scale; tabular-nums for all money fields. | ACCEPTED |
| D-043 | Spacing base 4 px; radius scale (xs=4…xl=16, full=999); shadow 4-step; breakpoints xs/sm/md/lg/xl/2xl + CRM targets 1366/1920. | ACCEPTED |
| D-044 | Both Light and Dark themes are first-class. Users of CRM choose; Mini App and Super Admin follow device/Telegram. | ACCEPTED |
| D-045 | Accessibility baseline: WCAG 2.1 AA for body, AAA (7:1) for financial numeric content. | ACCEPTED |
| D-046 | 30 component specs are the complete UI surface. New components require an ADR (D-NNN). | ACCEPTED |
| D-047 | Information architecture: CRM sidebar groups Продажи / Склад / Агенты / Финансы / Настройки — fixed order. | ACCEPTED |
| D-048 | Super Admin does **not** impersonate (re-affirms D-012). Instead, tenants invite admin as Observer role (future D-TBD). | ACCEPTED |
| D-049 | CRM is desktop-primary; mobile viewport redirects active workflows to Mini App. | ACCEPTED |
| D-050 | Phase 05 produces **85 static mockups** (44 Must, 35 Should, 6 Could) following IMAGE-MOCKUP-PLAN. | ACCEPTED |
| D-051 | Icon library: Lucide, stroke 1.5, `currentColor`. No raster icons. | ACCEPTED |
| D-052 | Offline UX safety: Mini App never displays success until server ACK with idempotency match; offline banner with retained form. | ACCEPTED |
| D-053 | Phase 05 scope reduction. The mockups approved in Phase 05.1 are enough to proceed. The remaining Phase 05 batch is **deferred** to the UI/UX Redesign track (Phase 11+). Phase 05 is marked PARTIAL in MASTER-PLAN. Do not mark the 85-image plan as complete. Owner decision 2026-12-13. | ACCEPTED |

New decisions append at the bottom with the next `D-NNN` id. When a PROPOSED decision is accepted, change status and keep the original text.
