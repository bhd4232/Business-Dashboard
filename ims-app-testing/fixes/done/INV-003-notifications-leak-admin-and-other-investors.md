# INV-003 — Investor Notifications show CEO/admin alerts about other investors' money and KYC

| | |
|---|---|
| Side | Investor |
| Severity | P1 blocker |
| Type | wrong-data |
| Page | Home → Notifications bell |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, section F |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/22-notifications.png` |
| Status | done |

## What happened

1. On the Investor Home screen (`05-home-top.png`), tapped the top-right Notifications bell icon (which shows a red unread dot, with no number).
2. The **Notifications** page (`22-notifications.png`) showed 4 items meant for the CEO/office staff:
   - `"Money received — Karima Begum sent ৳2,50,000 for P-002 — Gift items for Eid. Confirm it in Approvals."`
   - `"KYC document update — Karima Begum sent her NID and selfie for review."`
   - `"Profit proposal — P-003 — Power bank batch has a profit proposal waiting."`
   - `"Support message — Rahim Uddin asked when the next payout is."`
3. Tapping any of the 4 rows does nothing (`clickable="false"` in the UI tree).

## What was expected

The Investor Notifications screen should show **only this investor's own alerts** (e.g. payout sent, payment confirmed, KYC approved/rejected, new agreement, support reply), tapping each notification should open the matching page, and the bell badge should show an unread count that matches the unread items on the Notifications page.

## Why it matters

Seeing another investor's name, `৳2,50,000` deposit, and NID/selfie notice inside my own investor portal makes me worry that other investors can see my private money and ID details too.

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

2026-12-10 (Claude): Sample mode only, not a real leak. In Sample mode the app showed the office's sample list to the sample investor. A real investor account calls its own endpoint (`/api/v1/app/investor/notifications`), which returns only that investor's messages (covered by `MobileAppInvestorIsolationTest`). The sample investor now gets their own messages. Tap-to-open on investor notifications is still open, together with the other INV items.
