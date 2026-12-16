# STF-008 — Missing Customers tile, Reseller/Supplier details, product variations in New order, and unsafe 1-tap actions

| | |
|---|---|
| Side | Staff |
| Severity | P2 major |
| Type | missing |
| Page | Home, Orders & sales, New order, Customers, Resellers, Products, Suppliers |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section A, B, C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/13b-supplier-detail.png` |
| Status | open |

## What happened

Several everyday employee tasks hit missing pages, missing fields, or risky one-tap actions:

1. **Customers buried off Home:** `Home → Your modules` (`01-home.png`) has 8 tiles in a 3-column grid (leaving an empty 9th slot), while `Customers` is hidden behind an icon in the top-right corner of `Orders & sales` (`04-orders-list.png`). Also `Selim Reza` (`ORD-2026-0103`) is missing from `Customers` (`07-customers-list.png`) and `Pick customer` (`06d-new-order-pick-customer.png`).
2. **New order gaps:** `New order` (`06-new-order.png`) does not let staff choose product variations (e.g., `Solar Table Fan` has `White ৳1,800` and `Black ৳1,850` in `09c-product-detail.png`, yet New order only adds base `Solar Table Fan` at `৳1,800`), `Pick customer` (`06d-new-order-pick-customer.png`) has no search box, unit price is not editable, and `Advance (optional)` lacks a payment method/account picker (unlike `Customers → Receive payment`, `07c-customer-receive-pay.png`).
3. **Resellers lacks detail & exposes bare Reject:** `Resellers` (`08-resellers.png`) cards are not tappable (no detail view with address, commission rate, order history, or KYC docs), and already-`Approved` reseller `Rina Gadget Shop` has a bright pink `Reject` button right on the list card (easy to hit accidentally).
4. **Supplier card launches international Call instead of detail:** In `Suppliers & payables` (`13-suppliers.png`), tapping anywhere on `Shenzhen Solar Co.` immediately opens the phone Dialer (`13b-supplier-detail.png`, `+86 13800000001`) instead of opening a supplier detail page with purchase history and payable ledger.
5. **Product form & detail gaps:** `New product` (`10-new-product.png`) allows only 1 photo (`Photos (0 of 1)`), has no description or variations fields, and `Product detail` (`09c-product-detail.png`) shows no photos and prints a redundant label `Stock: 25` alongside `25 pcs`.

## What was expected

Put `Customers` on Home, open Reseller and Supplier detail pages when tapping their cards (keep `Call` restricted to the `Call` pill and protect `Reject` behind a detail view + confirmation), and support variations + customer search + payment method in `New order`.

## Why it matters

Accidentally dialing an international supplier number in China when trying to check their due ledger, or not being able to pick "Black" on a Solar Table Fan order, slows down counter work and causes mistakes.

## Error log (only for crashes / errors)

```
```

## Seen again

- 2026-12-13 — `reports/2026-12-13-live-superadmin.md` (live Super Admin run: Customers still off Home, Resellers cards still expose 1-tap `Reject` without detail view)

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:
