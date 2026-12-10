# CEO-016 — Company cards on Investment Center and More do nothing; More says "1 Companies"

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | broken |
| Page | Investment Center → Companies / More |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/52-investment-company-tap.png` |
| Status | done |

## What happened

1. Scrolled to the bottom of `Investment Center` (`29-investment-center-bottom.png`) under `Companies`: `Sample Company` shows `৳6,20,00,000` and a yellow `3 waiting` badge; `Second Company` shows `৳0`.
2. Tapped `Sample Company` (`52-investment-company-tap.png`): nothing happened — it did not open the company or its 3 waiting items (and `3 waiting` doesn't say waiting for what).
3. Opened `More` (`06-settings-from-home.png`): the top-right card says **`1 Companies`** (ungrammatical plural and wrong count compared to 2–3 companies in Investment/Warehouse) and tapping it does nothing.

## What was expected

Tapping a company under `Investment Center` should open that company's breakdown/pending items (like `All companies` does), and `More` should show the real company count (or open `All companies` when tapped).

## Why it matters

I saw a yellow "3 waiting" pill on Sample Company and tapped it to handle them, and nothing happened.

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

2026-12-10 (Claude): Company rows in the Investment Center open the companies page, and the More tab shows the real company count and opens the same page. Sample CEO has 2 companies.
