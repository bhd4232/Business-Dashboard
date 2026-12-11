# Noor Solar website (`bhd4232/noorsolarweb`): what its admin has that the ERP does not

Read from `main` at `fd04b53` on 2026-12-11 (schema identical on `feature/erp-backend-v2`). What the ERP already took
over (settings, products, categories, quotes, reviews, blog, the five content lists, projects, customers) is in
`docs/noor-solar-website-settings-map.md`; this file lists **only what is newer or missing**.

## 0. Staff and roles

| Website | Meaning | ERP counterpart to build/map |
| --- | --- | --- |
| `AdminUser.role` OWNER / ADMIN / STAFF | full admin | ERP user with the website-admin permissions |
| SALES | leads, e-mail, stock view + sell, customers | ERP role "Website sales" |
| WRITER | blog only (`/admin/blog*`, own password) | ERP role "Blog writer" |

Staff-app permission matrix (`src/lib/mobile/permissions.ts`): leads, email, stock.view, stock.sell, customers =
ADMIN + SALES; stock.receive, stock.adjust, products.edit, affiliates, reviews, staff.manage = ADMIN only.

## 1. Missing models

| Model | Fields | Notes |
| --- | --- | --- |
| **FormLead** (unfinished form) | captureKey, formId (quote/contact/closing-cta/advisor/affiliate/register/footer), phone?, email?, name?, location?, productId?, productName?, pagePath?, locale?, utm_source/medium/campaign?, ipHash?, userAgent?, status (CAPTURED/ABANDONED/CONVERTED/CONTACTED/DISMISSED/SPAM), knownCustomer, quoteId?, notifiedAt?, contactedBy?, note? | unique (captureKey, formId) |
| **ContactLog** | targetType (QUOTE/FORM_LEAD/USER/AFFILIATE/THREAD), targetId, channel (EMAIL/CALL/WHATSAPP/SMS), to, subject?, status (SENT/FAILED/OPENED_APP), error?, actor | |
| **EmailThread / EmailMessage / MailboxCursor** | thread: subject, customerEmail, customerName?, quoteId?, formLeadId?, userId?, status (OPEN/DONE), unreadCount, awaitingReply, lastMessageAt; message: direction IN/OUT, messageIdHash unique, messageId, inReplyTo?, from/to, subject, textBody, htmlBody?, snippet, sentBy?, status, attachmentsJson? | the ERP has its own e-mail module (`EmailThread`, `EmailMessage`, `EmailMailbox`) — map onto it |
| **StockMovement** | productId, type (IN/SALE/RETURN/ADJUST), quantity (signed), balanceAfter, unitPriceBdt?, customerName?, customerPhone?, quoteId?, note?, actor | the ERP has a stock ledger (`StockMovement`) — map onto it |
| **StaffSheet** | title, data (Jspreadsheet JSON ≤ 2 MB), rowCount, colCount, visibility (TEAM/PRIVATE), ownerId, createdBy, updatedBy | optimistic lock via `baseUpdatedAt` (409) |
| **BlogComment** | postSlug, postId?, authorName, authorEmail?, company?, content, likesCount, status (APPROVED/PENDING/HIDDEN), parentId? | stored APPROVED straight away; no moderation screen |
| **BlogSubscriber** | email unique, locale | no admin list, no mail (ERP since step 1b: Site → Website content → Blog subscribers, CSV download; still no mail) |
| **AdminUser / MobileSession / MobileDevice** | staff accounts, app sessions, FCM tokens | replaced by ERP users + IMS app sessions/push |

Extra columns on models the ERP already has:
- Product: `stockQty`, `stockUnit`, `lowStockAt`, `costPriceBdt`, `websiteStockMode` (MANUAL/AUTO/PINNED).
- QuoteRequest: `lastContactAt`, `lastContactBy`, `contactAttempts`, `followUpAt`, `followUpNotified`,
  `firstRespondedAt`; status SPAM. QuoteItem: `unitPriceBdt`. Activities: CALLED, WHATSAPP_OPENED, CONTACT_REACHED,
  CONTACT_NO_ANSWER, FOLLOW_UP_SET/CLEARED, EMAIL_RECEIVED, QUOTATION_SENT, CUSTOMER_ACCEPTED. Attachment kinds
  CUSTOMER / ADMIN / QUOTATION_PDF.

## 2. Behaviour to reproduce

- **Form leads:** `POST /api/lead-capture` (public sendBeacon, 30 / 10 min / IP, honeypot `website`, needs phone or
  e-mail, upsert per captureKey+formId, CONVERTED if a quote with the same phone/e-mail came in the last 30 min;
  answers 204). Auto-convert when a quote / registration / affiliate application arrives (same captureKey, or same
  phone/e-mail within 7 days). Abandon job: CAPTURED untouched 15 min → ABANDONED (200 per run), push unless known
  customer; purge unconverted after 90 days. Staff: list (OPEN/CONTACTED/CONVERTED/DISMISSED/ALL), set status
  (CONTACTED/DISMISSED/SPAM/ABANDONED) + note, **convert to quote** (idempotent; new quote CONTACTED, UTMs + page
  copied, one item "As discussed").
- **Outreach:** log call / WhatsApp (contact log + quote activity); outcome REACHED (NEW→CONTACTED, reset attempts) or
  NO_ANSWER (attempts+1); set / clear follow-up date; due follow-ups push once.
- **Quotes (new bits):** filters UNCONTACTED, FOLLOW_UP, mine; staff-created quote (status CONTACTED, source
  "staff-app"); spam toggle; per-line prices; quotation PDF (upload or generated) → QUOTED, version "vN"; e-mail the
  PDF; staff attachments; retry ERP sync; CSV export.
- **Stock:** movements IN / SALE / RETURN / ADJUST (counted qty + note); SALE never below 0; website label in AUTO
  mode follows stock; low-stock push; quick product create (hidden, opening stock as IN) and edit; up to 12 photos;
  ledger with Dhaka dates; summary (today, month net of returns, profit when every cost known, 7 days, low stock, stock
  value, top 5 in 30 days; SALES users get no profit / value).
- **E-mail inbox:** threads (all / unread / awaiting / done / other), send / reply with quotation PDF and up to 5
  uploads, own Message-ID + threading, IMAP sync (cursor, 7-day first look-back, 100 per run), Cloudflare worker
  receiver (`EMAIL_INBOX_SECRET`), matching by References → `Q-` reference → latest quote → form lead → user, 5 fixed
  bilingual templates.
- **Staff:** accounts (ADMIN/SALES), writers (WRITER), app login / logout / devices / password / version; FCM push
  types lead, accepted, form_lead, follow_up, email, affiliate, review, low_stock.
- **Sheets:** list (mine / team), create (blank / price-list template), open, save with conflict check, delete
  (owner, or ADMIN on a TEAM sheet).
- **Blog engagement:** comments (8 / 10 min, approved at once), likes, views, comment likes, subscribe (5 / 10 min);
  API-key blog create + image upload (`BLOG_ADMIN_API_KEY`); scheduled posts go live by date.
- **Customers:** list with quote count, change role, set e-mail verified, CSV export.
- **Affiliates:** one JSON array in `SiteSetting` `affiliates_data` (brands noor_solar / tasneem / both; approve,
  reject, record sale, record payout, update, delete; click counter; partner dashboard by code + phone). **Owner
  decision pending.**
- **Cron** (`/api/cron/messaging`, every 2–5 min): form-lead abandon + purge, follow-up pushes, IMAP sync.
