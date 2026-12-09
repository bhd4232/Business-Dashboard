# Push Notification-এর পরিকল্পনা (Firebase)

> উৎস: `APP-VISION.md` §৪ এবং ERP-র বর্তমান Firebase কোড। কোনো কোড বদলানো হয়নি, কোনো গোপন কী বা secret এখানে লেখা হয়নি।

---

## ১. ERP-তে এখন যা আছে (কোড যাচাই)

| অংশ | ফাইল | এখন কীভাবে কাজ করে |
|---|---|---|
| **FCM HTTP v1 প্রেরক** | `app/Services/FirebaseHttpV1Sender.php` | Service account JSON দিয়ে RS256 JWT বানিয়ে OAuth token ক্যাশ করে, `android` high-priority notification পাঠায়; ৩ বার retry করে; `UNREGISTERED` বা `SENDER_ID_MISMATCH` পেলে token-কে `stale` চিহ্নিত করে। |
| **Firebase সেটিংস** | `app/Support/FirebaseSettings.php` | গ্লোবাল `app_settings` টেবিলে encrypted অবস্থায় রাখে (`firebase.enabled`, ওয়েব কনফিগ, VAPID key, `firebase.service_account_json`)। |
| **অ্যাডমিন সেটিংস পেজ** | `app/Filament/Pages/PushNotificationSettings.php` | শুধু Super Admin ঢুকতে পারেন (`Settings → Push Notifications`)। সেভ করা secret কখনো ব্রাউজারে ফেরত পাঠানো হয় না। |
| **ওয়েব পুশ কর্মী** | `app/Http/Controllers/FirebaseServiceWorkerController.php` (`GET /firebase-messaging-sw.js`) | ব্রাউজারের জন্য সার্ভিস ওয়ার্কার জেনারেট করে। |
| **পুরোনো `android/` অ্যাপের token নিবন্ধন** | `app/Http/Controllers/Admin/PushDeviceController.php` (`POST/DELETE /admin/push-devices`), মডেল `app/Models/PushDevice.php` | সেশন-ভিত্তিক স্টাফ লগইন (`user_id`), `push_devices` টেবিলে encrypted `token`, `token_hash`, `device_id`, `platform`, `app` (`erp` বা `mail`) রাখে। |
| **বর্তমান নোটিফিকেশন প্রবাহ** | `app/Services/BusinessNotificationService.php` (স্টাফ বেল + APK পুশ), `app/Ims/Notifications/ImsNotifier.php` (ইনভেস্টর পোর্টাল `ImsPortalNotification` + SMS/Email via `SendImsMessageJob`) | **গুরুত্বপূর্ণ ফাঁক:** `push_devices` টেবিলটি এখন শুধু `user_id` (স্টাফ)-এর জন্য; `InvestorPortalAccount`-এর কোনো FCM token রাখার জায়গা এখনো নেই, এবং `ImsNotifier` এখনো FCM পুশ পাঠায় না। |

---

## ২. মালিক যে নোটিফিকেশনগুলো চান — ঘটনার মানচিত্র

| মালিকের চাওয়া | ERP-তে বর্তমান ঘটনা / সার্ভিস | কাকে যাবে |
|---|---|---|
| **কেউ টাকা দিলে** | নতুন ডিপোজিট / ইনভেস্টমেন্ট pending তৈরি হলে (`PendingMoney`), এবং নিশ্চিত হলে `ImsNotifier::send('investment_confirmed', ...)` | টাকা জমার অনুরোধ এলে → **মালিক / Manager** (`ims.investments.confirm`); নিশ্চিত হলে → **ইনভেস্টর** |
| **পেআউট বা লাভ দেওয়া হলে** | `ImsNotifier::send('profit_shared' / 'loss_shared' / 'payout_paid' / 'capital_returned', ...)` | **ইনভেস্টর** (এবং বড় ব্যাচ অনুমোদনের অপেক্ষায় থাকলে → **মালিক / Manager**) |
| **অনুমোদনের অপেক্ষা থাকলে** | নতুন KYC জমা (`KycService`), নতুন পোর্টাল আবেদন (`InvestorOnboardingService`), লাভের প্রস্তাব তৈরি (`ProposalService`), পেমেন্ট ব্যাচ draft তৈরি (`PayoutBatchService`) | **মালিক ও সংশ্লিষ্ট অনুমতিধারী কর্মচারী** (`ims.kyc.review`, `investments.manage`, `ims.proposals.approve`, `investments.payout_batch_approve`) |
| **ইনভেস্টরের অনুরোধ বা সাপোর্ট বার্তা এলে** | নতুন `InvestorRequest` (`InvestorRequestService`), ইনভেস্টরের নতুন সাপোর্ট মেসেজ (`SupportService`); আর অফিস উত্তর দিলে `ImsNotifier::send('support_reply', ...)` | অনুরোধ/মেসেজ এলে → **মালিক ও Manager** (`ims.support.reply` / `investments.view`); অফিস উত্তর দিলে → **ইনভেস্টর** |

