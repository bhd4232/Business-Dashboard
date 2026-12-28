# IMS Android App — Architecture & Page Structure

> Status: **মালিক অনুমোদন করেছেন** (2026-12-06)। ফেজ ১-এর সব page বানানো হয়েছে (C10 Profile 2026-12-07); 3D ছবি বসানো হয়েছে (2026-12-07); বাকি: আসল ফোনে পরীক্ষা।
> সাথে পড়ুন: `CONTEXT.md` (মালিকের সিদ্ধান্ত), `PRD.md` (কী ও কেন), `TRD.md` (কীভাবে), `DESIGN.md` (লুক)।

---

## ১. বড় ছবি

```
 ┌───────────────────────────┐          HTTPS (token)          ┌──────────────────────────────────┐
 │  Android app (ims-app/)   │  ───────────────────────────▶   │  এই ERP (Laravel)                │
 │  Kotlin + Jetpack Compose │   /api/v1/app/...               │  routes/api.php → App API        │
 │                           │  ◀───────────────────────────   │  controllers                     │
 │  • Login / Register       │          JSON                   │        │                          │
 │  • CEO/Office অংশ          │                                 │        ▼                          │
 │  • Investor অংশ            │                                 │  এখনকার service (একই নিয়ম):        │
 └───────────────────────────┘                                 │  OfficeFigures, CapitalCalculator, │
                                                               │  InvestorPortfolio, Settlement… │
                                                               │        │                          │
                                                               │        ▼                          │
                                                               │  একই database                     │
                                                               │  (web /office ও /investor-ও এটাই)  │
                                                               └──────────────────────────────────┘
```

- **App নিজে কোনো হিসাব করে না।** সব সংখ্যা ও সব কাজ ERP-র এখনকার service দিয়ে হয়। ফলে app-এ কিছু করলে সেটা web-এর `/office` ও `/investor`-এ সাথে সাথে দেখা যায়, আর উল্টোটাও।
- **App database ছোঁয় না**, শুধু API ডাকে। API চেক করে কে login করেছে আর তার অনুমতি আছে কিনা। Web-এ যে permission, app-এও সেই permission।
- **এক repo:** app (`ims-app/`) আর API (Laravel) এই একই repository-তে থাকে (§৬)।

## ২. দুই অংশ, এক দরজা

| | CEO / Office অংশ | Investor অংশ |
|---|---|---|
| কে | CEO ও অফিস স্টাফ (একই অবস্থান, মালিকের সিদ্ধান্ত) | ইনভেস্টর (চ্যানেল পার্টনারও) |
| Login কিসে | ERP `User` (অনুমতি `ims.office.access`) | `InvestorPortalAccount` (ফোন + পাসওয়ার্ড) |
| কী দেখে | সব ইনভেস্টর, সব প্রজেক্ট, টাকা, অনুমোদন | শুধু নিজের তথ্য |
| কোন company | অনুমতি অনুযায়ী এক বা সব company | যেসব company-তে তার account আছে |

Login screen একটাই। Login-এর পর server জানায় `role = office` নাকি `investor`, আর app সেই অনুযায়ী home খোলে। একই ফোন নম্বর দুই জায়গায় থাকলে (স্টাফ, আবার ইনভেস্টরও) কোনটা খুলবে, সেটা "বাছাই করুন" screen দিয়ে ঠিক হবে।

## ৩. Page structure (সব page)

চিহ্ন: ✅ বানানো (UI, নমুনা ডেটায়) · 🟡 ফেজ ১ · 🔵 ফেজ ২ · ⚪ ফেজ ৩ / মালিকের সিদ্ধান্ত লাগবে।
প্রতিটা page-এর পাশে লেখা আছে web-এর কোন page বা service থেকে তথ্য আসে।

### ৩.১ সবার জন্য (Common)

