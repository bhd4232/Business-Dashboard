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

### What the ERP has today (checked module by module 2026-12-10; confirm before building)

| Owner's step | ERP on the web | App today | Gap |
|---|---|---|---|
| Buy from the factory | Purchases → Create purchase (5-step wizard: Supplier, Items, Costs, Trade documents, Review), `PurchaseWorkflowService` | New purchase form | — |
| PI → bank | **Generate PI** PDF (`PurchaseDocumentActions`, `/admin/purchases/{id}/documents/pi`; seller = supplier, buyer = company; number `<purchase no.>-PI` by `ensureDocumentNumber`; needs supplier + items). The PI prints **"Payment Terms"** from the purchase's free-text field `payment_method_summary` ("e.g. 100% TT in advance, 100% LC at Sight") | PI PDF opens in a viewer (`documents/pi`) | No **Share** button; not placed on the step |
| LC from the bank | Trade Portal → **LC Files** (`LcFile`, one per purchase): bank, margin, insurer, PSI, vessel, B/L, container …; **6 stages** `LcFile::STAGES` moved by hand (`LcFileService::nextStage`); 5 papers made from it (LC Opening Letter, Beneficiary's Certificate, Detail Packing List, Shipment Advice, DRL) | LC file create / edit / next stage; **scan upload** (`LcFileAttachment`, `lc-files/.../attachments`) | The web LC pages **cannot upload or show those scans** (only the app API uses `LcFileAttachment`) |
| TT | No TT document. TT exists only as (a) the free text `payment_method_summary` and (b) **Supplier Payments** (`SupplierPayment`, `method` = bank / cash / mobile banking / card / other, `reference`, `account_id`) which move the supplier's balance | Suppliers & payments are read-only | No LC-or-TT choice; nowhere to keep the bank's TT/swift copy |
| Factory documents by e-mail | The mailbox stores attachments (`EmailAttachment`: message, filename, mime, size, path) | Mailbox reads attachments | **No link** from an e-mail attachment to a purchase or LC file |
| Sea or air | `Shipment.transport_mode` = sea / air / road / rail (Shipments resource, also from the purchase's shipments table); `Shipment::STATUSES` include **customs**; `Container::STATUSES` = planned / booked / in transit / **customs** / arrived / released | Shipment and container status can be changed | The purchase's **8 steps are one sea-only path** (`Purchase::FLOW`); an air import still goes "China port shipped → Chittagong arrived" |
| PL at Chattogram | **Generate PL** PDF of the purchase (needs delivery terms + port of loading + port of discharge); the LC file also makes a **Detail Packing List** | PL PDF opens (`documents/pl`) | Not placed on the Chattogram step; no Share |
| How steps move | **Only by hand**: "Move to next step" on `ViewPurchase` (one step at a time, optional note, `source = 'workflow'`), logged in `purchase_status_transitions`. No ship-tracking link; `ims:shipment-delays` only warns after the ETA | `advance` endpoint, same service | **Four separate trackers** that do not update each other: purchase steps, LC stages, shipment status, container status |

### What to build (owner's decisions 2026-12-10: LC and TT both; separate air steps; by hand but one tap updates the trackers)
Reuse what the ERP has; add only what the table shows as a gap.
1. **Journey screen = the steps with their papers.**
   - Step 1 (purchased): "Make PI" + **Share** (Android share sheet). Payment choice **LC / TT**, saved into the existing `payment_method_summary` with the ERP's own wording ("100% LC at Sight" / "100% TT in advance"; editable), so the PI prints it as now.
   - LC: "Upload LC" goes to this purchase's LC file (create it through `LcFileService` if missing) as an `LcFileAttachment` with the label `lc_copy`.
   - TT: "Record TT payment" through the web's Supplier Payment code (method `bank`, reference = TT / swift no.), with the swift copy attached. Read `SupplierPaymentResource` and its service first; the balance rules stay the web's.
   - "Factory documents": upload, or **"Save from e-mail"** (see 4).
   - Chattogram arrived (sea) / Customs cleared (air): "Make PL" + Share; if an LC file exists, also its Detail Packing List.
   - Every step shows who moved it, when and the note. Tapping a journey in "Active journeys" opens the import on its current step.
2. **Sea and air paths.**
   - The mode comes from what the ERP already has: `Shipment.transport_mode` of the purchase's shipment. Store a copy on the purchase only if the purchase has no shipment yet (default `sea`); say which you chose in the report.
   - Air steps: China airport shipped → Dhaka airport arrived → **Customs cleared** → On the way to warehouse → Warehouse unloaded → Received (sea keeps its 8). Add them in `Purchase` (`FLOW` per mode, `TRANSITIONS`, `STATUSES`, labels in `lang/en.json` + `lang/bn.json`).
   - Update everything that reads `FLOW`: `ImportAlerts` (no port free days for air; use the ETA rule), `ReportService`, `PurchaseListData` / `PurchaseViewData` (web timeline), the transit lists in `OfficeController` / `OfficeInventoryController` / `OfficeWarehouseController`, and `ViewPurchase`'s "Move to next step". Existing purchases stay on the sea path. Test both paths, incl. that only `received` books stock.
3. **One tap updates all four trackers** (still by hand; no paid tracking service). One shared service used by the web and the app, with tests. A tracker never moves backwards, and one that does not exist (no LC file on a TT import, no container) is skipped.

   | When this happens | LC file stage | Shipment / container |
   |---|---|---|
   | LC uploaded | "LC opened" | — |
   | China port shipped / China airport shipped | "On vessel" | shipped / in transit |
   | Chattogram arrived / Dhaka airport arrived | "Port clearance" | customs |
   | Customs cleared (air) / Chittagong unload (sea) | — | released |
   | Received | "Cleared" | received |
4. **Papers that have no home yet (TT copy, factory documents, e-mail attachments).**
   - With an LC file, they become `LcFileAttachment` rows (labels `factory_documents`, `tt_copy`).
   - A TT import has no LC file, so they need a purchase-level place. Recommended: generalise to one `purchase_attachments` table (company-owned, Trash per `docs/rules/delete-and-trash.md`, `MultiCompanyIsolationTest`), and keep the LC attachments working.
   - "Save from e-mail": in the app's mail view, each attachment gets "Save to an import" → pick the company's running import → the file is copied, not moved. Only for people who may open both that mailbox and that import.
5. **Web side too:** `ViewPurchase` shows the mode, the papers per step, the TT copy and the factory documents, and the **LC file pages show and accept the uploaded scans** (today only the app can see them). Help text in `->infoTip()`, bilingual.
6. If anything clashes with an existing ERP rule, stop and ask the owner in short, simple Bangla, with a recommendation.

## Done means
- Company tabs clearly highlighted; "+" at the bottom-right on Warehouse Center and Imports; new supplier / new item from inside the new-purchase form, saved by the same code as the web.
- The journey shows each step with its papers (PI + share, LC / TT upload, factory documents incl. save-from-e-mail, PL + share); sea and air paths; one tap keeps the purchase steps, the LC stages, the shipment and the container status in step; the web shows the same papers.
- Server tests pass with `--filter`, plus `--filter=ImsAppStringsParity`, `--filter=TranslationParity`, `--filter=InfoTip`, `--filter=MultiCompanyIsolation` (new model); `cd ims-app; .\gradlew.bat assembleDebug` builds. If a phone is connected, screenshots in sample mode (sample mode gets sample data for the new parts).
- `WAREHOUSE-PLAN.md`, `TRD.md`, `docs/codebase-map/*.md` (new endpoints / table), `CHANGELOG.md`, `UPDATE_NOTES.md`, one dated line in `CONTEXT.md`; commit and push to `feature/ims-app-warehouse-2`. Never to `main`, no force, no rebase.
- Report to the owner in short, simple Bangla.
