# QA matrix — remaining checks (2026-12-16)

Covers the last unchecked QA matrix rows after the All Companies, upgrade
notice, 320px, keyboard and 200% zoom audits:

1. Universal search — deep paths, recent searches, keyboard, click navigation,
   grouped record results and app-error entry points.
2. App errors — avatar ring/badge, pinned profile row, error center, clearing
   the alert, Bangla/dark, and the compact dismissible banner below the header.
3. One-row and 100+ row lists — selection, select-all across pages, bulk-action
   modal, confirm/delete, pagination and load timing.
4. Screen zoom crops — separate folder `docs/design/screen-zoom-qa/`.

## What changed

### Universal search (`phone-search-trigger.blade.php`, `QuickSearchController.php`)

- Every page result now carries its **full navigation path** under the title:
  `Sales · Orders`, `Purchasing · Supplier Orders`,
  `Inventory · Products`, `CRM · Agent Desk`, etc. Records also show their
  section before the record meta: `Sales · Orders · Rahim Uddin · completed`,
  `Sales · Customers · 01700000001`, `Inventory · Products · SKU · Stock: 4`.
  The title attribute keeps the full path when the row is truncated.
- **Recent searches** are stored in `localStorage` (`zz-phone-search-recent`,
  last 5, case-insensitive de-dupe) when a result is opened or Enter is pressed.
  Opening the search with an empty field lists them, `Clear` removes them, and
  tapping one re-runs the search. The results card stays hidden when empty
  instead of rendering an empty bordered box.
- Keyboard: `ArrowDown` / `ArrowUp` move through results and recents, `Enter`
  on the field opens the first result, Tab stays trapped in the bar and
  Escape/Cancel closes and returns focus to the search trigger.
- Result clicks now navigate explicitly (`preventDefault` + `location.href`
  after remembering the query), including Ctrl/Cmd/Shift-click in a new tab.
  (In this dev copy an available app update still intentionally gates admin
  navigation through the existing upgrade dialog; the search itself opens and
  closes without navigation.)
- New string: **Recent searches** (en: `Recent searches`, bn:
  `সাম্প্রতিক অনুসন্ধান`).

### App errors (`app-error-banner.blade.php`, `AdminPanelProvider.php`, profile state)

- Added the missing compact **persistent alert banner** at `CONTENT_START`
  (below the header) for super admins when `deployment_errors` has open rows:
  `App errors need attention` + count badge, latest error message (truncated),
  **View errors** link to the Deployment Errors log, and a close button.
- Dismissing hides the banner for the browser session and stores the error
  count in `sessionStorage` (`zz-app-error-banner-dismissed`); a higher error
  count brings it back, and the profile ring/badge stays until errors are
  resolved. Hiding the banner never hides the profile highlight.
- Checked with 1 real deployment error on the dev copy:
  - 1440, 390 and 320: banner fits (`358px` / `288px` inner width), no page
    overflow, header/breadcrumb pushed down cleanly; dark and Bangla fit.
  - Profile avatar has `zz-profile-has-errors` danger ring + unread badge and
    the profile menu pins **App errors 1** above notifications.
  - The error center lists the error with **Copy Log / View / Delete** and one
    phone card; deleting it on the isolated copy cleared the avatar ring and
    removed the pinned row (`data-errors="0"`).
  - Per-error **Retry / Details** remains future work per rollout plan §3.11
    (`DeploymentError` has no retry contract yet); the browser audit confirms
    the implemented ring, row, error center and new banner.
- New strings: **App errors need attention** (`অ্যাপ ত্রুটি দেখা দিয়েছে`) and
  **View errors** (`ত্রুটি দেখুন`).

### One row / 100+ rows and bulk actions

Audited against an isolated SQLite copy (`/tmp/opencode/qa100.sqlite`, served
on port 8001) so no real data was changed:

- **One row:** Deployment Errors list with 1 row at 1440 and 390 selects
  cleanly (`1 record selected`, no `Select all 1` noise) and shows the bulk
  actions trigger (text on desktop, icon-only `title="Bulk actions"` on phone).
  One Order was selected on 390 and moved to trash end-to-end: menu → bottom
  sheet modal → typed `DELETE` → success `Selected orders moved to trash`, rows
  dropped from 11 to 10 with no page overflow or console errors.
- **126 rows (Customers):** the list paginated across 13 pages; selecting one
  row showed `1 record selected / Select all 126`; **Select all 126** selected
  across pages; the bulk delete modal asked for the word `DELETE`; confirming
  moved all 126 to Trash in ~2.6s and the reloaded list showed the real empty
  state. No overflow at 1440.
- **138 rows (Products):** 10 rows/page over 14 pages; warm load ~2.0–2.4s in
  the local sandbox; selecting one row shows `Select all 138`.
- Custom phone cards that replace table rows (**Products, Customers, Offers,
  Resellers**, etc.) hid Filament's selection checkbox with the other cells at
  the time of this audit, so bulk actions on those pages remained desktop-only.
  **Follow-up (2026-12-16):** fixed for all 31 bulk-enabled phone-card list
  pages — the selection checkbox sits in a leading column beside each card and
  Select all/bulk actions work at 320/390; see
  `docs/design/phone-bulk-actions/` and `PhoneCardBulkSelectionTest`.

## Tests

- `QuickSearchTest`: 5 passed (17 assertions) — added full navigation path /
  record section test and recent-search overlay test.
- `AdminBottomNavigationTest`: 20 passed — added banner assertions and
  "no banner when no error is open".
- `TranslationParityTest`: 2 passed; combined targeted run with
  `KeyboardFocusTest` and `PageHeaderMobileMenuTest`: **42 passed
  (44,524 assertions)**.
- `npm run build`: passed; `php -l` clean on changed PHP files.

## Screenshots (`screenshots/`)

- `search-recent-390.png`, `search-deep-paths-390.png`,
  `search-record-paths-390.png`
- `profile-app-errors-390.png`, `error-center-one-row-390.png`,
  `one-row-selected-390.png`, `one-row-selected-1440.png`
- `app-error-banner-390.png`, `app-error-banner-1440.png`,
  `app-error-banner-dark-390.png`, `app-error-banner-bn-390.png`
- `bulk-actions-menu-390.png`, `bulk-one-order-confirm-390.png`,
  `bulk-one-order-filled-390.png`, `bulk-one-order-after-390.png`
- `bulk-126-customers-one-selected-1440.png`,
  `bulk-126-customers-all-selected-1440.png`,
  `bulk-126-customers-confirm-modal-1440.png`,
  `bulk-126-customers-after-delete-1440.png`
- `products-138-pagination-1440.png`

Screen zoom crops and the 100% review board live in
`docs/design/screen-zoom-qa/`.
