# STF-007 — CEO look leaks onto Staff screens and "Switch to Executive View" shown to Staff

| | |
|---|---|
| Side | Staff |
| Severity | P2 major |
| Type | design |
| Page | Home → Investment Center, Bottom bar → Notifications, More |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section F, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/17-investment-center.png` |
| Status | open |

## What happened

1. Opened `Home → Investment Center` (`17-investment-center.png`, `17b-investment-center-bottom.png`): it renders the **CEO look** — the black+lime two-dot CEO logo, top-right Settings gear and Profile person icons, a separate `← Money | Documents` sub-header, CEO-style padlock cards, and a plain `Back` text link at the bottom — instead of the Staff screen look (`←` button + `SAMPLE DATA` pill + overlapping-circle Staff brand).
2. `Notifications` (`21-notifications.png`) and `More & settings` (`22-more.png`) also display the black+lime two-dot CEO logo at top-left instead of the Staff mark.
3. `More & settings` (`22-more.png`, `24-more-bn.png`) shows a `Switch to Executive View` chip at the bottom (`মালিকের ৩ডি হোমে যান` in Bangla — still referencing "3D home") even when signed in as Staff.

## What was expected

Every screen a staff member reaches should follow one consistent Staff visual style, and Staff accounts without executive access should not see an Executive View / "owner's 3D home" switch.

## Why it matters

Jumping from Staff Home into a completely different CEO header and seeing "Go to owner's 3D home" is jarring and makes me worry I accidentally opened the owner's view.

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
