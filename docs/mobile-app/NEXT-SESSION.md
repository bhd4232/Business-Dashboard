# IMS Android app — পরের session-এর পুরো কাজের পরিকল্পনা (লেখা 2026-12-07, হালনাগাদ 2026-12-08)

> এই ফাইল পরের agent-এর জন্য। Server-এর app API **live** (`/api/v1/app/*`, `https://zamzaminv.app`)।
> `feature/ims-mobile-app`-এ `main`-এর চেয়ে বেশি আছে শুধু app-এর লুক (৩ক + 3D redesign + font) আর docs — server code একই।
> **মালিক 2026-12-08: এখন `main`-এ push/merge করবে না, অনেক কাজ বাকি।** সব কাজ শুধু feature branch-এ।

## 🆕 শেষ অবস্থা (2026-12-09, session শেষে) — আগে এটা পড়ো
- **`main`-এ push হয়েছে (মালিকের অনুমতিতে):** commit `38fa0648` (CI সবুজ), তারপর bot-এর `ebb8aee0` (v2.158.0)। সার্ভারে (`zamzaminv.app` আর `app.zamzamint.com`) 2.158.0 চলছে, ২টা নতুন migration (`username`, `avatar_path`) আছে। এরপর `feature/ims-mobile-app`-এ আরও ২টা commit (Home header-এ ছবি) আছে যা `main`-এ নেই। **`main`-এ আবার push করার আগে মালিকের হ্যাঁ।**
- **CI এখন GitHub-hosted runner (`ubuntu-latest`)।** পুরোনো self-hosted runner `vm13057053` মারা গেছে (OOM)। `deploy.yml` `tests` ≈৫০ মিনিট/run: মালিকের GitHub plan-এর মিনিট কেমন যাচ্ছে তা দেখা বাকি। staff-design branch (`feature/ims-app-staff-design`) এখনো পুরোনো workflow-এ।
- **আসল সার্ভারে ফোনে (Nokia G10) পরীক্ষা হয়ে গেছে:** invite লিংক → কোড → join → Investor হোম; প্রোফাইল ছবি (আপলোড, প্রোফাইলে ও Home header-এ দেখা); ইউজারনেম সেভ। **বাকি:** ইউজারনেম দিয়ে লগআউটের পর লগইন; CEO/staff header-এ ছবি; আসল CEO/staff login (মালিক নিজে পাসওয়ার্ড দেবেন); company picker আসল ডেটায়।
- **শিক্ষা:** (১) `join/*` 404 দিচ্ছিল কারণ IMS settings-এ "Joining by invite" বন্ধ ছিল; মালিক/VPS agent চালু করেছেন। (২) SMS-এর লিংক ট্যাপে Chrome খোলে, অ্যাপ নয়, `assetlinks.json` ছাড়া Android অ্যাপ-লিংক যাচাই করে না। (৩) "Test Invite" (মালিকের নিজের নম্বর 01351654474, username `testinvte1`) আসল ডাটাবেসে আছে: মালিককে বলে সরাতে হবে। (৪) আসল ডাটাবেসে হাতে রেকর্ড বানাবে না; VPS agent প্যানেল দিয়ে বানায়।
- **পরের বড় কাজ (ক্রম):** ১) assetlinks.json (মালিককে release signing key বানাতে বলো) ২) Firebase push (C8) ৩) Play Store প্রস্তুতি (icon, splash, privacy policy, release signing, `assembleRelease` R8) ৪) ইউজারনেম ওয়েব লগইন/অ্যাডমিন ফর্মে ৫) ~~investor-পাশে company picker~~ (মালিক 2026-12-09: লাগবে না, investor-এর একটাই portal) ৬) join-এ একাধিক নমিনি ৭) Warehouse (সহকারী agent, branch `feature/ims-app-warehouse`) আর Staff design merge ৮) বাকি ফেজ ২ ও ৩ (নিচের তালিকা) ৯) অ্যাপে join বন্ধ থাকলে ভালো বার্তা (এখন "Something went wrong (404)")।

## এখনকার অবস্থা (2026-12-08)
- 📋 **বাকি কাজের তালিকা (লেখা 2026-12-08 রাত ১০টা, push-এর আগে মালিক বলেছেন "বাকি কাজ করো"; সময় ছিল না):**
  - **ফোনে দেখা বাকি (কোনো সিদ্ধান্ত লাগবে না):** Investor-এর Profit history (মূলধন ফেরত, Ref, "আপনার পছন্দ" — 2026-12-08 রাতে যোগ হয়েছে; payment screenshot আর রিপোর্ট এখনো শুধু ওয়েবে); কোম্পানি investor যোগ, "Edit nominees", Projects-এ "+" নতুন project; Investors টেবিলে "—" (টাকা নেই)।
  - **🔵 ফেজ ২, ওয়েবে আছে, app-এ নেই (সিদ্ধান্ত লাগবে না, ওয়েবের service দিয়ে):** I5 স্টেটমেন্ট প্রিন্ট কপি (ওয়েবে PDF নেই: `Investor/Pages/Statement.php` ব্রাউজারের "Save as PDF" দিয়ে, কারণ dompdf বাংলা লিখতে পারে না — app-এ কীভাবে দেবে আগে ঠিক করতে হবে), I4 লাভের slip PDF, I3 প্রজেক্টের ছবি আর রিপোর্ট PDF, C10 প্রোফাইল ছবি, C11 business বদলানো, C6 invite লিংক app-এ খোলা, C7 অফিস/ইনভেস্টর বাছাই।
  - **মালিককে জিজ্ঞেস করে:** app থেকে গ্রুপ শুরু, সদস্য যোগ, পরের project, payout-এর রসিদ upload; Firebase push; I13 চ্যানেল পার্টনার।
  - **অন্যের কাজ:** Warehouse (সহকারী agent, branch `feature/ims-app-warehouse` এখনো GitHub-এ নেই); Staff design (অন্য PC, `feature/ims-app-staff-design`) — শেষ হলে merge করে ফোনে দেখা।
