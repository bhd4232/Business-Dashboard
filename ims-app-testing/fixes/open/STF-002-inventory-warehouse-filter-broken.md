# STF-002 — Inventory warehouse filter does nothing; cannot see stock per warehouse

| | |
|---|---|
| Side | Staff |
| Severity | P1 blocker |
| Type | broken |
| Page | Home → Inventory (Stock by warehouse) |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/11c-inventory-chittagong.png` |
| Status | open |

## What happened

1. Opened `Inventory` (`11-inventory.png`). Under `All warehouses`, it shows `Items in stock: 2`, `Low stock: 1`, `Solar Table Fan (Stock: 25)`, and `Mini Quran Lamp (Stock: 3)` — with no indication of which warehouse holds which stock.
2. Tapped `Main Warehouse` (`11b-inventory-main-wh.png`): the exact same totals and stock counts remain (`2`, `1`, `Stock: 25`, `Stock: 3`).
3. Tapped `Chittagong` (`11c-inventory-chittagong.png`): again, the exact same totals and stock counts remain (`2`, `1`, `Stock: 25`, `Stock: 3`).
4. Also `Rechargeable Blender` (`Stock: 0` in `Products`) does not appear in `Inventory & Stock` at all.

## What was expected

Selecting `Main Warehouse` or `Chittagong` should filter the stock counts and product list to that warehouse only, and `All warehouses` should show the per-warehouse breakdown on each item (plus out-of-stock items).

## Why it matters

When a customer or manager asks "how many Solar Table Fans are in Chittagong right now?", I cannot answer in 5 seconds because every warehouse tab shows the exact same numbers.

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
