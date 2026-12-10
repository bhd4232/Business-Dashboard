# Purchasing + Reports pilot — supplier lists, supplier report and product account

> **Superseded 2026-12-07.** The owner rejected this warm surface and picked
> Atlas Operations. These four pages now use the dark pulse band and ink-rail
> report cards in `docs/design/purchasing-atlas-pilot/`. This folder stays as
> the record of the 2026-12-06 pass. The supplier report was redesigned again
> on 2026-12-10 as a product dossier; see
> `docs/design/supplier-report-dossier/`.

Production screenshots from `feature/erp-pages-pilot` (2026-12-06) after the
Courier batch and the shared table system. This batch covers the four remaining
Purchasing and Reports surfaces:

- **Supplier imports** — `/purchasing/supplier-imports`
- **Account entries** — `/purchasing/supplier-account-adjustments`
- **Supplier report** — `/reports/supplier-report`
- **Supplier product account** — `/reports/supplier-product-account`

## Screenshots

- `screenshots/supplier-imports-desktop.png` / `-tablet.png` / `-phone.png` /
  `-phone-full.png` / `-dark.png` / `-bangla.png`
- `screenshots/account-entries-desktop.png` / `-tablet.png` / `-phone.png` /
  `-phone-full.png` / `-dark.png` / `-bangla.png`
- `screenshots/supplier-report-desktop.png` / `-tablet.png` / `-phone.png` /
  `-phone-full.png` / `-dark.png` / `-bangla.png`
- `screenshots/supplier-account-desktop.png` / `-tablet.png` / `-phone.png` /
  `-phone-full.png` / `-dark.png` / `-bangla.png`

Desktop is 1440px, tablet 1024px, phone 390px; dark and Bangla are captured at
1024px. `-phone-full` hides the fixed dock for documentation only.

## What changed

### Supplier imports and Account entries

Both lists join the shared `.zz-list-page` ledger: the ink column rail with
tracked labels, the company-colour edge, hairline rows and the warm hover with
a 3px brand bar. The first column carries the record icon tile.

- **Supplier imports** — Product first with its record icon, then site, item
  count, a dotted status chip and the captured timestamp. **Review & import** is
  the one visible row action; **Discard** moved under the `⋯` menu. On a phone
  each capture is a card with the product title (two lines at most), source,
  captured time, item count and status.
- **Account entries** — Supplier first with the entry date as the second line,
  then the type chip, amount and note. **Edit** is the row action and **Delete**
  sits under `⋯`. **New Account Entry** moved from the table toolbar to the page
  header, next to **Trash**. The Trash page uses the same ledger surface with
  **Restore** as the action and permanent delete under `⋯`.
- Phone cards keep the amount, type, note and reference; a trashed entry says so
  in a red-tinted chip.

### Supplier report

- The old **Choose a supplier** card is now a compact filter bar: a tracked
  **Report Filters** label, one line of help, four fields and the existing
  **Download PDF** action on the right. The fields keep their Livewire bindings.
- The eight summary values are quiet stat tiles (2-up phone, 4-up desktop) with
  their existing labels, values and hints.
- Supplier facts, the profit working, purchase dates, products overview and each
  product's page use one warm card surface with an uppercase tracked heading.
  Report tables use the quiet warm header, hairline rows and the warm row hover;
  totals and success/danger checks keep their existing emphasis.
- No value, column, ordering, calculation, export or link changed. The PDF
  action still appears only when the user may export reports.

### Supplier product account

- The back link sits in a small toolbar above the report.
- The twelve account figures became compact fact tiles (2-up phone, 4-up from
  640px).
- The seven numbered sections (goods received, sales by price, stock and damage,
  outside the godown, taken by the supplier, advance) use the same warm report
  card and table rhythm as the supplier report. The stock check still turns
  green at zero and red otherwise.

## What did not change

Counts, filters, search, permissions, company scope, money definitions, purchase
and receipt rules, report calculations, the PDF export, trash rules and every
destination. No Tier A KPI was added; the report tiles only re-present figures
the page already showed.

## Verification

- `php artisan test tests/Feature/PurchasingReportsPilotTest.php` — 5 passed,
  29 assertions.
- Affected suite: `PurchasingReportsPilotTest`, `SupplierReportTest`,
  `SupplierImportTest`, `SupplierAccountStatementTest`,
  `SupplierRecordsTrashTest`, `ReportDownloadLinksTest`,
  `MultiCompanyIsolationTest`, `BladePagesInfoTipTest` and
  `TranslationParityTest` — 88 passed, 40,229 assertions.
- `npm run build` with `NODE_OPTIONS=--max-old-space-size=4096`.
- Browser checks at 1440, 1024 and 390 in light, dark and Bangla; the phone
  pages have no horizontal page overflow.

## Known limits

- Below 1280px the Supplier imports Site / Captured columns and the Account
  entries Note column are hidden so the ledger stays readable; the phone cards
  keep the source, captured time and note.
- The two dense report tables (purchase dates, products overview) keep every
  column and scroll horizontally inside their cards on narrow screens, as the
  Reports pilot does. On 1024px and below the rightmost columns are reached by
  scrolling that card, not by clipping the page.
- The supplier report keeps its existing native date inputs and has no extra
  clear-filters button.
- The dashboard's fixed phone dock is part of the app shell; `-phone-full`
  screenshots hide it only for documentation.
