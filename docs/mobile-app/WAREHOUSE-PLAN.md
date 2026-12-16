# Warehouse Mobile App Plan (W0 Audit & Architecture)

Written: 2026-12-08  
Branch: `feature/ims-app-warehouse` (worktree `..\bd-warehouse`)  
Approved UI Reference: `docs/mobile-app/references/warehouse-journey-approved.jpg`

---

## 1. W0 ERP Audit — Models, Services, Permissions & Web Rules

Every business rule below comes directly from the existing Laravel ERP & Trade Portal codebase. No new business rules or client-side money formulas are invented for the mobile app.

### 1.1 Purchase (China-to-BD 8-Step Import Flow) & Trade Documents (PI / CI / PL)
- **Model & Service:** `App\Models\Purchase` (`FLOW`, `TRANSITIONS`, `STATUSES`), `App\Services\PurchaseWorkflowService::transition()`, `PurchaseWorkflowService::ensureDocumentNumber()`.
- **8-Step Flow (`Purchase::FLOW`):**
  1. `china_purchased` — China purchased
  2. `factory_pickup` — Factory pickup
  3. `china_port_shipped` — China port shipped
  4. `chittagong_arrived` — Chittagong arrived
  5. `chittagong_unloaded` — Chittagong unload / truck loading
  6. `in_transit_to_warehouse` — On the way to warehouse
  7. `warehouse_unloaded` — Warehouse unloaded
  8. `received` — Received *(only this final step books stock via `PurchaseWorkflowService::sync()`)*
- **Allowed Transitions (`Purchase::TRANSITIONS`):**
  - Strictly sequential (`nextStatus()`): `draft → china_purchased → factory_pickup → china_port_shipped → chittagong_arrived → chittagong_unloaded → in_transit_to_warehouse → warehouse_unloaded → received`.
  - Cancel (`cancelled`) is allowed from any status except `received` and `cancelled`. Cancelled purchases remove their stock movements and keep shipments for audit.
- **Permissions (`User::MODEL_MODULES[Purchase::class] = 'purchasing'`):**
  - View list / detail / download PI, CI, PL PDFs: `purchasing.view`
  - Advance step or cancel: `purchasing.update`
- **Web Button Gates (`ViewPurchase.php`, `PurchaseDocumentActions.php`):**
  - **Advance button:** visible when `$purchase->nextStatus() !== null` and user has `purchasing.update`. Optional transition note (`max:300`) stored on `PurchaseStatusTransition`.
  - **Cancel button:** visible when status is not `received` or `cancelled` and user has `purchasing.update`. Confirmation required.
  - **PI / CI / PL PDF (`PurchaseDocumentController`):**
    - PI requires `$purchase->supplier_id` and at least 1 item.
    - CI & PL additionally require `$purchase->hasShippingDetailsForDocuments()` (`delivery_terms`, `port_of_loading`, `port_of_discharge` filled).
    - Calls `PurchaseWorkflowService::ensureDocumentNumber($purchase, $type)` before rendering A4 PDF via `Barryvdh\DomPDF\Facade\Pdf` (`purchases.documents.{pi|ci|pl}`).

### 1.2 LC Files & 5 Import Papers (Trade Portal)
- **Model & Service:** `App\Models\LcFile`, `App\Services\LcFileService::nextStage()`.
- **6 Stages (`LcFile::STAGES`):**
  `pi_received` → `lc_opened` → `under_inspection` → `on_vessel` → `port_clearance` → `cleared`.
- **Bank Document Status (`LcFile::DOC_STATUSES`):**
  `awaiting_docs`, `discrepancy_pending`, `released`.
- **5 Papers (`LcFile::DOCUMENTS`):**
  - `opening-letter` — LC Opening Letter
  - `beneficiary-certificate` — Beneficiary's Certificate
  - `detail-packing-list` — Detail Packing List
  - `shipment-advice` — Shipment Advice
  - `drl` — Discrepancy Release Letter (DRL)
- **Missing Field Guard (`LcFile::missingFor($document)`):**
  - If any required field is empty, PDF generation is refused with HTTP `422` (`error: 'refused'`) listing the missing fields, exactly matching `TradeLcDocumentController`.
