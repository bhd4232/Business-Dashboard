# ZamZam One — পূর্ণ ERP audit (industrial ERP-এর মাপে)

> মালিকের নির্দেশ 2027-01-02 (বাংলায়): ZamZam One app আর তার web অংশ industrial ERP-গুলোর মাপে পুরো audit করো। মূল লক্ষ্য মনে রাখো: তিনটা portal-এর মধ্যে প্রধান **CEO Executive Command Center** হবে খুব দ্রুত, হালকা, আধুনিক আর এমন একজনের জন্য সহজ, যিনি tech বোঝেন না, শুধু WhatsApp-এ কথা বলেন। কোন feature আনা যায়, কোনটা যায় না, দেখো; warehouse, accounting আর stock-এর অসম্পূর্ণ feature সম্পূর্ণ করো। আর মনে রাখো: এই Business Dashboard ধীরে ধীরে পুরোটাই ZamZam One-এ চলে আসবে।
>
> এই ফাইলটা সেই audit-এর ফল। প্রতিটা দাবি code পড়ে লেখা (commit `57f9e95`-এর ওপর, branch `claude/jolly-davinci-nph2kb`)। তুলনার মাপকাঠি: SAP Business One, Odoo, ERPNext / Frappe, Tally Prime (বাংলাদেশে বেশি চলে), Microsoft Dynamics 365 Business Central।

---

## ০. এক পাতায় ফল

| বিষয় | অবস্থা |
|---|---|
| **Investment (IMS v2)** | প্রায় পুরোটা app-এ। কয়েকটা টাকার form এখনো শুধু web-এ (§৩.১)। industrial ERP-তে এমন module থাকে না; এটা আমাদের নিজের শক্তি। |
| **Warehouse → Import (চীন → LC/TT → চট্টগ্রাম → গুদাম)** | খুব ভালো, বেশিরভাগ ERP-র চেয়ে এগিয়ে (PI, ব্যাংক letter, LC copy যাচাই, landed cost)। |
| **Stock** | দেখা, কম-স্টক, সংশোধন, গুদাম বদল আছে। **ছিল না: পণ্যের স্টকের খাতা (item ledger) আর গুদাম-ভিত্তিক হিসাব** → এই audit-এ বানানো হলো (§৫)। বাকি: গোনা-সেশন, supplier-কে মাল ফেরত, batch/মেয়াদ, মূল্যায়নের নিয়ম। |
| **Selling** | বিক্রি কোথায় কত, লাভ, বাকি, রিপোর্ট: আছে। credit note / ফেরতের টাকার হিসাব নেই। |
| **Accounts** | Cash-book ধরনের (প্রতি account-এ টাকা এলো/গেল)। CEO-র জন্য ঠিক মাপের। কিন্তু industrial ERP-র **double-entry general ledger, chart of accounts, trial balance, আসল P&L / Balance Sheet** নেই — এটা মালিকের সিদ্ধান্তের বিষয় (§৪.১)। "টাকা এলো" (credit voucher) app-এ এখনো নেই। |
| **Security** | **একটা ফাঁক পাওয়া গেল ও বন্ধ হলো:** app-এর Products API "কেনা দাম দেখার অনুমতি" ছাড়াই কেনা দাম পাঠাত ও বদলাতে দিত (§৫.১)। |
| **CEO-র জন্য সহজ** | হোম পরিষ্কার (মালিকের 2026-12-10 সিদ্ধান্ত), ভাষা সহজ বাংলা, ⓘ নিয়ম। বাকি: ভেতরের কিছু পাতায় কাজ অনেক গভীরে; WhatsApp-অভ্যস্ত মানুষের জন্য "দিনের খবর" push আর এক-চাপে WhatsApp-এ পাঠানো সবচেয়ে বড় লাভ দেবে (§২)। |
| **Web → ZamZam One** | ZamZam One-এর desktop layout (`/zamzam-one/`) তৈরি, তাই web panel ধীরে ধীরে সরানো সম্ভব। ধাপের পরিকল্পনা §৬-এ। |

---

## ১. কী দেখে audit হলো

- `docs/mobile-app/CONTEXT.md` (মালিকের সব সিদ্ধান্ত), `APP-VISION.md`, `DESIGN.md`, `ACCOUNTS-PLAN.md`, `SELLING-PLAN.md`, `WAREHOUSE-PLAN.md`, `DESKTOP-WEB-PLAN.md`।
- Server: `routes/api.php`-এর `api/v1/app/office/*` আর `investor/*` — প্রায় ৪০০টা route, ৪৪টা controller (`app/Http/Controllers/Api/MobileApp/`)।
- App: `ims-app/shared/.../ui/` — প্রায় ১৫০টা screen (CEO, Staff, Manager, Investor)।
- Web ERP: `app/Filament/Resources/` (৯০+ resource), `app/Filament/Pages/` (৭০+ পাতা), ১৩টা cluster।
- Gemini-র test থেকে খোলা সমস্যা: `ims-app-testing/fixes/open/` (CEO-036, INV-007, STF-001 … STF-015)।

---

## ২. CEO Executive Command Center: non-tech মালিকের চোখে

**যা ঠিক আছে (বদলাবেন না):**
- হোমে শুধু চারটা 3D tile (Investment, Warehouse, Website, Office) + Accounts কার্ড + Quotations কার্ড + "More work"। উপরে কোনো ভিড় নেই।
- প্রতিটা টাকার সংখ্যা server থেকে আসে, app নিজে যোগ করে না। "debit / credit" শব্দ কোথাও নেই, শুধু "এলো / গেল / পাব / দেব"।
- প্রতিটা তারিখ ক্যালেন্ডার থেকে; ব্যাখ্যা ⓘ-তে; ভুলের বার্তা কী করতে হবে বলে।
- দ্রুততা: পাতা cache-এ থাকে, হোম ফোনে রাখা, loading-এ shimmer।

**যা উন্নত করা যায় (মালিকের ছোট সম্মতি লাগবে, নতুন ব্যবসার নিয়ম লাগবে না):**

| # | প্রস্তাব | কেন (WhatsApp-অভ্যস্ত মানুষের জন্য) | নিয়ম কোথা থেকে |
|---|---|---|---|
| C1 | **সন্ধ্যার "আজকের খবর" push**: আজ কত বিক্রি, কত টাকা এলো/গেল, কী অনুমোদনের অপেক্ষায়, কোন import আটকে আছে। চাপলে সংশ্লিষ্ট পাতা। | তিনি app খুলে খুঁজবেন না; WhatsApp-এর মতো খবর নিজে আসুক। হোমে Business Health ফেরত আনার দরকার নেই (মালিক 2026-12-10 সরিয়েছেন)। | `OfficeController::health()`, `SellingFigures`, `AccountsFigures`, `ImportAlerts` — সব আগে থেকেই আছে। শুধু সময় (যেমন রাত ৮টা) মালিক বলবেন। |
| C2 | **যেকোনো সংখ্যা / রিপোর্ট "WhatsApp-এ পাঠান"** এক চাপে (ছবি বা ছোট লেখা)। | তিনি হিসাব accountant বা partner-কে WhatsApp-এই পাঠান। | ফোনের share sheet (Document Scanner-এ আগে থেকে আছে)। |
| C3 | **অনুমোদন push থেকেই** ("অনুমোদন / পরে দেখব")। | দুই চাপে কাজ শেষ। | `VoucherService`, `MoneyConfirmationService` — একই অনুমতি। নিরাপত্তার জন্য আঙুলের ছাপ/PIN চাওয়া উচিত। |
| C4 | **বড় লেখার মোড** (ফোনের font size মেনে চলা ঠিকমতো যাচাই)। | বয়স্ক বা ব্যস্ত মানুষ ছোট লেখা পড়েন না। | শুধু design। |
| C5 | **"কোথায় টাকা হারাচ্ছে" এক কার্ডে**: লোকসানে বিক্রি, অনেক দিন না-বিকানো মাল, পুরোনো বাকি, বন্দরে আটকে থাকা মাল। | ACCOUNTS-PLAN-এ মালিক এটাই চেয়েছিলেন। | `SellingFigures::attention()`, `ImportAlerts`, Customer dues report — আছে। "কত দিন না বিকালে খারাপ" নতুন নিয়ম, তাই শুধু সেটা মালিককে জিজ্ঞেস করতে হবে। |

**যা CEO দিকে আনা উচিত নয়:** voucher-এর লাইন-বাই-লাইন form, chart of accounts, journal, সেটিংস, ব্যবহারকারী/role, AI/Ads-এর কারিগরি পাতা। এগুলো Staff বা web-এ থাকুক; CEO শুধু ফল দেখবেন আর অনুমোদন দেবেন (SAP/Dynamics-এর "approver" মোবাইল app-ও ঠিক এটাই করে)।

---

## ৩. Module ধরে তুলনা (industrial ERP ↔ আমাদের web ↔ ZamZam One)

চিহ্ন: ✅ আছে · 🟡 আংশিক · ❌ নেই · — দরকার নেই।

### ৩.১ Investment (IMS v2) — industrial ERP-তে এমন কিছু নেই

| কাজ | Web | App |
|---|---|---|
| Investor, KYC, nominee, papers, invite | ✅ | ✅ (nominee বদল শুধু web) |
| Group / project, update, feed | ✅ | ✅ |
| Profit proposal → settlement → payout | ✅ | ✅ (settlement void, payout batch CSV শুধু web) |
| Top-up / জরুরি টাকা তোলা অনুমোদন, draft edit | ✅ | ❌ (web-এর টাকার form লাগে) |

### ৩.২ Inventory / Stock

| Industrial ERP feature | আমাদের web | ZamZam One | মন্তব্য |
|---|---|---|---|
| পণ্য, category, ধরন (variant) | ✅ | ✅ | |
| একাধিক গুদাম, গুদাম-প্রতি স্টক | ✅ | 🟡 → ✅ | তালিকায় গুদাম filter ছিল; **পণ্য-প্রতি গুদামের ভাগ এখন স্টকের খাতায়** (§৫.২)। STF-002 এর একটা অংশ মেটে। |
| **Item ledger / stock card** (প্রতিটা আসা-যাওয়া, পরে কত রইল) | ✅ (Stock Movements তালিকা) | ❌ → ✅ | **এই audit-এ বানানো** (§৫.২)। |
| সংশোধন, নষ্ট, গুদাম বদল | ✅ | ✅ | |
| Re-order level, কম-স্টক সতর্কতা | ✅ | ✅ | |
| **Re-order-এ কেনার প্রস্তাব** (কত আনতে হবে) | ❌ | ❌ | নতুন নিয়ম (কত দিনের মাল রাখবেন) → মালিক। |
| **গোনা-সেশন (physical / cycle count)** — পুরো গুদাম গুনে, পার্থক্য অনুমোদনে | 🟡 (Stock Desk-এ এক পণ্যের "গুনে মেলানো") | ❌ | এক পণ্য গোনা app-এ আনা যায় (নিয়ম আছে)। পুরো সেশন + অনুমোদন নতুন প্রক্রিয়া → মালিক। |
| Serial number | 🟡 (Trade-এ machine serial, lithium battery QR) | 🟡 | |
| Batch / lot, মেয়াদ | ❌ | ❌ | ব্যবসায় (solar, knitting machine, gift) এখন দরকার কম → পরে। |
| মূল্যায়ন (FIFO / গড় দাম) | ❌ (শুধু `cost_price × stock`) | ❌ | হিসাবের নীতি → মালিক + accountant। |
| Stock pool (দুই company এক মাল) | ✅ | 🟡 (সংখ্যা দেখায়, pool চালানো web) | |
| বারকোড/QR দিয়ে খোঁজা | 🟡 | 🟡 (battery QR আছে) | STF-015: নতুন order ও স্টকে scan — নিয়ম লাগে না, আনা যায়। |

### ৩.৩ Purchasing / Import

