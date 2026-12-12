# CEO-001 — Four different investment totals across Home, Investment Center, and Groups

| | |
|---|---|
| Side | CEO |
| Severity | P1 blocker |
| Type | wrong-data |
| Page | Home → Investment Center → Groups / All companies |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section A, B |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/08-business-command-hub.png` |
| Status | done |

## What happened

1. Opened Home (`02-home-top.png`): the Investment tile shows `৳50L Pool`.
2. Opened Investment Center (`08-business-command-hub.png`): the hero card shows `Capital at work: ৳6,20,00,000`, and right below it shows `Total invested: ৳8,50,00,000` with no explanation of the difference.
3. Opened Groups (`30-groups.png`): the hero card shows `৳1.8Cr` (`Money in groups now`).
4. Scrolled to the bottom of Investment Center (`29-investment-center-bottom.png`): `Second Company` shows `৳0`. Then opened `All companies` (`81-all-companies.png`), where `Second Company` shows `$90,000` (USD).

## What was expected

One clear, consistent total (or clearly explained sub-totals, e.g. "Total ever invested" vs "Currently active money" vs "In groups") that matches across Home, Investment Center, Groups, and All companies.

## Why it matters

I opened Investment to answer one simple question: how much money is in the business right now? I saw ৳50L, ৳1.8Cr, ৳6.2Cr, and ৳8.5Cr on consecutive screens and had no idea which one is real.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:

2026-12-10 (Claude): Sample data now uses one set of figures. Capital at work (৳32,00,000) is the same on the Home tile, the Investment Center and the company board. Total invested (৳38,00,000) is explained in a new ⓘ next to "Capital at work". On a real account the server already sends the same number to both (investment_pool = capital at work).
