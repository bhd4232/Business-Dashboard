# CEO-031 — Warehouse/Purchasing running counts disagree with Imports (6 vs 1) and Stock shows 33 in stock vs 124 low

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | confusing |
| Page | Home → Warehouse Center, Stock, Purchasing, Website |
| Found | 2026-12-13, report `reports/2026-12-13-live-superadmin.md`, section C, D |
| Sign-in mode | Real |
| Screenshot | `reports/shots/2026-12-13-live-superadmin/09-warehouse.png`, `reports/shots/2026-12-13-live-superadmin/09c-purchasing.png` |
| Status | fixed |

## What happened

Came back — was `CEO-014`.

1. On `Warehouse Center` (`09-warehouse.png`) and `Purchasing` (`09c-purchasing.png`), the company chips at the top read `All 6` (`6 running`) and `Tasneem Knitting ind... 4` (`4 running`).
2. Right below, `Purchasing` says `1 on the way` / `1 In transit` and `Imports: 1`, `Open LC: 3`, `Shipments: 0`. It is unclear why the top bar counts `6 running` when only `1` import is listed.
3. On the `Stock` door (`09-warehouse.png`) and `Inventory & Stock` (`09b-warehouse-stock.png`), it says `33 items in stock` alongside `124 running low` — products with `Stock: 0` and `Reorder <= 0` are counted as "low stock" without separating "Out of stock" from "Running low".
4. Also on `Business health`, it reported `Sales today: ৳4.3K · 1 orders` (an offline/manual order), while `Website` (`10-website.png`) says `Orders today: 0` without clarifying "Website orders today".

## What was expected

Make the `6 running` chip count match what opens below (or label it clearly, e.g., "6 active POs & LCs"), separate out-of-stock from low-stock, and label `Website → Orders today` as `Website orders today`.

## Why it matters

When the top chip says `6` and the hero card says `1`, or `124 running low` when only `33` items are in stock, the CEO does not know which number to trust.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on: 2026-12-13
- Branch / commit: `feature/ims-app-ceo-028-034` (see the commit on this branch)
- What changed: Company chips count imports on the way only (drafts were counted as running: 1 on the way + 5 drafts = "6"), label "N on the way". Server sends `out_of_stock_count` and `running_low_count`; the Stock card shows "N out of stock" and "M running low" (falls back to the old pill on an older server). Website label is "Website orders today".
- Files: `OfficeWarehouseController.php`, `MobileAppWarehouseTest.php`, app `WarehouseScreens.kt`, `WebsiteScreens.kt`, `Api.kt`, strings
- How it was checked: `MobileAppWarehouseTest` (out 1 / low 0 for the stock-0 product). On the live phone: "All 1" on the way, "Website orders today".
