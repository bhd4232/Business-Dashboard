# Task G (new Claude session per phase): the Manager portal in the app

> Owner request 2026-12-11 (Bangla). The planning session wrote this file and does not code. You build **one phase** of `docs/mobile-app/MANAGER-PORTAL-PLAN.md`: the phase named in the message that started you (M1, M2, M3, M4 or M5). Do not start the next phase.

## Start

1. Work in your own worktree. Branch `feature/ims-app-manager-portal`:
   - **M1:** `git fetch origin`, then `git switch -c feature/ims-app-manager-portal origin/feature/ims-app-manager-plan` (if your worktree cannot switch, `git worktree add ../bd-manager-portal -b feature/ims-app-manager-portal origin/feature/ims-app-manager-plan` and work in `D:\Projects\code\bd-manager-portal`).
   - **M2–M5:** `git fetch origin`, then check out `origin/feature/ims-app-manager-portal` on the local branch `feature/ims-app-manager-portal` (the previous phase is pushed there). If the previous phase is not on that branch, stop and say so.
   - Never work in `D:\Projects\code\Business-Dashboard-main` itself: other sessions use that folder.
2. If `vendor/` is missing, run `composer install`. If `ims-app/local.properties` is missing, copy it from `D:\Projects\code\Business-Dashboard-main\ims-app\local.properties` (local only, never commit it). Never copy or commit `.env`.
3. Read, in this order: `docs/mobile-app/agent-prompts/_COMMON.md` (every rule applies, except where this file says otherwise), `CLAUDE.md`, `docs/mobile-app/CONTEXT.md`, `docs/mobile-app/DESIGN.md` §9, `docs/mobile-app/staff-design/STAFF-DESIGN-PLAN.md`, `docs/mobile-app/MANAGER-PORTAL-PLAN.md` (the whole plan; §1 decisions are final), then the web Trade Portal files that §3 of the plan lists for **your** phase.

## Differences from `_COMMON.md`

- Endpoints go under `/api/v1/app/office/trade/*` (plan §4), not straight under `office/*`.
- The look is the **Staff look** (`ui/staff/`), for the whole Manager portal. The import journey is laid out like the CEO Warehouse but drawn with Staff pieces (plan §1 row 5). Compare with `staff-design/staff-mockup.png`, not with the CEO home image.
- New screens live in `ims-app/app/src/main/java/com/zamzamint/ims/ui/manager/`.

## What each phase must deliver

Plan §6 says what each phase contains and when it is done; plan §3 lists, per area, the web source and what the app page does. Build **every** field, rule, action and message of those web pages for your phase: same permission, same validation, same wording (from `lang/en.json` / `lang/bn.json` where the web has it).

Phase-specific notes:

- **M1:** `MobileAppStaffAccess` (sign-in for Trade-only users, their companies from `TradePortalCompanies`), `AuthController` payload `portal` (+ `me`), `AuthenticateMobileApp` re-check, app `Session`/`AppUser` field, `MainActivity.open()` branch, `Routes.Manager`, the Manager bottom bar, the Menu page (only tiles whose page exists in this build), Home (`TradePortalHome`). Tests: a Trade-only user signs in and gets `portal: manager`; every existing office endpoint still refuses them (pick a representative set: office home, investment, todo, orders, warehouse home); a Super Admin, an ordinary staff user and an investor sign in exactly as before.
- **M2:** move the challan create/receive/cancel/serial logic out of the Filament pages into `DeliveryChallanService` (or the service that already holds it) if it is not there yet; the web pages must behave the same. Challan print: the server renders the same view as `TradeChallanPrintController` as a PDF.
- **M3:** read `WarehouseScreens.kt` to learn the layout (company tabs, running imports, import detail: progress card, step list, step papers, advance pill, details / papers / costs panels, "+" at the bottom-right). Build the Manager version in the Staff look; do not edit or copy-paste the CEO file. The `warehouse/*` endpoints check office permissions (`purchasing.*`) that a Trade-only user does not have: add `trade/*` endpoints that call the same code (extract shared code from `OfficeWarehouseController` into a class both use; do not duplicate it). Moving a step and receiving goods always goes through `PurchaseWorkflowService`. Add the bank rate to landed cost.
- **M4:** reports: on screen from `TradeReportService`, PDF / Excel from the same code as `TradeReportDownloadController`.
- **M5:** file upload for old data (CSV/XLSX, size limit as on the web), letterhead image upload; then check every Menu tile against plan §3 and list anything missing.

## Finish

- Run your feature tests with `--filter`, then `--filter=TranslationParity`, `--filter=ImsAppStringsParity`, `--filter=InfoTip`, then the full `php artisan test` (never `--env`). Run `cd ims-app; .\gradlew.bat assembleDebug`.
- `CHANGELOG.md` (under `## [Unreleased]`), `UPDATE_NOTES.md` (ending with the commit status line), `docs/mobile-app/TRD.md` (new endpoints), `docs/codebase-map/*.md`, a dated line in `docs/mobile-app/CONTEXT.md` §6 for what you decided while building, and tick your phase in `MANAGER-PORTAL-PLAN.md` §6.
- Commit and push to `feature/ims-app-manager-portal` only. Never `main`. No force, rebase or amend.
- Report in short, simple Bangla: what was built, what was tested (with results), what is left, and any point that needs the owner.