| # | Page | ভেতরে কী থাকবে | উৎস (ERP) | ফেজ |
|---|---|---|---|---|
| C1 | Splash | লোগো; সেভ করা login থাকলে সরাসরি home | — | ✅ |
| C2 | Login | ফোন/ইমেইল, পাসওয়ার্ড, দেখান/লুকান, "পাসওয়ার্ড ভুলে গেছি", "অ্যাকাউন্ট খুলুন" | ERP login + `Investor/Pages/Auth/Login` | ✅ UI · 🟡 API |
| C3 | Register | নাম, ফোন, পাসওয়ার্ড → OTP → অ্যাকাউন্ট (শুধু ইনভেস্টর; স্টাফ অ্যাকাউন্ট অফিস দেয়) | `Investor/Pages/Auth/Register`, `InviteService` | ✅ UI · 🟡 API + OTP |
| C4 | OTP যাচাই | ৬ ঘরের কোড, আবার পাঠান টাইমার; ইনভেস্টর SMS কোড দিয়ে sign in | `Investor/Pages/Auth/Login` (SMS কোড) | ✅ |
| C5 | পাসওয়ার্ড ভুলে গেছি | ফোন বা ই-মেইল → OTP → নতুন পাসওয়ার্ড (স্টাফ: ওয়েবসাইটে) | `Auth/ForgotPassword` | ✅ |
| C6 | Invite link দিয়ে খোলা | অফিসের পাঠানো লিংক app-এ খোলে, ফর্ম আগে থেকে পূরণ | `JoinWithInvite`, `InviteService` | ✅ (লিংক পেস্ট বা চাপ দিয়ে; চাপ দিলে প্রশ্ন ছাড়া খুলতে সার্ভারে assetlinks.json লাগবে) |
| C7 | অংশ বাছাই | একই মানুষ স্টাফ ও ইনভেস্টর হলে: "অফিস" / "ইনভেস্টর" | — | ✅ login-এই মেটে: e-mail দিলে অফিস, ফোন নম্বর দিলে ইনভেস্টর (`AuthController::login`)। app-এর ভেতরে এক চাপে দুই দিক বদলাতে স্টাফ ও ইনভেস্টর অ্যাকাউন্ট জোড়া লাগাতে হবে — ওয়েবে সেই জোড় নেই, তাই মালিকের সিদ্ধান্ত লাগবে |
| C8 | Notifications | সব নোটিফিকেশনের তালিকা, পড়া/না পড়া, চাপলে সংশ্লিষ্ট page | `ImsNotifier` | ✅ তালিকা · 🔵 push |
| C9 | Settings ("More" tab) | ভাষা (বাংলা/English), নোটিফিকেশন চালু/বন্ধ, অ্যাপ লক (আঙুলের ছাপ), Sign out | — | ✅ Profile, ভাষা (Android 13+; পুরোনো ফোনে ফোনের ভাষা), Sign out · 🔵 নোটিফিকেশন সুইচ, অ্যাপ লক |
| C10 | Profile | নাম, ফোন/ই-মেইল (শুধু দেখা), পাসওয়ার্ড বদল | `InvestorPortalAccountService`, Filament `EditProfile` | ✅ (ছবি ✅ 2026-12-09) |
| C11 | Business বদলানো | একাধিক company থাকলে উপরে company picker | `ImsOfficeCompanies`, `InvestorBusinessSwitchService` | ✅ অফিস দিক (CEO হোম + Investment Center, 2026-12-09); 🔵 ইনভেস্টর দিক |
| C12 | No internet / Error | বন্ধুত্বপূর্ণ বার্তা + "আবার চেষ্টা" | — | ✅ (সাধারণ) |

### ৩.২ CEO / Office অংশ

```
CEO Home (Executive Command Center)
├── Investment ─────────── Investment Center
│     ├── ইনভেস্টর তালিকা ──── ইনভেস্টর বিস্তারিত
│     ├── প্রজেক্ট/গ্রুপ তালিকা ── প্রজেক্ট বিস্তারিত
│     ├── লাভ বণ্টন (Profit proposals / Settlement)
│     ├── টাকা আসা নিশ্চিত (Pending money)
│     ├── মূলধন ফেরত (Capital returns)
│     ├── Payout batch
│     └── ডকুমেন্ট ও চুক্তি
├── Office ─────────────── অনুমোদন / To-do (৩টি বাকি)
│     ├── KYC যাচাই
│     ├── নতুন ইনভেস্টর আবেদন (Drafts)
│     ├── ইনভেস্টরের অনুরোধ (Requests)
│     └── Support বার্তা
├── Warehouse ──────────── (⚪ ERP stock — সিদ্ধান্ত লাগবে)
├── Website ────────────── (✅ সাইট অনলাইন/অফলাইন + আজকের অর্ডার, শুধু দেখা)
└── Business Command / Go to Dashboard ── সব company-র সারাংশ
```

