# Courier operations pilot — returns, logs, risk and settlements

Production UI work from the Courier cluster on `feature/erp-pages-pilot`
(2026-11-24). It completes the Courier pages left after the Courier bookings
and providers pilots. No model, workflow, permission, status, money or access
rule changed.

## List pages

All seven pages now use the shared list-page layer (`HasListPageDesign`) with
real-workflow tabs, compact two-line rows, copyable IDs and one card per row
below the tablet breakpoint (1024px). None adds a decorative KPI: Courier
returns, the two log pages and the risk pages are support/log surfaces, so
their live counts sit in the tab badges instead.

- `courier-returns` — All / Requested / Approved / Completed / Rejected, with
  tracking, provider and return reference, reason and resolved time.
- `courier-status-logs` — All / In transit / Delivered / Problem, with the
  from → to status pair, note, changed-by and timestamp.
- `courier-webhook-logs` — All / Pending / Processed / Failed / Ignored, with
  the event, provider, event ID, attempts and error. The stuck-callback warning
  is now a visible warning card above the tabs; Process now stays on pending
  and failed rows.
- `customer-blacklists` — All / Active / Inactive. Create and edit use the open
  card form with the sticky header save; fields, validation and super-admin
  access are unchanged.
- `customer-risk-events` — All / Score reduced / Score raised / No score change,
  plus an event-type filter built from the real stored event types.
- `customer-risk-profiles` — All / Low / Medium / High / Blacklisted, with the
  score and success/return/cancel ratios on the card. The five fact labels fit
  at 390px and 320px instead of being clipped.
- `customer-risk-reviews` — All / Pending / Approved / Rejected. Approve is the
  one primary row action; Reject and its required note stay under `⋯`.

## Custom pages

- **Handover sheet** keeps the same courier/day filter, totals, print route and
  row set. The page now uses a compact filter bar, two live totals, dense rows
  on a computer and one parcel card per row below the tablet breakpoint.
- **Payment / Settlement History** keeps the live Steadfast fetch, 10-minute
  cache, refresh action and payment-details modal. The table now shows the
  confirmed settlement fields (payment ID, total, due/paid bills, status, paid
  date) and a phone card instead of one column per API key; unknown fields stay
  in the details modal.
- **Courier dashboard** uses the Atlas operations desk: one dark pulse band
  for the total and each status, a company-colour COD and margin panel, a
  courier performance table whose rows open that courier's bookings, a compact
  desk rail and interactive recent rows. The full searchable bookings list is
  one click away through the header action. See the dashboard section below.
- **Risk settings** keeps the same 13 values, validation and save action; the
  grid uses the shared compact field labels and one column on phones.
- **Scan parcels** and **Fraud checker** keep their specialised exception
  layouts; only the shared page tokens and buttons apply.

## Verification

## Table refresh — 2026-11-30

After the owner said the tables still read as generic grids, the shared table
layer was rebuilt: main list tables now use a warm ink column rail with a
company-colour edge, airy hairline rows and a warm hover with a brand bar.
Courier tables carry a record icon in a soft tile before the first value, row
actions are compact neutral pills, and status chips are smaller and dotted.
The handover sheet's custom table uses the same rail and hover, and the
Payment History empty state no longer draws a blank column header.

No count, filter, search, copy action, permission, money definition or
destination changed. The app-wide rules and cross-page screenshots are in
`docs/design/table-system/README.md`.

- `php artisan test tests/Feature/CourierIntegrationTest.php` — 36 passed, 170 assertions.
- `php artisan test --filter='CourierLogsPilotTest|BladePagesInfoTipTest|CustomersAndCourierBanglaTest|TranslationParityTest'`
  — 24 passed, 39,639 assertions.
- `php artisan test --filter='CourierIntegrationTest|CourierLogsPilotTest|BladePagesInfoTipTest|TranslationParityTest'`
  — 55 passed, 39,723 assertions.
- `php artisan test tests/Feature/CourierPaymentHistoryPilotTest.php` — 1
  passed (empty state and payment rows).
- `php artisan test --filter=Courier` — 244 passed, 1,549 assertions.
- The unfiltered suite was started and reached the Courier tests with no
  failure, but was stopped after 30+ minutes; the single-process run is
  impractically slow in this container. CI should run it in full.
- `npm run build` passes with `NODE_OPTIONS=--max-old-space-size=4096` on this
  machine (the default Node heap ran out while compiling the theme).

## Screenshots

The visual pass was first captured on 2026-11-24 from the demo dataset and
recaptured on 2026-11-30 after the table and dashboard ledger refreshes, in
`screenshots/`:

- `returns-desktop`, `returns-hover`, `status-logs-desktop`,
  `webhook-logs-desktop`, `blacklists-desktop`, `risk-events-desktop`,
  `risk-profiles-desktop`, `risk-reviews-desktop`, `handover-desktop`,
  `risk-settings-desktop`, `blacklist-create-desktop` — 1440px, English,
  light; `returns-hover` is the second row with the hover wash and brand bar.
- `returns-phone`, `blacklists-phone`, `risk-profiles-phone`, `handover-phone`,
  `risk-settings-phone` — 390px phone, English, light.
- `returns-tablet` — 768px, showing the card layout instead of the clipped
  seven-column table.
