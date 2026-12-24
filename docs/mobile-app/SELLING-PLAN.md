# Warehouse Center → Selling (বিক্রি) — plan (owner request 2026-12-24)

> Executive Command Center only. Read with `CONTEXT.md`, `DESIGN.md` §9 / §12 / §15, `ARCHITECTURE.md` O20.

## ১. মালিক কী চেয়েছেন (2026-12-24, বাংলায়)

- CEO home-এর **Warehouse Center**-এ এখন দুটো বড় দরজা: **Stock** আর **Purchasing**। তৃতীয় দরজা আসবে: **Selling (বিক্রি)**, ঠিক একই ধরনের কার্ড।
- ভেতরে sales-এর section: **কোন জায়গা থেকে কত বিক্রি হলো** ইত্যাদি। সব তথ্য ERP থেকে আসবে, ERP-তেই নিয়ন্ত্রণ হয়। নতুন কোনো হিসাবের নিয়ম বানানো হবে না।
- আগে সব তথ্য বিস্তারিত app-এ আনা (sales, product, order)। তারপর মালিক নিজে প্রতিটা section ধরে redesign করবেন।
- বসের জন্য: সবচেয়ে সহজ আর মসৃণ, আর এখনকার design-এর সাথে মিলিয়ে।

## ২. ERP-তে বিক্রির তথ্য কোথায় (code দেখে, 2026-12-24)

| কী | কোথায় | নিয়ম |
|---|---|---|
| একটা বিক্রি | `orders` (`App\Models\Order`) | গোনা হয় শুধু `Order::ACCOUNTED_STATUSES` (confirmed, processing, completed), `order_date` ধরে। `ReportService::salesQuery()`-এর একই নিয়ম, web-এর Sales report আর app-এর Reports-ও এটাই দেখায় |
| কোথা থেকে এলো | `orders.source` (`Order::SOURCES`: Admin, Storefront, CRM, Chat, Offer, WooCommerce, Website (API), Reseller portal, Nuport, Delivery Challan (Trade Portal)) | web-এর Orders list-এর "Source" filter-এর একই তালিকা আর একই নাম |
| কোন website | `orders.storefront_setting_id` → `storefront_settings` (`site_type` blade / nextjs) | website থেকে আসা order-এ থাকে |
| পণ্য | `order_items` (quantity, subtotal) | `ReportService::topSellingProducts()`-এর মতো |
| order-এর অবস্থা | `Order::workflowStage()`; app-এর Orders list-এর counts (confirmed, processing, shipping, completed) | `OfficeOrdersController::orders()`-এর একই নিয়ম |
| website-এর অপেক্ষায় থাকা order | `source` storefront / offer, `status = draft` | `ReportService::dashboardSummary()` → `storefront_pending_orders` |
| পাওয়া / বাকি | প্রতিটা order-এর নিজের `paid_amount` / `due_amount` | যোগফল server করে, app কিছু যোগ করে না |

টাকা সবসময় এক company-র নিজের currency-তে। কয়েকটা company-র টাকা কখনো যোগ করা হয় না। Warehouse Center-এ একবারে একটাই company বাছাই করা থাকে (মালিক, 2026-12-13), Selling-ও সেই company-ই নেয়, আবার জিজ্ঞেস করে না।

## ৩. Page structure (মালিকের অনুমোদনের অপেক্ষায়)

```
Warehouse Center
├── Stock        (আগের মতো)
├── Purchasing   (আগের মতো)
└── Selling ───── নতুন দরজা: আজকের বিক্রি, আজকের order, অপেক্ষায় থাকা website order
      │
      Selling Center (W7)
      ├── সময়ের chip: আজ · ৭ দিন · এই মাস · তারিখ বাছাই (ক্যালেন্ডার, DESIGN.md §15)
      ├── বড় lime কার্ড: মোট বিক্রি; ভেতরে order সংখ্যা · পাওয়া গেছে · বাকি
      ├── কোথা থেকে বিক্রি: প্রতিটা উৎস (website-এর নাম সহ) — টাকা, order, ভাগের বার; চাপলে সেই order-গুলো
      ├── দিন ধরে বিক্রি: ছোট bar chart (মাস বা তার বেশি হলে মাস ধরে); চাপলে সেই দিনের সংখ্যা
      ├── বেশি বিক্রি হওয়া পণ্য: প্রথম ৫টা, "সব দেখুন" (৩০টা পর্যন্ত) — পরিমাণ আর টাকা
      ├── Order-এর অবস্থা: website-এ অপেক্ষায় · নিশ্চিত · প্রসেসিং · শিপিং · শেষ — চাপলে সেই তালিকা
      └── কাজ: Orders (এই company-র), Customers (এই company-র), নতুন order (অনুমতি থাকলে)
```

