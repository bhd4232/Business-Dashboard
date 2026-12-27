# Accounts Center (CEO, Executive Command Center) — plan

> মালিকের নির্দেশ 2026-12-24/26 (বাংলায়): app-এ account-এর দিকটা কোথাও নেই। একটা company-র হিসাবের সব জরুরি দিক CEO-র Executive Command Center-এ আনতে হবে, আর **খুব সহজ** করতে হবে। Warehouse-এর import অংশে মালের যাত্রা আছে, কিন্তু টাকার দিকটা নেই।
> 2026-12-26: **ব্যাংক integration হবে না** (অনেক বড় কাজ)। তার বদলে টাকা আসা বা যাওয়ার সময় **dropdown থেকে ব্যাংক বা account বাছাই** করা হবে ("অমুক ব্যাংক থেকে এত টাকা এলো")।

## ১. নিয়ম

- প্রতিটা সংখ্যা ERP-র নিজের হিসাব থেকে আসবে। নতুন কোনো হিসাবের নিয়ম বানানো হবে না।
- ব্যাংক, নগদ, bKash/Nagad: সবই ERP-র **Account** (Accounts → type `bank` / `cash` / `mobile_banking`)। টাকার প্রতিটা কাজে "কোন account থেকে / কোন account-এ" dropdown থাকবে। তালিকায় থাকবে company-র নিজের account-গুলো (`Account::manual()`, web-এর Cash Book-এর মতোই)।
- টাকা লেখার কাজগুলো web-এর **Cash Book**-এর (`TradeCashBookService`) কাজগুলোই, একই যাচাই নিয়ে: account-এর মধ্যে টাকা সরানো (`moveMoney`), supplier-কে টাকা দেওয়া (`paySupplier`), খরচ লেখা (`recordCost`)।
- হিসাবের ভাষা (debit / credit) কোথাও দেখানো হবে না। শুধু "এলো / গেল / পাব / দেব"।
- একবারে একটা company। উপরে company বদলানোর বোতাম (Warehouse-এর মতো, phone মনে রাখে)।

## ২. কোথায় বসবে

CEO home-এর চারটা 3D tile মালিকের নিজের ছবি অনুযায়ী বানানো (2×2, মাঝে hub)। পঞ্চম tile দিলে সেই নকশা ভেঙে যায়। তাই **চার tile-এর ঠিক নিচে একটা চওড়া "Accounts" কার্ড** বসবে, "More work"-এর উপরে। কার্ডে থাকবে এখন হাতে মোট কত টাকা, আর আজ কত এলো ও কত গেল। ছুঁলে Accounts Center খোলে। মালিক চাইলে পরে অন্য জায়গায় সরানো যাবে।

## ৩. ধাপ

### ধাপ ১ (এই branch): এক নজরে টাকা, আর টাকা লেখা

**Accounts Center পাতা (উপর থেকে নিচে):**
1. Company বোতাম; সময়ের chip: আজ / ৭ দিন / এই মাস / ক্যালেন্ডার।
2. **উপরের কার্ড: এখন হাতে কত টাকা** (সব account মিলিয়ে)। ভেতরে: নগদ, ব্যাংক + mobile, আর এই সময়ে কত এলো ও কত গেল।
3. **চারটা ঘর:**
   - **পাব:** ক্রেতার কাছে বাকি।
   - **দেব:** supplier-এর বাকি।
   - **মাল:** গুদামের মালের দাম, কেনা দামে।
   - **মোট অবস্থা:** যা আছে − যা দেব।
   - এই হিসাব web Cash Book-এর Balance Sheet-এর (`TradeCashBookService::balanceSheet()`)।
4. **নজর দিন** (কিছু থাকলে তবেই দেখায়):
   - কোনো account-এর টাকা ০-র নিচে নেমেছে।
   - Voucher অনুমোদনের অপেক্ষায় আছে (কয়টা, কত টাকা, সবচেয়ে পুরোনোটা কত দিনের)।
   - Supplier-কে টাকা দিতে বাকি (কতজন, কত টাকা)।
   - ক্রেতার বাকি (কতজন, কত টাকা)।
