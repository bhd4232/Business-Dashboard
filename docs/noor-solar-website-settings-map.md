# Noor Solar website: where every old setting lives in the ERP

Owner decision (2026-11-17..19): the Noor Solar website (noorsolaren.com, repo `bhd4232/noorsolarweb`) keeps its Next.js frontend and its design, and stops having its own backend (its own database and `/admin`). The ERP becomes the backend, **every setting of the old backend must exist in the ERP**, and **Bangla and English are separate fields**.

This file lists each old setting, where it is now, and what is still open. It is the mapping the data import (step 6) and the frontend wiring (step 7) follow. Last checked: 2026-11-22 (step 5a added).

Language rule everywhere: the English text is the base column (or the item's own field); the Bangla text is `translations.<field>.bn` (`App\Models\Concerns\HasTranslations`; inside a JSON list item the item carries its own `translations`). The website asks with `?lang=bn` or `?lang=en`; a missing Bangla text falls back to the English one, never to a blank.

## 1. The old `site_config` setting (one JSON value)

Admin: **Site → Storefront Settings → the Next.js site row**. API: `GET /api/v1/storefront/site`.

| Old key | In the ERP | Tab / field | API (`/site`) | Status |
| --- | --- | --- | --- | --- |
| `companyName` | the company's name | Company | `company.name` | existed |
| `tagline` / `taglineBn` | `tagline` (+ Bangla) | Website Content → Company details | `content.tagline` | **new (step 2)** |
| `description` / `descriptionBn` | `meta_description` (+ Bangla) | Navigation & SEO | `seo.meta_description` | existed |
| `phone`, `phoneDisplay` | `phone_number` | Publishing | `contact.phone_number`, `contact.phone_display` | existed; the printed form is made by `PhoneDisplay` (**step 2**) |
| `whatsapp`, `whatsappDisplay` | `whatsapp_number` | Publishing | `contact.whatsapp_number`, `contact.whatsapp_display` | existed; printed form added (**step 2**) |
| `email` | `contact_email` | Publishing | `contact.email` | existed |
| `address` / `addressBn` | `contact_address` (+ Bangla) | Website Content → Company details | `contact.address` | **new (step 2)** |
| `hours` / `hoursBn` | `contact_hours` (+ Bangla) | Publishing | `contact.hours` | existed; Bangla version added (**step 2**) |
| `CONTACT_LINES` (in code: Sales Desk, Owner, each with a call and a WhatsApp number) | `contact_lines` (label + Bangla, call number, WhatsApp number) | Website Content → Company details → Phone lines | `contact.lines` | **new (step 2)** |
| `heroHeadline` / `Bn` | `hero_heading` (+ Bangla) | Homepage → Homepage Content | `hero.heading` | existed |
| `heroSubheadline` / `Bn` | `hero_subheading` (+ Bangla) | same | `hero.subheading` | existed |
| `heroPrimaryCta` / `Bn` | `hero_cta_label` (+ Bangla) | same | `hero.cta_label` | existed |
| `heroSecondaryCta` / `Bn` | `hero_secondary_cta_label` (+ Bangla) | same | `hero.secondary_cta_label` | **new (step 2)** |
| `processHeadline` / `Bn`, `processSubheadline` / `Bn` | `process_headline`, `process_subheadline` (+ Bangla) | Website Content → How it works | `content.process.headline`, `.subheadline` | **new (step 2)** |
| `processSteps[]` (`title`, `desc`, `titleBn`, `descBn`) | `process_steps` (`title`, `description`, each with its Bangla text) | same | `content.process.steps[]` `{title, description}` | **new (step 2)** |
| `closingCtaHeadline` / `Bn`, `closingCtaSubheadline` / `Bn` | `closing_cta_headline`, `closing_cta_subheadline` (+ Bangla) | Website Content → Closing call to action | `content.closing_cta.headline`, `.subheadline` | **new (step 2)** |
| `aboutHeadline` / `Bn`, `aboutBody` / `Bn` | `about_headline`, `about_body` (+ Bangla) | Website Content → About us | `content.about.headline`, `.body` | **new (step 2)** |
| `businessPhotos` (9 named photos) | `business_photos` (slots in `StorefrontSetting::BUSINESS_PHOTO_SLOTS`) | Website Content → Business photos | `content.photos.<slot>` (absolute link) | **new (step 2)** |
| `googleBusinessProfile`, `googleReviewUrl`, `googleMapsUrl`, `googlePlaceId` | `google_business_profile_url`, `google_review_url`, `google_maps_url`, `google_place_id` | Website Content → Google business | `content.google.*` | **new (step 2)** |
| `socials` (facebook, linkedin, youtube, twitter) | `social_links` (platform + link) | Navigation & SEO | `social_links[]` | existed (X is the old `twitter`) |
| `faq[]` (question, answer, each with its Bangla text) | the FAQ list (`storefront_faqs`) | Site → Website content → FAQ | `GET /faqs` | **new (step 5a)** |

Photo slot names: `warehouse`, `pallet_stock`, `container_unloading`, `delivery`, `inverter_inventory`, `battery_racks`, `product_inspection`, `team`, `completed_projects` (old keys in camelCase).

## 2. Other keys of the old `SiteSetting` table

| Old key | In the ERP | Status |
| --- | --- | --- |
| `reviews.publicEnabled` | `guest_reviews_enabled` (Publishing) | done (step 4b) |
| `quote_sla_hours` (hours before a quotation counts as late) | not built yet | **wanted (owner, 2026-11-22)**, see section 4a |
| affiliate keys (`/api/affiliates`) | none | dropped (owner decision) |

## 3. Product page wording that was in the website's code

`product-warranty.ts` printed three fixed sentences (who backs the warranty, what Noor Solar does locally, how to claim) with the company's email and WhatsApp number inside the text. They are now settings (Website Content → Warranty and support statements), `content.warranty.manufacturer`, `.support`, `.claim`. The website prints them only for a product that has warranty details.

`product-identity.ts` and `product-logistics.ts` read **specification rows by label** ("Manufacturer", "Series", "Country of origin", "Units per pallet", "20ft container" …). They need no setting: the ERP's specification table (step 3) sends those rows, and the website keeps reading them by label. The old label spellings, English and Bangla, are in those two files.

## 4. Products (step 3, done)

| Old field | In the ERP |
| --- | --- |
| `model` | `model_number` |
| `stockStatus` IN_STOCK / INCOMING / ON_REQUEST / OUT_OF_STOCK | `availability_mode` `in_stock` / `incoming` / `on_request` / `out_of_stock` (`auto` follows the stock) |
| `websiteStockMode` AUTO / MANUAL / PINNED | AUTO → `availability_mode` `auto_on_request` (follow the stock, "On request" when empty); MANUAL and PINNED → the label above |
| `stockQty`, `StockMovement` (IN / SALE / RETURN / ADJUST) | `products.stock` through ERP stock movements (purchase / sale / return / adjustment; the ledger is imported, a gap becomes an opening or adjustment movement) |
| `stockUnit`, `lowStockAt`, `costPriceBdt` | `unit`, `reorder_level`, `cost_price` |
| `QuoteRequest.lastContactAt/By`, `contactAttempts`, `followUpAt`, `followUpNotified` | `leads.last_contacted_at/by`, `contact_attempts`, `next_follow_up_at`, `follow_up_reminded_at`; the lead page's *Record contact* |
| `ContactLog` | lead history lines (an e-mail that was sent is not copied: the history has it) |
| `FormLead` (unsubmitted forms) | `website_form_captures` (CRM → *Unfinished forms*); the website posts to `POST /form-captures` |
| `leadTime` / `leadTimeBn` | `lead_time` (+ Bangla) |
| `showPrice` (default **off** in the old site, default **on** in the ERP) | `show_price` — the import must set it explicitly for every product |
| `shortDescription`, `description`, `metaTitle`, `metaDescription` (+ Bn) | `short_description`, `description`, `meta_title`, `meta_description` (+ Bangla) |
| `specs[]` (label, value, + Bn) | `product_specs` |
| `datasheetUrl` (a URL, or a JSON of six document links: datasheet, warranty, certificate, manual, testReport, packingSheet) | `product_documents`, kinds `datasheet`, `warranty`, `certificate`, `manual`, `test_report`, `packing_sheet`. The old values are links (often to `/uploads/...`); the import downloads each file into the company's public storage |
| `images[]` (url, alt, altBn) | `image` + `gallery_images` (no alt text per image: the website uses the product name) |
| `moq` / `moqBn` (text such as "31 pcs (1 Pallet)") | `moq_text` (+ Bangla), word for word; and the ERP's numeric `moq` when the text is a plain quantity ("10 pcs"), else the number stays empty and the import lists it |
| `priceBdt` | `price` / `sale_price` |
| `isFeatured`, `sortOrder`, `isDemo`, `erpProductId`, `erpSyncedAt` | not moved (see `UPDATE_NOTES.md`, 2026-11-22) |

## 4a. Quotes and customer accounts: what the owner decided (2026-11-22)

Answers to the open questions of step 4. Nothing here is built yet unless marked. **Built in step 4c (2026-11-23):** the customer's *Accept quotation* button and the tracking status on the customer's page (rows below). **Already in the ERP before this move** (checked in the code, nothing to build): assigning a lead to a staff member and its filter, the activity timeline with notes (Lead → Activities), the page and campaign fields (`source_page`, `utm_*`, shown under *Website request*), and the first-response clock (Needs attention keeps `opened_at`, `due_at` and `first_response_at` of every website lead, with an *overdue* filter and badge; the target is the company's *Reply target for handed-over chats (minutes)* in the messaging AI settings (Integrations page), which takes the place of the old `quote_sla_hours`). **Built in step 4d (2026-11-23):** the e-mail alerts, the CSV export and the first-response time on the lead page (rows below). Nothing from the owner's list of step 4 is left unbuilt except what the import (step 6) and the website (step 7) do.

| Question | Decision |
| --- | --- |
| Old quote status → ERP status | `CLOSED` becomes **lost**; `SPAM` goes to **Trash** (restorable). **Done in the import (step 6c).** |
| Customer registration | The ERP's rule stays: a **phone number is required**. **Decided in the import (step 6c):** an old account with only an e-mail is **not** moved (it is listed, and the person registers again with a phone); the old requests of that person still come in. A phone that already belongs to a customer here is never taken over by an old account. |
| First-response time (`quote_sla_hours`) | **Wanted. Already in the ERP; shown on the lead page since step 4d.** Needs attention measures it for every website request and flags the late ones; the lead page now shows *First response* (when staff first answered) and *Answer due by* (red while unanswered and late); the CSV carries both. |
| Customer "Accept quotation" button | **Wanted. Built (step 4c).** `POST /account/quote-requests/{reference}/accept`: the signed-in customer accepts the newest sent, still-valid quotation of their own request; the quotation becomes *Accepted*, the timeline gets a line and CRM staff get a bell notification. It does not make the lead *won*: staff convert the accepted quotation to an order, which wins the lead (the old site marked WON at once). |
| Customer download link for their own uploaded file | **Not wanted for now** (not chosen). The staff download route already exists. |
| E-mail alerts | **Wanted. Built (step 4d).** The customer's acknowledgment is an Email Template (CRM → Emails → Email Templates → *Quotation emails*): like the order emails, **nothing is mailed until the owner writes it** (the *Use suggested wording* button fills a short text), and it is skipped when the buyer left no e-mail address. Staff get an e-mail at up to five addresses the owner lists on the Next.js site row in Storefront Settings (*Email addresses told about a new quotation request*); empty means no staff e-mail. Both go through the company's own e-mail account and show in the Email Log; CRM staff also get the notification in the bell. |
| Assign a quote to a staff member, internal note and activity timeline | **Wanted.** To be mapped onto the ERP lead's own fields when it is built. |
| CSV export of quotes and customers | **Wanted. Built (step 4d).** Quotes: the **Export website requests (CSV)** button on the Leads list (columns of the old export plus assignee, first response, quotation; spreadsheet-formula safe). Customers: the Customers list already had **Export CSV** (name, phone, e-mail, type, source, opening balance, active, address); nothing changed there. |
| UTM source / medium / campaign and the page the quote was sent from | **Wanted.** Stored with the quote and sent by the website. |
| Quote tracking on the customer's page (production / shipment status, tracking number) | **Wanted. Built (step 4c).** Each request in `GET /account/quote-requests` carries `quotation` (lines, total, validity, signed view link) and, once staff made an order from it, `tracking` (order stage, delivery status, courier tracking id). The old `erpTrackingStatus` / `trackingNumber` fields go away with the ERP sync. The ERP's order stages are confirmed, processing, shipping, delivered, completed, cancelled, returned, refunded; there is no separate "production" stage, so *processing* is what the website shows for it. |
| Daily blog auto-publish (GitHub workflow posting `articles/queue/*.json` with a secret) | **Kept, moved to the ERP** with step 5c: a secured endpoint creates the post; the 20 queued articles are imported as **drafts** for the owner to publish. The old `/api/cron/publish-blog` is removed at cutover. |
| Docker commit `a9d36da` of the website repository | **Stays on its feature branch**; not pushed to `main` until the owner says so. |

Dropped with the cutover because the ERP is now the backend: `ErpSyncLog`, `/api/sync-catalog`, `/api/erp/*`, the old admin users page, and the `UploadedFile` table (files are copied into the company's storage by the import).

## 5. The content lists (steps 5a, 5b and 5c done) and the wiring (step 7)

Admin: **Site → Website content**. API: one read-only list each (`docs/api/storefront-api.md`). Every row belongs to a company, has *Active* and *Sort order*, goes to Trash on delete, and refreshes the website when it is saved. The English text is the base column; the Bangla text is `translations.<field>.bn`.

| Old table / field | In the ERP | API | Status |
| --- | --- | --- | --- |
| `Testimonial`: `quote`, `authorName`, `authorRole`, `company` (+ `Bn` of each), `photo`, `sortOrder`, `isActive` | `storefront_testimonials`: `quote`, `author_name`, `author_role`, `author_company` (+ Bangla), `photo`, `sort_order`, `is_active` | `GET /testimonials` | **step 5a** |
| `FaqItem`: `question`, `answer` (+ `Bn`), `sortOrder`, `isActive` | `storefront_faqs` | `GET /faqs` | **step 5a** |
| `Stat`: `label`, `description` (+ `Bn`), `value`, `prefix`, `suffix`, `sortOrder`, `isActive` | `storefront_stats` (`value` decimal; prefix and suffix are symbols, not translated) | `GET /stats` | **step 5a** |
| `Certification`: `name`, `issuer`, `description` (+ `Bn`), `image`, `sortOrder`, `isActive` | `storefront_certifications` | `GET /certifications` | **step 5a** |
| `Partner`: `name`, `logo`, `url`, `sortOrder`, `isActive` (no Bangla columns in the old table either) | `storefront_partners` | `GET /partners` | **step 5a** |
| `isSample` (all five) | not moved: see "Seed and sample rows" below | – | decision for step 6 |
| `Project`: `slug`, `title`, `clientName`, `location`, `projectType`, `productsSupplied`, `capacity`, `summary` (+ `Bn` of each), `completionDate` (text, no `Bn`), `image`, `sortOrder`, `isPublished` | `storefront_projects`: `slug`, `title`, `client_name`, `location`, `project_type`, `products_supplied`, `capacity`, `summary` (+ Bangla), `completion_date`, `image`, `sort_order`, `is_active` (`isPublished` becomes **Active**) | `GET /projects`, `GET /projects/{slug}` | **step 5b** |
| `BlogPost.likesCount`, `viewsCount`, `status` SCHEDULED; `BlogComment`; `BlogSubscriber` | `storefront_blog_posts.likes_count`, `views_count`; a published post with a future date is scheduled; `storefront_blog_comments` (Blog comments screen); `storefront_blog_subscribers` (Newsletter subscribers screen); API: *What visitors do with the blog* |
| `BlogPost`: `slug`, `title`, `excerpt`, `content`, `coverAlt`, `tags`, `metaTitle`, `metaDescription` (+ `Bn` of each), `authorName`, `coverImage`, `status` DRAFT / PUBLISHED, `publishedAt` | `storefront_blog_posts`: `slug`, `title`, `excerpt`, `content` (Markdown), `cover_alt`, `tags` (comma separated), `meta_title`, `meta_description` (+ Bangla), `author_name`, `cover_image`, `is_published`, `published_at` | `GET /blog`, `GET /blog/{slug}`, `POST /api/v1/blog/articles` | **step 5c** |

**Blog notes for the import (step 6).** `content` is Markdown in the old table and stays Markdown (the website's own `MarkdownRenderer` keeps rendering it). `status` PUBLISHED becomes `is_published` on and DRAFT off; `publishedAt` is kept. The old `coverImage` is a path such as `/uploads/blog/...`, so the import copies the file into the company's storage; any other row column (`isSample`) is not moved. The old seed file `prisma/seed-blog.ts` holds 14 sample posts that the website shows when the table is empty: the import reads only database rows and never copies that built-in fallback. **The 20 files of `articles/queue/` are most likely live already:** the old workflow posts every file of that folder on each push to `main` and skips a slug that exists (409), so those articles are probably in the database as PUBLISHED. The import therefore reads the database first, and a queue file is brought in as a **draft** only when its slug is not in the database. The old admin's inline picture upload in the article text is not built in the ERP (see `docs/api/storefront-api.md` §8).

**Blog auto-publish.** The old `/api/cron/publish-blog` (header `x-blog-publish-secret`) is replaced by `POST /api/v1/blog/articles` with a "Blog publishing" API key. At the cutover (step 9) the workflow `.github/workflows/daily-publish.yml` of the website repository changes its `PUBLISH_URL` and sends `Authorization: Bearer <key>` instead of the secret header; the article files stay as they are. Until then the old endpoint keeps working.

**Project columns that are not moved.** The old `Project` table also has `gallery` (a JSON list of pictures) and `clientLogo`. The old admin form has no field for either, no page of the website reads them, and the seed leaves them empty, so the ERP does not have them. The import (step 6) lists any row where one of them holds a value, so nothing is lost without the owner seeing it. `projectType` and `capacity` are free text in the old admin ("Industrial Rooftop", "350 kWp + 600 kWh"), not a fixed list, and stay free text. The old `slug` was unique over the whole table; in the ERP it is unique per company, and a project in Trash keeps its slug.

**Seed and sample rows (decision for the import, step 6).** The old site's seed file `prisma/seed-content.ts` holds FAQs, three figures (250+ projects, 180+ clients, 99% accuracy), one certificate, seven partners and testimonials with named customers, and the website shows them as a fallback when a table is empty. Every seed row is flagged `isSample: false` in that file, and the old admin sets `isSample: false` on every save, so the flag cannot tell a real row from a seed row. Whether those figures and customer quotes are true is for the owner to say, and the ERP never invents business content. So the import will never copy the website's built-in fallback, will read only the rows of the database, will list every row in the dry-run (with its flag), and will write nothing until the owner has confirmed the list. A row the owner has not confirmed is not imported.

**Import status (step 6a, 2026-11-24):** `php artisan noorsolar:import` reads an export folder written by the website's `scripts/export-for-erp.ts` and brings in the five short lists (only the rows the owner confirms), projects and blog as described above. **Step 6b (2026-11-24):** categories, products (with pictures, specification rows and documents, section 4) and product reviews; quotation requests, accounts and settings follow in 6c. **Step 6c (2026-11-25):** customer accounts (with their old passwords) and quotation requests (items, history, files, first-response time) as in section 4a, and the site settings of sections 1 and 2 (only empty fields of the Next.js row are filled; the phone lines that were in the website's code are entered by hand). Runbook: `docs/noor-solar-import.md`.

Customer accounts (`User`, password reset, email verification) follow the ERP's own sign-in. Quotations, quotation items and files, and product reviews are done (step 4a / 4b).

**Website wiring status (step 7a, 2026-11-25).** The website repository now reads the ERP for everything in sections 1, 2, 4 and 5 (site settings, products and categories, the five lists, projects, the blog, a product's approved reviews and the visitors-can-review switch); `docs/erp-backend.md` of that repository says how. Two small additions to the ERP API were needed: `GET /site` → `features.guest_reviews_enabled`, and `has_bangla` on every blog card. **Step 7b (2026-11-25):** the quote form, customer sign-in (a phone or an e-mail, SMS code on sign-up and password reset, no e-mail verification), the account pages (requests, quotation, tracking, accepting a quotation, profile) and visitor review submission now go through the storefront API; the website keeps no password or user table. **Step 7c (2026-11-25):** the website's `daily-publish.yml` posts the queued articles to `POST /api/v1/blog/articles` with a *Blog publishing* key (secrets `ERP_BLOG_PUBLISH_URL` and `ERP_BLOG_PUBLISH_KEY`; a slug the ERP has, draft or Trash, is skipped; a cover that is a website path becomes a full address), and the footer, contact page, map card and mobile WhatsApp sheet show the ERP's labelled phone lines (`contact.lines`) when any are entered (none = the website's own). What is left is the cutover (step 9): removing the old admin, database and routes. The address and phone in the website's structured data (JSON-LD), a few pages and the catalogue's WhatsApp links are still written in its code.

## 6. Left in the website on purpose

Text that sits inside the website's components and was never editable in the old admin stays in the website code as interface text: for example the labels of the stock status in the logistics box, button names, and links to third parties (Trustpilot review page, the developer credit in the footer). If the owner wants any of them editable, they become settings in a later round.
