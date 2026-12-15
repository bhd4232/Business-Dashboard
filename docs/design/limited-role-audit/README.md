# Limited-role admin audit — Manager and Sales Staff

Production screenshots from `feature/erp-pages-pilot` (2026-12-15). This is the
QA-matrix "Limited role — Permission test" check on the redesigned admin
surface: what a real Manager and a real Sales Staff user see in the menu, on
the dashboard cards and on their list pages, and whether any visible card or
link opens a 403 page or breaks the layout.

Two temporary staff accounts were attached to Main Company in a copy of the
demo database for the browser audit (not part of the repository): one with the
built-in **Manager** role and one with the built-in **Sales Staff** role. The
demo database was restored afterwards.

## What was checked

- **Sidebar clusters** for both roles: Manager gets CRM, Sales, Inventory,
  Purchasing, Courier, Ads, AI Tools, Finance, Investments, Reports, Site and
  Settings (Release notes only); Sales Staff gets CRM, Sales, Inventory,
  Courier, Finance, Reports, Site and Settings, with no Purchasing, Ads, AI
  Tools or Investments entry.
- **Every visible admin link** in each role's navigation (44 pages for Sales
  Staff, 72 for Manager), visited at **1440px and 390px**: HTTP status, console
  and page errors, page-level horizontal overflow, and every visible internal
  link checked for 403/404/5xx.
  - Sales Staff: **88 visits, 0 errors, 0 overflow, 0 forbidden visible links**.
  - Manager: all pages 200 except the `/admin/investments/*` addresses, which
    redirect (302) to the IMS office on the IMS domain by design (the demo
    company has IMS on; the office itself was audited in the portal rollout).
    One visible forbidden link was found on Events Manager and fixed below.
- **Dashboard** cards, drilldown modals and Top performers for both roles.
- **Forbidden pages** return the normal 403 for limited roles: Purchases,
  Accounts, Users, Backups, Investments and Ads for Sales Staff; Users and
  Backups for Manager.
- **Permission-hidden row actions** on the list pages:
  - Sales Staff → Products shows no New product, no Bulk Update Stock and no
    Import CSV, and each product card's action menu has no Edit; Manager sees
    all four actions.
  - Sales Staff → Vouchers has no Trash button, no approve/verify actions and
    no Fund Transfers ledger; Manager keeps them.
  - Sales Staff → Orders keeps New Order, Open order and the courier action
    because the role has `sales.create` / `sales.update`; Reports keeps the
    report table but no CSV/Excel/Print/PDF actions because the role lacks
    `reports.export`.
- **Dark mode and Bangla** on the limited dashboard, plus 1024px tablet width.

## Findings fixed

### 1. Dashboard cards and drilldown links followed resource permissions

Before, Sales Staff still saw all 12 Business Overview cards (Purchases,
Supplier Payments, Today Expenses, Supplier Payable, Account Balance) even
though those modules are hidden from their menu. Account Balance linked to
`/admin/finance/accounts` (403), and drilldown modals had "Open purchases",
"Open expenses" and "Open transaction ledger" links to forbidden pages. The
unfiltered Top performers widget also showed the Top Suppliers card, and a
dashboard-only custom role could mount the business widgets.

Now:
- `BusinessOverview` renders only the stats the signed-in user's permissions
  open: Sales Staff sees 6 cards (Today Sales, Storefront Pending, Customer
  Payments, Customer Due, Low Stock Items, Coming Soon Products) and Manager
  keeps all 12. The statistic grid adapts to the card count (2 / 3 / 6 on
  phone / tablet / desktop for 6 cards; 2 / 5 / 5 for 10; Manager's 12 stays
  2 / 5 / 6), so a 1024px screen has no orphan card.
- Each hidden drilldown action is also forbidden when called directly, not just
  hidden in the UI. The customer-payment drilldown keeps its modal for Sales
  Staff but drops the accounts-only "Open transaction ledger" link.
- `TopBusinessPerformers` hides the Top Suppliers card without
  `purchasing.view`; the grid becomes 2 columns on desktop with the shorter
  description, and the widget disappears for a dashboard-only role.
