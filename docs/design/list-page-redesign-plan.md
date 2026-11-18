# List Page Redesign Plan

> Status: active plan, last refreshed 2026-11-13.
> Master plan: `docs/design/erp-design-rollout-plan.md` (all ERP pages; this file stays the detailed list-page playbook).
> Reference page: **Admin → Sales → Orders** (`/admin/sales/orders`).
> Scope: every admin list page except Orders itself.
> Related: **Order view page redesign** → `docs/design/order-view-redesign-plan.md`
> (approved and implemented 2026-11-13; tracked separately because it is not a
> list page).

## 1. Goal

Bring every admin list page onto the same design language as the approved Orders list:

- compact page header;
- four meaningful KPI cards;
- status tabs with counts;
- search and quick filters;
- two-line table rows;
- one primary next-step action per row;
- phone card list;
- one company-coloured primary button, neutral secondary actions;
- the phone floating Create/Save bar.

Business logic, permissions, company isolation and existing deep links must not change.

## 2. Already done

- Global compact page header (Orders scale) across the admin panel.
- Company default colour on primary buttons.
- Button text setting: Auto / White / Dark (`companies.dashboard_color_foreground`).
- Company Settings → Dashboard Color.
- Mobile header save buttons fixed.
- Mobile floating Save/Create bar, only when the form is dirty.
- Create pages: highlighted **Create** + non-highlighted **Save and create another** below it.
- Static design preview for Customers, Products and Vouchers in `docs/design/list-pages-preview/`.
- Verification screenshots in `docs/design/list-pages-preview/verification/`.

**Still to do:** apply the list-page pattern to the real Filament list pages.

## 3. Design contract

### Page header
- Title: 20px on a phone, 22px from 1024px.
- Subheading: 13px.
- Vertical rhythm: 8px.
- Header action buttons: 40px high.
- Secondary actions neutral; one primary action in the company colour.
- Header stays sticky.

### KPI strip
- At most four cards.
- Each card: label, value, note, tone (`ok`, `warn`, `bad`, `info`, `plain`).
- Numbers are computed in `...ListData::cards()`, never in Blade.
- Wrap the card queries in `ModuleGuard::run()`.

### Tabs
- Only where the model has a real status/workflow.
- `All` plus each status, each with a live count.
- Keep the existing status filter for deep links and filter combinations.

### Toolbar
- Search.
- Two to four quick filters that reuse existing Filament filters.
- `More filters`.
- Column picker.
- Phone: icon-only buttons with at least 44px touch targets.

### Rows
- Five to seven main columns.
- Two-line cells, for example:
  - identity + date/source;
  - customer + phone/address;
  - amount + due/balance;
  - status + delivery;
  - product + SKU.
- Low-value columns stay `toggleable` and hidden by default.

### Row actions
- One primary next-step action: `Open`, `Edit`, `Review`, `Restock`, etc.
- Everything else in the `⋯` menu.
- Delete keeps the existing type-to-confirm and Trash rules.

### Phone
- Every row becomes a card below 768px.
- Identity and status first, then contact/body, money, action row.
- Call/WhatsApp where there is a phone number.
- The floating Create/Save bar sits above the phone bottom navigation.

## 4. Phase 0 — Audit

Create `docs/design/list-page-audit.md` with one row per page:

| Field | What to record |
| --- | --- |
| Panel | Admin / IMS / Trade |
| Cluster | Sales, Finance, Catalog, … |
| Resource | Resource and list page class |
| Current KPI | Existing widget or none |
| Tabs | Real status or none |
| Filters | Existing filters |
| Row actions | Primary and secondary actions |
| Mobile | Card or horizontal scroll today |
| Trash | Soft delete / Trash page |
| Tier | A / B / C |
| KPI owner decision | Approved numbers |

### Tiers

**Tier A — operational lists**
- Orders (reference)
- Customers
- Products
- Vouchers
- Expenses
- Purchases
- Courier Bookings
- Resellers
- Quotations

Treatment: four KPI cards, status tabs, quick filters, two-line rows, one primary action, phone cards.

**Tier B — master/support lists**
- Categories, Warehouses, Suppliers, Accounts, Users, Roles, Expense Categories, Offers, Product Carousels, Stock Pools.

Treatment: two to four count/amount cards, quick filters, compact rows, Edit/Open only.

**Tier C — logs/system lists**
- Audit Logs, SMS/Email/Webhook Logs, Deployment Errors, Meta Events, Crash Reports.

Treatment: no decorative KPI cards; filter-first, dense rows, copyable IDs.

**Exceptions:** Inbox, POS, Dashboard, Reports, Relation Managers — do not apply the full pattern.

## 5. Phase 1 — Shared foundation

### 5.1 CSS
- Add `resources/css/filament/admin/list-pages.css`.
- Move the Orders list block from `.fi-resource-orders...` to a reusable `.zz-list-page` layer.
- Keep Orders-specific selectors in a small Orders override.
- Orders must look identical before and after the refactor.

### 5.2 Page trait
`app/Filament/Concerns/HasListPageDesign.php`:

- adds `zz-list-page` through `getPageClasses()`;
- optionally adds the summary view to `content()`;
- exposes `listSummary(): array`.

### 5.3 KPI strip
- `resources/views/filament/lists/summary.blade.php`
- `app/Support/ListPage/ListSummary.php`
- each page's `...ListData::cards()`.
- `ModuleGuard::run()` around the card queries.

### 5.4 Table preset
`app/Filament/Tables/ListTablePreset.php` for:

- action column label;
- More filters;
- search placeholder;
- pagination;
- phone card hooks.

### 5.5 Quick filters
Move `OrdersTable::quickFilter()` to `app/Filament/Concerns/InteractsWithQuickFilters.php` and reuse it.