- ✅ **Investment group অনুযায়ী সাজানো (O22, 2026-12-08):** মালিক HTML flow (`mockups/investment-flow.html`) দেখে "শুরু করো" বলেছেন। Groups (তালিকা/টাইমলাইন, পিন), Group পেজ, project-এ 3D চাকা, Investors-এ group chip + ৫ কলামের টেবিল, Profit distribution-এ group বাছাই, Documents ছোট আইকন। শুধু দেখা।
  - **বাকি:** গ্রুপ শুরু করা, সদস্য যোগ, পরের project শুরু, লাভের রসিদ upload: app থেকে করা (ওয়েবের `InvestorGroupService`, `PayoutProofService` দিয়ে)। মালিককে জিজ্ঞেস করে।
- 🟡 **Warehouse (import → LC → shipment) সহকারী agent করবে:** কাজের ফাইল `WAREHOUSE-AGENT-TASK.md`, branch `feature/ims-app-warehouse`। শেষ হলে মূল agent merge করে ফোনে দেখবে।
- ✅ **Email inbox (O23, 2026-12-08):** CEO হোমের "More work"-এর প্রথম সারি। ওয়েবের mailbox (মালিক "Email inbox settings"-এ যোগ করবেন), পড়া `crm.view`, উত্তর/নতুন মেইল `crm.manage`। Inbox/Sent, mailbox chip, খোঁজা, কথোপকথন পেজ, উত্তর। ফোনে দেখা হয়েছে (sample)।
- ✅ **Investment অংশ এক জায়গায় (2026-12-08):**
  - Investors-এ "+" দিয়ে দাওয়াত পাঠানো বা অফিস থেকে যোগ করা যায়, NID স্ক্যান সহ (`OfficeInvestorManageController`, `InvestmentManageScreens.kt`)।
  - পূর্ণ investor পেজ, project পেজ, Profit distribution আর Documents পেজ।
  - CEO হোমে অফিসের কাজের টাইল।
  - Sample-এ ১০ জন investor আর ৫টা project।
  - Antigravity-র Feed branch merge হয়েছে।
  - ✅ ফোনে সব পেজ দেখা হয়েছে (2026-12-08): টাইলের উচ্চতা সমান, Investors-এ সাদা "Add" pill, Projects আর Documents-এ Bento সারাংশ, sample-এ project-এর ভাগ মোটের সমান।
  - ✅ কোম্পানি investor, নমিনি আর নতুন প্রজেক্ট app থেকে যোগ করা যায় (2026-12-08, ওয়েবের নিয়মে)। **ফোনে দেখা বাকি** (ফোন সংযুক্ত ছিল না)।
  - **বাকি:**
    - Firebase
- ✅ **ছোট agent-এর বাকি কাজ খ–ঙ সম্পন্ন (2026-12-08):** `ApiJsonOrdersTest.kt`, `ApiJsonInventoryProductsTest.kt`, `ApiJsonOperationsTest.kt` (মোট ১৫টি নতুন JVM JSON test, সব পাস) এবং `docs/mobile-app/USER-GUIDE-BN.md`-এ Staff ERP-র ৮টি মডিউলের বাংলা নির্দেশিকা যোগ করে `feature/ims-mobile-app`-এ push করা হয়েছে।
- ✅ **CEO Website টাইল (O21, 2026-12-08):** `OfficeWebsiteController` + `WebsiteScreens.kt`। টাইলে ONLINE বা OFFLINE দেখায়, চাপলে প্রতিটা company-র সাইট আর আজকের অর্ডারের পেজ খোলে। পেজে শুধু দেখা যায়। ফোনে দেখা হয়েছে, push হয়নি।
  - **মালিকের সিদ্ধান্ত:** app থেকে সাইট চালু বা বন্ধ করার সুইচ আপাতত লাগবে না।
  - **বাকি:**
    - Antigravity-র Feed আর হোম branch merge করা
    - ছোট agent-এর খ, গ, ঘ, ঙ
    - Firebase push (মালিকের সিদ্ধান্ত লাগবে)
