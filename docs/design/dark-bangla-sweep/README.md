# Dark + Bangla admin list sweep (2026-12-16)

Quick sweep of every admin list/table page in **dark mode + Bangla** at
**390px**, **1440px** and **320px**, with extra screenshots for the main list
families in `screenshots/`.

## Coverage

- 59 list/table pages from the 92-page admin inventory, plus the Admin
  Dashboard at all three widths (same pages as the earlier phone-bulk crawl).
- Locale switched through the real `GET /admin/language/bn` route in each
  browser context, dark mode via the app's dark theme (`prefers-color-scheme:
  dark` → `html.fi.dark`).
- At every page/width checked: page-level horizontal overflow, visible
  interactive/heading labels clipped by `overflow: hidden`, elements outside the
  viewport, large light surfaces left in dark mode, and console/page errors.

## Result

| Width | Pages | Overflow | Clipped labels | Light surfaces | Real outside elements | Errors |
| --- | --- | --- | --- | --- | --- | --- |
| 320px | 59 | 0 | 0 | 0 | 0 (only decorative SVG paths in the two AI media libraries) | 0 |
| 390px | 59 | 0 | 0 | 0 | 0 (same decorative SVG paths) | 0 |
| 1440px | 59 | 0 | 0 | 0 | 0 | 0 |

The only console message is the browser's own `beforeunload` warning on
`/admin` when the app-update notice is pending; it is not an app error. Pending
upgrade notice was dismissed with Later for the documentation screenshots.

## Bangla gaps fixed

The visual pass found raw enum labels on custom phone cards and two order
relation-card partials that did not go through `__()`, unlike their desktop
table columns. All are wrapped now (fallback unchanged; missing keys still fall
back to English):

- `products/list-card.blade.php` — status (`পাওয়া যাচ্ছে`, `শীঘ্রই আসছে`)
- `vouchers/list-card.blade.php` — status, voucher type, transaction type
  (`অনুমোদিত`, `যাচাই হয়েছে`, `ক্রেডিট ভাউচার`, `গ্রাহক পেমেন্ট`)
- `customers/list-card.blade.php` — risk level (`উচ্চ ঝুঁকি`, `মাঝারি ঝুঁকি`,
  `কম ঝুঁকি`, `কালো তালিকাভুক্ত`)
- `purchases/list-card.blade.php`, `quotations/list-card.blade.php`,
  `resellers/list-card.blade.php`, `expenses/list-card.blade.php`
  (supplier cost type), `supplier-orders/list-card.blade.php`,
  `courier-bookings/list-card.blade.php`, `storefront-complaints/list-card.blade.php`,
  `accounts/ledger-card.blade.php` (ledger type)
- `orders/relation-cards/payment.blade.php` and `status.blade.php` — payment
  type, workflow stage, from/to status and delivery status.

No new translation strings were needed; the keys already existed in
`lang/en.json` and `lang/bn.json`. No CSS/JS asset change, so no rebuild was
required.

## Tests

- New `AdminListCardBanglaTest` — 3 passed (11 assertions): Product status,
  Voucher status/type/transaction and Customer risk level render Bangla on the
  phone card partials.
- Affected pilot tests (Products, Vouchers, Customers, Purchases, Quotations,
  Resellers, Expenses, Supplier Orders, Courier Bookings, Complaints,
  Transaction Ledgers, Bangla admin forms, Translation parity): **36 passed
  (44,548 assertions)**.
- Bangla guards (`AdminLeftoverEnglishBanglaTest`,
  `CustomersAndCourierBanglaTest`): **8 passed (141 assertions)**.

## Screenshots (`screenshots/`)

- **390 dark + Bangla (12):** `dashboard`, `orders`, `products`, `customers`,
  `vouchers`, `purchases`, `supplier-payments`, `storefront-payments`,
  `product-reviews`, `meta-ad-accounts`, `warehouse-stock-report`,
  `documentation-articles` — `dark-bn-390-*.png`.
- **1440 dark + Bangla (5):** `dashboard`, `orders`, `products`, `vouchers`,
  `purchases` — `dark-bn-1440-*.png`.
- **320 dark + Bangla (3):** `orders`, `products`, `vouchers` —
  `dark-bn-320-*.png`.