| # | Page | ভেতরে কী থাকবে | উৎস (ERP) | ফেজ |
|---|---|---|---|---|
| O1 | **CEO Home** | ৪ tile (Investment, Warehouse, Website, Office), মাঝে Business Command hub, Business Health, "Go to Dashboard" | `OfficeFigures`, To-do গণনা | ✅ UI · 🟡 API |
| O2 | **Investment Center** | মোট মূলধন (capital at work), এই মাসে টাকা এসেছে, এই মাসে লাভ দেওয়া, বাকি payout; বড় টাইল গ্রুপ / ইনভেস্টর, তারপর লাভ বণ্টন (group বাছাই; প্রস্তাব → নিষ্পত্তি → ব্যাচ, মূলধন ফেরত, টাকা নিশ্চিত) আর সব প্রজেক্ট; ডকুমেন্ট ওপরে ছোট আইকন (`office/documents`); সাম্প্রতিক টাকা আসা | `OfficeFigures::capitalAtWork/receivedThisMonth/profitPaidThisMonth/payoutsDue/latestMoneyIn` | 🟡 |
| O3 | ইনভেস্টর তালিকা | Bento সারাংশ (মোট, KYC হয়েছে/বাকি/নেই), খোঁজা (নাম/ফোন), **"+": দাওয়াত পাঠানো বা অফিস থেকে যোগ (ব্যক্তি: NID স্ক্যান আর নমিনি; কোম্পানি: ট্রেড লাইসেন্স, TIN, প্রতিনিধি)**; investor পেজে "নমিনি বদলান" | `InvestorResource` form + `CreateInvestor`, `OfficeInvestorManageController` | ✅ |
| O4 | ইনভেস্টর বিস্তারিত | এক পেজে সব: টাকা, তথ্য (ID শেষ ৪ অক্ষর), KYC (চাপলে KYC যাচাই খোলে), নমিনি, অ্যাকাউন্ট সংখ্যা, কাগজপত্র (শুধু `investments.manage`), বিনিয়োগ | `Investor`, `InvestmentDocument` | ✅ দেখা · 🔵 বদলানো (ওয়েবে) |
| O5 | প্রজেক্ট/গ্রুপ তালিকা | অবস্থা (open/running/closed/settled), লক্ষ্য বনাম জমা, মেয়াদ; **"+" নতুন প্রজেক্ট** (নাম, ডিল, মেয়াদ, তারিখ, লক্ষ্য, অবস্থা, লাভের ভাগ = ১০০) | `InvestmentProjectResource`, `InvestorGroupResource` | ✅ |
| O6 | প্রজেক্ট বিস্তারিত | টাকার সারাংশ, ইনভেস্টর (চাপলে ইনভেস্টর খোলে), কাগজপত্র, "আপডেট লিখুন" | `ProjectFinancials`, `InvestmentDocument` | ✅ · 🔵 রিপোর্ট, নতুন প্রজেক্ট (ওয়েবে) |
| O7 | **অনুমোদন / To-do** (Office tile) | যা অপেক্ষায়: টাকা নিশ্চিত, KYC, আবেদন, অনুরোধ, লাভ প্রস্তাব — প্রতিটায় সংখ্যা | Office `Home` to-do | ✅ |
| O8 | টাকা আসা নিশ্চিত | ইনভেস্টর টাকা পাঠিয়েছে → প্রমাণ দেখে "নিশ্চিত" / "বাতিল" | `PendingMoney`, `MoneyConfirmationService` | ✅ |
| O9 | KYC যাচাই | NID ছবি + OCR তথ্য পাশাপাশি → অনুমোদন / ফেরত | `KycReviewResource`, `KycService` | ✅ |
| O10 | লাভ প্রস্তাব | প্রতিদিনের অটো প্রস্তাব → দেখে অনুমোদন | `ProfitProposalResource`, `ProposalService` | ✅ (খসড়া settlement নিশ্চিত করা web-এ, O11) |
| O11 | Settlement / লাভ বণ্টন | প্রজেক্ট শেষে লাভ ভাগের হিসাব দেখা ও নিশ্চিত | `SettlementService`, `ProjectProfitShareService` | ✅ (খসড়া নিশ্চিত + একটা পেআউট পরিশোধিত চিহ্ন; ২০২৬-১২-১১ থেকে সেটেল করাও অ্যাপে — O11a; বাতিল, election, প্রমাণের ছবি: web-এ) |
| O11a | সেটেল করার প্রজেক্ট | সময় শেষ হওয়া প্রজেক্ট: প্রফিট শেয়ার রিপোর্ট, লাভ ভাগ, একসাথে কয়েকটা সেটেল; সাইকেল শেষের পুশ | `ProfitShareReportService`, `ProjectProfitShareService`, `GroupPendingSettlementService` | ✅ (২০২৬-১২-১১) |
| O12 | মূলধন ফেরত | মেয়াদ শেষের ফেরতের তালিকা, প্রমাণ সহ পরিশোধ | `CapitalReturnResource`, `MaturityQueue` | ✅ (৩০ দিনের তালিকা থেকে; প্রমাণ ছবি/PDF; ভুল হলে বাতিল) |
| O13 | Payout batch | ব্যাচ অনুমোদন, পরিশোধ হয়েছে চিহ্ন | `PayoutBatchResource` | ✅ (অনুমোদন, পরিশোধিত রেকর্ড, বাতিল, একটা পেমেন্ট ব্যর্থ; ব্যাচ বানানো ও CSV: web-এ) |
| O14 | ইনভেস্টরের অনুরোধ | উত্তোলন/পুনঃবিনিয়োগ অনুরোধ → সিদ্ধান্ত | `InvestorRequestResource` | ✅ (top-up / emergency: web-এ) |
| O15 | নতুন আবেদন | Draft ইনভেস্টর → নিশ্চিত/বাতিল | `InvestorDraftResource` | ✅ (সম্পাদনা web-এ) |
| O16 | Support বার্তা | ইনভেস্টরের সাথে কথোপকথন | `SupportThreadResource`, `SupportService` | ✅ |
| O17 | প্রজেক্ট আপডেট / ফিড পোস্ট | ছবি তুলে আপডেট দেওয়া (ফোনের ক্যামেরা) | `ProjectUpdateService`, `FeedService` | ✅ (আপডেট লেখা ১২টা ছবিসহ, পরে ইনভেস্টরদের দেখানো; ফিড পোস্ট ৬টা ছবিসহ; উপরে আটকানো বদলানো, মন্তব্য বন্ধ/লুকানো, পোস্ট মোছা: web-এ) |
| O18 | ইনভেস্টর আমন্ত্রণ | লিংক বানিয়ে WhatsApp/SMS-এ শেয়ার | `InvestorInviteResource` | ✅ (তালিকা, আমন্ত্রণ বানানো, লিংক শেয়ার/কপি, বাতিল) |
| O19 | সব company | প্রতিটা company-র টাকা ও অপেক্ষার কাজ | `AllCompaniesFigures` | ✅ (শুধু দেখা) |
| O22 | **Accounts Center (2026-12-26)** | CEO হোমে চার টাইলের নিচে চওড়া Accounts কার্ড (সব অ্যাকাউন্টে এখন কত টাকা, আজ এলো/গেলো); ভেতরে এক company: টাকা, দেখা দরকার (শূন্যের নিচে অ্যাকাউন্ট, অপেক্ষার ভাউচার, সাপ্লায়ার/কাস্টমার বাকি), প্রতিটি ব্যাংক/নগদ/বিকাশ ও তার লাইন, যা আছে ও দেনা, লাভ, কোথা থেকে এলো/গেলো, খাত অনুযায়ী খরচ, ৫টা রিপোর্ট; টাকা সরানো / সাপ্লায়ারকে দেওয়া / খরচ — অ্যাকাউন্ট dropdown থেকে (ব্যাংক integration নেই) | `OfficeAccountsController`, `AccountsFigures`, `TradeCashBookService`, `AccountsScreens.kt` | ✅ |
| O20 | **Warehouse Center (W1–W6, 2026-12-08)** | CEO হোম থেকে Warehouse Center: পথে আছে / বন্দরে / খোলা LC / স্টক সারাংশ; **Imports** (৮ ধাপ + অনুমোদিত এক্সিকিউটিভ জার্নি ম্যাপ + PI/CI/PL PDF), **LC files** (৬ ধাপ, ৫ কাগজ ও বাকি তথ্য, ওয়েবে সম্পাদনার ⓘ), **Shipments & Containers**, **Landed Cost** (খরচ যোগ/মোছা ও স্টক দামে বসানো), **Stock** (Inventory), **Suppliers** (শুধু দেখা) | `OfficeWarehouseController`, `PurchaseWorkflowService`, `LcFileService`, `LandedCostService`, `WarehouseScreens.kt` | ✅ |
| O20q | **CEO Quotations (2026-12-26)** | চার tile-এর নিচে Quotations কার্ড (tile ও hub বদলায়নি) → এক কোম্পানি করে কোটেশন: মোট, বিক্রি হয়েছে, অপেক্ষায়, কোটেশন থেকে বিক্রি, সফলতার হার, কে বানাচ্ছেন, তালিকা ও বিস্তারিত (ফোনে কল / WhatsApp, যে অর্ডার হয়েছে); "New quotation" একই কোটেশন ফর্ম CEO-র নকশায় খোলে (`CeoQuoteLook`; কম ঘর, বাকি "আরও তথ্য"-এ) | `OfficeCeoQuotationsController`, `CeoQuotationFigures`, `CeoQuotationsScreens.kt`; প্ল্যান `CEO-QUOTATIONS-PLAN.md` | ✅ |

