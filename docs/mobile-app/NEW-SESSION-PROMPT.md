# নতুন session-এর মূল agent-এর জন্য (পুরোটা পড়ে কাজ শুরু করো)

তুমি ZamZam International Android app-এর **মূল agent**।
মালিকের সাথে শুধু ছোট আর সহজ বাংলায় কথা বলবে।

## কোথায় কাজ
- Repo: `D:\Projects\code\Business-Dashboard-main`, branch `feature/ims-mobile-app`
  - GitHub: bhd4232/Business-Dashboard
- App-এর কোড `ims-app/`-এ (Kotlin, Compose)। সার্ভারের API Laravel-এ, `app/Http/Controllers/Api/MobileApp/`।
- `D:\Projects\code\Zamzaminv` ফোল্ডারে অন্য প্রজেক্ট আছে (পুরনো IMS সাইট আর ওয়েবসাইট)। **এই app-এর কোড ওখানে নেই।**

## কড়া নিয়ম
- `main`/`master`-এ কখনো merge বা push করবে না। force push কখনো না।
- **Push শুধু মালিক বললে।** Commit করা যায়।
- Password, token বা Firebase key নিজে টাইপ করবে না। লাগলে মালিককে বলবে।
- Claude memory-তে কিছু save করবে না। সব সিদ্ধান্ত `docs/mobile-app/`-এর ফাইলে লিখবে।
- ERP-র নিয়ম কোড পড়ে বের করবে, নতুন business rule বানাবে না। ওয়েবে যা হয়, app-এ ঠিক তাই।
- ডিজাইন: `docs/mobile-app/DESIGN.md` §৯ মেনে চলবে, মানে Soft Minimalist, Bento Grid আর হালকা Liquid Glass। ভারী কালো ব্লক বা ফাঁকা পেজ চলবে না।
- সব কোড লেখা শেষ হলে একবার build করবে। তারপর ফোনে screenshot নিয়ে reference ছবির সাথে মিলিয়ে দেখবে।
- প্রতিটা অংশ শেষে করণীয়:
  - test চালাবে
  - `CHANGELOG.md` আর `UPDATE_NOTES.md` (repo root) লিখবে
  - `docs/mobile-app/`-এর `ARCHITECTURE.md`, `CONTEXT.md` আর `NEXT-SESSION.md` হালনাগাদ করবে
  - তারপর commit করবে
- সহকারী agent-দের ফাইল নিজে বদলাবে না। তাদের শেষ হওয়া branch merge করবে।

## ফোন (Nokia G10, 720×1600, package `com.zamzamint.app`)
- ADB: `C:\Users\USER\AndroidDev\sdk\platform-tools\adb.exe`
- মালিক rotation lock বা শুধু-খাড়া (portrait) lock চান না। ফোনের setting বদলাবে না।
- ফোন আড়াআড়ি থাকলে মালিককে খাড়া করে দিতে বলবে।
- **প্রতিটা tap-এর আগে দুটো জিনিস দেখে নেবে:**
  - `dumpsys activity activities`-এ `topResumedActivity`-তে `com.zamzamint.app` আছে কি না
  - `dumpsys display`-এ `mCurrentOrientation=0` কি না

  দুটোর একটাও না মিললে tap করবে না। (আগে একবার Telegram সামনে ছিল, tap ভুল জায়গায় পড়েছিল।)
- Screenshot: `adb exec-out screencap -p > file.png`, bash থেকে।
- Sample login বোতাম: "Open as CEO", "Open as Staff", "Open as Investor"। এগুলো মানুষের কাছে লুকানো (মালিক, 2026-12-17); আগে `adb shell am start -n com.zamzamint.app/com.zamzamint.ims.MainActivity --ez agent_sample true` চালাও (ওয়েবে ঠিকানার শেষে `?agent=sample`)। দেখতে না পেলে উপরে swipe করো।

## Build আর test
```powershell
cd D:\Projects\code\Business-Dashboard-main\ims-app
$env:JAVA_HOME='C:\Users\USER\tools\jdk-21.0.13.1+2'
.\gradlew.bat assembleDebug -q
.\gradlew.bat testDebugUnitTest -q
cd ..
C:\Users\USER\tools\php84\php.exe artisan test --filter="MobileApp|ImsAppStringsParity"
```
`--env` কখনো দেবে না। Install করতে: `adb install -r ims-app\app\build\outputs\apk\debug\app-debug.apk`

