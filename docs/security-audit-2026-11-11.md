# সিকিউরিটি অডিট — ২০২৬-১১-১১

এই ফাইল ধরে একটা একটা করে সমাধান করা হবে। প্রতিটি সমস্যার একটা আইডি (`SEC-01` …) আছে; ঠিক করা হলে তার **অবস্থা** লাইনে `খোলা` বদলে `ঠিক করা হয়েছে (কমিট …)` লিখুন।

- **অডিটের ধরন:** কোড পড়ে করা অডিট, সাথে `composer audit` ও `npm audit`। লাইভ সার্ভারে কোনো আক্রমণ চালানো হয়নি।
- **কোড বদল:** এই অডিটে কোনো কোড বদলানো হয়নি।
- **"প্রমাণ" কলামের অর্থ:**
  - **টেস্টে প্রমাণিত** — একটা অস্থায়ী টেস্ট চালিয়ে দেখা হয়েছে (টেস্টটি পরে মুছে ফেলা হয়েছে)।
  - **কোড পড়ে নিশ্চিত** — কোডের পথ শুরু থেকে শেষ পর্যন্ত পড়া হয়েছে, কিন্তু চালিয়ে দেখা হয়নি।
  - **যাচাই দরকার** — কোডে সমস্যা দেখা যাচ্ছে, তবে সেটা সত্যিই কাজে লাগানো যায় কি না নির্ভর করে লাইভ সেটিং বা বাইরের সার্ভিসের আচরণের উপর।

## ১. সারসংক্ষেপ

| আইডি | গুরুত্ব | সমস্যা | প্রমাণ |
|---|---|---|---|
| SEC-01 | Critical | ছবি আপলোড দিয়ে সার্ভারে PHP কোড চালানো যায় | আপলোড অংশ টেস্টে প্রমাণিত; nginx অংশ কোড পড়ে নিশ্চিত |
| SEC-02 | High | একবার টাকা দিয়ে একাধিক অনলাইন পেমেন্ট "paid" করা যায় | কোড পড়ে নিশ্চিত; গেটওয়ের আচরণ যাচাই দরকার |
| SEC-03 | High | n8n workflow ফাইলে একটা আসল Meta access token কমিট করা আছে | কোড পড়ে নিশ্চিত |
| SEC-04 | Medium | কয়েকটি অ্যাডমিন রিসোর্সে কোনো অনুমতি-পরীক্ষা নেই (ভাউচার, মিডিয়া, লিড, কোটেশন …) | কোড পড়ে নিশ্চিত |
| SEC-05 | Medium | SVG আপলোড দিয়ে stored XSS | কোড পড়ে নিশ্চিত |
| SEC-06 | Medium | পুরোনো প্যাকেজে জানা দুর্বলতা | `composer audit` / `npm audit` |
| SEC-07 | Medium | সার্ভার বাইরের URL থেকে ফাইল আনে, ভেতরের ঠিকানা আটকায় না (SSRF) | কোড পড়ে নিশ্চিত |
| SEC-08 | Medium | Blade অর্ডার ট্র্যাকিংয়ে অনুমানের সীমা নেই | কোড পড়ে নিশ্চিত |
| SEC-09 | Medium | নিষ্ক্রিয় করা Super Admin-এর চালু সেশন কিছু রুটে কাজ করে | কোড পড়ে নিশ্চিত |
| SEC-10 | Medium | "Users: Manage" অনুমতি দিয়ে বেশি ক্ষমতার অ্যাকাউন্ট দখল করা যায় | কোড পড়ে নিশ্চিত |
| SEC-11 | Medium | ফোন নম্বর দিয়ে অন্যের কাস্টমার রেকর্ড নেওয়া বা বদলানো যায় | কোড পড়ে নিশ্চিত; সেটিং-নির্ভর |
| SEC-12 | Medium | CSV এক্সপোর্টে ফর্মুলা ইনজেকশন | কোড পড়ে নিশ্চিত |
| SEC-13 – SEC-28 | Low | ১৬টি ছোট সমস্যা (অংশ ৫) | প্রতিটিতে লেখা আছে |
| BUG-01, BUG-02 | বাগ | নিরাপত্তা নয়, তবে অডিটে ধরা পড়া দুটি কার্যগত বাগ (অংশ ৬) | কোড পড়ে নিশ্চিত |

**প্রস্তাবিত ক্রম:** SEC-03 (শুধু টোকেন বাতিল — কোড লাগে না, আজই) → SEC-01 → SEC-02 → SEC-06 → SEC-04 → বাকি Medium → Low।

---

## ২. Critical

### SEC-01 — ছবি আপলোড দিয়ে সার্ভারে PHP কোড চালানো যায় (RCE)

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-11, কমিট `fix(security): SEC-01`)। ধাপ ১, ২, ৩ ও ৫ সম্পন্ন। ধাপ ৪ (লাইভ সার্ভারে `find`) মালিক 2026-11-13-তে চালিয়েছেন: কিছু পাওয়া যায়নি। অ্যাডমিনের SVG স্যানিটাইজ করা SEC-05-এ থাকল।
- **কোথায়:**
  - `app/Services/ImageOptimizerService.php:62-66` ও `:135-140` (`randomFilename()`)
  - `docker/nginx.conf` ও `nginx.template.conf` — `location ~ \.php$` ব্লক
  - ব্যবহার হয়: `app/Filament/Reseller/Pages/MyStore.php:295-310` (রিসেলারের লোগো) এবং `app/Filament/Concerns/OptimizesUploadedImages.php:37` (অ্যাডমিনের সব ছবি-আপলোড)