- **Permissions & Web Scope:**
  - Permission: `trade.lc` (view list, view detail, advance stage via `LcFileService::nextStage()`, download PDF papers).
  - **Which companies open Trade Portal (`TradePortalCompanies::for($user)`):**
    - User must be active and have `trade.access` (Super Admin has `*`).
    - Company must be active **and** have `companies.trade_portal_enabled = true` (`Company::tradePortalIsOn()`).
    - Super Admin sees every active `trade_portal_enabled` company; other staff only their assigned `trade_portal_enabled` companies.
  - **App boundary (updated 2026-12-10):** Creating a new LC file (`CreateLcFile` required fields), editing important fields (bank, LC number/date, USD value, margin %, vessel, carrier, B/L, container, ETD, ETA, doc status, note) through `LcFileService::save()`, and uploading LC paper scans (PDF, JPG, PNG up to 10 MB via `LcFileAttachment` + `CompanyStorageService`) now work from the app (`trade.lc`). Rare fields (insurance, PSI, bank BIN, weights, supplier details) remain on the web (`/trade`), noted behind an `ⓘ` icon.

### 1.3 Landed Cost Worksheet (Trade Portal)
- **Model & Service:** `App\Models\LandedCostLine` (`KINDS`, `SOURCES`), `App\Services\LandedCostService` (`worksheet()`, `addLine()`, `setRate()`, `applyToStock()`).
- **Permissions & Company Scope (`LandedCost.php`):**
  - Permission: `trade.landed_cost` (on `TradePortalCompanies` companies).
  - View worksheet: goods cost (USD × bank rate, or purchase lines), cost lines, total landed cost, per-unit share per product, `landed_cost_applied_at`.
  - Add cost line: `LandedCostService::addLine()` (`kind`, `label` when `other`, `source`, `amount > 0`, optional `paid_on`, `note`).
  - Delete cost line: removes line belonging to that LC file (same as `LandedCost::deleteLineAction()`).
  - Apply to stock buying price: `LandedCostService::applyToStock()` — confirmation dialog showing each item's new landed unit cost before applying.

### 1.4 Shipments & Containers
- **Models & Resources:** `App\Models\Shipment` (`STATUSES`), `App\Models\Container` (`STATUSES`), `ShipmentResource`, `ContainerResource`.
- **Permissions (`User::MODEL_MODULES`):**
  - `Shipment` and `Container` belong to the `purchasing` module: `purchasing.view` to read, `purchasing.update` to update status.
- **Web Behavior:**
  - Shipments have `planned`, `booked`, `shipped`, `in_transit`, `customs`, `received`, `cancelled` (`Shipment::STATUSES`) and optional link to `purchase` and `container`, plus `transport_mode` (`sea`/`air`/`road`/`rail`), `carrier`, `shipped_at`, `estimated_arrival`, `received_at`.
  - Containers have `planned`, `booked`, `in_transit`, `customs`, `arrived`, `released`, `cancelled` (`Container::STATUSES`), `shipping_line`, `origin`, `destination`, `estimated_departure`, `actual_departure`, `estimated_arrival`, `actual_arrival`.
  - On the web, staff with `purchasing.update` can update a shipment's or container's status to any valid key in `STATUSES`.

### 1.5 Goods In / Stock & Suppliers
- **Stock:** Already served by `OfficeInventoryController` (`inventory.view` / `inventory.update`) and `InventoryScreens.kt`. Warehouse Center links directly to it as the **Stock** tile.
- **Suppliers & Supplier Payments (W6, read-only):**
  - Models: `App\Models\Supplier` (`current_balance`), `App\Models\SupplierPayment` (`payment_number`, `amount`, `payment_date`, `method`, `reference`).
  - Permission: `purchasing.view`.

---

## 2. Company Scoping Strategy for Mobile Warehouse API

