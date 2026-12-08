# IMS app — ছোট agent-দের জন্য সহজ কাজ (লেখা 2026-12-08)

> মূল agent ফেজ ২-এর পেজ (`Api.kt`, `Repository.kt`, `Pages.kt`, `MainActivity.kt`, `routes/api.php`, `lang/*.json`, `strings.xml`) নিয়ে কাজ করছে।
> নিচের প্রতিটা কাজ আলাদা file-এ, যাতে কারো কাজের সাথে কারো ধাক্কা না লাগে।
> মালিক প্রতিটা "Prompt" অংশ পুরোটা copy করে একটা ছোট agent-কে দেবেন।

## সবার জন্য একই নিয়ম (প্রতিটা prompt-এ এটা আছে)

- আগে `CLAUDE.md` আর `docs/mobile-app/CONTEXT.md` পড়ো।
- **নিজের আলাদা worktree আর branch-এ কাজ করো**, মূল folder-এর branch বদলাবে না (মূল agent সেখানে কাজ করছে):
  `git fetch origin` → `git worktree add ..\bd-<topic> -b feature/ims-app-<topic> origin/feature/ims-mobile-app`
- Push শুধু নিজের branch-এ (`feature/ims-app-<topic>`)। `main` বা `feature/ims-mobile-app`-এ push/merge না। কখনো force push না। মূল agent পরে সাধারণ merge করে নেবে।
- Claude memory-তে কিছু save করবে না। কিছু download করার আগে মালিকের অনুমতি। Password/token নিজে টাইপ করবে না।
- নিচে যে file-গুলোর কথা বলা আছে শুধু সেগুলো বদলাবে। বাড়তি file ছোঁয়া দরকার হলে আগে মালিককে জিজ্ঞেস করো।
- `CHANGELOG.md`-এ `## [Unreleased]`-এর নিচে এক লাইন, `UPDATE_NOTES.md`-এ ছোট নোট।
- সব code লিখে শেষ করে **একবার** build/test। মালিককে বাংলায় ছোট করে জানাও: কী হলো, কী যাচাই হলো, কী বাকি।
- এই PC-র tool: JDK `C:\Users\USER\tools\jdk-21.0.13.1+2` (`$env:JAVA_HOME`), Android SDK `%LOCALAPPDATA%\Android\Sdk`। Build: `cd ims-app; .\gradlew.bat …`।

---

## কাজ ১ — `Money` formatter-এর unit test

**Prompt:**

```
ZamZam ERP repo, folder C:\Users\USER\Documents\code\Business-Dashboard-main। আগে docs/mobile-app/AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = money-tests।

কাজ: ims-app/app/src/main/java/com/zamzamint/ims/data/Money.kt-এর জন্য JVM unit test লেখো
(ims-app/app/src/test/java/com/zamzamint/ims/data/MoneyTest.kt)।
- Money.kt বদলাবে না। test-এ শুধু এখনকার আচরণ লক করো: full() — "2500000" → "৳25,00,000", ছোট সংখ্যা (≤3 অঙ্ক), ঋণাত্মক, দশমিক গোল করা (HALF_UP), USD/CNY-তে হাজারে comma, অচেনা currency, ভুল লেখা (যেমন "abc" যেমন আছে তেমন ফেরত)। short() — Cr / L / K, 1000-এর নিচে full(), BDT ছাড়া অন্য currency-তে full()।
- JUnit dependency না থাকলে ims-app/app/build.gradle.kts-এ শুধু testImplementation("junit:junit:4.13.2") যোগ করো (অন্য কিছু না)।
- একবার চালাও: .\gradlew.bat testDebugUnitTest। কোনো test fail করলে Money.kt ঠিক করবে না — মালিককে জানাও।
```

## কাজ ২ — `ims-app`-এর জন্য GitHub Actions (debug APK)

**Prompt:**

```
ZamZam ERP repo, folder C:\Users\USER\Documents\code\Business-Dashboard-main। আগে docs/mobile-app/AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = ci।

কাজ: নতুন file .github/workflows/ims-app.yml — ims-app/** বদলালে (push ও pull_request) ims-app-এর debug APK বানাবে ও artifact হিসেবে রাখবে।
- আগে .github/workflows/deploy.yml-এর build-android job আর android-mail.yml পড়ো, একই ধাঁচ ব্যবহার করো। Runner: [self-hosted, linux, X64, zamzam] (runner-এ Android SDK আছে)।
- JDK 21, working-directory ims-app, ./gradlew assembleDebug। local.properties git-এ নেই: workflow-এ imsApiBaseUrl=https://zamzaminv.app/ দিয়ে বানাও (এটা গোপন নয়)।
- কোনো secret, signing key বা release build যোগ করবে না। অন্য workflow file বদলাবে না।
- push করার পর gh run list --repo bhd4232/Business-Dashboard --branch feature/ims-app-ci দিয়ে একবার ফল দেখে মালিককে জানাও।
```

## কাজ ৩ — App icon (lime/black adaptive icon)

**Prompt:**

```
ZamZam ERP repo, folder C:\Users\USER\Documents\code\Business-Dashboard-main। আগে docs/mobile-app/AGENT-TASKS.md-এর "সবার জন্য একই নিয়ম" পড়ো ও মানো। topic = icon।

কাজ: ZamZam Invest app-এর placeholder icon বদলে lime/black adaptive icon।
- আগে docs/mobile-app/DESIGN.md (রং) পড়ো আর docs/mobile-app/references/final-ceo-home-lime.webp দেখো। রং ui/theme/Theme.kt-এর lime ও charcoal-ই।
- শুধু এই file-গুলো: res/mipmap-anydpi-v26/ic_launcher.xml (+ ic_launcher_round.xml দরকার হলে), res/drawable/ic_launcher_foreground.xml ও ic_launcher_background.xml (vector), res/drawable/ic_launcher_monochrome.xml (Android 13 themed icon)। AndroidManifest-এ শুধু roundIcon লাইন লাগলে সেটুকু।
- নকশা সহজ: কালো background-এ lime বৃত্ত বা মুকুট + "Z" — একই ধাঁচ যা hub-এর মুকুটে আছে। অন্য কোম্পানির লোগো নকল করবে না, কিছু download করবে না।
- একবার .\gradlew.bat assembleDebug। ফোন connect থাকলে install করে launcher-এর screenshot মালিককে দেখাও।
```