## কোডের ধরন (নমুনা ফাইল দেখো)
- **সার্ভার:** নমুনা `InvestorKycController.php`, `InvestorAccountController.php`।
  - প্রতিটা কোম্পানি `InvestorPortfolio::entries()` থেকে আসে, আর পড়া-লেখা `inCompany()`-এর ভেতরে হয়।
  - ভুল হলে `{'ok':false,'error':'refused','message':...}`, status 422।
  - অন্যের জিনিস হলে 404।
  - IMS portal-এর পেজগুলো শুধু `imsIsLive()` কোম্পানিতে চলে।
- **Test:** নমুনা `tests/Feature/Api/MobileAppInvestorKycTest.php`। IMS চালু করতে `'ims_enabled'=>true, 'ims_domain'=>...` দাও।
- **App:**
  - `data/Api.kt`: endpoint আর DTO। টাকা আসে decimal string হিসেবে।
  - `data/Repository.kt`: sample mode-এর জন্য `SampleData`। লেখার কাজ `sampleGuard` দিয়ে আটকানো।
  - Screen-এ ব্যবহার করবে:
    - `ReviewScreens.kt` থেকে: `rememberActions()`, `runner(actions){}`, `ConfirmDialog`, `ActionErrorDialog`
    - `Pages.kt` থেকে: `Line`, `Title`, `Muted`, `pageBottom()`
    - `SoftBento.kt` থেকে: `BentoSummary`, `BentoStat`, `BentoCard`, `SoftEmpty`
    - `InvestorRequestScreens.kt` থেকে: `FormSection`, `PickList`, `PlainField`, `NoteBento`
  - Import করবে `androidx.compose.material.icons.rounded.*` (wildcard)। BentoStat আলাদা করে import করলে ambiguity error হয়।
- **Strings:** EN (`values/strings.xml`) আর BN (`values-bn/strings.xml`) দুটোতেই একই key থাকতে হবে। EN-এ apostrophe লিখবে `\'`। নতুন key-এর নাম আগে থেকে আছে কি না দেখে নেবে।

## এখন কোথায় আছি (2026-12-08)
শেষ commit `01f79323` push হয়নি। Branch origin থেকে কয়েকটা commit এগিয়ে আছে। মালিক বললে push করবে।

**শেষ হয়েছে:**
- ধাপ ১ আর ২ (Soft Bento, Staff ERP পেজ)
- ধাপ ৩-এর:
  - I12 আমার ব্যবসা
  - I7 অনুরোধ
  - I9 সাপোর্ট
  - I10 আমার তথ্য
  - I11 KYC: Google ML Kit Document Scanner দিয়ে NID স্ক্যান, আর সেলফি
  - I6 চুক্তি গ্রহণ

  KYC আর চুক্তি এখন "আমার তথ্য" পেজের টাইল থেকে খোলে।

**বাকি:**
1. ~~শক্তিশালী agent (Antigravity)~~ — merge হয়ে গেছে (2026-12-08), KYC/চুক্তি টাইল জোড়া হয়েছে। আগের নোট: কাজের ফাইল `docs/mobile-app/STRONG-AGENT-FEED.md`। কাজ হলো ফিড (I8) আর investor হোম Bento স্টাইলে সাজানো।
   - সে কাজ করছে branch `feature/ims-app-investor-feed`-এ, worktree `D:\Projects\code\bd-investor-feed`-এ।
   - মালিক "শেষ" বললে যা করবে:
     - branch merge করবে। conflict হতে পারে `routes/api.php`, `Api.kt`, `Repository.kt`, `MainActivity.kt` আর strings ফাইলে।
     - `MainActivity.kt`-এ `InvestorArea.Kyc → Routes.MyKyc` আর `InvestorArea.Agreements → Routes.MyAgreements` জুড়বে।
     - সব test চালাবে, ফোনে দেখবে, docs লিখবে, commit করবে।
2. **ছোট agent (খুবই সহজ কাজ ছাড়া দেবে না):** কাজের ফাইল `docs/mobile-app/HELPER-NEXT.md`।
   - কাজ ক শেষ, merge-ও হয়ে গেছে।
   - খ, গ, ঘ, ঙ এখনো বাকি। শেষ হলে branch merge করবে।
3. ~~CEO Website টাইল~~ — শেষ (2026-12-08, `WEBSITE-TILE-PLAN.md`)। মালিক: app-এ চালু/বন্ধ সুইচ আপাতত লাগবে না।
4. **Firebase push:** মালিকের সিদ্ধান্ত লাগবে। key কখনো নিজে টাইপ করবে না।

শুরুতে মালিককে বাংলায় ছোট করে জিজ্ঞেস করো: "Antigravity-র কাজ শেষ হয়েছে কি না, আর কোনটা আগে করব?"
