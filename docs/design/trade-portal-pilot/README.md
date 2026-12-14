# Trade portal batch

The Trade Portal at `/trade` is the last portal in the rollout. It already had
its own approved phone-first shell (home, bottom tab bar, cash book, reports,
LC papers and the navy sign-in side), so this batch leaves those definitions
alone and brings the reused Filament lists, headers and pop-ups into the same
language. Numbers, filters, permissions, routes and stored values are
unchanged.

## What changed

- **The top menu fits at 1024–1279px.** At that width the English menu ended
  under the বাংলা/English switch: “Setup” was covered. The menu now takes its
  own row under the brand on small laptops and tablets, so every page name and
  the language switch stay visible. At 1280px and up it is still one row.
- **Desk lists carry the ink rail.** Sales, Stock, Dues, LC files, Goods in,
  Serial numbers and Cash and bank accounts now have a cool header rail with
  small tracked labels, hairline rows, a 2px brand edge on the first column and
  a warm hover/focus wash with a 3px brand bar on rows that open a record. Each
  list gets a quiet identity mark in the first cell (buyer, item, LC, truck,
  wallet or QR), so the table does not read as a generic Filament grid.
- **Row actions are soft pills.** View, Edit, Correct count, Received money and
  the other row actions sit as quiet rounded buttons in the rail instead of
  naked links.
- **Phone list controls are tidier.** The mobile sort control is one compact
  pill under the search box instead of a full-width form with a stray “-”
  select. The “0” badge over the filter funnel is gone (the active-filter chips
  still show what is on), and the duplicated “page menu” hamburger in the navy
  header is removed — every header action is already a visible button.
- **Empty lists are real cards.** Each list now has its own icon and, for Dues
  and Goods in, a one-line explanation. On a phone the empty state sits on its
  own white card; on a desk table the empty column header is hidden. New
  Bangla strings are added for the two explanations.
- **Phone pop-ups rise from the bottom.** Action forms (move money, receive
  money, correct count, cancel challan, move LC stage) are bottom sheets with a
  grab handle on phones instead of small centred boxes. The actions and their
  fields are unchanged.
- **The sign-in band spans the tablet.** At 768px the navy band was only as wide
  as its text (about 520px), leaving white strips either side. It now runs edge
  to edge, with the form card overlapping it as on a phone.

## Pages covered

Trade Portal: Home, Sales (list, create, view, print), Stock (list, create,
edit, correct count), Dues and Receive money, Cash book and its four actions,
Balance sheet, Reports and every report page, Goods in (list, create), LC files
(list, create, view, edit, landed cost, papers), Serial numbers, Cash and bank
accounts (list, create, edit), Bring in old data, Business profile, the phone
Menu sheet and the sign-in page. The theme and shell are shared by every page.

## Responsive

- 360px and 390px: one card per record, compact sort pill, full-width bottom
  sheet pop-ups, no sideways page scroll.
- 768px: the desk rail and tables fit; the bottom tab bar stays; the sign-in
  band is full width.
- 1024px and 1279px: the menu moves to a second row; tables show the identity
  mark and soft row actions; nothing is clipped.
- 1280px and 1440px: one-line menu and the full ink-rail table.
- Bangla was checked at 1024px and 390px (column labels drop the tracked
  uppercase spacing). The panel is light-only by design, so dark mode is not
  part of this portal.

## Verification

- `NODE_OPTIONS=--max-old-space-size=4096 npm run build`.
- All Trade tests: 77 tests, 696 assertions.
- `TranslationParityTest`: 2 tests, 40,262 assertions (the two new
  empty-state strings have Bangla entries). Combined run: 79 tests, 40,958
  assertions.
- Screenshots in `screenshots/`: 1440px Sales (with hover), Stock, Dues, LC
  files, Accounts, Cash book, empty state; 1024px Sales with the two-row menu
  and Stock; 768px Sales and sign-in; 390px Sales, Dues, Stock, Cash book, the
  bottom-sheet action, the Menu sheet and the empty state; Bangla at 1024px
  and 390px. The `before-` files show the covered “Setup”, the generic grids,
  the full-width sort row, the page-menu hamburger, the bare X empty state, the
  centred modal and the narrow 768px sign-in band.

## Known limits

- The create/edit forms keep their long single-page layout; the save buttons
  are at the end of the form, not in a sticky bar. The phone bottom padding
  keeps them clear of the tab bar.
- Native date inputs still show the browser’s date format while the rest of
  the portal uses `14 Dec 2026` / Bangla dates.
- Report pages keep their own print/table layout; this batch covers the list
  rail, not the printed papers.
