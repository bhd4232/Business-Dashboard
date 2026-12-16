# Keyboard-only and 200% zoom QA — admin

Production screenshots and notes from `feature/erp-pages-pilot` (2026-12-16).
This is the QA-matrix "Keyboard only" and "200% zoom" pass on the redesigned
admin surface after the full admin rollout.

Scope: **92 admin pages** (every signed-in admin navigation link minus the 10
`/admin/investments/*` addresses that redirect to the IMS office on the IMS
domain by design; those office pages were covered in the portal rollout).

## What was checked

### Keyboard only — 1440px and 390px

- Every focusable control on every one of the 92 pages was focused with the
  keyboard modality active (`a[href]`, `button`, inputs, selects, textareas,
  `summary`, `[tabindex]`, `role="button/link/tab"`): **4,990 controls at
  1440px and 2,498 live controls at 390px** on the first pass (the closed
  sidebar links on a phone were counted separately), and **5,013 controls at
  1440px and 2,507 live controls at 390px** after adding the 11 keyboard stat
  cards and removing the closed sidebar links from the Tab order. Each was
  checked for a visible focus indicator (outline, focus ring/box-shadow, or a
  `:focus-within` ring on its field wrapper), not just a colour change.
- Real <kbd>Tab</kbd>/<kbd>Enter</kbd>/<kbd>Esc</kbd> interaction checks on:
  the shell (skip link, sidebar cluster toggle, sidebar links, profile menu,
  global search), dashboard drilldown stat cards, table list pages (status
  tabs, search field with Livewire update, filters, sort, row action menu),
  settings/log tabs, AI image/video library fields, and phone
  More/Quick create/Company sheets plus the phone search sheet.
- Tab order was checked as well as ring visibility. This found that the closed
  phone/tablet sidebar stayed in the Tab order (20 invisible links before the
  page content) and that bottom sheets declared `role="dialog"` without moving
  or trapping focus.

### 200% zoom — 640, 720 and 960 CSS px

Browser zoom at 200% halves the CSS viewport:

| Screen at 200% | CSS viewport tested |
| --- | --- |
| 1280×1024 | 640×512 |
| 1440×1000 | 720×500 |
| 1920×1200 | 960×600 |

All 92 pages were loaded at each width: HTTP status, page-level horizontal
overflow (`scrollWidth > innerWidth`), visible elements extending outside the
viewport, and horizontal scroll containers were recorded. The 720×500 viewport
was screenshotted at 2× device pixel ratio so the PNG shows a 1440×1000 frame
of the 200%-zoomed layout.

## Findings fixed

### 1. List, table, header and tab styles had erased the focus ring

The unlayered list/table/table-header/tab rules in `theme.css` set
`box-shadow: none; --tw-ring-shadow: 0 0 #0000` on their resting state, which
beat Filament's layered `:focus-visible` rings. The first sweep found **615
controls at 1440px and 570 at 390px** with no visible focus indicator, plus
**1,588** (mostly sidebar links) whose only focus change was a background tint.

Fixed with one explicit focus language in `theme.css`:

- all `.fi-btn` controls (primary, gray, outlined, header, table-row, modal
  actions) and pagination buttons get a 2px `--primary-500` outline, offset 2px;
- list/table `.fi-icon-btn`, row action groups, filter count/column-manager
  icons, phone call/WhatsApp contact buttons, page-menu icon button;
- status/filter tabs (`.fi-tabs-item`), including active tabs whose background
  already matched the hover/focus tint;
- table search field wrapper (`:focus-within` outline + primary border), and
  custom AI-library search/select fields and bottom-sheet search fields that
  set `outline: 0`;
- `fi-select-input-btn` dropdowns (Filament clears their outline) and the
  select clear × and filter-chip remove × buttons;
- sidebar items/cluster toggles outlined inside the item (`-2px`), so the
  active page link shows a ring too; dimmed sheets/menu rows get an inset ring;
  dropdown list items and desktop/mobile language options get a clear ring;
