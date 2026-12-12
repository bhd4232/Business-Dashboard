# INV-013 — Idea: Tappable Transaction and Profit rows that open a verified digital receipt

| | |
|---|---|
| Side | Investor |
| Severity | P4 idea |
| Type | idea |
| Page | Home → Transactions / Activity / Profit History |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections D, E, H |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/11b-tx-tap.png`, `reports/shots/2026-12-10-investor/18-project-profit-btn.png` |
| Status | done |

## What happened

Tapping any row in **Activity / Transactions** (`11b-tx-tap.png`) or **Profit History** (`18-project-profit-btn.png`) currently does nothing.

## What was expected

Tapping a row should open a clean receipt sheet showing:
- Project name & code
- Payment method & account (e.g., `Sample Bank ••••7788` or `bKash`)
- Reference / cheque / slip number and confirmation date
- For profit rows: project net profit, investor share %, and payout calculation
- `"Share / Download receipt"` button.

## Why it matters

Being able to tap any `৳5,00,000` deposit or `৳60,000` profit payout and see the exact bank reference and profit math removes any doubt about where the money went.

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

2026-12-10 (c) (Claude): Every Activity, Home and Profit-history row opens a receipt: project, company, date, and for payouts the bank reference, your money, profit, capital paid back and status. "Share" sends it as text to any app. The web's payout proof file is not linked from the app yet.
