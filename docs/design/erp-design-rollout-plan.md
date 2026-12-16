# ERP Design Rollout Plan

> Status: **draft for owner approval**, 2026-11-13.
> Reference pages: **Order view** and **New order** (approved and implemented).
> Detailed list-page playbook: `docs/design/list-page-redesign-plan.md`.
> Detailed order-view plan: `docs/design/order-view-redesign-plan.md`.
> Static design previews: `docs/design/order-ledger-redesign/`,
> `docs/design/order-pages-preview/`.

## 0. Approval and execution

- **2026-11-14 — owner approved the design language and asked to finish the work.**
  The approved set is: the order list / order view / new-order design, the L+
  phone shell (four fixed tabs + More), the bottom company favicon switcher,
  the minimal header (full vertical logo + search + profile), notifications and
  app errors inside the profile, the responsive language switch, the floating
  app-upgrade notice, and the screen crops at 90% (320px) / 95% (other phones).
- **Production status:** the approved phone shell is implemented on
  `feature/phone-shell` (L+ dock, More, company favicon switcher, minimal
  header, universal phone search, profile notifications/errors/language and the
  floating app-upgrade notice). Verification and release notes are in this
  branch.
- **Still owner-gated:** the full ERP page wave order and the KPI numbers for
  Tier A list pages. Those are separate from the shell work and are not
  implemented until the owner signs off the numbers.
- **Frozen:** the order-view `Print / Card / Edit / Change status / Action`
  dock. A global app zoom would scale it; do not apply production zoom without
  a specific exception.

### Implementation status — 2026-11-14

- [x] L+ phone dock: four fixed tabs + More, company favicon, quick-create.
- [x] Company sheet with search, All Companies, current check and favicon/initial.
- [x] More sheet: groups → pages → child items, with search and back.
- [x] Minimal header: full vertical logo, search icon, profile avatar; no sidebar
  button, company dropdown or bell on the phone.
- [x] Phone universal search route `/admin/quick-search` for pages, orders,
  products and customers.
- [x] Profile notifications, persistent app-error highlight/row, language switch.
- [x] Floating app-upgrade notice with Later/close and save-bar stacking.
- [x] Quick search/lang/notice icons and all new strings in English + Bangla.
- [x] Targeted tests, `TranslationParityTest`, `InfoTipGuardTest` and
  `npm run build`.
- [ ] App-wide 90/95% zoom in the production shell — needs the order-dock
  exception.
- [ ] ERP page wave order and Tier A KPI numbers — owner-gated.

## 1. Goal

Apply one design language to every ERP screen so the system feels like one
product, not a collection of separately styled Filament pages.

The approved order pages are the reference:

- compact page header;
- one card system with uppercase muted section headings;
- 48px collapsible fold rows with a muted title, short value and chevron;
- flat rows with a single separator; no nested cards;
- company-coloured primary action, neutral secondary actions;
- company button-text setting (Auto / White / Dark);
- compact phone gutters, phone cards and the existing dirty-only save bar;
- the order view's phone bottom action bar stays **frozen**;
- light and dark mode, Bangla and English.

Business logic, permissions, company isolation, routes and saving rules must
not change.

## 2. Scope

### In scope

Every internal ERP screen:

| Panel | Examples |
| --- | --- |
| Admin | Sales, Catalog, Finance, Purchases, Inventory, CRM, Site, Courier, Reports, Settings, System |
| IMS Office | IMS resources and reports |
| Trade | Trade portal screens |
| Investor | Investor portal screens |
| Reseller | Reseller portal screens |

Both desktop and phone layouts, list / create / edit / view / dashboard /
settings / report screens.

### Out of scope

- The public Blade storefront and Next.js storefront pages.
- The order view's phone bottom action bar.
- The existing dirty-only floating save/create behaviour.
- Business rules, field names, validation, permission logic or company scope.

## 3. Design contract

### 3.1 Page header

- Title: 20px on a phone, 22px from 1024px.
- Subheading: 13px muted.
- Vertical rhythm: 8px.
- Header actions: 40px high.
- One primary action in the company colour; secondary actions neutral.
- The header stays sticky.
- **Phone:** no hamburger, no sidebar button and no separate navigation row.
  The header keeps the full vertical company logo at its natural ratio, the
  search icon and the profile avatar. The bottom dock + More sheet are the only
  navigation. A back arrow appears only on a detail page.
- **Desktop:** the sidebar and header stay as they are; the bottom dock is
  phone-only.
- Page-specific headers (order view, purchase view, Inbox, Trade) keep their
  existing special layout unless the owner approves a change.

### 3.2 Cards

- One surface, 1px line, 1rem radius.
- Uppercase 12px muted heading with a 16px icon for always-open cards.
- No shadow-heavy cards; no card inside a card.
- Rows are flat with one line between them.
- Empty state is a short line, never a giant decorative empty card.

### 3.3 Folds

- 48px summary row.
- Muted 13px title, short value, chevron.
- The chevron rotates when open.
- Filled sections open by default; empty sections stay collapsed.
- Used for secondary sections such as Invoice details, Note, Activity and the
  order ledgers.

### 3.4 Tables and lists

- Five to seven main columns.
- Two-line cells, for example identity + date, customer + phone, amount + due.
- One primary next-step action per row; the rest in `⋯`.
- Low-value columns stay toggleable and hidden by default.
- Phone: one card per row; identity and status first, money and actions last.
- Do not add decorative KPI cards to log/system pages.

### 3.5 Forms

- Main column + side column on desktop; one column on phone.
- Open cards for Customer, Items, Totals and Payment.
- Folds for optional sections such as Invoice details and Note.
- Selected customer/entity card with a copyable address where relevant.
- Soft neutral field surfaces; labels are 11px muted.
- Keep the current save buttons and the dirty-only floating bar. Do not invent
  a second save flow.

### 3.6 Phone

- Compact page gutters, consistent card edge and row alignment.
- Cards stack in reading order.
- The floating save bar only appears when the form is dirty.
- The order view bottom action bar remains unchanged.
- Touch targets: at least 44px for primary actions, 40px minimum elsewhere.

### 3.7 Language switcher

The language switch is a first-class part of the header, not a single
ambiguous menu item.

- Always show **both** languages: English and বাংলা. Never only
  “Switch to Bangla/English”.
- **≥ 1024px:** compact two-option segmented control in the top bar, before
  notifications and the profile avatar.
- **< 1024px:** no cramped top-bar control; use a full-width segmented control
  inside the profile menu/sheet.
- Each option is equal width, 36px high on desktop and at least 44px on a phone.
- The active option uses the primary-soft surface, primary text and a check
  icon; never rely on colour alone.
- Switching state: disable both options and show a small spinner on the selected
  one until the page reloads.
- Keep `role="group"`, `aria-label="Language"` and `aria-pressed` on the options;
  keep a visible focus ring.
- Both labels must fit without layout shift in Bangla and English; dark mode uses
  the same tokens.