- the closed phone/tablet sidebar is `visibility: hidden; pointer-events: none`
  below 1024px unless `.fi-sidebar-open`, removing 20 invisible Tab stops
  before the page content.

The shared IMS list stylesheet (`ims-shared-pages.css`, reused by IMS office
list pages) carried the same ring resets and received the same focus rules.
FilePond's transparent file input (in the Tab order on image/video generation
and reseller settings) now rings its visible upload root
(`.filepond--root:has(.filepond--browser:focus-visible)`).

Final sweep after all fixes: **5,013 focusable controls at 1440px and 2,507
live controls at 390px — no Tab-reachable control without a visible focus
ring.** (The only remaining programmatic matches are 16 hidden table-cell links
inside mobile record cards, which a real Tab run on a card list confirms are
never Tab stops.)

### 2. Clickable dashboard drilldown cards were mouse-only

`BusinessOverview` (11 `wire:click` cards), `AccountSummaryWidget` and
`ExpenseCategorySummaryWidget` (6 cards each) and `VoucherSummaryWidget`
(9 cards, still tested directly though the Vouchers list now uses its static
KPI strip) rendered clickable stat cards as plain `<div wire:click>` — not in
the Tab order and not activatable by keyboard.

`App\Support\DrilldownStat::attributes()` now adds `role="button"`,
`tabindex="0"` and an Alpine Enter/Space handler that triggers the same click
on the card. The Account Balance anchor keeps its native link semantics and
gets the same visible outline. Keyboard <kbd>Enter</kbd> and <kbd>Space</kbd>
open the drilldown modal, the modal focuses its Close action (now visibly
ringed), <kbd>Esc</kbd> closes it, and focus returns to the card.

### 3. Phone bottom sheets and phone search had no focus management

More, Quick create and Company sheets already had `role="dialog"` and
`aria-modal="true"`, and the phone search overlay focused its input, but Tab
stayed on the bottom bar/page behind the sheet and closing dropped focus to
`<body>`. Added Alpine `x-trap` to the three sheets, and the phone search sheet
now saves its opener, traps Tab inside the search bar, and restores focus to
the search trigger on Escape/Cancel. Opening a More group/item now focuses the
visible Back button, and Back returns focus to the first visible row of the
previous level.

Filament dropdowns (row action menus, profile menu, company switcher) also
closed on Escape after Tab had moved into a menu item without returning focus
to the trigger; a small `dropdown-focus` script finds the trigger by
`aria-controls` and restores focus after the panel closes.

## Interaction checks after the fixes

| Check | Result |
| --- | --- |
| Dashboard stat card Enter / Space | opens the drilldown modal with Close focused |
| Modal Escape | closes and returns focus to the stat card |
| Profile menu Enter / Escape | opens menu, closes it, keeps focus on trigger |
| Sidebar cluster Enter | expands submenu, `aria-expanded` updates |
| Global search Escape | closes results, focus stays in the search input |
| Row action menu / filter dropdown Enter / Escape | opens, closes, focus returns to trigger (also after Tab into a menu item) |
| Profile menu Tab into item / Escape | closes dropdown and returns focus to the User menu trigger |
| List search typing + Livewire update | focus and field ring stay on the search input |
| Phone More / Quick create / Company sheet Enter / Escape | focus moves into the sheet (close button), Tab cycles inside, Escape closes and returns focus to the opening button |
| Phone More group Enter / Back | focus moves to the visible Back button; Back returns focus to the previous level's first row |
| Phone search Enter / Tab / Escape | input focused, Tab loops inside the dialog, Escape closes and returns focus to the search trigger |
| Phone Tab order | no closed-sidebar links; skip link → header → page menu/tabs → page content; row call/WhatsApp/Open order/More actions all ringed |
| AI library search/select focus | wrapper shows 2px ring |
| Dark mode search focus | same 2px primary ring |

## 200% zoom results

- **0 pages** had page-level horizontal overflow, **0 failed loads** and **all
  92 pages returned 200** at 640×512, 720×500 and 960×600 CSS px.
