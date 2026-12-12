# CEO-018 — Mailbox company button does nothing and per-mailbox notification switches are missing

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | missing |
| Page | Home → More work → Email inbox |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section F |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/88-mailbox-company-tap.png` |
| Status | done |

## What happened

1. Opened `Email inbox` (`87-mailbox-top.png`, `88-mailbox-company-tap.png`).
2. Tapped the bright lime `Sample Company` button under `"Which company are you writing for?"`: nothing opened — there is no way to switch between our companies' mailboxes.
3. Scrolled down to the bottom of Mailbox (`91b-mailbox-end.png`): there are no notification on/off switches per mailbox (`Sales Inbox`, `Accounts`), and there is no dedicated "needs my reply" filter separate from `Unread emails`.
4. Also in `+ Compose` (`90-mailbox-write.png`), `Compose` looks much plainer than the rest of the app and lacks the `SAMPLE DATA` badge.

## What was expected

Tapping the company button should let the CEO switch between companies (updating the mailboxes below), and each mailbox should have a clear notification toggle.

## Why it matters

I run multiple companies and need to quickly switch between ZamZam International, ZamZam Gadget, and Noor Solar mailboxes, and mute noisy mailboxes when needed.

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

2026-12-10 (Claude): The mailbox list follows the chosen company (Second Company has its own Office mailbox), and each mailbox has its own new-mail alert switch, named by mailbox when there is more than one.