| Industrial ERP feature | Web | App | মন্তব্য |
|---|---|---|---|
| Purchase order → ধাপ → মাল পৌঁছানো | ✅ | ✅ | ৮ ধাপ, তারিখ সংশোধন সহ। |
| LC, TT, ব্যাংক letter, PI/CI/PL | ✅ | ✅ | বেশিরভাগ ERP-র চেয়ে ভালো। |
| Landed cost (খরচ ভাগ করে প্রতি পিসের দাম) | ✅ | ✅ | কিন্তু দুই রকম হিসাব (purchase পাতা বনাম LC) — মালিক ঠিক করবেন কোনটা আসল (ACCOUNTS-PLAN §৬ gap 2)। |
| GRN (মাল গ্রহণের রসিদ) | ✅ `PurchaseReceipts` | ❌ | দেখানো আনা যায়। |
| **Supplier-কে মাল ফেরত / debit note** | ❌ | ❌ | নতুন নিয়ম → মালিক। |
| Supplier-এর খাতা (কত দিলাম, কত বাকি) | ✅ Supplier report / account | 🟡 (বাকির তালিকা আছে, খাতা নেই) | আনা যায় (নিয়ম আছে)। |
| Supplier order (1688 import) | ✅ | ❌ | Staff দিকে আনা যায়। |

### ৩.৪ Sales / CRM / Courier

| Industrial ERP feature | Web | App | মন্তব্য |
|---|---|---|---|
| Quotation → order → challan → টাকা | ✅ | ✅ | |
| ক্রেতার বাকি, আদায় | ✅ | ✅ | |
| **Credit note / ফেরতের টাকা** | 🟡 (ফেরত পরিমাণ, courier return) | 🟡 | টাকা ফেরতের আলাদা দলিল নেই → মালিক। |
| Courier booking, sync, fraud check, return | ✅ | ✅ | |
| **Parcel / return scan** (ফোনের camera দিয়ে) | ✅ (`ScanParcels`, `ScanReturns`) | ❌ | ফোনেই সবচেয়ে কাজের → আনা উচিত, নিয়ম আছে। |
| Unified Inbox (WhatsApp/Messenger) | ✅ | ❌ | বড় কাজ; WhatsApp Web নিয়ম (`docs/whatsapp-web-rules.md`) মেনে Staff দিকে। |
| Lead, follow-up | ✅ | 🟡 (website lead আছে, sales follow-up নেই) | |
| Reseller | ✅ | 🟡 (অনুমোদন, payout) | commission/deposit পরে। |

### ৩.৫ Accounts / Finance

| Industrial ERP feature | Web | App | মন্তব্য |
|---|---|---|---|
| Bank / cash / bKash account, ব্যালান্স | ✅ | ✅ | |
| টাকা সরানো, supplier-কে দেওয়া, খরচ | ✅ | ✅ | |
| Voucher (maker-checker অনুমোদন) | ✅ | ✅ (যাচাই/অনুমোদন/বাতিল) | |
| **"টাকা এলো" (credit voucher লেখা)** | ✅ | ❌ | ACCOUNTS-PLAN ধাপ ৩-এর বাকি অংশ; নিয়ম আছে → আনা যায়। |
| খরচের রসিদ scan → খরচ | ✅ (`ExpenseScans` OCR) | ❌ | app-এ scanner আছে; জোড়া দিলেই হয়। |
| লাভের রিপোর্ট, খরচ, খাতা, বাকি (PDF/Excel) | ✅ | ✅ | |
| **Double-entry general ledger + chart of accounts** | ❌ (প্রতি account-এ এক-লাইনের `transaction_ledgers`: direction + amount) | ❌ | §৪.১ |
| Trial balance, আসল P&L, Balance sheet, Cash flow | 🟡 (Cash Book-এর সরল balance sheet, Profit report) | 🟡 | §৪.১ |
| ব্যাংক reconciliation | 🟡 (শুধু IMS-এ bank statement import) | ❌ | মালিক ব্যাংক integration চান না (2026-12-26); হাতে মেলানো পরে ভাবা যায়। |
| VAT / Mushak, TDS | ❌ | ❌ | accountant + মালিক। |
| Fixed asset, depreciation | ❌ | ❌ | machine ব্যবসায় কাজে আসবে → পরে, মালিক। |
| Budget, cost center | ❌ | ❌ | পরে। |
| বছর বন্ধ / period lock | ❌ | ❌ | GL এলে লাগবে। |
| Multi-currency | 🟡 (Exchange rate, import-এ USD) | 🟡 | |

