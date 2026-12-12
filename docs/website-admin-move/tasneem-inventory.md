# Tasneem Knit website (`bhd4232/tasneemknittingweb`): admin inventory

Read from `main` at commit `2b3b780` on 2026-12-11. Next.js 16 + Prisma (MySQL), one schema `prisma/schema.prisma`, 15
models, no foreign keys. Language twins are Bangla only (`_bn` / `Bn`); Chinese text is hardcoded (`lib/zh/content.ts`,
`app/zh/*`).

## 0. Facts that change the design

1. **Several admin screens write only to the browser's localStorage** (`lib/admin/admin-store.ts`, 13 keys
   `tasneem_admin_*`), so their changes never reach the public site: Site Content (Why Tasneem, FAQ, Company Info,
   Industries), Redirects (the `RedirectRule` table is unused), Affiliates actions (approve/reject/sale/payout/delete/
   add; list comes from the API, `PATCH /api/admin/affiliates` unused), Products list + edit page read machines from
   localStorage (save and delete do call the API; status toggles / bulk actions are local), Blog edit loads from
   localStorage, Dashboard figures, Activity log, customer portal session.
2. **Staff auth:** next-auth credentials against `Admin`; `Admin.role` is never enforced; no admin-user screen
   (admins come from `/api/setup-db?secret=` or the seed).
3. **Public pages merge DB rows with hardcoded data** (machines, categories, blog, verified reviews, gallery) and fall
   back to the static data when the DB fails.

## 1. Models

| Model | Fields | Notes |
| --- | --- | --- |
| Admin | id, email unique, password (bcrypt), name?, role="Admin", avatar? | role unused |
| Machine | id (slug PK, admin-set), name, brand, manufacturer, machineType, category (= Category.slug, no FK), mainCategory?, subCategory?, cylinderDiameter?, gauge?, feeders int?, numberOfSystems int?, machineSpeed?, fabricType?, productionCapacity?, application json (string[]), powerRequirement?, dimensions?, weight?, origin, warranty?, availability (in-stock / out-of-stock / contact-for-availability), price float?, description, features json, images json (string[]), galleryImages json ({id,url,alt_en,alt_bn?,isPrimary?}[]), status (published/draft), seoTitle_en?, seoDesc_en?, ogImage?, erpItemCode? unique, stockQuantity int=0, erpLastSyncedAt? | Bangla: name_bn, fabricType_bn, application_bn, description_bn, features_bn, seoTitle_bn, seoDesc_bn |
| Category | id, slug unique, name, description?, icon? | name_bn, description_bn |
| BlogPost | id, title_en, slug_en unique, slug_bn?, cover_image?, excerpt_en?, body_en, category, tags json, seo_title_en?, seo_desc_en?, status="draft", published_at (YYYY-MM-DD string), author="Admin Staff" | title_bn, excerpt_bn, body_bn, seo_title_bn, seo_desc_bn |
| Quote | id `TK-QUOTE-XXXXXXXXXXXX`, name, company, phoneOrWhatsApp, email?, machineType, machineId?, machineName?, gauge?, cylinderDiameter?, feederCount?, productionTarget?, quantity="1", preferredBrand?, deliveryRequirement?, message?, status (new/contacted/quoted/closed), adminNotes?, whatsappUrl?, erpReferenceId?, erpSyncStatus, erpSyncError?, erpLastSyncedAt?, submittedAt | not linked to Customer |
| Customer | id, name, company, email unique, phone?, passwordHash?, status (pending/approved/rejected), isApproved, email_verified, verification_token(+expires), reset_token(+expires), address?, district?, notes? | |
| GalleryItem | id, type (image/video), file, thumbnail?, title_en, description_en?, location?, installedDate (string)?, relatedCategory?, published=true, sortOrder=0 | title_bn, description_bn; seeded from `lib/data/gallery-seed.ts` |
| RedirectRule | id, source unique, destination, permanent=true, reason? | unused |
| VerifiedReview | id, slug unique, name, role?, company?, location?, district?, machineModel?, rating=5, headline?, summary?, story?, excerpt?, personImage?, gallery json ({url,caption,tag}[] max 12), videoType? (youtube/drive/direct), videoUrl?, videoTitle?, videoThumbnail?, status="pending" | Bangla: nameBn, roleBn, companyBn, locationBn, machineModelBn, headlineBn, summaryBn, storyBn, excerptBn |
| Review | id, name, company?, rating=5, message, status="pending" | |
| UploadedFile | id, filename unique, mimeType, data (base64), size | DB copy of uploads |
| ErpWebhookLog | id, event, sku?, machineId?, httpStatus, outcome, message?, payload json? | |
| Affiliate | id, brand (tasneem/noor_solar/both), name, email unique, phone, company?, profession?, promotionChannels?, payoutMethod (bkash/nagad/bank), payoutAccount, affiliateCode unique, referralLink, status, commissionRate, totalClicks/Leads/Sales, totalEarnings/paidEarnings/pendingEarnings, notes? | owner decision pending |
| PortalSettings | id="main", dr int=9, drCheckedAt, contactPhone, contactWhatsapp, contactEmail, isOpen | guest-post portal |
| PortalRequest | id, service (backlink_exchange/guest_post/page/ad), name, email, phone, siteUrl, siteDr?, niche?, targetUrl?, anchorText?, message, status (new/reviewing/accepted/rejected), adminNotes? | |

