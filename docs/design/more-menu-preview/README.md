# L+ More — navigation sheet design

Static HTML design for what happens when the **More** tab in the L+ bottom
navigation is tapped. It is a hierarchical navigation sheet, not a generic
dropdown.

## What to open

- `index.html` — three phone states: More home, Sales submenu, Sales reports sub-submenu
- `more-menu-board.png` — full review board
- `more-menu-level-1.png`
- `more-menu-level-2.png`
- `more-menu-level-3.png`
- `more-menu-dark-company-shade.png` — implemented dark mode with a blue company: icon tiles use that company colour's deep shade

## Behaviour

- More opens a near-full-height sheet above the L+ dock; the scrim dims the
  page but the dock stays visible and More is active.
- Level 1: global search, quick create, and eight large group tiles.
- Level 2: tapping a group drills down to its pages (Sales → Orders,
  Customers, Quotations, Resellers, Payments, Sales reports).
- Level 3: pages with children drill down again (Reports → Sales reports →
  Daily sales, Sales by product, Sales by courier, Discounts & returns).
- The back arrow, breadcrumb, Android back and the More tab all return one
  level. Selecting a leaf page opens it and closes the sheet.
- Search is global at level 1 and scoped at deeper levels.
- No nested popovers and no generic menu bar.

## Responsive / simple

- The sheet uses the same floating shell, radius, type and primary-soft active
  state as the L+ dock.
- Rows are at least 44px; the sheet scrolls internally if a group has more pages.
- On 320px the two-column group grid can become one column; the dock labels
  collapse as in L+.
- The order view's action dock remains frozen.

## Alternative layouts

`alternatives.html` / `more-menu-alt-board.png`:

- `more-menu-n1-split.png` — split pane: groups stay left, pages change right.
- `more-menu-n2-accordion.png` — accordion: groups and sub-groups expand in place.
- `more-menu-n3-command.png` — search-first command palette with full paths.

All three use the L+ dock and keep the order view action dock frozen.

## Implemented dark-mode tile colour

The production More sheet keeps the same layout. In dark mode the icon tile
background is `var(--primary-950)` — the selected company colour's own deep
shade — instead of the old fixed amber tint. Light mode keeps the existing
`var(--primary-50)` tile. The same rule covers quick-create icons, the
bottom-navigation company avatar and the active bottom-navigation icon tile.
Review capture: `more-menu-dark-company-shade.png`.
