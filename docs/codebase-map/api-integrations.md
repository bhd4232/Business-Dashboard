# API & Integrations
> Last checked: 2026-12-28 (StorX reseller panel API and store API, `routes/api.php` → `v1/reseller/*` and `v1/stores/{label}/*`)
> Last checked: 2026-12-26 (Integrations is one card per service); before it: 2026-12-18 (c), branch `claude/dazzling-bohr-8pn3aq` (ZamZam Gadget site requests part 3: Bangla for menus, `design`, `home_sections` and footer texts through `StorefrontSiteDesign::withBangla()` / `localized()` and `BanglaCompanion::nested()`; `product_variants.translations` → `ProductVariant::websiteLabel()` for `variants[].label` and `variant_label`)
> Last checked: 2026-12-18 (b), branch `claude/dazzling-bohr-8pn3aq` (ZamZam Gadget site requests part 2: route `GET /api/v1/storefront/brands` → `StorefrontController::brands()` / `StorefrontCatalogService::brands()`, `storefront_settings.brand_logos`; `sf-…` website icon names for categories (`StorefrontCategoryIcons::normalizeStored()`) and trust items; product slug field on the product form)
> Last checked: 2026-12-18, branch `claude/dazzling-bohr-8pn3aq` (ZamZam Gadget site requests part 1: categories three levels deep (`Category::MAX_DEPTH`, `GET /categories` → `depth`, product filter takes every level), Bangla name search, `updated_at` on cards, `storefront_settings.og_image` → `seo.og_image_url`, `GET /site` → `tracking.meta` and order summary `meta` (`StorefrontMetaTrackingService::websiteConfig()` / `websitePurchase()`), `product.updated` carries `slug` / `previous_slug`)
> Last checked: 2026-12-12 (d), branch `claude/happy-goldberg-iowny6` (owner's three app controls: `Api\MobileApp\OfficeWebsiteProductController` — `office/websites/products/{company}/{product}` GET / PATCH and `/gallery`; `OfficeWebsiteContentController@inlinePicture` — `content/blog_posts/{company}/{id}/inline-picture`; test `MobileAppOfficeWebsiteProductTest`)
> Last checked: 2026-12-12 (c), branch `claude/happy-goldberg-iowny6` (website-admin move step 3 part 2: app routes `api/v1/app/office/websites/content*`, `settings/{company}`, `sheets*`; `Api\MobileApp\OfficeWebsiteContentController`, `Api\MobileApp\OfficeStaffSheetController`, `App\Support\WebsiteContent\WebsiteContentTypes`; test `MobileAppOfficeWebsiteContentTest`)
> Last checked: 2026-12-12 (b), branch `claude/happy-goldberg-iowny6` (website-admin move step 3 part 1: app routes `api/v1/app/office/websites/*`, `Api\MobileApp\OfficeWebsiteStaffController`; test `MobileAppOfficeWebsiteStaffTest`)
> Last checked: 2026-12-12, branch `claude/happy-goldberg-iowny6` (website-admin move step 1b import: `noorsolar:import` gained `--mailbox=` and the importers `FormLeadImporter`, `ContactLogImporter`, `BlogCommentImporter`, `BlogSubscriberImporter`, `StockMovementImporter`, `StaffSheetImporter`, `EmailThreadImporter`, with `NoorImport\StaffMap` and `NoorImport\Concerns\ReadsOldRows`; `ImportContext::$options`; `QuoteRequestImporter` carries the lead contact fields)
> Last checked: 2026-12-11 (e), branch `claude/trusting-ptolemy-xyfoy5` (Tasneem move step 2b: `tasneem:import` (`ImportTasneem`, `Services\TasneemImport\*`); the Noor import's `ImportContext` takes the `import_records` source and any `ExportSource`, `ImportReport::review()` takes extra fields, `ImportContext::choice()`)
> Last checked: 2026-12-11 (d), branch `claude/trusting-ptolemy-xyfoy5` (Tasneem move step 2a: `StorefrontPortalController` (`GET portal`, `POST portal/requests`, limiter `storefront-portal`), `StorefrontContentController` gained `team`, `redirects`, `case-studies`, `case-studies/{slug}` and the project gallery fields, `StorefrontReviewController@storeTestimonial` (`POST testimonials`), `StorefrontQuoteRequestController@track` (`POST quote-requests/track`, limiter `storefront-quote-track`) and `details[]`, products `brand` / `spec[...]` / `include=specs` and child categories, `/site` `content.company`, `MachineSpecLabels`, `PortalRequestEmailService` + `SendPortalRequestEmailJob`)
> Last checked: 2026-12-11 (c), branch `claude/trusting-ptolemy-xyfoy5` (blog cards carry `likes_count` / `views_count` / `comments_count` (approved, `withCount`); `POST blog/{slug}/view` behind the route throttle `storefront-blog-view`, 10 a minute per key, visitor and slug, answering 200 with `views_count: null` past it)
> Last checked: 2026-12-11 (b), branch `claude/trusting-ptolemy-xyfoy5` (blog engagement: `StorefrontBlogEngagementController`, seven `blog/...` calls, limiters `storefront-blog-comment`, `storefront-blog-like`, `storefront-blog-comment-like`, `storefront-blog-subscribe`); before it: 2026-12-11, branch `claude/trusting-ptolemy-xyfoy5` (`StorefrontFormCaptureController`, `POST /api/v1/storefront/form-captures`, limiter `storefront-capture`; `capture_key` on quote requests and registration)
> Last checked: 2026-11-25 (b), branch `claude/funny-lamport-a3a61v` (the Noor Solar import, step 6c part 2: `SiteSettingImporter`); before it: 2026-11-25, branch `claude/funny-lamport-a3a61v` (the Noor Solar import, step 6c part 1: `AccountImporter`, `QuoteRequestImporter`, `ImportContext::copyPrivateFile`); before it: 2026-11-24 (b), branch `claude/funny-lamport-a3a61v` (the Noor Solar import, step 6b: `CategoryImporter`, `ProductImporter`, `ProductReviewImporter`, `MoqText`); before it: 2026-11-24, branch `claude/funny-lamport-a3a61v` (the Noor Solar import, step 6a: `noorsolar:import`, `App\Services\NoorImport\*`, `import_records`); before it: 2026-11-23 (c), branch `claude/funny-lamport-a3a61v` (customer side of quotation requests: `StorefrontQuoteRequestController@accept`, `quotation` and `tracking` in the account list); before it: 2026-11-23 (b), branch `claude/funny-lamport-a3a61v` (blog: `StorefrontBlogController`, `StorefrontBlogArticleController`, key type `CompanyApiKey::SCOPE_BLOG_PUBLISH`); before it: 2026-11-23, branch `claude/funny-lamport-a3a61v` (`GET /projects` and `GET /projects/{slug}` added to `StorefrontContentController`); before it: 2026-11-22 (c), branch `claude/funny-lamport-a3a61v` (five content-list calls: `StorefrontContentController`); before it: 2026-11-22 (b), branch `claude/funny-lamport-a3a61v` (`GET /site` gained `content`, `contact.address` / `phone_display` / `whatsapp_display` / `lines` and `hero.secondary_cta_label`: `StorefrontWebsiteContent`)
> Last checked: 2026-11-26, branch `claude/funny-lamport-a3a61v` (product card/detail: `model`, `short_description`, `price_visible`, `availability`, `lead_time`, `moq_text`, `key_specs`, `specs`, `documents`, own `seo`; cart issue `quote_only`; listing rule `Product::scopeListedOnWebsite()`)
> Last checked: 2026-11-21, branch `claude/funny-lamport-a3a61v` (quote-request file + customer list, `StorefrontReviewController`, limiter `storefront-review`); before it: 2026-11-19 (`POST v1/storefront/quote-requests`, `StorefrontQuoteRequestController`, limiter `storefront-lead`); before it: 2026-11-12 (Amazon source plus catalog-only imports on the purchase-import API; before it, 2026-11-11: browser-side media upload fallback; before it, 2026-11-10: pairing/capture API and token middleware; before it, 2026-10-20, commit 0e5316d)
> Last checked: 2026-11-19 (Bangla text is written only on request, through `App\Services\Translation\*`); before it, 2026-11-18 (Bangla versions of storefront text: `HasTranslations`, `ContentLocale`, `ContentTranslationService`, `storefront:translate-drafts`); before it, 2026-11-18 (new route `POST /api/android-releases`, the CI upload of Android app builds, see `docs/android-app-update.md`); before that: 2026-11-12 (Amazon source plus catalog-only imports on the purchase-import API; before it, 2026-11-11: browser-side media upload fallback; before it, 2026-11-10: pairing/capture API and token middleware; before it, 2026-10-20, commit 0e5316d)

## What it does
The API & Integrations module manages machine-to-machine integrations, headless commerce endpoints, external e-commerce synchronizations, and inbound carrier/payment webhooks. It serves the `/api/v1/storefront/*` headless REST API powering the decoupled Next.js web application, providing cart quotations, server-side checkout, order tracking, and customer account portals. It exposes the `/api/v1/*` website API for external corporate sites to sync catalog SKUs, submit sales leads, and push orders using tenant Bearer API keys. Additionally, it handles bidirectional WooCommerce catalog imports and order status synchronization, Nuport order imports, outbound website change webhooks, and CSRF-exempt webhook endpoints for logistics couriers and online payment gateways.

## Where to start
- `routes/api.php` — Route definition file declaring external website integration endpoints and headless Next.js storefront endpoints.
- `app/Http/Middleware/ResolveCompanyFromApiKey.php` — Middleware authenticating incoming API requests against `CompanyApiKey` and binding `CompanyContext`.
- `app/Http/Middleware/EnsureNextjsSiteEnabled.php` — Route guard restricting Next.js storefront endpoints unless the tenant has enabled headless mode.
- `app/Http/Controllers/Api/V1/StorefrontCheckoutController.php` — Controller handling pricing quotations, payment finalization, and order creation for Next.js.
- `app/Services/WooCommerceOrderSyncService.php` — Bidirectional sync engine syncing order statuses between the ERP and remote WooCommerce stores.
- `app/Services/WebsiteWebhookDispatcher.php` — Outbound webhook dispatcher broadcasting catalog and inventory updates to external endpoints.
- `app/Filament/Pages/Integrations.php` — Unified administrative settings page for API keys, WooCommerce credentials, and webhooks.

## Files

### Models & Concerns
| Path | What it does |
| --- | --- |
| `app/Models/CompanyApiKey.php` | Bearer API credentials with hashed secrets, a key type (`website`, `blog_publish`, old sync types) and tenant company association. |
| `app/Models/StorefrontSetting.php` | Configures whether the headless Next.js site API is enabled for a given tenant. |
| `app/Models/Concerns/NotifiesWebsiteOfStorefrontChanges.php` | Model trait dispatching outbound webhook notifications upon catalog changes. |
| `app/Models/Concerns/HasTranslations.php` | Bangla versions of admin text: `translated()` picks the requested language, else the entered text, else the other language. |

### Middleware
| Path | What it does |
| --- | --- |
| `app/Http/Middleware/ResolveCompanyFromApiKey.php` | Authenticates Bearer tokens from the `Authorization` header and sets `CompanyContext`. |
| `app/Http/Middleware/EnsureNextjsSiteEnabled.php` | Asserts that `storefront_settings.site_type = 'nextjs'` before permitting headless API calls. |
| `app/Http/Middleware/EnsureStorefrontAccountsEnabled.php` | Guards customer account authentication routes against disabled storefronts. |
| `app/Http/Middleware/AuthenticateStorefrontCustomer.php` | Validates customer session tokens for authenticated headless account routes. |
| `app/Http/Middleware/ForceJsonResponse.php` | Ensures all API error responses and validation exceptions return formatted JSON. |

### API Controllers (`routes/api.php`)
| Path | What it does |
| --- | --- |
| `app/Http/Controllers/Api/V1/ProductController.php` | External website API: lists products, views SKUs, and updates price/stock via PATCH. |
| `app/Http/Controllers/Api/V1/OrderController.php` | External website API: submits new customer orders and queries order status. |
| `app/Http/Controllers/Api/V1/LeadController.php` | External website API: ingests inquiries and leads from contact forms. |
| `app/Http/Controllers/Api/V1/StorefrontContentController.php` | Next.js API: the website's short content lists, `GET /api/v1/storefront/testimonials`, `/faqs`, `/stats`, `/certifications`, `/partners`, `/projects` and `/projects/{slug}` (active items in the owner's order, text in the request's language). |
| `app/Http/Controllers/Api/V1/StorefrontBlogController.php` | Next.js API: the blog, `GET /api/v1/storefront/blog` (page, `per_page`, `tag`, `q`) and `/blog/{slug}` (Markdown text, three related posts). Every card carries the engagement counters (approved comments only). |
| `app/Http/Controllers/Api/V1/StorefrontBlogEngagementController.php` | Next.js API: blog engagement. `GET blog/{slug}/engagement` and `/comments`, `POST blog/{slug}/comments`, `/like`, `/view` (route throttle `storefront-blog-view`), `POST blog/comments/{comment}/like`, `POST blog/subscribe`. Comments go live at once (status `approved`), counters on `storefront_blog_posts.likes_count` / `views_count` and `storefront_blog_comments.likes_count`. |
| `app/Http/Controllers/Api/V1/StorefrontBlogArticleController.php` | `POST /api/v1/blog/articles`: the daily article automation publishes one article (old article-file shape, 201 / 409 `slug_taken` / 422); key type "Blog publishing" only. |
| `app/Http/Controllers/Api/V1/StorefrontController.php` | Next.js API: serves site metadata, categories, products, slides, collections, and pages. |
| `app/Http/Controllers/Api/V1/Reseller/*` | StorX reseller panel API, `/api/v1/reseller/*`: applying, password reset, sign-in, orders (also changing and the invoice), courier check, products and prices, balances and withdrawals, reports, expenses, staff, coupons, notifications. Contract: `docs/api/reseller-api.md`. |
| `app/Http/Controllers/Api/V1/Store/*`, `app/Http/Middleware/ResolveStorxStore.php` | StorX store API, `/api/v1/stores/{label}/*`: store details, products, quote, checkout, payment return, order page, and its buyers (`StoreBuyerController`, `AuthenticateStoreBuyer`: SMS code, account, own orders). Contract: `docs/api/store-api.md` |
| `app/Http/Controllers/Api/V1/StorefrontCheckoutController.php` | Next.js API: calculates checkout price quotes, places orders, and finalizes payments. |
| `app/Http/Controllers/Api/V1/StorefrontOrderTrackingController.php` | Next.js API: tracks parcel status using order number and phone or secure token. |
| `app/Console/Commands/ImportNoorSolar.php` | `noorsolar:import {path} --company= [--apply] [--confirm=] [--review=] [--only=*]`: brings the website export (folder written by the website's `scripts/export-for-erp.ts`) into one company. Without `--apply` it is a dry run (same code, rolled back, no file written, no webhook); writes `noor-import-review.json` for the rows that wait for the owner's yes. Runbook: `docs/noor-solar-import.md`. |
| `app/Services/NoorImport/NoorImportService.php` | Runs the importers in one transaction (rolled back for a dry run), mutes the website webhook while it runs (`NullWebsiteWebhookDispatcher`) and tells the website once at the end of a real run. |
| `app/Services/NoorImport/ExportFile.php`, `ImportContext.php`, `ImportReport.php`, `Importer.php` | Reader of the export (format `noor-solar-export` v1, files never read from outside the folder), the shared run state (confirmations, remembered rows, picture copy), the per-part counts/notes/review rows, and the base class (translations from the old `...Bn` columns, one savepoint per row). |
| `app/Services/NoorImport/Importers/*` | `GatedListImporter` (+ `TestimonialImporter`, `FaqImporter`, `StatImporter`, `CertificationImporter`, `PartnerImporter`: only rows the owner confirmed), `ProjectImporter` and `BlogImporter` (+ the queue files as drafts when the database lacks them). Step 6b: `CategoryImporter` (found by address or name, Trash counts); `ProductImporter` (product + `ProductSpec` + `ProductDocument` + images; demo-flagged rows wait for the owner's yes; a product found by address or by the old ERP link is left alone; explicit `show_price`; one price becomes `price` and `sale_price`); `ProductReviewImporter` (status, rating and date kept; a review of an unimported product is skipped). |
| `app/Services/NoorImport/Importers/AccountImporter.php`, `QuoteRequestImporter.php` | Step 6c part 1. `AccountImporter`: the website's customers become ERP customers who sign in with their old password (bcrypt `$2a$`/`$2b$` rewritten to `$2y$`); phone required, a phone or e-mail already used here is never taken over, admin rows skipped; only when the export has the `User` table (`--with-accounts`). `QuoteRequestImporter`: a request becomes a website `Lead` under its old `Q-` number (CLOSED = lost, SPAM = Trash, a number already used fails and is not renumbered) with `LeadItem`s, `LeadActivity` history (priced lines and the internal note included; ERP sync lines left out), private `LeadAttachment` files and an `AttentionItem` (still new = waiting with its real age; answered = keeps `first_response_at`). |
| `app/Services/NoorImport/Importers/SiteSettingImporter.php` | Step 6c part 2: the website's `site_config` and a few other settings keys into the company's Next.js `StorefrontSetting` row (texts with their Bangla, phone, e-mail, Google links, steps, nine business photos copied to storage, social links, the visitor-review switch). Fills only empty parts, remembers what it filled in `import_records`, never copies the website's defaults or the phone lines that were in its code, and lists what it leaves out. |
| `app/Services/NoorImport/Importers/FormLeadImporter.php`, `ContactLogImporter.php`, `BlogCommentImporter.php`, `BlogSubscriberImporter.php`, `StockMovementImporter.php`, `StaffSheetImporter.php`, `EmailThreadImporter.php` | Website-admin move step 1b: the staff app's tables (unfinished forms, contact log, blog comments / subscribers and article counts, stock ledger replayed product by product, staff sheets, staff inbox into one mailbox). `StaffMap` finds the ERP user of an old staff e-mail / `AdminUser` id (never creates one). Rules in `docs/noor-solar-import.md`; tests `NoorImportStaffToolsTest`. |
| `app/Http/Controllers/Api/MobileApp/OfficeWebsiteStaffController.php` | Website-admin move step 3 part 1: the IMS app's `office/websites/*` calls for the website staff (leads with outreach and follow-up, unfinished forms, Stock desk, blog comment moderation), each on the web's own permission and service (`LeadOutreachService`, `FormLeadService`, `StockDeskService`, `FormLeadResource::setStatus()`, `StorefrontBlogCommentResource::moderate()`). Test `tests/Feature/Api/MobileAppOfficeWebsiteStaffTest.php`. |
| `app/Http/Controllers/Api/MobileApp/OfficeWebsiteContentController.php` | Website-admin move step 3 part 2: the IMS app's website content calls (`office/websites/content`, `content/{type}`, `content/{type}/{company}/{id}` + `/picture`, delete with the typed name) and the Next.js site's plain text settings (`settings/{company}`). The kinds, their fields, pictures and permissions come from `app/Support/WebsiteContent/WebsiteContentTypes.php` and the web resources' `can*()`. Test `tests/Feature/Api/MobileAppOfficeWebsiteContentTest.php`. |
| `app/Http/Controllers/Api/MobileApp/OfficeWebsiteProductController.php` | Owner request 2026-12-12: a product's website part on the app (`office/websites/products/{company}/{product}` GET / PATCH, `/gallery` add or remove): brand, model number, availability label, show price, pre-order, short description / lead time / minimum-order text / SEO texts with Bangla, the specification table (replaced as a whole) and up to 10 gallery pictures. `inventory.view` reads, `inventory.update` changes. Test `tests/Feature/Api/MobileAppOfficeWebsiteProductTest.php`. |
| `app/Http/Controllers/Api/MobileApp/OfficeStaffSheetController.php` | Website-admin move step 3 part 2: staff sheets on the app (`office/websites/sheets` …) through `StaffSheetService` (409 `sheet_conflict` on a stale save) and the Gate. |
| `app/Services/NoorImport/MoqText.php` | Reads the old free-text minimum order ("10 pcs", "Min. 5 sets", "১০ পিস") as the ERP's whole number; anything that is not a plain quantity returns null and is listed by the import. |
| `app/Console/Commands/ImportTasneem.php` | `tasneem:import {path} --company= [--apply] [--confirm=] [--review=] [--only=*] [--with-accounts]`: the Tasneem Knit website export (website repo `scripts/export-for-erp.ts`, format `tasneem-knit-export` v1) into one company, built like `noorsolar:import`; review file `tasneem-import-review.json`. Runbook `docs/tasneem-import.md`. |
| `app/Services/TasneemImport/TasneemImportService.php`, `TasneemExportFile.php`, `TasneemImporter.php`, `FillsEmptySettings.php` | The run (one transaction, rolled back for a dry run, webhook muted, told once; `import_records` source `tasneem-knit`), the export reader (tables + code content + files; a full link to the old site counts as its path), the importers' base (file copy, JSON lists, dates) and the "fill only empty settings fields, never again after staff clear them" helper. Reuses `NoorImport\ImportContext`, `ImportReport`, `Importer`, `NullWebsiteWebhookDispatcher` (`NoorImport\ExportSource` is the interface both exports implement). |
| `app/Services/TasneemImport/Importers/*` | In run order: `CategoryImporter` (parent / key fact / tags), `ProductImporter` (spec rows by `MachineSpecLabels`, pictures, price, availability, opening stock), `BlogImporter` (covers from `blogCovers`), `ProjectImporter` (gallery, seed waits for a yes), `TestimonialImporter` (visitor reviews), `CaseStudyImporter` (static + approved DB overlay, static waits for a yes), `TeamImporter`, `FaqImporter` (page items direct, `faq.items` wait), `RedirectImporter` (code 301s active, old admin list off), `PortalImporter` (settings + `portal_request`), `CompanyImporter` (`companyInfo` into empty settings fields), `QuoteImporter` (`external_reference` = TK-QUOTE id, closed waits for won / lost in the review file), `AccountImporter` (only with `--with-accounts`, only approved + verified, phone required), `AffiliateImporter` (counted only). |
| `tests/Feature/TasneemImportTest.php`, `tests/fixtures/tasneem-export/` | Step 2b: dry run, same numbers as the real run, webhook once, every part's mapping, review / confirm (samples, closed requests), kept-as-is, re-runs, bad row, unsafe file entry, `--only`, wrong export, company isolation, the command. |
| `app/Models/ImportRecord.php` | Which row of the other system became which row here (`import_records`, unique per company, source, entity and source id); makes a re-run skip what is in. |
| `tests/Feature/NoorImportSettingsTest.php` | Step 6c part 2: every group of settings, nothing overwritten, Bangla added next to staff English, a cleared field not refilled, the notes, a missing Next.js row, an unreadable `site_config`, a failing save, dry run, webhook, two companies, the command. |
| `tests/Feature/NoorImportRequestsTest.php` | Step 6c part 1: the hash rewrite (data provider), accounts (real bcryptjs hashes checked with `Hash::check` and the sign-in service), every skip rule, requests (status rules, number kept or refused, items, history, files, Needs attention, tracking and assignment notes), dry run, re-run, two companies, the command. |
| `tests/Feature/NoorImportCatalogTest.php` | Step 6b: the MOQ reader (data provider), the catalogue import against the same fixture: categories, product mapping, price and `show_price`, availability, SKU, demo gate, pictures, specs, documents, products already here (address, old ERP link), reviews, re-runs, a bad row, two companies, `--only`, the command. |
| `tests/Feature/NoorImportContentTest.php` | Tests the import against `tests/fixtures/noor-export/` (made by the export script from a synthetic database): dry run writes nothing, confirmations, mapping of every part, re-runs, bad rows, missing and outside files, company separation, the command. |
| `app/Http/Controllers/Api/V1/StorefrontPortalController.php` | Next.js API: the guest-post portal. `GET /portal` (open, domain rating, services, niches, contacts from the Next.js row) and `POST /portal/requests` (honeypot `website`/`website2`, `422 portal_closed`, `422 domain_rating_too_low`, limiter `storefront-portal` 5 per 15 min per visitor) → `StorefrontPortalRequest`, e-mail through `PortalRequestEmailService` / `SendPortalRequestEmailJob`. |
| `app/Support/StorefrontApi/MachineSpecLabels.php` | The fixed English specification-row labels for Tasneem's machine fields (Gauge, Feeders …); the importer writes them, the website filters with `spec[<label>]`. |
| `app/Http/Controllers/Api/V1/StorefrontQuoteRequestController.php` | Next.js API: a quotation request from the site's quote form becomes a website `Lead` (reference `Q-<year>-<serial>`) with `LeadItem` lines and an optional private file (`LeadAttachment`, checked by `Support/StorefrontApi/QuoteDocument.php`); a repeated `external_reference` returns the first request; `index()` lists a signed-in customer's own requests, each with the quotation staff shared (lines, total, validity, `can_accept`, signed `view_url`) and, once an order was made from it, a compact `tracking` (stage, delivery status, courier tracking id); `accept()` lets that customer accept the newest sent quotation (409 when none, closed or expired; repeat = same 200; bell alert to CRM staff, a timeline line, the lead is not made *won*). |
| `app/Http/Controllers/Api/V1/StorefrontFormCaptureController.php` | Next.js API `POST /form-captures` (limiter `storefront-capture`, 30 in 10 min per `client_ip`): an unfinished website form (phone / e-mail typed before sending), always `204`; honeypot `website`, key / form checks, upsert per `capture_key` + `form_id` (`FormLeadService`). The quote-request and registration endpoints take an optional `capture_key` and convert the matching rows. |
| `app/Http/Controllers/Api/V1/StorefrontReviewController.php` | Next.js API: a product review from a visitor with no account or order, stored pending; off until the site's `guest_reviews_enabled`. |
| `app/Http/Controllers/Api/V1/StorefrontAccountAuthController.php` | Next.js API: customer registration, login, OTP verification, and password resets. |
| `app/Http/Controllers/Api/V1/StorefrontAccountController.php` | Next.js API: customer profile management, past orders, reviews, and reorder requests. |
| `app/Http/Controllers/Api/V1/SupplierImportPairController.php` | Exchanges the ERP’s one-time six-digit extension code for a long token (hashes only). |
| `app/Http/Controllers/Api/V1/SupplierImportController.php` | Receives an Alibaba/1688/Amazon page capture from the paired extension, validates the configured source, attaches its uploaded media ids and stores it for review. |
| `app/Http/Controllers/Api/V1/SupplierImportMediaController.php` | Receives one image/video the extension read in the owner's browser and stores it privately until import. |

### Webhook Controllers (`routes/web.php`)
| Path | What it does |
| --- | --- |
| `app/Http/Controllers/WooCommerceWebhookController.php` | Ingests `order.created` and `order.updated` webhook payloads from WooCommerce. |
| `app/Http/Controllers/CourierWebhookController.php` | Ingests live tracking and delivery status webhooks from courier APIs. |
| `app/Http/Controllers/ZiniPayWebhookController.php` | Ingests Instant Payment Notifications (IPN) from the ZiniPay gateway. |
| `app/Http/Controllers/PayStationWebhookController.php` | Ingests transaction callback notifications from the PayStation gateway. |
| `app/Http/Controllers/MetaWebhookController.php` | Verifies and receives incoming webhooks from Meta Graph API. |
| `app/Http/Controllers/WhatsAppWebWebhookController.php` | Receives inbound message events from the local whatsapp-bridge service. |
| `app/Http/Controllers/MobileCrashReportController.php` | Receives crash analytics and diagnostic logs from the Flutter mobile app. |

### Services
| Path | What it does |
| --- | --- |
| `app/Services/WebsiteWebhookDispatcher.php` | Prepares and queues signed outbound webhook events to external consumer systems. |
| `app/Services/ContentTranslationService.php` | Writes the Bangla version of English admin text on request only (the AI icon, the page's translate-all button, the command) through the engine the company chose; fills only empty Bangla versions in the command. |
| `app/Services/Translation/` | The translation engines behind it: `TranslationEngine` (Google, Azure, OpenAI-compatible, Anthropic), `TranslationSettings` (the company's settings and their setup check), one provider per engine, `TranslationPrompt` (the rules for the AI models). |
| `app/Services/WooCommerceImportService.php` | Fetches products, variants, images, and categories from WooCommerce via REST. |
| `app/Services/WooCommerceOrderSyncService.php` | Pushes updated ERP delivery statuses back to remote WooCommerce instances. |
| `app/Services/NuportOrderImportService.php` | Imports sales orders and customer records from Nuport export formats. |

### Support
| Path | What it does |
| --- | --- |
| `app/Support/StorefrontApi/AccountPayload.php` | Formats customer profile and address data for JSON responses. |
| `app/Support/StorefrontApi/Media.php` | Resolves absolute CDN URLs for product images and promotional banners. |
| `app/Support/Locale/ContentLocale.php` | The language a storefront API request asked for (`bn` or `en`), set by `SetStorefrontApiLocale`. |
| `app/Support/StorefrontApi/OrderSummary.php` | Serializes order summaries, payment states, and line item specs. |
| `app/Support/StorefrontApi/Phone.php` | Normalizes customer phone numbers to standard Bangladeshi formats. |
| `app/Support/StorefrontApi/RichText.php` | Sanitizes and renders HTML rich text content for headless CMS consumers. |
| `app/Support/StorefrontApi/Signing.php` | Signs order tracking tokens to permit customer access without passwords. |
| `app/Support/StorefrontApi/TrackingSummary.php` | Formats shipping stages and carrier consignment updates for the API. |
| `app/Support/WooCommerceDescription.php` | Parses and cleans HTML descriptions imported from WooCommerce products. |

### Jobs & Commands
| Path | What it does |
| --- | --- |
| `app/Jobs/DispatchWebsiteWebhookJob.php` | Queued HTTP job sending signed webhook payloads to registered subscriber URLs. |
| `app/Jobs/PushWooCommerceOrderStatusJob.php` | Background job calling WooCommerce REST API to sync order stage changes. |
| `app/Console/Commands/ImportWooCommerceProducts.php` | Artisan CLI command to run catalog imports from configured WooCommerce stores. |
| `app/Console/Commands/ImportNuportOrders.php` | Artisan CLI command to ingest batch order files from Nuport. |
| `app/Console/Commands/TranslateStorefrontDrafts.php` | `storefront:translate-drafts`: fills the missing Bangla versions of existing storefront text (`--company=`, `--dry-run`). |

### Filament Pages & Livewire Components
| Path | What it does |
| --- | --- |
| `app/Filament/Pages/Integrations.php` | Consolidated admin settings page for API keys, WooCommerce sync, and webhooks. One card per service (`serviceCards()`, On/Off from `serviceIsOn()`); `?service=ai|woocommerce|website-api|payment|sms|email|meta` opens that one tab. A new tab is also added to `serviceDefinitions()`, in the same order (`IntegrationsCardsTest`). |
| `app/Filament/Pages/Concerns/OpenedFromIntegrations.php` | Helper managing redirect back-links when opening sub-settings from Integrations. |
| `app/Livewire/WebsiteApiKeysTable.php` | Livewire table managing Bearer API keys, scopes, and revocation. |
| `app/Livewire/MetaEventLogTable.php` | Livewire table inspecting recently dispatched Meta Conversions API events. |
| `resources/views/filament/pages/integrations.blade.php` | Blade view for the integrations control center. |

### Tests
| Path | What it does |
| --- | --- |
| `tests/Feature/StorefrontApiBlogEngagementTest.php` | Tests the blog engagement calls: comments and replies, likes, views, comment likes, newsletter sign-up, throttles, company isolation. |
| `tests/Feature/StorefrontApiTest.php` | Tests `/api/v1/storefront/` catalog, category, and page endpoints. |
| `tests/Feature/StorefrontApiCheckoutTest.php` | Tests `/api/v1/storefront/checkout` quote calculation and order placement. |
| `tests/Feature/StorefrontApiQuoteAcceptTest.php` | Tests the customer side of a quotation request: the shared quotation and its validity rule, accepting (once, expired, closed, other customer, trash, other company), the staff bell, the timeline line, the signed view link and the order `tracking`. |
| `tests/Feature/StorefrontApiAccountTest.php` | Tests `/api/v1/storefront/account` authentication, OTPs, and order lookups. |
| `tests/Feature/WebsiteApiAuthTest.php` | Verifies Bearer key validation and company context resolution on `/api/v1/*`. |
| `tests/Feature/WebsiteApiProductTest.php` | Tests `/api/v1/products` listing, show, and PATCH price/stock updates. |
| `tests/Feature/WebsiteApiOrderTest.php` | Tests `/api/v1/orders` external submission and retrieval. |
| `tests/Feature/WebsiteApiLeadTest.php` | Tests `/api/v1/leads` inquiry submission. |
| `tests/Feature/WebsiteWebhookDispatchTest.php` | Tests HMAC signature and outbound delivery of website webhooks. |
| `tests/Feature/WooCommerceImportTest.php` | Tests product, category, and image importing from WooCommerce mock APIs. |
| `tests/Feature/WooCommerceOrderWebhookTest.php` | Tests inbound WooCommerce order webhooks creating ERP orders. |
| `tests/Feature/WooCommerceOrderStatusPushTest.php` | Tests pushing ERP order status transitions back to WooCommerce. |
| `tests/Feature/NuportOrderImportTest.php` | Tests batch file parsing and order generation from Nuport sources. |

## Routes and panels
- **Website API Routes** (`routes/api.php`, Bearer Key Auth):
  - `GET|HEAD api/v1/products` -> `App\Http\Controllers\Api\V1\ProductController@index`
  - `GET|HEAD api/v1/products/{sku}` -> `App\Http\Controllers\Api\V1\ProductController@show`
  - `PATCH api/v1/products/{sku}` -> `App\Http\Controllers\Api\V1\ProductController@update`
  - `POST api/v1/orders` -> `App\Http\Controllers\Api\V1\OrderController@store`
  - `GET|HEAD api/v1/orders/{order_number}` -> `App\Http\Controllers\Api\V1\OrderController@show`
  - `POST api/v1/leads` -> `App\Http\Controllers\Api\V1\LeadController@store`
- **Purchase Import API** (`routes/api.php`, extension token): `POST api/v1/purchase-import/pair` (six-digit code, 10/min/IP), `POST api/v1/purchase-import/items` (source `alibaba`, `1688` or `amazon`) and `POST api/v1/purchase-import/media` (`AuthenticateSupplierImportToken`; sets `CompanyContext`). The media endpoint takes a multipart image/video the extension downloaded in the browser, so a CDN that blocks the server does not leave the product without pictures. Contract `docs/api/purchase-import-api.md`; client `browser-extension/`.
- **Headless Next.js Storefront API Routes** (`routes/api.php`, Bearer Key Auth):
  - `GET|HEAD api/v1/storefront/site` -> `App\Http\Controllers\Api\V1\StorefrontController@site`
  - `GET|HEAD api/v1/storefront/categories` -> `App\Http\Controllers\Api\V1\StorefrontController@categories`
  - `GET|HEAD api/v1/storefront/collections` -> `App\Http\Controllers\Api\V1\StorefrontController@collections`
  - `GET|HEAD api/v1/storefront/products` -> `App\Http\Controllers\Api\V1\StorefrontController@products`
  - `GET|HEAD api/v1/storefront/products/{slug}` -> `App\Http\Controllers\Api\V1\StorefrontController@product`
  - `GET|HEAD api/v1/storefront/slides` -> `App\Http\Controllers\Api\V1\StorefrontController@slides`
  - `GET|HEAD api/v1/storefront/pages` -> `App\Http\Controllers\Api\V1\StorefrontController@pages`
  - `GET|HEAD api/v1/storefront/pages/{slug}` -> `App\Http\Controllers\Api\V1\StorefrontController@page`
  - `GET|HEAD api/v1/storefront/testimonials` -> `App\Http\Controllers\Api\V1\StorefrontContentController@testimonials`
  - `GET|HEAD api/v1/storefront/faqs` -> `App\Http\Controllers\Api\V1\StorefrontContentController@faqs`
  - `GET|HEAD api/v1/storefront/stats` -> `App\Http\Controllers\Api\V1\StorefrontContentController@stats`
  - `GET|HEAD api/v1/storefront/certifications` -> `App\Http\Controllers\Api\V1\StorefrontContentController@certifications`
  - `GET|HEAD api/v1/storefront/partners` -> `App\Http\Controllers\Api\V1\StorefrontContentController@partners`
  - `GET|HEAD api/v1/storefront/projects` -> `App\Http\Controllers\Api\V1\StorefrontContentController@projects`
  - `GET|HEAD api/v1/storefront/projects/{slug}` -> `App\Http\Controllers\Api\V1\StorefrontContentController@project`
  - `GET|HEAD api/v1/storefront/blog` -> `App\Http\Controllers\Api\V1\StorefrontBlogController@index`
  - `GET|HEAD api/v1/storefront/blog/{slug}` -> `App\Http\Controllers\Api\V1\StorefrontBlogController@show`
  - `GET|HEAD api/v1/storefront/blog/{slug}/engagement` -> `App\Http\Controllers\Api\V1\StorefrontBlogEngagementController@engagement`
  - `GET|HEAD api/v1/storefront/blog/{slug}/comments` -> `App\Http\Controllers\Api\V1\StorefrontBlogEngagementController@listComments`
  - `POST api/v1/storefront/blog/{slug}/comments` -> `App\Http\Controllers\Api\V1\StorefrontBlogEngagementController@storeComment`
  - `POST api/v1/storefront/blog/{slug}/like` -> `App\Http\Controllers\Api\V1\StorefrontBlogEngagementController@like`
  - `POST api/v1/storefront/blog/{slug}/view` -> `App\Http\Controllers\Api\V1\StorefrontBlogEngagementController@view`
  - `POST api/v1/storefront/blog/comments/{comment}/like` -> `App\Http\Controllers\Api\V1\StorefrontBlogEngagementController@likeComment`
  - `POST api/v1/storefront/blog/subscribe` -> `App\Http\Controllers\Api\V1\StorefrontBlogEngagementController@subscribe`
  - `POST api/v1/blog/articles` -> `App\Http\Controllers\Api\V1\StorefrontBlogArticleController@store`
  - `POST api/v1/storefront/checkout/quote` -> `App\Http\Controllers\Api\V1\StorefrontCheckoutController@quote`
  - `POST api/v1/storefront/checkout` -> `App\Http\Controllers\Api\V1\StorefrontCheckoutController@place`
  - `POST api/v1/storefront/checkout/payments/{payment}/finalize` -> `App\Http\Controllers\Api\V1\StorefrontCheckoutController@finalizePayment`
  - `GET|HEAD api/v1/storefront/orders/{order_number}` -> `App\Http\Controllers\Api\V1\StorefrontCheckoutController@order`
  - `POST api/v1/storefront/quote-requests` -> `App\Http\Controllers\Api\V1\StorefrontQuoteRequestController@store` (limiter `storefront-lead`, 10 a minute per visitor `client_ip`; optional multipart `attachment`, optional `X-Customer-Token`)
  - `GET api/v1/storefront/account/quote-requests` -> `App\Http\Controllers\Api\V1\StorefrontQuoteRequestController@index` (customer token)
  - `POST api/v1/storefront/account/quote-requests/{reference}/accept` -> `App\Http\Controllers\Api\V1\StorefrontQuoteRequestController@accept` (customer token, limiter `storefront-auth`)
  - `POST api/v1/storefront/reviews` -> `App\Http\Controllers\Api\V1\StorefrontReviewController@store` (limiter `storefront-review`, 5 in 10 minutes per visitor; off until `guest_reviews_enabled`)
  - `POST api/v1/storefront/orders/track` -> `App\Http\Controllers\Api\V1\StorefrontOrderTrackingController@track`
  - `GET|HEAD api/v1/storefront/orders/{order_number}/tracking` -> `App\Http\Controllers\Api\V1\StorefrontOrderTrackingController@byToken`
  - `POST api/v1/storefront/account/register` -> `App\Http\Controllers\Api\V1\StorefrontAccountAuthController@register`
  - `POST api/v1/storefront/account/login` -> `App\Http\Controllers\Api\V1\StorefrontAccountAuthController@login`
  - `POST api/v1/storefront/account/logout` -> `App\Http\Controllers\Api\V1\StorefrontAccountAuthController@logout`
  - `POST api/v1/storefront/account/otp` -> `App\Http\Controllers\Api\V1\StorefrontAccountAuthController@sendOtp`
  - `POST api/v1/storefront/account/otp/verify` -> `App\Http\Controllers\Api\V1\StorefrontAccountAuthController@verifyOtp`
  - `POST api/v1/storefront/account/password/forgot` -> `App\Http\Controllers\Api\V1\StorefrontAccountAuthController@forgotPassword`
  - `POST api/v1/storefront/account/password/reset` -> `App\Http\Controllers\Api\V1\StorefrontAccountAuthController@resetPassword`
  - `GET|HEAD api/v1/storefront/account` -> `App\Http\Controllers\Api\V1\StorefrontAccountController@show`
  - `PATCH api/v1/storefront/account/profile` -> `App\Http\Controllers\Api\V1\StorefrontAccountController@updateProfile`
  - `PUT api/v1/storefront/account/password` -> `App\Http\Controllers\Api\V1\StorefrontAccountController@updatePassword`
  - `GET|HEAD api/v1/storefront/account/orders` -> `App\Http\Controllers\Api\V1\StorefrontAccountController@orders`
  - `GET|HEAD api/v1/storefront/account/orders/{order_number}` -> `App\Http\Controllers\Api\V1\StorefrontAccountController@order`
  - `POST api/v1/storefront/account/orders/{order_number}/reorder` -> `App\Http\Controllers\Api\V1\StorefrontAccountController@reorder`
  - `POST api/v1/storefront/account/orders/{order_number}/reviews` -> `App\Http\Controllers\Api\V1\StorefrontAccountController@storeReview`
  - `GET|HEAD api/v1/storefront/account/activity` -> `App\Http\Controllers\Api\V1\StorefrontAccountController@activity`
- **Inbound Webhook Routes** (`routes/web.php`, CSRF-exempt):
  - `POST webhooks/woocommerce/{company}` (name `woocommerce.webhook`) -> `App\Http\Controllers\WooCommerceWebhookController`
  - `POST webhooks/couriers/{provider}` (name `couriers.webhook`) -> `App\Http\Controllers\CourierWebhookController`
  - `POST webhooks/zinipay/{payment}` (name `zinipay.webhook`) -> `App\Http\Controllers\ZiniPayWebhookController`
  - `POST webhooks/paystation/{payment}` (name `paystation.webhook`) -> `App\Http\Controllers\PayStationWebhookController`
  - `GET|HEAD webhooks/meta` (name `webhooks.meta.verify`) -> `App\Http\Controllers\MetaWebhookController@verify`
  - `POST webhooks/meta` (name `webhooks.meta.handle`) -> `App\Http\Controllers\MetaWebhookController@handle`
  - `POST webhooks/whatsapp-web/{channel}` (name `webhooks.whatsapp-web.handle`) -> `App\Http\Controllers\WhatsAppWebWebhookController@handle`
  - `POST webhooks/whatsapp-web/{channel}/media` (name `webhooks.whatsapp-web.media`) -> `App\Http\Controllers\WhatsAppWebWebhookController@media`
  - `POST webhooks/mobile-crash-reports` (name `mobile-crash-reports.store`) -> `App\Http\Controllers\MobileCrashReportController@store`

## Data
- `company_api_keys`: External credentials table. Columns: `id`, `company_id`, `label`, `scope` (`website`, `sync`), `key_prefix`, `key_hash`, `last_used_at`, `revoked_at`, `created_by`, `created_at`, `updated_at`.
- `storefront_settings`: Next.js site flag and API configuration. Key integration columns: `id`, `company_id`, `site_type` (`blade`, `nextjs`), `nextjs_site_enabled`, `nextjs_site_domain`, `nextjs_site_domain_verified`, `website_api_credentials`, `woocommerce_base_url`, `woocommerce_credentials`, `online_payment_enabled`, `online_payment_gateway`, `payment_credentials`, `is_published`, `created_at`, `updated_at`.
- `orders`: Shared sales order table populated by external API submissions and WooCommerce webhooks. Key integration columns: `id`, `company_id`, `order_number`, `source`, `external_reference`, `status` (`pending`, `processing`, `completed`, `cancelled`), `delivery_status`, `total_amount`, `created_at`, `updated_at`.

## Rules that matter
- **Bearer Key Tenant Binding**: All `/api/v1/*` requests must provide an `Authorization: Bearer <key>` header. `ResolveCompanyFromApiKey` extracts the key, matches it against `company_api_keys.key_hash`, and binds that company into `CompanyContext`. If the key is invalid or inactive, the request is rejected with 401 Unauthorized. Enforced by `app/Http/Middleware/ResolveCompanyFromApiKey.php`.
- **Headless Mode Gate**: Next.js endpoints under `/api/v1/storefront/*` are strictly blocked with 403 Forbidden unless the tenant has configured a `nextjs` site record in `StorefrontSetting` via `EnsureNextjsSiteEnabled`. Enforced by `app/Http/Middleware/EnsureNextjsSiteEnabled.php`.
- **Server-to-Server Rate Limiting**: The Next.js storefront API uses rate limiting grouped by API key (`throttle:storefront-api`), rather than by client IP address, because all requests originate from the same Next.js server node. Enforced by `routes/api.php` and `app/Providers/AppServiceProvider.php`.
- **Webhook Loop Suppression**: When products or orders are updated from an external source (e.g. `PATCH /api/v1/products/{sku}` or WooCommerce sync), `$model->suppressWebsiteWebhook = true` or `Order::$suppressWooCommercePush = true` is set before saving to prevent echoing the update back out in an endless loop. Enforced by `app/Models/Product.php`, `app/Models/Order.php`, and `app/Services/WooCommerceOrderSyncService.php`.
- **CSRF Exclusion for Public Webhooks**: All carrier and payment webhook endpoints are explicitly listed in `bootstrap/app.php`'s `validateCsrfTokens(except: [...])` array so external servers can post payloads without session cookies. Enforced by `bootstrap/app.php`.
- **Legacy IMS Sync Retirement**: The legacy IMS sync API (`/api/v1/sync/*`) was permanently decommissioned on 2026-10-19; all legacy sync endpoints return 404. Documented in `routes/api.php`.

## Links to other modules
- **core-platform.md**: Bearer key authentication initializes `CompanyContext` to ensure tenant data isolation.
- **catalog-inventory.md**: Next.js API endpoints and WooCommerce sync read and update catalog records in `Product` and `Category`.
- **sales-orders-couriers.md**: API order submissions create records in `Order`, which flow into courier booking workflows.
- **storefront-blade.md**: Shares checkout pricing logic (`StorefrontCheckoutService`) and payment drivers (`PayStationClient`, `ZiniPayClient`).
- **crm-messaging.md**: Website leads posted to `/api/v1/leads` create CRM lead records.

## Related docs
- `docs/api/storefront-api.md` — API documentation for headless Next.js storefront developers.
- `docs/api/website-integration.md` — Integration guide for connecting external corporate websites.
- `docs/api/website-integration.openapi.yaml` — OpenAPI 3.0 contract definition for external website APIs.
- `docs/api/website-mapping-tasneem-noor.md` — Field mapping documentation for specific external sites.
- `docs/api/staging-setup.md` — Instructions for configuring sandbox and staging API keys.
- `09_DASHBOARD_WOOCOMMERCE_SECURITY_PLAN.md` — WooCommerce webhook authentication and error isolation architecture.
