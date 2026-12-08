# শক্তিশালী সহকারী agent-এর কাজ: Investor Feed (I8) + Investor হোম Bento

মালিক এই ফাইলটা তোমাকে দেবে। কাজ শুরুর আগে পুরোটা পড়ো।
মূল agent একই সময়ে **KYC (I11)** আর **চুক্তি গ্রহণ (I6)** বানাচ্ছে।
দুজনের কাজ পরে মূল agent merge করবে।

## কড়া নিয়ম
- Repo: `D:\Projects\code\Business-Dashboard-main`। তুমি কাজ করবে **নিজের worktree-তে**:
  ```powershell
  cd D:\Projects\code\Business-Dashboard-main
  git worktree add ..\bd-investor-feed -b feature/ims-app-investor-feed feature/ims-mobile-app
  cd ..\bd-investor-feed
  ```
- শুধু `feature/ims-app-investor-feed`-এ commit করবে। **push করবে না**, merge করবে না, `main`/`master` ছোঁবে না, force push কখনো না।
- Password, token, Firebase key নিজে টাইপ করবে না।
- Claude memory-তে কিছু save করবে না। সিদ্ধান্ত লিখবে `docs/mobile-app/`-এর ফাইলে।
- ERP-র নিয়ম কোড পড়ে বের করবে, নতুন business rule বানাবে না। ওয়েবে যা হয়, app-এ ঠিক তাই।
- **ফোন (ADB) ব্যবহার করবে না।** ফোন মূল agent চালাচ্ছে, দুজন একসাথে tap করলে গোলমাল হবে। তুমি শুধু build আর test পাস করাবে। ফোনে দেখা মূল agent করবে।
- মালিকের সাথে কথা ছোট, সহজ বাংলায়।

## তোমার কাজ ১: Feed (I8), সার্ভার
ওয়েব পেজ: `app/Filament/Ims/Portal/Pages/Feed.php` (portalRole `holder`, মানে investor আর partner দুজনেই)।
সার্ভিস: `app/Ims/Feed/FeedService.php` (`seen`, `toggleLike`, `comment`, `deleteOwn`)। এই সার্ভিসই ডাকবে, নিয়ম নিজে লিখবে না।

- নতুন controller: `app/Http/Controllers/Api/MobileApp/InvestorFeedController.php`।
  নমুনা হিসেবে দেখো `InvestorAccountController.php` আর `InvestorRequestsController.php`:
  - প্রতিটা কোম্পানি `InvestorPortfolio::entries()` থেকে, আর পড়া/লেখা `$this->portfolio->inCompany(...)`-এর ভেতরে।
  - ভুল হলে `{'ok':false,'error':'refused','message':...}`, status 422 (`refused()` helper কপি করো)।
  - অন্য কোম্পানি বা অন্যের জিনিস হলে 404।
  - Feed শুধু সেই কোম্পানিতে দেখাবে যেখানে ওয়েবের Feed পেজ খোলে। IMS portal-এর পেজ, তাই `imsIsLive()` দেখো, `supportEntries()`-এর মতো। কিন্তু role `holder`, তাই partner-ও বাদ যাবে না।
- Routes: `routes/api.php`-এ investor group-এ, **`account/payment-accounts` লাইনের ঠিক পরে**, একটা `// I8 Feed` comment দিয়ে:
  - `GET feed`: পোস্টের তালিকা (ওয়েবের মতো pinned আগে, নতুন আগে, ৩০টা)। প্রতিটা পোস্টে company, title, body, kind, link_url, published_at, likes_count, liked_by_me, comments_enabled, ছবির URL-এর তালিকা, comments (দেখানো যায় এমনগুলো; নাম ওয়েবের নিয়মে, অন্যের comment নামহীন; `mine` ফ্ল্যাগ)। খোলার সময় ওয়েবের মতো `seen()` ডাকো।
  - `POST feed/{company}/{post}/like` (throttle আলাদা লাগবে না, সার্ভিসেই limit আছে)।
  - `POST feed/{company}/{post}/comments`, body: `body`।
  - `POST feed/{company}/comments/{comment}/delete`।
  - ছবি: ওয়েবের feed blade (`resources/views/filament/ims/portal/feed.blade.php`) কীভাবে ছবি দেখায় দেখো। app-এর Bearer token দিয়ে খোলা যায় এমন একটা route বানাও, যেমন `GET feed/{company}/images/{image}`। নিজের কোম্পানির ছবি ছাড়া 404।
- Test: `tests/Feature/Api/MobileAppInvestorFeedTest.php`। নমুনা `MobileAppInvestorAccountTest.php`, ওর `company/account/bearer` helper কপি করো, `$prefix` অন্য সংখ্যা নাও (যেমন 8500)। অন্তত:
  - পোস্ট দেখা যায় আর seen রেকর্ড হয়
  - like/unlike
  - comment, খালি comment 422, বন্ধ comment 422
  - নিজের comment মোছা যায়, অন্যের মোছা যায় না
  - অন্য কোম্পানির পোস্ট বা ছবিতে 404
  - IMS বন্ধ থাকলে feed খালি
  - token ছাড়া 401
- চালানো: `C:\Users\USER\tools\php84\php.exe artisan test --filter=MobileAppInvestorFeed` (কখনো `--env` দেবে না)।