- **সমস্যা:** SVG, GIF বা animated WebP আপলোড হলে ফাইলটা অপরিবর্তিত সেভ হয়। ফাইলের এক্সটেনশন নেওয়া হয় ব্যবহারকারীর দেওয়া নাম থেকে (`getClientOriginalExtension()`)। তাই `logo.php` নামের একটা GIF বা SVG পাবলিক ফোল্ডারে `<uuid>.php` হিসেবে সেভ হয়। nginx `public/`-এর নিচের যেকোনো `.php` ফাইল চালায়, আর `public/storage` হলো `storage/app/public`-এর symlink।
- **কে করতে পারে:** রিসেলার পোর্টালের যেকোনো অনুমোদিত রিসেলার (বাইরের লোক); এবং ছবি আপলোড করতে পারে এমন যেকোনো স্টাফ।
- **শর্ত:** পাবলিক ফাইল লোকাল ডিস্কে থাকলে সরাসরি কোড চলে। R2 public চালু থাকলে কোড চলবে না, তবে ক্ষতিকর ফাইল তবুও সেভ হবে।
- **প্রভাব:** সার্ভারের পুরো নিয়ন্ত্রণ — `.env`, ডাটাবেস, সব কোম্পানির ডেটা।
- **প্রমাণ:** অস্থায়ী টেস্টে `logo.php` নামের GIF ও SVG দুটোই `companies/1/public/reseller-logos/<uuid>.php` নামে সেভ হয়েছে। nginx-এর অংশ কনফিগ পড়ে নিশ্চিত করা; লাইভ সার্ভারে চালিয়ে দেখা হয়নি।
- **সমাধান:**
  1. `randomFilename()`-এ এক্সটেনশন নিন সার্ভারে শনাক্ত করা MIME থেকে, একটা নির্দিষ্ট তালিকা দিয়ে: `image/gif → gif`, `image/webp → webp`, `image/svg+xml → svg`। তালিকার বাইরের সব প্রত্যাখ্যান করুন।
  2. nginx-এ শুধু `location = /index.php` PHP চালাবে। `location ~ \.php$`-এ অন্য সবকিছুর জন্য `return 404`। আলাদা করে `location ^~ /storage/ { location ~* \.(php|phtml|phar|html?)$ { deny all; } }` দিন।
  3. রিসেলারের লোগোতে SVG বন্ধ করুন (`acceptedFileTypes` — শুধু JPEG, PNG, WebP)। অ্যাডমিনে SVG রাখতে চাইলে সেভের আগে স্যানিটাইজ করুন (SEC-05)।
  4. **ফিক্সের আগে** লাইভ সার্ভারে একবার খুঁজে দেখুন: `find storage/app/public -iregex '.*\.\(php\|phtml\|phar\|html?\)$'`। কিছু পাওয়া গেলে সার্ভার আগেই আক্রান্ত হয়ে থাকতে পারে — তখন `APP_KEY`, ডাটাবেস পাসওয়ার্ড ও সব API কী বদলাতে হবে।
  5. স্থায়ী টেস্ট: `.php` নামের GIF/SVG/WebP কখনো `.php` হিসেবে সেভ হয় না।

---

## ৩. High

### SEC-02 — একবার টাকা দিয়ে একাধিক অনলাইন পেমেন্ট "paid" করা যায়

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, কমিট `fix(security): SEC-02`)। ধাপ ১, ২ (কোডে পরীক্ষা ও 2026-11-14-এ unique index) ও ৪ সম্পন্ন। index মাইগ্রেশন ডুপ্লিকেট পেলে index বাদ দিয়ে লগে সতর্কবার্তা লেখে, ডিপ্লয় ব্যর্থ করে না। ইচ্ছা করে করা হয়নি: ধাপ ৩ (গেটওয়ে metadata ফেরত দেয় কি না জানা নেই)।
- **কোথায়:** `app/Http/Controllers/ZiniPayWebhookController.php:16`, `app/Http/Controllers/PayStationWebhookController.php:23`, `app/Services/StorefrontPaymentService.php:30-50`
- **সমস্যা:** ওয়েবহুকে লগইন বা স্বাক্ষর লাগে না, আর URL-এর `{payment}` একটা ক্রমিক সংখ্যা। রিকোয়েস্টে পাঠানো `invoice_id` পেমেন্টের নিজের সংরক্ষিত invoice-এর চেয়ে অগ্রাধিকার পায়। যাচাইয়ে দেখা হয় শুধু গেটওয়েতে সেই invoice COMPLETED কি না এবং পরিমাণ মেলে কি না। invoice-টা এই পেমেন্টেরই কি না, বা আগে ব্যবহার হয়েছে কি না, দেখা হয় না।
- **আক্রমণ:** কেউ ৫০০ টাকার একটা অ্যাডভান্স সত্যি পরিশোধ করল। তারপর একই পরিমাণের অন্য pending পেমেন্টগুলোর জন্য `POST /webhooks/zinipay/{id}`-তে সেই পুরোনো invoice পাঠাল। প্রতিটা COMPLETED হয়ে অর্ডার তৈরি হবে।
- **প্রভাব:** টাকা না দিয়ে অর্ডার; রিসেলারের অগ্রিম পেমেন্টেও একই পথ (`PURPOSE_RESELLER_ADVANCE`)।
- **প্রমাণ:** কোড পড়ে নিশ্চিত। গেটওয়ে যাচাইয়ের উত্তরে আর কী ফেরত দেয় (metadata) তা লাইভ কী ছাড়া দেখা যায়নি।
- **সমাধান:**
  1. পেমেন্টে invoice সংরক্ষিত থাকলে শুধু সেটাই ব্যবহার করুন; রিকোয়েস্টের মান ভিন্ন হলে প্রত্যাখ্যান।
  2. একই invoice বা transaction id অন্য কোনো পেমেন্টে আগে ব্যবহার হয়ে থাকলে প্রত্যাখ্যান। `storefront_payments`-এ `(company_id, gateway, invoice_id)` unique index (MySQL 8.4-এ নাম ৬৪ অক্ষরের মধ্যে)।
  3. পেমেন্ট তৈরির সময় গেটওয়েতে পাঠানো metadata-র পেমেন্ট আইডি যাচাইয়ের উত্তরে মিলিয়ে নিন (গেটওয়ে ফেরত দিলে)।
  4. টেস্ট: পেমেন্ট A-র invoice দিয়ে পেমেন্ট B-র ওয়েবহুক ডাকলে B pending থাকে।

### SEC-03 — n8n workflow ফাইলে আসল Meta access token কমিট করা আছে