| O20a | **Selling (W7, 2026-12-24)** | Warehouse Center-এর তৃতীয় দরজা: বাছাই করা company-র বিক্রি — সময় (আজ / ৭ দিন / এই মাস / ক্যালেন্ডার), মোট বিক্রি · order · পাওয়া · বাকি, কোথা থেকে বিক্রি (order-এর `source`, website-এর নাম সহ), দিন ধরে chart, বেশি বিক্রি হওয়া পণ্য, order-এর অবস্থা; চাপলে company, উৎস আর সময় বাছাই করা Orders | `OfficeWarehouseController::selling()`, `App\Ims\Warehouse\SellingFigures`, `Order::ACCOUNTED_STATUSES`; plan `SELLING-PLAN.md` | ✅ |
| O20c | **Selling, "নজর দিন" (2026-12-24)** | লোকসানে বিক্রি হওয়া পণ্য, বিক্রি হচ্ছে কিন্তু স্টক low-stock সীমায়; পণ্যের তালিকা পিস / টাকা / লাভ ধরে সাজানো; পণ্যের পেজে আগের সময়ের সাথে তুলনা ও "স্টক কম" | `SellingFigures::attention()` / `productPrevious()`, `LowStockAlertService`-এর নিয়ম | ✅ |
| O20b | **Selling, দ্বিতীয় ধাপ (2026-12-24)** | আগের সমান দিনের সাথে তুলনা, লাভ (ERP Profit report-এর নিয়মে) · আদায় · ক্রেতার কাছে বাকি · বাতিল/ফেরত, পণ্যের তালিকা ও খোঁজা (বিক্রি না হলেও আসে), একটা পণ্যের পেজ (কত, কবে, কোথায়, কত দামে, লাভ), সেরা ক্রেতা, রিসেলার, বাকির তালিকা, রিপোর্ট (Sales / Profit / Customer dues, PDF বা Excel) | `SellingFigures` (`profit`, `products`, `product`, `previous`, `lost`, `customers`, `dues`, `resellers`), `OfficeWarehouseController::selling*()`, `ReportExportService` | ✅ |
| O22 | **Groups** (Investment-এর প্রথম টাইল, 2026-12-08) | গ্রুপের তালিকা বা টাইমলাইন, পিন (ফোনে, প্রতি জনের); একটা গ্রুপ: সারাংশ, project-গুলো, সদস্যের ৫ কলামের টেবিল, অফিসের নোট (investor দেখে না); project পেজে 3D টাকার চাকা; Investors আর Profit distribution-এ group বাছাই | `InvestorGroupResource`, `OfficeGroupsController` | ✅ দেখা · 🔵 গ্রুপ শুরু, সদস্য যোগ, পরের project (ওয়েবে) |
| O23 | **Email inbox** (CEO "More work"-এর প্রথম সারি, 2026-12-08) | ব্যবসার mailbox-গুলোর মেইল: Inbox/Sent, mailbox chip, খোঁজা, কথোপকথন, উত্তর, নতুন মেইল (কোন mailbox থেকে) | `EmailInbox` (ওয়েব), `OfficeEmailSmsController` | ✅ · mailbox যোগ ওয়েবে |
| O21 | Website | দুই সাইট অনলাইন কিনা, আজকের অর্ডার (চালু/বন্ধ ওয়েবে) | `OfficeWebsiteController`, `ResolveCompanyFromDomain` / `EnsureNextjsSiteEnabled`, `ReportService` | ✅ |
| O24 | **কোটেশন (নূর সোলার, 2026-12-26)** | Staff পোর্টালের হোমে প্রথম টাইল: তালিকা (খোঁজা, অবস্থা, খুচরা/পাইকারি), একটা কোটেশন (PDF, শেয়ার, অবস্থা বদলানো), নতুন/বদলানো (নাম + মোবাইল দিয়ে কাস্টমার, রেফারেন্স, খুচরা/পাইকারি, পণ্য, বিস্তারিত) | `OfficeQuotationPortalController`, `QuotationService`; app `ui/staff/StaffQuotations.kt`; `NOOR-SOLAR-PORTAL-PLAN.md` | ✅ |

