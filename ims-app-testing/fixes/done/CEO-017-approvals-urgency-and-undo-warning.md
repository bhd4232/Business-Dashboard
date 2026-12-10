# CEO-017 — Money to confirm dialogs omit "cannot be undone"; Approvals lacks urgency/age and 1-tap action

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | missing |
| Page | Bottom bar → Approvals → Money to confirm |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section E |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/84-money-received-dialog.png` |
| Status | done |

## What happened

1. Opened `Approvals` (`09b-review-next-from-home.png`): it shows `11 Pending` and categories, but nothing shows **which item is most urgent** or **how old the oldest item is**.
2. You cannot approve/finish any item in 1 tap from the Approvals overview — every row opens another sub-page first.
3. Opened `Money to confirm` and tapped `Remove` (`83-money-remove-dialog.png`) and `Money received` (`84-money-received-dialog.png`): neither confirmation dialog tells the user that **this action cannot be undone** (and `Money received` uses jargon `"a receiving voucher is booked"`).

## What was expected

Approvals should highlight the oldest/most urgent items with ages (e.g. `4 days waiting`), support quick approval, and clearly warn on irreversible money confirmations that they cannot be undone.

## Why it matters

When confirming ৳2,50,000, I need a crystal-clear warning if I cannot undo a mistake, and on the main Approvals screen I need to see what has been waiting longest first.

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

2026-12-10 (Claude): Partly done: Confirm money and Remove now say "This cannot be undone". Still open: showing how long an item has waited and one-tap approve — new features, owner decision.

2026-12-10 (b) (Claude): Each Approvals line now says how long its oldest item has waited ("Waiting 4 days"). The list is sorted oldest first. Anything past the usual 2-day (48-hour) target shows red and counts as "Needs action now" on Business health. The Home to-do shows the same ages. One-tap approve was left out on purpose: in ERP practice a money approval opens its review screen first (four-eyes).
