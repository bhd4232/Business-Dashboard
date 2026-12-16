# INV-004 — Transactions label deposits as "+ Money in", returned capital as "- Money out", and rows are not tappable

| | |
|---|---|
| Side | Investor |
| Severity | P2 major |
| Type | confusing |
| Page | Home → Transactions / Activity tab |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections B, D |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/05-home-top.png`, `reports/shots/2026-12-10-investor/06-home-scrolled.png`, `reports/shots/2026-12-10-investor/11b-tx-tap.png` |
| Status | done |

## What happened

1. Opened Home and Activity (`05-home-top.png`, `11b-tx-tap.png`).
2. Both `Investment` (`+৳5,00,000`) and `Profit share` (`+৳60,000`) are labeled green **`Money in`** with `+`, even though one is cash the investor paid to the company and the other is profit earned.
3. `Capital returned` (`-৳2,00,000`) is labeled red **`Money out`** with `-`, which looks like a deduction or loss even though capital was returned to the investor.
4. Every transaction repeats the date next to a refresh/cycle symbol (`• ⟳ Sep 1, 26`) right underneath a date group header (`1 Sep 2026`), and tapping any transaction row does nothing (`11b-tx-tap.png`).

## What was expected

Transactions should use clear investor-facing labels (e.g., `"You invested"` / `"Profit paid to you"` / `"Capital returned to you"`) instead of ambiguous `"Money in"` / `"Money out"` accounting signs, remove the unexplained `⟳` icon and duplicate date, and open a transaction detail view when tapped.

## Why it matters

Seeing `-৳2,00,000` in red next to `Capital returned` made my heart jump because red minus numbers usually mean I lost money.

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

2026-12-10 (c) (Claude): Rows now say what happened, in the investor's words: "You invested" (Put in), "Profit earned" (+, Earned), "Paid to your account" / "Capital paid back to you" (green, Sent to you). Only a real loss is red, and no row has a minus sign. The ⟳ mark and the repeated date are gone (the day is the group heading). Filters: All / Invested / Profit / Paid to you. Tapping a row opens a receipt.
