# Site + Shipping batch — the list language reaches checkout and logistics

Production screenshots from `feature/erp-pages-pilot` (2026-12-10). This batch
brings the six small Site and Shipping pages onto the same list language as the
Courier operations pages: a status tab strip with counts, the ink column rail,
two-line identity rows and one card per record on phones.

This pass changes the surfaces only. Counts, filters, permissions, money
definitions, destinations, the verify/reject rules and every Tier A KPI are
unchanged. No new KPI was added, and the log-style Checkout Attempts page has
none by design.

## Site

### Incomplete checkouts

- The four statuses are now tabs with counts: All, Cart active, Checkout
  started, Reminder sent, Converted. The old status dropdown moved into them.
- Each row is a customer identity tile (name, phone, last activity), a status
  chip, the cart (item count and subtotal), reminders, the recovered order and
  the recovered date, with one View action.
- The 30-day recovery strip stays, but on phones it is a two-up grid instead
  of four full-width cards.
- The record page is a cart sheet: a hero with the customer's initials, status,
  cart value and last activity; the cart lines and contact facts on the left;
  the recovery lifecycle as a timeline on the right. A "View order" button
  appears only when the cart has a recovered order.

### Checkout attempts

- Outcome tabs with counts: All, Allowed, Observed, Blocked, Pending payment,
  Accepted.
- The phone mask is the identity, with the attempt time and masked IP on the
  second line. The cart total and payment method sit together, then the policy
  signals, required advance and order. Email, courier success, advance reasons
  and policy mode stay available from the column manager.
- Policy signal keys read as words now ("Invalid Phone", "Email Blacklisted")
  in both the table and the phone card. They are translated.

### Storefront payments

- Status tabs with counts: All, Pending, Completed, Failed.
- The payment identity is the invoice ID (or "Payment #id" for a legacy row
  with no invoice or order), with the order number and time on the second
  line. Purpose, amount, gateway with the sender/method, status and the
  existing actions follow.
- Verify and Reject are now quiet row buttons instead of bare text links. The
  existing rules decide when they appear; nothing about verification changed.

### Meta events

The old page still redirects to the consolidated event log. Its table (used on
the Integrations Meta tab and in Settings → Logs) gets the same identity cell,
status chips and compact two-line rows. The event ID remains visible because
the Integrations test depends on it. The full Integrations and Logs surfaces
belong to the Settings/System batch.

## Shipping

- **Containers** gets status tabs (All, Planned, On the way, Arrived,
  Cancelled), a container identity tile (number, line, shipment count), the
  origin → destination route, a status chip and the ETA with the actual arrival
  underneath. The create/edit form is grouped into Container, Route, Schedule
  and Notes cards.
- **Shipments** gets status tabs (All, Planned, On the way, Received,
  Cancelled), a tracking identity tile (tracking number, carrier, sea/air/road/
  rail), the purchase and container, a status chip and the ETA with the
  received date. The form is grouped into Shipment, Links, Schedule and Notes.
- **The purchase page's "Shipment & Container Tracking" table** now uses the
  same tracking identity tile, status chips and Bangla-local dates. This is
  where shipments are normally created, because both resources stay out of the
  sidebar by design.

## Responsive

- Above 1280px the six pages show their columns. Between 1024px and 1279px the
  expanded sidebar leaves too little width for these tables, so the record
  cards take over instead of clipping the last columns.
- Below 768px the search, tabs and cards take the phone list layout. Actions
  become full-width-ish pills in the card footer.
- No page scrolls sideways at 390px; every page and the cart sheet were checked
  at 390px, 1024px and 1440px.

## Screenshots

All files are in `screenshots/`.

- `incomplete-checkouts-desktop.png` — 1440px, tabs, recovery strip, rail.
- `incomplete-checkout-detail.png` — the cart sheet.
- `incomplete-checkouts-phone.png` — 390px, 2×2 recovery cards and record cards.
- `checkout-attempts-desktop.png` — outcome tabs and masked identities.
- `checkout-attempts-phone.png` — the same records as cards.
- `storefront-payments-desktop.png` — status tabs, invoice identity, actions.
- `storefront-payments-phone.png` — pending payment with Verify/Reject.
- `containers-desktop.png` — container rows and the route.
- `containers-tablet.png` — 1024px card fallback.
- `shipments-desktop.png` — purchase and container on each shipment.
- `shipments-phone.png` — phone cards.
- `incomplete-checkout-detail-phone.png` — the cart sheet at 390px.
- `incomplete-checkouts-dark.png` — 1440px dark.
- `incomplete-checkout-detail-dark.png` — the cart sheet in dark.
- `incomplete-checkouts-bangla.png` — 1024px Bangla.
- `storefront-payments-bangla.png` — 1024px Bangla.
- `containers-bangla.png` — 1024px Bangla.

The demo data is the local sample company: two purchases, four containers and
four shipments, four checkout attempts, four payments and four carts (two
seeded, two added for the pass). It is the same database the previous pilots
used, so the before/after figures are comparable.

## Verification

- `php artisan test tests/Feature/SiteShippingPilotTest.php` — 4 passed, 37
  assertions. The test covers the list layer class, the record cards, the cart
  sheet, the translated signal labels and the container/shipment lists.
- The affected existing files: `StorefrontIncompleteCheckoutRecoveryTest`,
  `StorefrontCheckoutPolicyTest`, `StorefrontManualPaymentTest`,
  `ShipmentTest`, `PurchaseViewPageTest`, `IntegrationsPageTest`,
  `AdminNavigationClustersTest`, `TranslationParityTest`.
- `npm run build` with `NODE_OPTIONS=--max-old-space-size=4096`.
- Playwright at 1440px, 1024px and 390px, light, dark and Bangla; no horizontal
  overflow on any of the six pages.

## Known limits

- Containers and Shipments stay out of the sidebar. They are reached from the
  purchase tracking table or their direct URLs; adding a sidebar entry would
  change navigation and was not part of this pass.
- A legacy payment with no invoice and no order shows as "Payment #id".
- The Meta Events list route still redirects to Integrations; the Integrations
  and Logs pages themselves are in the Settings/System batch.
- The phone cards repeat only the fields that fit. Email, courier success,
  advance reasons, policy mode and the transaction ID remain available in the
  desktop column manager.
