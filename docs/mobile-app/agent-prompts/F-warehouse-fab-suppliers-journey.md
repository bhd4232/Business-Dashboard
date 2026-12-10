# Task F (new Claude session): Warehouse — "+" at the bottom, add supplier / item on the spot, highlighted company tabs, the journey explained and completed

> Owner request 2026-12-10 (Bangla, by voice). Do this in a **new session**, not in the session that wrote this file.
> Other agents work at the same time: Task D (`D-ceo-clean-home-approvals.md`: CEO home, Approvals, Notifications) and Task E (`E-gemini-bangla.md`: Gemini, Bangla strings + language switch). **Do not edit** `HomeScreens.kt`, `Pages.kt`, `AccountScreens.kt`; in `strings.xml` / `values-bn/strings.xml` only **add** your own keys.

**Branch:** `feature/ims-app-warehouse-2`. Start: `git fetch origin`, then `git worktree add ../bd-warehouse-2 -b feature/ims-app-warehouse-2 origin/feature/ims-mobile-app` and work in `D:\Projects\code\bd-warehouse-2`. First read `docs/mobile-app/agent-prompts/_COMMON.md` (every rule there applies), `docs/mobile-app/CONTEXT.md`, `docs/mobile-app/WAREHOUSE-PLAN.md`, `docs/mobile-app/agent-prompts/A-warehouse.md` (what was built before; keep it).

**Code:** app `ims-app/.../ui/pages/WarehouseScreens.kt` (`WarehouseCenterScreen` ~line 345, `WarehouseCompanyStrip` ~line 256, `WarehouseCreatePurchaseScreen` ~line 658, `WarehouseImportDetailScreen` ~line 960, `WarehouseSuppliersScreen`); server `app/Http/Controllers/Api/MobileApp/OfficeWarehouseController.php` (routes in `routes/api.php` under `warehouse/*`).

## 1. Company tabs at the top — highlight them
The owner is happy the company tabs exist ("thanks for this tab, so everything shows per company"). Make them **stand out**: the selected tab clearly marked (stronger fill/border, bold name, its running count in a bubble), unselected ones calm but readable, the row clearly a tab bar and not a few loose cards. Keep the Soft Bento look and the current behaviour ("All" + one per company, counts, LC variant `forLc`). Same treatment wherever `WarehouseCompanyStrip` is used.

## 2. "+" moves to the bottom-right
- Today the "+" (new purchase) is a `GlassIconButton` in the Warehouse Center header (`action = { … Icons.Rounded.Add … }`). Move it to a **floating button at the bottom-right**, within thumb reach, above the floating bottom bar (use `LocalBarSpace` / `pageBottom()` so it never covers the bar or the last list row).
- Same permission as now (`canCreatePurchase`). Do the same on the Imports list page (it has the same header "+") so the app is consistent; leave the LC list "+" as it is unless it looks out of place next to them (then move it too and say so).

## 3. Add a supplier or an item on the spot, from the new-purchase form
- Today the form only lets you **pick** an existing supplier and existing products (`importCreateOptions`; `importStore` refuses anything not in the list).
- The web's purchase form already allows creating both inline (`app/Filament/Resources/Purchases/Schemas/PurchaseForm.php`): the supplier select has `createOptionForm` (name required, company name, phone, e-mail, opening balance required default 0, address; saved with `current_balance = opening_balance`, `is_active = true`), and the product select uses `productCreateForm()` / `createProduct()` (~lines 405 and 497).
- In the app: next to "Supplier" a **"+ New supplier"** option, and next to each item row a **"+ New item"** option. Each opens a short sheet with **the same fields, the same required rules and the same saving code as the web** — move the web's create logic into one shared place (a small service or static method) and call it from both the Filament form and the new endpoints; do not copy it.
- New endpoints, e.g. `POST warehouse/suppliers/{company}` and `POST warehouse/products/{company}`, same permission the web needs to create a supplier / product in that purchase form (check the Resource policies), company-scoped (`BelongsToCompany`, `CompanyContext`). After saving, the new supplier/item is selected in the form automatically.
- Tests (`tests/Feature/Api/`): 403 without permission, no creating into a company the person may not open, required-field errors, happy path, and the new supplier/product can then be used in `importStore`.

