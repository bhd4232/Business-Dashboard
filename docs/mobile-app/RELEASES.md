# ZamZam One APK releases (owner decisions 2026-12-15 / 2026-12-16)

The IMS Android app (ZamZam One, `com.zamzamint.app`) is handed out as an APK, not through the Play Store.
Installed apps update themselves from GitHub Releases. A release can be started from anywhere: this
PC, a cloud session, another computer or the GitHub phone app.

## The owner says "release দাও": what an agent does

1. Make sure the app change is on `main`. A release is built from `main` only; merging to `main`
   still needs the owner's own approval in the conversation, as always.
2. Start the release workflow:
   ```
   gh workflow run ims-app-release.yml --ref main -R bhd4232/Business-Dashboard
   ```
   Without `gh`: `git tag ims-release/<yyyymmdd-hhmm> origin/main && git push origin ims-release/<yyyymmdd-hhmm>`.
   Or: GitHub → Actions → "IMS app release (ZamZam One APK)" → Run workflow.
3. Wait for the run (about 10–15 minutes). Its summary shows the release link. Tell the owner the version number and link.
4. If it fails, read the run's log and report the error. Do not work around it with another key or another repository.

Saying "release দাও" is the owner's standing approval to **start** a release (decision 2026-12-16). It is not approval to push or merge to `main`.

Only a change in `ims-app/` needs a release. Server / ERP changes reach every app through the normal deploy.

## How it works

| Step | Where |
| --- | --- |
| Build from `main`, unit tests, signed `assembleRelease`, checks (release key SHA-256, versionCode, package) | `.github/workflows/ims-app-release.yml` (this repository) |
| Version = latest release in the releases repository + 1 (at least 2) | same |
| APK handed over as a tag `apk-<run>` (a one-file commit) with a write deploy key for that repository only | secret `IMS_RELEASES_DEPLOY_KEY` |
| Tag turned into the GitHub Release `<version>` with the APK; the transport tag is deleted | `bhd4232/zamzam-one-releases` → `.github/workflows/publish.yml` |
| App on the phone (release builds): on start and on every return to the app (at most every 30 minutes), `releases/latest` → newer than installed → the app's window "A new version is ready" (owner 2026-12-17) → *Update* → DownloadManager with the percent in the window → Android's install screen (first time: the window explains Android's "install apps" permission) | `ims-app/app/src/main/java/com/zamzamint/ims/Updater.kt`, `shared/.../data/AppUpdate.kt`, `shared/.../ui/components/AppUpdateDialog.kt` |

A **test run** (workflow "test" ticked, or a tag `ims-release-test/<anything>`, any branch) makes a pre-release `test-<run>`.
`releases/latest` never returns a pre-release, so phones never see it. Delete test pre-releases afterwards.

The local way still works on the owner's PC: `cd ims-app; .\release.ps1` (reads the git-ignored `ims-app/release.env`).

## The signing key

- One key for ever: `CN=ZamZam International`, alias `zamzam`, SHA-256
  `27:94:2A:4B:44:27:0D:24:98:B7:AA:67:54:53:CF:48:FE:4C:93:6C:B6:11:49:05:EF:7E:D6:1A:34:05:67:57`.
  Android installs an update only when it is signed with the same key as the installed app.
- Kept in: the owner's PC (`%USERPROFILE%\keys\zamzam-release.jks` + `ims-app/release.env`), a backup at
  `E:\Backups\zamzam-app-signing\`, and GitHub secrets `IMS_RELEASE_KEYSTORE_BASE64`, `IMS_RELEASE_KEYSTORE_PASSWORD`,
  `IMS_RELEASE_KEY_ALIAS`, `IMS_RELEASE_KEY_PASSWORD` (encrypted; nobody can read them back).
- **Never** make a new key, sign a release with another key, or put the key or its passwords in git, chat or logs.
  The workflow stops if the APK's certificate is not the one above.
- App links (`/.well-known/assetlinks.json`, `IMS_ANDROID_CERT_SHA256` in `config/ims.php`) need this fingerprint
  if invite links are ever opened in the app again (the in-app join link was removed on 2026-12-09).

## Things to know

- To look at the update window without a real release: `adb shell am start -n com.zamzamint.app/com.zamzamint.ims.MainActivity --ez agent_update true` (web: `?agent=update`). It shows "version 99" and walks through every step; nothing is downloaded.
- **Every release must keep the tag = the plain version number and the one file `app-release.apk`** (as `publish.yml` makes them).
  The app reads `api.github.com/repos/<repo>/releases/latest`; when GitHub's API does not answer (its free limit is 60 an hour per
  internet address, shared by every phone on one mobile or office network), the app from release 5 on reads the address
  `github.com/<repo>/releases/latest` redirects to (`…/releases/tag/<n>`) and downloads `…/releases/download/<n>/app-release.apk`.
  After a failed look it tries again 2 minutes later (not 30). Release 4 has only the API way and retries on the next start or after 30 minutes.
- Phones on release 3 have the old updater (silent download, then the install screen); from the release after the window was added, every update asks first.
- Debug builds never check for updates. A debug-signed app cannot be updated by a release APK: uninstall it first.
- `ims-app.yml` (CI) also builds an unsigned release APK on every app change, so a release-only failure shows at once
  (on 2026-12-16 `main` could not make a release at all: lint `InvalidFragmentVersionForActivityResult`, fixed with a
  direct `androidx.fragment:fragment-ktx` dependency).
- Release tags (`ims-release/**`, `ims-release-test/**`) start no other workflow (`tags-ignore` in `ims-app.yml`,
  `docker-image.yml`, `mysql-migrations.yml`; `deploy.yml` runs only for `main`).
- The release build has no `google-services.json`, so no push notifications yet (same as release 2).
