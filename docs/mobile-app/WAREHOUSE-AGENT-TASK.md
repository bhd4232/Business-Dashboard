# সহকারী agent-এর কাজ: Warehouse (চায়না থেকে কেনা → LC → shipment → গুদাম)

মালিক এই ফাইলটা তোমাকে দেবেন। কাজ শুরুর আগে পুরোটা পড়ো।
লেখা হয়েছে 2026-12-08-এ, মূল agent লিখেছে।

মূল agent একই সময়ে দুটো কাজ করছে:
- Investment-এ কোম্পানি investor, নমিনি আর নতুন project যোগ করা
- পরে "More work"-এর প্রথম টাইলে Email inbox বসানো

দুজনের কাজ পরে মূল agent merge করবে।

## মালিক কী চান (2026-12-08, মালিকের কথা ছোট করে)
> চায়না থেকে product কেনা হয়। তারপর LC হয়, নানা রকম document হয়, তারপর shipment হয়।
> ERP-তে এসব আছে। আগে যাচাই করো, তারপর app-এ আনো, **খুব সহজ করে**।

মূল agent যাচাই করে দেখেছে, ERP-তে এর সবকিছু আছে। নিচের টেবিলে কোন জিনিস কোথায় আছে লেখা।

## কড়া নিয়ম
- Repo: `D:\Projects\code\Business-Dashboard-main`। তুমি কাজ করবে **নিজের worktree-তে**:
  ```powershell
  cd D:\Projects\code\Business-Dashboard-main
  git worktree add ..\bd-warehouse -b feature/ims-app-warehouse feature/ims-mobile-app
  cd ..\bd-warehouse
  ```
- Commit করবে শুধু `feature/ims-app-warehouse`-এ।
  - **push করবে না, merge করবে না।**
  - `main` বা `master` ছোঁবে না।
  - force push কখনো না।
- Password, token বা key নিজে টাইপ করবে না।
- Claude memory-তে কিছু save করবে না। সিদ্ধান্ত লিখবে `docs/mobile-app/`-এর ফাইলে।
- **ERP-র নিয়ম কোড পড়ে বের করবে। নতুন business rule বানাবে না।** ওয়েবে যা হয়, app-এ ঠিক তাই হবে।
  - কোন ধাপের পর কোন ধাপ, কে কী করতে পারে (permission), টাকার হিসাব: সব কাজ পুরোনো service দিয়ে হবে।
  - টাকার হিসাব app-এ হবে না।
- **ফোন (ADB) ব্যবহার করবে না।** ফোন মূল agent চালায়। তুমি শুধু build আর test পাস করাবে।
- মালিকের সাথে কথা বলবে ছোট, সহজ বাংলায়।
- শুরুর আগে পড়বে:
  - `CLAUDE.md`
  - `docs/mobile-app/NEW-SESSION-PROMPT.md`: কোডের ধরন, build আর test-এর command
  - `docs/mobile-app/DESIGN.md` §৯
  - `docs/codebase-map/catalog-inventory.md`
- **এই ফাইলগুলো ছোঁবে না** (মূল agent এগুলোতে কাজ করছে):
  - `InvestmentManageScreens.kt`
  - `OfficeInvestorManageController.php`
  - `HomeScreens.kt`-এর `OfficeToolGrid`

