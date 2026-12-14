# ROADMAP

Phased delivery view of the Master Plan. Dates are deliberately absent — sequencing is immutable, pace is not.

Each milestone lists the **minimal shippable outcome** that lets the next milestone begin.

## Milestone M01 — Requirements locked (Phase 01)

- Docs tree created: `MASTER-PLAN`, `PRODUCT-REQUIREMENTS`, `CURRENT-STATE`, `FEATURE-MATRIX`, `ROADMAP`, `DECISIONS`, `RISK-REGISTER`, `QUALITY-GATES`, `PROJECT-STATUS`.
- `CLAUDE.md` governs AI/human contributors.
- All 27 FRs tagged with a status.
- Owner signs off PHASE 01: DONE.

## Milestone M02 — Business logic frozen (Phase 02)

- `docs/BUSINESS-LOGIC.md` covers formulas, state machines, idempotency, concurrency, money reversal, agent settlement, subscription freeze.
- Worked examples match PRD canonical scenarios S-DEBT-01, S-RET-01, S-AGENT-01, S-ISO-01, S-SUB-01, S-CONC-01, S-IDEMP-01.
- All OPEN decisions resolved or accepted as defaults.

## Milestone M03 — Target schema approved (Phase 03)

- `docs/DB-SCHEMA.md` with ERD + migration series 019–NN.
- Backfill + rollback for every destructive change.
- Dry-run on a copy of production dump.

## Milestone M04 — Design tokens and primitives (Phase 04)

- `docs/DESIGN-SYSTEM.md` + style-guide reference page.
- Dark and light variants; Telegram theme vars bound.

## Milestone M05 — Hi-fi mockups (Phase 05)

- `docs/MOCKUPS/` covers every screen listed in PRD.

## Milestone M06 — Production stabilized (Phase 06)

- Stabilization patch merged on a dedicated branch.
- GH Secrets configured, staging green 48 h.
- Mini App on Telegram Web desktop verified by three real sessions (two staff, one observer).
- Admin counters match ledger.
- Rollback rehearsed.

## Milestone M07 — Sales & Debt complete (Phase 07)

- S-DEBT-01, S-RET-01, S-CONC-01, S-IDEMP-01 all green automated.
- Returns module live.
- Prepayments module live.
- End-to-end UI flow on real browser demonstrated.

## Milestone M08 — Warehouse live (Phase 08)

- Multi-warehouse stock, inventory counts, write-offs.
- Historical cost per lot or per moving average (decided in M02).
- Stock-aware invoice lifecycle: draft inert; confirmed decrements; cancelled/returned restores.

## Milestone M09 — Agents (Phase 09)

- Van sales day fully supported (S-AGENT-01).
- Settlement reconciles 100 %.

## Milestone M10 — Finance & Reports (Phase 10)

- Cash accounts, expenses, debtors aging, sales reports.
- Reports reconcile to ledger ± 0.00 TJS on 30-day dataset.

## Milestone M11 — Web CRM redesign (Phase 11)

- All CRM screens on the new design system.

## Milestone M12 — Mini App (Phase 12)

- Parity with CRM on priority flows: invoice, debt, payment, agent ops.
- Works in Telegram Web desktop, Android, iOS.

## Milestone M13 — Super Admin & Billing (Phase 13)

- Full billing UI; subscription lifecycle automated.
- Super admin audit trail over cross-tenant events.

## Milestone M14 — Marketing site (Phase 14)

- Public site, pricing, pilot signup funnel.
- Lead → CRM pipeline verified.

## Milestone M15 — Security & Compliance (Phase 15)

- External scan clean.
- DR drill ≤ 60 min.
- Backups verified by real restore.

## Milestone M16 — QA green (Phase 16)

- Coverage ≥ 70 % on money-touching code.
- Mutation testing on invoice/payment modules.
- 7 nights of green CI.

## Milestone M17 — Deployment hardened (Phase 17)

- Blue/green deploy.
- Auto-rollback on bad health.

## Milestone M18 — Pilot and commercial release (Phase 18)

- Pilot onboarded; weekly review cadence.
- Commercial switch-on on owner approval.

## Cross-cutting tracks (parallel but gated per phase)

- **Localization** (ru → tj) begins in Phase 04, locked in Phase 14.
- **Fiscalization research** is a separate thread; its outputs feed a post-18 phase.
- **Observability** (logs, metrics, uptime alerts) ramps from Phase 06 onward.
