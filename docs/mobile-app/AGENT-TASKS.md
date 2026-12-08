# IMS app — সাহায্যকারী agent-এর কাজ (হালনাগাদ 2026-12-08)

> মালিকের কথা: এই codebase-এ যে agent কাজ করে, সে মূল agent-এরই সাহায্যকারী। তাকে বেশি করে কাজ দাও; বারবার push করার দরকার নেই।
> মূল agent এরপর ফেজ ২-এর বাকি পেজ (O11 Settlement, O12 মূলধন ফেরত, O13 Payout batch) বানাবে। তাই নিচের file-গুলো **শুধু মূল agent বদলাবে**:
> `ims-app/.../data/Api.kt`, `data/Repository.kt`, `ui/pages/*.kt`, `MainActivity.kt`, `res/values*/strings.xml`, `routes/api.php`, `lang/*.json`, `app/Http/Controllers/Api/MobileApp/*`।
> নিচের প্রতিটা কাজ আলাদা নতুন file-এ (বা একটাই ছোট file-এ), যাতে ধাক্কা না লাগে।

## সবার জন্য একই নিয়ম

- আগে `CLAUDE.md` আর `docs/mobile-app/CONTEXT.md` পড়ো।
- **একই repo, কিন্তু নিজের worktree folder আর নিজের branch** (মূল folder-এ মূল agent কাজ করছে, সেখানে branch বদলাবে না):
  `cd C:\Users\USER\Documents\code\Business-Dashboard-main` → `git worktree add ..\bd-<topic> -b feature/ims-app-<topic> feature/ims-mobile-app` → `cd ..\bd-<topic>`।
  একই worktree আগে থেকে থাকলে নতুন নাম দাও (যেমন `bd-<topic>-2`)।
- কাজ শেষে নিজের branch-এ **শুধু commit করো, push করবে না।** worktree একই repo-র অংশ, তাই মূল agent commit-টা সরাসরি দেখে merge করে নেবে। `main` বা `feature/ims-mobile-app`-এ commit/merge করবে না। force কিছু না।
- Claude memory-তে কিছু save করবে না। কিছু download করার আগে মালিকের অনুমতি। Password/token নিজে টাইপ করবে না।
- উপরের "শুধু মূল agent" file-গুলো ছোঁবে না। প্রতিটা কাজে যে file-এর কথা বলা আছে শুধু সেগুলো। বাড়তি file লাগলে আগে মালিককে জিজ্ঞেস করো।
- `CHANGELOG.md`-এ `### Technical Notes`-এর **শেষে** এক লাইন, `UPDATE_NOTES.md`-এ প্রথম entry-র **নিচে** ছোট নোট (Commit status: "committed on `feature/ims-app-<topic>`, not pushed")।
- ERP-র নিয়ম code পড়ে বের করো, নতুন business rule বানাবে না।
- সব লিখে শেষ করে **একবার** test/build। কোনো test নিজের code-এর বাইরে কিছু ভুল দেখালে সেটা ঠিক করবে না — মালিককে জানাও।
- শেষে মালিককে বাংলায় ছোট করে জানাও: কী হলো, কী যাচাই হলো, কী বাকি, branch-এর নাম।
- এই PC-র tool: PHP `C:\Users\USER\tools\php84\php.exe` (`$env:PATH="C:\Users\USER\tools\php84;$env:PATH"`), JDK `C:\Users\USER\tools\jdk-21.0.13.1+2` (`$env:JAVA_HOME`), Android SDK `%LOCALAPPDATA%\Android\Sdk`। PHP test: `php artisan test --filter=<নাম>` (কখনো `--env` বা seeder না)। নতুন worktree-তে PHP test-এর আগে একবার `composer install --ignore-platform-req=ext-imagick`। App: `cd ims-app; .\gradlew.bat …` (`local.properties` মূল folder-এর `ims-app/local.properties` থেকে copy করো; git-এ নেই)।

## শেষ হওয়া কাজ

