# CEO-014 — Warehouse Stock, Shipments, Suppliers, and Imports counts disagree across pages

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | wrong-data |
| Page | Home → Warehouse Center → Imports / Shipments / Stock / Suppliers |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/72-wh-stock.png` |
| Status | done |

## What happened

1. `Warehouse Center` (`53-warehouse-top.png`, `56-warehouse-modules-bot.png`) displays **`142 In stock`** and **`Shipments: 3`**, and lists **4** suppliers across its active journeys (`Ningbo Machinery Co.`, `Shenzhen Solar Tech Ltd.`, `Guangzhou Textile Parts`, `Yiwu Wholesale Supply`).
2. Opened `Stock` (`72-wh-stock.png`): shows **`2 Items in stock`** (`Solar Table Fan: 25` + `Mini Quran Lamp: 3` = 28 units total), not 142.
3. Opened `Shipments` (`71-wh-shipments.png`): shows **`2 Active shipments`** (`SHP-2026-041`, `SHP-2026-042`), not 3.
4. Opened `Suppliers` (`73-wh-suppliers.png`): shows only **`2 Suppliers`** (`Ningbo Machinery Co.` and `Shenzhen Solar Tech Ltd.`, `৳11,00,000 Total payable`).
5. Opened `Imports` (`70-wh-imports.png`): summary cards show `4 In transit`, `1 At port`, `1 Received`, **`5 All`** (the filter count math is unclear).

## What was expected

The counts on Warehouse Center module cards and top summary tiles should match the actual lists inside Stock, Shipments, Suppliers, and Imports.

## Why it matters

Seeing "142 In stock" on the summary and then finding only 2 products totaling 28 units inside makes the warehouse numbers unreliable.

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

2026-12-10 (Claude): Warehouse counts are now taken from the same lists the inner pages show (stock count, low stock, active shipments, supplier count and total payable from the supplier list).
