# Noor Solar quotations in the app's Staff portal

> **Changed 2026-12-28 (owner, 2026-12-27): rule-based access, one list.** The Quotation portal switch (decision 2 below) is no longer used. The quotation companies are the person's own office companies (Noor Solar first). `quotations.access` or `crm.view` opens the list; `quotations.manage` or `crm.manage` writes. The "+" quotation list/page from `main` was folded into this one: make it a sale (`office/quotations/{c}/{q}/convert`), the open-sale link and the battery QR codes now live on the portal's quotation page. The `companies.quotation_portal_enabled` column stays but nothing reads it.
>
> **Changed 2026-12-28 (owner: "Merge the forms"): one quotation form.** `QuoteForm` takes the battery QR scan (`needs_serial` per product in options, `items.*.serial_numbers` on save, `UnitSerials` rules). The "+" → New quotation opens it; the "+" page is New sale only.

> Owner request 2026-12-26 (Bangla). Plan and build: session "Noor Solar staff quotations", branch `feature/noor-solar-staff-quotations`. The CEO Command Center's quotation screens are built by another session on `feature/ims-app-ceo-quotations` on top of the API in §4.

## মালিকের চাওয়া (সংক্ষেপে)

- অ্যাপের **Staff পোর্টালের ভেতরে** একটা অংশ, যেটা **শুধু নূর সোলারের** জন্য। যার অ্যাকাউন্ট শুধু নূর সোলারের, সে শুধু নূর সোলারই দেখবে।
- মূল কাজ **কোটেশন**: নাম আর মোবাইল নম্বর দিয়ে কাস্টমার রেজিস্ট্রেশন, রেফারেন্স (কে পাঠিয়েছে / কোথা থেকে এসেছে), কী কিনবে (পণ্য, কত পিস, দাম), বিস্তারিত, আর **খুচরা না পাইকারি** দাম।
- কোটেশনের ফরম্যাট নূর সোলারের ওয়েবসাইটের মতো।

## 1. What already exists (checked in the code, 2026-12-26)