- `SalesPurchaseTrend` follows the role too: `reports.view` keeps both lines
  (the Reports page already offers every report); otherwise each line follows
  its module permission. A custom role with only `dashboard.view` gets the
  desk band and no business widgets.
- Dashboard group subtitles match what is shown: Sales Staff gets "Today's
  confirmed trade, payments, dues and stock alerts." and "The products and
  customers carrying the business.", and roles without backup access get a
  courier-only Operations subtitle.

### 2. Voucher cards and tabs counted other people's vouchers

Sales Staff only sees vouchers they submitted, so the list was empty — but the
four KPI cards and the All/Pending/Verified/Paid tab badges still counted every
company voucher (shown as 1/1/1 and All 3 against an empty table). It was a
permission mismatch as well as a visible total leak.

`VoucherListData::visibleQuery()` now applies the same own-vouchers rule as the
table (`submitted_by = current user` unless the role has `voucher.view_all`),
and the cards and `ListVouchers::getTabs()` both read it. Sales Staff now sees
0 cards/tabs matching the empty table; Manager (View All) keeps the company
counts.

### 3. Events Manager linked a marketing manager to a settings page

Manager can open Ads → Events Manager (`marketing.view`) but cannot open
Settings → Integrations (`settings.manage`). The "No Pixel/Dataset configured"
panel still printed a link to Integrations that ended in 403. The link now
renders only when `Integrations::canAccess()` is true; other staff see a plain
instruction to ask a settings manager, and the Audiences table below still
works. New string in English and Bangla.

## Screenshots

| File | What it shows |
| --- | --- |
| `sales-dashboard-1440.png` | Sales Staff dashboard: 6 allowed cards, 2-col performers, updated notes |
| `manager-dashboard-1440.png` | Manager dashboard: all 12 cards and 3-col performers |
| `sales-dashboard-1024.png` | Sales Staff at 1024px: 3x2 card grid, no orphan card |
| `manager-dashboard-1024.png` | Manager at 1024px: unchanged 12-card grid |
| `sales-dashboard-390.png`, `manager-dashboard-390.png` | Phone dashboards with bottom nav |
| `sales-dashboard-dark-1440.png` | Sales Staff dashboard in dark mode |
| `sales-dashboard-bangla-390.png` | Sales Staff dashboard in Bangla on a phone |
| `sales-products-1440.png` | Sales Staff Products: no Import/New/Bulk actions, no Edit in row menu |
| `manager-products-1440.png` | Manager Products: Import, Bulk Update Stock, New product and Edit actions |
| `sales-products-390.png` | Sales Staff phone product cards with action menu only |
| `sales-orders-390.png` | Sales Staff Orders phone record cards keep New Order/Open order (allowed) |
| `sales-reports-1440.png` | Sales Staff Reports: report table, no CSV/Excel/Print/PDF |
| `manager-reports-1440.png` | Manager Reports: export actions present |
| `sales-vouchers-1440.png` | Sales Staff Vouchers: 0 cards/tabs matching the empty table |
| `manager-vouchers-1440.png` | Manager Vouchers: View All counts, rows, Open action (allowed) |

## Tests

- New `tests/Feature/LimitedRoleLayoutTest.php` (10 tests, 82 assertions):
  card lists and grid columns per role, direct-call 403 guards, hidden
  accounts-only link, Top performers 2/3 cards, dynamic notes, forbidden pages,
  own-scope voucher cards/tabs, and dashboard-only custom role.
- `tests/Feature/MetaEventsManagerPageTest.php` (9 tests, 36 assertions):
  Integrations link only for users who can open it.
- `tests/Feature/BusinessOverviewLayoutTest.php`: sets a signed-in Super Admin
  for the layout assertions, since the widget now requires a permitted user.
- Combined related run (the new test, Meta Events, Business Overview,
  Dashboard drilldown/summary/colour/chart, Company/General/Docs pilot,
  Voucher pilot/isolation/workflow and TranslationParity) — 72 passed, 40,798
  assertions; `php artisan test --filter=InfoTip` — 109 passed, 653
  assertions.

## What did not change

Menu permissions, Gate rules, company scope, voucher workflow/approval rules,
report calculations and exports, money formatting, routes, the frozen Order
view dock and the existing language strings. No Tier A KPI was added or
redefined; the changed strings are dashboard/permission copy only.
