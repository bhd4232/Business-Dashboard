# Phone bulk actions on card lists (2026-12-16)

The custom phone-card lists hide the desktop table cells and show one card per
row. That also hid Filament's selection checkbox, so bulk actions on those
pages worked on desktop only. The card lists now keep the selection checkbox
in a leading column beside each card, with the row actions underneath, so bulk
selection works on phones at 320px and 390px.

## What changed

`resources/css/filament/admin/theme.css` — one phone-only (≤767px) rule for
every `.zz-list-page` row that contains a phone-card cell
(`.fi-ta-cell-phone-card` or a custom `*-card-cell`) and a Filament selection
cell:

- The row becomes a two-column grid: a `1.75rem` selection column (0.5rem gap)
  with the card in the second column, and the row-actions cell spanning both
  columns underneath as before.
- The selection cell is shown again (`display: flex !important`) because the
  per-resource phone-card rules hide every `td`; its `20px` checkbox uses the
  theme accent (`--ol-accent`) and keeps Filament's existing 2px focus ring.
- The selected row keeps the existing `fi-selected` highlight across the card;
  the selection indicator (`1 record selected · Select all N · Deselect all`)
  and the toolbar's **Bulk actions** trigger already come from Filament and
  follow the page language (Bangla shows `১টি রেকর্ড নির্বাচিত`, `সব নির্বাচন
  করুন (১৮)`, `সব নির্বাচন বাতিল করুন`).
- Desktop tables (≥768px) are unchanged. No PHP, Blade, translation key or
  migration changed; only the CSS layout rule, a new test and docs.

## Coverage

Crawled every simple admin GET route (182 pages, excluding external IMS-office
investment redirects) at **390px** and **320px**:

- **60 phone-card pages** checked; the **31 pages with bulk selection**
  (Products, Customers, Offers, Resellers, Purchases, Purchase Receipts,
  Suppliers, Supplier Payments, Accounts, Expense Categories, Categories,
  Company FAQs, Quick Replies, Meta Ad Accounts, Storefront Pages, Slides,
  Settings, Payment Methods, Product Carousels, Product Reviews, Customer
  Payments, Reseller Product/Variation Prices and the module roots that load
  the same lists) show the selection checkbox on every card row.
- **0** page-level horizontal overflow, **0** card rows missing a selection
  checkbox, **0** checkbox/card overlaps, **0** controls outside the viewport.
  Card pages without bulk actions stay checkbox-free.
- Checked in **light**, **dark**, **Bangla** and **dark + Bangla** at 390/320,
  plus the unchanged desktop table at 1440.

## Interaction check

On an isolated copy of the database (`/tmp/opencode/qa-phone-bulk-shots.sqlite`,
fresh copy served on port 8003) and a second copy for the delete flow:

- Tapping a card's checkbox selects that row without navigating; the selection
  indicator shows `1 record selected`, `Select all 18`, `Deselect all` and the
  toolbar shows the **Bulk actions** trigger.
- **Select all 18** selects all pages (`18 records selected` only, `Deselect
  all` remains); the bulk menu shows **Move to trash**, opening the bottom
  sheet **Delete selected Products** modal on the phone.
- Typed `DELETE`, picked a reason, added a note and confirmed: 16 products were
  moved to trash with the success toast (`16 products moved to trash`); the 2
  shared-stock-pool sources stayed with the existing explanatory notification.
  0 console errors, 0 page overflow.
- Keyboard: Tab reaches each checkbox and shows the 2px focus ring in light and
  dark.

## Tests

- New `PhoneCardBulkSelectionTest`: **2 passed (19 assertions)** — CSS contract
  for the phone-card selection grid and rendered Products/Customers lists
  include the selection checkbox and bulk-actions toolbar.
- Related pilot, CSS-scope and translation parity run: **39 passed
  (44,570 assertions)** — PhoneCardBulkSelection, Products, Vouchers,
  Customers, Purchases, Quotations, Resellers, Expenses, Supplier Orders,
  Courier Bookings, Complaints, Transaction Ledgers, Bangla admin forms,
  Translation parity and Customers list CSS scope.
- `vite build` passed (assets rebuilt with `NODE_OPTIONS=--max-old-space-size=1536`
  because the sandbox was low on memory).

## Screenshots (`screenshots/`, 26)

- **390 light:** `light-390-products-selected.png`,
  `light-390-products-all-selected.png`,
  `light-390-products-bulk-menu.png`,
  `light-390-products-bulk-confirm.png`,
  `light-390-customers-selected.png`, `light-390-offers-selected.png`,
  `light-390-resellers-selected.png`,
  `light-390-company-faqs-selected.png`,
  `light-390-purchase-receipts-selected.png`,
  `light-390-storefront-slides-selected.png`,
  `light-390-product-carousels-selected.png`,
  `light-390-expense-categories-selected.png`,
  `light-390-storefront-payment-methods-selected.png`,
  `light-390-quick-replies-selected.png`,
  `light-390-meta-ad-accounts-selected.png`
- **320 light:** `light-320-products-selected.png`,
  `light-320-customers-selected.png`
- **390 dark:** `dark-390-products-selected.png`,
  `dark-390-customers-selected.png`, `dark-390-offers-selected.png`
- **320 dark:** `dark-320-products-selected.png`
- **390 Bangla:** `bn-390-products-selected.png`,
  `bn-390-customers-selected.png`, `bn-390-offers-all-selected.png`
- **390 dark + Bangla:** `dark-bn-390-products-selected.png`
- **1440 desktop (unchanged):** `light-1440-products-desktop.png`
