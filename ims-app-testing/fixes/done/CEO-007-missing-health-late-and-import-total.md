# CEO-007 — Business Health card missing on Home; Warehouse lacks counts, late alerts, and import total

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | missing |
| Page | Home → Warehouse Center |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section A, C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/02-home-top.png` |
| Status | done |

## What happened

1. Looked at Home (`02-home-top.png`) for 5 seconds: there is no `Business Health` card explaining whether the business is healthy or what is late/at risk.
2. Looked at the `Warehouse` tile on Home: it shows two pills, `In-Stock` and `In-Transit`, with **zero numbers** on them.
3. Opened `Warehouse Center` (`53-warehouse-top.png`): it shows `4 In transit`, `1 At port`, `2 Open LC`, `142 In stock`, and 4 POs (`Step 4/8`, `3/8`, `6/8`, `2/8`), but **nothing says which import is late** and **nothing shows the total ৳ stuck in imports right now**.

## What was expected

1. Home should have a clear Business Health summary (what is OK, what is late, and total money/shipments at risk).
2. The Warehouse tile on Home should show actual counts (e.g. `4 In-Transit`, `1 Late`).
3. Warehouse Center should show a single total for "Money stuck in imports right now" and flag overdue/late shipments clearly.

## Why it matters

In 2 minutes between meetings, I cannot tell if any shipment from China is late or how much money is currently tied up in imports.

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

2026-12-10 (Claude): Waiting for the owner: Needs owner rules: what counts as a "late" shipment and how "business health" is measured.

2026-12-10 (b) (Claude): Owner said to use the usual ERP rules. Late = the ETA has passed and the goods have not reached the port. Stuck at the port = more than 4 free days at Chattogram, after which storage charges start. Health uses a traffic light per area: imports, stock vs re-order level, approvals vs the 48-hour target, and capital due within 7 days. The Home warehouse tile shows "N late" in red. Warehouse Center shows "Money in imports now", the late and stuck counts, and a pill on each import card. Import detail shows ETA and days at the port. Code: `App\Ims\Warehouse\ImportAlerts`, `OfficeController::health()`. Tests added.