- HTML preview: `docs/design/language-switcher-preview/index.html`.
- Review board: `docs/design/language-switcher-preview/language-switcher-board.png`.
- Desktop / phone crops: `language-switcher-desktop.png`, `language-switcher-mobile.png`.

### 3.8 App upgrade notice

When a deployment is ready, the upgrade must be visible without opening the
profile menu.

- Show a floating notice only when an update is actually available.
- **Desktop:** bottom-right card, 384px max-width, above page content; no layout
  shift.
- **Phone:** compact bar above the bottom navigation, safe-area aware.
- If the dirty-only floating save bar is visible, the upgrade notice stacks
  **above** it; the save bar keeps priority and neither covers the other.
- Show the available version, a short line, one **Upgrade** primary action and a
  **Later**/close dismiss. Upgrade opens the existing confirmation modal and
  route; do not create a second update flow.
- Keep the existing profile-menu Upgrade App row as a fallback.
- Reuse `data-zz-app-upgrade-action` so the existing updater JS reveals the
  notice; do not add a second polling loop.
- Keep the screen-reader status line; the visual notice is additional.
- Dark mode uses the same warning/primary tokens.
- HTML preview: `docs/design/app-upgrade-preview/index.html`.
- Review board: `docs/design/app-upgrade-preview/app-upgrade-board.png`.

### 3.9 Bottom navigation

The **global phone bottom bar** is being redesigned. It is separate from the
order view's action dock; that dock stays frozen.

- B used five slots: Dashboard, company switch, quick create, Orders, Products.
  The final L+ uses four fixed tabs + More, with the company favicon at the left
  and quick-create at the right.
- The long company name is not printed in the dock; the company favicon is the
  identity, with the status dot.
- Safe-area inset at the bottom; each tab at least 44px high.
- Active tab must be obvious without relying on colour alone.
- Quick-create menu opens above the bar, never clipped by the safe area.
- Keyboard/focus states and dark mode follow the shared tokens.
- Twelve design directions are ready for owner selection:
  - **A — Classic elevated:** full-width bar, soft active pill, raised `+`.
  - **B — Floating dock:** detached blurred dock, raised `+`.
  - **C — Minimal indicator:** flat bar, top indicator, compact inset `+`.
  - **D — Notch bar:** curved cutout around the raised `+`, active pill + underline.
  - **E — Morphing tab:** inactive tabs icon-only; the active tab expands to a label pill.
  - **F — Split islands:** two small floating docks with a separate centre `+`.
  - **G — Command pill:** a wide labelled Create pill replaces the circular `+`.
  - **H — Right FAB:** four-tab dock with the quick-create at the right thumb.
  - **I — Arc shelf:** a curved floating shelf with the `+` lifted in the centre.
  - **J — Command sheet:** a compact current-section pill opens a full navigation grid.
  - **K — Bento dock:** uneven tiles give the bar a bento layout; the centre tile creates.
  - **L — Scroll rail:** a horizontally scrollable pill rail with a fixed `+`.
- B and L were the owner's preferred directions; the final phone shell is L+ with B+'s compact company treatment.
- **B+ refinement:** keep the floating dock, remove the long company name
  (company favicon + status dot), and collapse inactive labels under 360px. The
  company favicon and the quick-create button use the same diameter: 54px at
  390px and 50px at 320px.
- **L+ refinement:** replace horizontal scrolling with four fixed tabs + a
  **More** sheet; keep the **company switcher in the bottom dock** as the
  current company's favicon at the left, the same diameter as quick-create
  (54px at 390px, 50px at 320px). This scales without hidden destinations and
  removes the top-bar company switch.
- **More sheet:** More is a hierarchical navigation sheet, not a generic
  dropdown. It opens above the L+ dock (dock stays visible) with three levels:
  groups → pages → reports/settings. Use breadcrumb + back, global search at
  level 1, scoped search below, and 44px rows. No nested popovers. Selecting a
  leaf opens the page and closes the sheet.
- Alternative browsing models are also designed: split pane, accordion and
  search-first command palette. They all keep the L+ dock and the same
  group → page → sub-page hierarchy.
- **Company switcher:** lives in the bottom dock as a circle containing the
  current company's **favicon uploaded in Company Settings** (`CompanySettingsService::faviconUrl()`),
  with a green status dot. Fall back to the company initial only when no
  favicon is set. The circle has the same diameter as quick-create: 54px at
  390px and 50px at 320px. Tapping it opens a company sheet above the dock with
  search, All Companies (super admin), the current company check and the rest.
  It does not open a top-bar menu.
- The header logo and the dock switcher are different assets: the header uses
  the **full vertical company logo at its natural ratio** (never a favicon and
  never cropped into a square or circle); the dock switcher uses the company
  favicon. Company sheet logos are circles; each row uses that company's
  favicon when set, otherwise its initial.
- The HTML previews use a placeholder Z favicon. Production reads the current
  company's uploaded favicon (`CompanySettingsService::faviconUrl()`) and uses
  **one shared size token** for the company and quick-create circles, so the
  two cannot drift apart.
- **Implemented:** the company circle is the favicon (initial fallback); it is
  54px at 390px and 50px at 320px, exactly the quick-create diameter.
- More previews: `docs/design/more-menu-preview/index.html` and
  `docs/design/more-menu-preview/alternatives.html`.
- Company preview: `docs/design/company-switcher-bottom/index.html`.
- Minimal header preview: `docs/design/minimal-header-preview/index.html`.
- Do not change the order view's `Print / Card / Edit / Change status / Action`
  dock.
- HTML previews: `docs/design/bottom-nav-preview/index.html`,
  `more-styles.html`, `more-styles-2.html`, `more-styles-3.html`,
  `docs/design/bottom-nav-refinement/index.html`.
- Review boards: `bottom-nav-board.png`, `bottom-nav-more-board.png`,
  `bottom-nav-more2-board.png`, `bottom-nav-more3-board.png`,
  `bottom-nav-refinement-board.png`.

### 3.10 Universal search and profile notifications

- The phone header shows the **full vertical company logo only** — no separate
  company name and no page title. Use the actual vertical logo asset at its
  natural aspect ratio (about 44px high, max-width 88px), `object-fit:
  contain`, never a favicon and never cropped into a square or circle.
- The bottom company switcher is a **circle** showing the current company's
  **favicon from Company Settings**, with the company initial as fallback. It is
  the same diameter as quick-create: **54px at 390px and 50px at 320px** — the
  two circles must never differ in size. Company sheet logos are circles too.
- One **search icon on the right**, next to the profile avatar, is the universal entry point; the full vertical company logo stays on the left.
- Tapping it slides a floating search bar down from the top, over the current
  page (below the status bar), with:
  - a focused search field and Cancel/close;
  - recent searches;
  - grouped results across pages, orders, customers, products, reports and
    settings;
  - the full path under each result, so a deep page is understandable;
  - Escape/back/Cancel closes it without moving the page.
