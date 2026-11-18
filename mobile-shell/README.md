# ERP Mobile App (Android, Capacitor)

The Android app is a thin native shell (Capacitor) that loads the live admin
panel at the URL configured in `capacitor.config.json` (`server.url`,
currently `https://app.zamzamint.com`). There is no separate mobile codebase
to maintain — any change deployed to the web admin panel shows up in the app
immediately, since it's just a WebView pointed at the production site. Login,
sessions, and permissions all work exactly as they do in a browser.

## Building an APK without Android Studio (recommended)

A GitHub Actions job (`build-android` in `.github/workflows/deploy.yml`)
builds a debug APK in the cloud — no local Android Studio/JDK needed:

1. Push to `main`, or open the repo's **Actions** tab and manually run the
   "CI" workflow (`workflow_dispatch`).
2. Once it finishes, open the workflow run and download the
   `business-dashboard-debug-apk` artifact (a zip containing
   `app-erp-debug.apk`).
3. Copy the APK to an Android phone and install it (the phone will need
   "install unknown apps" allowed for the file manager/browser used).

This is a debug build (fine for internal testing/sideloading). A Play Store
release needs a signed release build — see below.

## One-time setup (per developer machine, only needed for local builds)

1. Install [Android Studio](https://developer.android.com/studio) (includes
   the JDK and Android SDK it needs).
2. Open this repo's `android/` folder in Android Studio, or run:
   ```
   npm run mobile:open
   ```
3. Let Gradle sync finish (first time can take a few minutes).

## Building

- Debug APK (for sideloading/testing on a device):
  ```
  npm run mobile:build
  ```
  Output: `android/app/build/outputs/apk/erp/debug/app-erp-debug.apk`
- ZamZam Mail debug APK: `npm run mobile:build:mail`
  Output: `android/app/build/outputs/apk/mail/debug/app-mail-debug.apk`
- Or use Android Studio's Run button with a device/emulator connected.
- For a Play Store release build (signed AAB), use Android Studio's
  Build > Generate Signed Bundle/APK — a release keystore will need to be
  created and kept safe (losing it means the app can never be updated again
  under the same listing).

## Two apps from one project (flavors)

`android/app/build.gradle` has two product flavors that share all Java code:

| Flavor | App | Package | Opens |
| --- | --- | --- | --- |
| `erp` | ZamZam Dashboard | `com.zamzamint.erp` | `https://app.zamzamint.com` |
| `mail` | ZamZam Mail (staff email) | `com.zamzamint.mail` | `https://app.zamzamint.com/admin/crm/email` |

- `android/app/src/mail/` holds only what differs: the app name
  (`res/values/strings.xml`), the icon, and its own
  `assets/capacitor.config.json`. That file replaces the one `cap sync`
  generates for `main`, and adds `ZamZamMail/1.0` to the WebView User-Agent —
  the server reads that to switch the admin panel into mail app mode.
- `cap sync` does **not** update `android/app/src/mail/assets/capacitor.config.json`.
  When a shared setting changes in the root `capacitor.config.json` (plugins,
  status bar), make the same change there by hand.
- The `mail` flavor builds in its own workflow, "Android (ZamZam Mail)"
  (`.github/workflows/android-mail.yml`): only when `android/` changes on
  `main`, or when run by hand. It runs the Android unit tests, then builds the
  **signed release APK** (artifact `zamzam-mail-release-apk`) when the four
  `MAIL_KEYSTORE_*` / `MAIL_KEY_*` secrets exist, else the debug APK
  (`zamzam-mail-debug-apk`). Keystore, secrets and how staff install it:
  `docs/mail-app-install.md`. It runs on the self-hosted runner (the GitHub-hosted
  minutes are not available) and also keeps the APK in `~/zamzam-mail-apk/` on
  that machine, in case the artifact upload fails.
- `BuildConfig.MAIL_APP` (true only in `mail`) switches on two things in
  `MainActivity`: the app lock (`AppLock`: fingerprint/face the phone counts as
  strong, else the screen PIN; on every cold start and after 60 s away) and
  email attachment downloads (`AttachmentDownloader`: Android DownloadManager,
  with the login cookie, same-host https only). The `erp` app is unchanged.
- `versionCode` comes from `ZZ_VERSION_CODE` (CI sets it to the run number) and
  must rise with every APK handed to staff.
- Push in ZamZam Mail needs `com.zamzamint.mail` added as an Android app in
  the Firebase project, and the `google-services.json` secret replaced with
  the file that lists both packages. Until then the workflow builds the mail
  app without push.
- Phones older than Android 8 show the Dashboard icon for ZamZam Mail (the
  mail icon is an adaptive icon only).

## Changing the target URL

Edit `capacitor.config.json` at the project root (`server.url`), then run
`npm run mobile:sync` before rebuilding.

## Known issue on this dev machine

`npm run mobile:sync` / `npx cap sync android` can fail with `EPERM` errors
while copying files into `android/`. This happens on machines where an
antivirus (Windows Defender real-time protection) is actively scanning the
project folder and briefly locks newly written files. It does not affect the
app's behavior — `capacitor.config.json` (which controls what URL the app
loads) is already correctly generated inside `android/app/src/main/assets/`.
If it blocks a future sync, either retry the command, or add this project
folder to the antivirus exclusion list.