- **অবস্থা:** আংশিক (2026-11-12) — ফাইল থেকে মানটা সরিয়ে `$env.META_MESSENGER_COMMENT_ACCESS_TOKEN` বসানো হয়েছে (ধাপ ২)। টোকেন বাতিল করা (ধাপ ১) মালিকের কাজ এবং এখনো বাকি; পুরোনো মান git history-তে আছে। CI secret scan (ধাপ ৩) করা হয়নি
- **কোথায়:** `n8n Workflows/messenger n8n workflows/Advanced  Messenger 2.0.json:2073` — `EAA…` দিয়ে শুরু ২২০ অক্ষরের একটা Facebook Page access token। (মানটা ইচ্ছা করে এখানে লেখা হয়নি।)
- **সমস্যা:** ওই ফোল্ডারের `README.md` বলছে এক্সপোর্টগুলোতে কোনো লাইভ টোকেন নেই, কিন্তু একটা নোড বাদ পড়ে গেছে। রিপোতে যার পড়ার অনুমতি আছে, সে ওই পেজের নামে মেসেজ ও কমেন্টের উত্তর পাঠাতে পারে।
- **প্রমাণ:** কোড পড়ে নিশ্চিত। টোকেনটা এখনো সচল কি না পরীক্ষা করা হয়নি।
- **সমাধান:**
  1. **আজই** Meta Business-এ টোকেনটা বাতিল করে নতুন তৈরি করুন। বাতিল করলে git history-তে থাকা পুরোনো মান অকেজো হয়ে যায়, তাই history মুছতে force-push লাগবে না।
  2. ফাইলে মানটা সরিয়ে অন্য নোডের মতো `$env.META_MESSENGER_COMMENT_ACCESS_TOKEN` বসান।
  3. CI-তে একটা secret scan যোগ করুন (যেমন gitleaks), যাতে আবার না ঢোকে।

---

## ৪. Medium

### SEC-04 — কয়েকটি অ্যাডমিন রিসোর্সে কোনো অনুমতি-পরীক্ষা নেই

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, মালিকের সিদ্ধান্ত)। Lead/Quotation: দেখতে `crm.view`, যোগ বা বদলাতে `crm.manage`; FAQ ও Quick Reply: `crm.manage`; Shipment ও Container: Purchasing অনুমতি; Media Hub: `settings.manage`; Exchange Rate তালিকা: `investments.view` বা `manage`; ভাউচার তালিকা: অন্তত একটি ভাউচার অনুমতি। গার্ড টেস্ট: `ResourceAccessGuardTest`
- **কোথায়:** `app/Providers/AppServiceProvider.php:295-340` (`Gate::before`) ও `app/Models/User.php:392-447` (`MODEL_MODULES`)
- **সমস্যা:** যে মডেল `MODEL_MODULES`-এ নেই এবং যার রিসোর্সে `canViewAny()` / `canAccess()` লেখা নেই, তার জন্য Gate `null` ফেরত দেয়, আর Filament তখন অনুমতি দিয়ে দেয়। ফলে অ্যাডমিন প্যানেলে ঢুকতে পারে এমন যেকোনো স্টাফ (যেমন শুধু ইনভেন্টরির লোক) URL লিখে এগুলো খুলতে পারে:

  | রিসোর্স | কী খোলা |
  |---|---|
  | `VoucherResource` | তালিকা নিজের ভাউচারে সীমিত, কিন্তু `/admin/.../vouchers/{id}` দিয়ে **যেকোনো** ভাউচার দেখা যায়। `voucher.view` অনুমতি আছে অথচ এই পেজে পরীক্ষা হয় না (সংযুক্তি ডাউনলোডে হয়)। |
  | `MediaResource` | দেখা, তৈরি, সম্পাদনা, মুছে ফেলা — সব |
  | `LeadResource`, `QuotationResource` | দেখা, তৈরি, সম্পাদনা (শুধু মুছে ফেলা `crm.delete` দিয়ে আটকানো) |
  | `CompanyFaqResource`, `QuickReplyResource` | সব |
  | `ShipmentResource`, `ContainerResource` | সব (মেনুতে লুকানো, কিন্তু রুট আছে) |
  | `ExchangeRateResource` | তালিকা দেখা (তৈরি/সম্পাদনা/মুছা ঠিকমতো আটকানো) |

- **প্রমাণ:** কোড পড়ে নিশ্চিত — সাতটি রিসোর্সে কোনো `can*()` মেথডই নেই।
- **সমাধান:**
  1. প্রতিটি মডেলকে `MODEL_MODULES`-এ একটা মডিউল দিন (যেমন Lead/Quotation/FAQ/QuickReply → `crm`), অথবা রিসোর্সে `canViewAny()`/`canView()` লিখুন। ভাউচারে: `canViewAny()` = `voucher.view`, `canView($record)` = নিজের ভাউচার অথবা `voucher.view_all`।
  2. Lead ও Quotation-এ মালিকের সিদ্ধান্ত দরকার: "যে CRM দেখে সে-ই খুলতে পারে" — তাহলে অন্তত `crm.view` পরীক্ষা করুন।
  3. একটা গার্ড টেস্ট লিখুন: প্রতিটি Filament রিসোর্সের মডেল হয় `MODEL_MODULES`-এ আছে, নয়তো রিসোর্সে `canViewAny()` বা `canAccess()` আছে — না থাকলে টেস্ট ফেল। এতে ভবিষ্যতে নতুন রিসোর্স খোলা থেকে যাবে না।

### SEC-05 — SVG আপলোড দিয়ে stored XSS

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, কমিট `fix(security): SEC-05`)। nginx `/storage/`-এর SVG-তে স্ক্রিপ্ট-বন্ধ করা CSP দেয়; `preview_mimes` থেকে `svg` সরানো। করা হয়নি: আপলোডের সময় SVG স্যানিটাইজ (নতুন প্যাকেজ লাগে) ও SVG নিষিদ্ধ করা (মালিকের সিদ্ধান্ত)।
- **কোথায়:** SEC-01-এর একই আপলোড পথ; `config/livewire.php` (`preview_mimes`-এ `svg`)
- **সমস্যা:** SVG-এর ভেতরে `<script>` রাখা যায়। ফাইলটা `/storage/...` থেকে ERP-র নিজের ডোমেইনে খোলে, তাই লিংকে ক্লিক করা স্টাফের সেশনে স্ক্রিপ্ট চলে। Livewire-এর অস্থায়ী preview URL-ও SVG দেখায়।
- **প্রমাণ:** কোড পড়ে নিশ্চিত।
- **সমাধান:** সেভের আগে SVG স্যানিটাইজ করুন (যেমন `enshrined/svg-sanitize`) অথবা SVG পুরোপুরি বন্ধ করুন; nginx-এ `/storage/`-এর জন্য `Content-Security-Policy: sandbox` ও `X-Content-Type-Options: nosniff`; `preview_mimes` থেকে `svg` সরান।

