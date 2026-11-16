# ZamZam Mail: release and install

ZamZam Mail is the staff email Android app (`com.zamzamint.mail`, plan: `docs/mail-android-app-plan.md`).
This file covers the one-time release setup for the owner and the install steps for staff.

## Owner: one-time release setup

The signed release APK needs a release keystore. **Lose the keystore or its passwords and no update can ever be
installed over the old app: staff would have to uninstall and reinstall.** Keep two backups in different safe places
(for example a password manager and an offline drive). Never commit it.

1. Create the keystore on any computer with a JDK (`keytool` ships with it):

   ```bash
   keytool -genkeypair -v -keystore zamzam-mail.jks -alias zamzam-mail -keyalg RSA -keysize 2048 -validity 10000
   ```

   Pick strong passwords and write down the store password, the alias and the key password.

2. Turn the file into one line of text and copy it:

   ```bash
   base64 -w 0 zamzam-mail.jks
   ```

3. In the GitHub repository open **Settings > Secrets and variables > Actions** and add four secrets:

   | Secret | Value |
   | --- | --- |
   | `MAIL_KEYSTORE_BASE64` | the single line from step 2 |
   | `MAIL_KEYSTORE_PASSWORD` | the store password |
   | `MAIL_KEY_ALIAS` | `zamzam-mail` (the alias you used) |
   | `MAIL_KEY_PASSWORD` | the key password |

4. Delete the loose `zamzam-mail.jks` and the step 2 text from the computer once both backups exist.

Until all four secrets exist the workflow builds only a **debug** APK. A debug APK is signed with a different key, so
it cannot be updated by a release APK later. Install it on the owner's own phone for a trial only.

## Owner: handing out a release

1. Open the repository **Actions** tab, run **Android (ZamZam Mail)** (it also runs when `android/` changes on `main`).
2. Open the finished run and download the `zamzam-mail-release-apk` artifact (a zip with `app-mail-release.apk`).
   If the artifact is missing (GitHub's artifact storage can be full), take the APK from the runner machine instead:
   `~/zamzam-mail-apk/zamzam-mail-release-<run number>.apk` (the run's summary prints the path).
   The version number is the run number, so every new run is installable over the previous one.
3. Send the APK to staff (private chat or a private drive link). For the pilot (2-3 staff) this is the distribution
   path. A login-protected download page inside the ERP is a later option, once the pilot shows the app is worth it.

New APKs are needed only when the Android code changes. Web changes reach the app on their own, because the app shows
the live ERP page.

## Staff: install (Bangla)

1. ফোনে পাঠানো `app-mail-release.apk` ফাইলটা খুলুন।
2. ফোন "অজানা অ্যাপ ইনস্টল" নিয়ে সতর্ক করলে **সেটিংস** চাপুন, এই ফাইল খোলার অ্যাপ (ব্রাউজার বা ফাইল ম্যানেজার) চালু করুন, ফিরে এসে **ইনস্টল** চাপুন। Play Protect "অ্যাপ স্ক্যান করুন" বললে **স্ক্যান করুন** বা **তবুও ইনস্টল করুন** চাপুন। এটা Play Store-এর বাইরের অ্যাপ বলে আসে, ক্ষতিকর বলে নয়।
3. **ZamZam Mail** খুলুন, নিজের ইআরপি ইমেইল ও পাসওয়ার্ড দিয়ে লগইন করুন।
4. অ্যাপ প্রতিবার খোলার সময় ফোনের ফিঙ্গারপ্রিন্ট বা স্ক্রিন লক চাইবে। ফোনে স্ক্রিন লক (পিন, প্যাটার্ন বা পাসওয়ার্ড) দেওয়া না থাকলে আগে সেটিংস থেকে দিয়ে নিন।
5. নতুন মেইলের নোটিফিকেশন পেতে ফোনের সেটিংসে ZamZam Mail-এর নোটিফিকেশন ও ব্যাটারি "সীমাহীন/অপ্টিমাইজ নয়" রাখুন।
6. পুরনো ZamZam Mail থাকলে নতুন ফাইলটা তার উপরেই ইনস্টল হবে, আগে মুছতে হবে না।

## Notes

- The app lock asks on every start and after 60 seconds away (`AppLockPolicy.GRACE_MS`). A phone with no screen lock at
  all cannot be asked, so the app opens there. Whether to refuse such phones instead is an owner decision.
- Attachment downloads go to the phone's **Downloads** folder (Android 10+), or the app's own folder on older phones.
  Tap the finished-download notification to open the file.