- ✅ **ধাপ ৩-এর দ্বিতীয় অংশ (2026-12-08):** Investor-এর Support (I9) আর আমার তথ্য / নমিনি / টাকা পাওয়ার অ্যাকাউন্ট (I10) — `InvestorAccountController` + `InvestorAccountScreens.kt`; ফোনে সব নতুন পেজ (প্রথম অংশের বাকি দুটোও) দেখা হয়েছে। **বাকি:** I8 ফিড, I11 KYC জমা (ক্যামেরা), I6 নতুন চুক্তি গ্রহণ; Investor হোম Bento স্টাইলে; CEO Website টাইল; Firebase push (মালিকের সিদ্ধান্ত)। ফোনের কাজে `scratchpad/safe.sh`-এর মতো চেক রাখো: IMS app সামনে আর ফোন খাড়া (`dumpsys display` → `mCurrentOrientation=0`)।
- ✅ **ধাপ ৩-এর তৃতীয় অংশ (2026-12-08):** KYC জমা (I11, Google ডকুমেন্ট স্ক্যানার) আর চুক্তি গ্রহণ (I6) — `InvestorKycController` + `InvestorKycScreens.kt`; ফোনে দেখা হয়েছে। push হয়নি (মালিক বললে)। বাকি: দ্বিতীয় agent-এর Feed + হোম branch (`feature/ims-app-investor-feed`) merge করে ফোনে দেখা, হোমের KYC/চুক্তি টাইল জোড়া; ছোট agent-এর খ–ঙ।
- ✅ **ধাপ ৩-এর প্রথম অংশ (2026-12-08):** Investor-এর "আমার ব্যবসাগুলো" (I12) আর "অনুরোধ" (I7: তালিকা, নতুন অনুরোধ, বাতিল) — `InvestorRequestsController` + `InvestorRequestScreens.kt`, test পাস। ফোনে My businesses আর নতুন অনুরোধ ফর্ম এখনো দেখা বাকি। **পরের অংশ:** I9 Support, I10 Profile/ব্যাংক/নমিনি, I8 ফিড, I11 KYC জমা, I6 চুক্তি গ্রহণ; Investor হোম Bento স্টাইলে; Website টাইল। ছোট agent-এর কাজ `HELPER-NEXT.md`-এ। **ফোনে tap করার আগে দেখে নাও IMS app সামনে আছে কিনা** (একবার অন্য app-এ tap পড়েছিল)।
- ✅ **নরম ডিজাইনের ধাপ ২ শেষ (2026-12-08):** Staff ERP-র ৮টি পেজ (Orders/Customers, Products, Inventory/Purchases/Suppliers, Courier, Reports, Email/SMS, Resellers/Payouts) নতুন স্টাইলে, প্রতিটার ওপরে Bento সারাংশ; ফোনে মিলিয়ে দেখা হয়েছে। **পরের কাজ — ধাপ ৩:** Investor Portal ফেজ ২ (I6–I12), CEO হোমের Website টাইল, Firebase push (মালিকের সিদ্ধান্ত লাগবে)। Helper agent-এর কাজ ২০–২৯ `AGENT-TASKS.md`-এ।
- ✅ **নরম ডিজাইনের ধাপ ১ শেষ (2026-12-08):** `SoftBento.kt`-এ শেয়ার্ড Soft Bento অংশ + ভাসমান liquid-glass বটম বার; Approvals, Notifications, Profile ও More নতুন স্টাইলে; ফোনে মিলিয়ে দেখা হয়েছে (`DESIGN.md` §৯-এর "Code-এ কোথায় আছে")। **পরের কাজ — ধাপ ২:** Staff ERP-র ৮টি পেজ (Orders, Products, Inventory, Purchases, Courier, Reports, Email/SMS, Resellers) একই অংশ দিয়ে সাজানো, আর সব পেজে `SoftCard` → `BentoCard`। **ধাপ ৩:** Investor Portal ফেজ ২ (I6–I12), CEO হোমের Website টাইল, Firebase push (মালিকের সিদ্ধান্ত লাগবে)। ফোন টেবিলে শুয়ে থাকলে আড়াআড়ি হয়ে যায় — screenshot-এর আগে মালিককে ফোন খাড়া রাখতে বলো (মালিক ADB দিয়ে rotation lock চাননি)।
- ✅ **Staff ERP-র বাকি ৪টি মডিউল শেষ — এখন ৮/৮টি ERP মডিউল চালু (2026-12-08):** **Sales Reports** (`OfficeReportsController`, আজ/সপ্তাহ/মাস অনুযায়ী company-ভিত্তিক বিক্রি, বকেয়া, নিট লাভ ও শীর্ষ পণ্য), **Courier & Fraud Check** (`OfficeCourierController`, বুকিং তালিকা ও সিঙ্ক, ফোন নম্বর দিয়ে ফ্রড চেক, কুরিয়ার রিটার্ন সম্পন্ন), **Email & SMS** (`OfficeEmailSmsController`, মেইলবক্স অনুযায়ী ইনবক্স/উত্তর/নতুন মেইল ও SMS/ব্রডকাস্ট সারসংক্ষেপ), এবং **Resellers** (`OfficeResellersController`, রিসেলার অনুমোদন/বাতিল ও পেআউট অনুরোধ অনুমোদন/বাতিল) + `OperationsScreens.kt`। `OfficeOrdersController`-এ `tracking_id` ঠিক করা হয়েছে। ৯২টি PHP test (৪৫,৬১১ assertions) + debug APK build ও unit test পাস। পরের বড় ধাপ: **Firebase Push Notification** (মালিকের সিদ্ধান্ত + VPS agent), **CEO ৩ডি হোমের Website/ERP শর্টকাট**, এবং **ইনভেস্টর পোর্টাল ফেজ ২ (I6–I12)**।
- ✅ **ERP Products মডিউল শেষ (2026-12-08):** `OfficeProductsController.php` (৬টি route: পণ্য তালিকা/ফিল্টার/সার্চ, ক্যাটাগরি, বিস্তারিত, ক্যামেরা/গ্যালারি ছবিসহ নতুন পণ্য যোগ ও ওপেনিং স্টক, দ্রুত দাম/স্ট্যাটাস বদল, ছবি আপলোড) + `ProductsScreens.kt`। ৮৮টি PHP test + debug APK build ও unit test পাস। কর্মচারী ERP হোমে এখন ৪টি মূল মডিউল চালু: **Orders/Sales**, **Products**, **Inventory**, **Purchasing** (আর CEO ৩ডি হোমের **Warehouse** টাইল আসল ডেটায় চালু)।
- ✅ **ERP Inventory, Purchasing, Suppliers ও CEO ৩ডি Warehouse টাইল (O20) শেষ (2026-12-08):** `OfficeController::home()`-এ আসল `warehouse_in_stock` / `warehouse_in_transit` হিসাব যুক্ত হয়েছে; `OfficeInventoryController.php` (৭টি route: গুদাম অনুযায়ী স্টক ও কম স্টক ফিল্টার, সমন্বয়/ক্ষতি, গুদাম ট্রান্সফার `WarehouseTransferService`, পারচেজ তালিকা ও ৮ ধাপের প্রগ্রেস এগিয়ে নেওয়া `PurchaseWorkflowService`, সাপ্লায়ার তালিকা) + `InventoryScreens.kt`। ৮৬টি PHP test + debug APK build ও unit test পাস।
- ✅ **ERP Orders & Customers পুরোপুরি শেষ (2026-12-08):** অংশ ১ + অংশ ২ (`OfficeOrdersController.php` ১২টি route: তালিকা, বিস্তারিত, দ্রুত নতুন অর্ডার তৈরি, ধাপ বদল, পেমেন্ট যোগ, কুরিয়ার বুকিং, হাতে বুঝিয়ে দেওয়া, ১-পৃষ্ঠার PDF শেয়ার, কাস্টমার তালিকা/বিস্তারিত ও বকেয়া পেমেন্ট; `OrdersScreens.kt`)। ৮৪টি PHP test + debug APK build ও unit test পাস।
- ✅ **ERP Orders & Customers মডিউল (অংশ ১) শেষ (2026-12-08):** `OfficeOrdersController.php` (৬টা route: অর্ডার তালিকা/ফিল্টার/সার্চ, বিস্তারিত, ধাপ বদল `OrderStatusWorkflowService`, পেমেন্ট যোগ `OrderPayment` + `OrderDeliveryService`, কাস্টমার তালিকা ও বিস্তারিত `CustomerOrderSummaryService`) + `OrdersScreens.kt`। ৮৩টি PHP test + debug APK build ও unit test পাস। পরের অংশে দ্রুত নতুন অর্ডার তৈরি / কুরিয়ার বুকিং / PDF শেয়ার, অথবা Products / Inventory / Firebase Push।
- ✅ **মালিক বনাম কর্মচারী আলাদা করা শেষ (2026-12-08):** Super Admin → ৩ডি Executive Command Center, অন্যান্য সক্রিয় ERP কর্মচারী (`manager`, `accountant`, `sales_staff`, `inventory_staff`) → সাধারণ Staff ERP হোম (`StaffHomeScreen.kt`)। More/Settings-এর নিচের কোনায় unhighlighted switch বোতাম (Super Admin ও IMS-অ্যাক্সেস থাকা স্টাফের জন্য)। `MobileAppStaffAccess` ও `EnsureMobileImsOfficeAccess` যুক্ত হয়েছে। Helper-এর কাজ ১৭–১৯ merge হয়েছে (`ORDERS-API-PLAN.md`, `PRODUCTS-API-PLAN.md`, `STOCK-API-PLAN.md`), নতুন কাজ ২০–২২ দেওয়া হয়েছে।
- 🔴 **সবার আগে `APP-VISION.md` পড়ো।** মালিকের পুরো চাওয়া ওখানে আছে: login অনুযায়ী তিন দিক, ERP-র বাকি module, আর Firebase push (VPS agent করবে)। ওখানে মালিকের জন্য খোলা প্রশ্নও আছে।
- 🔴 **Repo এখন `D:\Projects\code\Business-Dashboard-main`-এ** (অন্য একটা tool `Documents\code` ফোল্ডারটা D:-তে সরিয়েছে)। helper worktree-গুলোও `D:\Projects\code\bd-*`-এ।
- ✅ ফেজ ২-এর শেষ অংশ: O17 প্রজেক্ট আপডেট (ফোনের ক্যামেরা বা গ্যালারির ছবি, ১৬০০px JPEG করে পাঠানো) ও ফিড পোস্ট, O18 ইনভেস্টর আমন্ত্রণ (লিংক শেয়ার/কপি, বাতিল), O19 সব company। `OfficeOutreachController.php`, `OutreachScreens.kt`। ৬টা নতুন test। ফোনে দেখা হয়েছে। **ফেজ ২ শেষ।**
- ✅ Helper-এর কাজ ৫, ৯, ১০–১৫ merge হয়েছে (ERP-MODULES.md, PUSH-PLAN.md, ROLE-SPLIT.md এখন আছে)। তাকে ১৬–১৯ দেওয়া হয়েছে।
- ✅ ফেজ ২-এর তৃতীয় অংশ: O11 সেটেলমেন্ট (খসড়া নিশ্চিত, একটা পেআউট পরিশোধিত), O12 মূলধন ফেরত (৩০ দিনের তালিকা, প্রমাণসহ ফেরত, বাতিল), O13 পেমেন্ট ব্যাচ (অনুমোদন, পরিশোধিত রেকর্ড, বাতিল, একটা পেমেন্ট ব্যর্থ)। ৬টা নতুন test। ফোনে দেখা হয়েছে।
- **Helper agent:** মালিক চান সে নিয়মিত কাজ পাক। কাজ যায় `AGENT-TASKS.md`-এর checklist দিয়ে। মূল agent প্রতিটা অংশ শেষে checklist দেখবে, শেষ হওয়া branch merge করবে, আর নতুন কাজ লিখবে।
- ✅ ফেজ ২-এর প্রথম অংশ: O9 KYC যাচাই, O14 ইনভেস্টরের অনুরোধ, O15 নতুন আবেদন (API + app)। ফোনে দেখা ও reference ছবির সাথে মেলানো হয়েছে।
- ✅ ফেজ ২-এর দ্বিতীয় অংশ: O10 লাভ প্রস্তাব (মেনে নিন / হাতে লিখুন / বাদ দিন; ক্ষতি হলে কে বহন করবে + কেন) আর O16 Support বার্তা (তালিকা, কথোপকথন, উত্তর, বন্ধ)। ৭টা নতুন test, ফোনে দেখা হয়েছে। মেনে নিলে শুধু খসড়া settlement হয় — নিশ্চিত করা web-এ (O11 হলে app-এ আসবে)।
- ✅ ছোট agent-দের ৩টা কাজ (Money test, CI `ims-app.yml`, lime/black app icon) এই branch-এ merge হয়েছে। নতুন ছোট কাজ দিলে `AGENT-TASKS.md`-এ লিখো।
- দ্বিতীয় PC-তে Kotlin daemon SDK পড়তে পারে না → `%USERPROFILE%\.gradle\gradle.properties`-এ `kotlin.compiler.execution.strategy=in-process` দেওয়া আছে।
- ✅ §৩ক শেষ (Warehouse pill, `ill_approvals`/`ill_statement`, সব পেজে একই header)।
- ✅ 3D redesign: মালিক reference ছবির পাশে ফোনের ছবি রেখে বলেছিলেন "আমারটা 3D, তোমারটা flat"। এখন `Plate3D` (উঁচু tile/card), `CutOctagonShape`, চকচকে গম্বুজ hub, বড় ছবি, চকচকে pill, Plus Jakarta Sans font (`Components.kt`, `Theme.kt`)। বিস্তারিত `DESIGN.md` §৩ ও `UPDATE_NOTES.md`।
- **শিক্ষা:** design-এর প্রতিটা কাজের পর ফোনের screenshot `final-ceo-home-lime.webp`-এর পাশে রেখে নিজে মিলিয়ে দেখো, তারপর মালিককে জানাও। মালিক পার্থক্য খুব ভালো ধরেন।
- এখনো reference থেকে আলাদা: illustration file-গুলো কালো-ধাতু ধাঁচের, reference-এ হালকা রুপালি (ছবির file-এর ব্যাপার, `IMAGE-PROMPTS.md`; নতুন বানাতে হলে মালিককে জিজ্ঞেস করো)। সরু ফোনে "Executive Command Center" দুই লাইনে।
- মালিককে শেষ APK দেওয়া হয়েছে (debug, নমুনা মোডসহ)। নতুন APK চাইলে `ims-app/app/build/outputs/apk/debug/`-এর file `SendUserFile` দিয়ে পাঠাও।
- **পরের কাজ:** `APP-VISION.md` §৬-এর ক্রম মেনে চলো: ফেজ ২ শেষ; এখন মালিক আর কর্মচারীকে আলাদা দিকে নেওয়া (`ROLE-SPLIT.md`-এর প্রশ্নের উত্তর মালিকের কাছে লাগবে), তারপর Firebase push, তারপর ERP module; অথবা §৩খ (মালিক login করলে আসল server-এ পরীক্ষা)। শুরুর আগে মালিককে এক লাইনে জিজ্ঞেস করো। এই PC-তে full test-এর আগে একবার `npm run build` লাগে (না হলে admin পেজের test "Vite manifest not found"-এ fail করে)।

