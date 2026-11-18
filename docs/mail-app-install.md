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

## Owner: one-time Firebase App Distribution setup

Staff get the APK through Firebase App Distribution (free, in the same Firebase project as the ZamZam apps). The
workflow sends every build to the tester group `staff`; staff get an email invite and install from its link or from
Google's **App Tester** app. They need a Google account.

1. Firebase Console > **App Distribution** > choose the **ZamZam Mail** app > **Get started**.
2. **Testers & Groups** > **Add group**, name `staff`, add the staff Google emails. The group alias must be `staff`.
3. Google Cloud Console > **IAM and admin > Service accounts**, project ZamZam ERP: create `ci-app-distribution` with the
   role **Firebase App Distribution Admin**, then **Keys > Add key > Create new key > JSON**.
4. GitHub > **Settings > Secrets and variables > Actions**: new secret `FIREBASE_APP_DISTRIBUTION_SA`, value = the whole
   JSON file (not base64). Delete the downloaded JSON afterwards.

Until the secret exists the workflow skips this step. The ZamZam Mail App ID in `android-mail.yml`
(`FIREBASE_MAIL_APP_ID`) is the one in `google-services.json`; it is not a secret.

## Owner: handing out a release

1. Open the repository **Actions** tab, run **Android (ZamZam Mail)** (it also runs when `android/` changes on `main`).
2. With the setup above, the staff in the `staff` group get the invite by themselves when the run finishes. New staff:
   add their email in **Testers & Groups**.
3. If App Distribution is not set up, or for the owner's own copy: the `zamzam-mail-release-apk` artifact (a zip with
   `app-mail-release.apk`), or, when GitHub's artifact storage is full, the file on the runner machine:
   `~/zamzam-mail-apk/zamzam-mail-release-<run number>.apk` (the run's summary prints the path).
4. The version number is the run number, so every new run is installable over the previous one.

New APKs are needed only when the Android code changes. Web changes reach the app on their own, because the app shows
the live ERP page.

## Staff: install (Bangla)

1. ইমেইলে Firebase App Distribution থেকে আসা "ZamZam Mail" আমন্ত্রণ ফোনে খুলুন (যে Google ইমেইল গ্রুপে দেওয়া আছে সেই অ্যাকাউন্টে)। **Get started** চেপে আমন্ত্রণ নিন, তারপর **Download** বা **App Tester** অ্যাপ থেকে ইনস্টল করুন। এভাবে না হলে পাঠানো `app-mail-release.apk` ফাইলটা খুলুন।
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
