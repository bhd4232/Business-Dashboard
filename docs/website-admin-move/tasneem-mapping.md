# Tasneem Knit website → ERP: where every model and field goes

Step 2a of [`PLAN.md`](PLAN.md), written 2026-12-11. Source: [`tasneem-inventory.md`](tasneem-inventory.md) (the
website's Prisma schema and hardcoded content) and the website's `scripts/export-for-erp.ts` export. The ERP company is
**Tasneem Knit Industry**; its Next.js site is the company's Next.js row in Storefront Settings (`site_type = nextjs`).
The importer (`tasneem:import`, step 2b) follows this file. **new** = built in step 2a; everything else already existed.

API shapes: [`../api/storefront-api.md`](../api/storefront-api.md).

## Machine → `Product` (+ `ProductSpec`)

| Website field | ERP | Notes |
| --- | --- | --- |
| `id` (admin slug) | `products.slug` | keep the slug so old links still work |
| `name`, `name_bn` | `name`, `translations.name.bn` | |
| `brand` | `brand` | filter: `GET /products?brand=` **new** |
| `erpItemCode` | `sku` | |
| `price` | `price`; `show_price` off when the website had no price | |
| `stockQuantity` | the stock ledger (an opening movement), never a column | |
| `status` published / draft | `is_active` | |
| `category` | `category_id` (category matched by slug) | |
| `mainCategory`, `subCategory` | category `parent_id` **new** (one level) | `GET /products?category=<parent>` also returns the child categories' products **new** |
| `availability` in-stock / contact-for-availability / out-of-stock | `availability_mode` `in_stock` / `on_request` / `out_of_stock` **new mode** | a pinned label: the machine stays listed with no stock |
| `images[]` | `image` (first) + `gallery_images` | |
| `galleryImages[].alt_en/alt_bn`, `isPrimary` | dropped (the first picture is the primary one) | owner question 6 |
| `description`, `description_bn` | `description`, `translations.description.bn` | |
| `features[]`, `features_bn[]` | appended to the description as a list | |
| `seoTitle_en/bn`, `seoDesc_en/bn` | `meta_title`, `meta_description` (+ Bangla) | |
| `ogImage` | not moved (the product picture is used) | |
| `manufacturer`, `machineType`, `cylinderDiameter`, `gauge`, `feeders`, `numberOfSystems`, `machineSpeed`, `fabricType`(+bn), `productionCapacity`, `application[]`(+bn), `powerRequirement`, `dimensions`, `weight`, `origin`, `warranty` | specification rows (`product_specs`) with the fixed English labels of `App\Support\StorefrontApi\MachineSpecLabels` **new** (Manufacturer, Machine type, Cylinder diameter, Gauge, Feeders, Number of systems, Machine speed, Fabric type, Production capacity, Application, Power requirement, Dimensions, Weight, Country of origin, Warranty) | no new product columns: the website filters with `spec[Gauge]=24G` and reads every row with `include=specs` **new**. `application[]` is one row, the items joined by a line break. Bangla values go in the row's Bangla value; the website prints its own Bangla label for each English label. |
| `erpLastSyncedAt` | dropped | |

## Category → `Category`

| Website | ERP |
| --- | --- |
| `slug`, `name`(+bn), `description`(+bn), `icon` | `slug`, `name`, `description` (+ Bangla), `icon` |
| static `typicalGauge` | `key_fact` **new** (translatable) |
| static `commonApplications[]` | `tags` **new** (comma list, translatable) |
| main / sub category | `parent_id` **new** |

## BlogPost → `StorefrontBlogPost`

`title_en/bn`, `slug_en`, `excerpt`, `body` (Markdown), `cover_image`, `tags`, `seo_title/desc`, `status`,
`published_at`, `author` → `title`, `slug`, `excerpt`, `content`, `cover_image`, `tags`, `meta_title`,
`meta_description`, `is_published`, `published_at`, `author_name` (+ Bangla in `translations`). `slug_bn` and
`category` are not moved (owner question 7). The publish API (`BLOG_PUBLISH_API_KEY`) maps to the ERP's
`POST /api/v1/blog/articles`.

## Quote → `Lead` + `LeadItem` (+ `leads.request_details`)

| Website | ERP |
| --- | --- |
| `id` `TK-QUOTE-…` | `external_reference` (the ERP gives its own `Q-` reference) |
| `name`, `company`, `phoneOrWhatsApp`, `email` | `name`, `company_name`, `phone`, `email` |
| `machineId`/`machineName`, `quantity` | one `LeadItem` (`product_id` by slug, `name`, `quantity`) |
| `machineType`, `gauge`, `cylinderDiameter`, `feederCount`, `productionTarget`, `preferredBrand`, `deliveryRequirement` | `request_details` `[{label, value}]` **new** (the form's own labels) |
| `message`, `adminNotes` | `note` / an activity line |
| `status` new / contacted / quoted / closed | `new` / `contacted` / `quoted` / `won` or `lost` — owner question 3 |
| `whatsappUrl`, `erp*` | dropped |
| `GET /api/quote/track?id=&phone=` | `POST /quote-requests/track` **new** (reference or external reference + phone) |

## Customer → `Customer` (storefront accounts)

Name, company, e-mail, phone, address, district, notes move to the ERP customer. The website's **e-mail-only accounts
that staff approve** are not built: the ERP's customer accounts are tied to the phone number (password plus one-time codes, `CustomerAccountService`) and have no approval step. Owner
question 1; no approval rule was invented.

## The rest

| Website | ERP |
| --- | --- |
| GalleryItem (type image/video, file, thumbnail, title, description, location, installedDate, relatedCategory, published, sortOrder) | `StorefrontProject`: `media_type` **new**, `video_path` / `video_url` **new**, `thumbnail` **new**, `category_id` **new**, `title`, `summary`, `location`, `completion_date`, `is_active`, `sort_order` |
| RedirectRule + the 21 hardcoded redirects in `proxy.ts` | `StorefrontRedirect` **new** (company-level), `GET /redirects` **new** |
| VerifiedReview (+ Bangla fields, gallery ≤12, video) | `StorefrontCaseStudy` **new** ("Verified reviews"), `GET /case-studies`, `/case-studies/{slug}` **new**; pending / approved / rejected kept |
| Review (name, company, rating, message, status) | `StorefrontTestimonial` with `rating` **new** and `source` = visitor **new**; pending = inactive; `POST /testimonials` **new** |
| PortalSettings (dr, drCheckedAt, contacts, isOpen) | Next.js row: `portal_*` fields **new** |
| PortalRequest | `StorefrontPortalRequest` **new**, `GET /portal`, `POST /portal/requests` **new** |
| `COMPANY_INFO.name`, owner | company name; `legal_name` **new** |
| taglines | `tagline` (+ Bangla) |
| 3 offices en/bn | `offices` **new** (key, name, title, address, short address, map link; Bangla) |
| BIN / ETIN / trade licence | `registration_details` **new** |
| phones, WhatsApp, hours | `contact_lines`, `whatsapp_number`, `contact_hours` |
| e-mails | `contact_email` + `contact_emails` **new** (labelled) |
| socials | `social_links` (Facebook, Instagram, YouTube, TikTok, X, LinkedIn, WhatsApp) — Trustpilot has no platform: owner question 5 |
| map | `google_maps_url`, `google_maps_embed_url` **new**, `geo_latitude` / `geo_longitude` **new** |
| `lib/management.ts` | `StorefrontTeamMember` **new**, `GET /team` **new** |
| `lib/faq-data.ts`, site-content FAQ | `StorefrontFaq` |
| Why Tasneem / Industries (local-only screens) | `StorefrontStat`, `process_steps`, `about_*` where they fit; otherwise left in website code |
| `lib/portal-content.ts`, dictionaries, district pages, SEO landing pages, Chinese pages | stay in the website code for now |
| UploadedFile | dropped (files are moved to the company's public storage by the importer) |
| ErpWebhookLog | dropped (the website no longer receives ERP pushes for its own data) |
| Admin | ERP staff users and roles |
| Affiliate | **not built** — owner decision pending (see PLAN.md) |

## Owner questions — answered from the website code (2026-12-12)

The owner asked to answer these from the two website repositories instead of asking. What the code shows, and what
follows (repository paths are of `bhd4232/tasneemknittingweb` `main` at `2b3b780` unless said otherwise):

1. **Customer accounts:** the website uses e-mail + password, an e-mail check link, and staff approval
   (`app/api/auth/register/route.ts`, `app/api/auth/login/route.ts`: states NEITHER_DONE, EMAIL_NOT_VERIFIED,
   PENDING_APPROVAL, ACCOUNT_REJECTED). So the website's way is kept: e-mail accounts that staff approve. Not built
   yet (a separate task); the import already moves only approved + verified accounts.
2. **Affiliates:** on Tasneem the program is a sign-up form, a code lookup and hand-kept records (`app/affiliate`,
   `app/api/affiliates/route.ts`, the admin's "Record a closed referral deal"); the `?ref=` link is never counted.
   The table is shared by both brands, and the owner dropped affiliates for Noor Solar on 2026-11-22. Still open: one
   word from the owner (drop for Tasneem too?). Nothing is imported meanwhile (counted).
3. **Quote status `closed`:** the admin describes it as "Deal finalized, LC issued, or inquiry resolved" and the
   buyer sees "Completed / Closed" (`app/admin/quotes/page.tsx`, `app/account/quotes/page.tsx`). It means both, per
   request, so the import keeps asking per row (won or lost) in the review file, as built.
4. **Machine price:** a machine with a price shows it; one without shows "Quote Upon Request (CFR Chattogram)"
   (`app/machines/[category]/[id]/page.tsx`, `components/machines/MachineCard.tsx`). The import already sets
   `show_price` = price > 0. No change.
5. **Trustpilot:** the website shows the link on its review pages, a badge and a banner (18 places;
   `lib/constants.ts` `trustpilotUrl`). Done: Trustpilot is a social platform in the ERP and the import brings the link.
6. **Picture alt texts:** the website shows only `alt_en`, falling back to "<machine name> photo N"; `alt_bn` was
   generated from the name and never shown (`components/machines/MachineGallery.tsx`,
   `components/admin/products/MachineForm.tsx`). Using the product name, as the ERP does, is the same. No change.
7. **Blog:** the Bangla address is a live link (the Bangla blog list links `/blog/<slug_bn>`,
   `components/blog/BlogListClient.tsx`). Done: each becomes an active 301 to the post. The category is shown (list
   filter, post page, related posts); the ERP blog has no category yet, so it is still counted, not kept.
8. **Guest-post e-mail:** the website sends the alert only to the portal's contact e-mail (`app/api/portal/route.ts`).
   The ERP does the same. No change.

Noor Solar (`bhd4232/noorsolarweb`, `feature/erp-backend-v2` at `d54c3e7`):

- **Stock at zero in "follow the stock" mode:** the website showed "On request" ("B2B: still orderable",
  `src/lib/inventory.ts` `AUTO_EMPTY_STATUS`). Done: a Next.js site setting "Show sold-out products as On request"
  (off by default, so zamzamint.com keeps hiding sold-out products); the Noor import turns it on once.
- **"Website sales" and Orders:** the website's SALES role sees customers (`src/lib/mobile/permissions.ts`); in the
  ERP customers sit under `sales.view`, which also opens Orders. The stock desk's sale is only a stock movement, so
  the role needs no Orders; a customers-only permission would need a new module. Kept as it is for now.
