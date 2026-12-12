# CEO-015 — Search bars on LC Files, Imports, and Shipments say "Search by name or phone"

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | confusing |
| Page | Warehouse Center → LC Files / Imports / Shipments |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/62-lc-files-list.png` |
| Status | done |

## What happened

1. Opened `Warehouse Center → LC Files` (`62-lc-files-list.png`): the search bar placeholder says `Search by name or phone`.
2. Opened `Imports` (`70-wh-imports.png`): the search bar placeholder says `Search by name or phone`.
3. Opened `Shipments` (`71-wh-shipments.png`): the search bar placeholder says `Search by name or phone`.

## What was expected

Each search bar should tell the user what it actually searches (e.g. `Search by LC number, bank, or vessel`, `Search by PO or supplier`, `Search by shipment or container`).

## Why it matters

Seeing "Search by name or phone" on LC files and shipping containers looks like a copy-paste mistake and makes me unsure whether searching by PO or LC number works.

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

2026-12-10 (Claude): Each warehouse page has its own search hint (imports, LC, shipments, suppliers, products).