### ৩.৬ যা ERP-তেই নেই

- **HR / payroll / attendance** (`13_HR_MODULE_PLAN.md` শুধু পরিকল্পনা)।
- **Manufacturing / MRP** — ব্যবসায় দরকার নেই (আমরা বানাই না, আনি ও বেচি)।
- **Project costing** — IMS project-এ টাকার হিসাব আছে, সাধারণ project costing নেই।

---

## ৪. কোনটা করা যায়, কোনটা যায় না

### ৪.১ মালিকের সিদ্ধান্ত লাগবে (নতুন ব্যবসার নিয়ম বা বড় বদল)

1. **Double-entry accounting (chart of accounts, journal, trial balance, আসল P&L ও Balance Sheet)।** এখনকার হিসাব cash-book: প্রতিটা account-এ "এলো/গেল"। CEO-র দেখার জন্য এটা যথেষ্ট ও সহজ। কিন্তু auditor, ব্যাংক loan, tax-এর জন্য industrial ERP-র মতো বই লাগবে। **সুপারিশ:** পেছনে (server-এ) double-entry যোগ করা — প্রতিটা এখনকার লেনদেন নিজে থেকে journal লেখে — আর CEO-র পর্দা এখনকার মতোই সরল থাকে। বড় কাজ, আলাদা পরিকল্পনা লাগবে, accountant-এর সাথে chart of accounts ঠিক করতে হবে।
2. **পুরো গুদাম গোনার সেশন** (গোনা চলাকালীন বিক্রি বন্ধ? পার্থক্য কে অনুমোদন করবে? কত টাকার বেশি হলে CEO?)।
3. **Supplier-কে মাল ফেরত / debit note** আর **ক্রেতাকে টাকা ফেরত / credit note**।
4. **স্টকের মূল্যায়ন**: এখন `cost_price × stock`। FIFO না গড় দাম? Landed cost-এর কোন হিসাব আসল (purchase পাতা না LC)?
5. **Re-order প্রস্তাব**: কত দিনের মাল হাতে রাখতে চান।
6. **অনুমোদনের সীমা**: কত টাকার বেশি হলে CEO-কেই অনুমোদন দিতে হবে।
7. **VAT / Mushak, fixed asset, payroll** — প্রতিটা আলাদা সিদ্ধান্ত।
8. **ব্যাংক loan আর LC margin** (আগে থেকেই খোলা, ACCOUNTS-PLAN)।
9. **C1–C5** (§২): শুধু সময় বা সম্মতি।

### ৪.২ এখনই করা যায় (ERP-তে নিয়ম আছে, শুধু app-এ আনা)

অগ্রাধিকার অনুযায়ী:

| # | কাজ | দিক | web-এ কোথায় |
|---|---|---|---|
| ✅ A1 | কেনা দামের অনুমতির ফাঁক বন্ধ | সব | `ProductForm`, `ProductsTable` (`canSeeCostPrice`) |
| ✅ A2 | পণ্যের স্টকের খাতা + গুদাম-প্রতি স্টক | CEO Stock, Staff, Products | Stock Movements |
| ✅ A3 | "টাকা এলো" (credit voucher) Accounts Center-এ | CEO | Vouchers |
| ✅ A4 | খরচের রসিদ scan → খরচ — হিসাব → "খরচ লিখুন"-এর উপরে "রসিদের ছবি থেকে পড়ুন" (ওয়েবসাইটের Smart Scan আর Publish) | CEO Accounts, Staff | Expense Scans |
| ✅ A5 | Courier parcel / return scan — স্টাফ → অর্ডার → স্ক্যান বোতাম: "এগিয়ে দিন" (Scan parcels) আর "ফেরত এসেছে" (Scan returns), এক উইন্ডোতে | Staff | Scan Parcels, Scan Returns |
| ✅ A6 | Supplier-এর খাতা (গুদাম → পারচেজ → সাপ্লায়ার → একজন সাপ্লায়ার) | CEO Warehouse, Staff | Supplier report / Supplier account |
| ✅ A7 | এক পণ্য গুনে মেলানো (Stock Desk-এর "count") — স্টকের "সমন্বয় / নষ্ট" ফর্মে "গণনা" | Staff, CEO | Stock Desk |
| ✅ A8 | গুদাম বদলের ইতিহাস, গুদামের স্টক — নতুন পাতা লাগেনি: পণ্যের "স্টকের খাতা" (A2) গুদাম-প্রতি স্টক দেখায় আর প্রতিটা গুদাম বদল "Warehouse transfer" নামে দেখায় (গুদাম বেছে ছাঁকা যায়); স্টক তালিকায় গুদাম filter আগেই আছে। আলাদা কোম্পানি-জোড়া তালিকা = বাড়তি পাতা (মালিকের নিয়ম ২০২৭-০১-০২), তাই করা হয়নি। | Staff | Warehouse transfer history / stock report |
| ✅ A9 | GRN — import-এর পাতায় নয়, সাপ্লায়ারের হিসাবে (A6-এর সাথে; নিচে §৫.৪) | CEO, Staff | Purchase Receipts |
| A10 | Gemini test-এর খোলা সমস্যা: CEO-036, INV-007, STF-001 … STF-015 | সব | `ims-app-testing/fixes/open/` |

