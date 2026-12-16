# Screen zoom QA — 90% / 95% crops

Owner rule (2026-11-13): the 320px phone screen uses **90% zoom**; every other
phone screen uses **95%**. Screen crops carry the zoom; review boards stay at
100%. Production app-wide zoom is **not applied** because it would also scale
the frozen Order view action dock and needs an explicit owner exception.

## Deliverables

- `index.html` — 100% review board (images shown at their native crop sizes).
- `review-board.png` — screenshot of the review board at 100%.
- `screenshots/` — 12 app crops:
  - 320×721 viewport rendered at `deviceScaleFactor 0.9` → **288×649 px**
    (`320-90-*.png` x 6).
  - 390×802 viewport rendered at `deviceScaleFactor 0.95` → **371×762 px**
    (`390-95-*.png` x 6).

Both phone sizes cover the same six scenes: universal search with recent
searches, search results with full navigation paths, More sheet, company
switcher sheet, a persistent toast/notification, and the Order view action dock.

## Checks

- Crop pixel sizes match the zoom rule exactly (288×649 and 371×762).
- Screenshots show no clipped dock, search overlay, sheet, toast or safe-area
  control at either zoom level.
- A separate CSS-zoom probe (`html { zoom: 0.9 }` at 320 and `zoom: 0.95` at
  390) on the Order view dock, dashboard, search, More sheet and toast found
  **0 clipped fixed/sticky elements** and `scrollWidth == innerWidth` at both
  levels.
- Order view dock remains 100% of the viewport width at the bottom; its height
  is 66.7px unzoomed and scales cleanly under CSS zoom.
