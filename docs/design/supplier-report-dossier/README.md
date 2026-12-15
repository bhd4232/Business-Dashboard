# Supplier report — the product dossier workspace

Production screenshots from `feature/erp-pages-pilot` (2026-12-10). The owner
rejected the 2026-12-07 Atlas report surface for this one page — the dense
11- and 13-column tables clipped, the eight-box KPI row repeated the same
weight and the product chapters were a wall of small tables — and picked
**Dossier** from three HTML directions (Ledger / Dossier / Sheet). Direction B
is now in the app.

This pass changes the page and its tables. It does not change a single count,
calculation, filter value, permission, PDF export or destination.

## One product at a time

The report now opens on a supplier band and a six-fact strip, then a record
rail and one workspace:

- **The rail** lists the products with units sold, units in stock and net
  profit, then the received purchases with date, full purchase number, billed
  units, landed cost and net profit. Every rail item is a button with hover,
  keyboard focus and a chevron; the selected item gets the company-colour edge.
- **The workspace** shows the selected product's account. Selecting another
  product swaps the account in place; selecting a purchase opens its receipt.
- **The purchase receipt** shows the purchase number, date, warehouse, the
  eight purchase figures (billed, short, damaged, sold, landed, sales, gross,
  net) and the product lines in that purchase. A product line opens that
  product's account; the round back button returns to the product that was
  open before.
- The old **Purchase dates** and **Products overview** tables are gone. Every
  figure they carried still exists: purchase figures in the receipt, product
  figures in the dossier, totals in the facts strip, the batch total strip and
  the stock check.

## The product account

- **Units flow** — one bar split across sold, in stock, short, damaged, damaged
  after arrival and adjusted out. The legend carries the six values; the check
  line below still proves billed = short + damaged + sold + damaged after +
  adjusted out + in stock.
- **Sold at these prices** — the price ladder with pieces and amount, the
  average line, and where the sales came from (all sales, this supplier, other
  lots, unmatched).
- **Profit on this product** — the same sales, landed cost of units sold, short
  and damaged loss, loss after arrival, gross profit, per-product cost lines,
  Meta ad cost and net profit as the previous page.
- **Purchases of this product** — each batch is a native disclosure: the
  summary carries date, purchase number, billed, unit cost, sold, in stock and
  landed cost; opening it reveals short, damaged, received good, damaged after
  arrival and adjusted out. The total strip below the batches carries every
  total, including received good and landed cost.
- **Stock today** — the same five rows and the same difference check, with the
  info tip when the difference is not zero.

## What moved into disclosures

Two quiet bars above the workspace keep the information that used to occupy
full sections, without adding to the scroll:

- **Supplier details** — company, phone, email and address; the strip already
  shows the payable balance.
- **How the profit is worked out** — the whole supplier statement (sales,
  landed cost of units sold, short/damaged loss, loss after arrival, gross,
  cost lines, ad cost, net) and the matching rule as visible text. It stays
  collapsed until opened.

## What did not change

Counts, date and product filters, company scope, permissions, money
definitions, the PDF route and its file name, the export audit log, purchase
and receipt rules, and every Tier A KPI. No new KPI was invented; the rail
shows the same per-product and per-purchase totals the service already built.
The PDF template stayed the separate report document in this pass; it was
rebuilt in the dossier language on 2026-12-14 (see
`docs/design/supplier-report-pdf/`).

## Phone filters

Below 768px the filter card is a disclosure. With a supplier loaded it starts
as one compact row: the "Report filters" eyebrow, the current choice summary
(supplier, chosen product, period) and a Show/Hide control with a chevron.
Tapping the row expands the same four fields in the two-column phone layout —
supplier and product full width, the two date fields side by side. The summary
updates as filters change, the panel stays open across Livewire updates, and
with no supplier selected (empty report) the fields start open so the first
pick is one tap away. The toggle carries `aria-expanded` / `aria-controls`,
has a keyboard focus ring, and is visual state only: the fields, query
parameters, values, permissions and language files are unchanged. Desktop and
tablet keep the always-open header and four-column/two-column grid.

## Responsive

- Desktop keeps the rail sticky on the left (scrolls internally when it is
  taller than the viewport) and the account on the right.
- At 1024px the rail becomes a two-group strip above the account; at 768px and
  below it stacks, the products become a two-up grid above full-width purchase
  records, and at 480px and below the products fall to one column.
- Below 768px the filter card starts collapsed to its summary row; when opened
  the four filters use two columns: supplier and product full width, the two
  dates side by side. Nothing on the page scrolls sideways.
- The phone view was checked at 390px; the page has no horizontal overflow.

## Screenshots

All files are in `screenshots/`.

- `supplier-report-desktop.png` — 1440px, full page.
- `supplier-report-rail.png` — the product and purchase rail.
- `supplier-report-working.png` — the opened profit statement.
- `supplier-report-batch.png` — an opened batch record.
- `supplier-report-receipt-desktop.png` — a purchase receipt in the workspace.
- `supplier-report-tablet.png` — 1024px.
- `supplier-report-phone.png` — 390px, top of the report with the filter card
  collapsed.
- `supplier-report-phone-filters.png` — 390px, the filter card opened.
- `supplier-report-phone-workspace.png` — 390px, a product account.
- `supplier-report-phone-receipt.png` — 390px, a purchase receipt.
- `supplier-report-phone-full.png` — 390px full page; the fixed app dock is
  hidden for documentation only.
- `supplier-report-phone-filters-dark.png` — 390px dark, filters opened.
- `supplier-report-phone-bangla.png` — 390px Bangla, filter card collapsed.
- `supplier-report-phone-filters-bangla.png` — 390px Bangla, filters opened.
- `supplier-report-dark.png` — 1440px dark.
- `supplier-report-bangla.png` — 1024px Bangla.

The Lumina Supplies sample (2 purchases, 2 products, ৳39,734.17 net) is the
same data as the previous pilot shots, so the before/after figures can be
compared directly.

## Verification

- `php artisan test tests/Feature/PurchasingReportsPilotTest.php
  tests/Feature/SupplierReportTest.php` — 27 passed, 205 assertions. The page
  tests cover the dossier markup, the purchase receipt round-trip, the product
  rail, switching the product account and the phone filter disclosure (summary,
  initial state and toggle markup).
- Related suite (supplier report, purchasing report pilot, reports, download
  links, translation parity, info-tip guard/test, dashboard chart language) —
  62 passed, 40,748 assertions. `php artisan test --filter=InfoTip` — 108
  passed, 1 failure in `BladePagesInfoTipTest` for the SMS dashboard tooltip
  text (not touched by this change).
- Playwright at 390px: filter card collapsed on load, opens on tap, stays open
  across a product-filter Livewire update, summary follows the selection,
  closes again, empty report starts open; dark and Bangla checked; no
  horizontal overflow. Desktop 1440 and tablet 768 keep the open grid with the
  toggle hidden.
- `npm run build` with `NODE_OPTIONS=--max-old-space-size=4096`.
- Screenshots at 1440, 1024 and 390px in light, dark and Bangla.

## Known limits

- The selected product and receipt live in Livewire state, not in the URL; a
  reload starts from the first product. The report's own **Product** filter
  still narrows the whole report and is the deep-linkable control.
- The rail lists every product and purchase. A supplier with dozens of
  products makes the phone rail long; a later pass can cap or search it.
- The phone filter disclosure state is not stored in the URL; a reload starts
  collapsed with a supplier loaded and open with none.
- The receipt is report-local; it does not link to the purchase view page.
- The PDF was rebuilt as a dossier on 2026-12-14 — see
  `docs/design/supplier-report-pdf/`.