- No permanent search field in the header.
- The **notification bell is inside the profile menu**, with an unread badge;
  the header has no bell. The profile menu also holds language, settings,
  upgrade and logout.
- The profile avatar carries the header alert states:
  - no alert: plain avatar;
  - unread notifications: red count badge (for example `3`);
  - app update ready: amber ring around the avatar;
  - both: red badge + amber ring.
  These are only indicators; the profile menu explains them.

### 3.11 App errors and persistent alerts

- An app error is **not a one-off toast**. It creates a persistent alert.
- The profile avatar gets a **danger ring** and a red alert badge (`!` or the
  unread count); it stays highlighted until the error is resolved or
  acknowledged.
- The profile menu pins an **App errors** row in danger colour above ordinary
  notifications; the row opens an error center.
- A critical error may also show a compact banner below the header. The banner
  can be dismissed; the profile highlight cannot.
- The error center lists each error with module, time, status and per-error
  **Retry / Details** actions. The highlight clears only when no open errors
  remain or they are acknowledged.
- Error state takes precedence over the update ring; unread notification count
  can still be shown.
- Errors must be surfaced by the module guard/error logging layer, never
  swallowed silently. No generic menu or toast-only treatment.
- Preview: `docs/design/error-alert-preview/index.html`.
- **Implemented in the phone shell (2026-11-14):** the avatar ring, the pinned
  App errors row with its count, and a link to the deployment-error log. The
  per-error Retry/Details centre remains future work because `DeploymentError`
  has no retry contract yet.

### 3.12 Colour and language

- Primary actions use the company colour and the company button-text setting.
- Secondary actions stay neutral.
- Every new visible string goes through `__()` and both `lang/en.json` and
  `lang/bn.json`.
- Instruction text goes in the shared ⓘ component, not grey paragraphs.

### 3.13 Screen zoom

- **Owner request 2026-11-13:** the 320px phone screen uses **90% zoom**; every
  other phone screen uses **95% zoom**. Desktop is not part of this decision
  unless the owner extends it.
- Use one shell-level rule, never a different zoom per page.
- Preview screen crops apply the zoom; the review boards stay at 100% so
  spacing and alignment can be inspected.
- The screen crops (PNG deliverable) use 90% at 320px and 95% elsewhere; the
  review boards stay at 100%. Production app-wide zoom is **not applied yet**:
  it would also scale the frozen order-view action dock and needs an explicit
  owner exception.
- Verify no clipped dock, search overlay, sheet, toast or safe-area control at
  both zoom levels.

## 4. Page archetypes

| Archetype | Treatment |
| --- | --- |
| List / index | Header, KPI strip where meaningful, tabs for real workflows, quick filters, two-line rows, one primary action, phone cards |
| Create / edit | Header, summary card, main/side cards, folds for optional sections, existing save behaviour |
| View / detail | Summary header, main cards, side cards, stacked ledgers, activity |
| Dashboard | KPI cards, chart cards, short lists; no dense screen-sized table |
| Settings | Section cards, labelled fields, toggles, save bar; no heavy table |
| Report | Filter bar, summary cards, table, export; print layout separate |
| Relation manager / embedded table | Flat rows inside the parent card; no second card layer |
| Log / system | Filter-first, dense rows, copyable IDs, no decorative KPIs |
| Exception | Inbox, POS and chat keep their specialised layout; unify tokens, header and buttons only |

## 5. Tiers

### Tier A — high-traffic operational pages

Full treatment: header, KPI cards, tabs, quick filters, two-line rows, primary
action, phone cards, empty/loading states.

Examples: Orders, Customers, Products, Vouchers, Expenses, Purchases, Courier
Bookings, Resellers, Quotations.

### Tier B — master/support pages

Cards, compact rows, quick filters, Edit/Open only; fewer or no KPI cards.

Examples: Categories, Warehouses, Suppliers, Accounts, Users, Roles, Expense
Categories, Offers, Product Carousels, Stock Pools, Settings pages.

### Tier C — logs/system pages

No decorative cards; filter-first, dense rows, copyable IDs.

Examples: Audit Logs, SMS/Email/Webhook Logs, Deployment Errors, Meta Events,
Crash Reports.

### Exceptions

Inbox, POS, Dashboard, Reports, Auth screens and relation managers: use the
shared tokens and header/buttons, but keep their purpose-built layouts.

## 6. Phase 0 — Audit

Create `docs/design/erp-page-audit.md` with one row per page:

| Field | What to record |
| --- | --- |
| Panel | Admin / IMS / Trade / Investor / Reseller |
| Cluster | Sales, Catalog, Finance, … |
| Resource / page | Class and route |
| Archetype | List, form, view, dashboard, settings, report, exception |
| Tier | A / B / C |
| Current layout | Table, cards, custom Blade, infolist |
| Mobile today | Cards, horizontal scroll, unusable |
| Actions | Primary and secondary actions |
| Filters / tabs | Existing real workflow only |
| Empty / loading | Current behaviour |
| Risks | Custom JS, charts, special layout |
| Owner decision | KPIs and any page-specific rules |

The audit is the gate before any page work.

## 7. Phase 1 — Shared foundation

### 7.1 CSS layer

- Add `resources/css/filament/admin/design-system.css`.
- Extract the approved card, fold, row, badge, empty-state and header tokens
  from `theme.css` into one layer.
- Keep aliases for the existing `--ov-*` / `--pv-*` tokens during migration so
  reference pages do not break.
- Page-specific CSS is allowed only for a genuine exception.
- Do not copy the same card CSS into each resource.

### 7.2 Blade components

Create shared components under `resources/views/components/zz/`:

- `page-header`
- `card`
- `fold`
- `summary-row`
- `data-row`
- `kpi-card`
- `empty-state`
- `form-section`
- `action-bar` (display only; existing save logic stays)
- `language-switch` (shared by the top bar and the profile sheet)
- `app-upgrade-notice` (floating bottom notice; uses the existing updater)
- `bottom-navigation` (retheme the existing Livewire component; do not fork it)

### 7.3 Filament helpers

- `HasDesignPage` trait: adds the page wrapper class and optional summary view.
- `ListTablePreset`: two-line columns, action column, phone-card hooks.
- `FormLayoutPreset`: main/side grid, open cards, optional folds.
- `ViewLayoutPreset`: summary header, side cards, stacked sections.
- `ModuleGuard::run()` around every new KPI/summary query.

### 7.4 Language switch

- Build one shared `language-switch` component with the same markup in the top
  bar and the profile sheet; approved HTML preview:
  `docs/design/language-switcher-preview/index.html`.
- Register it through the panel’s user-menu render hook; keep the existing
  language route and locale middleware.
- Add the compact control to the admin top bar at ≥1024px and the full-width
  control to the profile menu below that.
- Do not change how the locale is stored or how the page reloads.

### 7.5 App upgrade notice

- Add one floating notice to the app shell, not to every page.
- Reuse the existing `app-updater` JS and `data-zz-app-upgrade-action`; the
  profile-menu row remains the fallback.
