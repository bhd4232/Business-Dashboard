# App errors — persistent alert state

Static HTML design for how an app error is surfaced without a one-off toast.

## What to open

- `index.html`
- `error-alert-board.png`
- `error-alert-banner.png`
- `error-alert-profile.png`
- `error-alert-center.png`

## Pattern

- Profile avatar: danger ring + red alert badge (`!` or unread count).
- Profile menu: **App errors** row pinned first, in danger colour, with count.
- Critical error: compact banner below the header; dismissible.
- The profile highlight stays until errors are resolved or acknowledged.
- Error center: per error module/time/status and Retry/Details.
- Error state takes precedence over the app-update ring; unread count still
  visible.
- No generic menu and no toast-only error.
- Bottom company switcher: Company Settings favicon inside a 54px circle
  (50px at 320px), exactly the quick-create diameter; initial fallback.

The order view action dock remains frozen.

## Screen crops

- 320px screen: **90% zoom**; other phone screens: **95% zoom**.
- The 390px crops are 371x762 (95%); this board has no 320 crop, but a
  320px screen would use 90%.