- **Orders list (drill-down):** এখনকার CEO Orders পেজই, শুধু company, উৎস আর সময় আগে থেকে বাছাই করা। উপরে একটা chip দেখায় কী বাছাই করা ("Website · 1 Dec – 24 Dec ✕")। ✕ চাপলে বাছাই মুছে যায়।
- **অনুমতি (web-এর মতো):** দরজা দেখা যায় যদি `sales.view` বা `reports.view` / `finance.dashboard` থাকে। Order তালিকা, অবস্থা আর Customers খোলে শুধু `sales.view` দিয়ে। নতুন order-এর জন্য `sales.create`।
- **Design:** Stock / Purchasing-এর একই `WarehouseDoorCard`, ভেতরে `BentoSummary` + `SoftSection` + `BentoCard` + `SoftListRow`, CEO-র line icon (`CeoIcons`), সাদা পটভূমি, loading-এর ঝিকমিক outline। নতুন রং বা নতুন component নেই। পরে মালিক প্রতিটা অংশ ধরে redesign করবেন।

## ৪. API (নতুন / বদলানো)

| Method | Path | কী |
|---|---|---|
| GET | `office/warehouse/home` | নতুন: `can_selling`, `can_orders`, `selling` = {currency, sales_today, orders_today, website_waiting} (বাছাই করা company) |
| GET | `office/warehouse/selling?company_id=&period=today\|week\|month\|range&from=&to=` | নতুন: Selling Center-এর সব তথ্য (নিচে) |
| GET | `office/orders?company_id=&source=&from=&to=` | নতুন filter: উৎস আর তারিখ (counts-ও একই filter মানে) |
| GET | `office/customers?company_id=` | নতুন filter: company |

`office/warehouse/selling` উত্তর: `company_id`, `currency`, `period`, `from`, `to`, `totals` {sales, orders, paid, due, average}, `sources[]` {key, source, storefront_setting_id, label, site, orders, sales, share_percent}, `trend` {unit: day\|month, points[] {date, label, sales, orders}}, `products[]` {product_id, name, quantity, revenue} (৩০টা পর্যন্ত), `stages` {website_waiting, confirmed, processing, shipping, completed}, `can` {orders, customers, create_order}।

## ৫. ধাপ

1. ✅ এই plan (2026-12-24)।
2. Server: উপরের API, feature test (অনুমতি, company আলাদা, শুধু গোনা order, তারিখ, উৎস ভাগ), দুই ভাষার লেখা।
3. App: তৃতীয় দরজা, Selling Center, filter-সহ Orders, Customers-এ company, নমুনা ডেটা, EN + BN লেখা।
4. Phone / web-এ দেখে মালিককে screenshot; তারপর মালিকের redesign।

## ৬. মালিকের জন্য খোলা প্রশ্ন

- উৎসের নাম এখন ERP-র নিজের নাম (Admin, Storefront, Reseller portal, Delivery Challan …)। মালিক চাইলে সহজ নামে জোড়া যায় (যেমন "অফিস থেকে" = Admin + CRM + Chat)। সেটা একটা সিদ্ধান্ত, তাই আপাতত ERP-র নামই।
- Reseller-দের নিজের দোকানের বিক্রি আলাদা দেখানো হবে কিনা (reseller অনুযায়ী ভাগ)। আপাতত "Reseller portal" একটা উৎস।

## ৭. দ্বিতীয় ধাপ (মালিকের নির্দেশ 2026-12-24: "সবগুলিই যোগ করবে, unnecessary কিছু না")

মালিকের কথা: CEO দেখতে চান **কোন মাল কোথায় কত বিক্রি হলো, কবে হলো, লাভ হলো কিনা, কত দামে বিক্রি হচ্ছে**, আর রিপোর্ট। সময় কম, তাই shortcut-এ। নিয়ম আগের মতোই: প্রতিটা সংখ্যা ERP-র নিজের হিসাব থেকে আসবে, নতুন কোনো নিয়ম বানানো হবে না।

**Selling Center-এ যা যোগ হচ্ছে (উপর থেকে নিচে):**