| Piece | Where | Notes |
|---|---|---|
| Quotation + lines | `App\Models\Quotation`, `QuotationItem` (CRM) | Number `QT-YYYYMMDD-0001` (`GeneratesSequentialNumber`), statuses draft / sent / accepted / rejected / expired, valid until, discount, total kept by `recalculateTotal()`, SoftDeletes + Trash page, lead and customer links, convert to order. |
| Web screens | `Filament/Resources/Quotations/*` (CRM cluster), `Leads/RelationManagers/QuotationsRelationManager` | Form: lead, customer, status, valid until, items (product, variation, qty, unit price), discount. |
| PDF + public page | `Services/Crm/QuotationPdfService`, `views/quotations/pdf.blade.php`, `QuotationPublicController` | dompdf, English only (no Bangla shaping). |
| Website requests | `StorefrontQuoteRequestController` (Next.js quote form → Lead + LeadItems, reference `Q-2026-000123`) | Noor Solar's site uses it since step 7b. |
| Customer types | `Customer::customer_type` `retail` / `wholesale` | Already on every customer. |
| Prices | `Product::baseSellingPrice()` (retail), `Product::priceForQuantity()` wholesale tiers (`tier_prices`), `ProductVariant::baseSalePrice()`, `resellerWholesaleRate()` | No separate "wholesale price" column; the wholesale price is the quantity tier. |
| The old Noor Solar staff app (website repo `mobile/android`, `quote/QuoteDoc.kt`, `QuotePdf.kt`, `NewQuoteScreen.kt`) | The format the owner means | Letterhead (name, tagline, address, phone, e-mail, website); **QUOTATION** No. / Date; *Bill to* (name, company, phone, e-mail, address); *Quotation details* (No., issue date, valid until — 15 days, prepared by, required by); items (#, name, model, qty, unit, unit price, amount); Sub total, **Grand total (BDT)**, amount in words (lakh / crore); notes; terms (payment, delivery, the fixed lines); customer acceptance and authorised signature. Form choices: buyer type, when needed, payment terms, delivery terms, units pcs / set / kWp / meter / box / container. |

## 2. Decisions taken here (can be changed by the owner)

| # | Decision | Why |
|---|---|---|
| 1 | Reuse `Quotation` / `QuotationItem`; add only the missing fields (§3). One service `App\Services\Crm\QuotationService` writes the app's quotations; the web form keeps its Filament save but uses the service's price rule, and the model keeps the shared rules (number, total, `sent_at`). | Brief: reuse, one source of rules. |
| 2 | "Only Noor Solar" = a company switch **Quotation portal** (`companies.quotation_portal_enabled`, Companies → edit), like the Trade Portal switch. Nothing is turned on by code: the owner (or Super Admin) switches it on for Noor Solar. `App\Services\QuotationPortalCompanies` lists the companies a person may open: switch on, active, and the person's own company (Super Admin: all with the switch on). | The ERP does not know which row is Noor Solar (its slug differs per install); no hidden company rule. |
| 3 | Credentials only for Noor Solar = a normal staff account whose company list holds only Noor Solar, with a role that has the new permissions. Another company's quotation → 404. | Same as every staff account. |
| 4 | New permissions: `quotations.access` (see quotations, open the PDF) and `quotations.manage` (register customers, make and edit quotations, change status). Bilingual labels in `User::PERMISSIONS`. A ready role is **not** created (owner makes it in Roles). | No invented roles. |
| 5 | The app: a **Quotations** page inside the Staff portal (Staff look, no third design), shown when the sign-in payload's `quotation_companies` is not empty and the role has `quotations.access`. Quotations is the first tile of Staff home, so a person whose role holds only `quotations.*` finds it at once (they see no other tile). | Owner: "staff portal-এর মধ্যে". |
| 6 | Customer registration = `Customer::matchOrRestore()` by phone in the company, else a new customer (name, phone, address, e-mail); `customer_type` = the quotation's price type when the customer is new. | ERP's own customer rules. |
| 7 | Price suggestion (staff can change every price): **retail** = the variation's price, else the product's selling price; **wholesale** = the variation's wholesale rate (`resellerRate()`), for a product its wholesale tier for the quantity, else its reseller wholesale rate, else the selling price. | Existing ERP prices only — question 2 asks the owner to confirm. |
| 8 | The PDF follows the old Noor Solar format (§1, last row), drawn by the ERP's own `QuotationPdfService` view (English, as dompdf cannot shape Bangla). The letterhead comes from the company (name, address, phone, e-mail, domain). | Owner: "website-এর format". |

## 3. Data changes (migration `2026_12_26_100000_add_noor_quotation_fields`)

- `companies.quotation_portal_enabled` boolean, default false.
- `quotations`: `price_type` (`retail` / `wholesale`, default `retail`), `referred_by` (who sent the customer, text 190), `customer_source` (a key of `Customer::SOURCES`: walk-in, Facebook, website, referral, phone call, other), `customer_name`, `customer_phone`, `customer_email`, `customer_company`, `customer_address` (what is printed on the paper, kept even if the customer row changes later), `required_by` (text), `payment_terms`, `delivery_terms` (text), `notes` (text), `sent_at` (timestamp). Index `(company_id, price_type)`.
- `quotation_items`: `item_name` (for a line that is not a catalogue product), `model`, `unit` (default `pcs`); `product_id` becomes nullable (a line needs a product or a name).

## 4. API (inside `/api/v1/app/office`, `AuthenticateMobileApp:office`)

Every endpoint checks `quotations.access` (writes: `quotations.manage`) and that `{company}` is one of `QuotationPortalCompanies::for($user)`; anything else → 403 `no_permission` / 404 `not_found`. Money is sent as strings `"1234.00"`; dates ISO `YYYY-MM-DD` (API rule).

| Method | Path | What |
|---|---|---|
| GET | `quotations?company=&status=&price_type=&q=` | `companies` (id, name), `counts` (all, draft, sent, accepted, rejected, expired), `items` (id, company, number, status + label, price_type, customer name/phone, referred_by, total, valid_until, created_at, items_count). Newest first, 80. |
| GET | `quotations/options?company=` | `statuses`, `price_types`, `units`, choice lists (payment, delivery, needed by — from the old Noor app), `valid_days` default (15), products (id, name, model, unit retail price, wholesale tiers, variants). |
| GET | `quotations/customers?company=&q=` | Customers by name or phone (id, name, phone, email, address, customer_type) for "existing customer". |
| GET | `quotations/price?company=&product=&variant=&quantity=&price_type=` | The suggested unit price (§2 row 7). |
| POST | `quotations/{company}` | Create: `customer_id` or `customer` {name, phone, email?, company?, address?}, `price_type`, `referred_by?`, `valid_until?`, `required_by?`, `payment_terms?`, `delivery_terms?`, `notes?`, `discount_amount?`, `status?` (draft / sent), `items[]` {product_id?, product_variant_id?, name?, model?, unit?, quantity, unit_price?} (no price → suggested). |
| GET | `quotations/{company}/{quotation}` | The whole quotation (all fields above, lines with amounts, subtotal, discount, total, amount in words, letterhead, `pdf_url`). |
| PUT | `quotations/{company}/{quotation}` | Same body as create; only while draft or sent. |
| POST | `quotations/{company}/{quotation}/status` | `{status}`: draft / sent / accepted / rejected (sent stamps `sent_at`). |
| GET | `quotations/{company}/{quotation}/pdf` | The PDF (download, share). |

## 5. App (ZamZam One)

- `ui/staff/StaffQuotations.kt`: list (company chips, search, status chips with counts, retail/wholesale chips), one quotation (total card, Bill to, details, lines, sub total / discount / total / in words, PDF open and share, Sent / Accepted / Not taken, Change while draft or sent), new / change form (old customer searched on the server, or a new one by name + mobile; reference; where the customer came from; retail / wholesale; items from the list or typed, quantity, unit, price — the server's suggested price fills in until staff type their own; needed by, payment, delivery, valid until, discount, details; Save as draft / Save as sent). The form shows no total of its own: totals are the server's, on the quotation page.
- `Api.kt` / `Repository.kt` / sample data; EN + BN strings; JSON tests.
- Entry: Staff home tile "Quotations" (first tile), shown with `AppUser.canOpenQuotations`. Sample mode: the sample staff user has a sample quotation company with clearly marked sample quotations; saving is refused in sample mode.

## 6. Open questions for the owner

1. "Reference" — is it the person who sent the customer (name / phone), or where the customer found us (Facebook, website, walk-in …)? Built as one free text; can become a choice list.
2. Wholesale price: the ERP's wholesale price is the quantity tier of a product (and the reseller wholesale rate). Is that the Noor Solar পাইকারি price, or do you want a separate wholesale price field per product?
3. Validity: the old Noor app used 15 days. Keep 15?
4. Should a quotation-only person also see the stock count of a product while quoting?
5. Which accounts should get the Noor Solar quotation role (names / e-mails)? The switch on the Noor Solar company must be turned on in Companies.

## 7. Status

- [x] Server (migration, service, endpoints, web form fields, PDF, tests) — pushed 2026-12-26 on `feature/noor-solar-staff-quotations`. The CEO session can merge this branch and use §4 as written.
- [x] App screens — `:shared:compileAndroidMain` and `:shared:testAndroidHostTest` pass (`ApiJsonQuotationsTest`). Not yet tried on a real phone.
- [x] Docs (CHANGELOG, UPDATE_NOTES, PROJECT_GUIDE, TRD, ARCHITECTURE, CONTEXT §6, codebase map)