### SEC-06 — পুরোনো প্যাকেজে জানা দুর্বলতা

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, কমিট `fix(security): SEC-06`)। `composer audit`-এ এখন ০টি; npm-এ critical ও high নেই। বাকি: npm-এর ২টি moderate (শুধু build-এর টুলে; ঠিক করতে গেলে `@tailwindcss/typography` নামাতে হয়)। সাপ্তাহিক পরীক্ষা: `.github/workflows/dependency-audit.yml`।
- **কোথায়:** `composer.lock`, `package-lock.json`
- **সমস্যা:**
  - `composer audit`: ৮টি প্যাকেজে ১৫টির বেশি advisory — `livewire/livewire` 4.3.4 (`#[Authorize]` bypass), `symfony/http-foundation` (৫টি, trusted-proxy ও host নিয়ে), `symfony/http-kernel`, `symfony/routing`, `symfony/html-sanitizer` (৩টি — ইনবাউন্ড ইমেইল পরিষ্কারে ব্যবহৃত), `symfony/mime` (ইমেইল হেডার ইনজেকশন), `symfony/yaml` (২টি, high), `symfony/filesystem`।
  - `npm audit`: `@capacitor/android` critical, `re2js` high। `whatsapp-bridge`-এ কিছু নেই।
- **সমাধান:** `composer update` (ওই প্যাকেজগুলো) ও `npm audit fix`, তারপর পুরো `php artisan test` ও `npm run build`। CI-তে `composer audit` ও `npm audit --audit-level=high` যোগ করুন।

### SEC-07 — সার্ভার বাইরের URL থেকে ফাইল আনে, ভেতরের ঠিকানা আটকায় না (SSRF)

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, কমিট `fix(security): SEC-07`)। নতুন `App\Support\SafeHttp` চারটি জায়গাতেই ব্যবহৃত। করা হয়নি: আকারের সীমা ও MIME যাচাই; DNS rebinding ঠেকানো।
- **কোথায়:** `app/Services/WooCommerceImportService.php:386`, `app/Services/StorefrontNotificationService.php:299` (SMS গেটওয়ে URL), `app/Services/ImageGeneration/Providers/OpenAiImageProvider.php:141`, `app/Services/VideoGeneration/Providers/CustomVideoProvider.php:134`
- **সমস্যা:** ডেটা বা সেটিং থেকে আসা URL-এ সরাসরি GET করা হয়। private, loopback, link-local (`169.254.169.254` — ক্লাউড metadata) ঠিকানা আটকানো হয় না, redirect অনুসরণ করা হয়। WooCommerce ইমপোর্টে উত্তরটা পাবলিক স্টোরেজে সেভ হয়।
- **প্রমাণ:** কোড পড়ে নিশ্চিত। এগুলো ব্যবহার করতে অ্যাডমিন সেটিং বা সংযুক্ত WooCommerce সাইটের নিয়ন্ত্রণ লাগে।
- **সমাধান:** একটা সাধারণ হেল্পার (`App\Support\SafeHttp` জাতীয়): শুধু http/https, DNS resolve করে private/loopback/link-local IP ব্লক, redirect বন্ধ, আকারের সীমা, ছবির ক্ষেত্রে MIME যাচাই। `app/Jobs/ImportSupplierMediaJob.php`-এ allow-list ও `withoutRedirecting()` আগে থেকেই আছে — সেটাই নমুনা।

### SEC-08 — Blade অর্ডার ট্র্যাকিংয়ে অনুমানের সীমা নেই

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, কমিট `fix(security): SEC-08`)। প্রতি অর্ডার নম্বরে ৮ ভুল ফোনের পর ১৫ মিনিট বন্ধ (API-র একই গণনা); রুটে মিনিটে ৩০ বার।
- **কোথায়:** `routes/web.php:354-358`, `app/Http/Controllers/Storefront/OrderTrackController.php`
- **সমস্যা:** `GET /track/{orderNo}?phone=`-এ প্রতি অর্ডার নম্বরে ভুল চেষ্টার কোনো গণনা নেই, আর অর্ডার নম্বর ক্রমিক। কারও ফোন নম্বর জানলে অর্ডার নম্বর ঘুরিয়ে তার অর্ডার, ঠিকানা ও পণ্য বের করা যায়। API সংস্করণে (`Api/V1/StorefrontOrderTrackingController`) এই সীমা আছে।
- **সমাধান:** API-র একই limiter (প্রতি অর্ডার নম্বরে ৮ ভুল) Blade কন্ট্রোলারেও বসান, রুটে `throttle` দিন।

### SEC-09 — নিষ্ক্রিয় করা Super Admin-এর চালু সেশন কিছু রুটে কাজ করে

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, কমিট `fix(security): SEC-09`)। `isSuperAdmin()` এখন `is_active` দেখে; নতুন middleware `SignOutInactiveStaff` নিষ্ক্রিয় স্টাফকে লগআউট করে। করা হয়নি: নিষ্ক্রিয় করার মুহূর্তে সেশন মুছে ফেলা।
- **কোথায়:** `app/Models/User.php:449` (`isSuperAdmin()` `is_active` দেখে না); `routes/web.php`-এর সাধারণ `auth` রুট
- **সমস্যা:** Filament প্যানেল প্রতি রিকোয়েস্টে `canAccessPanel()` দেখে, তাই প্যানেল বন্ধ হয়। কিন্তু প্যানেলের বাইরের রুটগুলো (ব্যাকআপ ডাউনলোড `canManageBackups()`, অর্ডার PDF, পোর্টালে স্টাফ হিসেবে ঢোকা ইত্যাদি) `isSuperAdmin() || …` দিয়ে পরীক্ষা করে। নিষ্ক্রিয় করার পরও পুরোনো সেশন থাকলে এগুলো খোলে।
- **সমাধান:** `isSuperAdmin()`-এ `is_active !== false` যোগ করুন; `auth` গ্রুপে একটা middleware দিন যা নিষ্ক্রিয় ইউজারকে লগআউট করে; ইউজার নিষ্ক্রিয় করার সময় তার সেশন মুছে দিন।