---

## ০. শুরুর আগে বাধ্যতামূলক

1. `CLAUDE.md` পড়ো এবং প্রতিটা নিয়ম মানো। তারপর `docs/mobile-app/CONTEXT.md` (মালিকের সিদ্ধান্তের log), `ARCHITECTURE.md` (সব page ও অবস্থা), `TRD.md` (API), `DESIGN.md` (lime/black design + **§৯ চূড়ান্ত অনুমোদিত Soft Minimalist + Bento Grid + Subtle Liquid Glass**), `IMAGE-PROMPTS.md`।
2. **Design-এর চূড়ান্ত রেফারেন্স ও ফ্লো (মালিক চূড়ান্ত অনুমোদন করেছেন, 2026-12-08):** `docs/mobile-app/references/final-ceo-home-lime.webp` (CEO Home) এবং `docs/mobile-app/references/cohesive-flow-samples/07-soft-lime-bento-minimalist.jpg` + `08-soft-lime-top-glow-minimalist.jpg`। **শুধু হোমপেজ নয় — Approvals, Notifications, Profile, More, সব ERP ও Investor পেজ থেকে শেষ পেজ পর্যন্ত** প্রতিটা স্ক্রিন একই নরম **Minimalist + Soft Bento Grid + Subtle Liquid Glass** ফ্লো-তে হবে (কোনো ভারী/brutal কালো ব্লক নয়, কোনো ফাঁকা/সাদামাটা পেজ নয়)।
3. **Claude memory-তে কিছুই save করবে না।** নতুন সিদ্ধান্ত `CONTEXT.md`-এর log-এ তারিখসহ।
4. ERP-তে যে নিয়ম আছে সেটা মালিককে জিজ্ঞেস করবে না, আগে code পড়ো। web `/office` আর `/investor` যা করে, app-ও তাই করবে। নতুন business rule বানাবে না। টাকার হিসাব app-এ হবে না, সব সংখ্যা server-এর পুরোনো service থেকে।
5. নতুন user-visible string: server-এ `lang/en.json` + `lang/bn.json`, app-এ `values/strings.xml` + `values-bn/strings.xml`, দুটোতেই একসাথে।
6. মালিকের সাথে কথা **শুধু বাংলায়**, ছোট আর সহজ ভাষায় (মালিক অ-টেকনিক্যাল)।

