# CEO-023 — Investment Documents lacks search/filter; Investor detail hides payout account and address label

| | |
|---|---|
| Side | CEO |
| Severity | P3 minor |
| Type | missing |
| Page | Investment Center → Documents / Investors → (Investor) |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/49-investment-documents.png` |
| Status | done |

## What happened

1. Opened `Investment Center → Documents` (`49-investment-documents.png`): it shows a flat list of documents with **no search bar** and **no filter chips** (e.g. by investor or document type: NID / Contract / Payment proof).
2. Opened `Investors → Rahim Uddin` (`40-investor-detail-top.png`):
   - `Payment accounts` only displays the count `1`, not the actual bank/bKash account number or name.
   - `House 12, Road 5, Mirpur, Dhaka` appears as a bare line with no `"Address"` label on the left.
   - `Investor ID` is masked (`•••••••••4521`) with no tap-to-reveal eye icon.
   - There are no 1-tap Call / WhatsApp buttons next to the phone number.

## What was expected

`Documents` should allow quick search/filtering by investor or type, and an investor's profile should clearly label their address and show their payout account details (or tap to view them).

## Why it matters

With 50 or 100 investors, scrolling an unsearchable document list to find one person's agreement is painful, and when paying an investor I want to check their bank/bKash number right on their profile.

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

2026-12-10 (Claude): Partly done: office Documents has a search box and paper-type chips; the investor address has its own "Address" label. Still open: showing payout account details on the investor page needs that data from the server (owner decision on what to show).

2026-12-10 (b) (Claude): The investor page lists every payout account: bank or bKash/Nagad/Rocket, account name, main account, and its approved/waiting status. The number is masked to the last 4 digits ("•••• 7788"), as banks and ERPs show it. Investor ID stays masked on purpose (privacy). Call / WhatsApp buttons were added next to the phone number.
