# STF-003 — Sample mode actions fail with "not connected to server" and raw Refused(...) errors

| | |
|---|---|
| Side | Staff |
| Severity | P1 blocker |
| Type | broken |
| Page | Orders → Order detail, New order, Resellers, Courier |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section B, D |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/05c-order-change-stage.png` |
| Status | open |

## What happened

1. Opened `Orders & sales → ORD-2026-0101` and tapped `Change stage` (`05c-order-change-stage.png`): no stage picker opened; instead a red snackbar appeared (clipped behind the gesture bar) saying `"The app is not connected to the server yet."`.
2. Tapped `Add payment → Save` (`05g-add-payment-save.png`), `Book courier` (`05h-book-courier.png`), and `Share PDF` (`05i-share-pdf.png`): all three showed `"The app is not connected to the server yet."` (`Book courier` did not even open a booking form).
3. Opened `+ New order`, picked `Rahim Uddin`, added `Solar Table Fan`, and tapped `Create order` (`06e-new-order-submit.png`): showed `"The app is not connected to the server yet."`.
4. Tapped `Approve` in `Resellers` (`08b-reseller-approve.png`), `Approve` in `Withdrawals` (`08d-withdrawals-approve.png`), and `Sync` in `Courier` (`14b-courier-action.png`): all three showed a toast printing the raw Kotlin object string: **`Refused(message=Not available in sample mode.)`**.

## What was expected

In Sample mode, forms like `Change stage` and `Book courier` should open so staff/testers can inspect them, sample writes should simulate success or show a clean plain-English message (never raw `Refused(message=...)` code text or `"not connected to the server yet"` when offline/sample mode was chosen intentionally).

## Why it matters

Seeing `"The app is not connected to the server yet."` and raw Kotlin `Refused(message=...)` text makes me think the app or my internet connection is broken and blocks testing half of the daily workflows.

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
