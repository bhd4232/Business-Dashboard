# Reseller portal batch

The reseller portal has its own approved green IMS-style surfaces
(`portal-ui.css`, 2026-11-06), so this batch keeps that shell and fixes where
reused Filament tables and the page header stopped fitting it. The desk lists
now carry the same ink rail as the admin lists, and every list has a real empty
state.

Numbers, filters, permissions, routes, money definitions and stored values are
unchanged. This is a layout and surface pass only.

## What changed

- **The page header no longer squeezes the title.** At 1024–1279px the pinned
  Dashboard buttons used to run over “Dashboard”; the heading now keeps its
  width and the button group moves to a second row when it does not fit. On a
  360px phone the same rule keeps the two pinned actions, the guide and the page
  menu on their own rows without clipping.
- **Orders is a record list, not a clipped table.** Below 1400px the wide table
  cut off My profit and View at 768px and 1024px. Orders now uses the existing
  order card: one per row on a phone, two-up from 768px, with every figure, the
  stage chip, parcel ID and View action. The full table returns at 1400px.
- **The Orders table fits at 1400px.** Date moved under the order number and the
  phone under the customer name, so the desk table has seven readable columns
  instead of ten. The phone stays available as a hidden toggleable column.
- **Desk lists share the ink rail.** Orders, Earnings, Withdrawals, Vouchers and
  Payout accounts now use small tracked column labels, a hairline header, airy
  rows, a warm hover and a brand-coloured edge. Withdrawals and payout accounts
  gain a method tile (bKash / Nagad / Rocket / bank) in the first desk cell;
  Earnings shows the order date under the order number.
- **Empty states are real cards.** Orders, Earnings, Withdrawals, Vouchers and
  Payout accounts now have a record icon, a heading and a one-line explanation
  instead of a bare X in an empty grid. The empty table header is hidden.
- **Phone stat cards keep money on one line.** At 360px the dashboard overview
  figures no longer break between the currency mark and the amount, and labels
  step down a size.
- **Smaller polish.** Get-started rows end in a chevron, disabled buttons read
  as quiet grey instead of washed-out brand colour, and the 360px header keeps
  its title clear of the menu.

## Pages covered

Reseller portal: Dashboard, Orders, Earnings, Withdrawals, Vouchers, Payout
accounts, Products, Statement, Create order, Fraud checker, My Store and
Profile. The responsive shell and table styles are shared by every page.

## Responsive

- 360px and 390px: one order card per row, two-up stat cards, full-width header
  actions, no sideways page scroll.
- 768px and 1024px: two order cards per row; the historical tables fit with the
  method tile; the phone tab bar stays at the bottom.
- 1280px: two order cards per row, matching the 1400px table threshold.
- 1400px and 1440px: the full desk table with the ink rail and every column.
- Dark mode was checked with a real dark colour preference so Filament's chart,
  badges and inputs load their dark variants. Bangla was checked at 1440px and
  390px; tracked uppercase spacing is removed from Bangla column labels.

## Verification

- `NODE_OPTIONS=--max-old-space-size=4096 npm run build`.
- All reseller feature tests: 599 tests, 4,575 assertions.
- Targeted portal set (pages redesign, dashboard, products, account): 104
  tests, 713 assertions.
- `TranslationParityTest`: 2 tests, 40,254 assertions (the nine new empty-state
  strings have Bangla entries).
- Screenshots in `screenshots/`: 1440px dashboard, orders with hover, earnings,
  withdrawals and both empty states; 1280/1024 order cards; 1024 dashboard;
  768 order cards and withdrawals; 390 dashboard, orders, withdrawals and empty
  states; dark 1440 dashboard/orders/withdrawals; Bangla 1440 orders and 390
  dashboard/orders/withdrawals. The `before-` files show the title overlap, the
  cut tables, the generic desktop grids and the bare voucher empty state.

## Known limits

- Products keeps its bespoke quick-edit list (price stepper, +% chips, bulk
  bar); it is not turned into an ink-rail table. Create order, My Store and
  Profile keep their approved form sheets, with the shared header, buttons and
  inputs.
- The phone bottom tab bar covers the last few lines in a full-page screenshot;
  the page content has bottom padding and scrolls clear of it in use.
- The investor portal and IMS Office are covered by the previous portal batch;
  Trade is still to come.