1. **উপরের সবুজ কার্ড:** মোট বিক্রি, সাথে "আগের একই সময়ের চেয়ে ↑/↓ %"। আগের সময় মানে ঠিক আগের সমান দিনগুলো: আজ → গতকাল, ৭ দিন → তার আগের ৭ দিন, এই মাস → গত মাসের একই তারিখ পর্যন্ত, বাছাই করা তারিখ → তার আগের সমান দিন।
2. **টাকার হিসাব (৪টা ঘর):**
   - **লাভ:** ERP-র Profit report-এর হিসাব (`ReportService::profitForExport()`: পণ্যের বিক্রি − কেনা দাম, সাথে delivery/packaging চার্জ − ছাড় − অর্ডারের খরচ)। সাথে লাভের হার %। লাভের পুরো রিপোর্ট নিচের "রিপোর্ট" অংশে।
   - **আদায়:** ওই সময়ে ক্রেতাদের কাছ থেকে আসলে কত টাকা এলো (ERP dashboard-এর "customer payments", `TransactionLedger` customer_payment)।
   - **ক্রেতার কাছে বাকি:** এখন মোট কত বাকি (ERP-র Customer dues report)। ছুঁলে বাকির তালিকা।
   - **বাতিল / ফেরত:** ওই সময়ের বাতিল আর ফেরত (refunded সহ, ERP-র reseller report-এর মতো) অর্ডারের সংখ্যা আর টাকা। ছুঁলে সেই অর্ডারগুলো (অর্ডার তালিকায় "বাতিল" আর "ফেরত" chip, থাকলে দেখায়)।
3. **কোথা থেকে বিক্রি** আর **দিন ধরে চার্ট:** আগের মতো।
4. **পণ্য:** বেশি বিক্রি হওয়া ৫টা পণ্য, প্রতিটায় কয়টা, কত টাকা আর কত লাভ (ছুঁলে সেই পণ্যের পেজ)। নিচে "সব পণ্য, বা একটা খুঁজুন" চাপলে পণ্যের পুরো তালিকা, উপরে খোঁজার ঘর।
   - **পণ্যের তালিকা পেজ:** ওই সময়ে বিক্রি হওয়া সব পণ্য (বেশি বিক্রি আগে), খোঁজা যায়। যে পণ্য বিক্রি হয়নি সেটা খুঁজলেও আসে, লেখা থাকে "এই সময়ে বিক্রি হয়নি"।
   - **একটা পণ্যের পেজ:** কয়টা বিক্রি, কত টাকা, কত লাভ, গড় দাম, সবচেয়ে কম ও বেশি দাম, শেষ কবে বিক্রি হলো, এখন স্টকে কয়টা; কোথা থেকে বিক্রি (উৎস ধরে); দিন ধরে চার্ট; শেষ অর্ডারগুলো (তারিখ, ক্রেতা, কয়টা, কত দামে) → অর্ডার খোলে।
5. **ক্রেতা:** এই সময়ের সেরা ৫ ক্রেতা (কত টাকার কিনেছে, কত বাকি; ছুঁলে ক্রেতার পেজ, `sales.view` থাকলে)। বাকির তালিকার লিংক।
6. **রিসেলার** (reseller চালু থাকলে আর অনুমতি থাকলে): প্রতিটা reseller-এর বিক্রি, অর্ডার, reseller-এর লাভ আর পাওনা (ERP-র Reseller sales report, `ResellerSalesReportService`)।
7. **এখন হাতে থাকা অর্ডার:** আগের মতো।
8. **রিপোর্ট নামান:** বিক্রির রিপোর্ট, লাভের রিপোর্ট, ক্রেতার বাকি। ERP-র নিজের PDF বা Excel, বাছাই করা সময়ের, phone থেকে শেয়ার করা যায়। অনুমতি `reports.export` (ERP-র মতোই)।
9. বিক্রির কাজ (অর্ডার, ক্রেতা, নতুন অর্ডার): আগের মতো।

**অনুমতি:** আগের মতো। লাভ, পণ্য, ক্রেতার নাম `sales.view` অথবা রিপোর্টের অনুমতিতে দেখা যায়। অর্ডার বা ক্রেতা খোলা শুধু `sales.view`-এ। Reseller অংশ শুধু reseller অনুমতি থাকলে। রিপোর্ট নামানো শুধু `reports.export`-এ।

