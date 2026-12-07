# Prompt for the next session (IMS Android app) — written 2026-12-06

Copy everything below the line into a new session.

---

তুমি ZamZam ERP-এর IMS Android app ("ZamZam Invest") নিয়ে কাজ চালিয়ে যাবে। আগের session যেখানে থেমেছে, সেখান থেকে শুরু করো।

## আগে পড়ো (বাধ্যতামূলক)

1. `CLAUDE.md` (repo-র নিয়ম)।
2. `docs/mobile-app/CONTEXT.md` — মালিকের brief, নিয়ম, সিদ্ধান্তের log। **এটাই এই project-এর একমাত্র context-এর জায়গা।**
3. `docs/mobile-app/ARCHITECTURE.md` (সব page আর তাদের অবস্থা), `TRD.md` (API), `DESIGN.md` (lime/black design)।
4. `UPDATE_NOTES.md`-এর উপরের ৪টা section (আজকের কাজ)।

## কঠোর নিয়ম

- **Claude memory-তে কিছুই save করবে না** (teammates একই account ব্যবহার করে)। সব context এই repo-তে, নতুন সিদ্ধান্ত `CONTEXT.md`-এর log-এ তারিখসহ।
- Cloud session, shared artifact বা বাইরের কোনো service-এ এই project-এর context দেবে না।
- ERP-তে যে নিয়ম আগে থেকেই আছে, সেটা মালিককে প্রশ্ন করবে না — আগে code পড়ো, web portal যা করে app-ও তাই করবে। নতুন business rule বানাবে না।
- টাকার হিসাব app-এ হবে না; সব সংখ্যা server-এর পুরোনো service থেকে (`AllCompaniesFigures`, `InvestorPortfolio`, …)।
- নতুন user-visible string: server-এ `lang/en.json` + `lang/bn.json` দুটোতেই; app-এ `values/strings.xml` + `values-bn/strings.xml` দুটোতেই।
- Download/install করার আগে মালিকের অনুমতি নাও (কী, কোথা থেকে, কত বড়)।
- মালিক অ-টেকনিক্যাল, ব্যস্ত; উত্তর বাংলায়, ছোট আর সহজ।

## এই মেশিনের setup (Windows, PowerShell)

- PHP 8.4: `C:\Users\bird\php84\php.exe` (PATH-এ নেই, পুরো path দিয়ে চালাও)। Composer: `C:\Users\bird\composer\composer.phar`, `$env:COMPOSER_HOME='C:\Users\bird\composer\home'`।
- Node v20.18.0: `C:\Users\bird\nodejs` (PATH-এ যোগ করে চালাও)। `npm ci` + `npm run build` হয়ে গেছে, `public/build/manifest.json` আছে।
- JDK 21: `$env:JAVA_HOME='C:\Users\bird\jdk-21\jdk-21.0.6+7'`; app build: `cd ims-app; .\gradlew.bat assembleDebug`।
- টেস্ট: সবসময় শুধু `php artisan test` বা `--filter=...` (কখনো `--env` না)। `--parallel` চলবে না (ParaTest নেই)।
- এই folder git repo না, `CHANGELOG.md` নেই — commit/push সম্ভব না; CHANGELOG-এর লেখা `UPDATE_NOTES.md`-এ রাখা হয়।
- PowerShell 5.1-এ `Get-Content -Raw` + `WriteAllText` দিয়ে UTF-8 ফাইল লিখবে না — বাংলা/বিশেষ অক্ষর নষ্ট হয় (আগে একবার `routes/api.php`-এ হয়েছিল, ঠিক করা হয়েছে)। ফাইল বদলাতে Edit tool ব্যবহার করো।

## এখন পর্যন্ত যা হয়ে গেছে

