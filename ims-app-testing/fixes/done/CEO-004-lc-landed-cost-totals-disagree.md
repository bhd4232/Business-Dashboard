# CEO-004 — LC-2026-009 Landed Cost shows two different totals (৳45,20,000 vs ৳49,34,800)

| | |
|---|---|
| Side | CEO |
| Severity | P1 blocker |
| Type | wrong-data |
| Page | Home → Warehouse Center → PO-2026-041 → Landed Cost → Open Landed Cost |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/68-landed-cost-page.png` |
| Status | done |

## What happened

1. Opened `PO-2026-041` and switched to the `Landed Cost` tab (`60-po-landed-cost.png`). It links to `LC-2026-009` and shows `Subtotal: ৳39,00,000`, `China to BD costs: ৳6,20,000`, `Total: ৳45,20,000`.
2. Tapped `Open Landed Cost` (`68-landed-cost-page.png`) for the same `LC-2026-009`: it shows `৳49,34,800` total (`Goods value: ৳42,89,800` + `Total extra costs: ৳6,45,000`).

## What was expected

`PO-2026-041` and its linked `LC-2026-009` Landed Cost screen should show the exact same goods value, extra costs, and total cost.

## Why it matters

A ৳4.15 lakh difference on the exact same shipment makes me doubt our import costing and product pricing.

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

2026-12-10 (Claude): The sample landed-cost sheet now matches PO-041 (rate 120, $32,500, goods ৳39,00,000 + costs ৳6,20,000 = ৳45,20,000), and the item shares add up to the total.