## ERP-তে যা আছে (মূল agent যাচাই করেছে)
| জিনিস | কোড |
|---|---|
| চায়না থেকে কেনা (Purchase), ৮ ধাপ: China purchased → Factory pickup → China port shipped → Chittagong arrived → Unloaded → In transit to warehouse → Warehouse unloaded → Received | `app/Models/Purchase.php` (`FLOW`, `TRANSITIONS`), `PurchaseWorkflowService::transition()`, web `Filament/Resources/Purchases` (View page-এ `advanceStatus`, `cancelPurchase`) |
| PI / CI / PL কাগজ তৈরি | Purchase View/Edit page-এর "Generate PI/CI/PL" action |
| LC file: ব্যাংক, margin, বীমা, PSI, জাহাজ, B/L, container, তারিখ; `stage` (PI received → LC opened → Under inspection → On vessel → Port clearance → Cleared); `doc_status` | `app/Models/LcFile.php`, `LcFileService` (`nextStage()`, `formData()`), web Trade Portal `Filament/Trade/Resources/LcFiles` (permission `trade.lc`) |
| LC-র কাগজ: Opening Letter, Beneficiary's Certificate, Detail Packing List, Shipment Advice, DRL; কোন কাগজে কী তথ্য বাকি | `LcFile::DOCUMENTS`, `LcFile::missingFor()` |
| Landed cost (C&F agent, ব্যাংক ইত্যাদির খরচ, প্রতি পণ্যের আসল খরচ, stock-এ বসানো) | `LandedCostLine`, `LandedCostService` (`applyToStock()`), web `LcFiles/Pages/LandedCost.php` |
| Shipment আর Container (status, কবে ছাড়ল, কবে পৌঁছাবে) | `Shipment`, `Container`, web `Filament/Resources/Shipments`, `Containers` |
| গুদামে মাল ঢোকা | `PurchaseReceipt`, Trade `GoodsIn` |
| Supplier-এর পাওনা আর পেমেন্ট | `Supplier`, `SupplierPayment`, `SupplierAccountService` |

App-এ এখন যা আছে:
- `OfficeInventoryController`-এ purchase তালিকা, একটা purchase দেখা আর পরের ধাপে নেওয়া, আর supplier তালিকা আছে।
- App-এ এগুলো দেখায় `InventoryScreens.kt`।
- CEO হোমের **Warehouse** টাইল এখন সোজা `Routes.Inventory` খোলে।

## তোমার কাজ
প্রতিটা ধাপ ছোট রাখবে। প্রতিটা ধাপের শেষে test পাস করিয়ে commit করবে।

**W0. যাচাই**
- উপরের টেবিলের প্রতিটা জিনিস কোডে খুলে দেখো।
- ওয়েবে কোন permission লাগে, কোন বোতাম কখন দেখা যায়, কোনটা শুধু দেখা আর কোনটা বদলানো: সব নোট করো।
- নোট লিখবে `docs/mobile-app/WAREHOUSE-PLAN.md`-এ।
- Trade Portal (`trade.lc`) কোন কোম্পানিতে খোলে, সেটাও লিখবে।

**W1. Warehouse হোম**
- CEO হোমের Warehouse টাইল খুলবে নতুন **Warehouse Center**।
- ওপরে Bento সারাংশ থাকবে:
  - পথে আছে কতটা import
  - বন্দরে আছে কতটা
  - LC খোলা আছে কতটা
  - গুদামে stock কত
- নিচে টাইল থাকবে: **Imports**, **LC files**, **Shipments**, **Stock**। Stock মানে এখনকার Inventory পেজ।
- স্টাফের ERP হোমের Inventory/Purchasing আগের মতোই থাকবে।

**W2. Imports**
- Purchase-এর তালিকা, ৮ ধাপের progress সহ।
- একটা import-এর পূর্ণ পেজে থাকবে:
  - supplier আর পণ্য
  - টাকা (server-এর সংখ্যা)
  - ধাপের ইতিহাস
  - shipment
  - LC file-এর সারাংশ
  - "পরের ধাপে নাও" বোতাম, নোট সহ
  - বাতিল বোতাম, ওয়েবের নিয়মে
- PI, CI আর PL PDF download করে ফোনে খোলা যাবে। কাগজ খোলার ধরন হবে `rememberDocumentOpener`-এর মতো।

