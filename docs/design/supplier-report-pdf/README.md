# Supplier report — PDF in the dossier language

Production screenshots from `feature/erp-pages-pilot` (2026-12-14). This is the
follow-up to the 2026-12-10 on-screen Dossier pass: the **Download PDF** export
now uses the same language instead of the old landscape report document
(12-column summary, 13-column purchase dates, 17-column products overview and
12-column batch tables).

The PDF is now an A4 portrait dossier. It keeps the forced English locale
(dompdf cannot shape Bengali text), the same route, file name, filters,
permission, audit log and every figure. No query, calculation, money
definition or translation key changed.

## Cover page

- **Top bar** — company logo/name, generated date and "Amounts in BDT".
- **Dark supplier band** — eyebrow with period and product/all-products filter,
  supplier name, purchase-count chip, company/phone/email contact and the net
  profit.
- **Six-fact strip** — Sales (units sold), Total landed cost (purchase + import
  breakdown), Average sale price, Short received, Damaged and Payable to
  supplier.
- **Supplier details card** — company, phone, email and address.
- **How the profit is worked out** — the full supplier statement from Sales to
  Net profit, including every cost line and the Meta ad cost.
- **Products rail** — one row per product with initials tile, SKU and purchase
  count, sold/in-stock meta and net profit. A summary line below the rows
  carries all-product billed, short, damaged, damaged-after, sold and in-stock
  totals.
- **Purchases receipts** — one record per received purchase: date, full
  purchase number, warehouse, net profit, the eight receipt figures (billed,
  short, damaged, sold, landed, sales, gross, net), loss and costs after
  arrival, and the purchase's product lines (billed, sold, landed, net).
- The FIFO/matching note closes the cover.

## Product account pages

One page per product, in the same order as the product rail:

- **Product head** — initials tile, "Product account" eyebrow, product name,
  SKU and purchase count, and the In stock chip.
- **Units flow** — billed and received-good totals, the six-segment bar and
  legend (sold, in stock, short, damaged, damaged after, adjusted out), the
  check line and the damage-source line when present.
- **Sold at these prices / Where the sales came from** — price ladder with
  pieces, total with average and pieces, and the four sales-source rows.
- **Profit on this product** — the full product statement through net profit.
- **Purchases of this product** — one compact batch record per purchase with
  all ten figures in two five-column groups (billed, unit cost, sold, in
  stock, landed / short, damaged, received good, damaged after, adjusted out),
  then the full total strip (billed, short, damaged, received good, sold,
  damaged after, adjusted out, in stock, landed).
- **Stock today** — the same five rows, difference check and explanatory note
  when the difference is not zero.

The wide 11–13-column tables are gone. Every figure the old PDF printed is
still present, reorganized into the dossier's sections.

## Verification

- `tests/Feature/SupplierReportTest.php` — 18 passed, 134 assertions. Updated
  the page-count test for the cover + one account page per product and added
  tests for the dossier sections, absence of the old dense headings and the
  empty-supplier PDF.
- Supplier report, purchasing report pilot, reports, download links,
  translation parity, info-tip guard and dashboard chart language tests — 53
  passed, 40,712 assertions.
- Demo Lumina Supplies PDF rendered with Ghostscript to PNG; checked at cover,
  both product accounts and the single-product filtered export. No missing
  glyphs, clipped values or overflowing columns.
- No CSS/JS asset changed, so `npm run build` was not run.

## Screenshots

- `screenshots/cover.png` — cover page for Lumina Supplies (2 purchases,
  2 products).
- `screenshots/product-account.png` — first product account page.
- `screenshots/product-account-2.png` — second product account page.
- `screenshots/filtered-cover.png` — the same PDF filtered to one product.

## Known limits

- The PDF stays English because dompdf cannot shape Bengali text; the screen
  report follows the admin language.
- Pages have no printed page numbers.
- A purchase record stays whole on one page; a very long supplier history
  flows onto a second cover page, and a product with many batches can spill to
  a continuation page without repeating the product head.
