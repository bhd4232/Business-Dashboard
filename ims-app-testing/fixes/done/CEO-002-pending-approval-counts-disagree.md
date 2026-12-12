# CEO-002 — Pending approval count disagrees across Home, Approvals, and detail lists

| | |
|---|---|
| Side | CEO |
| Severity | P1 blocker |
| Type | wrong-data |
| Page | Home → Approvals → Money to confirm / Investor requests |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section A, E |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/09b-review-next-from-home.png` |
| Status | done |

## What happened

1. On Home (`02-home-top.png`), the `Office` tile says `8 Pending`, `Today's work:` says `8 Pending`, and the bottom navigation `Approvals` badge says `8`.
2. Scrolled down Home to `To do today` (`04-home-bottom.png`): the seven rows (`2 + 1 + 2 + 2 + 1 + 2 + 1`) add up to **11**.
3. Opened `Approvals` (`09b-review-next-from-home.png`): the hero card says **`11 Pending`**, while the 5 summary cards (`2 Money + 1 KYC + 2 Proposals + 2 Support + 1 Requests`) add up to **8**, and the bottom nav badge still says **`8`**.
4. Opened `Money to confirm` (`78-money-to-confirm.png`): Approvals said `2`, but only **1** item (`Karima Begum`) is inside.
5. Opened `Investor requests` (`11-office-tile.png`): Approvals said `1`, but **2** items (`Rahim Uddin` and `Karima Begum`) are inside.

## What was expected

Every badge, summary tile, and list count should show the exact same number as the actual items waiting inside.

## Why it matters

If the app tells me 8 things need me, then shows 11 inside, and then shows 1 item where it promised 2, I cannot trust the numbers and might miss urgent payments or requests.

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

2026-12-10 (Claude): The Home "Pending" figure, the Office tile, the Approvals total and the Approvals tiles all come from the same to-do list (11 in sample mode). Payouts and Capital back tiles were added, so the tiles add up to the total.