### ৩.৩ Investor অংশ

```
Investor Home (Portfolio & Returns)
├── আমার প্রজেক্ট ──── প্রজেক্ট বিস্তারিত (আপডেট, ছবি)
├── লাভের হিসাব (Payouts)
├── ডকুমেন্ট ও চুক্তি
├── পুরো স্টেটমেন্ট (মাসিক PDF)
├── অনুরোধ (উত্তোলন / পুনঃবিনিয়োগ)
├── ফিড (প্রজেক্টের খবর)
├── Support
└── (চ্যানেল পার্টনার হলে) আমার ইনভেস্টর · কমিশন · আমন্ত্রণ
```

| # | Page | ভেতরে কী থাকবে | উৎস (ERP) | ফেজ |
|---|---|---|---|---|
| I1 | **Investor Home** | বিনিয়োগ, এখন পর্যন্ত লাভ, অবস্থা; ৩ tile; আসন্ন payout; "পুরো স্টেটমেন্ট" | `InvestorPortfolio::summary` | ✅ UI · 🟡 API |
| I2 | আমার প্রজেক্ট | প্রতিটা প্রজেক্ট: নাম, আমার টাকা, অবস্থা, মেয়াদ | `InvestorPortfolio::projects` | ✅ |
| I3 | প্রজেক্ট বিস্তারিত | অগ্রগতি, ছবি-আপডেট, রিপোর্ট PDF | `ProjectUpdateService`, report PDF | ✅ লেখা · 🔵 ছবি, PDF |
| I4 | লাভের হিসাব | payout তালিকা (তারিখ, পরিমাণ, প্রজেক্ট), slip PDF | `InvestorPortfolio::payouts` | ✅ তালিকা · 🔵 slip PDF |
| I5 | স্টেটমেন্ট | লেনদেনের তালিকা, প্রজেক্ট ফিল্টার, মাসিক PDF ডাউনলোড | `InvestorPortfolio::statement`, `StatementService` | ✅ তালিকা · 🔵 মাসিক PDF |
| I6 | ডকুমেন্ট ও চুক্তি | চুক্তি, সার্টিফিকেট; ডাউনলোড; নতুন চুক্তি গ্রহণ | `InvestorPortfolio::documents`, `Agreements` | ✅ দেখা, ডাউনলোড ও গ্রহণ |
| I7 | অনুরোধ | নতুন অনুরোধ (উত্তোলন/পুনঃবিনিয়োগ), আগেরগুলোর অবস্থা | `InvestorPortfolio::requests`, `Requests` | ✅ তালিকা, নতুন অনুরোধ, বাতিল (`InvestorRequestsController`) |
| I8 | ফিড | প্রজেক্টের খবর, লাইক, কমেন্ট | `FeedService` | ✅ (`InvestorFeedController`) |
| I9 | Support | অফিসকে বার্তা | `SupportService` | ✅ (`InvestorAccountController`) |
| I10 | Profile / ব্যাংক / নমিনি | তথ্য দেখা, ব্যাংক অ্যাকাউন্ট যোগ (অফিসের অনুমোদন সাপেক্ষে) | `Profile`, `BankAccounts`, `NomineeService` | ✅ দেখা + ব্যাংক যোগ · নমিনি বদল website-এ |
| I11 | KYC জমা | NID-এর ছবি তোলা (Google ডকুমেন্ট স্ক্যানার + সেলফি) | `KycService` | ✅ |
| I12 | আমার ব্যবসাগুলো | একাধিক company-তে বিনিয়োগ থাকলে প্রতিটার কার্ড | `MyBusinesses` | ✅ (`InvestorRequestsController::businesses`) |
| I13 | চ্যানেল পার্টনার: আমার ইনভেস্টর, কমিশন, আমন্ত্রণ | শুধু পার্টনারদের | `MyInvestors`, `Commissions`, `Invite` | ⚪ |

### ৩.৪ নিচের Navigation

- **CEO/Office:** Home · অনুমোদন (সংখ্যা সহ) · Notifications · More। ✅ 2026-12-07
- **Investor:** Home · প্রজেক্ট · **(মাঝে গোল সবুজ বোতাম: লেনদেন)** · Notifications (সংখ্যা সহ) · More। ✅ 2026-12-09। মালিকের সিদ্ধান্তে ৫টা জায়গা হয়েছে, কারণ মাঝের বোতামে লেখা থাকে না (DESIGN.md §৯)।
- Tab-এর page-এ পেছনের তীর নেই; Back চাপলে Home-এ ফেরে। Tile থেকে Office / আমার প্রজেক্ট খুললে সেই tab-এ যায়।
- সর্বোচ্চ ৪টা লেখাসহ বোতাম (investor অংশে এর সাথে মাঝের গোল বোতাম আছে), বড় icon + লেখা। নন-টেক মালিক এক চাপে যেকোনো জায়গায় যেতে পারবেন।

## ৪. ফেজ

| ফেজ | কী থাকবে | শেষে মালিক কী পারবেন |
|---|---|---|
| **ফেজ ১** | API login/register/OTP, CEO Home, Investment Center, ইনভেস্টর ও প্রজেক্ট দেখা, অনুমোদন তালিকা + টাকা নিশ্চিত, Investor Home, প্রজেক্ট, payout, স্টেটমেন্ট, ডকুমেন্ট, Notifications তালিকা, Settings | আসল হিসাব দেখা, টাকা আসা নিশ্চিত করা; ইনভেস্টররা নিজের সব দেখতে পারবেন |
| **ফেজ ২** | KYC, লাভ প্রস্তাব, settlement, মূলধন ফেরত, payout batch, অনুরোধ, আবেদন, support, আপডেট পোস্ট, push notification, app lock, company picker | অফিসের প্রায় সব অনুমোদন ফোন থেকে |
| **ফেজ ৩** | Warehouse, Website, চ্যানেল পার্টনার, Play Store প্রকাশ | পুরো Executive Command Center |

## ৫. App-এর ভেতরের গঠন (code)

```
ims-app/
├── app/src/main/java/com/zamzamint/ims/
│   ├── MainActivity.kt          ← navigation: কোন page কখন
│   ├── data/                    ← API ডাকা, login সেভ, টাকা দেখানো (হিসাব নয়)
│   │   ├── Api.kt               ← API-র চুক্তি (কোন URL, কী তথ্য)
│   │   ├── Repository.kt
│   │   └── Money.kt
│   └── ui/
│       ├── theme/               ← রং, লেখার মাপ (DESIGN.md-এর টোকেন)
│       ├── components/          ← octagon tile, hub, pill, বোতাম, কার্ড
│       ├── auth/                ← Login, Register, OTP, পাসওয়ার্ড
│       ├── home/                ← CEO Home, Investor Home
│       ├── office/              ← O2–O21 (ফেজ অনুযায়ী আসবে)
│       └── investor/            ← I2–I13
└── app/src/main/res/
    ├── values/strings.xml       ← English
    ├── values-bn/strings.xml    ← বাংলা
    └── drawable-nodpi/          ← 3D ছবি (IMAGE-PROMPTS.md)
```

ERP দিকে (ফেজ ১-এ বানানো হবে):

```
routes/api.php                         ← /api/v1/app/... routes
app/Http/Controllers/Api/App/          ← AuthController, OfficeController, InvestorController
app/Http/Resources/App/                ← JSON-এর রূপ
tests/Feature/Api/App/                 ← প্রতিটা endpoint-এর test (অনুমতি, company আলাদা থাকা)
```

## ৬. কেন একই repository-তে

- App আর API একসাথে বদলায়। একটা branch-এ দুটোই থাকলে API বদলালে app-ও একই সাথে ঠিক করা যায়।
- Agent একই জায়গায় service, permission আর app সব দেখতে পায়, ফলে কাজ দ্রুত হয় এবং ভুল কম।
- Server-এ deploy-এর সময় `ims-app/` বাদ যায় (`.dockerignore`), তাই website ভারী হয় না।
- App সবসময় API দিয়েই কথা বলবে, আলাদা repo হলেও এটাই লাগত। তাই আলাদা repo করে কোনো লাভ নেই, শুধু দুই জায়গায় মেলানোর ঝামেলা বাড়ে।