- Add the “Later/close” state so a dismissed notice does not return until the
  next page load; keep the profile row available.
- Stack above the dirty save bar and above the phone bottom navigation; do not
  touch the order view's bottom dock.
- Use the existing confirmation modal and upgrade route.

### 7.6 Bottom navigation

- Final phone shell: L+ with four fixed tabs (Dashboard, Orders, Products, More),
  the company favicon switcher at the left and quick-create at the right, both
  the same diameter (54px at 390px, 50px at 320px).
- Retheme the existing `AdminBottomNavigation` partial; keep the existing quick
  actions, company switch, `wire:ignore` and popup behaviour.
- More opens one navigation sheet with three drill-down levels (groups → pages
  → reports/settings), breadcrumb/back and search; do not nest popovers.
- The company switcher stays in the bottom dock; do not move it to the top bar.
- The split-pane, accordion and command-palette alternatives are explorations;
  owner picks one browsing model before implementation.
- Remove the phone hamburger/sidebar button and any duplicate header nav; keep
  the desktop sidebar.
- Header: full vertical company logo only (not a favicon), one search icon,
  profile avatar. Notifications move into the profile menu. Tapping search opens
  the floating universal search bar.
- Keep the company switcher in the bottom dock, not the header; use the Company
  Settings favicon with an initial fallback and keep it the same diameter as
  quick-create.
- Keep the order view's action dock separate and untouched.
- Verify safe-area, favicon/fallback, equal company/quick-create sizes,
  quick-create positioning, More drill-down, company sheet and dark mode.
- HTML previews: `docs/design/bottom-nav-preview/index.html` and
  `docs/design/more-menu-preview/index.html`.

### 7.7 Reference freeze

Orders list, Order view and New order must look identical after the shared
layer is introduced. Take before/after screenshots and compare.

## 8. Phase 2 — Pilot

Pilot three pages first; owner approval is the gate before any wave:

1. **Customers** — list + view + form.
2. **Products** — list + form.
3. **Vouchers** — list + form.

Each pilot gets desktop and phone screenshots, dark mode, empty state, and the
full test set. Static previews already exist in
`docs/design/list-pages-preview/` and must be refreshed after implementation.

## 9. Phase 3 — Rollout waves

Three to five pages per wave, one pull request per wave.

| Wave | Pages |
| --- | --- |
| 0 | Shared foundation; Orders reference freeze; no visual change |
| 1 | Customers, Products, Vouchers, Quotations, Resellers |
| 2 | Expenses, Purchases, Suppliers, Purchase Receipts, Supplier Orders |
| 3 | Courier Bookings, Courier Providers, Complaints, Leads, Broadcasts |
| 4 | Accounts, Customer Payments, Transaction Ledgers, Fund Sources, Fund Transfers |
| 5 | Categories, Warehouses, Stock Movements, Stock Pools, Offers, Reviews, Carousels |
| 6 | Users, Roles, Companies, Storefront Settings, Site Theme, Menus, Pages |
| 7 | Dashboards, Reports, Investor / Reseller / IMS / Trade portal pages |
| 8 | Audit Logs, SMS/Email/Webhook Logs, Deployment Errors, Crash Reports, Meta Events |

## 10. Per-page recipe

1. Read the resource, page, table, form and model.
2. Classify the archetype and tier.
3. Choose the KPI numbers and get owner approval (lists only).
4. Add tabs only for real status/workflow.
5. Reuse two to four existing filters as quick filters.
6. Reduce tables to five to seven main columns.
7. Turn related fields into two-line cells.
8. Choose one primary next-step action; move the rest to `⋯`.
9. Map phone card areas and the save/action bar.
10. Reuse the shared cards/folds; no page-specific copies.
11. Keep empty and loading states compact.
12. Add tests for cards, filters, actions, phone markup and permissions.
13. Take screenshots at 375, 768, 1024 and 1440px, light and dark.
14. Update `CHANGELOG.md`, `UPDATE_NOTES.md`, `PROJECT_GUIDE.md` and the
    matching codebase-map file.

## 11. What must not change

- Business logic, queries, calculations and money movement.
- Field names, validation, saving rules and route/deep-link behaviour.
- Permissions, company scope and Trash/delete rules.
- Existing translations and their parity.
- The order view's phone bottom action bar.
- The dirty-only floating save bar's behaviour.
- Existing production action icons and labels; only their visual container may
  align with the shared cards.

## 12. QA matrix

| Check | How |
| --- | --- |
| 375 / 768 / 1024 / 1440px | Browser resize |
| Dark mode | Theme toggle; dark + Bangla sweep of 59 list/table pages + dashboard at 320/390/1440 2026-12-16 (`docs/design/dark-bangla-sweep/`) |
| Bangla / English | Language switch; dark + Bangla sweep 2026-12-16 (`docs/design/dark-bangla-sweep/`) + `AdminListCardBanglaTest` |
| Empty list | Filter with no rows; phone full-width card after tabs 2026-12-16 (`docs/design/qa-matrix-edge/`) |
| One row / 100+ rows | Pagination and performance; 1-row + 126-row (Customers) + 138-row (Products) browser audit 2026-12-16 (`docs/design/qa-matrix-remaining/`) |
| Keyboard only | Tab, Enter, Escape, focus rings; browser audit 2026-12-16 (`docs/design/keyboard-zoom-qa/`) + `KeyboardFocusTest` |
| 200% zoom | Browser zoom; 640/720/960 CSS px sweep 2026-12-16 (`docs/design/keyboard-zoom-qa/`) |
| Limited role | Permission test + `LimitedRoleLayoutTest`; browser audit 2026-12-15 (`docs/design/limited-role-audit/`) |
| All Companies | Super admin; 92-page crawl 1440/390 + agent desk/support chat prompt + switcher 2026-12-16 (`docs/design/qa-matrix-edge/`) |
| Deep link with filters | Paste URL |
| Search, sort, filters, bulk actions | Every control; one-row and 126-row select-all/bulk delete + phone one-order trash flow 2026-12-16 (`docs/design/qa-matrix-remaining/`); phone-card lists now select and bulk-act at 320/390 across 31 pages 2026-12-16 (`docs/design/phone-bulk-actions/`) + `PhoneCardBulkSelectionTest` |
| Phone save bar | Dirty, save, validation, create another |
| Phone bottom bar | Order view must show the unchanged dock |
| Language switch | 320 / 375 / 768 / 1024 / 1440px, both locales, active/pending, keyboard, dark |
| App upgrade notice | Availability, version, Later/close, modal, dirty save bar stacking, bottom nav, dark; browser audit 2026-12-16 (`docs/design/qa-matrix-edge/`) |
| Bottom navigation | 320 / 375 / 430px, company favicon/fallback, equal company/quick-create, active tab, safe area, dark; 320px edge audit 2026-12-16 (`docs/design/qa-matrix-edge/`) |
| Header | Full vertical company logo at natural ratio (not a favicon, not square/circle-cropped); no name/page title/bell/hamburger; search icon on the right; profile avatar |
| Universal search | Open/close, recent (`localStorage`, Clear), grouped results, full navigation paths, Escape/Cancel, Arrow/Enter/Tab keyboard; browser audit + `QuickSearchTest` 2026-12-16 (`docs/design/qa-matrix-remaining/`) |
| Profile | Notifications with unread badge, language, settings, upgrade, logout; avatar alert badge/ring |
| App errors | Persistent avatar ring/badge, pinned App errors row, dismissible banner, error center actions, resolve clears highlight; Retry/Details future per §3.11; browser audit + `AdminBottomNavigationTest` 2026-12-16 (`docs/design/qa-matrix-remaining/`) |
| Company switcher | Bottom Company Settings favicon (fallback initial), equal to quick-create at 390/320, sheet search, All Companies, current check, 320px; audit 2026-12-16 (`docs/design/qa-matrix-edge/`) |
| Screen zoom | 320px=90% (288×649), 390px=95% (371×762) crops match, board 100%, CSS-zoom probe 0 clipped dock/sheet/search/toast; 2026-12-16 (`docs/design/screen-zoom-qa/`) |
| More sheet | Level 1/2/3, breadcrumb/back, search, leaf navigation, close, 320px |
| Order action dock | Frozen; no diff |
| Console errors | Devtools |
| N+1 | Query-count test |

