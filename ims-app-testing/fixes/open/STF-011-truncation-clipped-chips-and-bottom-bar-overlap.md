# STF-011 — Text truncation, clipped chips/snackbars, and off-screen button push across Staff pages

| | |
|---|---|
| Side | Staff |
| Severity | P3 minor |
| Type | design |
| Page | Home, Order detail, New product, Inventory, Purchases, Email compose, Approvals, Investors |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section A, B, C, D, F |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/11d-inventory-adjust.png` |
| Status | open |

## What happened

Multiple screens truncate or clip UI elements on the 720×1600 test phone:

1. `Home → Office work` (`02-home-scrolled.png`): subtitle truncates mid-word to `KYC, money, proposals & bat...`.
2. `Inventory` (`11-inventory.png`): `Chittagong` warehouse pill clips at the right edge of the screen; `Adjust / Damage` dialog (`11d-inventory-adjust.png`) clips `Shipment da` off the right edge of the dialog.
3. `Purchases` (`12-purchases.png`): `Shenzhen Solar Co. · 3 i...` truncates because of the wide status pill.
4. `Email & SMS → Compose` (`15d-email-compose.png`): `Office` mailbox pill sits right against the dialog edge with no scroll hint.
5. `Investors` (`18-investors.png`): `KYC to che...`, `No KYC or ...`, and `Mizanur Rahman G3` are cramped/truncated; `Investor detail` (`18c-investor-detail.png`) truncates `Profit recei...`.
6. `New product` (`10b-new-product-empty.png`): showing `"Please fill in every field."` pushes the `Save product` button half off the bottom edge of the screen.
7. `Order detail` (`05c-order-change-stage.png`): the red error snackbar `"The app is not connected to the server yet."` is clipped behind the bottom system gesture bar.
8. `Approvals` (`16b-approvals-bottom.png`): bottom `More work` rows (`Profit proposals`) sit behind the floating bottom navigation bar.

## What was expected

All chips, cards, snackbars, and action buttons should wrap or scroll cleanly with proper bottom padding above the navigation bar and gesture bar.

## Why it matters

Cut-off labels like `Shipment da`, `KYC to che...`, and clipped snackbars make dialogs look unfinished and hide important options.

## Error log (only for crashes / errors)

```
```

## Seen again

- 2026-12-13 — `reports/2026-12-13-live-superadmin.md` (live Super Admin run: `KYC, money, proposals & batc...` still truncates on Staff Home)

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:
