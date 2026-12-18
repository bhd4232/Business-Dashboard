# IMS app — সাহায্যকারী agent-এর checklist (হালনাগাদ 2026-12-08)

> **মালিক, ছোট agent-কে কাজ দিতে `HELPER-NEXT.md` খুলুন** — সেখানে copy করে দেওয়ার মতো তৈরি বাক্স আছে (ক–ঙ)।

> **মালিকের কথা:** এই codebase-এ যে আরেকটা agent কাজ করে, সে মূল agent-এর সাহায্যকারী, ছোট model — তাই তাকে শুধু সহজ, এক-file-এর কাজ দাও, ধাপে ধাপে লেখা। তাকে নিয়মিত কাজ দাও। সে এই file দেখে কাজ নেবে, শেষ হলে এখানে টিক দেবে। মূল agent মাঝে মাঝে দেখে শেষ হওয়া কাজ merge করবে আর নতুন কাজ যোগ করবে।
>
> **সাহায্যকারী agent, তোমার জন্য:**
> 1. এই file-টা খোলো: `D:\Projects\code\Business-Dashboard-main\docs\mobile-app\AGENT-TASKS.md`
> 2. checklist-এ `[ ]` থাকা **প্রথম** কাজটা নাও।
> 3. শুরু করলে ঘরটা `[~]` করো আর "অবস্থা"-য় লেখো `চলছে`।
> 4. শেষ হলে ঘরটা `[x]` করো, "অবস্থা"-য় লেখো `commit <short hash>` আর এক লাইনে কী হলো।
> 5. তারপর পরের `[ ]` কাজটা নাও। কাজ না থাকলে মালিককে বলো "সব কাজ শেষ, নতুন কাজ লাগবে"।
> 6. **আগে `APP-VISION.md` পড়ো** (মালিকের পুরো চাওয়া)।

## Checklist

এই টেবিলে শুধু নিজের সারির ঘর আর "অবস্থা" বদলাবে; বাকিটা মূল agent-এর।

| ঘর | # | কাজ | branch / worktree | অবস্থা |
|---|---|---|---|---|
| [x] | ১ | Money unit test | `feature/ims-app-money-tests` | merge হয়েছে |
| [x] | ২ | CI `ims-app.yml` | `feature/ims-app-ci` | merge হয়েছে |
| [x] | ৩ | lime/black app icon | `feature/ims-app-icon` | merge হয়েছে |
| [x] | ৪ | দুই ভাষার string মেলানোর test | `feature/ims-app-strings-parity` | commit 7118831a; merge হয়েছে |
| [x] | ৫ | mobile API route পাহারা test | `feature/ims-app-api-guard-test` | commit 23ccb0c9; ৩/৩ test পাস (office/investor auth, public allowlist, mutating throttle) |
| [x] | ৬ | app-এর JSON পড়ার unit test | `feature/ims-app-json-tests` | commit e84a80d8; merge হয়েছে |
| [x] | ৭ | CI-তে unit test | `feature/ims-app-ci-tests` | commit b5a7737c; merge হয়েছে |
| [x] | ৮ | বাংলা ব্যবহার-নির্দেশিকা | `feature/ims-app-user-guide` | commit 995eaebd; merge হয়েছে |
| [x] | ৯ | ইনভেস্টর তথ্য আলাদা থাকার test | `feature/ims-app-investor-isolation-test` | commit dbd2e84e; ৩/৩ test পাস (৬৫ assertions, same/cross company ও cross-side isolation) |
| [x] | ১০ | O11–O13-এর JSON unit test | `feature/ims-app-json-tests-2` | commit 565bb061; ApiJsonMoneyOutTest পাস (SettlementRow/Detail, CapitalReturns, BatchRow/Detail, null date, string money) |
| [x] | ১১ | O11–O13-এর server-এর কিনারার test | `feature/ims-app-money-out-edge-tests` | commit 3a4a8448; ৪/৪ test পাস (২৪ assertions, সব ১০টি কিনারার ক্ষেত্র যাচাই) |
| [x] | ১২ | ব্যবহার-নির্দেশিকায় O11–O13 যোগ | `feature/ims-app-user-guide-2` | commit fe0a3bab; USER-GUIDE-BN.md-এ সেটেলমেন্ট, মূলধন ফেরত ও পেমেন্ট ব্যাচ যোগ |
| [x] | ১৩ | ERP module-এর মানচিত্র (অফিস কর্মচারীর দিকের জন্য) | `feature/ims-app-erp-map` | commit 8e194c9c; ERP-MODULES.md লেখা হয়েছে (৮ module + প্রস্তাবিত ক্রম) |
| [x] | ১৪ | Push notification-এর পরিকল্পনা (Firebase) | `feature/ims-app-push-plan` | commit b27d1cce; PUSH-PLAN.md লেখা হয়েছে (বর্তমান কোড, ঘটনা, VPS ও app তালিকা) |
| [x] | ১৫ | মালিক বনাম কর্মচারী আলাদা করার পরিকল্পনা | `feature/ims-app-role-split-plan` | commit 981a867d; ROLE-SPLIT.md লেখা হয়েছে (৩টি পথ ও মালিকের জন্য ৬টি প্রশ্ন) |
| [x] | ১৬ | অফিস home / Investment Center / to-do-র কিনারার test | `feature/ims-app-office-home-edge-tests` | commit f0cd1517; merge হয়েছে |
| [x] | ১৭ | Orders / Sales module-এর API নকশা | `feature/ims-app-orders-plan` | commit ef4d068b; merge হয়েছে |
| [x] | ১৮ | Product যোগ ও upload-এর API নকশা | `feature/ims-app-products-plan` | commit 04741656; merge হয়েছে |
| [x] | ১৯ | Inventory ও Purchasing-এর API নকশা | `feature/ims-app-stock-plan` | commit 6aa6d0fb; merge হয়েছে |
| [ ] | ২০ | Role-split JSON ও permission unit test | `feature/ims-app-role-split-tests` | বাকি |
| [ ] | ২১ | Reports, Courier, Email/SMS ও Resellers-এর JSON unit test | `feature/ims-app-operations-json-tests` | বাকি |
| [ ] | ২২ | Staff ERP API-র company ও role isolation কিনারার test | `feature/ims-app-erp-edge-tests` | বাকি |
| [ ] | ২৩ | Orders ও Customers-এর JSON unit test | `feature/ims-app-orders-json-tests` | বাকি |
| [ ] | ২৪ | Inventory, Purchases ও Products-এর JSON unit test | `feature/ims-app-inventory-products-json-tests` | বাকি |
| [ ] | ২৫ | ব্যবহার-নির্দেশিকায় Staff ERP (৮টি মডিউল ও ভিউ সুইচ) যোগ | `feature/ims-app-user-guide-erp` | বাকি |
| [-] | ২৬ | Investor Portal ফেজ ২ (I6–I12)-এর API নকশা | `feature/ims-app-investor-phase2-plan` | মূল agent নিজে করছে (ছোট agent নেবে না) |
| [x] | ২৭ | CEO হোমের Website টাইলের নকশা | `feature/ims-mobile-app` | মূল agent বানিয়েছে: `WEBSITE-TILE-PLAN.md` (API + পেজ সহ) |
| [ ] | ২৮ | ফোনের screenshot তোলার script | `feature/ims-app-phone-shots` | বাকি |
| [-] | ২৯ | Investor পেজের Bento সংখ্যার মানচিত্র | `feature/ims-app-investor-bento-map` | মূল agent নিজে করছে (ছোট agent নেবে না) |

> **2026-12-08 (আরও পরে):** ধাপ ২ শেষ। মূল agent এখন ধাপ ৩ (Investor Portal ফেজ ২) করছে, আর ২৬, ২৭, ২৯ নিজে করছে। ছোট agent শুধু ২০, ২৩, ২৪, ২১, ২৫ (এই ক্রমে) — প্রতিটার সহজ ধাপ `HELPER-NEXT.md`-এ। ২২ ও ২৮ আপাতত দেওয়া হবে না (কঠিন)।
>
> **কাজ ১৬–১৯ মূল agent merge করেছে** (`feature/ims-mobile-app`, 2026-12-08)। Role Split এবং Staff ERP-র **সব ৮টি মডিউল** (Orders/Sales, Products, Inventory, Purchasing, Sales Reports, Courier & Fraud Check, Email & SMS, Resellers) এবং CEO Warehouse টাইল শেষ হয়েছে। নতুন worktree **এখনকার `feature/ims-mobile-app`** থেকে বানাও।
> মূল agent-এর file-গুলো (`Api.kt`, `Repository.kt`, `ui/pages/*.kt`, `MainActivity.kt`, `routes/api.php`, `lang/*.json`, `CHANGELOG.md`, `UPDATE_NOTES.md`) ছোঁবে না।

## সবার জন্য একই নিয়ম

- **Repo-র নতুন জায়গা:** `D:\Projects\code\Business-Dashboard-main`। পুরোনো `C:\Users\USER\Documents\code\...` আর নেই।
- আগে `CLAUDE.md`, `docs/mobile-app/APP-VISION.md`, `docs/mobile-app/DESIGN.md` (§৯ সহ) আর `docs/mobile-app/CONTEXT.md` পড়ো।
- **চূড়ান্ত অনুমোদিত ডিজাইন স্টাইল — Soft Minimalist + Bento Grid + Subtle Liquid Glass (মালিক, 2026-12-08):** কখনোই শুধু হোমপেজ সুন্দর করে ভেতরের পেজ খালি রাখা যাবে না, আবার ভারী/brutal কালো ব্লকও করা যাবে না। `DESIGN.md` §৯ এবং `docs/mobile-app/references/cohesive-flow-samples/07-soft-lime-bento-minimalist.jpg` ও `08-soft-lime-top-glow-minimalist.jpg` মেনে প্রতিটা স্ক্রিন নরম, মিনিমালিস্ট ও ধারাবাহিক হবে।
- **একই repo, কিন্তু নিজের worktree আর নিজের branch।**
  - মূল folder-এ মূল agent কাজ করছে; সেখানে branch বদলাবে না, কিছু commit করবে না।
  - মূল folder-এ শুধু **এই file-এর checklist**-এর নিজের সারি বদলাবে।
  - নতুন worktree এভাবে বানাও:
    ```
    cd D:\Projects\code\Business-Dashboard-main
    git worktree add ..\bd-<topic> -b feature/ims-app-<topic> feature/ims-mobile-app
    cd ..\bd-<topic>
    ```
- কাজ শেষে নিজের branch-এ **শুধু commit করো, push করবে না।**
  - মূল agent commit-টা সরাসরি দেখে merge করবে।
  - `main` বা `feature/ims-mobile-app`-এ commit বা merge করবে না।
  - force কিছু না।
- **নিষেধ:**
  - Claude memory-তে কিছু save করবে না।
  - মালিকের অনুমতি ছাড়া কিছু download করবে না।
  - Password বা token নিজে টাইপ করবে না।
- **এই file-গুলো শুধু মূল agent বদলাবে:**
  - `ims-app/.../data/Api.kt`, `data/Repository.kt`
  - `ui/pages/*.kt`, `MainActivity.kt`
  - `res/values*/strings.xml`
  - `routes/api.php`, `lang/*.json`
  - `app/Http/Controllers/Api/MobileApp/*`
  - `CHANGELOG.md`, `UPDATE_NOTES.md`
- প্রতিটা কাজে যে file-এর কথা বলা আছে, শুধু সেগুলো ছোঁবে। বাড়তি file লাগলে আগে মালিককে জিজ্ঞেস করো।
- **CHANGELOG / UPDATE_NOTES:** নিজে লিখবে না (merge-এ ধাক্কা লাগে)। commit message-এ পরিষ্কার লেখো; মূল agent merge-এর সময় লিখে দেবে।
- ERP-র নিয়ম code পড়ে বের করো, নতুন business rule বানাবে না।
- সব লিখে শেষ করে **একবার** test/build। কোনো test তোমার code-এর বাইরের কোনো ভুল দেখালে সেটা ঠিক করবে না; checklist-এর "অবস্থা"-য় লেখো আর মালিককে জানাও।
- শেষে মালিককে বাংলায় ছোট করে জানাও: কী হলো, কী যাচাই হলো, কী বাকি, branch-এর নাম।
- **এই PC-র tool:**
  - PHP: `C:\Users\USER\tools\php84\php.exe` (`$env:PATH="C:\Users\USER\tools\php84;$env:PATH"`)
  - JDK: `C:\Users\USER\tools\jdk-21.0.13.1+2` (`$env:JAVA_HOME`)
  - Android SDK: `%LOCALAPPDATA%\Android\Sdk`
  - PHP test: `php artisan test --filter=<নাম>` (কখনো `--env` বা seeder না)
  - নতুন worktree-তে PHP test-এর আগে একবার: `composer install --ignore-platform-req=ext-imagick`
  - App: `cd ims-app; .\gradlew.bat …` (`local.properties` মূল folder-এর `ims-app/local.properties` থেকে copy করো; এটা git-এ নেই)

---

## কাজ ৫ — mobile API-র পাহারা test (প্রতিটা route-এ login আর throttle আছে কিনা)

- নতুন file: `tests/Feature/Api/MobileAppRouteGuardTest.php`
- **আগে পড়ো:**
  - `routes/api.php`-এর `/api/v1/app` অংশ
  - `app/Http/Middleware/AuthenticateMobileApp.php`
  - এখান থেকে জানবে কোন route-এ কোন middleware আছে, আর কোনগুলো login ছাড়া খোলা (যেমন login, code পাঠানো, password reset)।
- `Route::getRoutes()` দিয়ে যাচাই করো:
  - `api/v1/app/office/*`-এর প্রতিটা route-এ office রূপ আছে।
  - `api/v1/app/investor/*`-এর প্রতিটা route-এ investor রূপ আছে।
  - login ছাড়া খোলা route-এর একটা স্পষ্ট তালিকা test-এ লেখা থাকবে। এর বাইরে নতুন কোনো খোলা route এলে test fail করবে, message-এ route-এর নাম দেখাবে।
  - প্রতিটা POST/PUT/PATCH/DELETE route-এ throttle middleware আছে।
- চালাও: `php artisan test --filter=MobileAppRouteGuardTest`
- কোনো route-এ পাহারা না থাকলে `routes/api.php` ঠিক করবে না; checklist-এ লেখো।

## কাজ ৯ — ইনভেস্টরের তথ্য আলাদা থাকার test (চলছে)

- নতুন file: `tests/Feature/Api/MobileAppInvestorIsolationTest.php`
- যাচাই করো:
  - A-র token দিয়ে B-র project, payout, statement বা document কোনোটাই দেখা যায় না:
    - তালিকায় আসে না।
    - সরাসরি id দিলে 404 বা 403।
    - B একই company-র হোক বা আলাদা company-র, দুই ক্ষেত্রেই।
  - office token দিয়ে investor route, আর investor token দিয়ে office route: 401 বা 403।
- চালাও: `php artisan test --filter=MobileAppInvestorIsolationTest`
- কোথাও অন্যের তথ্য দেখা গেলে controller ঠিক করবে না। সঙ্গে সঙ্গে মালিককে জানাও (নিরাপত্তার বিষয়)।

## কাজ ১০ — O11–O13-এর JSON unit test

- নতুন file: `ims-app/app/src/test/java/com/zamzamint/ims/data/ApiJsonMoneyOutTest.kt`
- কাজ ৬-এর `ApiJsonTest.kt`-এর ধাঁচ মেনে করো, একই `Json` setting।
- **JSON-এর আকার** নাও `app/Http/Controllers/Api/MobileApp/OfficeMoneyOutController.php` থেকে (শুধু পড়বে)। এদের decode করে মান মিলাও:
  - `SettlementRow`
  - `SettlementDetail` (payouts, `in_batch` null অথবা লেখা)
  - `CapitalReturns` (`due`, `paid`, `accounts`, `methods`)
  - `BatchRow`
  - `BatchDetail` (items, `can_approve` / `made_by_you`)
- `settled_at` বা `payout_date` null এলেও decode হতে হবে।
- টাকার মান string হিসেবে আসে।
- চালাও: `.\gradlew.bat testDebugUnitTest`
- `Api.kt`-এর সাথে server না মিললে `Api.kt` ঠিক করবে না; checklist-এ লেখো।

## কাজ ১১ — O11–O13-এর server-এর কিনারার test

- নতুন file: `tests/Feature/Api/MobileAppMoneyOutEdgeTest.php`
- `tests/Feature/Api/MobileAppMoneyOutApiTest.php`-এর helper-গুলো copy করে নিজের file-এ রাখো।
- যেগুলো এখনো test হয়নি, সেগুলো যাচাই করো:
  - মূলধন ফেরতে ভবিষ্যতের তারিখ দিলে 422।
  - যে method নেই, সেটা দিলে 422।
  - অন্য company-র money account দিলে refused।
  - ভুল ধরনের proof file (যেমন .exe) দিলে service refuse করে।
  - ছবি proof দিলে private disk-এ জমা হয়।
  - ১০ অক্ষরের কম কারণে void করলে refused।
  - যে মানুষ ব্যাচ বানিয়েছে, সে approve করলে refused।
  - approve হয়নি এমন ব্যাচ complete করলে refused।
  - চালু ব্যাচে থাকা পেআউট "mark paid" করলে refused।
  - confirmed সেটেলমেন্ট আবার confirm করলে refused।
- নিয়ম নেবে service-গুলো থেকে: `CapitalReturnService`, `PayoutBatchService`, `PayoutCompletionService`, `SettlementService`।
- চালাও: `php artisan test --filter=MobileAppMoneyOutEdgeTest`
- controller-এ ভুল পেলে নিজে ঠিক করবে না; checklist-এ লেখো।

## কাজ ১২ — ব্যবহার-নির্দেশিকায় O11–O13

- কাজ ৮-এর `docs/mobile-app/USER-GUIDE-BN.md`-এ (তোমার নতুন branch-এ) সেটেলমেন্ট, মূলধন ফেরত আর পেমেন্ট ব্যাচের অংশ যোগ করো। কাজ ৮-এর ধাঁচ মেনে চলো।
- বোতামের নাম হুবহু `values-bn/strings.xml` থেকে নেবে।
- কার অনুমতি লাগে, সেটা `User::ROLE_PERMISSIONS` থেকে নেবে।
- কোন কাজ ওয়েবসাইটে হয়, সেটা `UPDATE_NOTES.md`-এর "Web only" লাইন থেকে নেবে।
- শুধু এই file।

## কাজ ১৩ — ERP module-এর মানচিত্র (অফিস কর্মচারীর দিকের প্রস্তুতি)

- নতুন file: `docs/mobile-app/ERP-MODULES.md` (বাংলা, ছোট বাক্য)
- **কেন:** মালিক চান অফিস কর্মচারী app থেকে ERP-র সাধারণ কাজ করতে পারুক (`APP-VISION.md` §৩)।
- **কোন module:**
  - Email/SMS
  - Products
  - Orders/Sales
  - Sales report
  - Inventory/Stock
  - Purchasing
  - Courier
  - Reseller
- প্রতিটা module-এর জন্য code পড়ে লেখো:
  - Filament resource বা page-এর file
  - মূল কাজগুলো (তালিকা, দেখা, যোগ, বদল, বিশেষ action)
  - কোন service বা model সেই কাজ করে
  - কোন permission লাগে (`User::ROLE_PERMISSIONS` বা policy থেকে)
  - ফোনে করা কঠিন কোনটা (বড় form, file upload, CSV)
  - app-এ আনলে কোন API লাগবে (শুধু প্রস্তাব)
- শেষে একটা প্রস্তাবিত ক্রম দাও: কোনটা আগে আনলে সবচেয়ে কাজে লাগবে, আর কেন।
- কোনো code বদলাবে না। শুধু এই file।

## কাজ ১৪ — Push notification-এর পরিকল্পনা (Firebase)

- নতুন file: `docs/mobile-app/PUSH-PLAN.md`
- code পড়ে লেখো ERP-তে এখন কী আছে:
  - `app/Services/FirebaseHttpV1Sender.php`
  - `app/Support/FirebaseSettings.php`
  - `app/Filament/Pages/PushNotificationSettings.php`
  - `FirebaseServiceWorkerController`
  - পুরোনো `android/` app কীভাবে token পাঠায় (কোন route, কোন table)
  - কোন কোন ঘটনায় এখন notification যায় (Notification class, listener, job)
- **মালিক যে notification চান:**
  - কেউ টাকা দিলে
  - পেআউট বা লাভ দেওয়া হলে
  - অনুমোদনের অপেক্ষা থাকলে
  - ইনভেস্টরের অনুরোধ বা support বার্তা এলে
- প্রতিটার জন্য লেখো: ERP-তে এখন কোন ঘটনা আছে, আর কাকে যাবে (ইনভেস্টর, মালিক না কর্মচারী)।
- **VPS agent-এর কাজের তালিকা:** Firebase project, service account, কোন setting কোথায়। VPS agent-এর কাছে Firebase-এর access আছে।
  - কোনো key বা secret এই file-এ লিখবে না।
- **app-এর কাজের তালিকা:**
  - `google-services.json`
  - token server-এ পাঠানোর নতুন API (প্রস্তাব)
  - notification চাপলে কোন পেজ খুলবে
- কোনো code বদলাবে না। শুধু এই file।

## কাজ ১৫ — মালিক বনাম অফিস কর্মচারী আলাদা করার পরিকল্পনা

- নতুন file: `docs/mobile-app/ROLE-SPLIT.md`
- **কেন:** মালিক চান login অনুযায়ী মালিক 3D command center-এ যাক, আর অফিস কর্মচারী সাধারণ ERP কাজের দিকে (`APP-VISION.md` §১)। এখন দুজনই একই দিকে যায়।
- code পড়ে লেখো:
  - ERP মালিক বা Super Admin চেনে কীভাবে (`User` model, `UserRoles`, `ROLE_PERMISSIONS`, `isSuperAdmin` বা এরকম কিছু)।
  - mobile login-এর উত্তর এখন কী দেয় (`app/Http/Controllers/Api/MobileApp/AuthController.php`-এর `role`, `MobileAppToken::SIDE_*`)।
  - app-এ `AppRole` কোথায় কোথায় ব্যবহার হয় (`ims-app` code-এ খুঁজে)।
- ২–৩টা পথ প্রস্তাব করো (যেমন login উত্তরে `side: owner|staff` যোগ করা), প্রতিটার ভালো-মন্দ সহ।
- মালিককে কী জিজ্ঞেস করতে হবে, তার তালিকা দাও। নিজে সিদ্ধান্ত নেবে না।
- কোনো code বদলাবে না। শুধু এই file।

## কাজ ১৬ — অফিস home / Investment Center / to-do-র কিনারার test

- নতুন file: `tests/Feature/Api/MobileAppOfficeHomeEdgeTest.php` (শুধু test; `OfficeController.php` বদলাবে না)।
- `GET /api/v1/app/office/home`, `/investment`, `/todo` (O1, O2, O7) যাচাই করো:
  - দুই company, দুই আলাদা currency (BDT আর USD): টাকা currency অনুযায়ী আলাদা থাকে, কখনো যোগ হয় না।
  - যে company খোলার অনুমতি নেই, তার টাকা বা to-do আসে না।
  - একই key-র to-do দুই company থেকে এলে count যোগ হয়।
  - investor token দিলে 401/403।
- ধাঁচ: `tests/Feature/Api/MobileAppMoneyOutApiTest.php`-এর helper (company, staffOf, tokenFor) নকল করো।
- চালাও: `php artisan test --filter=MobileAppOfficeHomeEdgeTest`। কোনো test fail করলে code ঠিক করবে না; কারণ লিখে মূল agent-কে জানাও।

## কাজ ১৭ — Orders / Sales module-এর API নকশা

- নতুন file: `docs/mobile-app/ORDERS-API-PLAN.md`
- **কেন:** `ERP-MODULES.md`-এর প্রস্তাবিত ক্রমে Orders/Sales প্রথম। code লেখার আগে নকশা লাগবে।
- code পড়ে লেখো (নতুন নিয়ম বানাবে না):
  - Filament-এ Orders, Customers, CustomerPayments, Quotations কোন resource, কোন service, কোন permission (`sales.*` ইত্যাদি)।
  - একটা order-এর status কী কী, কোন status থেকে কোনটায় যাওয়া যায়, কে পারে।
  - app-এ কোন route লাগবে (`/api/v1/app/office/orders` …), প্রতিটা route কোন service ডাকবে, কোন permission লাগবে।
  - কোন কাজ web-এই থাকা ভালো (বড় form, print, CSV) — কারণসহ।
  - কোন কোন screen লাগবে (তালিকা, বিস্তারিত, নতুন order), প্রতিটায় কী দেখাবে।
- `OfficeRecordsController`-এর ধাঁচ মেনে চলো (company অনুযায়ী `eachCompany` / `inCompany`, টাকা decimal string)।
- কোনো code বদলাবে না। শুধু এই file।

## কাজ ১৮ — Product যোগ ও upload-এর API নকশা

- নতুন file: `docs/mobile-app/PRODUCTS-API-PLAN.md`
- code পড়ে লেখো: Products, Categories, Media resource; product-এর দরকারি field; ছবি কোথায় রাখা হয় আর কোন file চলে; একসাথে অনেক product upload (Excel/CSV import) কীভাবে হয়; permission।
- app-এ: ফোনের ক্যামেরা দিয়ে ছবি তুলে নতুন product, দাম/stock বদলানো — কোন route, কোন service।
- কাজ ১৭-এর মতো একই কাঠামো। কোনো code বদলাবে না।

## কাজ ১৯ — Inventory ও Purchasing-এর API নকশা

- নতুন file: `docs/mobile-app/STOCK-API-PLAN.md`
- code পড়ে লেখো: StockMovements, StockPools, Warehouses, Containers, Shipments; Purchases, PurchaseReceipts, Suppliers, SupplierOrders, SupplierPayments — কোন service, কোন permission, কোন status।
- app-এ কোনগুলো সবচেয়ে কাজের (যেমন stock দেখা, মাল এসে পৌঁছানো রেকর্ড করা) — route আর screen-এর প্রস্তাব।
- মালিকের home-এর Warehouse টাইল (O20: স্টকে আছে / পথে আছে) কোন হিসাব থেকে আসবে, সেটাও লেখো।
- কাজ ১৭-এর মতো একই কাঠামো। কোনো code বদলাবে না।

## কাজ ২০ — Role-split JSON ও permission unit test

- নতুন file: `ims-app/app/src/test/java/com/zamzamint/ims/data/ApiJsonRoleSplitTest.kt`
- `ApiJsonTest.kt`-এর একই `Json` setting ব্যবহার করো।
- যাচাই করো:
  - `AppUser` নতুন ফিল্ডসহ (`is_owner`, `erp_role`, `has_ims_access`, `permissions`) এবং পুরোনো পেলোড (শুধু `id`, `name`, `role`) — দুটোই ঠিকমতো decode হয়।
  - `canOpenExecutive`: Super Admin (`isOwner = true`) এবং Manager (`hasImsAccess = true`) → `true`; `sales_staff` (`isOwner = false, hasImsAccess = false`) এবং Investor → `false`।
  - `hasPermission()`: `isOwner = true` বা `"*"` থাকলে সব permission `true`, নইলে শুধু তালিকায় থাকা permission `true`।
  - `ProfileInfo` নতুন ফিল্ডসহ (`is_owner`, `erp_role`) ও ছাড়া ঠিকমতো decode হয়।
- চালাও: `.\gradlew.bat testDebugUnitTest`। কোনো app code বদলাবে না।

## কাজ ২১ — Reports, Courier, Email/SMS ও Resellers-এর JSON unit test

- নতুন file: `ims-app/app/src/test/java/com/zamzamint/ims/data/ApiJsonOperationsTest.kt`
- `ApiJsonTest.kt`-এর একই `Json` setting ব্যবহার করো।
- `OfficeReportsController.php`, `OfficeCourierController.php`, `OfficeEmailSmsController.php` ও `OfficeResellersController.php` পড়ে JSON আকার নাও, আর যাচাই করো:
  - `SalesReportResponse` (`companies`, `top_products`, টাকার মান decimal string)
  - `CourierBookingsResponse`, `FraudCheckResponse` (`external`, `local`), `CourierReturnsResponse`
  - `EmailThreadsResponse`, `EmailThreadDetail`, `SmsSummaryResponse`
  - `ResellersResponse`, `ResellerPayoutsResponse`
- চালাও: `.\gradlew.bat testDebugUnitTest`। কোনো app code বদলাবে না।

## কাজ ২২ — Staff ERP API-র company ও role isolation কিনারার test

- নতুন file: `tests/Feature/Api/MobileAppErpEdgeTest.php` (শুধু test; কোনো controller বদলাবে না)।
- `MobileAppOrdersApiTest.php` / `MobileAppInventoryApiTest.php`-এর ধাঁচে যাচাই করো:
  - Investor token দিয়ে সব নতুন ERP route (`/office/orders`, `/office/products`, `/office/inventory/stock`, `/office/purchases`, `/office/suppliers`, `/office/reports/sales`, `/office/courier/bookings`, `/office/email/threads`, `/office/resellers`) — সবগুলোতে 401/403।
  - Staff-এর যে company-তে অনুমতি নেই, সেই company-র order, product, stock adjust, purchase advance, courier return বা reseller approve করতে গেলে 403/404।
  - Email inbox শুধু যে mailbox-এ ব্যবহারকারীর `EmailMailboxAccess` আছে সেটাই দেখায়; অন্য mailbox-এর thread id দিলে 403/404।
- চালাও: `php artisan test --filter=MobileAppErpEdgeTest`। কোনো controller-এ ভুল পেলে নিজে ঠিক করবে না; checklist-এ লিখে মূল agent-কে জানাও।

## কাজ ২৩ — Orders ও Customers-এর JSON unit test

- নতুন file: `ims-app/app/src/test/java/com/zamzamint/ims/data/ApiJsonOrdersTest.kt`
- `ApiJsonTest.kt`-এর একই `Json` setting ব্যবহার করো।
- `app/Http/Controllers/Api/MobileApp/OfficeOrdersController.php` পড়ে JSON আকার নাও, আর যাচাই করো:
  - `OrderList` (`counts` + `items`, nullable `tracking_code`/`customer_phone`)
  - `OrderDetail` (`items`, `payments`, `allowed_stages` with `reason_required`, `payment_methods`, nullable `courier`)
  - `CustomerRow` ও `CustomerDetail` (`recent_orders`, টাকার মান decimal string)
- চালাও: `.\gradlew.bat testDebugUnitTest`। কোনো app code বদলাবে না।

## কাজ ২৪ — Inventory, Purchases ও Products-এর JSON unit test

- নতুন file: `ims-app/app/src/test/java/com/zamzamint/ims/data/ApiJsonInventoryProductsTest.kt`
- `ApiJsonTest.kt`-এর একই `Json` setting ব্যবহার করো।
- `OfficeInventoryController.php` ও `OfficeProductsController.php` পড়ে JSON আকার নাও, আর যাচাই করো:
  - `StockList` (`warehouses`, `damage_sources`, `items`), `PurchaseRow`, `PurchaseDetail` (`flow`, `items`, `shipments`, `allowed_transitions`), `SupplierRow`
  - `ProductList`, `ProductDetail` (`variants`, nullable `name_bn`/`image_url`), `ProductCategoriesResponse`
- চালাও: `.\gradlew.bat testDebugUnitTest`। কোনো app code বদলাবে না।

## কাজ ২৫ — ব্যবহার-নির্দেশিকায় Staff ERP (৮টি মডিউল ও ভিউ সুইচ) যোগ

- `docs/mobile-app/USER-GUIDE-BN.md`-এ নতুন অংশ যোগ করো (কাজ ৮ ও ১২-এর ধাঁচে):
  - মালিক বনাম অফিস কর্মচারীর আলাদা হোম, আর More/Settings-এর কোনায় ভিউ বদলের বোতাম।
  - Staff ERP-র ৮টি মডিউল: Orders/Sales (ও কাস্টমার), Products (ছবিসহ নতুন পণ্য), Inventory/Stock, Purchasing (ও সাপ্লায়ার), Sales Reports, Courier & Fraud Check, Email & SMS, Resellers।
  - বোতামের নাম হুবহু `values-bn/strings.xml` থেকে এবং অনুমতি `User::ROLE_PERMISSIONS` থেকে নেবে।
- শুধু এই file।

## কাজ ২৬ — Investor Portal ফেজ ২ (I6–I12)-এর API নকশা

