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