*(এছাড়া অর্ডার/কুরিয়ার/ইমেইল-এর জন্য `BusinessNotificationService`-এ আগে থেকেই স্টাফ অ্যালার্ট আছে — সেগুলো কর্মচারী ও মালিকের ফোনে একইভাবে যুক্ত করা যাবে।)*

---

## ৩. VPS Agent-এর কাজের তালিকা

> VPS agent-এর কাছে Firebase-এর অ্যাক্সেস আছে। কোনো কী/পাসওয়ার্ড চ্যাটে বা গিটে রাখা যাবে না।

1. **Firebase প্রজেক্ট নিশ্চিত করা:** মালিক ঠিক করবেন পুরোনো ERP প্রজেক্টেই (`com.zamzamint.invest`) নতুন Android app যোগ হবে নাকি আলাদা প্রজেক্ট হবে (`APP-VISION.md` §৭)।
2. **Android App নিবন্ধন:** Firebase Console-এ package name **`com.zamzamint.invest`** যোগ করা (প্রয়োজনে debug ও release signing certificate-এর SHA-1/SHA-256 সহ)।
3. **`google-services.json` সরবরাহ:** ফাইলটি ডাউনলোড করে নিরাপদ পথে মালিক/বিল্ড মেশিনে দেওয়া (`ims-app/app/google-services.json` — git-এ নয়, এবং CI-এর জন্য base64 secret হিসেবে রাখা যেতে পারে)।
4. **Service Account যাচাই:** Firebase Cloud Messaging API (HTTP v1) চালু আছে কিনা দেখা এবং service account JSON-টি ERP অ্যাডমিনের **Settings → Push Notifications** (`PushNotificationSettings`)-এ সেভ ও **Enable** করা (একই প্রজেক্ট হলে আগে থেকেই সেভ থাকতে পারে — শুধু যাচাই দরকার)।
5. **টেস্ট পুশ যাচাই:** `FirebaseHttpV1Sender::isConfigured()` true কিনা এবং টেস্ট ডিভাইসে একটি পুশ পৌঁছাচ্ছে কিনা পরীক্ষা করা।

---

## ৪. App ও Mobile API-র কাজের তালিকা

### ৪.১ Server (ERP) দিকে
- **Token সংরক্ষণ:** `push_devices`-এ `app = 'ims'` যোগ করা অথবা নতুন `mobile_app_push_tokens` টেবিল (যেখানে `user_id` **অথবা** `investor_portal_account_id` দুটোই রাখা যাবে, encrypted token + `token_hash` + `device_id`)।
- **প্রস্তাবিত নতুন API (`/api/v1/app/*`, `AuthenticateMobileApp` middleware-এর ভেতরে):**
  - `POST /api/v1/app/push/token` — `{ token, device_id, platform: "android", app_version }` (throttle সহ; সাইন ইন ও token refresh-এ কল হবে)
  - `DELETE /api/v1/app/push/token` — `{ token / device_id }` (সাইন আউটে কল হবে; `MobileAppToken::revokeAllFor()`-এর সাথেও নিষ্ক্রিয় করা যাবে)
- **Dispatch:** `ImsNotifier::deliver()` এবং অফিসের অনুমোদন/সাপোর্ট ঘটনায় queued job দিয়ে `FirebaseHttpV1Sender::send()` কল করা; `stale` উত্তর এলে token নিষ্ক্রিয় করা।

### ৪.২ Android App (`ims-app/`) দিকে
- `google-services.json` বসানো, Google Services Gradle plugin ও `firebase-messaging` dependency যোগ করা (মালিকের অনুমতি নিয়ে)।
- Android 13+ (API 33+) এর জন্য `POST_NOTIFICATIONS` রানটাইম অনুমতি চাওয়া।
- `FirebaseMessagingService` যোগ করা (`onNewToken` → `POST api/v1/app/push/token`, এবং notification channel তৈরি)।
- **নোটিফিকেশন চাপলে কোন পেজ খুলবে (deep-link `data.route`):**
  - টাকা জমা অপেক্ষায় → `money` (O8)
  - KYC অপেক্ষায় → `kyc` বা `kyc/{company}/{id}` (O9)
  - লাভ প্রস্তাব → `proposals` (O10)
  - সেটেলমেন্ট / পেআউট ব্যাচ → `settlements` (O11) / `batches` (O13)
  - ইনভেস্টরের অনুরোধ / সাপোর্ট → `requests` (O14) / `support/{company}/{id}` (O16)
  - ইনভেস্টর দিকে লাভ/পেআউট/মূলধন ফেরত → `payouts` (I4) বা `statement` (I5)
  - ইনভেস্টর দিকে প্রজেক্ট আপডেট / সাপোর্ট উত্তর → `my_projects` (I2) / `notifications` (C8)