- Server API `/api/v1/app/*` (`app/Http/Controllers/Api/MobileApp/`: Auth, Code, Office, OfficeRecords, Investor) + `MobileAppToken` + `AuthenticateMobileApp`। টেস্ট `tests/Feature/Api/MobileAppApiTest.php` — 25টা, সব পাস।
- App (`ims-app/`, Kotlin + Compose): login (স্টাফ two-factor সহ), SMS কোডে sign in (C4), পাসওয়ার্ড ভুলে গেছি (C5), CEO home, Investment Center, Office work, Investors, Projects, Money to confirm (টাকা পেয়েছি / বাদ দিন), Notifications, ইনভেস্টর home, My projects, Profit history, Statement, Documents। Debug build-এ "Open as CEO / Investor" sample mode।
- App-এর নাম অস্থায়ীভাবে "ZamZam Invest" / "জমজম ইনভেস্ট", package `com.zamzamint.invest`।

## ⚠️ এখন থেকে Git copy-তে কাজ করো (2026-12-07)

- সব IMS app কাজ commit হয়েছে: branch **`feature/ims-mobile-app`**, repo `bhd4232/Business-Dashboard`, local Git copy **`C:\Users\bird\Documents\Code\Business-Dashboard-git`**। `vendor` ও `node_modules` সেখানে `Business-Dashboard-main`-এর folder-এর junction (lock file একই)।
- পুরোনো `Business-Dashboard-main` folder-এ git নেই, আর কিছু file `main`-এর চেয়ে পুরোনো (mail-app, workflows, CHANGELOG)। সেখানে আর কাজ করো না।
- এখনও `main`-এ merge হয়নি → server-এ (`https://zamzaminv.app`) `/api/v1/app` 404। Merge-এর আগে মালিকের স্পষ্ট অনুমতি লাগবে (`docs/rules/git-and-commits.md`)।

## 2026-12-07-এর অবস্থা (scheduled run)

- ✅ ১ (failing test যাচাই — সব মেশিনের ঘাটতি, বিস্তারিত `UPDATE_NOTES.md`), ✅ ২ (C10 Profile + পাসওয়ার্ড বদল, ৫টা নতুন API টেস্ট), ✅ ৩ (নিচের bar), ✅ ৫ (Keystore)।
- ✅ ৪: ১৪টা ছবি 512 px WebP (মোট 328 KB) `res/drawable-nodpi/`-এ বসানো; প্রতিটা স্ক্রিন নাম দিয়ে খোঁজে (`illustrationId("ill_…")`)। Release APK 2.40 MB। (মালিকের অনুমতিতে Google-এর libwebp 1.5.0 দিয়ে convert, শুধু scratch folder-এ রাখা।) আসল ফোনে দেখা বাকি।
- ৬ (আসল ফোন) ও ৭ (মালিকের সিদ্ধান্ত) আগের মতোই বাকি।

## বাকি কাজ (এই ক্রমে করো)

### 1. পুরো টেস্ট স্যুটের ফল যাচাই
- আগের session-এ পুরো স্যুট চলেছে (৫৬ মিনিট): 5528 pass, 8 skip, 22 fail। একটা আমাদের ছিল (`UserTrashTest` — `mobile_app_tokens.user_id`), ঠিক করা হয়েছে, এখন পাস।
- বাকি ২১টা দেখে মনে হয় এই Windows মেশিনের ঘাটতি, তবে একটা একটা করে প্রমাণ করা হয়নি: Backup* (8, mysql/mysqldump নেই), `OrderSummaryCardPdfTest` (Imagick নেই), `SesTrackingTest` (5, Windows OpenSSL test certificate বানাতে পারে না), `ReleaseNotesTest` (4) + `ReleaseCutterTest` (এই copy-তে `CHANGELOG.md`/git নেই), `R2BackupTest` (1), `CompanyEmailSetupTest` (random `invoice_prefix` মিলে যাওয়া — flaky মনে হয়)।
- এই failing test file-গুলো `--filter` দিয়ে আলাদা চালিয়ে প্রত্যেকটার কারণ নিশ্চিত করো (পুরো স্যুট আবার চালাতে হবে না)। আমাদের কাজের সাথে কোনোটার সম্পর্ক থাকলে ঠিক করো; মেশিনের ঘাটতি হলে ঠিক করার চেষ্টা না করে মালিককে জানাও। ফল `UPDATE_NOTES.md`-এ লেখো।