### SEC-10 — "Users: Manage" অনুমতি দিয়ে বেশি ক্ষমতার অ্যাকাউন্ট দখল করা যায়

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, মালিকের সিদ্ধান্ত)। ইমেইল ও পাসওয়ার্ড বদলাতে পারে Super Admin, ইউজার নিজে, অথবা যার রোলে লক্ষ্য ইউজারের সব অনুমতি আছে (`User::canChangeCredentialsOf()`)। ফর্মে `AdminPassword::rule()`; পাসওয়ার্ড বদল audit log-এ `password_changed`
- **কোথায়:** `app/Models/User.php:616` (`canModifyUser()`), `app/Filament/Resources/Users/Schemas/UserForm.php:104-110`
- **সমস্যা:** রোল বদলানো শুধু Super Admin পারে — এটা ঠিক আছে। কিন্তু `users.manage` থাকা কেউ Super Admin ছাড়া অন্য যেকোনো ইউজারের ইমেইল ও পাসওয়ার্ড বদলাতে পারে, তারপর তার হয়ে লগইন করতে পারে। ফলে সে নিজের চেয়ে বেশি অনুমতির রোল (যেমন accountant বা manager) পেয়ে যায়। এছাড়া এই ফর্মে পাসওয়ার্ড নিয়ম `Password::defaults()` — যা কোথাও কনফিগার করা নেই, তাই ন্যূনতম ৮ অক্ষর; অথচ `AdminPassword` নীতিমালা ১২।
- **সমাধান:** অন্যের পাসওয়ার্ড/ইমেইল বদলানো Super Admin-এ সীমিত করুন, অথবা শর্ত দিন: লক্ষ্য ইউজারের অনুমতি নিজের অনুমতির উপসেট হতে হবে। ফর্মে `AdminPassword::rule()` ব্যবহার করুন। পাসওয়ার্ড বদল audit log-এ রাখুন।

### SEC-11 — ফোন নম্বর দিয়ে অন্যের কাস্টমার রেকর্ড নেওয়া বা বদলানো যায়

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, মালিকের সিদ্ধান্ত), একটি সংশোধনসহ। আসল ফাঁক ছিল অফার-পেজের চেকআউটে: পরিচিত নম্বরের পুরোনো রেকর্ডে অ্যাকাউন্ট তৈরি হয়ে পাসওয়ার্ড দেখাত; এখন অ্যাকাউন্ট হয় শুধু একদম নতুন নম্বরে। সাধারণ রেজিস্ট্রেশনে SMS ছাড়া পুরোনো রেকর্ড নেওয়া আগে থেকেই আটকানো ছিল। **সংশোধন:** নিচের ২ নম্বর দাবি ভুল ছিল — `reseller_status`-এর ডিফল্ট `none`, তাই `buyer()` বিদ্যমান কাস্টমারের রেকর্ড বদলায় না; সেখানে কোড বদলানো হয়নি
- **কোথায়:** `app/Services/CustomerAccountService.php:84-105` (রেজিস্ট্রেশন), `app/Services/ResellerOrderPlacementService.php:956-980` (`buyer()`)
- **সমস্যা:**
  1. স্টোরফ্রন্ট রেজিস্ট্রেশন একই ফোনের বিদ্যমান কাস্টমার রেকর্ড গ্রহণ করে। SMS যাচাই বন্ধ থাকলে (`registrationVerification()` যখন SMS চায় না) যে কেউ অন্যের ফোন নম্বর দিয়ে অ্যাকাউন্ট খুলে তার পুরোনো অর্ডার ও ঠিকানা দেখতে পারে।
  2. রিসেলার অর্ডার দেওয়ার সময় যে ফোন নম্বর লেখে, সেই নম্বরের বিদ্যমান কাস্টমারের নাম ও ঠিকানা রিসেলারের লেখা মান দিয়ে বদলে যায়, এবং `is_active` true হয়ে যায়।
- **প্রমাণ:** কোড পড়ে নিশ্চিত। প্রথমটি কোম্পানির SMS সেটিংয়ের উপর নির্ভর করে।
- **সমাধান:** (১) বিদ্যমান রেকর্ড গ্রহণের সময় সবসময় ফোন যাচাই বাধ্যতামূলক; যাচাই সম্ভব না হলে নতুন খালি অ্যাকাউন্ট, পুরোনো অর্ডার যুক্ত নয়। (২) `buyer()`-এ বিদ্যমান কাস্টমারের নাম/ঠিকানা/`is_active` না বদলে ঠিকানা শুধু অর্ডারে রাখুন। দুটোই মালিকের সিদ্ধান্ত।

### SEC-12 — CSV এক্সপোর্টে ফর্মুলা ইনজেকশন

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, কমিট `fix(security): SEC-12`)। নতুন `App\Support\CsvSafe` পাঁচটি এক্সপোর্টেই ব্যবহৃত।
- **কোথায়:** `app/Services/CustomerCsvService.php`, `SupplierCsvService.php`, `ProductCsvService.php`, `ReportExportService.php:77-89`, `app/Filament/Pages/ConversationActivity.php:121-124`
- **সমস্যা:** কাস্টমারের নাম বা ঠিকানা বাইরের লোক লেখে (চেকআউট, চ্যাট)। কেউ নামে `=HYPERLINK(...)` বা `=cmd|...` লিখলে স্টাফ এক্সপোর্ট করা CSV Excel-এ খোলার সময় সেটা ফর্মুলা হিসেবে চলে। `app/Services/Investment/PayoutBatchService.php:439`-এ এই সুরক্ষা আছে, বাকিগুলোতে নেই।
- **সমাধান:** একটা সাধারণ হেল্পার: যে সেল `=`, `+`, `-`, `@`, ট্যাব বা CR দিয়ে শুরু, তার আগে `'` বসান। সব `fputcsv` সারিতে প্রয়োগ করুন। XLSX এক্সপোর্টে সমস্যা নেই (স্ট্রিং হিসেবে লেখা হয়)।

