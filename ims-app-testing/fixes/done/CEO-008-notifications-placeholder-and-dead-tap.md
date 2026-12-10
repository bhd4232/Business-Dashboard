# CEO-008 — Notifications show generic "Sample notification." and tapping them does nothing

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | broken |
| Page | Bottom bar → Notifications |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/93-notifications.png` |
| Status | done |

## What happened

1. Opened the `Notifications` tab (`93-notifications.png`).
2. All 4 items (`Money received`, `KYC document update`, `Profit proposal`, `Support message`) show the exact same generic body text: `"Sample notification."` with no person, amount, or project details.
3. Tapped `Money received` (and verified via UI hierarchy): nothing happened (`clickable=false`), it did not open the matching page.

## What was expected

Each notification should explain what happened (who, how much, which project/shipment) and tapping it should open the relevant screen.

## Why it matters

Notifications that say "Sample notification." and do nothing when tapped give me no way to act on urgent alerts.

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

2026-12-10 (Claude): Partly done: sample notifications now have real text instead of placeholders. Still open: tapping a notification should open its page, which needs the server to send a target with each notification (owner decision / separate work).

2026-12-10 (b) (Claude): Notifications now come with a target. The daily to-do list opens Approvals, a late shipment opens Warehouse, a profit proposal opens Proposals and a courier alert opens Courier. Rows that have a target show an arrow and open that page when tapped. Old notifications sent before this change have no target, so they stay as plain text.
