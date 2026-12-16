# Staff portal — নতুন ডিজাইনের পরিকল্পনা (খসড়া v1, 2026-12-08)

> মালিকের চাওয়া (2026-12-08, বাংলায় বলা): Staff login-এর দিকটা পুরো নতুন করে সাজানো হবে।
> লুক হবে modern আর একটু avant-garde। minimalism থাকবে, icon হবে professional।
> নেভবার হবে নমুনা ২-এর মতো। dashboard-এর chart আর card হবে নমুনা ১-এর মতো।
> icon-এর ধাঁচ নমুনা ৪ থেকে নেওয়া।
> **শুধু Staff।** CEO-র 3D হোম আর Investor-এর দিক হুবহু আগের মতো থাকবে।

নমুনা ছবি: `docs/mobile-app/references/staff-samples/01`–`04`
নমুনা ডিজাইন: `staff-mockup.html` / `staff-mockup.png` (এই folder-এ)।

## ১. ডিজাইনের নিয়ম

| বিষয় | নিয়ম | কোন নমুনা থেকে |
|---|---|---|
| পটভূমি | নরম ধূসর-সবুজ (`#EDF0EA`), উপরে হালকা লাইম আভা | ১ |
| হাইলাইট | প্রতি পেজে **একটাই** প্যাস্টেল-লাইম কার্ড (`#DDF37E`), ভেতরে আধা-স্বচ্ছ সাদা টাইল | ১ (বাঁ ফোন) |
| কালো | শুধু active tab, "+" বোতাম আর বেছে নেওয়া chip। বড় কালো ব্লক কখনো না | ২ |
| সংখ্যা | বড় আর পাতলা (weight 300), শেষের অঙ্কগুলো ধূসর (`৳1,24,`**`560`**) | ১ (মাঝের ফোন) |
| শিরোনাম | বড়, পাতলা; দ্বিতীয় শব্দ ধূসর ("Sales *report*") | ১ |
| Chart | গোল মাথার কলাম, ধূসর; মূল কলাম ডোরাকাটা + উপরে লাইম pill-এ সংখ্যা | ১ |
| Icon | সরু রেখার (line) icon, প্যাস্টেল গোল বৃত্তে। Compose-এ `Icons.Outlined.*` (material-icons-extended আগে থেকেই আছে) | ৪ |
| চাপার বোতাম | সাদা গোল বোতাম (back, search, ক্যালেন্ডার, ⋯), তালিকায় ডানে `↗` গোল বোতাম | ১, ২ |
| নেভবার | ভাসমান কাঁচের ক্যাপসুল। active tab = কালো pill, ভেতরে সাদা বৃত্তে icon + নাম। বাকিগুলো সাদা বৃত্ত। সংখ্যা লাইম বিন্দুতে | ২ |
| Font | Plus Jakarta Sans (app-এ আছে) | — |

## ২. কোন পেজ (Staff-এর)

1. **Staff Home**
   - উপরে শুভেচ্ছা, role pill আর company।
   - সময় বাছাই chip: আজ / সপ্তাহ / মাস।
   - লাইম কার্ড "আজকের বিক্রি": আদায় আর কাস্টমারের বাকি।
   - "Order pipeline" chart।
   - মডিউলের ৩-কলাম grid, সংখ্যার badge সহ।
   - IMS অনুমতি থাকলে "Investment office" তালিকা।
2. **Sales report** — বড় সংখ্যা, শীর্ষ পণ্যের chart, ৩-কলাম KPI (আদায়, খরচ, ব্যালান্স)।
3. **Orders তালিকা** — সার্চ, ধাপের chip (সংখ্যা সহ), ২টা Bento কার্ড, অর্ডারের সারি, "+" নতুন অর্ডার।
4. পরে একই ধাঁচে: Courier, Products, Inventory, Purchasing, Email/SMS, Resellers।

## ৩. ডেটা — কোনো সংখ্যা নিজে বানানো হবে না

| কার্ড | কোথা থেকে আসে (আগে থেকেই আছে) | কার কাছে দেখাবে |
|---|---|---|
| আজকের বিক্রি, আদায়, বাকি | `GET office/reports/sales?period=today` (`CompanySalesReport`) | `reports.view` বা `finance.dashboard` থাকলে |
| Order pipeline | `GET office/orders` → `counts` (confirmed / processing / shipping / completed) | `sales.view` থাকলে |
| মডিউলের badge | orders `counts`, stock-এর `low_stock_count`, approvals-এর সংখ্যা | অনুমতি অনুযায়ী |
| শীর্ষ পণ্য chart | `top_products` | Reports |

- টাকা কখনো company মিলিয়ে যোগ হবে না। একাধিক company থাকলে উপরে company বাছাইয়ের chip থাকবে।
- নতুন হিসাব বা নতুন API লাগবে না। দিনভিত্তিক trend chart দেখাতে হলে নতুন API লাগবে। সেটা পরে, মালিক চাইলে।
- অনুমতি না থাকলে কার্ডটা দেখাবেই না। ফাঁকা কার্ড থাকবে না।

