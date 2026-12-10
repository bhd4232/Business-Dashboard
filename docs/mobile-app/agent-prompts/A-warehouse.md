# Task A (strong agent): complete the Warehouse in the Command Center

**Branch:** `feature/ims-app-warehouse` (start with `git fetch origin` and `git checkout feature/ims-app-warehouse`, then `git merge origin/feature/ims-mobile-app`). First read `_COMMON.md`, `docs/mobile-app/WAREHOUSE-PLAN.md` and `WAREHOUSE-AGENT-TASK.md`.

**What exists now:** `app/Http/Controllers/Api/MobileApp/OfficeWarehouseController.php` (read the routes in `routes/api.php` under `warehouse/*`) and `ims-app/.../ui/pages/WarehouseScreens.kt`. You can see, advance a step, see LC files, the landed cost and shipments. The owner changed some of the UI themself: **keep those changes**.

## What to do (owner, 2026-12-10)
1. **Company row at the top of the Warehouse:** one chip/card per active company (e.g. Noor Solar, ZamZam International, ZamZam Gadget, Tasnim Net Industry) showing how many imports or purchases are running for that company right now. Tapping one narrows the lists to that company; "All" shows every company. Which companies a person sees follows the same rule as now (the companies they may open, and `TradePortalCompanies` for LC). Do not show companies that have no running work, or show them faded.
2. **"+" to create a new purchase:** a "+" icon in the Warehouse header. The form is a short version of the web's `app/Filament/Resources/Purchases/Pages/CreatePurchase.php` + `PurchaseForm`: company → supplier → items (product, qty, unit cost) → the rest of the required fields. Save through the same model and service the web uses (`PurchaseWorkflowService`, `ensureDocumentNumber` if the web calls it). Permission `purchasing.create`. Any field the web requires is also required here, with the same validation.
3. **Making the in-transit steps easy to handle:** today the steps (Factory pickup, China port, Chittagong …) can only be viewed and moved forward. On each step show who did it and when (`PurchaseStatusTransition`), a note, and a picture or paper upload if the web has one. If the web has a shipment or container field for that step (BL, vessel, ETA, container number), it can be changed from the app too, using the web's own service.
4. **LC from the app:**
   - **LC update:** the important fields (bank, LC number, amount, vessel, BL, ETA, doc status) can be changed through `LcFileService::save()`. Fields that are rarely used can say "on the web".
   - **LC upload:** upload LC papers and scans from the camera or a file (pdf, jpg, png), the same way the web's `EditLcFile`/`ViewLcFile` takes them. If the web stores them in Media or Documents, use that same place.
   - **New LC file:** only the required fields, the same way as `CreateLcFile`. Permission `trade.lc`.
5. Keep the five LC papers and the landed cost as they are now.

## Done means
- New endpoints + tests (403, other company, happy path), and app screens in the Soft Bento look.
- `assembleDebug` builds. If a phone is connected, take screenshots on sample data (no real records).
- Update `WAREHOUSE-PLAN.md`, `TRD.md`, `CHANGELOG.md`, `UPDATE_NOTES.md`, then commit and push to `feature/ims-app-warehouse`.