- `returns-dark` — 1440px dark mode; `returns-bangla` — 1440px Bangla.
- `dashboard-desktop`, `dashboard-hover`, `dashboard-hover-return`,
  `dashboard-hover-desk`, `dashboard-tablet`, `dashboard-phone`,
  `dashboard-phone-full`, `dashboard-dark`, `dashboard-bangla` and
  `dashboard-modal-return` — the Atlas dashboard captured 2026-11-29 and
  recaptured 2026-11-30 after the ledger rails. The phone viewport keeps the
  app's fixed bottom shell; `dashboard-phone-full` hides that shell so the
  full page (including both recent panels) can be reviewed. The hover
  captures show the performance row, a recent return row and a Desk link;
  the modal capture shows the return details.

The pass found two things, both fixed here: the long `Courier Orders` fact label
was clipped on a 390px risk card, and at 768px the seven-column returns table
was cut off in its scroll container. The card layout now covers tablets too
(below 1024px), and the card fact labels wrap instead of truncating. Printed
dates on these pages use `localFormat()` so Bangla pages show Bangla digits as
well as Bangla month names.

At 320px the cards stay readable; 768px and 1024px were spot-checked. An
in-app-browser capture was not available in this environment, so these are
headless Chromium screenshots from `php artisan serve`.

## Dashboard — Atlas operations desk — 2026-11-29

The 2026-11-26 Bento pass was replaced at the owner's request for a more
modern, professional and visibly interactive direction. Atlas keeps the
panel's own surfaces, type scale and company colour, and changes the
composition rather than the data:

- one dark **operations pulse** band replaces the four KPI cards and the
  separate status strip. The total opens the all-bookings modal; six
  proportional segments show In Progress, Delivered, Partial Delivered,
  Returned, Cancelled and Failed, and each legend label is a button for the
  existing status modal. The instruction sits in the ⓘ, not in a visible grey
  line;
- the **Delivered COD / Margin** panel uses the company colour and the same
  values as before. The amount is the page's one strong brand surface;
- **Delivery performance** is now a real six-column table: courier, bookings,
  success, delivered COD, margin and returns, with the success/return split
  bar. Every row is a button that opens a modal of only that courier's
  bookings — even when the page itself is scoped to another courier. Hover,
  focus and a trailing chevron make the row action visible. Below 1200px the
  per-courier Margin column is hidden (the hero still shows total margin) so
  names stay readable in a narrow content area; the desktop keeps it;
- the **courier wallet** sits under the table: supported providers show their
  balance and refresh action, unsupported ones say so, and an empty state links
  to Providers. It replaces both the old in-performance strip and the separate
  notice;
- the **Desk** rail keeps the five existing destinations and provider-scoped
  counts. It is a vertical list on a wide screen, a three-column strip below
  1200px and a two-column grid below 900px;
- **Recent Returns** and **Recent Consignments** are now flat, divided rows
  with hover/focus, a status chip and a chevron. A return row opens a
  read-only details modal (CourierReturn has no view page); a consignment row
  links to its existing ViewCourierBooking page. Both headings keep their
  View all links;
- the page header keeps the **View all bookings** action and now shows it full
  width on phones instead of hiding it, and the header has the one-line
  subheading "Bookings, delivery performance and settlements at a glance."

No status count, provider scope, balance refresh, permission, money definition
or destination changed. All numbers come from the existing `summary()` and
`performance()` data; no Tier A KPI was added. The screen was checked at
1440px, 1024px and 390px, in light, dark and Bangla, with the Courier sidebar
both collapsed and expanded. Tests cover the courier-scoped performance modal,
the return details modal and the consignment view link.

## Dashboard ledger rails — 2026-11-30

The owner marked the Delivery performance table, the Desk rail and the two
recent-record cards as the last parts of the dashboard that still read as plain
cards. They now carry the same table surface as the admin lists:

- **Delivery performance** uses the ink column rail, tracked 10.5px labels and
  the 2px company-colour edge. Rows are airy hairlines with a warm hover wash
  and a 3px brand bar; no column, count or modal changed. The tablet columns
  were retuned so "Demo Steadfast (sandbox)" stays whole at 1024px.
- **Desk** gets a small Queue / Open rail over its five links; every link has
  the same hairline rhythm and hover bar. Below 1200px the rail is hidden and
  the strip keeps its three- and two-column layouts.
- **Recent returns** and **Recent consignments** get Return / Status and
  Consignment / Status rails, a record icon tile (return arrow / parcel),
  hairline rows, a trailing chevron and the same warm hover and brand bar. The
  existing return-details modal and booking view links are unchanged.
- `Queue` and `Consignment` were added to both language files so the rails
  translate in Bangla. No count, filter, search, permission, money definition,
  destination or Tier A KPI changed.

Screenshots at 1440px, 1024px and 390px, dark and Bangla, were recaptured. The
hover captures cover a performance row, a return row and a Desk link.

## Files

- `app/Filament/Resources/CourierReturns/*`
- `app/Filament/Resources/CourierStatusLogs/*`
- `app/Filament/Resources/CourierWebhookLogs/*`
- `app/Filament/Resources/CustomerBlacklists/*`
- `app/Filament/Resources/CustomerRiskEvents/*`
- `app/Filament/Resources/CustomerRiskProfiles/*`
- `app/Filament/Resources/CustomerRiskReviews/*`
- `app/Filament/Pages/CourierHandoverSheet.php` + its view
- `app/Filament/Pages/CourierPaymentHistory.php`
- `app/Filament/Pages/CourierMerchantDashboard.php` + its view
- `resources/views/filament/courier/*`
- `resources/views/filament/pages/courier-*.blade.php`
- `resources/css/filament/admin/theme.css` (the Courier operations and Atlas
  dashboard sections)
- `lang/en.json`, `lang/bn.json` (Queue, Consignment)
