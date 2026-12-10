# CEO-010 — Heavy technical and accounting jargon across CEO screens

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | confusing |
| Page | Home, Investment, Warehouse, Website, Approvals, More |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section A–G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/50-profit-distribution.png` |
| Status | done |

## What happened

Across the CEO app, technical, banking, and accounting terms appear with no plain-English explanation:
- Home / Approvals / Investors: `KYC`, `Profit proposals`, `Draft settlement`, `Payout batches`, `Capital returns`, `receiving voucher is booked` (`84-money-received-dialog.png`), `OCR` (`85-kyc-detail.png`).
- Warehouse / LC / Landed cost: `Open LC`, `PI/CI/PL`, `B/L number`, `Discrepancy`, `PSI`, `bank BIN`, `Landed Cost`, `Customs duty, AIT, ATV, RD`, `C&F agent`, `Share 87.18%`, `Margin %`, `ETA`.
- Website: `Main website (Next.js)` (`74-website-top.png`), `ERP → Site → Storefront Settings`.
- More: `Switch to Staff ERP` (`06-settings-from-home.png`).

## What was expected

Plain business language (e.g., "ID check" instead of "KYC", "Bank letter (LC)" with a short plain explanation, "Import cost total" instead of "Landed Cost", "Main website" without "(Next.js)", "Staff view" instead of "Staff ERP") and short tooltips for unavoidable trade terms.

## Why it matters

I am a non-technical CEO. Words like "OCR", "Next.js", "AIT/ATV/RD", "Draft settlement", and "receiving voucher is booked" slow me down and make the app feel built for engineers and accountants.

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

2026-12-10 (Claude): Partly done: "Main website (Next.js)" → "Main website", "Staff ERP" → "Staff view", "KYC missing" → "No KYC or not accepted", and "Confirm money" now says in plain words what happens. The other terms (KYC, LC, PI, landed cost) wait for the owner's choice: rename them or explain them in an ⓘ.

2026-12-10 (b) (Claude): Industrial ERPs keep the standard trade words that staff and banks use, and add a short explanation. So an ⓘ in the page header now explains in plain words: LC (with PI/CI/PL/B/L), Landed cost (with AIT/ATV/RD, C&F), KYC, Settlement, Capital return, Payout batch, Profit proposal and New applications. The earlier renames ("Main website", "Staff view", the plain Confirm-money text) stay.