Automated:

```bash
php artisan test --filter=OrderMobileViewTest
php artisan test --filter=OrderFormRedesignTest
php artisan test --filter=TranslationParityTest
php artisan test
npm run build
```

The full suite must be green before a `main` push. If the sandbox cannot run the
full suite, record the exact failing test and do not force a main push.

## 13. Risks

| Risk | Mitigation |
| --- | --- |
| Each page gets its own card CSS | Build the shared design-system layer first |
| Filament DOM changes | Visual regression screenshots; pin Filament |
| Global CSS breaks unrelated pages | Scope by page class/archetype; no broad tag selectors |
| Phone bottom bars change | Freeze the order dock; diff guard |
| Forms look different from the mock | Pilot one form, then reuse the shared form preset |
| KPIs are invented | Owner-approved numbers only |
| Slow card queries | Grouped counts, indexes, eager loading |
| Translation drift | Parity test in every PR |
| Scope grows | Tier rules and one wave at a time |
| Full test suite unavailable | Targeted tests plus recorded blocker; no force push |

## 14. Definition of Done

- [ ] Shared design-system CSS and Blade components exist.
- [ ] Orders list, Order view and New order have no visual regression.
- [ ] Every in-scope page uses a shared archetype.
- [ ] Tier A pages have approved KPIs, tabs, filters and one primary action.
- [ ] Phone layouts are carded and usable.
- [ ] The language switch shows both languages and is responsive at every breakpoint.
- [ ] A ready app upgrade appears as a floating bottom notice and stacks correctly.
- [ ] The global bottom navigation uses L+ (four fixed tabs + More), the company favicon switcher and quick-create, and works at 320px.
- [ ] The phone header has no hamburger or duplicate navigation.
- [ ] The header shows only the full vertical logo, search icon and profile; notifications are in the profile menu.
- [ ] The profile avatar shows a notification badge and/or update ring when needed.
- [ ] An app error keeps the profile highlighted until resolved/acknowledged and opens the error center.
- [ ] Search opens a floating top bar with useful grouped results.
- [ ] The company switcher lives in the bottom dock, shows the Company Settings favicon (fallback initial), matches the quick-create diameter, and opens its sheet.
- [ ] More drills down through groups, pages and reports without a generic menu.
- [ ] The order view action dock is still frozen.
- [ ] Dark mode and Bangla/English are checked.
- [ ] Empty/loading states are compact and consistent.
- [ ] The order view bottom action bar is byte-for-byte unchanged.
- [ ] Permissions and company scope are unchanged.
- [ ] Tests and screenshots are attached to every wave.
- [ ] CHANGELOG, UPDATE_NOTES, PROJECT_GUIDE and codebase maps are current.
- [ ] No duplicated page-specific card CSS.

## 15. Approval gates

1. ~~Owner approves this master plan, the tiers and the wave order.~~ Approved
   2026-11-14 for the design language and phone shell; the page wave order is
   still to be scheduled.
2. Owner approves the KPI numbers for each Tier A list page. **Still open.**
3. ~~Owner reviews the pilot screenshots before the first rollout wave.~~
   Order pages and the phone-shell previews are approved.
4. Owner reviews each page wave before it is merged to `main`.
5. `main` moves only by fast-forward with explicit owner approval; no force.

## 16. Execution order — finish all approved work

1. **Shared shell tokens and guardrails** — one size token for company /
   quick-create circles, the profile alert hierarchy, focus/safe-area rules, and
   a diff guard for the frozen order dock.
2. **Phone shell** — L+ dock (four tabs + More), company favicon switcher,
   quick-create, More sheet at 2–3 levels, no hamburger/nav row.
3. **Header and search** — full vertical logo, search icon, floating universal
   search, profile avatar state.
4. **Profile menu** — notifications, app errors, language switch, profile
   settings, upgrade, logout; bell removed from the header.
5. **Global feedback** — persistent app-error alert center, floating app-upgrade
   notice stacking, language pending/active states.
6. **Responsive pass** — 320 / 390 / 768 / 1024 / 1440px, dark mode, both
   locales, keyboard/focus, safe area.
7. **Verification and release** — targeted tests, full suite, `npm run build`,
   screenshots, CHANGELOG/UPDATE_NOTES/PROJECT_GUIDE/codebase map, feature
   branch commit and push. Never force.
8. **ERP page waves** — only after the owner signs off the page order and KPI
   numbers; run the audit / shared design-system / Customers–Products–Vouchers
   pilot in that order.
9. **ERP page audit** — done 2026-11-14 in `docs/design/erp-page-audit.md`:
   159 surfaces, Tier A/B/C assignments, proposed waves and the KPI questions
   for the owner. The next gate is the KPI + wave approval, not more code.

No production code is changed by this plan file; implementation follows in the
approved feature branch.

## 17. Progress log