- **ERP Warehouse endpoints** (Home summary, Imports/Purchases, Shipments, Containers, Suppliers & Payments):
  - Companies come from `MobileAppStaffAccess::companiesFor($user)` (which merges `ImsOfficeCompanies::for($user)` and the user's active ERP companies — identical to `OfficeInventoryController`), and every query runs inside `CompanyContext::within($company, ...)`.
  - This guarantees both IMS companies and non-IMS ERP/Trade companies (such as Tasneem Knitting Industry where `trade_portal_enabled = true`) work seamlessly.
- **Trade Portal endpoints** (LC Files, LC PDF papers, Landed Cost worksheet / add line / apply to stock):
  - Companies come from `TradePortalCompanies::for($user)` (active companies with `trade_portal_enabled = true` where the user has `trade.access`), checked alongside `trade.lc` or `trade.landed_cost`.
  - Another company's ID or record always returns `404` (`error: 'not_found'`).
  - Missing permission returns `403` (`error: 'no_permission'`).
  - Invalid transition / missing PDF fields / zero landed cost returns `422` (`error: 'refused'`).

---

## 3. API Contract (`OfficeWarehouseController`, under `// Warehouse (W1–W6)`)

| Endpoint | Method | Permission | Purpose |
|---|---|---|---|
| `office/warehouse/home` | GET | any of `purchasing.view`, `inventory.view`, `trade.lc` | W1 Bento summary + active company row with running counts (`?company_id=` filter) + recent active imports preview |
| `office/warehouse/imports` | GET | `purchasing.view` | W2 Import/purchase list with 8-step progress, port/origin metadata, LC stage badge (`?company_id=`, `filter=in_transit\|at_port\|draft\|received\|all`) |
| `office/warehouse/imports/create-options` | GET | `purchasing.create` | New purchase form options (open companies, active suppliers, warehouses, products, `PurchaseWizard::NEW_STATUSES`) |
| `office/warehouse/imports/{company}` | POST | `purchasing.create` | Create new purchase + items through `Purchase` + `PurchaseWorkflowService::sync()` with web validation |
| `office/warehouse/imports/{company}/{purchase}` | GET | `purchasing.view` | W2 Full import detail: 8-step flow (with per-step `changed_by`/`changed_at`/`note`), transition history, items, totals, shipments, PI/CI/PL availability, linked LC summary |
| `office/warehouse/imports/{company}/{purchase}/advance` | POST | `purchasing.update` | W2 Move to next step (or cancel) via `PurchaseWorkflowService::transition()` |
| `office/warehouse/imports/{company}/{purchase}/logistics` | POST | `purchasing.update` | Update step/shipment logistics (vessel, B/L, ETA, ETD, container no., carrier, ports, note) across Purchase, Shipment/Container, and linked `LcFile` via `LcFileService::save()` |
| `office/warehouse/imports/{company}/{purchase}/documents/{type}` | GET | `purchasing.view` | W2 Download PI / CI / PL PDF (calls `ensureDocumentNumber`, validates `hasShippingDetailsForDocuments` for CI/PL) |
| `office/warehouse/lc-files` | GET | `trade.lc` | W3 LC files list across `TradePortalCompanies` (`?company_id=` filter + per-company open counts) |
| `office/warehouse/lc-files/create-options` | GET | `trade.lc` | Eligible purchases without an LC file per `TradePortalCompanies` company + stage/doc_status choices |
| `office/warehouse/lc-files/{company}` | POST | `trade.lc` | Create new LC file through `LcFileService::save()` |
| `office/warehouse/lc-files/{company}/{lcFile}` | GET | `trade.lc` | W3 LC detail: stages, `doc_status`, bank/vessel/BL/ETA, uploaded scans (`attachments`), 5 papers with `missing` lists, `can_landed_cost` |
| `office/warehouse/lc-files/{company}/{lcFile}/update` | POST | `trade.lc` | Update important LC fields through `LcFileService::save()` while preserving rare web-only fields |
| `office/warehouse/lc-files/{company}/{lcFile}/next-stage` | POST | `trade.lc` | W3 Advance stage via `LcFileService::nextStage()` |
| `office/warehouse/lc-files/{company}/{lcFile}/attachments` | POST | `trade.lc` | Upload LC paper scan (PDF, JPG, PNG up to 10 MB) to private company storage (`LcFileAttachment`) |
| `office/warehouse/lc-files/{company}/{lcFile}/attachments/{attachment}` | GET | `trade.lc` | Download uploaded LC paper scan from private company storage |
| `office/warehouse/lc-files/{company}/{lcFile}/papers/{document}` | GET | `trade.lc` | W3 Download LC paper PDF (returns 422 JSON with missing fields if incomplete) |
| `office/warehouse/lc-files/{company}/{lcFile}/landed-cost` | GET | `trade.landed_cost` | W5 Landed cost worksheet from `LandedCostService::worksheet()` |
| `office/warehouse/lc-files/{company}/{lcFile}/landed-cost/lines` | POST | `trade.landed_cost` | W5 Add cost line via `LandedCostService::addLine()` |
| `office/warehouse/lc-files/{company}/{lcFile}/landed-cost/lines/{line}` | DELETE | `trade.landed_cost` | W5 Remove cost line |
| `office/warehouse/lc-files/{company}/{lcFile}/landed-cost/apply` | POST | `trade.landed_cost` | W5 Apply landed unit cost to stock via `LandedCostService::applyToStock()` |
| `office/warehouse/shipments` | GET | `purchasing.view` | W4 Shipments + Containers lists with status options and `can_update` |
| `office/warehouse/shipments/{company}/{shipment}/status` | POST | `purchasing.update` | W4 Update shipment status |
| `office/warehouse/containers/{company}/{container}/status` | POST | `purchasing.update` | W4 Update container status |
| `office/warehouse/suppliers` | GET | `purchasing.view` | W6 Read-only suppliers with payable balances & recent supplier payments |

---

## 4. UI Architecture (`WarehouseScreens.kt`, Approved Design Direction)

- **Design Reference:** `docs/mobile-app/references/warehouse-journey-approved.jpg` + `SoftBento.kt` (`BentoSummary`, `BentoCard`, `SoftListRow`, `WhitePillButton`).
- **W1 Warehouse Center (`WarehouseCenterScreen`):**
  - Opened from CEO Home's **Warehouse** tile (`CeoArea.Warehouse -> Routes.Warehouse`). Staff ERP Home's Inventory & Purchasing tiles stay untouched.
  - Top `BentoSummary`: active imports in transit, plus 3 stat tiles (At Port, Open LC, Stock count).
  - Active journey quick-preview cards (tap to jump straight into the Journey Map screen).
  - 4 primary Soft Bento module tiles (**Imports**, **LC files**, **Shipments**, **Stock**) + **Suppliers** read-only tile (W6).
- **W2 Import Detail (`WarehouseImportDetailScreen` — Owner-Approved Executive Journey Map Layout):**
  - Soft pearl-white canvas with top-right botanical lime-green radial glow, circular frosted Back & Docs buttons.
  - **Botanical Lime-to-Emerald Hero Progress Card:** purchase number, transport mode (`Sea Import`), bold percentage (`50%`), luminous progress bar with white slider handle, frosted glass ship icon orb.
  - **3 Frosted Pill Tabs:** `Journey` (active botanical green pill), `LC & Docs`, `Landed Cost`.
  - **Journey Tab:**
    - Editorial vertical numbered stage timeline (`01`..`08`) with muted inactive stages, large vibrant green active stage numeral (`04`), title (`Chattogram`) + `/ 8 stages`, frosted `View Details >` pill button (expands items, money totals, transition history, cancel action).
    - **Embedded Minimalist Vector Route Map Card** inside the active stage: clean light-grey stylized China → Bay of Bengal → Chattogram → Dhaka map canvas drawn in Compose `Canvas`, glowing green origin & active destination pins, smooth dashed green route curve, and clean ship/truck position marker reflecting the live stage (`01`–`08`)!
  - **LC & Docs Tab:** PI / CI / PL PDF download buttons (using `rememberDocumentOpener`), linked LC summary & quick link to full LC file, shipment/container cards.
  - **Landed Cost Tab:** Quick inline preview or one-tap jump to the LC's Landed Cost worksheet (when linked & permitted).
  - **Bottom Floating Action Pill Bar:** Frosted white capsule bar with circular glossy green icon on left, bold `"Advance to <Next Step>"` label, and `>>` chevrons on right (opens confirmation dialog with optional note).
- **W3 LC Files (`WarehouseLcListScreen`, `WarehouseLcDetailScreen`):**
  - Bento summary + list of LC files; detail screen with 6-stage progress, bank/vessel/B/L/ETA details, "Next Stage" action, 5 PDF papers with missing-field badges, Landed Cost button, and `ⓘ` web-editing notice.
- **W4 Shipments & Containers (`WarehouseShipmentsScreen`):**
  - Bento summary + Shipments / Containers segmented toggle; status badge & status-change sheet for users with `purchasing.update`.
- **W5 Landed Cost (`WarehouseLandedCostScreen`):**
  - Goods cost + cost lines + per-item landed unit cost share; Add Cost dialog; Remove line; "Apply to stock" button with confirmation listing each item's new price.
- **W6 Suppliers & Payments (`WarehouseSuppliersScreen`):**
  - Read-only payable summary, supplier balances, and recent supplier payment rows.

---

## 5. Status & Remaining Work
- **Completed on `feature/ims-app-warehouse` (2026-12-08):** W0 (ERP audit & plan), W1 (Warehouse Center), W2 (Imports list + Owner-approved Executive Journey Map detail + PI/CI/PL PDF downloads), W3 (LC files list/detail + next stage + 5 PDF papers + `missingFor`), W4 (Shipments & Containers + status updates), W5 (Landed Cost worksheet + add/remove line + apply to stock), W6 (read-only Suppliers & Payments).
- **Completed on `feature/ims-app-warehouse` (2026-12-10, Executive Command Center completion):**
  - Top company row (`WarehouseCompanyStrip`) with running import counts per active company, faded idle companies, and `?company_id=` narrowing across Home, Imports, LC files, Shipments, and Suppliers.
  - Header `+` button & `WarehouseCreatePurchaseScreen` (`purchasing.create`, `PurchaseWorkflowService::sync()`).
  - In-transit step handling: per-step `changed_by`/`changed_at`/`note` (`PurchaseStatusTransition`) + inline Step & Shipment card with `EditImportLogisticsDialog` (vessel, B/L, ETA, container no., carrier, ports via `importLogistics` + `LcFileService::save()`).
  - LC create (`CreateLcDialog`), LC important-field update (`EditLcDialog` via `LcFileService::save()`, rare fields behind ⓘ), and LC paper/scan uploads (`UploadLcPaperDialog` — camera or PDF/JPG/PNG stored privately in `lc_file_attachments`).
  - All 5 LC PDF papers and Landed Cost kept intact.
- **Completed on `feature/ims-app-warehouse-2` (2026-12-10, Task F — import journey with its papers):**
  - Company tabs restyled as one frosted tab bar (selected tab lime with a green edge, bold name, count bubble); the new-purchase "+" is a floating button at the bottom-right of Warehouse Center and Imports (above the bottom bar). The LC list keeps its header "+" (it has no bottom-right button to match).
  - New supplier / new item from inside the new-purchase form (`POST warehouse/suppliers/{company}`, `POST warehouse/products/{company}`, `purchasing.create`), saved by `PurchaseQuickCreate`, the same code as the web form's pop-ups.
  - Sea or air: `purchases.transport_mode`; air has its own 8 steps (China purchased → Factory pickup → China airport shipped → Dhaka airport arrived → Customs cleared → On the way → Warehouse unloaded → Received). Changeable up to factory pickup (`POST …/transport-mode`). Decision: stored on the purchase (a purchase can have several shipments, and the mode decides the steps before any shipment exists).
  - One tap keeps the trackers together (`ImportTrackerSync`): each step moves the LC stage, shipment and container status forward, never back.
  - Each step shows its papers: step 1 PI (open + Share), LC or TT (`POST …/payment-terms`, written into `payment_method_summary` as "100% LC at Sight" / "100% TT in advance"), the bank's LC copy or the TT / swift copy; factory pickup the factory's documents; Chattogram arrived / Dhaka airport arrived the PL (open + Share). Papers are `purchase_attachments` (`POST …/attachments`, `GET …/attachments/{id}`).
  - Mail: "Save to an import" next to an incoming PDF / JPG / PNG (`POST …/attachments/from-email`; needs `crm.view`, the mailbox, and `purchasing.update`).
  - Web: purchase page "Upload paper" + "Import papers" card; Trade Portal LC page "Upload scan" + "Uploaded papers" (LC scans and the purchase's papers).
  - Not built: recording the TT payment itself from the app (money forms stay on the website: Supplier Payments). The app uploads only the TT copy.
- **Completed on `claude/tender-volta-lo31ln` (2026-12-13, import papers):**
  - New purchase: PI number, factory price (USD) and HS code per item, freight (USD), country of origin; PI details dialog for older imports (`POST …/pi-details`).
  - PI as PDF and Word (`documents/pi?format=docx`), with E-mail (phone's mail app, account chosen there) and Share, on the bought and factory-pickup steps; E-mail also on CI / PL.
  - Bank request letter (LC / TT; NCC Bank, Al-Arafah Islami Bank or typed bank) as PDF or Word (`POST …/bank-letter`), wording from the owner's samples, branch / account / margin remembered per bank.
  - LC / TT copy guard (`BankCopyCheck`); leaving factory pickup needs the copy (`needs_bank_copy`).
  - Calendar date picker (`WhDateField`) on every Warehouse date field.
- **Remaining / Future Phase 2 Work:**
  - Local vs. International purchase split.
  - On-device sample-mode screenshots once the Android phone is reconnected over USB.
