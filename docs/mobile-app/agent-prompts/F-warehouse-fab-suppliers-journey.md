# Task F (new Claude session): Warehouse — "+" at the bottom, add supplier / item on the spot, highlighted company tabs, the import journey with its papers

> Owner request 2026-12-10 (Bangla, by voice). Do this in a **new session**, not in the session that wrote this file.
> Other agents work at the same time: Task D (`D-ceo-clean-home-approvals.md`: CEO home, Approvals, Notifications) and Task E (`E-gemini-bangla.md`: Gemini, Bangla strings + language switch). **Do not edit** `HomeScreens.kt`, `Pages.kt`, `AccountScreens.kt`; in `strings.xml` / `values-bn/strings.xml` only **add** your own keys. Task D also changes `OfficeController::todo()` / `todoList()`; in `OfficeController` touch only the in-transit list.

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

## 4. The import journey, step by step with its papers (owner explained it 2026-12-10; decisions made)

### What the owner means (the real-world flow)
1. **Buy from the China factory** → the journey starts.
2. **Make the PI (Proforma Invoice)** from the app and **send it to the bank** for the LC or the TT.
3. **Payment by LC or TT** (owner chose: both):
   - LC: when the bank gives the LC, **upload the LC** in the app.
   - TT (bank transfer): upload the bank's TT copy / swift instead; no LC file is needed.
4. **Factory documents (optional):** after the LC, the factory e-mails its documents. It should be possible to **save that e-mail's attachments straight onto this import** from the app's mailbox. Optional, and only one place for them per import.
5. **Shipping by sea or by air** (owner chose: separate air steps):
   - Sea: China port → Chattogram port arrived → unload / truck → on the way to warehouse → warehouse received (as now).
   - Air: China airport → Dhaka airport arrived → **Customs cleared** → on the way to warehouse → warehouse received.
6. **When the ship reaches Chattogram:** a clear **"Make PL (Packing List)"** button on that step.

### What the code has today (checked 2026-12-10; confirm before building)
- **The 8 steps** are fixed constants in `app/Models/Purchase.php` (`FLOW`, `TRANSITIONS`, `STATUSES`). Neither the web nor the app has a page to change them. Only `received` books stock. `ImportAlerts`, `ReportService` and the purchase list read `FLOW`. There is **only one path, the sea one**: an air import goes through "China port shipped → Chittagong arrived".
- **How a step moves:** **only by hand.** On the web, the "Move to next step" action on `ViewPurchase` (~line 136). In the app, `POST warehouse/imports/{company}/{purchase}/advance`. Both call `PurchaseWorkflowService::transition()` with `source = 'workflow'`. Each move is logged in `purchase_status_transitions` (who, when, note). Nothing moves by itself: there is no ship-tracking link, and `ims:shipment-delays` (`WarnLateShipments`) only **warns** when the ETA has passed.
- **Three trackers that do not talk to each other:**
  - the purchase's 8 steps;
  - the LC file's 6 stages (`LcFile::STAGES`: PI received → LC opened → Under inspection → On vessel → Port clearance → Cleared, moved by hand with `lc-files/.../next-stage`);
  - the shipment's status (`Shipment::STATUSES`: planned / booked / shipped / in_transit / customs / received, plus `transport_mode` sea/air/road/rail).
- **PI / CI / PL:** already exist as PDFs, on the web (`PurchaseDocumentActions`) and in the app ("Trade docs" on the import detail, `GET warehouse/imports/{company}/{purchase}/documents/{pi|ci|pl}`). The number is made automatically by `ensureDocumentNumber` (`<purchase no.>-PI`).
  - PI needs a supplier and at least one item.
  - CI and PL also need delivery terms, port of loading and port of discharge.
  - The app only **opens** the PDF. There is no "Send / Share" button, and the papers are not placed at the step where they are needed.
- **LC upload:** exists, but on the separate LC file page (`lc-files/.../attachments`, camera or file), not on the journey. The LC file is linked to the purchase (`Purchase::lcFile()`).
- **TT:** does not exist anywhere in the ERP.
- **Saving an e-mail attachment to an import / LC file:** does not exist (the mailbox has attachments, `email/attachments/...`, but no link to imports).