## ১. কোথায় কাজ করবে (মেশিনের setup, Windows + PowerShell)

> **দ্বিতীয় PC (user `USER`, 2026-12-08 থেকে):** folder `D:\Projects\code\Business-Dashboard-main`। PHP 8.4 `C:\Users\USER\tools\php84\php.exe` · Composer `C:\Users\USER\tools\composer\composer.bat` · JDK 21 `C:\Users\USER\tools\jdk-21.0.13.1+2` (`JAVA_HOME` set) · Android SDK + ADB `C:\Users\USER\AndroidDev\sdk\platform-tools\adb.exe` (`ims-app/local.properties` ও `ANDROID_HOME` সেট) · Node `C:\Program Files\nodejs` · gh `C:\Program Files\GitHub CLI\gh.exe`। সবই user PATH-এ (নতুন terminal লাগে)। `imagick` নেই: `composer install --ignore-platform-req=ext-imagick`। নিচের `bird`-এর path-গুলো প্রথম PC-র।

- **একটাই folder (মালিকের সিদ্ধান্ত 2026-12-08):** `C:\Users\bird\Documents\Code\Business-Dashboard-main`। এই folder-এ এখন git আছে (আগের `Business-Dashboard-git` copy-র পুরো history সহ), `vendor` আর `node_modules` এখানেই আসল। Branch: `feature/ims-mobile-app`। শুরুতে `git fetch origin` তারপর `git merge origin/main` (rebase না)।
- `Business-Dashboard-git` folder-এ **আর কাজ করবে না** (পুরোনো copy; তার `vendor`/`node_modules` এই folder-এর junction)। একত্র করার আগে এই folder-এর যে file-গুলো বদলেছিল (সবই পুরোনো সংস্করণ), তাদের backup: `C:\Users\bird\Documents\Code\Business-Dashboard-main-backup-2026-12-08`।
- এই folder-এ সাধারণ `php artisan test` ঠিক এই folder-এর code চালায়। (`Business-Dashboard-git`-এ চালালে Composer আর Laravel পুরোনো folder-এর code ধরত — পাওয়া গেছে 2026-12-08।)
- PHP: `C:\Users\bird\php84\php.exe` · Composer: `C:\Users\bird\composer\composer.phar` · Node: `C:\Users\bird\nodejs` (PATH-এ যোগ করো) · JDK: `$env:JAVA_HOME='C:\Users\bird\jdk-21\jdk-21.0.6+7'`
- GitHub CLI (login করা, account `bhd4232`): `C:\Users\bird\gh-cli\bin\gh.exe`। CI দেখতে: `gh run list --repo bhd4232/Business-Dashboard --branch feature/ims-mobile-app`।
- ADB: `C:\Users\bird\AppData\Local\Android\Sdk\platform-tools\adb.exe`। মালিকের ফোন: **Nokia G10, Android 13, 720×1600** (সরু স্ক্রিন)।
- App build: `cd ims-app; .\gradlew.bat assembleDebug`। Server ঠিকানা `ims-app/local.properties`-এ `imsApiBaseUrl=https://zamzaminv.app/` (git-এ যায় না, আছে)।
- টেস্ট: শুধু `php artisan test` বা `--filter=...`, **কখনো `--env` না**, কখনো seeder/`migrate:fresh`/`demo:refresh` না।
- এই PC-তে জানা fail (ঠিক করার চেষ্টা কোরো না): Backup* 8, R2BackupTest 1, OrderSummaryCardPdfTest 1, SesTrackingTest 5, ReleaseCutterTest 1, ReleaseNotesTest 4, EmailInboxPageTest 1, EmailInboxSettingsPageTest 1 (শেষ দুটো `main`-এও fail করে)।
- কিছু download/install করার আগে মালিকের অনুমতি (কী, কোথা থেকে, কত বড়)। Password, token, API key কখনো নিজে টাইপ করবে না; মালিক নিজে দেবেন।
- Git push-এ credential চাইলে: `git -c "credential.helper=" -c "credential.helper=!gh auth git-credential" push origin feature/ims-mobile-app` (আগে `$env:PATH="C:\Users\bird\gh-cli\bin;$env:PATH"`)।
- **PowerShell-এ file লেখা সাবধানে:** `Get-Content -Raw` / `Set-Content` বাংলা ও "·", "—" চিহ্ন নষ্ট করে (2026-12-07-এ একবার হয়েছিল)। Edit tool ব্যবহার করো, নয়তো `[IO.File]::ReadAllText($p, (New-Object Text.UTF8Encoding($false)))`।
- ফোনের screenshot: `& $adb exec-out screencap -p > file.png` PowerShell-এ ভাঙে; `cmd /c "adb exec-out screencap -p > file.png"` ব্যবহার করো। নমুনা মোড: login পেজে "Open as CEO / Open as Investor"।
- `main` merge করার পর `CHANGELOG.md` দেখো: release cut-এর কারণে নিজের নোট পুরোনো version-এর নিচে চলে যেতে পারে, `## [Unreleased]`-এর নিচে ফিরিয়ে আনো।