---

## ৫. Low

| আইডি | সমস্যা | কোথায় | সমাধান |
|---|---|---|---|
| SEC-13 | অ্যাডমিন প্যানেলে 2FA নেই। `/install` প্রথম Super Admin তৈরি না হওয়া পর্যন্ত খোলা, পাসওয়ার্ড ন্যূনতম ৮ | `AdminPanelProvider`, `InstallController.php:43` | Filament-এর MFA চালু (অন্তত Super Admin-এ); `/install`-এ `AdminPassword::rule()` ও একটা install token |
| SEC-14 | `/storefront/{slug}/account/*` প্রিভিউ রুট স্টাফ লগইন ছাড়াই খোলা | `Storefront/AccountController.php:112`, `AccountAuthController.php:574`, `AccountProfileController.php:136` (`preparePreview()` শুধু `is_published` দেখে) | `AccountOrdersController::previewStorefront()`-এর মতো স্টাফ ও কোম্পানি-অ্যাক্সেস পরীক্ষা |
| SEC-15 | সাপোর্ট চ্যাটের সীমা ভিজিটর টোকেন ধরে; টোকেন বদলালেই পার, AI খরচ বাড়ানো যায় | `SupportChatController.php:62` | প্রতি IP ও প্রতি কোম্পানিতে দৈনিক সীমা |
| SEC-16 | `/health/version` লগইন ছাড়াই commit, deployment id ও রোলের তালিকা দেখায় | `routes/web.php` | শুধু `status: ok`; বিস্তারিত টোকেন বা লগইনের পেছনে |
| SEC-17 | রিসেলার ফটো ডাউনলোড অনুমোদিত রিসেলার কি না দেখে না | `Reseller/ResellerProductPhotosController.php:31` | `isApprovedReseller()` ও পণ্যটি রিসেলারের ক্যাটালগে আছে কি না পরীক্ষা |
| SEC-18 | `CompanyScope`: context সেট না থাকলে সব কোম্পানির ডেটা দেখায় | `app/Scopes/CompanyScope.php` | এখন সব জায়গায় সেট হচ্ছে; দীর্ঘমেয়াদে উল্টো ডিফল্ট (সেট না থাকলে কিছুই না) এবং "all" শুধু স্পষ্ট করে চাইলে |
| SEC-19 | কুরিয়ার ওয়েবহুক: `webhook_signature_required=false` করলে যাচাই বন্ধ; Steadfast-এ `X-Signature` না এলে শুধু bearer টোকেনে পাস | `Services/Couriers/SteadfastCourierAdapter.php:87-101` | স্বাক্ষর বাধ্যতামূলক; বন্ধ করার সুইচ সরান বা সতর্কবার্তা দিন |
| SEC-20 | CSP-তে `script-src` নেই; HSTS-এ `includeSubDomains` নেই | `Http/Middleware/SecurityHeaders.php` | ধাপে ধাপে `Content-Security-Policy-Report-Only` দিয়ে শুরু |
| SEC-21 | Android অ্যাপ: `allowBackup="true"` (ব্যাকআপ থেকে সেশন কুকি বের করা যায়), FileProvider-এ `external-path path="."` (পুরো external storage), `minifyEnabled false` | `android/app/src/main/AndroidManifest.xml`, `res/xml/file_paths.xml`, `build.gradle` | `allowBackup="false"`; FileProvider শুধু একটা নির্দিষ্ট cache সাবফোল্ডার; release-এ minify |
| SEC-22 | ব্রাউজার এক্সটেনশনে `http://localhost/*` ও `http://127.0.0.1/*` host permission; টোকেন `storage.local`-এ | `browser-extension/manifest.json` | production বিল্ডে localhost সরান |
| SEC-23 | `.env.example`-এ `APP_DEBUG=true`, `SESSION_ENCRYPT=false`, `TRUSTED_PROXIES=*`; `.env.testing` (APP_KEY সহ) রিপোতে | `.env.example`, `.env.testing`, `bootstrap/app.php` | production-এ `.env.production.example` অনুসরণ; `TRUSTED_PROXIES` শুধু Coolify proxy-র IP; টেস্টের কী কখনো production-এ নয় |
| SEC-24 | Supplier-import pairing কোড ৬ অঙ্ক; সীমা প্রতি IP ১০/মিনিট, অনেক IP থেকে অনুমান সম্ভব | `Api/V1/SupplierImportPairController.php`, `Models/SupplierImportToken.php` | ৮+ অক্ষর, অথবা কোড প্রতি মোট ৫ ভুলের পর বাতিল |
| SEC-25 | WhatsApp bridge: `PUT /sessions/:id` যেকোনো `webhook_url` নেয় (API কী ফাঁস হলে SSRF); `/health` লগইন ছাড়া সেশন সংখ্যা দেখায় | `whatsapp-bridge/src/server.js` | `webhook_url` শুধু ERP-র ডোমেইন; `/health`-এ শুধু `ok` |
| SEC-26 | সার্ভার-টু-সার্ভার অর্ডার API ক্লায়েন্টের পাঠানো `unit_price` গ্রহণ করে | `Api/V1/OrderController.php:36` | API কী-র মালিক বিশ্বস্ত, তবে দাম সার্ভারে হিসাব করা নিরাপদ; অন্তত খরচের নিচে হলে প্রত্যাখ্যান |
| SEC-27 | মোবাইল ক্র্যাশ রিপোর্ট endpoint পাবলিক (২০/মিনিট প্রতি IP); ডাটাবেস ভরানো যায় | `MobileCrashReportController.php` | আকারের সীমা, পুরোনো সারি নিয়মিত মুছা, সম্ভব হলে অ্যাপ-টোকেন |
| SEC-28 | WooCommerce ওয়েবহুক স্বাক্ষর না মিললে হিসাব করা HMAC লগে লেখে; উত্তরে বিস্তারিত ইঙ্গিত | `WooCommerceWebhookController.php` | লগ থেকে `computed_signature` সরান; উত্তরে শুধু 401 |


### Low আইটেমগুলোর অবস্থা (2026-11-12)