- **2026-12-16 — QA matrix edge checks: All Companies, app upgrade notice and 320px phone.** Upgrade notice: desktop 1440 card 384px, version, confirmation modal, Not now/Escape, Later hides until reload, profile fallback, phone 390/320 compact bar, dark mode; fixed notice vs two-button dirty create bar overlap (13.25rem offset) and z-index stacking (notice 33, save bar 34 below scrim 35 / sheets + modals 40) so modals and sheets are never covered or click-blocked; added 2px focus rings to notice buttons. All Companies: super-admin UI switch; 92 admin pages at 1440/390 all 200 with no console errors/overflow after fixing Support chat 500 (null company) and Agent Desk 409 to show the standard "Select a company first" empty state (new en+bn descriptions; Publish hidden; guards); dashboard loads 12 stats + chart/performers. 320px: 92 pages all 200, 0 page overflow/errors; fixed phone empty-list flex squeeze (full-width card order 6), settings shell grid constraining SMS/Release Notes hero to 288px, Backups infolist badge wrapping, Release Notes header badge wrapping; bottom nav 50px equal company/fab, sheets/scrim above notice/save, profile 224px, Order view dock and All Companies Current verified. Tests: AllCompaniesPagesTest 1 (9), PageHeaderMobileMenuTest 10 (46), combined 52 (40,649), build; notes and 19 screenshots in `docs/design/qa-matrix-edge/`.
- **2026-12-16 — Keyboard-only and 200% zoom QA.** All 92 admin pages were
  checked at 1440px and 390px for keyboard reachability and visible focus rings
  (4,990 controls at 1440px, 2,498 live controls at 390px): first pass found
  615 desktop / 570 phone controls without a visible ring plus 1,588 with only
  a background-tint change; final sweep tested 5,013 desktop / 2,507 live phone
  controls with 0 Tab-reachable ring-less controls. Fixed by explicit 2px
  primary focus outlines for every `.fi-btn`, table/list `.fi-icon-btn`/actions,
  tabs, search wrappers, selects, badge remove buttons, pagination, sidebar
  links, dropdown items, language options and FilePond upload roots (admin +
  shared IMS list CSS); hiding the closed phone/tablet sidebar from Tab order;
  making the 4 drilldown stat-card widgets real keyboard buttons
  (`role="button"`, `tabindex="0"`, Enter/Space) with modal Escape/focus
  return; adding `x-trap` to the three bottom sheets with More level focus;
  trapping/restoring focus in the phone search sheet; and returning dropdown
  Escape focus to the trigger. Keyboard Enter/Escape/focus-return checks passed
  for dashboard modal, profile menu, sidebar cluster, global search, row
  action/filter dropdowns, Livewire list search and phone sheets/search. 200%
  zoom (640, 720 and 960 CSS px): 92/92 pages 200, 0 page-level horizontal
  overflow; only intentional inner scrollers (Reports matrix, Orders/Logs tabs,
  and table cards at 960px tablet width) scroll. Tests: `KeyboardFocusTest` 4
  (60), related run 65 (629), build; notes and 22 screenshots in
  `docs/design/keyboard-zoom-qa/`.
- **2026-12-15 — Limited-role admin audit (Manager / Sales Staff).** The QA
  matrix's limited-role check was run with real Manager and Sales Staff
  accounts attached to Main Company: 44 Sales Staff pages and 72 Manager pages
  at 1440px and 390px, visible-link 403 checks at 1440px, forbidden-page checks
  and row/header action review (sales Products has no New/Bulk/Import/Edit;
  Vouchers has no Trash or approve actions; Orders keeps New Order/Open order;
  Reports has no export actions). Fixed: Business Overview cards/drilldowns
  and actions now follow module permissions (Sales Staff 6 cards, Manager 12;
  grid 2/3/6 and 2/5/5/2/5/6), Top Business Performers groups follow
  sales/purchasing permissions with adaptive 2/3/1 columns and matching group
  notes, SalesPurchaseTrend follows module permissions/reports.view, Vouchers
  cards and tabs use the table's own-voucher scope without `voucher.view_all`,
  and Events Manager only links to Integrations when `Integrations::canAccess()`.
  A dashboard-only custom role gets the desk band with no business widgets.
  Tests: LimitedRoleLayoutTest 10 (82), MetaEventsManagerPageTest 9 (36), plus
  Business Overview/Dashboard/Company/Chart/Voucher/TranslationParity/InfoTip
  related runs; notes and 16 screenshots in `docs/design/limited-role-audit/`.
- **2026-12-15 — Supplier report dossier links and long rails.** Filters, the
  open product account (`account`) and the open receipt (`receipt`) now live in
  the URL: reload and shared links reopen the same place, account/receipt
  changes push browser history (Back/Forward work), filter changes replace the
  query and clear the selection, and unknown ids fall back to the first
  product. The receipt header adds an Open purchase link to the purchase view
  for users with `purchasing.view` (hidden for report-only roles). Below 768px
  each rail group caps at four records with Show all products/purchases and Show
  fewer; the active record stays visible while collapsed, and tablet/desktop
  keep the full rail. Four new labels in en+bn. Tests: SupplierReportTest 22
  (165), combined 30 (226), related 65 (40,785), `--filter=InfoTip` 109 (653);
  `npm run build`; updated and new light/dark/Bangla screenshots in
  `docs/design/supplier-report-dossier/`.
- **2026-12-15 — SMS dashboard count explanation restored to ⓘ.** The Settings
  hero had replaced the original tooltip with visible subtitle text; the
  original explanation is back inside the ⓘ next to the period selector,
  keeping the hero description. `BladePagesInfoTipTest` is green again (8
  passed, 18 assertions) and the InfoTip filter runs 109 passed. No settings,
  query or layout rule changed.
- **2026-12-15 — Supplier report phone filters collapse.** Below 768px the
  supplier report filter card is now a compact disclosure row: Report Filters
  eyebrow, current selection summary (supplier, chosen product, period) and a
  Show/Hide chevron. Tapping it opens the same four fields in the two-column
  phone grid; with no supplier selected the fields start open. The panel stays
  open while filters change in Livewire and the summary follows the choice;
  `aria-expanded` / `aria-controls` and a keyboard focus ring are set, while
  desktop and tablet keep the always-open filter card. No query, value,
  permission, count or translation key changed (Show and Hide already existed
  in both language files). New test: SupplierReportTest 19 passed (144
  assertions); Supplier report + purchasing report pilot 27 passed (205);
  related run 62 passed (40,748); `npm run build`; phone collapsed/open, dark,
  Bangla and refreshed dossier screenshots in
  `docs/design/supplier-report-dossier/`.
- **2026-12-14 — Supplier report PDF joins the dossier language.** The PDF
  export is now an A4 portrait dossier instead of the old landscape report:
  a cover with the dark supplier band, six-fact strip, supplier details,
  profit working, product rail with all-product totals, purchase receipt
  records with their eight figures and product lines, and one product account
  page per product (units flow, price ladder and sales source, profit
  statement, batch records with the full total strip, stock today). The
  12/13/17-column tables and 12-column batch table are gone; every figure
  remains. PDF stays English (dompdf), with the same route, filename, filters,
  permission, audit log and no new translation keys. 2 new tests; Supplier
  report 18 tests (134 assertions), related run 53 passed (40,712
  assertions); screenshots in `docs/design/supplier-report-pdf/`.
- **2026-12-14 — Bangla month labels on the six-month dashboard chart.** The
  Admin Dashboard's Sales vs Purchases chart now prints its month labels in
  the admin language: "জুলাই ২০২৬" … "ডিসেম্বর ২০২৬" in Bangla, with Bangla
  digits, while English stays "Jul 2026" … "Dec 2026". The labels go through
  `localFormat('M Y')` in `ReportService::monthlySalesAndPurchases()`; the
  `Y-m` period key used to join sales and purchase sums is unchanged, so no
  figure, series, query or permission moved. Reseller's profit chart already
  used the same formatter. No new strings. 2 new tests (6 assertions);
  screenshots before/after at 1440 and 390 plus the unchanged English chart
  are in `docs/design/dashboard-bangla-chart/`.
