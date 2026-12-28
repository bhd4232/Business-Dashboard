# ZamZam One on iPhone — the same app as an installable web app

> Owner decision 2026-12-15 (CONTEXT.md §6). Status: **in progress**.

## বাংলা সারসংক্ষেপ

আইফোন ব্যবহারকারীরা Safari থেকে "Add to Home Screen" করে ZamZam One অ্যাপ হিসেবে চালাবেন। কোনো নতুন অ্যাপ লেখা হচ্ছে না: Android অ্যাপের **একই Kotlin + Compose কোড** Compose Multiplatform দিয়ে ওয়েবে (WebAssembly) চলবে। ডিজাইন, আইকন, মাপ সব হুবহু একই (পিক্সেল পারফেক্ট), কারণ দুই জায়গাতেই একই কোড একই Skia ইঞ্জিনে আঁকে। একবার কোড বদলালে Android আর আইফোন দুইটাই বদলায়। পুরনো ওয়েব প্যানেলগুলো (`/admin`, `/office` …) এই কাজে ধরা হচ্ছে না।

## 1. Owner requirements (2026-12-15)

1. The **actual Android app** goes to the web for iPhone users, installable from Safari / Chrome ("Add to Home Screen"). Not the old web panels.
2. **No rewrite.** The same Kotlin + Compose code.
3. **Pixel perfect**: icons, sizes, spacing and proportions exactly as on Android.
4. **An update to the app updates the web too.**
5. **Smoothness on iPhone matters most.** The users have the latest iPhones and iOS.
6. **Light, subtle animations** are welcome (both platforms, so the two stay identical).

## 2. Approach

Kotlin Multiplatform + Compose Multiplatform. Compose on the web draws with Skia (the engine Android uses) into a canvas through WebAssembly (Kotlin/Wasm), so the same composables give the same pixels.

```
ims-app/
  shared/            Kotlin Multiplatform library: every screen, the API, the data, the theme
    src/commonMain/  all app code (was app/src/main/java), runs on Android and web
      composeResources/  strings (English + Bangla), illustrations, fonts
    src/androidMain/ Android-only pieces (files, camera, scanner, PDF, Keystore, DataStore)
    src/wasmJsMain/  web-only pieces (browser files, localStorage, fetch) + the web entry point
  app/               the Android app: MainActivity, push service, manifest, launcher icon
```

- Package names do not change. The Play Store identity (`com.zamzamint.app`) does not change.
- Strings: the Android `strings.xml` files move into Compose resources unchanged. The generated class is named `R`, so screens keep writing `stringResource(R.string.x)`; only the import line changes.
- API: Retrofit is Android-only, so the `ImsApi` interface becomes a small class over **Ktor** (OkHttp engine on Android, browser fetch on the web). Same paths, same JSON models, same headers.
- Platform pieces (`expect` / `actual`): settings storage, token protection, file pick / save / share / open, phone and link actions, date formatting, number formatting, the language switch, the document scanner, the statement PDF, the rich e-mail editor.

## 3. Phases

| Phase | What | Done when |
|---|---|---|
| **1 — structure + first web build** | `shared` module, code moved, platform layer, Ktor API, web entry. Login and CEO home run in a browser at iPhone size. Android still builds and behaves the same. | Android `assembleDebug` + unit tests pass; web build opens the login and the sample CEO home; owner checks smoothness on an iPhone (**gate**). |
| **2 — every screen on the web** | All screens compile and work on the web: uploads, downloads, dates, money, language toggle, Bangla font. | Every route opens on the web with sample data and with the live server. |
| **3 — iPhone polish** | Web app manifest, home-screen icon, splash, safe areas (notch / home bar), service worker (fast second start, offline page, update on next open), web push (iOS 16.4+ from the home-screen app), "Add to Home Screen" guide, subtle animations. | Installs on iPhone, opens full screen, push arrives, Android vs web screenshots match. |
| **4 — deploy** | The web build is made on every deploy of `main` and served from the ERP's own domain (same origin as the API, no CORS). CI builds the web target so no one can break it unnoticed. | `main` deploy updates the iPhone app on its next open. |

## 4. What differs on iPhone (known, accepted)