## ২. Build বাঁচানোর নিয়ম (মালিকের অনুরোধ 2026-12-07)

- **সব code আগে লিখে শেষ করো, তারপর একবার build।** প্রতিটা ছোট বদলের পর build করবে না।
- ধাপ: (ক) সব server API + টেস্ট লিখো, `--filter` দিয়ে চালাও → (খ) সব app স্ক্রিন লিখো → (গ) **একবার** `assembleDebug`, compile error থাকলে সব ঠিক করে আবার একবার → (ঘ) ফোনে একবার install করে সব স্ক্রিন একসাথে দেখো (`adb exec-out screencap -p`), সব সমস্যা লিখে রাখো → (ঙ) সব একসাথে ঠিক করে শেষ build।
- পুরো `php artisan test` (প্রায় ১ ঘণ্টা) শুধু কাজের শেষে একবার।

## ৩. কাজের তালিকা (এই ক্রমে)

### ক. এখনই ঠিক করার মতো ছোট জিনিস (ফোনে পাওয়া) — ✅ হয়ে গেছে 2026-12-07 (UPDATE_NOTES দেখো)
1. CEO Home-এর Warehouse tile-এ সরু স্ক্রিনে "In-Stock / In-Transit" pill দুটো মাঝের hub-এর নিচে ঢাকা পড়ে। 360dp চওড়ায় যেন না ঢাকে (ছোট pill, বা একটা pill, বা stack)।
2. দুটো illustration এখনো কোথাও ব্যবহার হয়নি: `ill_approvals` (Office work / অনুমোদন পেজের উপরে বা খালি অবস্থায়) আর `ill_statement` (Statement পেজ + investor home-এর "পুরো স্টেটমেন্ট")। `illustrationId("ill_…")` দিয়ে বসাও।
3. প্রতিটা পেজের design `final-ceo-home-lime.webp`-এর সাথে মিলিয়ে দেখো (তালিকা পেজগুলো এখন সাধারণ সাদা card)। একই lime/black লুক, বড় লেখা, এক চাপে কাজ।