## 4. The import journey (the 8 steps) — explain to the owner, then complete it
**Owner's question:** "Active journeys" shows the steps — China factory pickup, China port, Chattogram port unload, warehouse receive, … 8 in total. Where are they managed, and why can't they be added from here?

**Answer (checked in the code on 2026-12-10, confirm it again before telling the owner):**
- The 8 steps are **fixed in the code**, not stored in a settings table: `app/Models/Purchase.php` → `Purchase::FLOW` (China purchased → Factory pickup → China port shipped → Chittagong arrived → Chittagong unload / truck loading → On the way to warehouse → Warehouse unloaded → Received), with `Purchase::TRANSITIONS` (each step can only move to the next one, or Cancelled) and the labels in `Purchase::STATUSES`. The database only stores the current step as a text in `purchases.status`.
- So **neither the website nor the app has a page to add, rename or remove a step** — that is why the app cannot add one. The web and the app can only move an import to its next step (`PurchaseWorkflowService`, app endpoint `warehouse/imports/{company}/{purchase}/advance`), and each move is logged in `purchase_status_transitions` (who, when, note).
- The steps are fixed on purpose: only the last step ("Received") books stock, and the late-import / port-overdue alerts (`App\Ims\Warehouse\ImportAlerts`), reports (`ReportService`), the web's purchase list and the app all read `Purchase::FLOW`. Changing the list touches all of those.
- What the app **can** already change per import: shipment/logistics details (vessel, BL, container, ETA/ETD, ports, tracking, note) through `warehouse/imports/{company}/{purchase}/logistics`.

**Then complete it (owner: "then implement it fully"):**
1. First tell the owner the answer above in short, simple Bangla, with this recommendation (the way industrial ERPs do it — CONTEXT.md rule 2026-12-10): **keep the 8 main steps fixed** (they drive stock and alerts) and **let people add updates to each step from the app** — a "journey update" entry on the step: short text, date/time, place (optional), photo or paper (camera/file, same limits as the LC upload), shown in the journey as a feed under that step, with who added it. This needs one new table (e.g. `purchase_journey_updates`, `BelongsToCompany`, soft deletes + Trash per `docs/rules/delete-and-trash.md`), which is a new decision, so **wait for the owner's yes** before writing the migration.
2. If the owner instead wants **new steps of their own** (e.g. "Customs clearance"), ask which steps and where they go in the order; that is a change to `Purchase::FLOW` / `TRANSITIONS` / `STATUSES` plus `ImportAlerts`, reports and their tests — do it only with the owner's exact list.
3. Whatever the owner chooses: show the step's history clearly in the journey (who moved it, when, the note) — `purchase_status_transitions` already has it; make sure it is shown on every step, and that tapping a journey in "Active journeys" opens that import on the step it is at.
4. Add the web side too when you add a new table (the update entries visible on the purchase's view page in Filament, with `->infoTip()` help, bilingual), so the web and the app show the same thing.

## Done means
- Company tabs clearly highlighted; "+" at the bottom-right on Warehouse Center and Imports; new supplier / new item from inside the new-purchase form, saved by the same code as the web.
- The owner got the journey answer in Bangla; what the owner chose is built (or the session stopped and is waiting for the owner, said clearly in the report).
- Server tests pass with `--filter`, plus `--filter=ImsAppStringsParity`, `--filter=TranslationParity`, `--filter=InfoTip`, `--filter=MultiCompanyIsolation` (new model); `cd ims-app; .\gradlew.bat assembleDebug` builds. If a phone is connected, screenshots in sample mode (sample mode gets sample data for the new parts).
- `WAREHOUSE-PLAN.md`, `TRD.md`, `docs/codebase-map/*.md` (new endpoints / table), `CHANGELOG.md`, `UPDATE_NOTES.md`, one dated line in `CONTEXT.md`; commit and push to `feature/ims-app-warehouse-2`. Never to `main`, no force, no rebase.
- Report to the owner in short, simple Bangla.
