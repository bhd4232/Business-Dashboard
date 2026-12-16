# QA matrix edge checks — All Companies, app upgrade notice, 320px phone

Production screenshots and notes from `feature/erp-pages-pilot` (2026-12-16).
This pass covers the remaining edge rows of the QA matrix on the admin panel:
**App upgrade notice**, **All Companies (super admin)** and the **320px phone**
edge cases (bottom navigation, company switcher, sheets, empty list, settings
heroes).

## What was checked

### App upgrade notice

- Desktop 1440px: notice is a 384px bottom-right card, shows the ready version,
  **Upgrade** opens the existing Upgrade App confirmation modal (available
  version + warning + Not now / Upgrade App), Not now/Escape closes it, **Later**
  hides the notice until the next page load, and the profile menu **Upgrade App**
  row still opens the modal as fallback.
- Phone 390px and 320px: compact bar above the bottom navigation with
  safe-area-aware bottom offset; fits inside the viewport with no clipped text
  or actions; dark mode shows the dark tokens.
- Dirty-form stacking on a phone: one-button save bar (edit page) and the
  two-button create bar (Create + Save and create another) were measured against
  the notice, the bottom navigation and an open Upgrade modal.
- Sheets/search/modal layering: notice and save bar must sit below the phone
  bottom sheets, scrim, phone search sheet and Filament modals so they never
  intercept a click.

### All Companies (super admin)

- Switched to All Companies through the top-bar company switcher (desktop) and
  the bottom phone company sheet; **All Companies** is marked Current in both.
- All **92 admin pages** were loaded under All Companies at 1440px and 390px
  (184 visits): HTTP status, redirects, console/page errors and page-level
  horizontal overflow.
- Dashboard checked after its lazy widgets load: all 12 Business Overview
  cards, the six-month chart, Top performers and the alert widgets render and
  show the combined figures.
- Pages that belong to one company were checked for a usable prompt rather than
  an exception: **Agent Desk** and **Support chat** settings.

### 320px phone edge checks

- All **92 admin pages** at 320×700: HTTP status, console/page errors,
  page-level horizontal overflow, visible elements crossing the viewport edge
  and inner horizontal scrollers.
- Bottom navigation: 50px company/quick-create circles remain equal at 320px,
  dock fits the screen, inactive tab labels collapse into icons by design (active
  tab + More keep labels); Order view keeps its unchanged bottom action dock.
- Sheets and chrome at 320px: More, Quick create, Company switcher, phone
  search, profile menu, toast/upgrade notice, dirty save bars and a Modal opened
  from the notice while a create form is dirty.
- Empty list state: Customer Risk Reviews and Storefront Complaints (and a
  filtered Products list) at 320/390, plus a filtered-empty search.
- Settings pages at 320px: SMS Dashboard, Release Notes, Backups hero/badges
  and infolist status badges.

## Findings fixed

### 1. Upgrade notice covered the create-page save bar and intercepted modals/sheets

- On a create page the dirty save bar has two buttons (104px tall) while the
  notice moved up for only the one-button bar (48px), so the notice overlapped
  the save bar by 32px at 390px (and at 320px). Added a stacking rule for the
  two-button bar: notice bottom is `13.25rem` (9.75rem + 3.5rem for the second
  button and gap), leaving a 24px gap above the save bar at both widths.
- The notice (`z-index: 44`) and floating save bar (`45`) sat above Filament
  modals (`z-index: 40`), the bottom-sheet scrim (`35`) and bottom sheets
  (`40`). At 320px the notice covered the modal's **Not now** button and
  intercepted clicks; on sheet pages the notice/save bar could float above an
  open sheet. Lowered them to `z-index: 33` (notice) and `34` (save bar) — above
  the bottom navigation (`20`), below scrim `35`, sheets/modals `40` and phone
  search `95`.
- The notice's Upgrade and Later buttons had only the browser default focus
  outline; they now get the shared 2px primary focus ring.

### 2. All Companies broke two single-company pages

- **Support chat** (`/admin/crm/support-chat-settings`) threw a 500 TypeError in
  `SupportChatSettingsService::all()` because the All Companies context returns
  no single company. **Agent Desk** (`/admin/crm/agent-desk`) returned a raw
  409 Conflict exception from `abort_if($company === null, 409)`.
- Both pages now follow the same pattern as Reseller settings / Investor portal
  settings: when All Companies is active they render a clear "Select a company
  first" empty state with a one-line explanation, hide the Publish action and
  form controls, and guard save/test actions (404/ignored) if called without a
  company. Two new strings were added in English and Bangla:
  "Choose a company first: support chat settings belong to one company." and
  "Choose a company first: the sales agent belongs to one company."
- After the fix both pages return 200 with the empty state at 1440px and
  390px; the other 90 pages already loaded cleanly under All Companies.

### 3. 320px empty-list, settings hero and badge clipping

- **Empty list on a phone:** the table's empty state participated in the
  list-page flex layout as a normal item, squeezing the search field to 28px on
  Customer Risk Reviews and Storefront Complaints (filter button floating next
  to the empty icon, search icon stranded at the edge). The empty state is now a
  full-width card after the status tabs (`order: 6; flex: 0 0 100%`), so the
  search field stays full-width (250px at 320) and the empty state reads as a
  card. This also fixes filtered-to-empty lists (Products search with no rows).
- **Settings hero overflow:** `.zz-set-shell` was an auto-track grid, so the
  SMS Dashboard hero grew to 329px and Release Notes to 892px inside the 288px
  content column and was clipped by the shell. `.zz-set-shell` now uses
  `grid-template-columns: minmax(0, 1fr)` with `min-width: 0` children; both
  heroes fit 288px and wrap their descriptions/chips.