5. **এই সময়ে লাভ:** ERP-র Profit report-এর যোগফল (`ReportService::profit()`)।
6. **টাকা কোথা থেকে এলো, কোথায় গেল:** বিক্রির টাকা, পুরোনো বাকি আদায়, supplier-কে দেওয়া, খরচ, অন্যান্য। এই ভাগগুলো Cash Book-এর নিজের (`kindLabels()`)। Account-এর মধ্যে টাকা সরানো এখানে আয়-ব্যয়ে গোনা হয় না।
7. **খরচ কোন খাতে কত:** বেশি খরচ আগে, ভাগের দাগসহ।
8. **Account-গুলো:** প্রতিটা ব্যাংক, নগদ বা bKash-এ এখন কত টাকা। ছুঁলে সেই account-এর পাতা খোলে: এই সময়ের প্রতিটা লেনদেন (কী, কার, এলো না গেল, কত), শুরু আর শেষের টাকা।
9. **টাকা লেখা** (অনুমতি থাকলে), প্রতিটায় dropdown:
   - **টাকা সরানো** (যেমন নগদ থেকে ব্যাংকে জমা): কোন account থেকে → কোন account-এ, কত, তারিখ, নোট। অনুমতি: fund transfer বানানো ও অনুমোদন (`canCreateFundTransfer` + `canApproveFundTransfer`), কারণ এটা সাথে সাথে কার্যকর হয়।
   - **Supplier-কে টাকা দেওয়া:** কোন supplier (যাদের বাকি আছে, বাকিসহ দেখায়), কোন account থেকে, কত, তারিখ, নোট। অনুমতি: `SupplierPayment` create (purchasing)।
   - **খরচ লেখা:** কোন খাত (তালিকা থেকে, অথবা নতুন নাম), কোন account থেকে, কত, তারিখ, নোট। অনুমতি: `Expense` create (accounts)।
   - তারিখ ক্যালেন্ডার থেকে বাছাই, আজ বা তার আগের দিন।
   - Account-এ যত টাকা আছে তার বেশি সরানো যাবে না। এই নিয়ম ERP-র নিজের।
10. **রিপোর্ট:** খরচ, লেনদেনের খাতা, ক্রেতার বাকি, supplier-এর বাকি, লাভ। ERP-র নিজের PDF বা Excel, অনুমতি `reports.export`।

**দেখার অনুমতি:** `accounts.view` অথবা `finance.dashboard`, আর company-টা খোলার অনুমতি। অন্য company → 404।

### ধাপ ২: Import-এর টাকা (Warehouse → Purchasing, প্রতিটা import-এ)

- পণ্যের দাম (invoice), কত advance দেওয়া হয়েছে, কত বাকি আছে (`Purchase.paid_amount`, `total_amount`, payment terms)।
- সব খরচ এক জায়গায়: bank, insurance, duty, port, CNF, PSI, truck, loading (`LandedCostLine`)।
- প্রতি পিসের আসল খরচ, আর এখন কত দামে বিক্রি হচ্ছে, লাভ থাকছে কিনা।

### ধাপ ৩: Voucher

- অনুমোদনের অপেক্ষায় থাকা voucher-এর তালিকা। CEO এক চাপে অনুমোদন বা বাতিল করবেন, ERP-র `VoucherService::verify()` / `approve()` / `reject()` দিয়ে।
- "টাকা এলো" (বিক্রি ছাড়া অন্য টাকা: মূলধন, loan, ফেরত): credit voucher, কোন account-এ এলো dropdown থেকে। ERP-র নিয়মে এটা যাচাই আর অনুমোদনের পর হিসাবে ওঠে।

### যা এখন হচ্ছে না

- **ব্যাংক integration** (মালিকের সিদ্ধান্ত 2026-12-26)।
- **ব্যাংক loan আর LC margin:** ERP-তেই নেই। আনতে হলে web-এ নতুন অংশ আর নতুন নিয়ম লাগবে, তাই মালিক আলাদাভাবে ঠিক করবেন।

## ৪. API (ধাপ ১)

| Method | Path | কী দেয় |
|---|---|---|
| GET | `office/accounts?company_id=&period=today\|week\|month\|range&from=&to=` | উপরের সব: `money` {total, cash, bank, in, out}, `position` {receivable, payable, stock, net}, `attention`, `profit`, `kinds[]`, `costs[]`, `accounts[]`, `can` |
| GET | `office/accounts/{company}/accounts/{account}?period=` | একটা account: শুরু, শেষ, এলো, গেল, লেনদেন |
| GET | `office/accounts/{company}/options` | dropdown-এর তালিকা: account (বর্তমান টাকাসহ), যাদের বাকি আছে এমন supplier, খরচের খাত |
| POST | `office/accounts/{company}/move` | টাকা সরানো |
| POST | `office/accounts/{company}/pay-supplier` | Supplier-কে টাকা দেওয়া |
| POST | `office/accounts/{company}/cost` | খরচ লেখা |
| GET | `office/accounts/{company}/report/{expenses\|ledger\|customer-dues\|supplier-dues\|profit}?period=&format=pdf\|xlsx` | ERP-র রিপোর্ট ফাইল |

## ৫. যা বানানো হলো (ধাপ ১, 2026-12-26)

- CEO হোমে চার টাইলের নিচে Accounts কার্ড (`office/home` → `accounts`; যার অনুমতি নেই তার জন্য `null`)। হোমের currency-র company-গুলোর যোগফল।
- `GET office/accounts`: company না দিলে নিজের default company, না থাকলে প্রথমটা; সাথে `companies` তালিকা (company বদলের জন্য)।
- এক অ্যাকাউন্টের পাতা: সর্বোচ্চ ৩০০ লাইন (নতুন আগে), বাকিগুলোর সংখ্যা `more`।
- তিনটা form-এ অ্যাকাউন্ট, সাপ্লায়ার আর খরচের খাত dropdown থেকে; অ্যাকাউন্টের পাশে এখন কত আছে দেখায়। তারিখ ক্যালেন্ডারে, আজকের পরে না।
- "দেখা দরকার"-এর ভাউচার সারি এখন শুধু দেখায় (অনুমোদন ধাপ ৩-এ)।
- Test: `tests/Feature/Api/MobileAppAccountsTest.php`, app-এ `ApiJsonAccountsTest.kt`।