### 2. ফেজ ১-এর শেষ page: C10 Profile ও পাসওয়ার্ড বদল
- `ARCHITECTURE.md`-এর C10 দেখো। দুই দিকেই: নাম, ফোন/ই-মেইল (শুধু দেখা), ভাষা, sign out, পাসওয়ার্ড বদল (পুরোনো + নতুন + আবার)।
- ইনভেস্টর: web portal-এর password বদলের নিয়ম (`InvestorPortalAccountService::updatePassword`, `ImsPassword::rule()`)। স্টাফ: web-এর profile/password নিয়ম খুঁজে সেটাই ব্যবহার করো। পাসওয়ার্ড বদলালে অন্য সব ফোনের login বন্ধ হয় (model hook আছে) — এই ফোনে নতুন token দাও।
- এখন `CeoArea.Profile`, `InvestmentArea.Profile`, `InvestorArea.Profile` "শীঘ্রই আসছে" পেজে যায় — আসল পেজে যুক্ত করো।
- API টেস্ট যোগ করো (ভুল পুরোনো পাসওয়ার্ড, দুর্বল পাসওয়ার্ড, অন্য token বন্ধ হওয়া)।

### 3. নিচের navigation bar
- পরিকল্পনা: Home · Approvals · Notifications · More (`ARCHITECTURE.md` দেখো)। Notifications এখন Settings থেকে খোলে — bar আসার পর সেখানে সরাও। ইনভেস্টর দিকের bar-এ কী থাকবে ARCHITECTURE অনুযায়ী ঠিক করো।

### 4. 3D illustration app-এ বসানো
- GPT দিয়ে ১৪টা ছবি তৈরি হয়ে গেছে: `docs/mobile-app/illustrations/source/ill_*.png` (প্রতিটা ~1–1.6 MB, transparent PNG; `generation-manifest.json` আর `README.md` সাথে আছে)।
- প্রতিটাকে 512 px WebP (transparent রেখে) বানিয়ে `ims-app/app/src/main/res/drawable-nodpi/`-এ রাখো। কোন tool দিয়ে convert করবে ঠিক করো; নতুন কিছু download করতে হলে আগে মালিকের অনুমতি নাও।
- এখন app-এ icon placeholder (`IllustrationPuck`) আছে — CEO home tiles, Investment Center, investor home, login hero, empty state, notifications ইত্যাদিতে আসল ছবি বসাও। ছবির নাম আর কোন স্ক্রিনে যাবে `IMAGE-PROMPTS.md` আর manifest-এ আছে।
- APK-এর আকার আগে-পরে মিলিয়ে দেখো (app হালকা রাখতে হবে)।

### 5. Release-এর আগের নিরাপত্তা
- Token Android Keystore দিয়ে encrypt করে রাখা (`Repository.kt`-এর TODO)।

### 6. আসল ফোনে টেস্ট (মালিক ফোন connect করবেন)
- উপরের কাজ শেষ হলে মালিককে বলো app প্রায় ready; তিনি ADB দিয়ে ফোন connect করবেন। তখন: `adb devices`, debug APK install, sample mode আর আসল server দুই ভাবেই সব স্ক্রিন দেখা। আসল server-এর ঠিকানা `ims-app/local.properties`-এ `imsApiBaseUrl=` (git-এ যায় না)।
- ফোন connect না হওয়া পর্যন্ত এই ধাপ শুরু করবে না।

### 7. মালিকের সিদ্ধান্ত দরকার (নিজে ঠিক করবে না, সময় হলে জিজ্ঞেস করো)
- কোন company-র Play Store account থেকে publish হবে।
- প্রথম upload-এর আগে package `com.zamzamint.invest` চূড়ান্ত (পরে আর বদলানো যায় না)।
- Warehouse / Website tile কবে আসবে (ফেজ ৩)।
- Release signing key আর privacy policy (Play Store-এর আগে)।

## প্রতিটা কাজ শেষে

- সংশ্লিষ্ট টেস্ট + `--filter=TranslationParity` + `assembleDebug` চালাও।
- `CONTEXT.md` (log), `ARCHITECTURE.md` (✅), `TRD.md` (নতুন endpoint), `UPDATE_NOTES.md`, `docs/codebase-map/investments-ims.md` আপডেট করো।
- মালিককে বাংলায় ছোট করে জানাও কী হলো, কী যাচাই হলো, কী হয়নি।
