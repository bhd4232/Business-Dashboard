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
- **Courier dashboard** uses the Bento layout in the panel's own visual
  language: four KPIs, Delivery Performance beside Manage, a compact booking
  status strip, and Recent Returns/Recent Consignments cards. The full
  searchable bookings list is one click away through the header action. See
  the dashboard section below.
- **Risk settings** keeps the same 13 values, validation and save action; the
  grid uses the shared compact field labels and one column on phones.
- **Scan parcels** and **Fraud checker** keep their specialised exception
  layouts; only the shared page tokens and buttons apply.

## Verification

- `php artisan test --filter='CourierLogsPilotTest|CourierPaymentHistoryPilotTest|CourierIntegrationTest|CourierHandoverSheetTest'`
  — 47 passed, 255 assertions.
- `php artisan test --filter='InfoTip|TranslationParity'` — 111 passed.
- `php artisan test --filter=Courier` — 241 passed, 1,535 assertions.
- The unfiltered suite was started and reached the Courier tests with no
  failure, but was stopped after 30+ minutes; the single-process run is
  impractically slow in this container. CI should run it in full.
- `npm run build` passes with `NODE_OPTIONS=--max-old-space-size=4096` on this
  machine (the default Node heap ran out while compiling the theme).

## Screenshots

The visual pass was captured on 2026-11-24 from the demo dataset, in
`screenshots/`:

- `returns-desktop`, `status-logs-desktop`, `webhook-logs-desktop`,
  `blacklists-desktop`, `risk-events-desktop`, `risk-profiles-desktop`,
  `risk-reviews-desktop`, `handover-desktop`, `dashboard-desktop`,
  `risk-settings-desktop`, `blacklist-create-desktop` — 1440px, English, light.
- `returns-phone`, `blacklists-phone`, `risk-profiles-phone`, `handover-phone`,
  `dashboard-phone`, `risk-settings-phone` — 390px phone, English, light.
- `returns-tablet` — 768px, showing the card layout instead of the clipped
  seven-column table. `dashboard-tablet` — 1024px, the performance/manage
  row and the 4-column status strip with the Courier sidebar open.
- `returns-dark` — 1440px dark mode; `returns-bangla` — 1440px Bangla.
- `dashboard-dark` and `dashboard-bangla` — the redesigned dashboard at
  1440px.

The pass found two things, both fixed here: the long `Courier Orders` fact label
was clipped on a 390px risk card, and at 768px the seven-column returns table
was cut off in its scroll container. The card layout now covers tablets too
(below 1024px), and the card fact labels wrap instead of truncating. Printed
dates on these pages use `localFormat()` so Bangla pages show Bangla digits as
well as Bangla month names.

At 320px the cards stay readable; 768px and 1024px were spot-checked. An
in-app-browser capture was not available in this environment, so these are
headless Chromium screenshots from `php artisan serve`.

## Dashboard — Bento layout in the panel style — 2026-11-26

The first dashboard pass was rejected by the owner as too ordinary. The approved
direction is the Bento layout from the three design previews, rebuilt in the
panel's own visual language (the same surfaces, 1px lines, section headings,
muted uppercase labels and company colour as the rest of the ERP) rather than
the warm mock skin:

- four KPI cards at the top (In Progress, Delivered, Returned, Delivered COD);
  the three count cards open the existing status modal, and the COD card uses
  the company's soft primary tint;
- Delivery Performance sits beside Manage on a wide screen. Performance uses a
  success-rate ring, a split success/return bar and COD/margin per provider;
  Manage is five flat rows (Bookings, Status Logs, Returns, Webhook Logs,
  Payments) with the same provider-scoped counts and destinations;
- a configured balance is a compact strip inside the performance card; when no
  provider exposes a balance check, the page keeps the one-line notice with a
  Providers link instead of an empty card;
- the seven statuses are compact tinted pills in one responsive strip (7
  columns on a wide desktop, 4 on a tablet, 2 on a phone, with All Bookings
  spanning the first phone row);
- Recent Returns and Recent Consignments are two recent-activity cards, each
  showing the latest four rows. The full searchable consignments table is one
  click away through the page header's **View all bookings** action and the
  section's **View all** link;
- the page header gains one primary **View all bookings** action; it is hidden
  below 640px so the phone header stays quiet.

The screen was checked at 1440px, 1024px, 768px and 390px, in light, dark and
Bangla. The four KPI and seven status counts, the provider filter, the status
modal, the balance refresh, the full bookings destination and both recent
queries are unchanged. The old dashboard-table search/pagination is no longer
inline; it is the existing Bookings list opened from the header action.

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
- `resources/css/filament/admin/theme.css` (the Courier operations section)
