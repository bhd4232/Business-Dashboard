# Rules every agent follows (read before starting)

Repo: `D:\Projects\code\Business-Dashboard-main` (Laravel ERP + `ims-app/`, Kotlin + Jetpack Compose).

1. **Read first, in this order:** `CLAUDE.md` (every rule applies), `docs/mobile-app/CONTEXT.md`, `docs/mobile-app/DESIGN.md` (§9 Soft Bento for the CEO/Staff side, §10 Fin look for the investor side), `docs/mobile-app/COMMAND-CENTER-PLAN.md`, and your own task file.
2. **Don't invent rules.** The ERP already does all of this on the web. Read the Filament Resource/Page and its Service first, then reuse that same service and the same permission. Never write a new money formula, status flow or validation in the app.
3. **Every new endpoint** goes under `/api/v1/app/office/*` with `AuthenticateMobileApp:office`. Each one needs a feature test covering: 403 without the permission, no data from another company, and the happy path. Put the test in `tests/Feature/Api/`.
4. **Strings in both languages.** Server: `lang/en.json` + `lang/bn.json`. App: `res/values/strings.xml` + `res/values-bn/strings.xml`. Help text goes in an ⓘ icon, never as grey text.
5. **Deletes** follow `docs/rules/delete-and-trash.md`. Company-owned models use `BelongsToCompany`.
6. **Build once.** Write all the server code and its tests and run them with `--filter`. Then write all the app screens. Then run `cd ims-app; .\gradlew.bat assembleDebug` once, and fix every compile error in one pass before building again.
7. **Tests:** only `php artisan test --filter=...`, never `--env`, never a seeder, `migrate:fresh` or `demo:refresh`. At the end, run `--filter=TranslationParity`, `--filter=ImsAppStringsParity` and `--filter=InfoTip`.
8. **Before committing:** add an entry to `CHANGELOG.md` under `## [Unreleased]`, add an `UPDATE_NOTES.md` entry ending with the commit status line, update `docs/mobile-app/TRD.md` (endpoints) and `docs/codebase-map/*.md`.
9. **Git:** commit and push only on your own branch. Never push to `main`. No force, rebase or amend. If a push is rejected: fetch, then do a normal merge. If you are not sure how to resolve a conflict, run `git merge --abort` and ask.
10. **Never save anything from this project to Claude memory.** Never type a password, OTP or key yourself. Never create records by hand in the real database.
11. **Look:** the CEO/Staff side uses the Soft Minimalist + Bento + Liquid Glass look (`SoftBento.kt`, `StaffLook` for Staff pages). If you have a phone, compare your screenshot with `docs/mobile-app/references/final-ceo-home-lime.webp`.
12. **Report at the end, in short Bangla:** what was done, what was tested, what is left.