## ৬. ধাপ ২ বানানো হলো: Import-এর টাকা (2026-12-27, branch `feature/ims-app-owner-test-imports`)

শুধু দেখা যায়, কিছু লেখা বা বদলানো যায় না। প্রতিটা সংখ্যা ERP-র নিজের, নতুন কোনো হিসাব বা নিয়ম নেই।

| Method | Path | কী দেয় |
|---|---|---|
| GET | `office/accounts/imports?company_id=&filter=open\|due\|all` | এক company-র import: পথে থাকা import-এর মোট, দেওয়া, বাকি (বাতিল বাদে), প্রতিটার নম্বর, supplier, ধাপ, LC-র ধাপ, মোট, দেওয়া, বাকি |
| GET | `office/accounts/imports/{company}/{purchase}` | একটা import: ইনভয়েস (মালের দাম, ছাড়, ভ্যাট, মোট, দেওয়া, বাকি, কীভাবে দেওয়া), চীন থেকে দেশে আনার খরচ (`CHINA_TO_BD_COST_FIELDS` + `custom_costs`), LC-র খরচের হিসাব (`LandedCostService::worksheet()`), প্রতি পিসে কেনা দাম, প্রতি পিসের খরচ (purchase), প্রতি পিসের খরচ (LC), বিক্রির দাম (`Product::baseSellingPrice()`) |

- **অনুমতি:** Accounts দেখার অনুমতি (`accounts.view` বা `finance.dashboard`) **আর** purchase দেখার অনুমতি (`purchasing.view`)। অন্য company → 404।
- **Cost-price নিয়ম:** কেনা দাম, প্রতি পিসের খরচ আর LC-র প্রতি পিসের খরচ শুধু `inventory.view_cost_price` থাকলে (`User::canSeeCostPrice()`), app-এর Selling আর Accounts-এর মতো। ইনভয়েস, দেওয়া, বাকি আর খরচের লাইন web-এর purchase পাতার মতো purchase দেখার অনুমতিতেই দেখা যায়।
- Code: `OfficeAccountsImportsController`, `ui/pages/AccountsImportScreens.kt`, `data/AccountsImports.kt`, test `MobileAppAccountsImportsTest`.

**যা ERP-তে নেই (gap, মালিক ঠিক করবেন):**
1. **Advance কোন supplier payment থেকে এলো** তা purchase-এর সাথে জোড়া নেই (`supplier_payments`-এ `purchase_id` নেই)। তাই "advance" = purchase-এর নিজের `paid_amount`।
2. **প্রতি পিসের খরচ দুই রকম:** purchase পাতার হিসাব (`purchase_items.landed_unit_cost`, মাল + চীন থেকে দেশে আনার খরচ) আর LC-র হিসাব (`LandedCostService`, LC-র দাম × রেট + LC খরচ)। দুটো আলাদা হতে পারে; app দুটোই দেখায়, কোনটা ঠিক তা ঠিক করেনি।
3. **লাভ থাকছে কি না** (বিক্রির দাম − প্রতি পিসের খরচ) ERP কোথাও এভাবে হিসাব করে না; app দুটো সংখ্যা পাশাপাশি দেখায়, বিয়োগ করে না।
4. **web-এর purchase পাতা** কেনা দাম আর প্রতি পিসের খরচ cost-price অনুমতি ছাড়াও দেখায়; app এগুলো cost-price অনুমতিতে আটকে রাখে। দুটোকে এক করতে হবে কি না, মালিক ঠিক করবেন।

## ধাপ ৩: যা বানানো হলো (2026-12-27, branch `feature/ims-app-owner-test-vouchers`)

- "দেখা দরকার"-এর ভাউচার সারি → অপেক্ষার ভাউচারের পাতা (`AccountsVouchersScreen`)। যাচাই / অনুমোদন / বাতিল ওয়েবের `VoucherService` দিয়ে, ওয়েবের অনুমতি (`voucher.verify`, `voucher.approve`, `voucher.reject`) মেনে।
- API: `GET office/accounts/{company}/vouchers`, `POST office/accounts/{company}/vouchers/{voucher}/verify|approve|reject` (বাতিলে `reason` লাগে)। Route ফাইল `routes/app/accounts-vouchers.php`।
- রিসেলারের টাকা তোলার ভাউচার এখানে অনুমোদন হয় না (ওয়েব সেখানে কোন অ্যাকাউন্ট থেকে দেবে জিজ্ঞেস করে); Resellers → টাকা তোলার অনুরোধ-এ হয়।
- "টাকা এলো" (credit voucher লেখা) এখনো বানানো হয়নি।
- Test: `MobileAppAccountsVouchersTest.php`, `ApiJsonAccountsVouchersTest.kt`।