### What to build
Keep using the ERP's own services. New rules are only the ones the owner decided above.
1. **Journey screen = the steps with their papers.** On each step, show what belongs to it:
   - Step 1 (purchased): "Make PI" + **Share** (Android share sheet, so it can go to the bank by e-mail or WhatsApp), and the payment choice **LC / TT**.
   - Payment step: "Upload LC" (creates or uses the LC file linked to this purchase, through `LcFileService`) or "Upload TT copy".
   - After payment: "Factory documents" (upload from file or camera, or **"Save from e-mail"**; see item 4).
   - Chattogram arrived (sea): "Make PL" + Share. Customs cleared (air): the same.
   - Every step also shows who moved it, when, and the note (`purchase_status_transitions`). Tapping a journey in "Active journeys" opens the import on the step it is at.
2. **Sea and air paths:**
   - Add the transport mode to the purchase (chosen when the import is created, changeable until it leaves China). Add the air steps to `Purchase`: separate `FLOW` lists per mode, `TRANSITIONS`, `STATUSES` with labels in `lang/en.json` + `lang/bn.json`.
   - Update everything that reads `FLOW`: `ImportAlerts` (air has no port free days; use the ETA rule), `ReportService`, `PurchaseListData`/`PurchaseViewData`, `ListPurchases`, `OfficeController`/`OfficeInventoryController`/`OfficeWarehouseController` transit lists, and the web's "Move to next step".
   - Existing purchases stay on the sea path (default `sea`). Write a migration with a named index (MySQL 8.4 rule). Test both paths, including that only `received` books stock.
3. **One tap updates all three trackers** (owner chose this; still by hand, no paid tracking service). Put the mapping in **one** service used by the web and the app, and test it:
   - LC uploaded → LC stage "LC opened";
   - China port shipped / China airport → LC "On vessel" and shipment "shipped";
   - Chattogram arrived → LC "Port clearance" and shipment "customs";
   - Customs cleared (air) → shipment "customs" done;
   - Received → LC "Cleared" and shipment "received".
   A tracker never moves backwards, and a tracker that does not exist (e.g. no LC file because the payment is TT) is skipped.
4. **TT copy and factory documents:**
   - Store them the way the LC attachments are stored (same disk, same size/type limits), labelled `tt_copy` / `factory_documents`, against the purchase. Read how `lcAttachmentUpload` stores files first, and reuse it if it fits. If a new table is needed: `BelongsToCompany`, Trash per `docs/rules/delete-and-trash.md`, added to `MultiCompanyIsolationTest`.
   - "Save from e-mail": in the app's mail view, each attachment gets "Save to an import" → pick the company's running import → stored as factory documents. Only for people who may open both that mailbox and that import.
5. **Web side too:** the purchase view in Filament shows the mode, the papers per step and the TT / factory documents, with `->infoTip()` help, bilingual, so the web and the app match.
6. If something above turns out to clash with an existing ERP rule, stop and ask the owner in short, simple Bangla, with a recommendation.

## Done means
- Company tabs clearly highlighted; "+" at the bottom-right on Warehouse Center and Imports; new supplier / new item from inside the new-purchase form, saved by the same code as the web.
- The journey shows each step with its papers (PI + share, LC / TT upload, factory documents incl. save-from-e-mail, PL + share); sea and air paths; one tap keeps the purchase steps, the LC stages and the shipment status in step.
- Server tests pass with `--filter`, plus `--filter=ImsAppStringsParity`, `--filter=TranslationParity`, `--filter=InfoTip`, `--filter=MultiCompanyIsolation` (new model); `cd ims-app; .\gradlew.bat assembleDebug` builds. If a phone is connected, screenshots in sample mode (sample mode gets sample data for the new parts).
- `WAREHOUSE-PLAN.md`, `TRD.md`, `docs/codebase-map/*.md` (new endpoints / table), `CHANGELOG.md`, `UPDATE_NOTES.md`, one dated line in `CONTEXT.md`; commit and push to `feature/ims-app-warehouse-2`. Never to `main`, no force, no rebase.
- Report to the owner in short, simple Bangla.
