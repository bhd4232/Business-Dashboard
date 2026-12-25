# CEO-021 — Floating "Advance to Port Unload" bar covers shipment details and Linked LC content

| | |
|---|---|
| Side | CEO |
| Severity | P3 minor |
| Type | design |
| Page | Home → Warehouse Center → PO-2026-041 (Journey / LC & Docs) |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/59-po-lc-docs.png` |
| Status | done |

## What happened

1. Opened `PO-2026-041` (`58-po-detail-top.png`): the floating `Advance to Port Unload >>` bar at the bottom overlaps and slices the `Vessel: MV BAY EXPRESS` row in half.
2. Switched to the `LC & Docs` tab (`59-po-lc-docs.png`): the same floating bottom bar covers the `ETA` row and the bottom green button inside the `Linked LC File` card.

## What was expected

The scroll area should have enough bottom padding (or dock the action button cleanly below the scroll container) so no text or button is ever hidden behind the floating bar.

## Why it matters

Information and buttons trapped underneath a floating bar look broken and make me miss details like the ship's ETA.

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

2026-12-10 (Claude): Import (PO) details: the bottom space now counts the phone's navigation bar plus the floating bar, so the last rows are no longer covered.