- **2026-12-14 — Trade portal batch.** The last portal keeps its phone-first
  home, bottom bar, cash book and navy sign-in, and fixes the reused surfaces
  around them: at 1024–1279px the page menu moves to a second row so “Setup” no
  longer disappears under the language switch; Sales, Stock, Dues, LC files,
  Goods in, Serial numbers and Accounts get the ink rail with an identity
  mark, hairline rows, brand-edged hover and soft row-action pills; phone lists
  get a compact sort pill and real empty cards (with new Bangla copy for Dues
  and Goods in); the duplicate “page menu” hamburger and the “0” filter badge
  are gone; action pop-ups are bottom sheets on a phone; the 768px sign-in band
  is full width. Numbers, filters, permissions, routes and stored values are
  unchanged. Build, 77 Trade tests (696 assertions), 2 translation-parity tests
  and the combined 79-test run pass; 1440/1280/1024/768/390 and Bangla
  screenshots are in `docs/design/trade-portal-pilot/`.
- **2026-12-14 — Reseller portal batch.** The second portal batch keeps the
  portal's approved green shell and fixes the surfaces that reused a wide
  Filament table: Orders is now one card per order on a phone and two-up from
  768px, with the full seven-column desk table returning at 1400px instead of a
  table that cut off My profit and View at 768–1024px. The page header keeps
  its title width and moves pinned buttons to their own row when they do not
  fit, so “Dashboard” is no longer covered at 1024px or on a 360px phone. The
  desk lists (Orders, Earnings, Withdrawals, Vouchers, Payout accounts) carry
  the admin ink rail with a brand edge, warm hover, method tiles for payout
  rows and real empty cards; dashboard figures stay on one line at 360px.
  Numbers, filters, permissions, routes, money definitions and stored values
  are unchanged. 599 reseller tests (4,575 assertions), targeted portal tests
  and translation parity pass; 1440/1280/1024/768/390, dark and Bangla
  screenshots are in `docs/design/reseller-portal-pilot/`.
- **2026-12-14 — Portals start with IMS Office.** The first portal batch
  repairs the phone list and record surfaces the office shares with the admin
  resources: one card per record instead of the stacked table plus the phone
  card, a two-up card grid at 1024–1399px where the full table clipped its last
  columns and `⋯` action, compact icon-only identity tiles on investor, group
  and project record heads, and a proper history card list for “Latest money
  in” on the office home. Every filter, count, permission, route, money
  definition and stored value is unchanged. The Investor portal was audited at
  360/768/1024 across all signed-in pages and needed no code change. Build,
  106 IMS tests, 12 list-page tests and translation parity pass. Screenshots at
  1440/1280/1024/768/390, dark and Bangla are in
  `docs/design/ims-office-pilot/`.
- **2026-12-12 — Logs desktop lists compacted.** Follow-up to the
  Settings/System batch (owner feedback): every tab on Settings → Logs now uses
  the dense read-only ledger look — 38–56px rows, an identity tile with a
  record icon, hairline separators, dotted chips, compact dates and one-line
  reasons/errors with full tooltips. SMS/Email lead with time and result, Audit
  with date and action, Meta events and both Courier logs with their record
  identity, and Deploy errors / Mobile crashes with the date, version and device
  under the message. Empty and warning states are shorter; no column permission,
  filter, search, sort, action or stored value changed. 1440/1024/390,
  dark and Bangla screenshots are in `docs/design/settings-system-pilot/`.
- **2026-12-12 — Settings/System batch.** The last admin block (25 pages)
  adopted the shared settings layer: one identity band with status chips, warm
  section cards, tracked labels and a save bar where the page had no header
  save action. R2 Backups, SMS Dashboard, App Versions, Release Notes, Backups,
  Integrations, the three AI provider pages, Smart Scan, Prompt Enhancer, Login
  Security, Deployment Settings, Push Notifications and Order WhatsApp Card keep
  their fields, actions, counts, forecasts and permissions. Logs, Email/SMS/Audit
  logs, Deployment Errors, Mobile Crash Reports and Documentation Articles keep
  their filter-first read-only tables on a compact surface, with one card per
  record on a phone; Users and User Roles carry the email/slug as a description
  and show Active as a translated badge. 80 interface strings were added in
  English and Bangla. Build, targeted tests and 1440/390/dark/Bangla screenshots
  are recorded in `docs/design/settings-system-pilot/`.
- **2026-12-11 — Dashboard density pass.** A tighter rhythm across the admin
  dashboard: ~11px page gap, 12px desktop / ~6px phone grid gaps, compact
  headers, toolbars, search and pagination, and no floating table-card shadow.
  Business Overview takes six columns at 1280px+ so its 12 stats fit two rows;
  the six-month chart is 17rem; the Top performers rows are smaller and its
  tablet grid is two columns. Below 1280px the Low Stock, Customer Due and
  Customer Risk tables become compact record rows — name, a single alert
  figure, icon actions and a translated meta strip — removing the risk-table
  clip at 1024px and the phone sideways scroll. No figure, query, permission,
  drilldown, route or action changed. Screenshots at 1440/1024/390, dark and
  Bangla are in `docs/design/dashboard-density/`.
- **2026-12-10 — Company, General and Documentation close the small pages.**
  Companies uses status tabs, the ink rail, a building identity tile and phone
  cards; its record page is a dossier and Company settings opens on the same
  identity band with a sticky section index above the unchanged form. The
  Admin Dashboard opens on a dark Business desk band with the day, company and
  four permission-aware quick links, then groups the existing widgets under
  Money today, The last six months, Top performers, Customer health, Needs
  attention and Operations; empty groups disappear and the chart is full width
  at 20rem. Widget and stat labels now translate, so the Bangla dashboard reads
  in Bangla; the chart's month labels followed on 2026-12-14. Documentation is a guide reader with
  a dark library band, search, a category rail with hover/focus/chevrons and a
  warm article sheet; the rail becomes chips on tablet and phone. No count,
  filter, permission, route, money definition or Tier A KPI changed. The
  `/investments` root still redirects to Investor groups, which is already on
  the list language, so no new Investments page was invented. Screenshots at
  1440/1024/390, dark and Bangla are in
  `docs/design/company-general-docs-pilot/`.