## 2. Features

| Feature | Admin / API | Rules and side effects |
| --- | --- | --- |
| Machines | `/admin/products`, `new`, `[id]/edit` (4-step `MachineForm`); `POST/PUT/DELETE /api/admin/machines`; public `GET /api/machines?category&search`; `GET /api/sync-machines` | id, name, category required. Revalidates `/machines*`, `/`. Pushes to ERP (`PATCH /products/{sku}`). Auto-generates an AI blog post for a new/published machine. |
| Categories | `/admin/categories`; `GET/POST/PATCH/DELETE /api/admin/categories`; public `GET /api/categories` | DELETE refused (409) while machines use it. Static categories not editable. |
| Blog | `/admin/blog`, `new`, `[id]` (`BlogEditorForm`); `GET/POST/PUT/DELETE /api/admin/blog`; public `GET /api/blog` | title in one language required; defaults cover + "Technical Sourcing". Revalidates blog + sitemap. |
| External blog publishing | `POST/PUT/DELETE /api/publish/blog` (Bearer `BLOG_PUBLISH_API_KEY`) | en+bn title/slug/body/excerpt required; SEO title ≤70, desc ≤160; ≤15 tags; cover → WebP 1600px, unique; only its own posts. Doc `BLOG_PUBLISH_API.md`. |
| AI blog | `POST /api/admin/generate-machine-blog`, `/generate-keyword-blog` | DeepSeek (`DEEPSEEK_API_KEY`), bilingual, published. |
| Daily blog cron | `/api/cron/publish-blog` (secret) | one post per Dhaka day from 45 keywords (`lib/automation/blog-keywords.ts`), 09:00 Dhaka via GitHub Actions. |
| Quotes | `/admin/quotes`; `GET/PATCH {status, adminNotes}/DELETE`; public `POST /api/quote`, `GET /api/quote/track?id=&phone=` | name, company, machineType required; BD mobile `01[3-9]xxxxxxxx`; rate limits 10/15 min, 30/15 min. Upserts a Customer by email, builds a wa.me link, sends to ERP `/leads`. No email. |
| Customers | `/admin/users` approve / reject / delete | no email on approval |
| Reviews | `/admin/reviews`; public `GET` (approved) / `POST` (pending) | message ≥10, rating 1–5, spam filter |
| Verified reviews | `/admin/verified-reviews` CRUD, status, image + video upload | gallery ≤12, caption ≤200, tag ≤40; overlay 3 static entries by slug; approved only public |
| Gallery / projects | `/admin/gallery` CRUD, publish toggle, reorder | revalidates `/`, `/projects` |
| Uploads | `POST /api/upload` | images ≤15 MB (WebP in browser), mp4/webm ≤200 MB |
| Affiliates | `/admin/affiliates` (local only); public `POST /api/affiliates`, `GET ?code=` | owner decision pending |
| Guest-post portal | `/admin/guest-portal`: settings (DR 0–100, contacts, open), requests status + notes; public `GET/POST /api/portal` | honeypot, 5/15 min, backlink exchange needs `siteDr ≥ dr`; e-mails `contactEmail` |
| Site content | `/admin/site-content` (local only) | not on the public site (public text is in `lib/constants.ts`, `lib/i18n/dictionaries.ts`) |
| Redirects | `/admin/redirects` (local only) | real 301s hardcoded in `proxy.ts` (21 + locale rules) |
| ERP sync log | `/admin/erp-sync`, `GET /api/admin/erp-webhook-logs` | read only |
| ERP webhook in | `POST /api/webhooks/erp` (HMAC, `x-zamzam-signature` accepted): ping, product.created/updated/deleted/archived, inventory.updated, lead/quote.status_updated, order.status_updated | writes `ErpWebhookLog`, revalidates, downloads images |

