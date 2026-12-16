# CEO-029 — Investment Overview timeline card shows ৳0 / Investors ৳0 while Project & Group show ৳20L

| | |
|---|---|
| Side | CEO |
| Severity | P1 blocker |
| Type | wrong-data |
| Page | Home → Investment (Overview tab) |
| Found | 2026-12-13, report `reports/2026-12-13-live-superadmin.md`, section B |
| Sign-in mode | Real |
| Screenshot | `reports/shots/2026-12-13-live-superadmin/26-staff-investment.png`, `reports/shots/2026-12-13-live-superadmin/05c-project-detail.png` |
| Status | fixed |

## What happened

1. Opened `Investment` (`Money`, Overview tab, `26-staff-investment.png` / `30-ceo-investment-bn.png`).
2. Below the group timeline (`G5`..`G1`), the selected `G5 · P2` (`Group-5`, `Running`, `1 Nov 2026 -> 1 Jan 2027 · 19 days left`) card displays `৳0`, an empty grey progress bar, and `Investors ৳0`.
3. Tapped `Open project` on that same card (`05c-project-detail.png`): the project actually has `4` investors and `Investors ৳20L` (`৳20,00,000` in `Groups`, `05-groups.png`).
4. Also, `Capital at work` at the bottom correctly shows the total invested pool across groups, making the `৳0` card right above it contradict the rest of the screen.

## What was expected

The timeline summary card for `G5 · P2` (and any selected project bar) should show the real invested amount (`৳20L`) and filled progress bar, matching `Groups` and `Project detail`.

## Why it matters

Seeing `৳0` and `Investors ৳0` on the very first card of Investment Center makes a busy CEO think the running project has no money in it.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on: 2026-12-13
- Branch / commit: `feature/ims-app-ceo-028-034` (see the commit on this branch)
- What changed: Server: the group list's timeline bars carried only dates and status, so the app read `invested` as its default "0". Each bar now carries `code`, `invested`, `company_contribution` and `target` (the same as the current project), with the invested sum loaded in one query.
- Files: `app/Http/Controllers/Api/MobileApp/OfficeGroupsController.php`, `tests/Feature/Api/MobileAppOfficeGroupsTest.php`
- How it was checked: `MobileAppOfficeGroupsTest` checks the timeline bar's invested equals the project's. On the live phone the card still shows ৳0 until this server change is deployed (the live server sends no amount on the bar).