| আইডি | অবস্থা | মন্তব্য |
|---|---|---|
| SEC-13 | ঠিক করা হয়েছে (2026-11-14: 2FA বাধ্যতামূলক করার সুইচ) | ঐচ্ছিক authenticator অ্যাপ আগে থেকেই; এখন `STAFF_TWO_FACTOR_REQUIRED=true` দিলে সব স্টাফ পরের লগইনে সেট-আপ পাতায় যান (প্রমাণিত)। ডিফল্ট বন্ধ; চালানোর সিদ্ধান্ত মালিকের |
| SEC-14 | ঠিক করা হয়েছে | `App\Support\StorefrontPreviewAccess` |
| SEC-15 | ঠিক করা হয়েছে (2026-11-14) | Next.js API এখন ওয়েবসাইটের পাঠানো `client_ip` ধরে ঘণ্টায় ৬০ বার্তার সীমা দেয়; কোম্পানি-প্রতি দৈনিক সীমা (`SUPPORT_CHAT_WEBSITE_MESSAGES_PER_DAY`, ডিফল্ট ২০০০)। ওয়েবসাইট রিপো `client_ip` পাঠায় কি না ওখানে যাচাই করা বাকি |
| SEC-16 | আংশিক | রোলের তালিকা সরানো হয়েছে। version, commit ও deployment id রাখা হয়েছে, কারণ অ্যাপের আপডেট-পরীক্ষা ও ডিপ্লয়-পরীক্ষা এগুলো পড়ে |
| SEC-17 | ঠিক করা হয়েছে | অনুমোদিত রিসেলার এবং সক্রিয়, available পণ্য |
| SEC-18 | কোড ও টেস্ট শেষ, সুইচ বন্ধ (2026-11-15) | `COMPANY_SCOPE_FAIL_CLOSED` সুইচ আছে (ডিফল্ট বন্ধ)। ৩০৫টি ফেইল মিটিয়ে পুরো টেস্ট সুইচ চালু ও বন্ধ, দুই অবস্থাতেই ৪৫৯৭টি পাস। আসল কোডে ঠিক হয়েছে: কুরিয়ার ও পেমেন্ট ওয়েবহুক, পেমেন্ট-রিটার্ন, স্টোরফ্রন্ট ডোমেইন-রুট, `Company`-এর সেটিং সম্পর্ক, মডেল-হুক, রেকর্ড থেকে সম্পর্ক, সিঙ্ক-কিউ জব, রিসেলার পোর্টালের দুটি ডাউনলোড। বাকি: লাইভে চালু করা (মালিকের সিদ্ধান্ত; আগে স্টেজিং বা নিরিবিলি সময়ে, ফেরার উপায়: ভেরিয়েবল তুলে `config:cache`) |
| SEC-19 | আংশিক (2026-11-12: স্বাক্ষর ছাড়া গ্রহণ হলে লগ) | স্বাক্ষর বাধ্যতামূলক করলে চালু কুরিয়ার ওয়েবহুক বন্ধ হতে পারে; লাইভ সেটিং দেখে মালিকের সিদ্ধান্ত |
| SEC-20 | আংশিক (2026-11-14: HSTS সুইচ) | `HSTS_INCLUDE_SUBDOMAINS=true` সুইচ যোগ (ডিফল্ট বন্ধ; সব সাবডোমেইন HTTPS হলে চালান)। `script-src` এখনো শুধু Report-Only: লাইভের রিপোর্ট দেখে কঠোর নীতি বানাতে হবে |
| SEC-21 | আংশিক (2026-11-13) | `allowBackup="false"` ও সরু FileProvider করা হয়েছে। release minify করা হয়নি: Android SDK এখানে নেই, আর তিনটি JS-ব্রিজ (push, print, share) shrink হলে নীরবে ভাঙতে পারে; ডিভাইসে টেস্টসহ করতে হবে |
| SEC-22 | ঠিক করা হয়েছে (2026-11-13) | প্রকাশিত manifest থেকে localhost অনুমতি সরানো; লোকাল ডেভেলপমেন্টের নিয়ম README-তে |
| SEC-23 | আংশিক (2026-11-14) | `.env.production.example`-এ `SESSION_ENCRYPT=true` ও `TRUSTED_PROXIES`-এর ঠিকানা খোঁজার নির্দেশনা। `TRUSTED_PROXIES=*` রয়ে গেছে: প্রক্সির আসল ঠিকানা মালিক Coolify থেকে দেখে বসাবেন |
| SEC-24 | ঠিক করা হয়েছে | সব ঠিকানা মিলিয়ে ২০ ভুল কোডের পর ১০ মিনিট pairing বন্ধ |
| SEC-25 | ঠিক করা হয়েছে (2026-11-13) | `/health` শুধু `ok`; ঐচ্ছিক `ALLOWED_WEBHOOK_HOSTS` (সেট করলে তবেই সীমা কার্যকর) |
| SEC-26 | ঠিক হয়েছে (দাম খরচের নিচে হলে প্রত্যাখ্যান) | API থেকে দাম নেওয়া বন্ধ করলে কোন সিস্টেম প্রভাবিত হবে, মালিক জানেন |
| SEC-27 | ঠিক করা হয়েছে | দিনে সর্বোচ্চ ৫০০ রিপোর্ট; ৯০ দিনের পুরোনো সারি প্রতিদিন মুছে যায়। অ্যাপ-টোকেন করা হয়নি |
| SEC-28 | আংশিক | লগ থেকে `computed_signature` সরানো হয়েছে। উত্তরের ইঙ্গিত রাখা হয়েছে: ওটা মালিকের জন্য ইচ্ছাকৃত নির্দেশনা এবং তাতে কোনো গোপন মান নেই |

---

## ৬. অডিটে ধরা পড়া বাগ (নিরাপত্তা নয়)

### BUG-01 — PayStation ওয়েবহুক 419 পাবে

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12, SEC-02-এর সাথে একই কমিট)
- **কোথায়:** `bootstrap/app.php:156` — CSRF ছাড়ের তালিকায় `webhooks/zinipay/*` আছে, `webhooks/paystation/*` নেই; রুট `routes/web.php:590`।
- **ফল:** PayStation সার্ভার থেকে আসা POST CSRF টোকেন ছাড়া আসে, তাই 419 পাবে। কাস্টমার ফেরত-পেজে এলে পেমেন্ট নিশ্চিত হয়, কিন্তু ব্রাউজার বন্ধ করে দিলে পেমেন্ট pending থেকে যাবে।
- **সমাধান:** তালিকায় `webhooks/paystation/*` যোগ করুন — **SEC-02 ঠিক করার পরে বা একসাথে**, নইলে SEC-02-এর পথ PayStation-এও খুলে যাবে।

