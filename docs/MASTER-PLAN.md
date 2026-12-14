# MASTER PLAN — SAVFIN Wholesale

Immutable, linear sequence. Each phase begins **only** after the previous phase's quality gate is signed off by the owner.

Legend: **Goal** / **Depends on** / **Output** / **Done when** / **Verifications** / **Risks** / **Go/No-go**.

---

## Phase 01 — Product Requirements (THIS PHASE)

- **Goal:** Capture the complete product scope, principles, and governance — no code.
- **Depends on:** Recovery & Stabilization report (previous session).
- **Output:** `CLAUDE.md` + all docs under `docs/*.md` listed in §7 of the PHASE 01 prompt.
- **Done when:** Owner reads and approves PRD, feature matrix, and master plan.
- **Verifications:** Self-audit checklist in `docs/QUALITY-GATES.md` → Phase 01 row.
- **Risks:** Scope creep from stakeholders expanding FR-* list after lock-in.
- **Go/No-go to Phase 02:** Owner signs off `docs/PROJECT-STATUS.md` "PHASE 01: DONE".

## Phase 02 — Business Logic

- **Goal:** Derive formulas, state machines, invariants, and validation rules from the PRD.
- **Depends on:** Phase 01 approved.
- **Output:** `docs/BUSINESS-LOGIC.md` with per-FR formulas; worked examples; edge cases; idempotency rules; concurrency policy.
- **Done when:** Every money-touching flow has a documented formula and reversal rule; every state machine is drawn.
- **Verifications:** Walkthrough against 20 synthetic scenarios covering partial pay, overpay, return before payment, return after payment, draft→confirmed→cancelled, van-sale settlement, subscription expiry mid-transaction.
- **Risks:** Implicit assumptions in current code (e.g., how `invoices.idempotency_key` is meant to be used) contradict new formulas → document as DECISION.
- **Go/No-go:** Owner approves; no OPEN item in DECISIONS.md severity "blocker".

## Phase 03 — Database Architecture

- **Goal:** Target schema for all 27 FRs.
- **Depends on:** Phase 02.
- **Output:** `docs/DB-SCHEMA.md` with ERD, indexes, FKs, enum values; migration plan 019+ mapped to FRs.
- **Done when:** Every FR has at least one owning table; every historical fact has an append-only audit path; isolation column (`company_id`) present on every tenant table.
- **Verifications:** Diff against current 18 migrations; backfill plan for `products.categories`, `warehouses`, `sales_agents`, `cash_accounts`, `returns`.
- **Risks:** Breaking changes vs. existing live data in production DB. Mitigation: write migrations with explicit backfill + rollback.
- **Go/No-go:** DBA review; dry-run of migrations on a copy of production dump.

## Phase 04 — Design System

- **Goal:** Visual & interaction language for Web CRM, Mini App, Super Admin, Marketing.
- **Depends on:** Phase 03.
- **Output:** `docs/DESIGN-SYSTEM.md`: typography, color tokens (light/dark), components (buttons, tables, forms, charts), spacing grid, mobile-first rules, Telegram theme adoption.
- **Done when:** Tokens and primitives cover every screen listed in PRD.
- **Verifications:** Contrast ratios; Telegram theme vars respected; keyboard navigation; RTL/LTR; ru/tj/ru-TJ locale strings.
- **Risks:** Design drifts from current site; Phase 11 rework. Mitigation: stage redesign as a theme switch.
- **Go/No-go:** Owner approves tokens and primitives.

## Phase 05 — Image Mockups (PARTIAL — rest deferred)

- **Goal:** Hi-fi mockups of every key screen on both desktop and mobile.
- **Depends on:** Phase 04.
- **Output:** `docs/MOCKUPS/` (PNG/SVG) + a README index.
- **Done when:** Every FR has at least one happy-path mockup; every error state has one.
- **Verifications:** Mockups reviewed against PRD acceptance criteria.
- **Risks:** Mockups bypass system; new one-offs leak into code.
- **Go/No-go:** Owner approves mockups.
- **Owner decision (2026-12-13):** The key visual mockups approved in Phase 05.1 are sufficient to proceed. The remaining 85-mockup batch is **deferred** to the UI/UX Redesign phase (Phase 11 Web CRM Redesign and/or a standalone redesign track). Do **not** mark all 85 as complete. See `DECISIONS.md` D-053.