- ✅ কাজ ১ Money unit test, ✅ কাজ ২ CI `ims-app.yml`, ✅ কাজ ৩ lime/black app icon — তিনটাই `feature/ims-mobile-app`-এ merge হয়েছে (2026-12-08)।

---

## কাজ ৪ — app-এর দুই ভাষার লেখা মেলানোর test

**Prompt:**

```
ZamZam ERP repo। আগে C:\Users\USER\Documents\code\Business-Dashboard-main\docs\mobile-app\AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = strings-parity।

কাজ: নতুন file tests/Feature/ImsAppStringsParityTest.php (PHPUnit, Laravel-এর Tests\TestCase)।
ims-app/app/src/main/res/values/strings.xml আর values-bn/strings.xml পড়ে যাচাই করবে:
- দুই file-এ একই <string name> গুলো আছে (কোনোটা বাদ পড়েনি, বাড়তি নেই)। fail হলে কোন নামগুলো মেলে না সেটা message-এ দেখাবে।
- প্রতিটা string-এর placeholder (%1$s, %1$d, %2$s …) দুই ভাষায় একই।
- কোনো string ফাঁকা না।
- ইংরেজি file-এ escape ছাড়া apostrophe (') নেই (Android build ভাঙে; \' হতে হবে)।
শুধু এই test file। একবার চালাও: php artisan test --filter=ImsAppStringsParityTest। এখনকার file-এ কিছু না মিললে strings.xml ঠিক করবে না — মালিককে তালিকা দাও।
```

## কাজ ৫ — mobile API-র পাহারা test (সব route-এ login আর throttle আছে কিনা)

**Prompt:**

```
ZamZam ERP repo। আগে C:\Users\USER\Documents\code\Business-Dashboard-main\docs\mobile-app\AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = api-guard-test।

কাজ: নতুন file tests/Feature/Api/MobileAppRouteGuardTest.php।
আগে routes/api.php-এর /api/v1/app অংশ আর app/Http/Middleware/AuthenticateMobileApp.php পড়ো (কোন route-এ কোন middleware, কোনগুলো login ছাড়া খোলা — যেমন auth/login, code পাঠানো, password reset)।
Laravel-এর Route::getRoutes() দিয়ে যাচাই করবে:
- api/v1/app/office/* প্রতিটা route-এ AuthenticateMobileApp-এর office রূপ আছে; api/v1/app/investor/* প্রতিটায় investor রূপ।
- login ছাড়া খোলা route-গুলোর একটা স্পষ্ট তালিকা test-এ লেখা থাকবে; এর বাইরে নতুন কোনো খোলা route এলে test fail করবে (message-এ route-এর নাম)।
- প্রতিটা POST/PUT/PATCH/DELETE route-এ কোনো throttle middleware আছে।
শুধু এই test file। একবার চালাও: php artisan test --filter=MobileAppRouteGuardTest। কোনো route-এ পাহারা না থাকলে routes/api.php ঠিক করবে না — মালিককে জানাও (এটা মূল agent-এর file)।
```

## কাজ ৬ — app-এর JSON পড়ার unit test

**Prompt:**

```
ZamZam ERP repo। আগে C:\Users\USER\Documents\code\Business-Dashboard-main\docs\mobile-app\AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = json-tests।

কাজ: নতুন file ims-app/app/src/test/java/com/zamzamint/ims/data/ApiJsonTest.kt (JUnit 4, আগে থেকেই আছে)।
- আগে ims-app-এ app যে Json setting দিয়ে Retrofit চালায় সেটা খুঁজে পড়ো (ignoreUnknownKeys ইত্যাদি), test-এ হুবহু একই Json বানাও।
- server-এর আসল উত্তরের মতো JSON লিখে decode করো ও মান মিলাও: ProposalList (items + outcomes), ThreadDetail (messages, can_reply, can_close), KycDetail (checks-এ ok = true/false/null), RequestRow, DraftRow (issues list)। JSON-এর আকার server-এর code থেকে নাও: app/Http/Controllers/Api/MobileApp/OfficeProposalSupportController.php আর OfficeReviewController.php (পড়বে, বদলাবে না)।
- server-এ থাকা কিন্তু app-এ না থাকা বাড়তি key দিলেও decode হয় — একটা test।
- টাকার মান string ("12000.00") হিসেবে আসে — সেটা লক করো।
শুধু এই test file। একবার চালাও: .\gradlew.bat testDebugUnitTest। Api.kt-এর সাথে server না মিললে Api.kt ঠিক করবে না — মালিককে জানাও।
```

