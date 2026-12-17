# CEO হোমের Website টাইল (O21) — যা বানানো হয়েছে (2026-12-08)

## "Online" মানে কী (ERP-র কোড থেকে, নতুন নিয়ম নয়)

প্রতিটা company-র দুই রকম সাইট হতে পারে:

| সাইট | কখন খোলা | কোড |
|---|---|---|
| দোকানের সাইট (Blade storefront) | company চালু (`is_active`) আর `companies.domain` দেওয়া আছে | `app/Http/Middleware/ResolveCompanyFromDomain.php` — শুধু চালু company-র domain-এই দোকান দেখায় |
| মূল সাইট (Next.js) | company চালু আর Storefront Settings-এর Next.js সারিতে "Enable Next.js site API" চালু | `app/Http/Middleware/EnsureNextjsSiteEnabled.php`, `StorefrontSetting::nextjsSiteEnabled()` — বন্ধ থাকলে সাইট 403 পায় |

zamzamint.com (পাইকারি) আর zamzamgadgetbd.com (খুচরা) আলাদা company, তাই আলাদা সারিতে আসে।

## API

`GET /api/v1/app/office/website` (`OfficeWebsiteController::index`)

- অনুমতি: `User::canManageSettings()` (Super Admin বা `settings.manage`) — ওয়েবের Storefront Settings যারা খুলতে পারে। না হলে 403 `no_permission`।
- Company: `MobileAppStaffAccess::companiesFor()` (নিজের company-গুলোই)।
- উত্তর:

```json
{"ok":true,"companies":[{"company_id":1,"company_name":"…","currency":"BDT",
  "sites":[{"type":"store","domain":"zamzamint.com","online":true},
           {"type":"nextjs","domain":"…","online":false}],
  "orders_today":2,"orders_today_amount":"2000.00",
  "pending_orders":1,"pending_amount":"1200.00"}]}
```

- ওয়েবসাইট অর্ডার = `source` `storefront` বা `offer` (ওয়েব ড্যাশবোর্ডের `ReportService` যেভাবে ধরে)। `pending_*` = `ReportService::dashboardSummary()`-এর `storefront_pending_*` (draft অর্ডার)।
- টাকা decimal string, company-র নিজের currency-তে। এক company-র টাকা অন্যটার সাথে যোগ হয় না।

`GET office/home`-এর `website_online` এখন `OfficeWebsiteController::anyOnline()` থেকে আসে, IMS company-গুলোর ওপর (Warehouse টাইলের মতো):
- কোনো সাইট খোলা থাকলে `true`
- সাইট আছে কিন্তু সব বন্ধ থাকলে `false`
- কোনো সাইটই না থাকলে `null` (টাইলে "শীঘ্রই")

## App

- `ui/pages/WebsiteScreens.kt`, route `website`। CEO হোমের Website টাইল এটা খোলে।
- পেজে যা আছে:
  - Bento সারাংশ: কতগুলো সাইট খোলা, আজকের অর্ডার আর বাকি অর্ডার। এখানে শুধু সংখ্যা যোগ হয়, টাকা নয়।
  - প্রতিটা company-র কার্ড, যাতে প্রতিটা সাইট ONLINE বা OFFLINE দেখায়, সাথে আজকের বিক্রি আর বাকি টাকা।
- Sample mode-এ `SampleData.website` দেখায়।

## যা ইচ্ছা করে বাদ রাখা হয়েছে

- **App থেকে সাইট চালু বা বন্ধ করা যায় না।** টাইলের ONLINE সুইচটা শুধু দেখায়, চাপলে পেজ খোলে।
  - ওয়েবে এটা Storefront Settings ফর্মের একটা ঘর (`settings.manage`)। এটা বন্ধ করলে পুরো Next.js সাইট 403 পায়, তাই ঝুঁকি বড়।
  - **মালিকের সিদ্ধান্ত (2026-12-08):** আপাতত সুইচ লাগবে না, যেমন আছে তেমন থাকুক (শুধু দেখা)।
- দোকানের সাইটের কোনো আলাদা on/off নেই। company বন্ধ করলেই সাইট বন্ধ হয়, আর সেটা app-এ রাখা হয়নি।
- Health check (সাইট আসলে খুলছে কি না, ping) ERP-তে নেই, তাই বানানো হয়নি।

## Website work (website-admin move step 4, 2026-12-12)

- The page also lists the tools of `WebTool` (each by the web's permission): Leads and Unfinished forms (`crm.view`), Stock desk (`inventory.view`), Blog comments and Website settings (`settings.manage`), Website content (`settings.manage` or `website.blog`), Staff sheets (`sheets.use`). Without `settings.manage` the overview is not loaded and only the tools show.
- Screens: `ui/pages/WebsiteWorkScreens.kt`; API `api/v1/app/office/websites/…` (TRD.md). Every change is the server's; the app keeps no rule.

## Test

`tests/Feature/Api/MobileAppOfficeWebsiteTest.php`:
- মালিক সাইট আর আজকের অর্ডার দেখেন
- `settings.manage` ছাড়া 403
- শুধু নিজের company দেখা যায়
- হোম টাইলে null, তারপর false, তারপর true
