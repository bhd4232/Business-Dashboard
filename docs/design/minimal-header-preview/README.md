# Minimal header + bottom navigation

With L+ and the More sheet holding the whole menu, the phone header no longer
needs a hamburger, sidebar button or separate navigation row.

## What to open

- `index.html`
- `minimal-header-board.png`
- `minimal-header-list.png`
- `minimal-header-more.png`
- `minimal-header-detail-320.png`

## Header

- Phone: full vertical company logo at its natural ratio, search icon and
  profile avatar only. Notifications live inside the profile menu.
- The logo is not the favicon and is never square/circle-cropped.
- A back arrow appears only on a detail page.
- No hamburger and no sidebar drawer entry.
- Desktop keeps the sidebar.

## Bottom

- Company favicon (Company Settings, initial fallback) + Dashboard / Orders /
  Products / More + quick-create.
- The company favicon and quick-create are both 54px at 390px and 50px at 320px.
- More opens the hierarchical navigation sheet.
- Company opens the company sheet.
- Order view action dock remains frozen.

## Screen crops

- 320px screen: **90% zoom**; other phone screens: **95% zoom**.
- Review boards stay at 100% so spacing/alignment can be inspected.
- `minimal-header-detail-320.png` is 288x649 from the 320x720 screen (90%);
  the 390px crops are 371x762 (95%).
