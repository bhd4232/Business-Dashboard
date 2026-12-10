# INV-012 — Idea: One-tap PDF Account Statement and Tax/Zakat summary download

| | |
|---|---|
| Side | Investor |
| Severity | P4 idea |
| Type | idea |
| Page | Activity tab / Profit History |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections D, H |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/11b-tx-tap.png`, `reports/shots/2026-12-10-investor/18-project-profit-btn.png` |
| Status | done |

## What happened

In **Activity** (`11b-tx-tap.png`) and **Profit History** (`18-project-profit-btn.png`), investors can view recent rows on screen, but have no way to export or share a formatted statement.

## What was expected

Add a `"Download PDF statement"` button (with a simple date range like `Last 3 months / This year / Custom`) that generates a clean ZamZam International statement showing opening balance, deposits, profits paid, capital returned, and closing capital at work.

## Why it matters

Investors often need a clean PDF statement for their family, bank, tax return, or annual Zakat calculation — having it in one tap builds huge trust.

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

2026-12-10 (c) (Claude): The PDF statement is under INV-006. A Zakat figure is not worked out by the app, because the rule for it is a religious and owner decision. The PDF gives the figures it would need (capital at work, profit received, profit due).
