# STF-001 — Conflicting numbers across Home, Orders, Sales Report, Inventory, Products, Purchases, and More

| | |
|---|---|
| Side | Staff |
| Severity | P1 blocker |
| Type | wrong-data |
| Page | Home, Sales report, Orders & sales, Customers, Products, Inventory, Purchases, Investors, More |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section A, B, C, E, F, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/03a-sales-report-top.png` |
| Status | open |

## What happened

Numbers across the Staff portal contradict each other everywhere:

1. **Orders & customer due:** `Home → Sales today` (`01-home.png`) says `14 orders · ৳48,500` and `Customer due: ৳1.3L`. Opening `Orders & sales` (`04-orders-list.png`) shows only `3` orders (`All 3`, totaling `৳15,100`). Opening `Customers` (`07-customers-list.png`) shows `2` customers with `13` orders (`4 + 9`) and total due `৳5,200` (`৳3,000 + ৳2,200`), not `৳1.3L`.
2. **7 Days vs This Month identical:** On `Home` (`02c-home-7days.png`, `02d-home-month.png`) and `Sales report` (`03c-sales-report-7days.png`, `03d-sales-report-month.png`), selecting `7 Days` and `This Month` both display the exact same `৳4,25,000` (`118 orders`), while `Collected today` (`৳36K`), `Spent today` (`৳4.2K`), `Account balance` (`৳8.9L`), and `Top products` never change.
3. **Top products exceeds Period sales:** On `Sales report` (`Today`, `03a-sales-report-top.png`), `Period sales` is `৳48,500`, yet `Top products → Solar Table Fan` alone shows **`৳75.6K`** (greater than total sales), and `Mini Quran Lamp` has no amount label.
4. **Low-stock counts disagree (3 vs 2 vs 1):** `Home → Inventory` badge says `3` (`01-home.png`), `Sales report → Keep an eye on → Low stock` says `3` (`03b-sales-report-bottom.png`), `Products` says `Low stock: 2` (`09-products-list.png`), and `Inventory & Stock` says `Low stock: 1` (`11-inventory.png`, missing `Rechargeable Blender`).
5. **Purchases running vs In transit:** `Sales report` says `Purchases running: 2` (`03b-sales-report-bottom.png`), while `Purchases` says `In transit: 1` (`12-purchases.png`).
6. **Website orders waiting:** `Sales report` says `Website orders waiting: 5`, while `Home → Orders & Sales` badge says `1`.
7. **KYC waiting & Companies:** `Approvals → KYC waiting for review` says `1` (`16-approvals.png`), while `Investors → KYC to check` says `2` (`18-investors.png`). `More → Companies` says `1` (`22-more.png`), while `Investment Center` and `All companies` show `2` (`Sample Company` and `Second Company`).

## What was expected

Every metric, badge, and period filter across Home, Sales Report, and the underlying lists should be calculated from the same numbers and match each other.

## Why it matters

When today's sales are ৳48,500 but one product alone says ৳75.6K, and low-stock says 3, 2, or 1 depending on which card I tap, I cannot trust any number in the app and have to go back to the computer.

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