## Phase 06 — Core Stabilization

- **Goal:** Merge the Recovery & Stabilization patch, close remaining defects, raise security baseline.
- **Depends on:** Phase 05 (so UI direction is known).
- **Output:** Clean working tree; green CI; smoke tests all PASS; patch applied to a release branch.
- **Done when:** Zero defects of severity ≥ High open; GH Secrets configured; successful dry-run deploy to staging.
- **Verifications:** Full regression on existing invoice/debt/payment/QR/PDF flows; Telegram Mini App on PC validated after header fix; admin counters correct; XSS/CSRF/SQLi spot-check.
- **Risks:** Production is still untested post-fix; a bad deploy corrupts data. Mitigation: staging first, backup-then-deploy.
- **Go/No-go:** Staging green for 48 h; owner approves deploy window.

## Phase 07 — Sales & Debt

- **Goal:** Finalize sales flow, invoice lifecycle, debts, partial payments, prepayments, returns tied to invoices.
- **Depends on:** Phase 06.
- **Output:** Backend + Web CRM + Mini App screens for FR-04, FR-09, FR-10, FR-11, FR-12, FR-13.
- **Done when:** End-to-end test for the canonical 5 000 TJS debt lifecycle + a return + a prepayment passes on isolated data.
- **Verifications:** Double-submit, overpayment, cancellation after partial pay, return without payment, return after full payment, cross-company isolation.
- **Risks:** Double-counting payments; losing idempotency; stale cached statuses.
- **Go/No-go:** All acceptance criteria for FR-04/09/10/11/12/13 pass.

## Phase 08 — Warehouse

- **Goal:** Products with categories/units, warehouses, stock levels, transfers, inventory counts, write-offs (FR-05, FR-06, FR-08, FR-14, FR-15). Suppliers (FR-07).
- **Depends on:** Phase 07.
- **Output:** Warehouse modules, inbound receipts, transfers, inventory counts.
- **Done when:** Stock is accurate under every documented flow; negative stock is blocked by default; historical cost preserved.
- **Verifications:** Receipt → sale → return → transfer sequence; two warehouses; two companies; audit log entries.
- **Risks:** Race conditions on stock update under concurrent sales.
- **Go/No-go:** Stress test 100 concurrent invoices without stock negative.

## Phase 09 — Agent Management

- **Goal:** Sales representatives (FR-16): assigned stock, van sales, settlements, cash separation.
- **Depends on:** Phase 08.
- **Output:** Agent app flow, settlement reports, per-agent inventory.
- **Done when:** Agent cash is never mixed with company cash until settlement; settlement reconciles 100 %.
- **Verifications:** Full day cycle: morning assign, sales, evening settlement with partial handover.
- **Risks:** Lost settlements; reconciliation drift.
- **Go/No-go:** Zero unreconciled cents after 50 synthetic days.

## Phase 10 — Finance & Reports

- **Goal:** FR-17, FR-18, FR-19 — cash accounts, expenses, P&L, debtors aging, sales by channel/agent/product.
- **Depends on:** Phase 09.
- **Output:** Report screens + exports.
- **Done when:** Three reports match a hand-computed ledger on a 30-day synthetic dataset.
- **Verifications:** Comparison to known totals; date-range edge cases; timezone (Asia/Dushanbe).
- **Risks:** Rounding drift; double-booking across modules.
- **Go/No-go:** Reports reconcile to ledger ± 0.00 TJS.

## Phase 11 — Web CRM Redesign

- **Goal:** Apply design system to all CRM screens.
- **Depends on:** Phase 10, Phase 04.
- **Output:** Fully restyled Web CRM.
- **Done when:** Every screen matches its mockup; accessibility checks pass.
- **Verifications:** Browser matrix (Chrome, Firefox, Safari, Edge); keyboard-only run.
- **Risks:** Regression in business logic during UI rewrite.
- **Go/No-go:** Visual regression + functional regression suites green.

## Phase 12 — Telegram Mini App