### BUG-02 — রিসেলারের প্রমাণ-ভিডিও ১২ MB-র বেশি হলে আপলোড হয় না

- **অবস্থা:** ঠিক করা হয়েছে (2026-11-12) — ফর্মের সীমা ১২ MB করা হয়েছে (রিসেলার পোর্টাল ও অ্যাডমিন অর্ডার, দুই জায়গায়)। আসল সীমা ৫০ MB করতে চাইলে Livewire, nginx ও PHP একসাথে বদলাতে হবে; সেটা মালিকের সিদ্ধান্ত
- **কোথায়:** `app/Filament/Reseller/Pages/Orders.php:548` (`maxSize(51200)` = ৫০ MB) বনাম `config/livewire.php` (`max:12288` = ১২ MB) ও `docker/nginx.conf` (`client_max_body_size 16M`, `upload_max_filesize=12M`)।
- **সমাধান:** তিনটি সীমা মিলিয়ে নিন — হয় ফর্মে ১২ MB, নয়তো Livewire, nginx ও PHP-তে ৫০ MB।

---

## ৭. যা দেখে ঠিক পাওয়া গেছে

- **SQL injection:** পাওয়া যায়নি; সব raw query প্যারামিটারাইজড, `selectRaw`-এর interpolated অংশ কোড-নিয়ন্ত্রিত।
- **কমান্ড ইনজেকশন:** `eval`/`exec`/`shell_exec`/`unserialize` নেই; `Process` সব জায়গায় array আর্গুমেন্টে (ffmpeg, mysqldump, tesseract)।
- **Mass assignment:** কোনো `$guarded = []` বা `$request->all()` দিয়ে create/update নেই।
- **XSS:** Blade-এর `{!! !!}` ও সব `HtmlString` / `->html()` কলাম দেখা হয়েছে — মানগুলো `e()` দিয়ে escape করা বা Blade view থেকে আসা। ইনবাউন্ড ইমেইল স্যানিটাইজ হয়ে sandbox ফ্রেমে দেখায়।
- **অ্যাডমিন পেজ:** ৭০+ standalone পেজের প্রতিটিতে `canAccess()` আছে; Inbox, Email Inbox, Needs Attention, To Chase-এর প্রতিটি পরিবর্তনকারী মেথড `crm.manage` পরীক্ষা করে।
- **ফাইল ডাউনলোড কন্ট্রোলার** (ভাউচার সংযুক্তি, ইনভেস্টমেন্ট ডকুমেন্ট, KYC, ব্যাকআপ, রিপোর্ট, LC ডকুমেন্ট): কোম্পানি ও অনুমতি দুটোই পরীক্ষা করে।
- **রিসেলার পোর্টাল:** অর্ডার, পেআউট, ভাউচার সব রিসেলারের নিজের রেকর্ডে সীমিত; দাম সার্ভারে হিসাব হয়, base price-এর নিচে যায় না; ডিপোজিট ও উত্তোলনে lock আছে (দ্বৈত খরচ আটকাতে)।
- **ইনভেস্টর পোর্টাল ও IMS:** ডকুমেন্ট, পেআউট, স্টেটমেন্ট লগইন করা অ্যাকাউন্ট ধরে সীমিত।
- **লগইন:** সব প্যানেল ও স্টোরফ্রন্টে `LoginGate` / rate limit; OTP ও রিসেট কোড হ্যাশ করা, মেয়াদ ও চেষ্টার সীমা সহ; সব প্যানেলে `AuthenticateSession`।
- **ওয়েবহুক:** Meta, WhatsApp bridge, WooCommerce, SES-এ স্বাক্ষর যাচাই (`hash_equals`)।
- **রোল বদল:** শুধু Super Admin, সার্ভারে প্রয়োগ করা (`CreateUser`, `EditUser`)।
- **কোম্পানি বাছাইয়ের ফিল্ড:** শুধু "সব কোম্পানি" মোডে (Super Admin) দেখা যায়।
- **স্টাফের পোর্টালে প্রবেশ ও ব্যবসা বদলের লিংক:** একবার-ব্যবহারযোগ্য টোকেন, সেশন regenerate হয়।

## ৮. যা এই অডিটে দেখা হয়নি

- **লাইভ সার্ভার:** আসল `.env`, Coolify সেটিং, R2 bucket-এর অনুমতি, ডাটাবেস ব্যবহারকারীর অধিকার, ব্যাকআপের এনক্রিপশন। SEC-01-এর ৪ নম্বর ধাপ লাইভ সার্ভারেই চালাতে হবে।
- **প্রতিটি Filament রিসোর্সের ভেতরের প্রতিটি অ্যাকশন:** ৪৫৬টি রিসোর্স ফাইলের অনুমতি প্যাটার্ন ধরে স্বয়ংক্রিয়ভাবে মেলানো হয়েছে এবং ঝুঁকিপূর্ণগুলো (ভাউচার, ইউজার, কুরিয়ার, রিসেলার, ইনবক্স) হাতে পড়া হয়েছে; বাকিগুলোর প্রতিটি table action লাইন ধরে পড়া হয়নি। SEC-04-এর গার্ড টেস্ট এই ফাঁক বন্ধ করবে।
- **Trade Portal ও IMS Office-এর ব্যবসায়িক হিসাব** (LC, ক্যাশবুক, মুনাফা বণ্টন): অনুমতি দেখা হয়েছে, হিসাবের সঠিকতা নয়।
- **Next.js ওয়েবসাইট রিপো** (`bhd4232/zamzamint-new-website-theme`): এই সেশনের আওতার বাইরে।
- **queue job ও scheduled command:** কোম্পানি context সেট করা আছে কি না `MultiCompanyIsolationTest`-এর উপর নির্ভর করা হয়েছে; প্রতিটি আলাদা করে পড়া হয়নি।