**W3. LC file**
- তালিকা আর পূর্ণ পেজ। পেজে থাকবে stage, doc_status আর মূল তথ্য: ব্যাংক, LC মূল্য, জাহাজ, B/L, ETA।
- "পরের stage" বোতাম থাকবে, `LcFileService::nextStage()` দিয়ে।
- LC-র ৫টা কাগজের PDF download করা যাবে। কোনো কাগজের তথ্য বাকি থাকলে দেখাবে কী বাকি (`missingFor`)।
- LC তৈরি আর সব ঘর সম্পাদনা **app-এ নয়**। ঘর অনেক বেশি, ওটা ওয়েবেই থাকবে। পেজে একটা ⓘ দিয়ে লিখে দেবে যে এটা ওয়েবে করতে হয়।

**W4. Shipments আর Containers**
- তালিকা দেখাবে: status, ETD/ETA, কোন import-এর।
- ওয়েবে যদি status বদলানো যায়, app থেকেও বদলানো যাবে, একই নিয়মে।

**W5. Landed cost**
- worksheet দেখা: মালের দাম, খরচের লাইন, প্রতি পণ্যের আসল খরচ।
- খরচের লাইন যোগ করা যাবে।
- "Stock-এ বসাও" বোতাম, শুধু যার permission আছে। ওয়েবের মতো confirm চাইবে।

**W6 (সময় থাকলে).** Supplier-এর পাওনা আর পেমেন্টের তালিকা, শুধু দেখার জন্য।

## কোডের নিয়ম (`NEW-SESSION-PROMPT.md`-এর মতো)
- **সার্ভার:**
  - নতুন controller `app/Http/Controllers/Api/MobileApp/OfficeWarehouseController.php`। নমুনা `OfficeInventoryController.php`।
  - কোম্পানি আসবে `ImsOfficeCompanies` থেকে। কাজ হবে `CompanyContext::within()`-এর ভেতরে।
  - ভুল হলে status 422 আর `{'ok':false,'error':'refused','message':...}`। অন্যের জিনিস হলে 404।
- **Routes:** `routes/api.php`-এর office group-এ, একটা `// Warehouse (W1–W6)` comment-এর নিচে **এক জায়গায়**। তাহলে merge সহজ হবে।
- **Test:** `tests/Feature/Api/MobileAppWarehouseTest.php`। প্রতিটা route-এর জন্য অন্তত এগুলো থাকবে:
  - ঠিকমতো কাজ করে
  - permission না থাকলে 403
  - অন্য কোম্পানির জিনিস হলে 404
  - ভুল ধাপ হলে 422
- **App:**
  - নতুন ফাইল `ui/pages/WarehouseScreens.kt`।
  - `Api.kt`, `Repository.kt` (`SampleData`-সহ, sample-এ ৪-৫টা import আর ২টা LC) আর `MainActivity.kt`-এ নিজের অংশ একটা comment block-এর নিচে এক জায়গায় রাখবে।
  - Strings EN আর BN দুটোতেই থাকবে। নতুন key-র নাম শুরু হবে `wh_` দিয়ে।
- **ডিজাইন:** `SoftBento.kt`-এর `BentoSummary`, `BentoCard`, `SoftListRow`, `WhitePillButton` ব্যবহার করবে।
  - প্রতিটা তালিকা পেজের ওপরে Bento সারাংশ থাকবে।
  - ফাঁকা পেজ বা কালো ভারী ব্লক চলবে না।
  - ধাপ দেখাতে নরম progress দেবে।
- **শেষে যা করবে:**
  - `CHANGELOG.md`-এ Unreleased → Added
  - `UPDATE_NOTES.md`
  - `docs/mobile-app/ARCHITECTURE.md`-এ নতুন পেজগুলো
  - `docs/codebase-map/`-এ নতুন controller
  - বাকি থাকা কাজ লিখবে `WAREHOUSE-PLAN.md`-এ
- **চেক:**
  - `.\gradlew.bat assembleDebug`
  - `.\gradlew.bat testDebugUnitTest`
  - `php artisan test --filter="MobileApp|ImsAppStringsParity"`, **`--env` ছাড়া**

শেষ হলে মালিককে ছোট করে বলো: কী হলো, কোন branch-এ আছে, আর ফোনে দেখা বাকি (মূল agent দেখবে)।
