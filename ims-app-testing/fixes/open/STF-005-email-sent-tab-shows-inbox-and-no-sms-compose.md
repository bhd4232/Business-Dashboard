# STF-005 — Email & SMS Sent tab shows Inbox, no SMS sending, and raw log keys

| | |
|---|---|
| Side | Staff |
| Severity | P2 major |
| Type | broken |
| Page | Home → Email & SMS |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section D |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/15e-email-sent.png` |
| Status | open |

## What happened

1. Opened `Email & SMS` (`15-email-sms.png`) and tapped the `Sent` tab (`15e-email-sent.png`): it displays the exact same 4 Inbox conversations (`Wholesale order of 50 fans`, `LC margin paid`, `Courier pickup tomorrow`, `Dates shipment papers`) and `Unread: 4`.
2. Tapped the `SMS` tab (`15b-sms-tab.png`): there is no button to send a new SMS or broadcast to a customer/group, and `Recent SMS logs` displays raw internal snake_case key `order_placed`.
3. Tapped `+ Compose` (`15d-email-compose.png`): only supports `To (email)` (no SMS option, no customer/investor contact picker, no file attachment, no rich-text formatting). Also `Mailboxes 3` on the Inbox card is not tappable to filter by mailbox.

## What was expected

`Sent` should list only sent emails, `SMS` should let staff compose/send a quick SMS to a customer (using templates like "Order placed"), and `+ Compose` should support attachments and recipient lookup.

## Why it matters

When I need to check whether a reply was actually sent or message a customer quickly by SMS, `Sent` shows incoming mail instead and I cannot send an SMS at all.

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
