# CEO-024 — Duplicate Profile links on More, hidden view switcher, and extra hops

| | |
|---|---|
| Side | CEO |
| Severity | P3 minor |
| Type | confusing |
| Page | More, Investment Center, Project detail, Groups Timeline |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section A, B, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/06-settings-from-home.png` |
| Status | done |

## What happened

1. On `More` (`06-settings-from-home.png`), `Profile` appears **three** times (top-left CEO card, middle bento tile `Profile / Password`, and full-width row `Profile / Your details and password`), while `Switch to Staff ERP` is tucked as a small pill at the bottom right (and on Staff view `94-staff-erp-view.png`, the 4th bottom tab icon has no `"More"` text label).
2. On `Profile` (`05-profile-from-home.png`), it tells the CEO/Super Admin: `"To change these details, please contact the company office."`
3. On `Investment Center` (`28-investment-center.png`, `29-investment-center-bottom.png`), there is no top-left `←` Back button — only a `Back` text link hidden at the very bottom after scrolling.
4. On `Project P-001` (`35-project-detail-bottom.png`), tapping `Write a project update` opens the generic `Project updates` list (`36-write-project-update.png`) where you must tap `Write an update` a second time, and `G1 — Gadget import` appears twice on `P-001` (`34-project-detail.png`).
5. On `Groups → Timeline` (`31-groups-timeline.png`), `G3` and `G4` display empty grey rows with nothing plotted on them.

## What was expected

Clean single entry points on `More`, a top-left Back arrow on `Investment Center`, and direct navigation to the compose form when tapping `Write a project update` from a project.

## Why it matters

Small extra taps and repeated buttons clutter the experience for a busy user with 2 minutes.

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

2026-12-10 (Claude): Duplicate Profile row removed from More. "Write a project update" from a project opens the form at once with that project chosen. The group shows once on a project page. Group timeline rows with no project in the six months now say so ("No project yet" / "Last project ended …"). USD amounts use the normal money format.