## তোমার কাজ ২: Feed, app
App: `ims-app/` (Kotlin, Compose)।
- `data/Api.kt`: নতুন endpoint আর DTO। **ফাইলের শেষের দিকে নিজের অংশ একসাথে রাখো**, `// I8 Feed` comment দিয়ে, যাতে merge সহজ হয়।
- `data/Repository.kt`: matching ফাংশন। sample mode-এ `SampleData`-তে ২–৩টা নমুনা পোস্ট, লেখা `sampleGuard` দিয়ে আটকানো (আগের ফাংশনগুলো দেখো)।
- নতুন ফাইল `ui/pages/InvestorFeedScreens.kt`: `MyFeedScreen`।
  - পোস্ট কার্ড: কোম্পানির নাম, সময়, title, body, ছবি (horizontal), like বোতাম + সংখ্যা, comment দেখা/লেখা/নিজেরটা মোছা।
  - ছবি লোড: Bearer token লাগবে, তাই app-এ যেভাবে token দিয়ে request যায় (OkHttp client) সেটাই ব্যবহার করো।
  - ব্যবহার করো: `rememberActions()`, `runner(actions){}`, `ConfirmDialog`, `ActionErrorDialog` (ReviewScreens.kt), `Line`, `Title`, `Muted`, `pageBottom()` (Pages.kt), `BentoSummary`, `BentoStat`, `SoftEmpty` (SoftBento.kt)।
  - Import: `androidx.compose.material.icons.rounded.*` wildcard, আলাদা করে BentoStat import করলে ambiguity error হয়।
- `MainActivity.kt`: নতুন route `MyFeed` ("my-feed"), আর `InvestorArea.Feed -> nav.navigate(Routes.MyFeed)`।
- Strings: `res/values/strings.xml` (EN) আর `res/values-bn/strings.xml` (BN) **দুটোতেই** একই key। Key-এর শুরু `feed_`। EN-এ apostrophe থাকলে `\'` লিখবে। নিজের key-গুলো ফাইলের শেষে `<!-- I8 Feed -->` comment-এর নিচে রাখো।

## তোমার কাজ ৩: Investor হোম Bento স্টাইলে
ফাইল: `ui/home/HomeScreens.kt`, `InvestorHomeScreen` (প্রায় লাইন ৩৩৯)।
এই ফাইল **শুধু তুমি** ছোঁবে, মূল agent ছোঁবে না।

- এখন এটা পুরনো `SoftCard`, `InkButton` আর 3D `MiniTile` ব্যবহার করে। এটাকে `docs/mobile-app/DESIGN.md` §৯ অনুযায়ী সাজাও: Soft Minimalist + Bento Grid + হালকা Liquid Glass। ভারী কালো ব্লক বা ফাঁকা পেজ চলবে না।
- নমুনা: Staff/CEO হোম আর `SoftBento.kt`-এর `BentoSummary`/`BentoStat`।
- উপরে টাকার সারাংশ Bento কার্ডে (মোট বিনিয়োগ, মুনাফা ইত্যাদি, যা `InvestorHome`-এ আছে, নতুন সংখ্যা বানাবে না)।
- নিচে সব area-র টাইল Bento grid-এ। আগের সব area থাকবে, সাথে তিনটা নতুন:
  - `InvestorArea.Feed` ("ফিড")
  - `InvestorArea.Kyc` ("KYC")
  - `InvestorArea.Agreements` ("চুক্তি")
- enum-এ `Feed, Kyc, Agreements` যোগ করো। `MainActivity.kt`-এ `Kyc` আর `Agreements` আপাতত `{}` (কিছু না) রাখো। মূল agent merge করার সময় এগুলো নিজের পেজে জুড়ে দেবে।
- KYC আর চুক্তির টাইলের string key: `home_tile_kyc`, `home_tile_agreements` (EN + BN), তুমিই বানাবে।

## Build আর test (commit-এর আগে সব পাস হতে হবে)
```powershell
cd D:\Projects\code\bd-investor-feed\ims-app
$env:JAVA_HOME='C:\Users\USER\tools\jdk-21.0.13.1+2'
.\gradlew.bat assembleDebug -q
.\gradlew.bat testDebugUnitTest -q
cd ..
C:\Users\USER\tools\php84\php.exe artisan test --filter="MobileApp|ImsAppStringsParity"
```
`ImsAppStringsParity` test দেখে EN আর BN-এ একই key আছে কি না।

## Docs
- `docs/mobile-app/CHANGELOG.md`: "Added"-এ এক–দুই লাইন।
- `docs/mobile-app/ARCHITECTURE.md`: I8 ✅ চিহ্ন।
- `UPDATE_NOTES.md` মূল agent লিখবে, তুমি ছোঁবে না।

## শেষে
১. সব commit তোমার branch-এ। শেষে লেখো: `Co-Authored-By: Claude <noreply@anthropic.com>`।
২. মালিককে বাংলায় এক–দুই লাইনে বলো:
   "Feed আর হোম শেষ। branch feature/ims-app-investor-feed, শেষ commit <hash>, সব test পাস। ফোনে দেখা বাকি, মূল agent দেখবে।"
৩. কোনো নিয়ম পরিষ্কার না হলে বানিয়ে নেবে না। মালিককে প্রশ্ন লিখে দাও, মালিক মূল agent-কে দেবে।