**যা যোগ করা হচ্ছে না (দরকার নেই বলে):** staff ধরে বিক্রি, category ধরে বিক্রি, লক্ষ্যমাত্রা (target)। ERP-তে এগুলোর কোনো রিপোর্ট নেই, তাই app-এ বানালে নতুন নিয়ম বানাতে হতো।

**নতুন API:**

| Method | Path | কী দেয় |
|---|---|---|
| GET | `office/warehouse/selling` | আগেরটার সাথে `totals.profit`, `totals.margin_percent`, `totals.collected`, `previous` {sales, change_percent}, `customer_due` {total, count}, `cancelled` / `returned` {orders, amount}, `customers[]` (সেরা ৫), `resellers` (null যদি অনুমতি না থাকে), `products[].profit`, `can.export`, `can.resellers` |
| GET | `office/warehouse/selling/products?company_id=&period=&q=` | সময়ের সব বিক্রি হওয়া পণ্য; `q` দিলে বিক্রি না হওয়া মিলে যাওয়া পণ্যও (০ বিক্রি) |
| GET | `office/warehouse/selling/products/{product}?company_id=&period=` | একটা পণ্যের বিক্রি: সংখ্যা, টাকা, লাভ, দাম, উৎস, চার্ট, শেষ অর্ডার, স্টক |
| GET | `office/warehouse/selling/dues?company_id=` | বাকি থাকা ক্রেতা, বেশি বাকি আগে |
| GET | `office/warehouse/selling/report/{sales\|profit\|customer-dues}?company_id=&period=&format=pdf\|xlsx` | ERP-র নিজের রিপোর্ট ফাইল |
| GET | `office/orders` | `counts` এ `cancelled`, `returned` (refunded সহ) |

## ৮. তৃতীয় ধাপ: নিজে থেকে আরও উন্নতি (মালিকের নির্দেশ 2026-12-24: "আরও কিভাবে upgrade করা যায়, নিজে ভাবো এবং করো")

ভাবনা: সময় কম এমন CEO-র চোখ আগে কোথায় যাওয়া দরকার? যেখানে টাকা হারাচ্ছে, আর যেখানে বিক্রি আটকে যেতে পারে। নিয়ম আগের মতোই: সব ERP-র নিজের নিয়ম থেকে।

1. **"নজর দিন" অংশ** (Selling Center-এ টাকার হিসাবের নিচে, কিছু থাকলে তবেই দেখায়):
   - **লোকসানে বিক্রি:** এই সময়ে যে পণ্য কেনা দামের চেয়ে কমে বিক্রি হয়েছে (পণ্যের লাভ < ০; Profit report-এর item হিসাব)। সবচেয়ে বেশি লোকসান আগে, ৫টা পর্যন্ত।
   - **বিক্রি হচ্ছে, স্টক কম:** এই সময়ে বিক্রি হয়েছে আর স্টক তার `reorder_level`-এ বা নিচে (ERP-র Low Stock report-এর নিয়ম, `LowStockAlertService`)। বেশি বিক্রি আগে, ৫টা পর্যন্ত।
   - ছুঁলে পণ্যের পেজ খোলে।
2. **পণ্যের তালিকা সাজানো:** বেশি পিস / বেশি টাকা / বেশি লাভ। কোন পণ্য সবচেয়ে বেশি লাভ দিচ্ছে তা এক চাপে দেখা যায়।
3. **পণ্যের পেজে আগের সময়ের সাথে তুলনা:** আগের সমান দিনগুলোর চেয়ে কত % বেশি বা কম পিস বিক্রি হলো (Selling Center-এর মতো একই আগের সময়)।
4. **স্টকের সতর্কতা ERP-র নিয়মে:** পণ্যের পেজে স্টক `reorder_level`-এ বা নিচে নামলে লাল "স্টক কম" দেখায়, শুধু ০ হলে না।

যা করা হয়নি: নতুন কোনো সীমা বা লক্ষ্য (যেমন "৩০ দিন বিক্রি নেই"), কারণ ERP-তে এমন নিয়ম নেই।

**API:**

| Method | Path | কী দেয় |
|---|---|---|
| GET | `office/warehouse/selling` | `attention` {`loss`[], `low_stock`[]}: product_id, name, sku, image_url, quantity, revenue, profit, stock, reorder_level |
| GET | `office/warehouse/selling/products?sort=quantity\|revenue\|profit` | সাজানো তালিকা; উত্তরে `sort` |
| GET | `office/warehouse/selling/products/{product}` | `product.reorder_level`, `product.low_stock`, `previous` {from, to, quantity, revenue, change_percent} |