- **Document scanner**: Google's on-device auto-crop scanner is Android-only; the web takes a photo with the camera (or picks one) instead.
- **Token protection**: Android keeps the token in the Keystore; the browser keeps it in its own storage for this site.
- **Statement PDF**: made on the phone on Android; on the web the same statement is opened through the browser's print-to-PDF.
- **Rich e-mail editor**: Android uses its native text editor with bold / bullets; the web uses Compose's own text box with the same buttons (bold, italic, underline, link, bullets shown as you type) and sends the same HTML.
- **Push**: only after the app is added to the Home Screen (Apple's rule), iOS 16.4+.
- **First start**: the first open downloads the app (a few MB); later opens come from the cache.

## 5. Rules for everyone working on the app after this change

- New app code goes in `shared/src/commonMain`. Never import `android.*` there; if a feature needs the phone, add an `expect` in `platform/` with an Android and a web `actual`.
- New strings go in `shared/src/commonMain/composeResources/values/strings.xml` and `values-bn/strings.xml`.
- `./gradlew :app:assembleDebug :shared:testAndroidHostTest :shared:webAppDevelopment` must all pass before a push.
- Compose Multiplatform stays on the line that matches the Android app's Compose (1.10 ↔ BOM 2026.01). A newer line needs compileSdk 37 and AGP 9.1; move them together, on purpose, never as a side effect.
- Texts are read through `com.zamzamint.ims.platform.stringResource` / `Strings.get` (loaded by `AppRoot`), never `androidx.compose.ui.res`.

## 5a. Trying the web app

```bash
cd ims-app
./gradlew :shared:webAppDevelopment      # → shared/build/webApp/development
```

Serve that folder with any static web server (`.wasm` must be sent as `application/wasm`, `.mjs` as `text/javascript`) and open it at phone size. Open it as `…/?agent=sample` to show the hidden "Open as CEO / Staff / Investor / Manager" sample buttons (owner 2026-12-17: hidden from people, agents switch them on), so no server is needed to look around. `webAppProduction` makes the optimized folder to deploy.

How it is built: the Kotlin compiler's own `.mjs` + `.wasm`, Compose's drawing engine (`skiko.mjs` / `skiko.wasm`) and `wasmJsMain/resources` are copied into one folder (no webpack, no npm install). The one outside package the code imports, `@js-joda/core` (used by kotlinx-datetime), is kept in `resources/vendor/` and mapped by the import map in `index.html`. Bangla on the web uses the same Noto Sans Bengali that Android phones use (`resources/fonts/`, SIL Open Font License), loaded as the fallback font before the app draws.

## 5b. Serving the app from the ERP (Phase 4, owner 2026-12-16)

- **Address:** `https://app.zamzamint.com/zamzam-one/` (the `server.url` of `capacitor.config.json`). Open it in Safari → Share → Add to Home Screen. `IMS_WEB_APP_HOSTS` (comma separated) limits which hosts serve it; empty = every host of the server. Moving to another domain later = point that domain at this server (and add it there).
- **Every push to `main` that changes `ims-app/`:** after the app's own tests, the `release-ims-web` job of `.github/workflows/ims-app.yml` builds `:shared:webAppProduction -PimsSampleMode=false` (no sample buttons, no API address: the app talks to the site it is served from), zips it and posts it to `POST /api/ims-web-releases` with the same secret as the APK, `ERP_APK_UPLOAD_TOKEN`. The ERP unpacks it (only plain paths and known file types; `index.html`, `sw.js`, `version.txt` required), adds a gzip copy of each large text file (about 26 MB → 7 MB for the phone) and **makes it live at once**. Phones get it the next time the app is opened (service worker).
- **Serving:** `routes/ims-web.php`, `App\Http\Controllers\ImsWebAppController`, outside the `web` middleware group (no session or cookie), with `SecurityHeaders`. Every file is `Cache-Control: no-cache` with an ETag (304 while unchanged); gzip when the browser accepts it; `.wasm` as `application/wasm`.
- **Going back:** Settings → **iPhone app releases** (super admin): the live build and the 5 kept before it; **Make live** switches back. The next push to `main` makes its own build live again.
- **Code:** `ims_web_releases` table, `App\Models\ImsWebRelease`, `App\Services\ImsWebReleaseService`, `Api\ImsWebReleaseUploadController`, `app/Filament/Resources/ImsWebReleases/`. Files in `storage/app/private/ims-web-releases/` (must survive a redeploy, like the APKs). Tests: `tests/Feature/ImsWebAppReleaseTest.php`.
- **Limit:** the zip must stay under the server's 12 MB upload limit (8 MB today).

## 6. Progress log

- 2026-12-15 — Plan written; Phase 1 started on `claude/epic-ride-jtp6jm`.
- 2026-12-15 — **Phase 1 and most of Phase 2 built.** `ims-app/shared` (Kotlin Multiplatform: Android + Kotlin/Wasm) holds every screen; `app/` only starts it. Platform layer written (files, camera, gallery, document scanner, save-as, share to WhatsApp / e-mail, dates and date picker, exact money numbers, settings storage, language, fonts, back button, logos, statement PDF, rich e-mail editor), API moved from Retrofit to Ktor. Every screen compiles for both. Android: `assembleDebug` builds and the 58 unit tests pass (moved to `androidHostTest`). Web: opens in a browser at iPhone size: sign-in, CEO home, More, Investor home, Bangla, touch scrolling, all checked by screenshot. Compose Multiplatform kept at 1.10 (the same Compose as the Android app's BOM), so the Android screens draw as before. Not yet done: the owner's check on a real iPhone (Phase 1 gate), live-server check of every route, Phase 3 (safe areas, service worker, web push, share-after-download tap, back swipe, animations) and Phase 4 (deploy + CI).
- 2026-12-15 (b) — Owner: address for now = the ERP's own domain under a path (chosen **`/zamzam-one/`**, since `/android-app/download/…` is the old APK download); may move to another domain later (the app uses relative addresses only). Done from Phase 3: service worker (fast second start, update on next open), "Add to Home Screen" card on iPhone Safari, "file ready — Share / Open" pill when Safari wants a fresh tap. Still open in Phase 3: safe areas (notch / home bar) when opened from the Home Screen, browser back, push, animations. Phase 4: serving `/zamzam-one/` from the ERP — proposed like the APK flow (CI builds `webAppProduction`, hands it to the ERP, a super admin publishes), not built yet.
- 2026-12-15 (c) — Safe areas done (pages below the status bar / notch, bars above the home bar, same rule as Android's `Scaffold`). **Browser back** done, Android rule: back closes an open drawer / viewer first, then goes back one page, and from the first page leaves the app (Compose's address-based binding was tried and dropped — it sent signed-in users to the sign-in route). Still open in Phase 3: web push, light animations, the owner's real-iPhone check. **Phase 4 proposal (owner to decide):** like the APK releases — CI builds `:shared:webAppProduction` on `main`, uploads the zip to the ERP with the existing CI upload token (`AndroidReleaseUploadController` / `AndroidReleaseUploadToken` model), the ERP stores it and serves `/zamzam-one/*` with `application/wasm`, `Cache-Control: no-cache` + ETag (the service worker handles speed), optionally pre-compressed. Building it inside the Coolify Docker build was ruled out: the optimised wasm build takes about 15 minutes and 3 GB RAM. Needs a PHP 8.4 test run, which this session cannot do.
- 2026-12-16 — Owner: "Phase 4 শুরু করো". **Phase 4 built** (§5b): CI builds the optimised web app on every `main` push and hands it to the ERP; the ERP serves it at `/zamzam-one/`, live at once, with a switch back on Settings → iPhone app releases. PHP files checked with PHP 8.4 (`php -l`); `php artisan test` (incl. the new `ImsWebAppReleaseTest`) could not run in this session (PHP packages cannot be downloaded here) and runs in CI before `main` deploys. Still open: web push, light animations, the owner's real-iPhone check.
- 2026-12-18 — Owner: the boss's iPhone showed only a white screen (PC and Android fine). The live build was checked and starts; the app needs WasmGC (Safari from iOS 18.2) and Lockdown Mode turns WebAssembly off. `index.html` now shows the reason on the start screen (Lockdown / old iOS / no internet / start error / still opening) with "Try again", instead of white for ever. Still to learn from the boss's phone which reason it is.
- 2026-12-28 — Owner: "a blank white screen" again. Not reproduced in Chromium: a fresh visit, an update from the previous release (old service worker → new), a real sign-in and reopen against a local server, Bangla, and a phone-sized screen all start. Found the reason a white screen could have no message at all: Compose puts a shadow root on `<body>`, so once it runs nothing else in `<body>` is drawn, and the start screen with its message stayed invisible. Also, after the first page `index.html` ignored every error. Fixes: the start screen moves next to `<body>` when it shows a problem; a failure of the app's own code after the first page (a WebAssembly trap or an uncaught Kotlin exception) shows "The app stopped" with "Try again", which clears the saved copy (including `compose_web_resources_cache`) and keeps the sign-in; `main.kt` waits at most 6 s for the Bangla fallback font before the first page. Still to learn the device and the message it now shows.
- 2026-12-27 — Owner: "the app still takes a lot of load at times". Measured on the live site: a full download is about 8 MB (gzip) — `zamzamone.wasm` 3.9 MB, `skiko.wasm` 3.3 MB, fonts and pictures the rest — and the service worker downloaded **every** file again for each new version (the ETag is per release), although only `zamzamone.wasm` changes on most pushes. Now the build writes a fingerprint per file into `sw.js` (`HASHES`), each version's cache keeps them, and a new version copies every unchanged file from the copy already on the phone and downloads only what changed (checked in Chromium: one changed file → one download, 48 entries in the new cache). `skikod8.mjs` (skiko for the d8 shell) is no longer saved on phones. The server also allowed no camera on any page (`Permissions-Policy: camera=()`), which stopped the web app's QR scan; `/zamzam-one/` now sends `camera=(self)`.
