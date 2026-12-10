# CEO-005 — New LC file dialog clips the Create/Save button off-screen

| | |
|---|---|
| Side | CEO |
| Severity | P1 blocker |
| Type | broken |
| Page | Home → Warehouse Center → LC Files → New LC file + |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/69-new-lc-form.png` |
| Status | done |

## What happened

1. Opened `Warehouse Center → LC Files` and tapped `New LC file +`.
2. On the 360dp phone (`69-new-lc-form.png`), the `New LC file` dialog is too tall and does not scroll properly to show its bottom action: the `Stage` chips are sliced in half at the bottom of the dialog, and the `Create LC` / `Save` button is completely invisible/unreachable (only `Cancel` appears).

## What was expected

The `New LC file` form should fit or scroll cleanly on a 360dp screen so every stage chip and the Create/Save button are clearly visible and tappable.

## Why it matters

I cannot create a new LC file from my phone at all because the Save button is cut off the screen.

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

2026-12-10 (Claude): New LC dialog: the Create button sits in the dialog's own button row, so it is always visible. Chips wrap and the form scrolls inside a fixed height. Checked on the Nokia G10.
