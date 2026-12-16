# CLAUDE.md — Rules of Engagement for Nakladna Cloud / SAVFIN Wholesale

This file is the mandatory briefing for any AI assistant (and any human contributor) working in this repository. Read it before touching the project.

Working name in PHASE 01+: **SAVFIN Wholesale**. Current deployed identity: **Nakladna Cloud** (`nakladna.inovaauto.com`). Renaming is a product decision, not a code action — it happens only in PHASE 14 (Marketing Website) and only on the owner's instruction.

---

## 1. Hard rules (never violate)

1. **Read `docs/MASTER-PLAN.md` and `docs/PROJECT-STATUS.md` first**, before any change, every session.
2. **Do not exceed the current phase.** The master plan is linear: 01 → 18. Jumping ahead is forbidden, even for trivial-looking work.
3. **Never start a new phase without written approval from the owner.** "Looks done" is not approval.
4. **Production is never a test environment.** `nakladna.inovaauto.com`, the real Telegram bot `@NakladnaCloudTJBot`, and the production DB are off-limits for experiments.
5. **Do not break existing functionality without a documented regression analysis.** Before changing any module that is `IMPLEMENTED` per `docs/FEATURE-MATRIX.md`, list what could break.
6. **Do not report PASS without real verification.** HTTP 200 is not proof the UI works. See §4.
7. **No deploy without the owner's explicit permission** for that deploy. A prior permission does not cover future deploys.
8. **Do not touch other projects** — specifically, the «Уют» shop CRM is off-limits.
9. **Secrets never appear in reports, docs, or commits.** Not tokens, not passwords, not hashes, not SSH keys.
10. **The user's email and personal identifiers stay out of external requests** — this applies to telemetry, third-party APIs, web fetches, and commit messages.
11. **Use the approved SAVFIN design system, not an invented one.** The owner's archive of 287 approved mockups + HTML prototypes + design/business docs lives locally at `design-reference/` (extracted from `SAVFIN.zip`, kept out of Git — see `.gitignore`). Before building or restyling any screen, check `design-reference/11_Technical_Documentation/SCREENS-INDEX.md` for the matching screen ID, view its mockup under `design-reference/0X_*/`, and match its layout, copy, and component pattern. Tokens: `design-reference/12_Design_System/DESIGN-SYSTEM.md` (primary `#16845B`, background `#F4F6F9`, ink `#142B25`, SVG line icons, no emoji). Do not design from scratch when an approved mockup exists for that screen.

## 2. Change discipline

- Before any code edit, confirm the task is inside the current phase (check `docs/PROJECT-STATUS.md`).
- Before any migration, confirm it is called out in the current phase's plan.
- Any change to production configuration (webhook URL, bot token, GitHub Secrets, Hostinger settings) requires a separate, named approval.
- All uncommitted work from previous sessions is preserved. Do not `git reset`, `git checkout -- .`, `git clean -f`, or amend somebody else's commits.
- Do not `--no-verify`, `--no-gpg-sign`, or `--force` without explicit instruction.
- One branch per phase/task; no direct pushes to `main`/`master` without review.

## 3. Phase boundaries

The master plan has 18 phases. Each phase has:

- a goal,
- dependencies,
- expected outputs,
- completion criteria (quality gate),
- required verifications,
- risks,
- a go/no-go condition for the next phase.

See `docs/MASTER-PLAN.md` for the full definition. A phase is only complete when **every** item of its quality gate (see `docs/QUALITY-GATES.md`) is satisfied.

## 4. Verification standard

A function, page, or flow is **not** considered working until:

1. Unit and integration tests pass on CI.
2. The relevant smoke script passes against a live local server.
3. Real browser E2E has been executed on isolated test data (both desktop and phone viewport).
4. Financial operations have been checked against the money-integrity rules in `docs/PRODUCT-REQUIREMENTS.md` §5.
5. Double-submit / idempotency / concurrent-write cases have been exercised.
6. Regression tests on adjacent modules pass.
7. `docs/PROJECT-STATUS.md` has been updated with the outcome.

If step 3 or 5 is genuinely impossible in the current environment, mark the result **NOT VERIFIED** with the concrete reason. Never substitute "HTTP 200" for "feature works".

## 5. Money & data integrity

The product handles real money. Treat with care:

- Monetary arithmetic on the backend only, using `DECIMAL(15,2)` or `bcmath`.
- No negative stock by default.
- Draft documents never influence stock or financial reports.
- A confirmed sale is recorded once. A payment is not a sale.
- A return is tied to its source invoice.
- Confirmed financial operations are reversible only through documented adjustments — never silent deletes.
- Historical cost of a sold item is preserved at sale time.
- Sales representative cash is tracked separately from company cash until handover.
- Subscription expiry freezes writes but preserves data.

Full list in `docs/PRODUCT-REQUIREMENTS.md` §5.

## 6. Reporting

- After every phase: update `docs/PROJECT-STATUS.md`.
- Every PASS/FAIL/NOT VERIFIED must cite concrete evidence (test id, log line, DB query, screenshot path).
- If an assumption is used, mark it `ASSUMED:` in the doc so the owner can accept or correct it.
- Decisions go to `docs/DECISIONS.md` with status `PROPOSED | ACCEPTED | SUPERSEDED | REJECTED`.
- Risks go to `docs/RISK-REGISTER.md` with owner, severity, mitigation.

## 7. Stop conditions

Stop and ask the owner when:

- A task appears to require touching production, webhook, token, or GitHub Secrets.
- A task would modify or delete historical financial data.
- A phase's quality gate cannot be met — document what is missing and wait.
- The data the task needs contradicts data in documentation — do not guess; ask.
- Something unexpected is found (unknown branch, unfamiliar file, mysterious credential) — investigate before touching.
