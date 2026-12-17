# Manager portal in the app (the Trade Portal, merged with the Warehouse journey)

> Owner decisions 2026-12-11 (Bangla). Plan written by the planning session; the code is built by separate sessions, **one phase at a time**, with the prompt `agent-prompts/G-manager-portal.md`.

## মালিকের চাওয়া (সংক্ষেপে)

- কোম্পানির যে ম্যানেজার মেশিনের পুরো ব্যবসা চালান, তার জন্য অ্যাপের ভেতরে একটা **Manager পোর্টাল**।
- লগইন পেজ একটাই। যার রোলে **শুধু Trade পারমিশন** আছে (যেমন "Trade Owner" রোল), তিনি নিজের ইমেইল/ইউজারনেম আর পাসওয়ার্ড দিলেই সোজা Manager পোর্টালে যাবেন (সিদ্ধান্ত "ক")।
- ওয়েবের Trade পোর্টালের **সব** কাজ থাকবে: হোম, বিক্রি (চালান), বাকি, স্টক, মাল এলো, LC ফাইল ও কাগজ, ল্যান্ডেড কস্ট, সিরিয়াল নম্বর, ক্যাশ ও ব্যাংক অ্যাকাউন্ট, ক্যাশ বুক, ব্যালান্স শিট, ৯টা রিপোর্ট, পুরনো ডেটা আনা, ব্যবসার প্রোফাইল।
- **ডিজাইন:** নতুন কোনো ডিজাইন না। পুরো পোর্টাল **Staff পোর্টালের ডিজাইনে** হবে।
- **আমদানির অংশ:** CEO-র Warehouse-এ আমদানি যেভাবে ধাপে ধাপে সাজানো (৮ ধাপের যাত্রা, প্রতিটা ধাপে তার কাগজ), Manager-এর আমদানিও **সেভাবেই সাজানো** হবে। তবে 3D না, CEO-র কোড কপি না: Staff-এর ডিজাইনে নতুন করে বানানো।

## 1. Decisions (do not re-ask)

| # | Decision | Source |
|---|---|---|
| 1 | Who lands on the Manager portal: an active user whose role holds **only `trade.*` permissions** (`User::isTradePortalOnly()`), with `trade.access` and at least one company from `TradePortalCompanies::for($user)`. Nobody else changes side. | Owner, option ক |
| 2 | One sign-in page for everyone (unchanged). No role picker, no "I am a manager" button. | App rule since 2026-12-06 |
| 3 | Everything the web Trade Portal has comes into the app (list in §3). | Owner: "এই সবগুলো রাখো" |
| 4 | Look = the **Staff portal look** (`ui/staff/`: `StaffKit.kt`, `StaffPages.kt` `StaffPageFrame`, `StaffPillNav`, white page background per the 2026-12-10 decision). No third design. | Owner |
| 5 | The import part is **laid out like the CEO Warehouse** (`ui/pages/WarehouseScreens.kt`): company tabs, running imports, the import detail as a step-by-step journey (sea 8 steps / air path) with each step's papers and a "move to next step" pill, LC files, landed cost. **Rebuilt in the Staff look**: no `Slab3D`, no 3D plates, no journey background art, and no copy-paste of the CEO screens. | Owner |
| 6 | Planning session writes prompts only; coding goes to separate sessions, one phase at a time (they share `MainActivity.kt`, `Api.kt`, `Repository.kt`, `routes/api.php`, the string files). | Owner |

## 2. How sign-in works today and what changes

- Today `MobileAppStaffAccess::companiesFor()` returns nothing for `isTradePortalOnly()` users, so `canSignIn()` is false and `AuthenticateMobileApp` refuses their token. Such a person cannot use the app at all.
- Change: a Trade-only user may sign in; the sign-in payload (`AuthController::officePayload()`, also `me`) says **`portal: "manager"`** and lists the Trade Portal companies (`TradePortalCompanies::for`). Everyone else gets `portal: "owner"` / `"staff"` as today (keep the existing `is_owner` field so older app builds keep working).
- The token side stays `office` (it is a staff `User`). A Trade-only user must still get **403 on every existing office endpoint** (IMS, approvals, orders, staff ERP pages, the `warehouse/*` endpoints): those check their own permissions today; add tests that prove it.
- App: `MainActivity.open()` gets a fourth branch: `portal == manager` → `Routes.Manager`. The executive / staff switch (`switchOfficeMode`) is never offered to a manager.

