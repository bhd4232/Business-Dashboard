# Dashboard density pass

Owner feedback, 2026-12-11: the dashboard's section cards were still too tall,
the gaps between them too wide, and on a phone the alert lists ("Low Stock
Notifications" and the other Needs-attention cards) still opened as full
tables — the rows were read by scrolling sideways inside the card.

This pass changes only the surface. Every figure, definition, permission,
drilldown, search, sort, pagination and row action is the same as the
2026-12-10 dashboard.

## What changed

### The page rhythm

- The page's own gap drops from 32px to ~11px; the grid gap from 24px to
  12px on desktop and ~6px on a phone.
- Card radius settles at 13.6px (0.85rem); the table card's floating shadow
  is gone.
- Section headers, table headers, search fields, pagination and card bodies
  use one smaller padding scale (roughly 0.7rem–0.9rem instead of
  1rem–1.5rem).
- The group notes under Money today, The last six months, Top performers,
  Customer health, Needs attention and Operations are hidden on phones; the
  group title stays. The card description that repeats the same sentence is
  also hidden on phones, except live alert lines such as "12 products are at
  or below their reorder levels."

### The cards

- Business Overview uses six columns on screens 1280px and wider, so its 12
  stats take two rows instead of three. Five columns stay at 1024px and two
  on phones.
- The stat cards inside the dashboard are 55px tall on a phone (was 66px)
  and 59px on desktop (was 76px).
- The six-month chart canvas is 17rem instead of 20rem, and its card padding
  is tighter.
- Top Business Performers keeps its three-column card at 1440px and becomes
  two columns at tablet width instead of one tall column. Its row padding,
  rank tile, icon tile and type sizes are smaller, and the card's own heading
  is hidden on phones because the Top performers group heading already says
  it.
- The three Needs-attention cards lose 60–150px each: Low Stock Notifications
  is 427px tall at 1440px (was 579px), Customer Due Notifications 299px, and
  Customer Risk Alerts 239px.

### The lists on phones and tablets

Below 1280px (the expanded sidebar leaves about 830px of content at 1024px)
the three alert tables become record rows instead of a sideways-scrolling
grid:

- The table head is hidden. Each row is a compact record:
  - the name on the first line (up to two lines, then ellipsis),
  - one alert figure at the top right — Stock for a product, the due amount
    for a customer, the risk level for a risk profile,
  - the row actions as quiet icon buttons beside that figure; the readable
    labels stay in the DOM for screen readers,
  - a small meta strip underneath with the remaining values and short
    uppercase labels (SKU, Category, Stock, Reorder; Phone, Type; Phone,
    Score, Return, Cancel, Checked).
- Empty placeholders (for example a product with no category) are skipped
  on these narrow rows instead of printing a dash.
- Search, sorting, pagination and both row actions still work. The labels are
  translated, so the Bangla meta strip reads SKU / ধরন / স্টক / আবার অর্ডার
  করুন and so on.
- No horizontal scroll at 390px or 1024px.

### Numbers that stayed the same

- The 12 Business Overview figures and their drilldown modals.
- The Customer Success & Risk, Courier Health and Backup health figures.
- The Low Stock, Customer Due and Risk Alert queries, counts and pagination.
- All routes, permissions and row actions.

## Height comparison

Full-page screenshots at device scale 2:

| View | Before | After | Change |
| --- | --- | --- | --- |
| 1440px desktop | 7272px | 6148px | −15% |
| 390px phone | 9640px | 7332px | −24% |

The phone table rows are 55px each instead of roughly 53px of a clipped
five-column grid; the important gain is that the row is 356px wide and no
longer hides columns to the right.

## Screenshots

All files are in `screenshots/`.

- `before-desktop.png` — the 2026-12-10 dashboard at 1440px.
- `before-phone.png` — the 2026-12-10 dashboard at 390px.
- `dashboard.png` — 1440px, the density pass.
- `dashboard-tablet.png` — 1024px, with the record rows and the two-column
  performers grid.
- `dashboard-phone.png` — 390px, with the record rows and compact cards.
- `dashboard-dark.png` — 1440px dark.
- `dashboard-phone-dark.png` — 390px dark.
- `dashboard-bangla.png` — 1024px Bangla.
- `dashboard-phone-bangla.png` — 390px Bangla.

## Verification

- `php artisan test tests/Feature/BusinessOverviewLayoutTest.php` — 4 passed,
  76 assertions. The test now expects the 6-column `xl` layout and checks the
  phone data labels and the 1279.98px record-row block in the theme CSS.
- Dashboard-adjacent tests: Business Overview layout, dashboard colour,
  drilldown, summary cards, customer due, low stock, customer risk,
  translation parity — 40 passed, 40,150 assertions.
- `npm run build` with `NODE_OPTIONS=--max-old-space-size=4096`.
- Playwright at 1440, 1024 and 390px in light, dark and Bangla. Search and
  sorting still re-render the compact rows; `overflowX` is 0 at all three
  widths.

## Known limits

- The compact rows start below 1280px, not only on phones, because the risk
  table would otherwise clip beside the expanded sidebar at 1024px.
- The table search field stays a full-width input on phones; it was not
  collapsed into an icon.
- The category column disappears on compact rows when its value is a
  placeholder; a real category still prints in the meta strip.
- The performer cards keep their equal-height three-column row at 1440px, so
  a short list (Top Suppliers) has breathing room under its rows.
