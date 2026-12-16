# The Android app updates itself from the ERP

Owner request 2026-11-16: inside the Android app there is a notification and a page where the newest version of the app is
installed, and pressing **Update** downloads the app and installs it. The APK files are kept by the ERP itself, not by GitHub
(GitHub's build-file storage was full, and a link that needs a GitHub login is no way to hand an app to staff).

## What the people see

- **A notice in the app** ("A new app version is available", with an Update button), at most once every six hours per phone, and a
  **push notification** to every phone that is behind, when a super admin publishes a version.
- **App update** page (profile menu → App update, or the notice, or a tap on the push): the newest version, what is new, and
  **Update**. It downloads the APK into the app, checks it, and opens Android's installer. The person confirms there (Android never
  installs an app silently). The first time Android asks to allow installing from this app; the page has a button that opens that
  setting. After the install Android restarts the app. Orders and data are on the server and are not touched.
- In a **phone browser** the same page offers the APK as a normal download: that is how the app is installed the first time, and
  how an older app (built before this feature) gets its one manual update.

## What a super admin does

1. **Settings → App releases → CI upload token → Make the token.** It is shown once. Put it into the GitHub secret
   `ERP_APK_UPLOAD_TOKEN` (repository Settings → Secrets and variables → Actions). A new token replaces the old one at once.
2. Every push to `main` builds the app (`build-android` in `.github/workflows/deploy.yml`). The step **Hand the APK to the ERP** posts it
   to `https://app.zamzamint.com/api/android-releases` (the `server.url` of `capacitor.config.json`). The ERP keeps it as a **draft**; the
   newest 5 drafts are kept, older ones are removed. Nothing reaches the phones yet.
3. **Settings → App releases → Publish** on the build that should go out. Edit "What is new" in plain words. Phones that are behind get
   the notification. Only a version newer than the published one can be published. **Retire** stops the app from offering a version.
   The same secret also hands the iPhone web app to the ERP (`release-ims-web` in `ims-app.yml`, served at `/zamzam-one/`, see `docs/mobile-app/WEB-IPHONE-PLAN.md` §5b).
4. Without CI (or without the secret) use **Upload APK** on the same page with the file, its version code and name.

A web-only change needs no new app: the app shows the live ERP pages. Publish a new APK only when the native part (`android/`) changed.

## How it works

| Part | Where |
| --- | --- |
| Builds and their state (`draft` / `published` / `retired`) | `android_releases` table, `App\Models\AndroidRelease`; files in `storage/app/private/android-releases/` |
| Storing, publishing, retiring, "what is the latest" | `App\Services\AndroidReleaseService` |
| CI upload, Bearer token (only its SHA-256 is stored, in `app_settings`) | `POST /api/android-releases`, `Api\AndroidReleaseUploadController`, `App\Support\AndroidReleaseUploadToken` |
| Latest build for the app and the page (signed-in staff) | `GET /admin/android-app-info?installed=<versionCode>`, `Admin\AndroidAppController@latest` |
| The APK itself: a signed link valid 15 minutes | `GET /android-app/download/{release}` (`android-app.download`) |
| Push "new app version" on publish (phones with `app_version_code` below the new one) | `App\Services\AndroidReleasePushService`, `App\Jobs\SendAndroidReleasePushJob`, push kind `android-app-update` |
| Screens | `App\Filament\Pages\AndroidAppUpdate` (every signed-in person), `App\Filament\Resources\AndroidReleases\*` (super admin) |
| Web side in the app | `resources/js/android-app-update.js`, `resources/views/filament/partials/android-app-update.blade.php` |
| Native side | `android/app/src/main/java/com/zamzamint/erp/AppUpdateBridge.java` (`window.ZzAppUpdate`), `AppUpdatePolicy.java`, `AppUpdateReceiver.java`, `android/app/src/erp/AndroidManifest.xml` |

The app checks, in this order, before it hands anything to Android: the link is `https`, on the same host as the app's own server URL
and under `/android-app/download/`; the version is newer; the download has the size and SHA-256 the ERP announced; the file is this
app (`com.zamzamint.erp`) with the announced version code. Android itself then refuses an update that is not signed with the same key
as the installed app.

## Things that must hold

- **The same signing key for every build.** Android only updates an app with a build signed by the same key; see
  `docs/deployment.md` → "Android app signing key" (the secret `ERP_KEYSTORE_BASE64`). A build signed with another key is stored and
  published like any other, but Android refuses to install it ("App not installed as package conflicts with an existing package").
- **An APK of at most 12 MB.** The server accepts uploads up to 12 MB (`upload_max_filesize` in `docker/php.ini`, nginx `client_max_body_size`, the Livewire upload rule), for the CI upload and for **Upload APK** alike. A build today is about 5 MB. If the app ever grows past 12 MB those limits have to be raised together first.
- **A higher version code each time.** CI uses its run number (`ZZ_VERSION_CODE`); the version name is `1.0.<run number>`. Do not rename
  `deploy.yml`: the run number would start again at 1.
- **`storage/app` must survive a redeploy** (a persistent volume in Coolify). If the files are lost, the published build is no longer
  offered (the page says nothing is published) until the next push to `main` uploads a new one, which is then published again.
- **First install of this feature is manual.** The app that is on the phones today has no update bridge; it is installed once from the
  phone browser (the App update page offers the download), and from then on it updates from inside.
- Only the ZamZam ERP app has this. ZamZam Mail has its own signed release flow (`docs/mail-app-install.md`) and no update bridge.

## Checking it on a phone (not covered by tests)

The server, the pages, the web script and the policy rules are tested; the Android installer part (download → PackageInstaller →
Android's confirmation) can only be tried on a real phone:

1. Install an APK with this feature (browser download from the App update page). Sign in.
2. Make a newer build (CI run, or `ZZ_VERSION_CODE=999 ./gradlew assembleErpDebug` signed with the same key) and publish it.
3. In the app: the notice appears (or open profile menu → App update). Press **Update**: percent, "Checking the file…", then Android's
   window. Confirm. The app restarts on the new version (the page shows it as installed).
4. Try: no internet during the download (error text, can retry); deny "install unknown apps" (button opens the setting).