- নতুন file: `docs/mobile-app/INVESTOR-PHASE2-PLAN.md` (শুধু docs; কোনো code বদলাবে না)।
- `ARCHITECTURE.md`-এর I6–I12 (নতুন চুক্তি গ্রহণ, অনুরোধ, ফিড, Support, Profile / ব্যাংক / নমিনি, KYC জমা (ক্যামেরা), আমার ব্যবসাগুলো) প্রতিটার জন্য লেখো:
  - web `/investor` panel-এ এটা কোন Filament page / resource / service দিয়ে হয় (file path সহ), কোন permission বা নিয়ম আছে।
  - app-এর জন্য প্রস্তাবিত route (`/api/v1/app/investor/...`), request ও JSON উত্তরের আকার (টাকা decimal string)।
  - কোন কাজ app-এ সহজে আসবে আর কোনটা web-এ রাখাই ভালো (কারণসহ)।
  - feature test-এ কী দেখতে হবে (অন্য investor-এর তথ্য না পাওয়া, অন্য company না দেখা)।
- কাজ ১৭–১৯-এর মতো একই কাঠামো। নতুন business rule বানাবে না; যা code-এ নেই তা "মালিকের প্রশ্ন" অংশে লেখো।

## কাজ ২৭ — CEO হোমের Website টাইলের নকশা

- নতুন file: `docs/mobile-app/WEBSITE-TILE-PLAN.md` (শুধু docs)।
- এখন `OfficeController::home()`-এ `website_online` `null` (টাইলে "শীঘ্রই")। ERP-র code পড়ে লেখো:
  - "Website online" বলতে কোন আসল তথ্য বোঝানো যায় (যেমন `StorefrontSetting`-এর চালু/বন্ধ, maintenance mode, health check) — file path সহ, দুই site (zamzamint.com পাইকারি, zamzamgadgetbd.com খুচরা) আলাদা করে।
  - টাইলে আর কী দেখানো যায় (যেমন আজকের website অর্ডার) আর কোন service থেকে।
  - ONLINE সুইচ চাপলে কিছু বদলানো উচিত কিনা — ERP-তে সেই নিয়ম ও অনুমতি আছে কিনা; না থাকলে "মালিকের প্রশ্ন"-এ লেখো।
  - প্রস্তাবিত JSON আকার আর test-এর তালিকা।

## কাজ ২৮ — ফোনের screenshot তোলার script

- নতুন file: `ims-app/tools/phone-shots.ps1` (Windows PowerShell 5.1) আর `ims-app/tools/README.md` (২–৩ লাইনে ব্যবহার)। app code ছোঁবে না।
- ADB path parameter হিসেবে (ডিফল্ট `C:\Users\USER\AndroidDev\sdk\platform-tools\adb.exe`)। Script যা করবে:
  - ঐচ্ছিক `-Install` দিলে debug APK install, তারপর app চালু।
  - আগে `adb shell am start -n com.zamzamint.app/com.zamzamint.ims.MainActivity --ez agent_sample true` (sample বোতাম মানুষের কাছে লুকানো, মালিক 2026-12-17), তারপর login পেজে "Open as CEO" / "Open as Staff" / "Open as Investor" (parameter) চাপা: `uiautomator dump` থেকে লেখা খুঁজে bounds-এর মাঝখানে `input tap`।
  - parameter-এ দেওয়া বোতামের নাম (যেমন `Approvals,Notifications,More`) একে একে চেপে প্রতিটার screenshot `cmd /c "adb exec-out screencap -p > file.png"` দিয়ে, repo-র **বাইরের** একটা folder-এ।
  - ফোন আড়াআড়ি থাকলে (dump-এর bounds `wm size`-এর চেয়ে চওড়া হলে) থেমে বলবে "ফোন খাড়া করুন"। **ফোনের কোনো setting বদলাবে না** (মালিক rotation lock চাননি)।
- ফোন না পেলে শুকনো চালানো (`-WhatIf`) দেখিয়ে commit করো।

## কাজ ২৯ — Investor পেজের Bento সংখ্যার মানচিত্র

- নতুন file: `docs/mobile-app/INVESTOR-BENTO-MAP.md` (শুধু docs; কোনো code বদলাবে না)।
- নরম ডিজাইনে (`DESIGN.md` §৯) প্রতিটা পেজের উপরে Bento সারাংশ লাগে (১টা লাইম হাইলাইট কার্ড + ২–৩টা ছোট সংখ্যার কার্ড)। Investor দিকের প্রতিটা পেজের জন্য (Home, My projects, Project detail, Profit history / Payouts, Statement, Documents) লেখো:
  - এখনকার API (`ims-app/.../data/Api.kt`-এর data class ও `MobileAppInvestorController.php`) থেকে **আগে থেকেই আসা** কোন ফিল্ড দিয়ে কার্ডগুলো ভরানো যায়।
  - কোনটার জন্য নতুন ফিল্ড লাগবে, আর সেটা server-এর কোন service থেকে আসবে (`InvestorPortfolio`, `StatementService` …)। টাকার হিসাব app-এ হবে না।