## কাজ ৭ — CI-তে unit test চালানো

**Prompt:**

```
ZamZam ERP repo। আগে C:\Users\USER\Documents\code\Business-Dashboard-main\docs\mobile-app\AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = ci-tests।

কাজ: .github/workflows/ims-app.yml-এ "Build debug APK"-এর আগে একটা step যোগ করো যা ./gradlew testDebugUnitTest চালায় (একই --no-daemon --max-workers=2 আর -Dorg.gradle.jvmargs setting)। test fail করলে job fail হবে।
test-এর report (ims-app/app/build/reports/tests/testDebugUnitTest) artifact হিসেবে রাখো, if: always() আর continue-on-error: true দিয়ে (storage ভরা থাকলেও job যেন না ভাঙে)।
শুধু এই workflow file। push নেই, তাই CI চলবে না — YAML ঠিক আছে কিনা একবার দেখে নাও (যেমন python -c "import yaml" থাকলে সেটা দিয়ে, না থাকলে চোখে)।
```

## কাজ ৮ — অফিসের লোকদের জন্য বাংলা ব্যবহার-নির্দেশিকা

**Prompt:**

```
ZamZam ERP repo। আগে C:\Users\USER\Documents\code\Business-Dashboard-main\docs\mobile-app\AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = user-guide।

কাজ: নতুন file docs/mobile-app/USER-GUIDE-BN.md — অফিসের লোক (CEO, manager, accountant) app দিয়ে কী কী করতে পারে, সহজ বাংলায়।
- উৎস: docs/mobile-app/ARCHITECTURE.md-এর ✅ পেজগুলো, docs/mobile-app/TRD.md, ims-app/app/src/main/res/values-bn/strings.xml (বোতামের নাম হুবহু এখান থেকে)।
- প্রতিটা পেজের জন্য: কোথা থেকে খোলে, কী দেখায়, কোন বোতাম কী করে, কার অনুমতি লাগে (manager / accountant — User::ROLE_PERMISSIONS থেকে পড়ো), কোন কাজ ওয়েবসাইটে করতে হয় আর কেন।
- নমুনা মোড (Open as CEO) কী, সেটাও লেখো।
- নতুন নিয়ম বানাবে না; যা code-এ নেই তা লিখবে না। ছোট বাক্য।
শুধু এই file।
```

## কাজ ৯ — ইনভেস্টর দিকের API-র পাহারা test (অন্যের তথ্য দেখা যায় না)

**Prompt:**

```
ZamZam ERP repo। আগে C:\Users\USER\Documents\code\Business-Dashboard-main\docs\mobile-app\AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = investor-isolation-test।

কাজ: নতুন file tests/Feature/Api/MobileAppInvestorIsolationTest.php।
- আগে app/Http/Controllers/Api/MobileApp/InvestorController.php, routes/api.php-এর investor অংশ, আর tests/Feature/Api/MobileAppApiTest.php পড়ো (helper-গুলোর ধাঁচ — company(), investor(), tokenFor(), bearer() — copy করে নিজের file-এ রাখো)।
- দুইজন ইনভেস্টর (একই company আর আলাদা company): A-র token দিয়ে B-র project, payout, statement, document কোনোটাই আসে না (তালিকায় নেই, সরাসরি id দিলে 404/403)।
- office token দিয়ে investor route, investor token দিয়ে office route — 401/403।
শুধু এই test file। একবার চালাও: php artisan test --filter=MobileAppInvestorIsolationTest। কোথাও অন্যের তথ্য দেখা গেলে controller ঠিক করবে না — সঙ্গে সঙ্গে মালিককে জানাও (নিরাপত্তার বিষয়)।
```
