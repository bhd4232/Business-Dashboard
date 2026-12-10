# Purchasing + Reports in Atlas Operations

Production screenshots from `feature/erp-pages-pilot` (2026-12-07). The owner
rejected the 2026-12-06 warm report surface for these four pages and picked
**Atlas Operations**, the language of the approved Courier dashboard. This pass
replaces that surface; it does not replace the ledger behaviour, the
create/trash rules or any report calculation.

> **Supplier report only, superseded 2026-12-10.** The owner rejected the
> Atlas tables on `/reports/supplier-report` and picked the Dossier workspace.
> The supplier report now lives in `docs/design/supplier-report-dossier/`; the
> other three pages in this folder keep the Atlas surface below.

Covered surfaces:

- **Supplier imports** — `/purchasing/supplier-imports`
- **Account entries** — `/purchasing/supplier-account-adjustments`
- **Supplier report** — `/reports/supplier-report`
- **Supplier product account** — `/reports/supplier-product-account`

## The pulse band is the filter

The dark band is not a static KPI card. Every legend item is a button:

- **Supplier imports** — All captures / Waiting / Imported / Discarded.
  Picking one moves the big figure, its caption and the pipe emphasis to that
  status, marks the legend item, and filters the table to it. The URL carries
  `?status=pending`, `?status=imported` or `?status=discarded`; the figure
  itself clears back to all captures.
- **Account entries** — All entries / Cash we paid / Shipping we paid / Ad cost
  we paid. The same behaviour, keyed by `?type=cash`, `?type=shipping` or
  `?type=ad_cost`. The latest-entry panel follows the picked type and the
  supplier filter in the toolbar.

The company-colour panel keeps its own job: on Supplier imports it is the
review queue (waiting count, latest capture, a Review shortcut); on Account
entries it shows the latest entry and opens the new-entry form. Counts are
company-scoped and derived from the listed records, not new KPI definitions.

The status/type selector used to be a SelectFilter in the table toolbar. The
pulse band is now that control, so the duplicate dropdown was removed. The
filter itself (same status/type values, same query) is unchanged. Account
entries keeps its Supplier filter.

## Lists

Both pages join the shared `.zz-list-page` ledger: ink column rail with tracked
labels and the company-colour edge, hairline rows, a warm hover with the 3px
brand bar, a record-icon tile before the identity, two-line identity, dotted
status chips and soft row actions.

- **Supplier imports** — Product plus site and item count, item count, status,
  compact captured time. **Review & import** is the row action and **Discard**
  sits under `⋯`; imported and discarded captures show no action. Phones get
  the existing capture cards.
- **Account entries** — Supplier plus entry date, type chip (amber cash, green
  shipping, red ad cost), amount and note. **Edit** is the row action and
  **Delete** sits under `⋯`. New Account Entry stays in the page header.
- The phone cards keep the amount, type, note and reference; a trashed entry
  still says so in a red-tinted chip.

## Reports

- **Supplier report** — a dark identity band carries the supplier, the chosen
  filter range, the purchase count, net profit and the existing **Download
  PDF** action. The eight summary values become one quiet stat strip (2-up
  phone, 4-up desktop). Supplier facts, the profit working, purchase dates,
  products overview and each product's section all use the same ink-rail
  heading inside a warm card; tables keep their warm header, hairline rows and
  hover.
- **Supplier product account** — the back toolbar stays. The twelve account
  figures become one hairline fact strip (2-up phone, 4-up desktop), and the
  seven numbered sections use the same ink rail and table rhythm.
- No value, column, ordering, calculation, export or link changed.

## Screenshots

All files are in `screenshots/`.

- `supplier-imports-desktop.png`, `-waiting-desktop.png`, `-tablet.png`,
  `-phone.png`, `-phone-full.png`, `-dark.png`, `-bangla.png`
- `account-entries-desktop.png`, `-shipping-desktop.png`, `-tablet.png`,
  `-phone.png`, `-phone-full.png`, `-dark.png`, `-bangla.png`
- `supplier-report-desktop.png`, `-tablet.png`, `-phone.png`,
  `-phone-full.png`, `-dark.png`, `-bangla.png`
- `supplier-account-desktop.png`, `-tablet.png`, `-phone.png`,
  `-phone-full.png`, `-dark.png`, `-bangla.png`

Desktop is 1440px, tablet 1024px, phone 390px. Dark is captured at 1440px (the
two reports capture the visible top); Bangla at 1024px. `-phone-full` hides the
app's fixed bottom dock for documentation only. The two state shots
(`-waiting-desktop`, `-shipping-desktop`) show the legend moving the big figure
and filtering the list.

## What did not change

Counts, search, permissions, company scope, money definitions, purchase and
receipt rules, report calculations, the PDF export, trash rules and every
destination. No Tier A KPI was added; the pulse band counts the same list
records the table already showed.

## Verification

- `php artisan test tests/Feature/PurchasingReportsPilotTest.php` — 7 passed,
  48 assertions.
- Affected suite: `PurchasingReportsPilotTest`, `SupplierReportTest`,
  `SupplierImportTest`, `SupplierAccountStatementTest`,
  `SupplierRecordsTrashTest`, `ReportDownloadLinksTest`,
  `MultiCompanyIsolationTest`, `BladePagesInfoTipTest` and
  `TranslationParityTest` — 90 passed, 40,356 assertions.
- `npm run build` with `NODE_OPTIONS=--max-old-space-size=4096`.
- Browser checks at 1440, 1024 and 390 in light, dark and Bangla; the phone
  pages have no horizontal page overflow. Playwright confirmed the legend
  clicks change the big figure, the active state and the rows (Waiting 2,
  Imported 1, Discarded 1, All 4; Shipping 1 of 3 entries).

## Known limits

- The report tables keep all columns and scroll horizontally inside their card
  below 1024px, as the Reports pilot does. The page itself never overflows.
- The supplier report keeps its native date inputs and has no extra
  clear-filters button.
- The Supplier imports table has no selects besides the pulse-band status
  selector; search and the column manager stay in the toolbar.
- The app's fixed phone dock is part of the shell; `-phone-full` hides it only
  for documentation.
