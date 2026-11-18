# App upgrade — floating bottom notice

Static HTML design for the app-upgrade notice. No production code is changed
here.

## What to open

- `index.html` — design board
- `app-upgrade-board.png` — full review board
- `app-upgrade-desktop.png` — desktop bottom-right notice
- `app-upgrade-mobile.png` — phone notice above bottom navigation
- `app-upgrade-states.png` — available, upgrading, dark mode

## Pattern

- Shown only when a newer deployment is ready.
- Desktop: bottom-right card, 384px max-width.
- Phone: compact bar above the bottom navigation, safe-area aware.
- Dirty form: stacks above the existing floating save bar; the save bar keeps
  priority.
- Upgrade opens the existing confirmation modal; Later/close dismisses the
  notice until the next page load.
- The profile-menu **Upgrade App** row stays as a fallback.
- Uses the existing `data-zz-app-upgrade-action` hook and updater JS; no second
  polling loop.
