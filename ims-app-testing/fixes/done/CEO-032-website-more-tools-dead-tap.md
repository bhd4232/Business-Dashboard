# CEO-032 — Website "More website tools" row does nothing and "Gallery (projects)" is titled "Projects"

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | broken |
| Page | Home → Website |
| Found | 2026-12-13, report `reports/2026-12-13-live-superadmin.md`, section D |
| Sign-in mode | Real |
| Screenshot | `reports/shots/2026-12-13-live-superadmin/10-website.png` |
| Status | fixed |

## What happened

1. Opened `Website` (`10-website.png`).
2. Tapped `More website tools`: nothing happened — the app remained on the `Website` screen with no message or sheet.
3. Tapped `Gallery (projects)`: it opened a screen titled `Projects` (the exact same title used by Investment → `Projects`), which could confuse a user about whether they are in Website Gallery or Investment Projects.

## What was expected

`More website tools` should open the extra tools list or explain what is on the website admin panel; `Gallery (projects)` should keep the title `Gallery` / `Project gallery`.

## Why it matters

A visible menu row with a chevron (`>`) that does nothing on tap feels broken.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on: 2026-12-13
- Branch / commit: `feature/ims-app-ceo-028-034` (see the commit on this branch)
- What changed: "More website tools" opens its own page with the other tools (it opened in place, below the fold under the bottom bar, so it looked dead). The website projects list is titled "Gallery".
- Files: app `WebsiteWorkScreens.kt` (`WebMoreToolsScreen`), `WebsiteScreens.kt`, `MainActivity.kt` (route `web/more-tools`), strings
- How it was checked: On the live phone (look only): the page opens with Unfinished forms, Stock desk, Blog comments, Website content, Website settings, Staff sheets; Gallery opens titled "Gallery".