- No clipped text or actions at 640/720 once page entrance transitions
  finished.
- The only horizontal scrollers are intentional: the wide report matrix on
  `/admin/reports/reports`, the Orders status tab strip and the Logs tab strip
  (tab strips scroll sideways). At 960px (tablet-width, 1920px screen at 200%)
  the generic list tables keep their table layout and scroll horizontally
  inside the table card; below 768px (including 640 and 720, i.e. 1280/1440
  screens at 200%) every `.zz-list-page` list switches to record cards, so
  those widths have no table scroll.
- 720×500 screenshots (2× DPR) show the 200% layout of Dashboard, Products,
  Orders, Logs and Supplier Report in `screenshots/zoom200-*.png`.

## Screenshots

| File | What it shows |
| --- | --- |
| `desktop-dashboard-stat-focus.png` | Dashboard "Today Sales" stat card with keyboard focus ring |
| `desktop-dashboard-stat-modal.png` | Enter-opened drilldown modal with ringed Close button |
| `desktop-sidebar-focus.png` | Active sidebar link outlined on keyboard focus |
| `desktop-products-search-focus.png` | List search field with focus ring |
| `desktop-products-tab-focus.png` | Status tab focus ring (inactive tab) |
| `desktop-products-action-focus.png` | Header action button focus ring ("Trash (0)") |
| `desktop-products-row-menu-focus.png` | Row action "⋯" trigger focus ring |
| `desktop-logs-tab-focus.png` | Logs tab focus ring |
| `desktop-accounts-stat-focus.png` | Accounts summary card focus ring |
| `desktop-select-focus.png` | Filament select field focus ring |
| `desktop-dark-search-focus.png` | Dark mode list search focus ring |
| `phone-bottom-nav-focus.png` | Phone More tab focus ring |
| `phone-more-sheet-focus.png` | More sheet opened from keyboard, focus on Close |
| `phone-quick-sheet-focus.png` | Quick create sheet opened from keyboard, focus on Close |
| `phone-search-focus.png` | Phone search overlay with input focus ring |
| `phone-orders-tab-focus.png` | Phone Orders status tab focus ring |
| `phone-orders-contact-focus.png` | Phone row Call/WhatsApp focus ring |
| `zoom200-dashboard.png` | 1440×1000 @ 200%: Dashboard |
| `zoom200-products.png` | 1440×1000 @ 200%: Products record cards, no sideways scroll |
| `zoom200-orders.png` | 1440×1000 @ 200%: Orders cards + scrollable tab strip |
| `zoom200-logs.png` | 1440×1000 @ 200%: Logs |
| `zoom200-supplier-report.png` | 1440×1000 @ 200%: Supplier Report dossier |

## Tests

- New `tests/Feature/KeyboardFocusTest.php` — 4 tests, 60 assertions: shared
  drilldown-stat attributes, rendered keyboard-button attributes on all four
  stat widgets, admin + IMS focus-ring CSS selectors (including FilePond and
  hidden closed-sidebar rules), sheet `x-trap`, More level focus and phone
  search focus restore/Tab trap, dropdown-focus script.
- Related run: `KeyboardFocusTest`, `BusinessOverviewLayoutTest`,
  `DashboardSummaryCardsTest`, `DashboardDrilldownTest`,
  `DashboardChartLanguageTest`, `LimitedRoleLayoutTest`,
  `AdminBottomNavigationTest`, `AdminNavigationClustersTest` — **65 passed
  (629 assertions)**.
- Browser audit: 92 pages × 1440/390 keyboard sweep + keyboard interaction
  checks; 92 pages × 640/720/960 zoom checks.
- `npm run build` (admin + IMS theme CSS rebuilt; builds are not tracked).

## What did not change

Permissions, company scope, routes/redirects, queries, money formatting, Tier A
KPI definitions, report calculations, voucher workflow, order view/action dock
and translation strings. Focus rings only appear on keyboard focus; resting
layouts, spacing and colours are unchanged. The UI of 200% zoom was not
re-laid-out; existing responsive layouts were verified.