### ৪.৩ app-এ আনা উচিত নয় (web / super admin-এ থাকুক, যতদিন না আলাদা সিদ্ধান্ত হয়)

- Users, role, permission, company সেটিংস, backup, deploy, error log — ভুল চাপে পুরো ব্যবসা বন্ধ হতে পারে।
- AI tool, image/video generation, Meta Ads — ফোনে ভারী, CEO-র রোজকার কাজ নয়।
- Storefront-এর কারিগরি সেটিং (payment gateway, redirect, meta event)।

---

## ৫. এই audit-এ যা বানানো হলো

### ৫.১ কেনা দামের অনুমতি (security fix)

- **সমস্যা:** `GET office/products`, `GET office/products/{company}/{id}` সবাইকে `cost_price` পাঠাত; `POST`/`PATCH` অনুমতি ছাড়াই কেনা দাম লিখতে দিত। Web-এর product তালিকা ও form কেনা দাম দেখায় শুধু `inventory.view_cost_price` (বা super admin) থাকলে। কোনো built-in role-এর এই অনুমতি নেই, তাই Inventory Staff-রা app-এ এমন দাম দেখছিলেন যা web-এ দেখতে পান না।
- **ঠিক করা:** অনুমতি না থাকলে `cost_price` = `null`, সাথে `can_see_cost_price`; বদলানোর চেষ্টা উপেক্ষা; নতুন পণ্যে কেনা দাম চাওয়া হয় না (web-এর লুকানো ঘরের মতো ০ হয়)। App লাইন ও ঘর লুকায়। পুরোনো app version ০ দেখাবে, আসল দাম নয়।
- Test: `MobileAppProductsApiTest::test_buying_price_is_only_shown_and_changed_with_the_cost_price_permission`, app-এ `ApiJsonStockCardTest::aHiddenBuyingPriceStaysNull`।
- **আরও দেখার:** Warehouse-এর নতুন purchase form-এর পণ্যের তালিকা আর Manager portal-এর stock item কেনা দাম পাঠায়। দুটোই কেনার কাজের ভেতর (web-এও purchase form-এ দাম থাকে), তাই বদলানো হয়নি; মালিক চাইলে একই নিয়মে আনা যায়।

### ৫.২ স্টকের খাতা (Stock card)

- **কেন:** SAP-এর "Inventory Audit Report", Odoo-র "Moves History", Tally-র "Stock Item Vouchers" — যেকোনো ERP-তে একটা পণ্যের প্রতিটা আসা-যাওয়া আর তারপর কত রইল, এটা সবচেয়ে মৌলিক পাতা। App-এ ছিল না; CEO বা staff কেউ ফোন থেকে জানতে পারতেন না "মাল কমল কেন"।
- **কোথায়:** পণ্যের পাতায় (Warehouse → Stock, Staff Inventory, Products — সবাই একই পাতা খোলে), দাম কার্ডের নিচে "স্টকের খাতা" কার্ড:
  - উপরে গুদামের chip: "সব" আর প্রতিটা গুদাম, পাশে কতগুলো আছে। চাপলে শুধু সেই গুদাম।
  - নিচে নতুন থেকে পুরোনো: কী হলো (কেনা, বিক্রি, ফেরত, নষ্ট, সংশোধন, বদল), তারিখ, গুদাম, কোন order/purchase, কারণ; ডানে +/− সংখ্যা আর "রইল"।
  - শেষ ৬০টা; বাকিগুলোর সংখ্যা, আর ⓘ-তে বলা থাকে web-এর "স্টক চলাচল"-এ আছে।