## 3. Where the public pages read

Machines: DB + static (`lib/machines-data.ts`; 21 not in the DB per the export's static-only run). Categories: static + DB. Blog: static flagships + DB + static
(`lib/blog-data.ts`; 88 not in the DB per the export). Reviews: DB approved, static fallback. Verified reviews: static (1 per the export) + DB. Gallery: DB. Portal: DB
settings + `lib/portal-content.ts`. Everything else hardcoded.

## 4. Customer accounts

Register (name, company, email, phone, password; pending + unverified; verification e-mail; admin notice) → verify
e-mail → admin approval → login (needs both; **no cookie or token, the client keeps the e-mail in localStorage**) →
reset password (1-hour token). SMTP via `lib/mail/mailer.ts`. Pages `/account/*`.

## 5. Hardcoded public content (candidates for ERP management)

`lib/constants.ts` (`COMPANY_INFO`: name, owner, taglines, 3 offices en/bn, phones, WhatsApp, e-mails, socials,
BIN/ETIN/trade licence, hours), `lib/management.ts` (team), `lib/faq-data.ts`, `lib/i18n/dictionaries.ts`,
`lib/portal-content.ts`, `lib/locations-data.ts` (12 district pages), `lib/textile-companies-data.ts`,
`lib/support-knowledge.ts`, `lib/zh/content.ts`, `lib/data/verifiedCustomerReviews.ts`, `lib/data/gallery-seed.ts`,
`lib/automation/blog-keywords.ts`, `lib/seo/metadata-helper.ts`, ~60 SEO landing pages in `app/*`.

## 6. Environment

`DATABASE_URL`, `NEXTAUTH_SECRET`, `NEXTAUTH_URL`/`APP_URL`, `ADMIN_*`, `SETUP_SECRET`, `SMTP_*`, `ERP_BASE_URL`,
`ERP_API_KEY`, `ERP_WEBHOOK_SECRET`, `DEEPSEEK_*`, `BLOG_PUBLISH_API_KEY`, `BLOG_AUTOMATION_SECRET`, `UPLOADS_DIR`.

## 7. Export (step 2c part 1, 2026-12-11)

`scripts/export-for-erp.ts` on `feature/erp-backend` (format: `docs/erp-export-format.md` in the website repo) writes `tasneem-export.json` with `tables` (every Prisma table except Admin; tokens never, password hashes only with `--with-accounts`) plus the hardcoded content: `staticMachines`, `staticCategories`, `staticBlogPosts`, `staticVerifiedReviews`, `gallerySeed`, `blogCovers`, `companyInfo`, `managementTeam`, `navLinks`, `faq`, `portalContent`, `hardcodedRedirects`, `files`, `missingFiles`. Not exported yet: Chinese content, district pages, ~60 SEO landing pages, files on other hosts.
