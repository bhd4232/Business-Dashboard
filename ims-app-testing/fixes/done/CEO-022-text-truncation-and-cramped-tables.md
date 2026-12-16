# CEO-022 — Text truncation, cramped 5-column tables, and off-screen button across 360dp phone

| | |
|---|---|
| Side | CEO |
| Severity | P3 minor |
| Type | design |
| Page | LC Files, LC Detail, Upload paper, Warehouse Center, Landed Cost, Profile, G1 Members, Investors |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B, C, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/62-lc-files-list.png` |
| Status | done |

## What happened

On the 360dp-wide test phone, several cards, buttons, and tables truncate or wrap awkwardly:
1. `LC Files` list (`62-lc-files-list.png`): amounts and stages truncate to `USD 35600....` and `USD 184...`.
2. `LC-2026-009` detail (`63-lc-detail-top.png`, `64-lc-detail-bot.png`): hero metric truncates to `USD 35600...`, filename truncates to `lc-2026-009-bank.pdf · Operations · 2026-11-19 14:...`, and the top-bar `Edit LC` icon is pushed off the right edge of the screen (`[689,84][692,123]`).
3. `Upload paper` dialog (`67-lc-upload-paper.png`): button text truncates to `Choose PDF ...`.
4. `Warehouse Center` (`53-warehouse-top.png`, `55-warehouse-company-tasnim.png`): routes truncate (`CHATTOGRAM SEAP...`), status truncates (`China port shipp...`), and tapping `Tasnim Net Industry` leaves its top edge clipped under the header.
5. `Landed Cost` (`68-landed-cost-page.png`): line descriptions truncate (`C&F agent commission and cle...`).
6. `Profile` (`05-profile-from-home.png`): `ceo@example.com` wraps `.com` onto a second line.
7. `G1 Members` (`33b-group-detail-bottom.png`) and `Investors` (`38-investors-list.png`): 5-column tables squeeze `Leaves / after P3` and `Money / awaited` into tall 2-line pills touching the Money column.
8. `New purchase` (`57-new-purchase-top.png`): `ZamZam` and `Chattogram Port God` clip at the right edge without a scroll cue.

## What was expected

All currency amounts, buttons, filenames, routes, and status badges should fit cleanly on a 360dp phone without cutting off important numbers or hiding top-bar icons.

## Why it matters

When the dollar value of an LC or the name of a warehouse gets cut off with `...`, I have to guess or tap extra screens just to read basic numbers.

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

2026-12-10 (Claude): Small-screen fixes: the LC detail Edit button no longer gets pushed off; landed-cost line names get the whole width (amount moved to the second line); the upload button reads "Choose file"; import cards show short port names and a 2-line status; the member table gives the status column more room so "Money awaited" fits on one line.