- **নিয়ম:** সব সংখ্যা ledger-এর নিজের (`StockMovementService`, `StockMovement::signed_quantity`, `textForScreen`, `RecordReference`)। "রইল" = এখন তাকে যা আছে থেকে নতুনগুলো পেছনে বাদ দিয়ে। Stock-pool পণ্য (কয়েক company মিলে এক মাল) আর ধরন-ওয়ালা পণ্যে "রইল" দেখানো হয় না, কারণ সেখানে এক পণ্যের ledger পুরো ছবি দেয় না।
- **API:** `GET api/v1/app/office/inventory/{company}/products/{product}/card?warehouse_id=` (অনুমতি `inventory.view`, অন্য company → 404)।
- Test: `MobileAppInventoryApiTest::test_stock_card_shows_each_warehouse_and_the_running_balance`, app-এ `ApiJsonStockCardTest`।

### ৫.৩ "টাকা এলো" (A3, credit voucher)

- **কেন:** Accounts Center-এ টাকা সরানো, supplier-কে দেওয়া আর খরচ লেখা ছিল, কিন্তু "কাস্টমার টাকা পাঠিয়েছে" লেখার উপায় ছিল না। CEO WhatsApp-এ "টাকা পাঠালাম" দেখেন, এখন ফোন থেকেই লিখতে পারেন।
- **কোথায়:** হিসাব → "টাকা এলো"। কোন অ্যাকাউন্টে এলো, কত, কোন কাস্টমার (নাম বা ফোন দিয়ে খোঁজা, না দিলেও চলে), কোন অর্ডারের (টিক, বাকি দেখায়), কীভাবে জানলেন (WhatsApp, SMS …), ট্রানজেকশন আইডি, নোট।
- **নিয়ম:** web-এর credit voucher-ই (`VoucherService::submit()`, সবসময় customer payment), অনুমতি `voucher.create`। তাই এটা সাথে সাথে টাকা যোগ করে না: কেউ যাচাই আর তারপর অনুমোদন দিলে যোগ হয় (হিসাব → অনুমোদনের অপেক্ষায় ভাউচার)। অর্ডারগুলো একই কাস্টমারের না হলে সার্ভিস নিজেই ফেরায়। অ্যাকাউন্ট company-র নিজের হতে হবে।
- **API:** `POST api/v1/app/office/accounts/{company}/money-in`, `GET …/money-in/customers?q=`, `GET …/money-in/customers/{customer}/invoices`; `options`-এ `can.money_in`, `confirmation_sources`।
- Test: `MobileAppAccountsVouchersTest::test_money_came_in_makes_a_waiting_credit_voucher_through_the_voucher_service`, app-এ `ApiJsonMoneyInTest`।
- **বাকি:** web form-এর মতো ছবি (attachment) যোগ করা এখনো app-এ নেই; দরকার হলে পরে।

### ৫.৪ সাপ্লায়ারের হিসাব + মাল গ্রহণ (A6 + A9)

