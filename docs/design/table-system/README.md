# Table system refresh — 2026-11-30

The owner's feedback was that the admin tables still read as generic grids.
This pass gives every table the same warm surface and gives the main list pages
the ink column rail, without changing a count, a filter, a permission or a
destination.

## What changed

- **Main list tables.** The shared list-page layer now draws the header as a
  warm ink rail (deep charcoal, 10.5px tracked uppercase labels) with a 2px
  company-colour edge. Rows stay light and airy, use a hairline between records
  and a warm hover wash with a 3px brand bar at the left edge. The first column
  is the record anchor, not just another text cell.
- **Courier identity tiles.** Courier tables put their record icon in a soft
  square before the first value: parcel for returns and status logs, phone for
  blacklists, person for risk events/profiles, order/clipboard for risk
  reviews, bolt for webhook logs. The tile is decorative; the value and its
  copy/search behaviour are unchanged.
- **Row actions.** Solid amber buttons on every row were the strongest
  "admin template" signal. Row buttons are now compact neutral pills; a
  primary action is a soft company-tinted pill that fills on hover. Orders
  keeps its approved `.zz-ol-act` treatment.
- **Status chips.** Smaller tinted pills, one dot of the same current colour and
  tabular labels; count badges keep their plain tinted chip.
- **Base tables.** Relation managers, view-page tables and pages that have not
  joined the list-page layer yet get a warm rounded card, a quiet cream column
  rail, compact uppercase labels, hairline rows, the same hover and the same
  softened actions. On those tables the search sits on the left of the header
  toolbar instead of the far right.
- **Handover sheet.** The custom screen table now uses the same ink rail,
  brand edge, hairline rows and warm hover as the Filament lists.
- **Payment History empty state.** With no records the table no longer renders
  a blank column header; the empty state owns the card.
- **Courier dashboard.** The owner marked the Delivery performance table, the
  Desk rail and both recent-record cards. They now use the same ink rail,
  hairline rows, warm hover and brand bar: Delivery performance gets the full
  column rail; Desk gets Queue / Open; Recent returns and Recent consignments
  get Return / Status and Consignment / Status plus a record icon tile and a
  trailing chevron. See `docs/design/courier-ops-pilot/README.md`.

## Files

- `resources/css/filament/admin/theme.css` — the new "Shared table surface"
  block, the table block inside `.zz-list-page`, identity tiles and the
  handover sheet table.
- `app/Filament/Resources/CourierReturns/CourierReturnResource.php`
- `app/Filament/Resources/CourierStatusLogs/CourierStatusLogResource.php`
- `app/Filament/Resources/CourierWebhookLogs/CourierWebhookLogResource.php`
- `app/Filament/Resources/CustomerBlacklists/CustomerBlacklistResource.php`
- `app/Filament/Resources/CustomerRiskEvents/CustomerRiskEventResource.php`
- `app/Filament/Resources/CustomerRiskProfiles/CustomerRiskProfileResource.php`
- `app/Filament/Resources/CustomerRiskReviews/CustomerRiskReviewResource.php`
- `app/Filament/Pages/CourierPaymentHistory.php` — no columns when there is
  nothing to show.
- `resources/views/filament/pages/courier-handover-sheet.blade.php` is
  unchanged; its existing table picks up the new rules.
- `resources/views/filament/pages/courier-merchant-dashboard.blade.php` — the
  dashboard rails and recent-record tiles.
- `lang/en.json`, `lang/bn.json` — Queue and Consignment.

## Screenshots

- `screenshots/returns-desktop.png` — Courier returns, 1440px, English, light.
- `screenshots/handover-desktop.png` — handover sheet with four parcels.
- `screenshots/purchases-desktop.png` — Purchasing list.
- `screenshots/products-desktop.png` — Products list.
- `screenshots/users-desktop.png` — Settings/Users, showing the quieter base
  table (this page has not joined the list-page layer yet).

The Courier page screenshots (desktop, hover, dark, Bangla, tablet and phone)
live in `docs/design/courier-ops-pilot/screenshots/`; the list was recaptured
on 2026-11-30, including the dashboard's performance, Desk and recent-record
rails.

## Verification

- `php artisan test --filter=Courier` — 244 passed, 1,549 assertions.
- `php artisan test tests/Feature/CourierPaymentHistoryPilotTest.php` — 1
  passed.
- `php artisan test --filter='CourierIntegrationTest|CourierLogsPilotTest|BladePagesInfoTipTest|TranslationParityTest'`
  — 55 passed, 39,723 assertions.
- `php artisan test tests/Unit/TranslationParityTest.php` — 2 passed, 39,462
  assertions (after adding Queue and Consignment to both files).
- `npm run build` with `NODE_OPTIONS=--max-old-space-size=4096`.
- Browser pass at 1440px, 1024px, 768px and 390px, light, dark and Bangla:
  row hover, the Courier identity tiles, the handover sheet with parcels, the
  payment empty state, and the base tables on Users, Products and Purchases.

## Limits

- The ink rail is used by the shared list-page layer and by the Courier
  dashboard's marked lists. The remaining admin pages get the quieter base
  card until their batch is piloted; this keeps embedded relation managers and
  view-page tables calm.
- Phone card layouts are unchanged; the table itself is hidden below 1024px on
  the Courier pages.
- At 1024px the returns Reason column wraps to three lines rather than dropping
  information. The card layout covers widths below 1024px.
- Row navigation was not added. Actions stay explicit buttons, so a row never
  looks clickable unless it is.