### খ. আসল server-এ পরীক্ষা (মালিক ফোন connect করলে)
- আসল server-এ build install করো। **মালিক নিজে** ফোনে login করবেন (staff e-mail + authenticator code, আর একজন investor-এর phone)। প্রতিটা স্ক্রিনের সংখ্যা web `/office` ও `/investor`-এর সাথে মিলিয়ে দেখো। "Money to confirm"-এ আসল টাকা নিশ্চিত/বাদ **মালিকের সামনে ও অনুমতিতে** ছাড়া চাপবে না।

### গ. ফেজ ২-এর page (ARCHITECTURE.md §৩, প্রতিটার উৎস সেখানে লেখা)
অফিস দিক: O9 KYC যাচাই · O10 লাভ প্রস্তাব · O11 Settlement / লাভ বণ্টন · O12 মূলধন ফেরত · O13 Payout batch · O14 ইনভেস্টরের অনুরোধ · O15 নতুন আবেদন (Drafts) · O16 Support বার্তা · O17 প্রজেক্ট আপডেট (ক্যামেরা) · O18 ইনভেস্টর আমন্ত্রণ (WhatsApp/SMS share) · O19 সব company।
ইনভেস্টর দিক: I3-এর ছবি ও রিপোর্ট PDF · I4 slip PDF · I5 মাসিক PDF · I6 নতুন চুক্তি গ্রহণ · I7 অনুরোধ · I8 ফিড · I9 Support · I10 Profile / ব্যাংক / নমিনি · I11 KYC জমা (ক্যামেরা) · I12 আমার ব্যবসাগুলো।
সাধারণ: C6 invite link app-এ খোলা · C7 অংশ বাছাই · C11 company picker · C8 push notification · C9 অ্যাপ লক (আঙুলের ছাপ)।
- প্রতিটা: web-এর একই service/permission (Resource/Page ফাইল আগে পড়ো), প্রতিটা নতুন endpoint-এর feature test (অনুমতি ছাড়া 403, অন্য company-র তথ্য না পাওয়া, investor শুধু নিজেরটা), `TRD.md`-তে endpoint, `ARCHITECTURE.md`-তে ✅।
- পরিমাণ অনেক। ছোট ছোট অংশে কাজ করো (যেমন প্রথমে O9 + O14 + O15, যেগুলো "Office work"-এ সংখ্যা দেখায়)। প্রতিটা অংশ শেষে commit + push (feature branch)।