- **কোথায়:** গুদাম → পারচেজ → সাপ্লায়ার → একজন সাপ্লায়ারে চাপ দিলে "সাপ্লায়ারের হিসাব" (মালিকের নিয়ম ২০২৭-০১-০২: প্রতিটা জিনিস তার নিজের জায়গায়, নতুন দরজা নয়)।
- **কী দেখায়:** ওয়েবসাইটের Supplier Account রিপোর্টের হিসাবটাই, লাইন ধরে (রিসিভ করা মালের মূল্য − উনি যা নিয়েছেন − কাস্টমার অ্যাডভান্স − আমরা যা দিয়েছি = সাপ্লায়ার আর পাবে); প্রতিটা পণ্য (এসেছে, কম, ভাঙা, বিক্রি, স্টকে); মাল গ্রহণ (GRN) — প্রতিটা ডেলিভারি, পিস, কম, ভাঙা, মূল্য; আর পেমেন্ট। শুধু দেখা।
- **A9 কেন import-এর পাতায় নয়:** ERP-তে GRN (`PurchaseReceipt`) কোনো import/purchase-এর সাথে যুক্ত নয় — এটা সাপ্লায়ারের একেকটা ডেলিভারি, আর সাপ্লায়ারের হিসাব এগুলো থেকেই হয়। তাই এর জায়গা সাপ্লায়ারের হিসাব; import-এর সাথে জোড়া দিতে হলে নতুন নিয়ম বানাতে হতো, সেটা করা হয়নি।
- **নিয়ম ও অনুমতি:** `SupplierAccountService::statement()` / `SupplierStatement::lines()` (ওয়েবের মতো), অনুমতি `purchasing.view` (সাপ্লায়ার তালিকার মতোই; ওয়েবেও `viewAny Supplier`)।
- **API:** `GET api/v1/app/office/warehouse/suppliers/{company}/{supplier}` (`OfficeSupplierAccountController`)। Test: `MobileAppSupplierAccountTest`, app-এ `ApiJsonSupplierAccountTest`।

---

## ৬. Business Dashboard → ZamZam One: ধাপে ধাপে

**মূল নীতি:** Laravel server থাকবে — সে-ই সব নিয়মের এক জায়গা আর API। "Replace" মানে web-এর Filament পাতাগুলোর জায়গায় ZamZam One-এর পাতা (ফোনে app, কম্পিউটারে `/zamzam-one/`-এর desktop layout)। প্রতিটা module সরানোর সময় নিয়মটা service-এ থাকে, web আর app দুজনেই সেটা ডাকে (যেমন `ImportJourneyActions`, `DeliveryChallanService`, `TradeCashBookService`) — কখনো app-এর জন্য আলাদা নিয়ম নয়।

**একটা module "সরানো হলো" বলা যাবে যখন:** (১) web-এর ওই পাতার সব কাজ app-এ আছে, একই অনুমতিতে; (২) feature test + app-এর JSON test; (৩) দুই ভাষা; (৪) desktop layout-এ পাতাটা চওড়া পর্দায় ঠিক দেখায়; (৫) মালিক এক সপ্তাহ ব্যবহার করে ঠিক বলেছেন; তারপরই web-এর পাতাটা মেনু থেকে লুকানো (মুছে ফেলা নয়)।

| ধাপ | কী সরবে | অবস্থা |
|---|---|---|
| ১ | IMS (office + investor) | প্রায় শেষ; বাকি টাকার form (§৩.১) |
| ২ | Warehouse: import, LC, landed cost, shipment | প্রায় শেষ |
| ৩ | Stock + Purchasing-এর বাকি (A2, A6–A9) | শুরু হলো (A2) |
| ৪ | Accounts-এর বাকি (A3, A4) | ধাপ ১–৩ আংশিক আছে |
| ৫ | Sales + Courier (A5, credit note সিদ্ধান্তের পর) | বেশিরভাগ আছে |
| ৬ | CRM Inbox (WhatsApp/Messenger), follow-up, broadcast | নেই; বড় |
| ৭ | Reseller-এর বাকি, Storefront content | আংশিক |
| ৮ | (সিদ্ধান্তের পর) double-entry বই, HR/payroll | ERP-তেই নেই |
| শেষে | Settings, users, AI/Ads | web-এ থাকুক যতদিন না মালিক বলেন |

---

## ৭. পরের কাজ (প্রস্তাব)

1. মালিক §৪.১-এর প্রশ্নগুলোর উত্তর দিন — বিশেষ করে double-entry, গোনা-সেশন, ফেরত/credit note।
2. কোনো সিদ্ধান্ত ছাড়াই করা যায়: A3 → A4 → A5 → A6 → A7 → A8 → A9, আর Gemini test-এর খোলা সমস্যা (A10)।
3. C1 (সন্ধ্যার খবর) — মালিক শুধু সময় বললেই শুরু করা যায়।
