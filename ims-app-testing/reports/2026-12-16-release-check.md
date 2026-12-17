# Release check — 2026-12-16

| | |
|---|---|
| Tester | Gemini |
| Test file | `ims-app-testing/05-RELEASE-CHECK-2026-12-16.md` |
| Phone | Nokia G10, Android 13, 720×1600 (280 dpi) |
| App build | debug APK (`assembleDebug`), `main` @ `ac610bc8`, built 2026-12-16 |
| Screenshots | `ims-app-testing/reports/shots/2026-12-16-release-check/` |

## Bugs found

| Check | Page | What was wrong | Fix file | Screenshot |
|---|---|---|---|---|
| 0 (App launch) | Launch / Sign-in | App crashes immediately on startup (`ZamZam One keeps stopping` — `NoClassDefFoundError: com.zamzamint.ims.R$string` at `ImsAppKt.<clinit>`). Blocked before reaching sign-in. | `fixes/open/CEO-035-app-crashes-on-launch.md` | `reports/shots/2026-12-16-release-check/01-launch-crash.png` |

## Checks not run (blocked by launch crash)

- **A** (CEO Feed post → investor portal) — blocked
- **B** (Website blog post published and listed) — blocked
- **C** (One press of Back) — blocked
- **D** (Duplicate questions and repeated loading) — blocked
- **E** (Investor side quick pass) — blocked
- **F** (Animations still there) — blocked
