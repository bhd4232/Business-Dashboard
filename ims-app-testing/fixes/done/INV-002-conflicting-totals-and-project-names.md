# INV-002 — Investment totals, profit figures, and project names contradict across screens

| | |
|---|---|
| Side | Investor |
| Severity | P1 blocker |
| Type | wrong-data |
| Page | Home / Analytics / Projects / Activity / Profit History / New request / My businesses |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections B, C, D, E, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/05-home-top.png`, `reports/shots/2026-12-10-investor/11b-tx-tap.png`, `reports/shots/2026-12-10-investor/14-project-detail-p001.png`, `reports/shots/2026-12-10-investor/18-project-profit-btn.png`, `reports/shots/2026-12-10-investor/21d-req-payout.png`, `reports/shots/2026-12-10-investor/25-my-details.png`, `reports/shots/2026-12-10-investor/33-home-bn.png` |
| Status | done |

## What happened

Comparing the same investor's numbers across screens showed several contradictions:

1. **Invested capital:**
   - **Home** (`05-home-top.png`) and **Analytics** (`12-analytics.png`) show `Capital at work: ৳25,00,000` and `Total invested: ৳25,00,000`.
   - **Transactions** (`06-home-scrolled.png`, `11b-tx-tap.png`) only list two investments: `৳5,00,000` (`P-001`) + `৳2,00,000` (`P-000`) = `৳7,00,000` total, minus `৳2,00,000` `Capital returned` on `P-000` = `৳5,00,000` still active. (`৳20,00,000` is missing from Transactions.)
   - **My businesses** (`25-my-details.png` screenshot) shows `Sample Company` (`Invested Amount: ৳5,00,000`, `Total invested: ৳5,60,000`) + `Sample Traders` (`Invested Amount: ৳2,00,000`, `Total invested: ৳2,00,000`) = `৳7,00,000` / `৳7,60,000`.
2. **Active project count:**
   - **Home** (`05-home-top.png`) says `Active projects: 3 of 3`.
   - **Projects** (`13-projects.png`) shows `1 Running` (`P-001`), `1 Open` (`P-002`), and `1 Settled` (`P-000`). A settled project should not be counted as active.
3. **Profit received & Profit due:**
   - **Home** (`05b-home-card2.png`), **Analytics** (`12-analytics.png`), and **Profit History** (`18-project-profit-btn.png`) show `Profit received: ৳2,40,000` and `Profit due to you: ৳80,000` (for `P-001`).
   - **P-001 project detail** (`14-project-detail-p001.png`) shows `Estimate → My share: ৳40,000`.
   - **New request → Payout choice** (`21d-req-payout.png`) shows `P-001 — Solar fan import — 45000.00` (`৳45,000`).
   - **My businesses** (`25-my-details.png`) shows `Profit received: ৳60,000` (`Sample Company`) + `৳0` (`Sample Traders`) = `৳60,000`, and `Profit due to you: ৳45,000 + ৳12,000 = ৳57,000`.
4. **Project name:** `P-001` is named `"Sample project"` on English Home/Projects/Transactions/Profit History/Documents, `"Solar fan import"` in New request/Support/Requests, and switches to `"Solar fan import"` on Home and Projects when switched to Bangla (`33-home-bn.png`, `34-projects-bn.png`).

## What was expected

Every screen should compute and display consistent totals, project counts, profit figures, and project names from one shared source of truth so that Home, Projects, Transactions, Profit History, Requests, and My businesses always add up.

## Why it matters

Nothing makes an investor lose sleep faster than seeing `৳25,00,000` on Home, `৳7,00,000` in Transactions, and four different profit numbers (`৳80,000`, `৳40,000`, `৳45,000`, `৳57,000`) for my money — I cannot tell which number is real.

## Error log (only for crashes / errors)

N/A

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:

2026-12-10 (c) (Claude): The contradictions came from the sample data, which did not agree with itself, plus an older build where P-001 was still called "Sample project". The sample investor now tells one story on every page: ৳9,00,000 invested, ৳7,00,000 at work, 2 of 3 projects active, ৳2,40,000 profit received, ৳45,000 approved and not yet paid, one business. With a real account every figure comes from the same server reader (`InvestorPortfolio`), and the active count already left settled projects out.
