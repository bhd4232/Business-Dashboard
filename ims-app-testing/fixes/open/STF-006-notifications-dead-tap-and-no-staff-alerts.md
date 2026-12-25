# STF-006 — Staff Notifications only show IMS alerts, do nothing on tap, and lack operational alerts

| | |
|---|---|
| Side | Staff |
| Severity | P2 major |
| Type | broken |
| Page | Bottom bar → Notifications (and Home top bell icon) |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/21b-notif-tap.png` |
| Status | open |

## What happened

Came back (tapping still does nothing) — was `CEO-008`.

1. Opened `Notifications` (`21-notifications.png`). All 4 notifications are investor/IMS alerts (`Money received`, `KYC document update`, `Profit proposal`, `Support message`) — there are zero notifications for daily office work (new orders, low stock, courier returns, or reseller applications/withdrawals).
2. Tapped `Money received` (`21b-notif-tap.png`): nothing happened (`clickable=false` in UI hierarchy); it did not open `Money to confirm` or clear the unread green dot.
3. There is also no "Mark all read" action.

## What was expected

Staff should receive operational alerts (new orders, low stock, courier issues, reseller requests) alongside IMS alerts, and tapping any notification should open the matching page and mark it read.

## Why it matters

If tapping an alert does nothing and I never get notified about new orders or low stock, the Notifications tab is just a static list I end up ignoring.

## Error log (only for crashes / errors)

```
```

## Seen again

- 2026-12-13 — `reports/2026-12-13-live-superadmin.md` (live Super Admin run: 100/92 deploy/backup alerts, non-clickable)

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:

2026-12-13 (Claude): Part done with `CEO-030`: every notification now opens on tap, is marked read, "Mark all read", unread badge on the bar (Staff too). Still open: office alerts for new orders / low stock / courier / resellers — what to send and to whom is a business rule for the owner.