## 3. What the Manager portal contains (every web Trade page)

Bottom bar (Staff `StaffPillNav`), the same daily pages as the web's phone tab bar (`TradeNavigation::layout()`): **Home · Sales · Stock · Dues · Menu**. Menu = the web's Menu sheet groups, as Staff `ModuleTile`s: *Accounts and reports* (Reports, Cash book, Balance sheet, Cash and bank accounts), *Import and goods* (Imports/Goods in, LC files, Serial numbers), *Setup* (Bring in old data, Business profile), then Profile, language, sign out. A tile shows only when the user has its permission (same check as the web page's `canAccess()`).

| Area | Web source (read it first) | What the app page does |
|---|---|---|
| Home | `Filament/Trade/Pages/Home.php`, `filament/trade/pages/home.blade.php`, `TradePortalHome` | Greeting; quick buttons New challan · Receive money · Goods in · New item; cards: today's sales, dues, low stock, open LCs, cash and bank now (each card only with its permission, each guarded so one failing card does not break the page). |
| Sales | `DeliveryChallanResource`, `ViewDeliveryChallan`, `CreateDeliveryChallan`, `DeliveryChallanService`, `trade/challan-print.blade.php` | List (filters Given/Cancelled, only with due), new challan with every web field and rule, view, **print/PDF + share**, receive money, machine serial numbers on the challan, cancel with reason. |
| Dues | `DueResource` | Who owes how much; receive money (account required). |
| Stock | `StockItemResource`, `CreateStockItem` | List with low-stock filter, new item with opening stock, correct count with reason. |
| Imports (Goods in + journey) | `GoodsInResource`, `CreateGoodsIn`, `PurchaseWorkflowService`, `ImportPapers`, `ImportTrackerSync`, the CEO's `OfficeWarehouseController` import endpoints | Short new purchase (as Goods in); the import detail as the step journey (sea / air) with each step's papers, moved by hand through `PurchaseWorkflowService` so the LC stage, shipment and container move along. Receiving in the app always goes through `PurchaseWorkflowService` (the web Trade "Goods arrived" button updates the status directly and skips the tracker sync; do not copy that). |
| LC files | `LcFileResource`, `ViewLcFile`, `EditLcFile`, `LcFileService`, `TradeLcDocumentController`, `TradeLcScanController` | List, new / edit with every web field, next stage, the 5 papers (PDF + share), scan upload and download. |
| Landed cost | `LcFiles/Pages/LandedCost.php`, `LandedCostService` | Cost lines (add/remove), **bank rate** (missing in the CEO app today), apply to stock buying price. |
| Serial numbers | `MachineSerialResource`, `MachineSerialService` | List (in the shop / sold, on which challan); write serials on an LC file. |
| Cash and bank accounts | `MoneyAccountResource`, `AccountBalanceService` | List with money in each now; add / edit (opening money). |
| Cash book | `Pages/CashBook.php`, `cash-book.blade.php`, `TradeCashBookService` | Day / month view with start, in, out, end, per-account ends, costs by kind; actions: bank deposit / move money, pay a supplier, other cost, receive money. |
| Balance sheet | `Pages/BalanceSheet.php`, `balance-sheet.blade.php` | Today's has / owes / capital, with the web's note in an ⓘ. |
| Reports | `Pages/Reports.php`, `Pages/Report.php`, `TradeReportService::REPORTS`, `TradeReportDownloadController` | The 9 reports on screen, plus PDF and Excel download + share. |
| Bring in old data | `Pages/ImportOldData.php`, `TradeImportService` | Pick a CSV/XLSX file, sample file download, the web's row errors. |
| Business profile | `Pages/BusinessProfile.php`, `CompanySettingsService` | Addresses, TIN/IRC/BINs, signatory, bank accounts, challan footer text, letterhead image. |

## 4. Server rules for every phase

- Endpoints under `/api/v1/app/office/trade/*` (inside the existing `office` group, `AuthenticateMobileApp:office`). Each checks **the same `trade.*` permission as the web page** and that the company is in `TradePortalCompanies::for($user)` (one shared guard, like `OfficeWarehouseController::inTradeCompany()`), and runs inside `CompanyContext::within($company, …)`.
- **No logic is copied.** Call the services the web Trade pages call. Where the logic sits inside a Filament page/resource (form save, action body), move it into a service and call that from both the web page and the endpoint; the web behaviour must stay identical (its tests must still pass).
- PDFs and Excel are made on the server by the web's own views/controllers code; the app downloads, opens and shares them (as `WhPdfOpener` does).
- Tests in `tests/Feature/Api/` for each endpoint: 403 without the permission, 404/403 for a company outside the user's Trade companies, a non-trade staff user and an investor token refused where they should be, the happy path, and that the result equals what the web service gives.

## 5. App rules for every phase

- New code in a new package `ui/manager/` (screens) plus additive changes in `MainActivity.kt` (routes, bar), `data/Api.kt`, `data/Repository.kt`, the two string files. Do not change CEO screens (`WarehouseScreens.kt`, `HomeScreens.kt`, …), investor screens, or the behaviour of existing Staff screens; if a `StaffKit` piece needs an option, add a parameter with a default that keeps every current caller unchanged.
- Reuse the Staff pieces (`StaffPageFrame`, `StaffCard`, `LimeHeroCard`, `StatBento`, `KpiStrip`, `StaffRow`, `StaffChip`, `StaffSearch`, `InkFab`, `StaffActionPill`, `ModuleTile`, `TwoToneTitle`, `BigNumber`, `CircleButton`, `TintIcon`). Data classes from the Warehouse API may be reused where the JSON is the same.
- Plain shop words, Bangla first, like the web Trade Portal (its `lang/bn.json` wording). Every string in `values/strings.xml` and `values-bn/strings.xml`; help text in an ⓘ.
- Money and counts only as the server sends them; the app adds nothing up.
- Sample mode (debug only): add an "Open as Manager" sample with clearly marked example data, as the other sides have.

## 6. Phases (one session each, in this order, same branch)

| Phase | Contents | Done when |
|---|---|---|
| **M1** ✅ 2026-12-11 | Sign-in change (§2) + `portal` field; app routing; Manager shell (bottom bar, Menu with only the tiles whose pages exist); Home (API + screen); company tabs when the user has more than one Trade company; sample mode. | A Trade-only user signs in and lands on Manager Home; other staff/CEO/investor unchanged; the tests in §4 pass. |
| **M2** ✅ 2026-12-11 | Sales (challans incl. print/share, receive money, serials, cancel), Dues, Stock. | Every action of the three web pages works from the app. |
| **M3** ✅ 2026-12-11 | Imports: Goods in + the journey (CEO Warehouse layout, Staff look), LC files + 5 papers + scans, Landed cost incl. bank rate, Serial numbers. | Same. |
| **M4** ✅ 2026-12-11 | Cash and bank accounts, Cash book (+4 actions), Balance sheet, Reports (9, PDF/Excel). | Same. |
| **M5** ✅ 2026-12-12 | Bring in old data, Business profile (incl. letterhead image). Final pass: every Menu tile live, Gemini test kit note in `ims-app-testing/`. | Same; the whole portal checked against §3. |

Branch for all phases: `feature/ims-app-manager-portal` (from `origin/feature/ims-app-manager-plan`). Each phase commits and pushes there; the next phase starts only after the previous one is pushed. Never `main` without the owner.

## 7. Open points (not blocking)

- Whether the CEO (Super Admin) should also be able to open the Manager portal from More: not asked; not built.
- The web Trade "Goods arrived" button skips the tracker sync (`GoodsInResource` updates `status` directly). Fixing the web side was offered to the owner on 2026-12-11 and not taken up; the app side avoids it (§3).

## 8. Final check (M5, 2026-12-12)

Every Menu tile and page against §3: the web page's actions, filters and `canAccess()` permission, the app endpoint and the app page. ✅ = the same as the web.

- ✅ **Home** — greeting; New challan · Receive money (→ Dues) · Goods in · New item; today's sales, dues, low stock, open LCs, cash and bank, each with its permission and its own guard (M1).
- ✅ **Sales** (`trade.sales`) — list with Given / Cancelled and "only with due", search by buyer or SL no.; new challan with the web's rules; challan page with print / PDF share, receive money, serial numbers, cancel with reason (M2).
- ✅ **Dues** (`trade.dues`) — who owes how much, search by name or phone; receive money with an account (M2).
- ✅ **Stock** (`trade.stock`) — list, "only low stock", search; new item with opening stock; edit; correct count with reason (M2).
- ✅ **Imports / Goods in** (`trade.purchases`) — Goods in form, status filters, the step journey (sea / air) with each step's papers, next step and Goods arrived through `PurchaseWorkflowService` (M3).
- ✅ **LC files** (`trade.lc`) — list with stage filter and search; new / edit with the full web form; next stage; the 5 papers as PDF + share; scans up / down; serial numbers on the file (M3).
- ✅ **Landed cost** (`trade.landed_cost`) — cost lines add / remove, bank rate, apply to the stock buying price (M3).
- ✅ **Serial numbers** (`trade.lc` or `trade.sales`) — in the shop / sold, on which challan, search by serial, item or LC no. (M3).
- ✅ **Cash and bank accounts** (`trade.money_accounts`) — money in each now; add / edit with opening money (M4).
- ✅ **Cash book** (`trade.cashbook`) — day / month; bank deposit / move money, pay a supplier, other cost, receive money (→ Dues) (M4).
- ✅ **Balance sheet** (`trade.cashbook`) — has / owes / left, the web's note in an ⓘ (M4).
- ✅ **Reports** (`trade.reports`) — all 9 on screen, PDF and Excel to open or share (M4).
- ✅ **Bring in old data** (`trade.import`) — both cards (buyers and old dues, items and stock); the web's sample CSVs; CSV / Excel (.xlsx, also .ods / .txt as the web) up to the web's 12 MB with the web's type check; the web's answers word for word ("Use a .csv or .xlsx file.", the rows to fix — first 8, then "…" — or "Done: … new, … updated."); one shared `TradeImportService::bringIn()` (M5).
- ✅ **Business profile** (`trade.profile.manage`) — every web field (addresses, phone, e-mail, TIN, IRC, both BINs, signatory, bank accounts, text under the challan) with the web form's rules; the letterhead picture uploaded, shown and removed, stored as the web stores it (WebP, company folder, Media Hub); the same audit entry; one shared `TradeBusinessProfileService` (M5).
- ✅ **Menu** — the web's three groups in its order; a tile only with its page's permission (`ManagerPages.permitted()` = each web `canAccess()`); Profile, language, sign out. Since M5 every tile is live, so the "being built" page is no longer reached.
- ✅ **Nothing else open to a manager** — `MobileAppManagerSetupTest` calls every registered `api/v1/app/office/*` route outside `office/trade/*` with a Trade-only token: each answers 403 `manager_portal_only`.

Small gaps closed in M5: the tester kit `ims-app-testing/04-MANAGER-PORTAL.md` (Gemini test 4) and the missing M4 line in `PROJECT_GUIDE.md`.

Open points for the owner (not built, not blocking):

1. The web Trade "Goods arrived" button still sets Received directly and skips the tracker sync (§7). The app goes through `PurchaseWorkflowService`. Changing the web side is the owner's call.
2. The Manager portal has not been tried on a real phone by a person yet: run Gemini test 4 (`ims-app-testing/PROMPTS.md`) in sample mode, then with a real Trade-only account.
3. Whether the CEO (Super Admin) should also open the Manager portal from More (§7): still not asked.