### 5.6 Phone grid
Use `->extraCellAttributes(['data-list-area' => 'lead'])` and one generic grid in CSS instead of per-page card CSS.

### 5.7 Floating bar
Already implemented. No list-page work needed; it applies to all form pages.

## 6. Phase 2 — Pilot

### Customers
- KPI: Total, With due, High risk, New this month.
- Tabs: All, Active, Inactive, With due.
- Filters: Type, Source, Risk.
- Row: name + phone/address, type + source, balance + due, risk, status.
- Primary: Open.
- Phone: Call, WhatsApp, Open.

### Products
- KPI: Total SKU, Active, Low stock, Stock value.
- Tabs: All, Active, Inactive, Low stock.
- Filters: Category, Stock, Price.
- Row: product + SKU, category, stock + reorder, price + cost, status.
- Primary: Edit; low/out of stock → Restock.

### Vouchers
- KPI: Pending, Verified, Paid, This month.
- Tabs: All, Pending, Verified, Paid.
- Filters: Type, Status, Date.
- Row: voucher + date, party, type, amount, status, account.
- Primary: Pending → Review; others → Open.

Pilot approval is the gate before the first rollout wave.

## 7. Phase 3 — Rollout waves

| Wave | Pages |
| --- | --- |
| 0 | Move Orders onto the shared layer; no visual change. |
| 1 | Customers, Products, Vouchers, Expenses, Purchases, Courier Bookings, Resellers, Quotations. |
| 2 | Customer Payments, Product Reviews, Offers, Categories, Stock Movements, Warehouses. |
| 3 | Accounts, Expense Categories, Transaction Ledgers, Fund Sources, Fund Transfers, Suppliers, Purchase Receipts, Supplier Orders. |
| 4 | Storefront Payments, Checkout Attempts, Cart Records, Complaints, Leads, Broadcasts, Quick Replies. |
| 5 | Reseller Commissions, Deposits, Payout Requests, Price Lists, Levels, Users, Roles, Companies. |
| 6 | Audit Logs, SMS/Email/Webhook Logs, Deployment Errors, Crash Reports, Meta Events. |
| 7 | IMS Office and Trade Portal lists. |

Three to five pages per wave, one pull request per wave.

## 8. Per-page recipe

1. Read the resource, table and model.
2. Choose the four KPIs and get owner approval.
3. Add status tabs only when a real workflow exists.
4. Reuse two to four existing filters as quick filters.
5. Reduce the table to five to seven main columns.
6. Turn related fields into two-line cells.
7. Choose one primary next-step action; move the rest to `⋯`.
8. Map the phone card areas.
9. Add or keep the empty state.
10. Eager-load relations and replace per-row counts with grouped counts.
11. Add tests for cards, tabs, filters, actions and phone markup.
12. Take screenshots at 375, 768, 1024 and 1440px, light and dark.

## 9. QA matrix

| Check | How |
| --- | --- |
| 375 / 768 / 1024 / 1440px | Browser resize |
| Dark mode | Theme toggle |
| Bangla / English | Language switch |
| Empty list | Filter with no rows |
| One row / 100+ rows | Pagination |
| Keyboard only | Tab, Enter, Escape |
| 200% zoom | Browser zoom |
| Limited role | Permission test |
| All Companies | Super admin |
| Deep link with filters | Paste URL |
| Search, sort, filters, bulk actions | Every control |
| Phone floating Create/Save | Dirty, save, validation, create another |
| Console errors | Browser devtools |
| N+1 | Query-count test |

Automated:

```bash
php artisan test --filter=OrderListRedesignTest
php artisan test --filter=ListPageDesignTest
php artisan test --filter=TranslationParityTest
php artisan test
npm run build
```

## 10. Timeline

| Phase | Estimate |
| --- | --- |
| Audit and contract | 2–3 days |
| Shared CSS/trait/preset | 5–7 days |
| Three-page pilot | 3–5 days |
| P1 eight pages | 2–3 weeks |
| Remaining admin pages | 6–8 weeks |
| IMS/Trade and hardening | 2 weeks |

One developer: 10–14 weeks. Two developers: 6–8 weeks.

## 11. Risks

| Risk | Mitigation |
| --- | --- |
| Orders CSS copied per page | Build the shared `.zz-list-page` layer first |
| Filament DOM changes | Visual regression screenshots and a pinned Filament version |
| Wrong KPI definitions | Owner-approved numbers only |
| Slow card queries | Grouped counts, indexes, eager loading |
| Mobile layout breaks | Pilot and 375px checks |
| Scope grows | Tier A/B/C rules |
| Translation missing | Parity test on every PR |
| Header/menu regression | `PageHeaderMobileMenuTest` |
| Floating bar breaks | Browser test plus the header button fallback |

## 12. Definition of Done

- [ ] Shared `.zz-list-page` layer exists.
- [ ] Orders has no visual change after the refactor.
- [ ] Every in-scope page has approved KPIs, tabs and quick filters.
- [ ] Two-line rows.
- [ ] One primary action plus `⋯`.
- [ ] Phone cards.
- [ ] Floating Create/Save bar works.
- [ ] Dark mode.
- [ ] Bangla and English.
- [ ] Permissions and company scope unchanged.
- [ ] Tests and screenshots.
- [ ] CHANGELOG, UPDATE_NOTES, PROJECT_GUIDE and codebase map updated.
- [ ] No duplicated page-specific CSS.

## 13. Next three actions

1. Owner approves Tier A/B/C and each page's KPI numbers.
2. Create `docs/design/list-page-audit.md`.
3. Move the Orders CSS onto `.zz-list-page` with no visual change.

Then pilot Customers, Products and Vouchers before the first wave.
