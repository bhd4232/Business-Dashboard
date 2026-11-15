# Bottom navigation — twelve design directions

Static HTML design for the **global phone bottom bar**. The order view's
separate action dock is not part of this redesign.

B (floating dock) is the current selected direction. D–L are additional
explorations.

## A/B/C — first board

- `index.html` / `bottom-nav-board.png`
- A: full-width, soft active pill, raised `+`
- B: floating dock (selected)
- C: minimal indicator

## D/E/F — second board

- `more-styles.html` / `bottom-nav-more-board.png`
- D: notch bar
- E: morphing active tab
- F: split floating islands

## G/H/I — third board

- `more-styles-2.html` / `bottom-nav-more2-board.png`
- G: wide Create command pill
- H: asymmetric dock + right FAB
- I: curved arc shelf

## J/K/L — fourth board

- `more-styles-3.html` / `bottom-nav-more3-board.png`
- J: current-section pill + command sheet
- K: bento dock
- L: scrollable pill rail

## Common rules

- Five slots: Dashboard, company, quick create, Orders, Products.
- Company name can take two lines; quick-create stays accessible.
- 44px+ touch targets and safe-area padding.
- Quick-create menu opens above the bar.
- Active state is explicit; dark mode follows the shared tokens.
- The order view's Print / Card / Edit / Change status / Action dock is frozen.