- **Goal:** Full-feature Mini App on `web.telegram.org` (desktop + mobile).
- **Depends on:** Phase 11, Phase 06 (headers fix).
- **Output:** Mini App with parity on key flows (invoice create, debt view, payment, agent operations).
- **Done when:** Mini App works in Telegram Web desktop, Telegram Android, Telegram iOS.
- **Verifications:** initData signature; iframe embed on `web.telegram.org`; cookie flow (`SameSite=None; Secure`); no X-Frame-Options.
- **Risks:** Hostinger hCDN may inject conflicting headers; Telegram SDK version drift.
- **Go/No-go:** Three real users successfully complete a sale via Mini App.

## Phase 13 — Super Admin & Billing

- **Goal:** FR-22 (subscriptions, tariffs, renewals, history), FR-26 (super admin with cross-tenant audit).
- **Depends on:** Phase 12.
- **Output:** Billing UI, admin console.
- **Done when:** Subscription lifecycle (trial → active → expired → renewed) works end-to-end; admin can suspend/restore without data loss.
- **Verifications:** Expiry grace period; renewal mid-cycle; read-only mode after expiry preserves data.
- **Risks:** Billing bugs charge wrong prices; admin role bypasses isolation.
- **Go/No-go:** Finance simulation of 10 tenants over 90 days reconciles.

## Phase 14 — Marketing Website

- **Goal:** FR-27 — public site (features, pricing, pilot signup), with the new product name if approved by owner.
- **Depends on:** Phase 13.
- **Output:** Static-first marketing site on a separate hostname.
- **Done when:** Pilot signup lands a lead in the CRM.
- **Verifications:** SEO baseline; GA/analytics opt-in; localization (ru, tj).
- **Risks:** Lead PII leak.
- **Go/No-go:** Lead pipeline tested on staging.

## Phase 15 — Security & Compliance

- **Goal:** Full security pass: OWASP top 10, RBAC audit, secrets hygiene, backups, DR plan, GDPR-equivalent TJ data handling.
- **Depends on:** Phase 14.
- **Output:** `docs/SECURITY.md`, pen-test report, DR runbook.
- **Done when:** Zero high/critical findings; DR drill restores from backup in ≤ 60 min.
- **Verifications:** External scan; manual review; backup restore test.
- **Risks:** Hostinger-specific limits.
- **Go/No-go:** Signed-off security review.

## Phase 16 — Quality Assurance

- **Goal:** Full test suite (unit, integration, E2E, load, chaos-lite).
- **Depends on:** Phase 15.
- **Output:** CI matrix, fixtures, coverage ≥ 70 % on money-touching code.
- **Done when:** All phases' acceptance criteria encoded as tests.
- **Verifications:** Mutation testing on invoice/payment modules.
- **Risks:** Test flakiness hides real bugs.
- **Go/No-go:** 7 consecutive green CI nights.

## Phase 17 — Staging & Deployment

- **Goal:** Hardened CI/CD pipeline; staging that mirrors production; blue/green deploy.
- **Depends on:** Phase 16.
- **Output:** Updated `.github/workflows`, runbooks, rollback tested.
- **Done when:** A rollback is proven to work from a bad release.
- **Verifications:** Chaos drill: introduce a 500-error release, auto-rollback, zero user-visible downtime.
- **Risks:** Hostinger constraints on deploy duration.
- **Go/No-go:** Two clean staging cycles.

## Phase 18 — Pilot & Commercial Release

- **Goal:** Onboard a small group of real wholesalers; iterate; then open commercial access.
- **Depends on:** Phase 17.
- **Output:** Pilot report, SLA, support process.
- **Done when:** NPS ≥ target; zero data-loss incident across pilot.
- **Verifications:** Weekly reviews with pilot users; incident log.
- **Risks:** Negative pilot outcome triggers rework.
- **Go/No-go:** Owner decides commercial release.

---

## Rules that span all phases

- No phase auto-starts. Owner approves each transition.
- A phase's doc updates are part of its deliverable.
- Rollback from any phase to the previous one is always allowed and leaves data intact.
- "PROPOSED" decisions never block a phase's start; "OPEN" blockers do.