- **2026-12-10 — Site + Shipping join the list language.** Incomplete
  checkouts, Checkout attempts, Storefront payments, Containers and Shipments
  now use status/outcome tabs with counts, the ink column rail, two-line
  identity rows with record icons, translated chips and phone record cards.
  Incomplete checkouts also gets a cart-sheet record page (hero, cart lines,
  contact facts, recovery timeline). Payments keep the invoice identity and
  their Verify/Reject rules. Containers and Shipments group their forms into
  section cards; the purchase page's Shipment & Container Tracking table uses
  the same tracking tile, chips and Bangla-local dates. The Meta Events table
  inside Integrations and Logs gets the same identity/status treatment; the
  old meta-events list URL still redirects there. The five list tables switch
  to cards between 1024px and 1279px so the expanded sidebar cannot clip
  columns. No count, filter, permission, money definition, destination or
  Tier A KPI changed, and the log-style attempts page has no decorative KPI.
  Screenshots at 1440/1024/390, dark and Bangla are in
  `docs/design/site-shipping-pilot/`.
- **2026-12-10 — Supplier report becomes a product dossier.** The owner
  rejected the 2026-12-07 Atlas tables on `/reports/supplier-report` and
  picked Dossier from three HTML directions (Ledger / Dossier / Sheet). A
  record rail lists products with sold, stock and net, then received purchases
  with date, number, billed, landed and net. The selected product opens as one
  account: units flow, price ladder and sales source, profit statement,
  expandable batch records with every total, and the stock check. Selecting a
  purchase opens its receipt with eight figures and product lines; a back
  button returns to the open product. Supplier details and the overall profit
  working are disclosures. The 11- and 13-column tables are gone; every figure
  remains. Counts, filters, permissions, money definitions, exports,
  destinations and Tier A KPIs are unchanged, and the PDF template stays as it
  was. Screenshots at 1440/1024/390, dark and Bangla are in
  `docs/design/supplier-report-dossier/`.
- **2026-12-07 — Purchasing + Reports in Atlas Operations.** The owner rejected
  the 2026-12-06 warm surface and picked Atlas Operations. Supplier imports and
  Account entries now open with the dark pulse band from the Courier dashboard;
  every status/type in the legend is a button that moves the big figure, the
  caption and the pipe emphasis and filters the table, and the big figure clears
  back to all. The company-colour panel is the review queue on imports and the
  latest entry plus new-entry shortcut on entries. Both lists keep the ink-rail
  ledger and phone cards. Supplier report gains a dark supplier band with the
  chosen range, purchases, net profit and Download PDF, one quiet stat strip and
  ink-rail section headings; Supplier product account gains a hairline fact
  strip and the same rails. The duplicate status/type SelectFilters moved into
  the pulse band; no count, filter, permission, money definition, export,
  destination or Tier A KPI changed. Screenshots at 1440/1024/390, dark and
  Bangla are in `docs/design/purchasing-atlas-pilot/`.
- **2026-12-06 — Purchasing + Reports batch.** The last four small Purchasing and
  Reports surfaces joined the rollout. Supplier imports and Account entries now
  use the shared ink-rail ledger with record icon tiles, two-line rows, a single
  primary row action and phone cards; Account Entries moved its create action to
  the page header. Supplier report and Supplier product account moved to the warm
  report surface: a compact filter bar, quiet stat and fact tiles, uppercase card
  headings and hairline report tables, with the dense report tables keeping every
  column and scrolling horizontally on narrow screens. No count, filter, search,
  permission, money definition, export, destination or Tier A KPI changed.
  Screenshots at 1440/1024/390, dark and Bangla are in
  `docs/design/purchasing-reports-pilot/`.
- **2026-11-30 — Courier dashboard ledger rails.** Owner feedback marked the
  Delivery performance table, Desk and both recent-record cards. The dashboard
  now uses the shared ink rail, tracked labels and 2px brand edge on the
  performance table, a Queue / Open rail on Desk, and Return / Status and
  Consignment / Status rails on the recent cards. Recent rows gained a record
  icon tile and trailing chevron; all rows use hairlines and a warm hover with
  a 3px brand bar. Queue and Consignment were added to both language files.
  No data, count, filter, permission, money definition, destination or Tier A
  KPI changed. Screenshots at 1440/1024/390, dark and Bangla were recaptured.
- **2026-11-30 — Table system refresh.** Owner feedback: the tables still read
  as generic grids. Main list pages now use a warm ink column rail with a 2px
  company-colour edge, airy hairline rows and a warm hover with a 3px brand
  bar. Courier lists put a record icon in a soft tile before the first value
  (returns, status logs, webhooks, blacklists, risk events/profiles/reviews);
  row actions are compact neutral pills and primary actions a soft tinted pill.
  Status chips are smaller and dotted. The handover sheet's custom table
  matches the rail. All other Filament tables get a quieter warm card,
  uppercase rail and search-left toolbar until their page joins the list-page
  layer. Payment History no longer draws a blank header when it has no rows.
  No count, filter, search, permission, money definition or destination
  changed; no Tier A KPI was added. Notes and screenshots:
  `docs/design/table-system/README.md`; Courier screenshots recaptured.
- **2026-11-29 — Courier dashboard moved to Atlas.** The owner asked for a
  more modern, professional and visibly interactive version after the Bento
  pass. Atlas puts one dark operations pulse band (total, six proportional
  status segments and clickable legend) beside a company-colour COD/margin
  panel, a real six-column courier performance table (row opens that courier's
  bookings) with a wallet footer, a compact Desk rail, and recent rows with
  hover/focus, chevrons and real actions: return rows open a read-only details
  modal, consignment rows link to their ViewCourierBooking page. The header's
  View all bookings action stays visible on phones. Counts, provider scope,
  balance refresh and money definitions are unchanged; no Tier A KPI was
  added. Tests cover the new courier-scoped modal, return modal and
  consignment link. Notes and screenshots:
  `docs/design/courier-ops-pilot/README.md`.
- **2026-11-26 — Courier dashboard rebuilt in the Bento layout.** The owner
  rejected the first dashboard visual pass and chose the Bento arrangement,
  rebuilt in the panel's own visual language. Four KPIs, Delivery Performance
  beside a flat Manage list, a compact balance strip/notice, one 7/4/2-column
  status strip and two four-row recent-activity cards. The full searchable
  bookings list is the header's View all bookings action; the phone header
  action is hidden below 640px. Counts, provider scope, status modal, balance
  refresh and recent-list destinations are unchanged, and dashboard dates use
  `localFormat()`. Notes and screenshots:
  `docs/design/courier-ops-pilot/README.md`.
- **2026-11-24 — Courier operations batch.** Handover sheet, Courier dashboard,
  Payments, Courier returns, status logs, webhook logs, customer blacklists and
  the three customer-risk pages now use the compact list/card layer; risk
  settings uses the compact field layout. Scan parcels and fraud checker keep
  their exception layouts. Notes and verification:
  `docs/design/courier-ops-pilot/README.md`. The screenshot pass is done — 20
  captures at 1440px, 390px, 320px and 768px, plus dark mode and Bangla, in
  `docs/design/courier-ops-pilot/screenshots/`. It fixed a clipped risk-card
  label at 390px, a clipped table at 768px (cards now apply below 1024px) and
  English dates on Bangla pages. Remaining page batches are listed in
  `erp-page-audit.md` under “Remaining after the Courier batch”.
