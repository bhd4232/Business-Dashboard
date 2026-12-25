# Release check — 2026-12-16

| | |
|---|---|
| Tester | Antigravity |
| Test file | `ims-app-testing/05-RELEASE-CHECK-2026-12-16.md` |
| Phone | Nokia G10, Android 13, 720×1600 (280 dpi) |
| App build | debug APK (`assembleDebug`), `main` @ `8b5257d1`, built 2026-12-16 |
| Screenshots | `ims-app-testing/reports/shots/2026-12-16-release-check/` |

## Launch re-check

- Previous launch crash (`CEO-035`) is fixed on `main` @ `8b5257d1`. App installs and opens cleanly to the sign-in screen.

## Bugs found

| Check | Page | What was wrong | Fix file | Screenshot |
|---|---|---|---|---|
| **D.3** | Website → Blog posts | Opening the page 3 times in a row (back and forth) shows a full-screen spinner every time instead of showing the cached list at once. | `fixes/open/CEO-036-repeated-page-open-shows-spinner.md` | `reports/shots/2026-12-16-release-check/02-blog-posts-repeat-spinner.png` |
| **D.3** | Warehouse → Stock (`Inventory & Stock`) | Same: opening 3 times in a row shows a full-screen spinner every time instead of the list at once. | `fixes/open/CEO-036-repeated-page-open-shows-spinner.md` | `reports/shots/2026-12-16-release-check/03-stock-repeat-spinner.png` |
| **D.3** | Staff → Orders (`Orders & sales`) | Same: opening 3 times in a row shows a full-screen spinner every time instead of the list at once. | `fixes/open/CEO-036-repeated-page-open-shows-spinner.md` | `reports/shots/2026-12-16-release-check/04-orders-repeat-spinner.png` |
| **D.3 / E** | Investor → Analytics | Reopening Analytics in the same session also shows a full-screen spinner before displaying data. | `fixes/open/CEO-036-repeated-page-open-shows-spinner.md` | `reports/shots/2026-12-16-release-check/05-investor-analytics-repeat-spinner.png` |

## Passed checks

- **A** (CEO Feed post → investor portal): `Tasneem Knitting industry` picked first with `Investors who will see it: 5` (list ordered 5, 1, 0, 0). Posted `TEST - please ignore (2026-12-16)` after owner confirmation; visible immediately in the Investor account's `Feed` and `Notifications`. *(Web `/investor` portal not checked — no URL given; test feed post remains to be deleted from the website.)*
- **B** (Website blog post): On `Noor Solar Energy` (`noorsolaren.com`), `+ New` did not re-ask the company/website. Published post appeared under **Latest** and live on `noorsolaren.com/blog`. Draft post showed `"Saved as a draft. The website shows it once "Published" is turned on."` and `"Draft · not on the website"`. Both test blog posts were deleted (type-to-confirm).
- **C** (One press of Back): All 10 tested pages exited on 1 press of Back (`Approvals`, `Notifications`, `Investment → Investors → investor`, `Warehouse → Imports → import`, `Website → Blog posts → post`, `E-mail`, `Orders`, `Stock`, `Profile`, `Investor Feed`).
- **D.1 & D.2**: `Products → New product`, `Website settings`, and `Staff sheets → New` did not re-ask the company/website. Quick search typing in `Blog posts`, `Stock`, and `Orders` filtered smoothly without full-screen spinner flashes.
- **E** (Investor quick pass): `Home`, `Analytics`, `Projects`, `Activity`, `More / My details`, `Feed`, and `Notifications` all loaded without errors and exited on 1 press of Back.
- **F** (Animations): Page transitions, toasts, and bottom-bar tab switches still animate.