## ৪. কোড কোথায় হবে (common file না ছুঁয়ে)

- নতুন file: `ui/staff/StaffKit.kt`। শুধু Staff-এর জন্য নতুন অংশ থাকবে এখানে: `StaffHeroCard`, `StaffBarChart`, `StaffModuleTile`, `StaffRow`, `StaffPillNav`, `BigNumber`।
- পুরো বদলাবে: `ui/home/StaffHomeScreen.kt` (এটা শুধু Staff-এর file)।
- `SoftBento.kt`, `Components.kt`, `Theme.kt`, `Pages.kt` **ছোঁয়া হবে না**।

**যেগুলোর জন্য মালিকের অনুমতি লাগবে (common file):**
1. **নেভবার:** বার আঁকা হয় `MainActivity.kt` থেকে (`GlassBottomBar`, সবার জন্য একটা)। প্রস্তাব: `MainActivity.kt`-এ ছোট একটা শর্ত যোগ হবে, Staff হলে `StaffPillNav`, বাকিদের আগেরটাই।
2. **Orders / Reports / অন্য ERP পেজ:** এগুলো CEO-ও খোলেন। প্রস্তাব: Staff হিসেবে খুললে নতুন লুক, CEO হিসেবে খুললে আগের লুক। অথবা দুজনেরই নতুন লুক (মালিক ঠিক করবেন)।
3. নতুন লেখার জন্য `strings.xml` (EN + BN)। শুধু নতুন key যোগ হবে, পুরোনো কিছু বদলাবে না।

## ৫. ধাপ

1. মালিক এই নমুনা দেখে মত দেবেন → নমুনা ঠিক করা হবে।
2. `StaffKit.kt` + নতুন Staff Home।
3. নেভবার (অনুমতি পেলে)।
4. Reports আর Orders → তারপর বাকি ৬টা মডিউল।
5. একবার build, ফোনে screenshot নিয়ে এই নমুনার পাশে রেখে মেলানো, তারপর commit।

## ৬. অবস্থা (২০২৬-১২-০৮)

- ধাপ ১–৪ শেষ: Staff Home, পিল নেভবার, Reports, Orders, আর বাকি ৭টা পেজ (Products, Courier, Email/SMS, Resellers, Stock, Purchases, Suppliers) নতুন লুকে (`ui/staff/StaffModules.kt`)।
- CEO-র পেজ আর Warehouse-এর `InventoryScreens.kt` ছোঁয়া হয়নি।
- বাকি: ধাপ ৫ — ফোনে screenshot নিয়ে মেলানো (মালিক ফোন যুক্ত করলে)।

## ৭. Staff দিকের সব পেজ — কোনটা নতুন লুকে, কোনটা বাকি (২০২৬-১২-০৯)

মালিক app-এ দেখে জানালেন: শুধু Home নতুন, Notifications / Approvals / More পুরোনো (executive) লুকে। কারণ: এই পেজগুলো CEO-র সাথে common, Staff-এর আলাদা version ছিল না।

**নতুন লুকে (Staff mode-এ):**
- নেভবার: Home, Approvals, Notifications, More; আর Profile।
- ERP তালিকা: Orders, Reports, Products, Courier, Email/SMS, Resellers, Stock, Purchases, Suppliers।

**এখনো পুরোনো লুকে (পরের ধাপ):**
- ERP বিস্তারিত / ফর্ম (৮টা): নতুন অর্ডার, একটা অর্ডার, Customers, একজন customer, নতুন পণ্য, একটা পণ্য, একটা purchase, একটা ইমেইল thread।
- Investment office (২৫টা, শুধু যাদের IMS access আছে): Investment center, Investors, নতুন investor, একজন investor, Projects, একটা project, All companies, Profit hub, Documents, Money, KYC (তালিকা + একটা), Requests, Drafts, Proposals, Support (তালিকা + একটা), Settlements (তালিকা + একটা), Capital, Batches (তালিকা + একটা), Updates, Feed, Invites।

## ৮. সব Staff পেজ নতুন লুকে (২০২৬-১২-০৯)

মালিক বেছে নিলেন: common অংশে একটা Staff সুইচ (`LocalStaffLook`)। MainActivity শুধু Staff mode-এ সুইচ চালু করে; তখন পেজের মাথা, কার্ড, ব্যাজ, সারি, চিপ, বোতাম, খালি অবস্থা সব `ui/staff/StaffLook.kt` থেকে আঁকা হয়, আইকন line (Outlined) হয়, 3D ছবি বাদ যায়। ফলে §৭-এর বাকি সব পেজ (৮টা ERP বিস্তারিত/ফর্ম + Investment office-এর সব পেজ + Investment center) এখন Staff লুকে। CEO আর Investor-এর জন্য সুইচ বন্ধ, তাদের কিছু বদলায়নি।

**নতুন common অংশ বানালে:** ফাংশনের শুরুতে এক লাইনের Staff guard দিতে হবে (`if (LocalStaffLook.current) return StaffLook…(…)`)।
