# IMS Android app — পরের session-এর পুরো কাজের পরিকল্পনা (লেখা 2026-12-07)

> এই ফাইল পরের agent-এর জন্য। আগের সব কাজ শেষ এবং **live**: `main` = commit `6ac02d99`, দুই সাইটেই deploy হয়েছে
> (`https://zamzaminv.app`, `https://app.zamzamint.com`), `/api/v1/app/*` চালু, live database-এ `mobile_app_tokens` আছে।

---

## ০. শুরুর আগে বাধ্যতামূলক

1. `CLAUDE.md` পড়ো এবং প্রতিটা নিয়ম মানো। তারপর `docs/mobile-app/CONTEXT.md` (মালিকের সিদ্ধান্তের log), `ARCHITECTURE.md` (সব page ও অবস্থা), `TRD.md` (API), `DESIGN.md` (lime/black design), `IMAGE-PROMPTS.md`।
2. **Design-এর মূল ছবি:** `docs/mobile-app/references/final-ceo-home-lime.webp`। এটা খুলে দেখো। প্রতিটা নতুন স্ক্রিন এই লুকেই হবে: soft near-white background, lime fill + black text, black pill button with lime text, octagon/soft card, 3D illustration।
3. **Claude memory-তে কিছুই save করবে না।** নতুন সিদ্ধান্ত `CONTEXT.md`-এর log-এ তারিখসহ।
4. ERP-তে যে নিয়ম আছে সেটা মালিককে জিজ্ঞেস করবে না, আগে code পড়ো। web `/office` আর `/investor` যা করে, app-ও তাই করবে। নতুন business rule বানাবে না। টাকার হিসাব app-এ হবে না, সব সংখ্যা server-এর পুরোনো service থেকে।
5. নতুন user-visible string: server-এ `lang/en.json` + `lang/bn.json`, app-এ `values/strings.xml` + `values-bn/strings.xml`, দুটোতেই একসাথে।
6. মালিকের সাথে কথা **শুধু বাংলায়**, ছোট আর সহজ ভাষায় (মালিক অ-টেকনিক্যাল)।

## ১. কোথায় কাজ করবে (মেশিনের setup, Windows + PowerShell)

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
- Package `com.zamzamint.invest` চূড়ান্ত কিনা (প্রথম upload-এর পর বদলানো যায় না)।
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
- Commit + push **শুধু `feature/ims-mobile-app`-এ**। `main`-এ merge/push শুধু মালিকের স্পষ্ট অনুমতিতে, `docs/rules/git-and-commits.md` মেনে (কখনো force না)।
- মালিককে বাংলায় ছোট করে জানাও: কী হলো, কী যাচাই হলো, কী বাকি।