### ঘ. Professional app হিসেবে যা লাগবে
- **App icon ও splash:** lime/black adaptive icon (এখন placeholder), Android 12+ SplashScreen API।
- **ব্যবহারে সহজ:** pull-to-refresh, তালিকায় pagination, খালি/error/no-internet অবস্থা সব পেজে একরকম, বড় font-এ (system font scale) ভাঙে না, TalkBack-এর জন্য contentDescription।
- **গতি:** শেষ দেখা home ডেটা অল্প সময়ের জন্য cache (offline-এ পুরোনো সংখ্যা "শেষ আপডেট: …" সহ), Baseline Profile।
- **মান যাচাই:** `Money` formatter-এর unit test, মূল স্ক্রিনের Compose UI test, release build (`assembleRelease`) R8-সহ চলে কিনা।
- **CI:** `ims-app`-এর জন্য GitHub Actions workflow (self-hosted runner `vm13057053`, label `[self-hosted, linux, X64, zamzam]`) যা প্রতি push-এ debug APK বানায়। Runner-এ Android SDK আছে (ERP-র build-android সেখানে চলে)। Workflow বদলানোর আগে `.github/workflows/deploy.yml`-এর build-android দেখো।
- **নিরাপত্তা:** টাকার স্ক্রিনে screenshot বন্ধ (`FLAG_SECURE`) — মালিকের সিদ্ধান্ত লাগবে, জিজ্ঞেস করো; token Keystore-এ আছে (হয়ে গেছে)।
- **Play Store-এর প্রস্তুতি (code-এর অংশ):** `targetSdk` Play-এর সর্বশেষ চাহিদা অনুযায়ী (Context7/অফিসিয়াল ডক দেখে), versionCode/versionName নিয়ম, privacy policy পেজের লিংক (বিষয়বস্তু মালিক দেবেন), store screenshot।

## ৪. মালিকের সিদ্ধান্ত দরকার (নিজে ঠিক করবে না, সময় হলে বাংলায় জিজ্ঞেস করো)
- কোন company-র Play Store account থেকে publish হবে।
- ~~Package `com.zamzamint.invest` চূড়ান্ত কিনা~~ — **সিদ্ধান্ত (2026-12-09):** নাম **ZamZam International**, package **`com.zamzamint.app`**, Single Login (no in-app registration), Business ক্যাটাগরি (`PLAY-STORE-PREP.md`)।
- Release signing key (নতুন বানানো ও নিরাপদে রাখা) আর privacy policy-র লেখা।
- Warehouse / Website tile কবে (ফেজ ৩), কোন ডেটা দেখাবে।
- টাকার স্ক্রিনে screenshot বন্ধ করা হবে কিনা।
- Push notification-এর জন্য Firebase project (পুরোনো ERP app-এরটা নাকি নতুন)।

## ৫. জানা বাইরের বিষয় (app-এর বাইরে, শুধু মনে রাখো)
- Coolify-তে একই ERP-র দুটো app; মালিক বলেছেন **"clone-of-Business Dashboard" আসল**। পুরোনো "Business Dashboard" (localhost) থামানোর কাজ টনি (VPS agent) করছেন।
- ERP Android app-এর আসল release signing key পাওয়া যায়নি (server-এ শুধু debug key)। এটা IMS app-কে প্রভাবিত করে না।
- `main`-এ push-এর পর Coolify নিজে deploy করে, তবে আগে একবার কিছু push deploy হয়নি। প্রতিটা push-এর পর `https://zamzaminv.app/health/version`-এর `commit` মিলিয়ে দেখো।

## ৬. প্রতিটা অংশ শেষে
- সংশ্লিষ্ট টেস্ট + `--filter=TranslationParity`, শেষে একবার পুরো suite; app `assembleDebug`।
- `CHANGELOG.md` (`## [Unreleased]`-এর নিচে), `UPDATE_NOTES.md`, `CONTEXT.md` log, `ARCHITECTURE.md`, `TRD.md`, `docs/codebase-map/investments-ims.md`, `PROJECT_GUIDE.md` আপডেট।
- Commit + push **শুধু `feature/ims-mobile-app`-এ**। `main`-এ merge/push এখন নয় (মালিক 2026-12-08); পরে শুধু মালিকের স্পষ্ট অনুমতিতে, `docs/rules/git-and-commits.md` মেনে (কখনো force না)।
- মালিককে বাংলায় ছোট করে জানাও: কী হলো, কী যাচাই হলো, কী বাকি।
