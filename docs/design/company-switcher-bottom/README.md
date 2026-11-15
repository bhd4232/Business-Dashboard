# Company switcher — bottom dock

Static HTML design for keeping the company switcher in the bottom navigation.

## What to open

- `index.html`
- `company-switcher-board.png`
- `company-switcher-b-plus.png`
- `company-switcher-l-plus.png`
- `company-switcher-l-plus-320.png`

## Pattern

- B+: the current company favicon replaces the old building icon in the dock.
- L+: the current company favicon sits at the left of the four-tab rail.
- The source is the **favicon uploaded in Company Settings**
  (`CompanySettingsService::faviconUrl()`); fall back to the initial only when
  no favicon is set. Keep the green status dot.
- The company circle and quick-create circle are the same diameter: 54px at
  390px and 50px at 320px.
- Tap opens a **company sheet above the dock**: search, All Companies (super
  admin), current company check, other companies. Sheet rows use each company's
  favicon when set, otherwise its initial.
- The dock stays visible; the page is dimmed.
- At 320px inactive tab labels collapse; the company button stays 50px.
- No company switcher in the top bar.
- The header logo is separate: full vertical company logo at its natural ratio,
  never the favicon or a square/circle crop.
- The HTML preview uses a placeholder Z favicon; production reads the uploaded
  Company Settings favicon. Keep both circles on one shared size token.

## Screen crops

- 320px screen: **90% zoom**; other phone screens: **95% zoom**.
- Review boards stay at 100% so spacing/alignment can be inspected.
- `company-switcher-l-plus-320.png` is 288x649 from the 320x720 screen (90%);
  the 390px crops are 371x762 (95%).
