# ZamZam International — Google Play Store Submission Guide

> Finalized 2026-12-09 (owner decision). Keep all store listing text honest and aligned with actual app behavior.

## 1. Final App Identity

| Field | Value |
|---|---|
| **App Name (English)** | `ZamZam International` |
| **App Name (Bangla)** | `জমজম ইন্টারন্যাশনাল` |
| **Application ID (Package Name)** | `com.zamzamint.app` *(locked once uploaded to Play Store)* |
| **Category** | `Business` |
| **Access Model** | Authorized personnel & registered business partners only (Single Login page, no in-app registration, no public sign-up, no demo mode in release builds) |
| **In-App Payments / Transfers** | None. Read-only updates, statements, reminders, and internal ERP workflow only. |

---

## 2. Store Listing Copy (Ready for Play Console)

### Short Description (English — 79 characters, max 80)
`Internal operations and partner portal for authorized ZamZam International users.`

### Short Description (Bangla)
`জমজম ইন্টারন্যাশনালের অনুমোদিত কর্মকর্তা ও পার্টনারদের অভ্যন্তরীণ পোর্টাল।`

### Full Description (English)
```text
ZamZam International is the official internal business management and partner portal app for authorized staff and registered business partners of ZamZam International.

Access Notice:
This app is strictly for authorized personnel and registered partners whose accounts are issued by the ZamZam International office. Public registration is not available inside the app.

Key Features:
• Executive & Staff Operations: View daily business overviews, orders, inventory, purchases, shipments, courier tracking, sales reports, and internal approval workflows based on assigned company permissions.
• Partner Updates & Statements: Registered partners can view project progress updates, statements, downloadable documents, notifications, and support messages in one place.
• Role-Based Security: One secure login automatically opens the workspace assigned to your account, with encrypted token storage and optional two-factor authentication for staff.
• Bilingual Support: Switch seamlessly between English and Bangla.

Important Financial Notice:
This application is an informational, reporting, and internal business management tool only. No online payments, money transfers, deposits, withdrawals, lending, or financial transactions are processed inside this app.

Need Access?
If you are an authorized staff member or registered partner of ZamZam International and need login credentials or account assistance, please contact the ZamZam International office directly.
```

---

## 3. Google Play Console — App Content & Compliance Checklist

### A. App Access (Mandatory for Login-Only Apps)
1. Go to **Policy and programs → App content → App access**.
2. Select **"All or some functionality in my app is restricted"**.
3. Click **Add instructions** and create a dedicated review test account with realistic sample data (never a completely empty account).
4. **Instructions for Google Reviewer:**
   ```text
   This is an internal business management and partner portal exclusively for authorized staff and registered business partners of ZamZam International. Public registration is disabled; accounts are created offline by the company office.

   No payments, money transfers, loans, or financial transactions take place inside the app.

   Use the provided test credentials on the single login screen to sign in and review the app functionality.
   ```

### B. Financial Features Declaration
1. Go to **Policy and programs → App content → Financial features**.
2. Clearly understand Google's review risk: because the app is 90% internal ERP and partner updates contain **zero** in-app money transfers, deposits, withdrawals, loans, or public financial services, position it honestly under **Business** (not Finance).
3. If selecting *"My app doesn't provide any financial features"* and a reviewer later flags the Partner/Investor statement screens as financial portfolio tracking, do **not** attempt to disguise features; either explain clearly that it is read-only internal reporting or convert the Personal account to an Organization account using ZamZam International's free D-U-N-S number (`Account details → About you → Change account type`).

### C. Data Safety Form (Accurate Disclosures)
Disclose honestly what the app collects and sends over HTTPS to `zamzaminv.app`:
- **Personal info:** Name, email address, phone number, optional username (used for account management & app functionality).
- **Photos & documents:** Optional profile picture and identity/verification documents uploaded by the user (used for account verification & internal records).
- **App info / device IDs:** Firebase Cloud Messaging (FCM) push token when notifications are enabled (used solely for business & update notifications).
- **Security practices:**
  - Data is encrypted in transit (HTTPS/TLS, `usesCleartextTraffic="false"`).
  - Auth token is encrypted at rest using Android Keystore (`TokenCipher`).
  - No data is shared with third-party advertisers or data brokers.
  - Provide a working **Account Deletion Request** URL (mandatory by Google Play for all apps with accounts).

### D. Privacy Policy & Account Deletion Page (Before First Upload)
Publish two public HTTPS pages on `zamzamint.com` or `zamzaminv.app` and enter both URLs in Play Console:
1. **Privacy Policy URL** — explaining what data ZamZam International collects (contact details, profile photo, verification documents, push token), how it is stored/protected, that it is never sold, and official support contact email.
2. **Account Deletion URL** — explaining how an authorized user or partner can request deletion/deactivation of their mobile app account and associated profile photo/push tokens (noting any statutory business/accounting records retained as required by law).

---

## 4. Technical Pre-Upload Checklist

- [ ] **Release Signing Key:** Generate `zamzam-ims-release.jks` and configure git-ignored `ims-app/keystore.properties` (see `docs/mobile-app/RELEASE-KEY-BN.md`).
- [ ] **Firebase (`google-services.json`):** Register Android package **`com.zamzamint.app`** (not the old `com.zamzamint.invest`) in the ERP Firebase project, and place git-ignored `google-services.json` in `ims-app/app/`.
- [ ] **Release Build Verification:** Build signed AAB for Play Store (`.\gradlew.bat bundleRelease`) and verify `BuildConfig.SAMPLE_MODE == false` (no sample/demo buttons appear on the login screen).
- [ ] **Personal Account Closed Testing (if new account):** Invite at least 12 real testers (office staff/team) to install and actively use the app for 14 continuous days before applying for Production access.
- [ ] **Optional Zero-Risk Backup:** Apply for ZamZam International's free D-U-N-S number via Dun & Bradstreet using company trade licence/registration so you can convert the account to Organization anytime if Google requests it.
