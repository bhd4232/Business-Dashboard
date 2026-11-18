# Language switcher — responsive design

Static HTML design for the Bangla / English switch in the ERP header and profile
menu. No production code is changed here.

## What to open

- `index.html` — the design board (desktop, phone, before/after, states)
- `language-switcher-board.png` — full review board
- `language-switcher-desktop.png` — desktop top bar + open profile menu
- `language-switcher-mobile.png` — phone profile sheet
- `language-switcher-states.png` — English active, switching, dark mode

## Pattern

- **≥ 1024px:** compact two-option segmented control in the top bar, before
  notifications and the profile avatar.
- **< 1024px:** no top-bar control; full-width two-option segmented control in
  the profile menu/sheet.
- Both languages stay visible. The active option has a check and uses the
  primary-soft surface; colour is not the only signal.
- Phone options are at least 44px high; desktop options are 36px.
- Switching disables both options and shows a small spinner until reload.
- `role="group"`, `aria-label="Language"`, `aria-pressed` and a visible focus
  ring are part of the component.
- Bangla and English labels must fit without layout shift; dark mode uses the
  same tokens.

## Production plan

1. Extract a shared `language-switch` Blade component.
2. Keep the existing language route and locale middleware.
3. Put the compact control in the admin top bar at ≥1024px.
4. Put the full-width control inside the profile menu below 1024px.
5. Add browser checks at 320 / 375 / 768 / 1024 / 1440px, both locales, dark mode.