- **Backups encryption badge:** the long infolist status badge
  ("Off: nothing is uploaded until BACKUP_ENCRYPTION_KEY is set") was nowrap and
  clipped (390px wide inside a 260px column). Infolist badges on settings pages
  now wrap inside their column.
- **Release Notes section-header badge:** "Awaiting your approval" was
  ellipsized to "Awaiting your a…" at 320px. On ≤480px settings section headers
  can wrap, the after-header slot keeps its width, and its badge shows the full
  label on its own line.

## Verified behavior

| Check | Result |
| --- | --- |
| Notice visible on load with version; width ≤ 384px desktop | yes (384×78 at bottom-right) |
| Upgrade opens confirmation modal; Not now closes; Later hides notice | pass; profile menu fallback also opens the modal |
| Phone notice above bottom nav at 390/320 | 16–20px gap, no overlap, no text clipping |
| Dirty edit bar (one button) vs notice vs nav at 390/320 | 24px gap notice→bar, 16px bar→nav |
| Dirty create bar (two buttons) vs notice vs nav at 390/320 | fixed; 24px gap notice→bar, no overlap |
| Modal + notice + two-button bar at 320 | modal on top, Not now clickable, notice/save behind scrim |
| More / Quick create / Company sheet with notice visible at 320 | sheets/scrim above notice/save; sheet buttons hit-test to sheet; close hit works |
| All Companies company sheet at 320 | All Companies Current + check, search filters companies, label "Switch company: All Companies" |
| All Companies 92-page crawl 1440/390 | all 200, no redirects, no console errors, no page overflow |
| All Companies dashboard after lazy load | 12 Business Overview cards + chart + performers + alerts |
| Agent Desk / Support chat under All Companies | 200 with "Select a company first" prompt; no Publish / form controls |
| 320px 92-page crawl | 92/92 page 200, 0 page overflow, 0 console errors |
| 320 bottom nav | dock fits 8..312px; company and quick-create both 50×50; Order view dock intact 320×67 |
| 320 profile menu | panel 224px wide inside viewport; all rows + language switch fit |
| 320 empty list | search 250px, empty state 288×122 card, tabs scrollable |
| 320 settings SMS / Release Notes / Backups | shell/hero 288px; badges wrap with no ellipsis |

Intentional/unchanged: status tab strips scroll horizontally at 320/390 (same
design as wider phones), and Production app-wide 90/95% screen zoom remains an
open owner decision (not applied here).

## Screenshots

| File | What it shows |
| --- | --- |
| `desktop-upgrade-notice.png` | Desktop 1440 notice bottom-right with version and actions |
| `desktop-upgrade-modal.png` | Upgrade App confirmation modal with Not now / Upgrade App |
| `phone-390-upgrade-notice.png` | Phone notice above the bottom navigation |
| `phone-390-upgrade-stacked-create.png` | Create page dirty bar (2 buttons) with notice stacked above |
| `phone-390-upgrade-modal-stacked.png` | Upgrade modal open over the dirty create page |
| `phone-390-upgrade-notice-dark.png` | Notice in dark mode |
| `phone-320-dashboard.png` | 320px dashboard with notice, dock and collapsed labels |
| `phone-320-more-sheet.png` | More sheet above scrim/notice at 320 |
| `phone-320-profile-menu.png` | Profile menu fitting inside 320px |
| `phone-320-upgrade-stacked-create.png` | 320px create page stacking (notice above 2-button bar) |
| `phone-320-upgrade-modal.png` | 320px Upgrade modal above notice/save (Not now clickable) |
| `phone-320-order-view.png` | Order view at 320 with unchanged action dock |
| `phone-320-empty-list.png` | Customer Risk Reviews empty state card + full-width search |
| `phone-320-release-notes.png` | Release Notes hero fits 320px, full approval badge |
| `phone-320-backup-badge.png` | Backups status badge wrapping inside its column |
| `phone-320-company-sheet-all-companies.png` | Company sheet with All Companies current at 320 |
| `all-companies-dashboard.png` | 1440 All Companies dashboard after widgets load |
| `all-companies-agent-desk.png` | Agent Desk All Companies empty state (no Publish) |
| `all-companies-support-chat.png` | Support chat All Companies empty state |

## Tests

- New `tests/Feature/AllCompaniesPagesTest.php` — 1 test, 9 assertions: Agent
  Desk and Support chat prompt for a company under All Companies and hide
  their form/action controls.
- `tests/Feature/PageHeaderMobileMenuTest.php` — 10 tests, 46 assertions; adds
  the notice stacking/z-index/focus-ring contract and the 320px empty-list /
  settings-hero / badge CSS contract.
- Combined related run (`AllCompaniesPagesTest`, `PageHeaderMobileMenuTest`,
  `SupportChatTest`, `AgentDeskTest`, `AgentDeskPilotTest`,
  `KeyboardFocusTest`, `TranslationParityTest`) — **52 passed, 40,649
  assertions**.
- Browser audits: 92 All Companies pages × 1440/390; 92 pages × 320px; upgrade
  notice/stacking measurements at 1440/390/320; interaction checks on sheets,
  company switcher, profile, search and modal.
- `NODE_OPTIONS=--max-old-space-size=4096 npm run build`.

## What did not change

Permissions, company scope rules, routes/redirects, upgrade flow/POST,
polling loop, queries, money definitions, Tier A KPIs, order action dock,
workflows and existing translations. No global screen zoom was added.
