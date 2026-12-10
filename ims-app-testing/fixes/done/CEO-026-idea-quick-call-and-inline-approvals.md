# CEO-026 — Idea: 1-tap Call/WhatsApp on Investor & Supplier profiles and inline 1-tap Approvals

| | |
|---|---|
| Side | CEO |
| Severity | P4 idea |
| Type | idea |
| Page | Investors → (Investor), Suppliers, Approvals |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B, E, H |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/40-investor-detail-top.png` |
| Status | done |

## What happened

Currently, phone numbers on Investor profiles (`40-investor-detail-top.png`) and Suppliers (`73-wh-suppliers.png`) are plain text, and `Approvals` (`09b-review-next-from-home.png`) requires opening sub-pages before taking action.

## What was expected

1. Add small `Call` / `WhatsApp` icon buttons next to investor and supplier phone numbers.
2. On `Approvals`, show the top 2–3 most urgent items (oldest first, with "waiting 4 days") with direct 1-tap action buttons right on the list.

## Why it matters

When an investment receipt looks unclear or a shipment is delayed, my first instinct is to call the person immediately or clear the top approval in one tap.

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

2026-12-10 (Claude): Waiting for the owner: Idea — owner decides.

2026-12-10 (b) (Claude): Call and WhatsApp buttons were added next to the investor's phone, the supplier on an import, and each supplier in the Suppliers list. Call opens the dialler with the number filled in; Bangladeshi numbers get 880 for WhatsApp. Inline one-tap approval was left out on purpose: money approvals open their review screen first. The oldest items are now shown first with their age (CEO-017).
