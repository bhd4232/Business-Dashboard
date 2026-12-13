# CEO-028 — Profit Distribution step "1. Profit proposals" opens "Payout batches" instead

| | |
|---|---|
| Side | CEO |
| Severity | P1 blocker |
| Type | broken |
| Page | Home → Investment → Profit Distribution → 1. Profit proposals |
| Found | 2026-12-13, report `reports/2026-12-13-live-superadmin.md`, section B |
| Sign-in mode | Real |
| Screenshot | `reports/shots/2026-12-13-live-superadmin/07-profit-distribution.png`, `reports/shots/2026-12-13-live-superadmin/07c-profit-proposals.png` |
| Status | fixed |

## What happened

1. Opened `Investment` → `Profit Distribution` (`07-profit-distribution.png`).
2. Tapped `1. Profit proposals` ("Accept the profit of a finished trade, or enter it by hand").
3. The app opened `Payout batches` ("Making a batch and downloading its bank list are done on the website. Nothing here yet") (`07c-profit-proposals.png`) instead of `Profit proposals`.
4. Went back and tapped `1. Profit proposals` a second time; it opened `Payout batches` again. (By contrast, opening `Approvals` → `Profit proposals to approve` opens `Profit proposals` properly with the 9 pending items, `11b-profit-proposals.png`.)

## What was expected

Tapping `1. Profit proposals` on `Profit Distribution` should open `Profit proposals`, matching step 1 of the profit workflow.

## Why it matters

A CEO walking through Profit Distribution step by step (1 → 2 → 3) hits an empty Payout batches screen on Step 1 and cannot review the 9 waiting profit proposals from here.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on: 2026-12-13
- Branch / commit: `feature/ims-app-ceo-028-034` (see the commit on this branch)
- What changed: The steps were wired correctly (the Approvals entry proved it). The page put the group list above the steps and it loads after a second, pushing every step down by its height; a tap aimed at "1. Profit proposals" landed on "3. Payout batches". The steps now come first and never move; the group list is under them.
- Files: `ims-app/.../ui/pages/InvestmentManageScreens.kt` (`ProfitHubScreen`)
- How it was checked: On the phone (live account, look only): Profit Distribution → 1. Profit proposals opens "Profit proposals" with the waiting list.
