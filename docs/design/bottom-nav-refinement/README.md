# Bottom navigation — B+ / L+ refinement

Refinements of the two directions the owner liked: B (floating dock) and L
(scroll rail).

## What to open

- `index.html` — 4 phones: B+ and L+ at 390px and 320px
- `bottom-nav-refinement-board.png` — review board
- `bottom-nav-b-plus-390.png` / `bottom-nav-b-plus-320.png`
- `bottom-nav-l-plus-390.png` / `bottom-nav-l-plus-320.png`

## B+ — adaptive floating dock

- Keeps B's floating shell and centred quick-create.
- Removes the long company name from the bar; the current company favicon +
  green dot opens the company switcher.
- The company favicon and quick-create use the same diameter: 54px at 390px,
  50px at 320px.
- At 390px all labels show; under 360px only the active label stays, the rest
  become icons with aria-labels/tooltips.
- Quick-create opens a bottom sheet instead of a popover that can clip.

## L+ — four fixed tabs + More

- No horizontal scrolling and no hidden destinations.
- Four fixed tabs: Dashboard, Orders, Products, More.
- More opens a sheet with Company, Reports and Settings.
- Company switch stays in the bottom dock as the current company favicon
  (initial fallback), the same diameter as quick-create.
- Quick-create stays as the fixed FAB at the right.
- At 320px inactive labels hide; active tab and More stay labelled.

Both use the same floating shell, safe-area padding, 44px targets and active
state. The order view action dock is untouched.

## Screen crops

- 320px screen: **90% zoom**; other phone screens: **95% zoom**.
- Review boards stay at 100% so spacing/alignment can be inspected.
- The phone crops are 2x: 320px screens are 576x1064 (90%); 390px screens
  are 741x1180 (95%).
