# Storefront API (for the headless Next.js website)

> **বাংলা সারসংক্ষেপ:** zamzamint.com-এর নতুন Next.js ওয়েবসাইটের কোনো আলাদা ব্যাকএন্ড নেই — ERP-ই তার ব্যাকএন্ড। এই API দিয়ে ওয়েবসাইট ERP থেকে **পড়ে** (পণ্য, ক্যাটাগরি, ব্যানার, মেনু, পেজ, ফুটার, থিমের রং/ফন্ট, ফ্ল্যাশ সেল ইত্যাদি) এবং **অর্ডার দেয়** (কোট, চেকআউট, অনলাইন পেমেন্ট ফেরত, অর্ডার দেখা)। গ্রাহক **অ্যাকাউন্ট খুলতে, সাইন ইন করতে** (পাসওয়ার্ড বা এসএমএস/ইমেইল কোড), পাসওয়ার্ড রিসেট করতে, **অর্ডারের অবস্থা ট্র্যাক করতে**, আগের অর্ডার আবার করতে এবং **রিভিউ দিতে** পারেন (§6) — সবই Blade স্টোরফ্রন্টের একই নিয়মে। দাম, ডেলিভারি চার্জ, VAT, নতুন কাস্টমারের ডেলিভারি অগ্রিম, প্রি-অর্ডার অগ্রিম, কুরিয়ার-ঝুঁকির অগ্রিম, চেকআউট পলিসি ও ZiniPay/PayStation পেমেন্ট — সবকিছু ERP সার্ভারে হিসাব হয় (Blade চেকআউটের একই সার্ভিস), ব্রাউজার থেকে কোনো দাম নেওয়া হয় না। সব কনটেন্ট ও কনফিগারেশন ERP অ্যাডমিন থেকেই বদলায়। Next.js সাইটের নিজস্ব সেটিংস রো আছে (ব্লেড স্টোরফ্রন্ট রিসেলার স্টোর, Next.js মূল স্টোরফ্রন্ট) — **Website → More → Site Theme**-এ *Site: Next.js* রো খুলে *Next.js Site* সেকশনে *Enable Next.js site API* অন করুন; API key তৈরি হয় **Settings → Integrations → Website API** থেকে। এই API key শুধু Next.js **সার্ভারের** এনভায়রনমেন্টে থাকবে, ব্রাউজারে কখনো নয়।

This is the API the company's Next.js site (e.g. `zamzamint.com`) uses: read-only catalog endpoints (§3), the checkout endpoints (§5) and the customer account, order tracking and review endpoints (§6). It sits next to
the server-to-server API in [`website-integration.md`](website-integration.md) and uses the
**same per-company Bearer key**, so a key only ever sees its own company.

Base URL: `https://<your-erp-domain>/api/v1/storefront`

## 1. Turning it on

1. **Website → More → Site Theme** → open (or create, with *Site: Next.js site*) the company's **Next.js**
   row — it is separate from the Blade (reseller) storefront row, so its look, content, checkout rules
   and keys are customised on their own; a new one can start as a copy of the Blade settings. In its
   **Next.js Site** section switch on **Enable Next.js site API** and enter
   the website's domain (it must not be another company's domain or a reseller's store domain).
   While the switch is off every endpoint answers `403 nextjs_site_disabled` — it is the owner's
   kill switch. A domain is not required to start developing against the API.
2. **Settings → Integrations → Website API** → *Generate API key*, and set the webhook URL
   (`https://<website>/api/erp/webhook`) and signing secret.
3. In Coolify put the key in the Next.js app's **server** environment (`ERP_API_KEY`).

> The key can also read and write prices/stock through the other `/api/v1` endpoints. **Never**
> expose it to a browser, never prefix it `NEXT_PUBLIC_`. The website calls this API from its
> server only (server components / route handlers). There is no CORS configuration on purpose.

Send on every request:

```
Authorization: Bearer <key>
Accept: application/json
X-Locale: bn            (optional: bn | en)
```

`X-Locale` (or `?lang=bn`) is the visitor's language. Every message the ERP writes for that request
(checkout and account errors, order status words, tracking updates) comes back in that language
instead of English. Admin-entered content (product names, banners, menus, footer text) is returned
exactly as entered.

## 2. Behaviour shared by every endpoint

| Topic | Rule |
| --- | --- |
| Success | `200` (`201` for a placed order), body `{ "data": ..., "meta": ... }` (`meta` only on lists) |
| JSON only | Every answer is JSON even without an `Accept` header (a validation error is `422 { message, errors }`, never a redirect) |
| Errors | `{ "ok": false, "error": "<code>", "hint": "..." }` — `401 missing_api_key` / `invalid_api_key`, `403 nextjs_site_disabled`, `404 product_not_found` / `category_not_found` / `page_not_found`, `422 invalid_collection` / `invalid_kind`, `429` rate limited. Checkout adds the codes in §5 |
| Rate limit | 600 requests/minute **per API key** (plus a 3000/minute per-IP backstop). All visitors share one Next.js server, so cache responses (Next's data cache) instead of calling per visitor |
| Visibility | Exactly the Blade storefront's rules: a product is shown only while `is_active` **and** status *Available*; categories only while active; pages only while published |
| Images | Always absolute URLs (the website is on another domain). A storage path that belongs to another company is never turned into a URL |
| Text | Admin text comes back in the language the request asks for (`lang`, §2.1). A text without a version in that language falls back to the text as entered, then to the other language |
| Money | Plain numbers in the company currency (`BDT`). `price` is the regular price, `sale_price` the discounted price |

### 2.1 Languages

The website asks for the visitor's language with `?lang=bn` or `?lang=en` (the same choice can come in the `X-Locale` header, which wins over `?lang=` when both are sent). Every call from the Next.js server carries it, and Next caches each language on its own.

The admin writes a Bangla version next to each English field (`translations` in the ERP, `docs/i18n-bangla-english-plan.md` Phase 4). The API returns the text in the requested language and falls back in this order: the version in that language, then the text as entered (the main field, normally English), then the other language's version. Nothing comes back blank when any version exists.

Texts with a Bangla version in this build:

| Response | Fields |
| --- | --- |
| `GET /products`, `/products/{slug}`, `/collections` (cards) | `name`, `description_html`, `description_text`, `seo.title`, `seo.description`, `category.name` |
| `GET /categories` | `name`, `description`, `tagline` |
| `GET /collections` | `title`, `short_description` (and the cards above) |
| `GET /slides` | `eyebrow`, `heading`, `subheading`, `cta_label`, `product.name` |
| `GET /pages`, `GET /pages/{slug}` | `title`, `excerpt`, `content_html`, `meta_title`, `meta_description` |
| `GET /site` | `hero.heading`, `hero.subheading`, `hero.cta_label`, the utility bar, the campaign block (`badge`, `heading`, `subheading`, `cta_label`), the business callout, `offer_countdown.title`, `seo.meta_title`, `seo.meta_description`, `trust_items` (`title`, `subtitle`) |
| `GET /site` (2026-12-18) | `menus.header[].label`, `menus.footer[].label` (a page link with no label of its own takes the page's title in the visitor's language); every text of `design` (`topbar.message`, `topbar.links[].label`, `header.tagline`, `header.search_placeholder`, `header.support_label`, `header.categories_label`, `floating_help.title`, `floating_help.subtitle`); every text of `home_sections[].data` (titles, sub-headings, link and button labels, badge, description, countdown label, banner `alt`, the mobile section's texts, `text` / `seo_text` heading and body, trust-strip items); every text of `footer_blocks[].data` (headings, `text`, `tagline`, `address`, `trade_license`, `button_label`, `links[].label`, `items[].label`, `alt`, `copyright_text`, `center_text`, `right_text`, `legal_links[].label`) |
| `GET /products/{slug}` → `variants[].label`, `POST /checkout/quote` → `lines[].variant_label`, order summaries → `items[].variant_label` (2026-12-18) | the variation's Bangla name when the admin typed one (Products → Variations → "Bangla name of this variation"); else the options as typed (`Size: M / Color: Red`). An order shows the name saved with the order, in Bangla only while the variation still has that name. |

Slugs, SKUs, prices and image paths are not translated. The response shapes do not change with the language: the
same keys come back, only the text differs, and no `translations` key is ever sent.

## 3. Endpoints

### `GET /site`
Everything site-wide, from the company's **Next.js** storefront settings row (never the Blade row):
`company`, `sites` (`blade_domain`, `nextjs_domain`), `branding` (`logo_url`, `logo_dark_url`, `favicon_url` — all from the Next.js site row, never Company Settings), `theme`
(`mode`, `colors` — the resolved palette incl. contrast colours and dark-mode colours — `fonts`
with the Google Fonts URL, `typography`, `appearance`), `contact`, `social_links`, `hero`,
`announcement` (`{enabled, text}`, 2026-12-19: set on the Next.js row → *Show the announcement bar*; `enabled` is `true` only with a message, `text` in the visitor's language), `utility_bar`, `campaign`, `trust_items` (`[{icon, website_icon, title, subtitle}]`: `icon` is one of
`truck`, `refresh`, `briefcase`, `lock`, `shield`, `phone`; `website_icon` (2026-12-18) is an optional `sf-…` name the website
draws instead; `title` / `subtitle` in the visitor's language), `offer_countdown` (`null` once it ended),
`business` (business-account text, bulk-pricing rows — wholesale), `features` (`customer_accounts_enabled`, `reseller_program_enabled` and `guest_reviews_enabled`: whether a visitor without an account may review a product, §6 `POST /reviews`), `menus.header` /
`menus.footer` (category and page ids already resolved to slugs; an inactive category or an
unpublished page is dropped; an item of type `reseller` ("Become a reseller") carries `url`, the address of
the reseller landing page (the portal host's front page) or of the application form when the landing page
is off, and `image_url`, the reseller program banner the website's footer shows as a call-to-action button
(the company's own picture from Reseller Settings, else the standard banner the ERP ships); it is dropped
while the company's reseller module is off),
`footer_blocks` (the Footer Builder, see below), `design`, `home_sections`
(the Home Page Builder, see below), `content` (below), `seo` and `tracking` (below).

**`seo`** is `meta_title`, `meta_description` (visitor's language) and `og_image_url` (added 2026-12-18): the site's default
share picture, 1200×630, for the home page and the category pages on Facebook / WhatsApp (admin: *Storefront Settings →
Next.js row → SEO → Share picture*); `null` until uploaded.

**`tracking.meta`** (added 2026-12-18; admin: *Storefront Settings → Next.js row → Meta tracking*) is what the website's
browser code needs to run the Meta Pixel itself: `browser_enabled`, `pixel_ids` (public ids; empty while the browser pixel is
off), `browser_events` (the events the owner switched on: `PageView`, `ViewContent`, `AddToCart`, `InitiateCheckout`,
`Purchase`, `ViewCart`, `RemoveFromCart`, `ViewCategory`, `ViewItemList`, `Search`, `CompleteRegistration`),
`advanced_matching_enabled`, `custom_events` (`[{type, event_name, selector, seconds?}]`), `server_events_enabled` (the ERP
sends Conversions API events itself), `consent_required`, `consent_message` and `domain_verification_tags`. No access token
ever leaves the ERP. With `consent_required` the website asks the visitor first, fires nothing before a yes, and sends
`meta.consent_granted: true` with the checkout (without it the ERP sends no server event for that order). For Purchase use the
order summary's `meta.purchase_event_id` as the pixel's `eventID` (§5), so Meta counts the browser and the server event once.

**`contact`** is `whatsapp_number`, `phone_number`, `email`, `hours`, `helpline` (as before; `hours` is in the
visitor's language) plus `address` (visitor's language), `phone_display` and `whatsapp_display` (the numbers printed
the Bangladesh way, `+880 1728-714614`; another country's number is only cleaned) and `lines`: the labelled phone lines
`[{label, phone, whatsapp, display}]` (`phone` is a `tel:` number such as `+8801728714614`, `whatsapp` the digits a
`wa.me` link takes, `display` the printed form). A line with no number is dropped; with no WhatsApp number the call
number is used. **`hero`** also has `secondary_cta_label`.

**`content`** (admin: *Storefront Settings → Website Content*; every value is `null`, `[]` or `{}` until it is filled in,
so the website keeps its own default): `tagline`; `about {headline, body}`; `process {headline, subheadline,
steps: [{title, description}]}` (steps in the admin's order, a step with no title is dropped); `closing_cta {headline,
subheadline}`; `photos` — a map of the slots that have a picture to an absolute link (`warehouse`, `pallet_stock`,
`container_unloading`, `delivery`, `inverter_inventory`, `battery_racks`, `product_inspection`, `team`,
`completed_projects`); `google {business_profile_url, review_url, maps_url, place_id}`; and `warranty {manufacturer,
support, claim}`, the three sentences the product page shows under a product's warranty. Every text is in the
visitor's language (§2.1). Where each old Noor Solar setting went: [`../noor-solar-website-settings-map.md`](../noor-solar-website-settings-map.md).

`content.company` (admin: *Storefront Settings → Next.js row → Company details*; added 2026-12-11 for the Tasneem Knit Industry move)
is the company's own record: `legal_name`; `offices[{key, name, title, address, short_address, map_url}]` (up to 8, in the
admin's order, texts in the visitor's language); `registrations[{key, label, value, valid_until, document_url}]` (up to 20:
BIN, ETIN, trade licence …; `value` is never translated); `emails[{label, email}]` (up to 5); and `map {embed_url, latitude,
longitude}`. `key` is the admin's short code (`a-z`, `0-9`, `_`) so the website can pick one item (`head_office`, `bin`).
A link that is not `http(s)` is `null`.

### `GET /categories`
Active categories: `id, name, slug, description, tagline, key_fact, tags, parent, image_url, icon, products_count` (visible products), `updated_at` (ISO 8601, when the category was last saved: the website shows its own bundled design picture until a category is saved after that design's release — "code provides the default, ERP overrides", 2026-12-04). `icon` is a Heroicon name such as `heroicon-o-speaker-wave`, or (since 2026-12-18) the name of one of the website's own icons, `sf-` + lower-case letters, digits, dots and hyphens (`sf-wind`), which the admin types in the icon picker; the ERP has no picture for an `sf-` name and the Blade store shows its tag icon instead; `tagline` is the short line shown under the name on the category cards.
`parent` is `{id, slug}` of the category it sits under, or `null` for a top-level category or when the parent is switched off. **Categories go at most three levels deep** (owner decision 2026-12-18, replaces "one level only"): `depth` is `1` for a main category, `2` under a main one, `3` under a level-2 one (Gadgets → Fan → Solar), counted along active categories like `parent`. `key_fact` is one short line for the card ("Gauge 18G–28G") and `tags` a list of short words ("T-shirt", "Fleece"), both in the visitor's language (admin: category form → *Website card details*). Filtering products by a category also returns the products of every active category under it, down to the third level; an inactive sub-category hides what sits under it.

### `GET /brands`
(Added 2026-12-18.) The brands of the visible products, from the products' **Brand** field (letter case and outer spaces
ignored): `[{name, slug, logo_url, products_count, featured}]`. `featured` brands are the owner's **Top brands**, with
their logos, in the owner's order (admin: *Storefront Settings → Next.js row → Website Content → Brands*); they come first,
then the other brands by name (`logo_url` `null`). A brand with no visible product is left out, logo or not.
`?featured=1` returns the top brands only. Pass `name` or `slug` to `GET /products?brand=`.

### `GET /products`
Paginated product **cards**. Query:

| Param | Meaning |
| --- | --- |
| `category` | category slug (`404 category_not_found` if unknown) |
| `q` | search in name (English and the Bangla version, 2026-12-18), SKU, model number and brand (max 100 chars) |
| `sort` | `latest` (default), `price_asc`, `price_desc`, `discount` (biggest percentage off first, full-price products last). A product whose price is hidden (`price_visible: false`) sorts last by price and discount, so the order never gives its price away |
| `on_sale` | `1` = only products whose `sale_price` is below `price` (never a product whose price is hidden) |
| `collection` | `flash-sale`, `trending`, `new-arrivals` — only products in a **live** collection of that kind |
| `slugs` | comma list (max 50); returns those products in that order, unpaginated — use it to refresh cart/wishlist lines |
| `brand` | only products of this brand: its name (case and outer spaces ignored) or its `slug` from `GET /brands` |
| `spec[<label>]` | only products whose specification table has a row with this label and value, e.g. `spec[Gauge]=24G` (case and outer spaces ignored; up to 6, all must match). Labels are the English labels the admin typed. |
| `include` | `specs` adds the full `specs[{label, value}]` table to every card (a comparison page) |
| `page`, `per_page` | `per_page` default 24, max 48 |

Card fields: `id, sku, slug, name, brand, model, short_description, unit, category{id,name,slug}, image_url,
price_visible, price, sale_price, selling_price, has_discount, discount_percent, deal, stock, reorder_level,
stock_status, availability, lead_time, key_specs[{label,value}], is_preorder, orderable, moq, moq_text, tier_prices, has_variants,
collection_kinds, rating{average,count}, created_at, updated_at`. `updated_at` (ISO 8601, added 2026-12-18) is when the product was last saved, for the website's sitemap (a stock change alone does not move it). `key_specs` is the first two rows of the product's specification table (the admin's order, in the visitor's language; empty when the product has none) — the key facts a listing card prints. `collection_kinds` lists the live Offers → Collection kinds the product is in (`flash_sale`, `trending`, `new_arrivals`) — the website's "New" badge.

* `stock_status` is `in_stock`, `low_stock` (the ERP's own rule: stock ≤ reorder level),
  `out_of_stock` or `preorder` (zero stock but pre-order allowed).
* **Website listing fields** (admin: product form → *Website listing*; step 3 of the Noor Solar move).
  `model` is the maker's model / part number. `short_description`, `lead_time` and `moq_text` are plain text in the visitor's
  language (see §2.1). `moq_text` is the minimum order as the owner words it ("31 pcs (1 Pallet)"), only text for the page and
  the card: `null` when none was written; `moq` stays the whole number the cart enforces. `availability` is `null` while the product follows the stock (then `stock_status` is the
  answer) or the owner's own label `in_stock`, `incoming`, `on_request` or `out_of_stock` (added 2026-12-11: shown as out of stock but still listed). A labelled product **stays in every list
  with no stock** (a quotation-only product); a product that follows the stock is hidden at zero stock and no
  pre-order, as before. The label never changes `stock` or `orderable`: a product with no stock is not orderable
  whatever its label says.
* **Show the price** (admin: *Show the price on the website*, on by default). With it off, `price_visible` is
  `false`; `price`, `sale_price` and `selling_price` are `null`, `has_discount` is `false`, `discount_percent` is
  `0`, `deal` is `null`, `tier_prices` is `[]`, a variation's `price` is `null` and `orderable` is `false`: no price
  of the product leaves the ERP. The cart refuses the product (`quote_only`, §5): the visitor asks for a
  quotation instead.
* **Wholesale:** `moq` (minimum order quantity) and `tier_prices` (`[{min_qty, price}]`,
  ascending; malformed rows dropped). Tier prices apply to the base product only, never to variations.
* `rating` counts **approved** reviews only.
* `deal` is `null` or `{price, kind, collection_id, ends_at}` — see §4.

### `GET /products/{slug}`
A card plus: `description_html` (sanitised by the same renderer the Blade site uses, safe to
inject), `description_text` (the same text on one line; a plain text with a "<" in it, like "transfer <15ms", is kept whole), `weight_kg`, `gallery_urls`, `video_url`, `variants`
(`id, sku, options, label, price, stock, weight_kg, image_urls` — active variations only; a variation's `weight_kg` is its own weight, else the product's),
`min_order_quantity`, `max_order_quantity` (the bounds the Blade product page and cart enforce),
`preorder` (`{advance_percent}` or `null`), `reviews` (latest 10 approved; no customer or order ids),
`related` (up to 4 cards, same category), `specs`, `documents` and `seo`.

* `specs` — the specification table in the admin's order: `[{label, value}]`, each in the visitor's language.
* `documents` — files a visitor can download, in the admin's order: `[{kind, title, url}]`. `kind` is `datasheet`,
  `manual`, `warranty`, `certificate`, `test_report`, `packing_sheet` or `other`; `title` is the admin's link text, else the kind's own name, in the visitor's
  language; `url` is a public, absolute link (the files are on the company's public storage).
* `seo` — `{title, description}`: the admin's *Search engine text* when written (in the visitor's language), else
  the product name and the first 160 characters of the description.

### Slugs (the website's addresses)
(2026-12-18.) Staff see and edit the slug of a product (product form → *Website listing → Web address (slug)*), a
category (category form → *Slug*) and a blog post (post form → *Slug*); each field warns that a change breaks old links.
A product's slug is made from its name the first time it is saved (or from the SKU when the name gives none) and **is
never changed by a rename**; a second product with the same name in the company gets `-2`, then `-3` (products in Trash
count, so a restore never collides). A typed slug must be English letters, numbers and hyphens and unused in the company.
When a product's slug changes, the `product.updated` webhook names the old one as `previous_slug` (§7); old addresses
can be sent on with *Site → Website content → Redirects* (`GET /redirects`).

### `GET /slides`
The Hero Slides for the company's active theme/template (schedule respected):
`id, image_url, image_mobile_url, fit_to_frame, eyebrow, heading, subheading, cta_label, cta_url, product{slug,name}, updated_at`.
`updated_at` (ISO 8601) is when the slide was last saved: the website shows the design slides it ships with until a slide is saved after that design's release (2026-12-04).
A slide may be any size or shape (no required ratio or pixel size; the ERP only scales a picture above 3840 px on its longest edge down, keeping its shape). A slide with no `eyebrow`, `heading` or `subheading` is shown whole, across the full width of the banner, at the picture's own shape (owner request 2026-12-20); `fit_to_frame` (whole picture, never cropped) only matters for slides with text.
A link to a product that is no longer visible comes back as `product: null`.
`cta_url` is stored by the admin and may be a Blade path (`/products`, `/category/x`, `/product/x`,
`/pages/x`) — the website mirrors those routes.
A slide's **Show on** (admin: *Site → Hero Slides*) limits it to one site: this endpoint returns the
slides for **all sites** plus those limited to the company's **Next.js** site, never the Blade-only ones.

### `GET /collections`
Live **Collections** (admin: *Site → Offers → type Collection*), ordered Flash Sale, Trending,
New Arrivals, then newest first. Each has `id, kind, kind_slug, title, slug, short_description,
cover_image_url, starts_at, ends_at` and `products` (cards, in the admin's order; invisible
products dropped). A collection with no visible product is omitted. `?kind=flash-sale|trending|new-arrivals`
returns one kind.

### `GET /pages` and `GET /pages/{slug}`
Published content pages: `slug, title, excerpt, cover_image_url`; the detail adds
`content_html` (sanitised), `meta_title`, `meta_description`, `updated_at`.
A page's **Show on** (admin: *Site → Pages*) works the same way: pages for all sites and those limited to
the Next.js site are served (a page limited to the Blade storefront answers `404 page_not_found`), and menu
or footer links to a page of the other site are left out.

### The website's content lists: `/testimonials`, `/faqs`, `/stats`, `/certifications`, `/partners`, `/projects`
Six read-only lists (admin: *Site → Website content*), each `{ "data": [ ... ] }`. They send only what the owner has left
**Active**, in the owner's order (*Sort order*, then the oldest first), never what is in Trash, and every text in the request's
language (`?lang=bn|en`, see 2.1): a missing Bangla version falls back to the English one. A list with nothing in it is `[]`.
Images are absolute links, `null` when there is none.

| Call | Each item |
|---|---|
| `GET /testimonials` | `id, quote, author_name, author_role, company, photo_url, rating, created_at` (`rating` 1–5 or `null`; `created_at` ISO-8601, the date a website shows on a review card) |
| `GET /faqs` | `id, question, answer` (plain text, keep the line breaks) |
| `GET /stats` | `id, label, value, prefix, suffix, description`. `value` is a JSON number (`250`, `4.75`). The owner types it; it is never counted from the ERP. |
| `GET /certifications` | `id, name, issuer, description, image_url` |
| `GET /partners` | `id, name, logo_url, url`. A partner has no Bangla version. `url` is an `http(s)` link or `null`. |
| `GET /projects` | `id, slug, title, client_name, location, project_type, products_supplied, capacity, completion_date, summary, image_url, media_type, video_url, thumbnail_url, category, updated_at`. The gallery fields (2026-12-11): `media_type` is `image` or `video`; for a video, `video_url` is the uploaded file (absolute link) or else the link the admin typed, and `thumbnail_url` its cover picture (both `null` for a picture); `category` is `{id, slug, name}` or `null`. `capacity` and `completion_date` are text as the owner typed them (`"500 kWp"`, `"Q3 2024"`); `completion_date` has no Bangla version. |
| `GET /projects/{slug}` | One project, the same fields, in `{ "data": {...} }`. `404 {"ok":false,"error":"project_not_found"}` for a slug that is switched off, in Trash, unknown, or another company's. A slug is unique per company, so two companies can both have `rooftop`. |

### More content lists (2026-12-11, the Tasneem Knit Industry move)

| Call | Answer |
|---|---|
| `GET /team` | Management team (admin: *Website content → Management team*), active, in the admin's order: `data[{id, name, role, bio, photo_url, profile_url}]`. `name` may be `null` (a role-only card). |
| `GET /redirects` | Old-address redirects (admin: *Website content → Redirects*), active only, by `source`: `data[{source, destination, permanent, status, updated_at}]`. `source` is a path (`/old-page`, no query, no trailing slash); `destination` is a path or an `http(s)` link; `status` is `308` (permanent) or `307`. The website applies them in its middleware. |
| `GET /case-studies` | Verified customer reviews (admin: *Website content → Verified reviews*), **approved** only, in the admin's order then newest: `data[{id, slug, name, role, company, location, district, machine_model, rating, headline, excerpt, person_image_url, has_video, updated_at}]`. |
| `GET /case-studies/{slug}` | One approved review: the card plus `summary`, `story` (plain text, keep the line breaks), `gallery[{url, caption, tag}]` (up to 12) and `video` (`{type: youtube\|drive\|direct, url, title, thumbnail_url}` or `null`). `404 case_study_not_found` for an unknown, pending, rejected, trashed or other company's slug. |

### The guest-post portal: `GET /portal` and `POST /portal/requests`

`GET /portal` (admin: *Storefront Settings → Next.js row → Guest-post portal*):
`data{open, domain_rating, domain_rating_checked_at, min_partner_domain_rating, services, niches, contact{phone, whatsapp, email}}`.
`services` is the list of keys `backlink_exchange`, `guest_post`, `page`, `ad` (the website words them); `niches` is a list of words;
`min_partner_domain_rating` is the site's own `domain_rating` (a backlink partner needs at least that).

`POST /portal/requests` body: `service` (one of the keys), `name` (max 100, no `<` `>`), `email`, `phone?` (max 40),
`site_url` (an `http(s)` link; `https://` is added when no scheme is typed), `site_dr` (0–100, required for
`backlink_exchange`), `niche?`, `target_url?`, `anchor_text?` (max 150), `message` (10–3000), `client_ip`.
Answers: `201 {data:{received: true, id, status: "new"}}`; `422 {"ok":false,"error":"portal_closed"}` while the owner has
the portal closed; `422 {"ok":false,"error":"domain_rating_too_low","min_domain_rating":N}` for a backlink exchange
below the site's rating; `422` with `errors` for field mistakes; `429` after 5 requests in 15 minutes from one visitor.
The website sends the hidden spam-trap field as `website` (or `website2`): when it is filled the answer is a `201`
and nothing is saved. Staff see the request under *Website content → Guest-post requests*; the address in
*Portal contact e-mail* gets an e-mail (nothing is sent when it is empty).

### The blog: `GET /blog` and `GET /blog/{slug}`
Admin: *Site → Website content → Blog posts*. Only **Published** posts, newest first by their publish date (the same
moment: the later one first), in the visitor's language (§2.1). Posts of another company never appear, and a slug is
unique per company.

`GET /blog?page=1&per_page=9&tag=&q=` returns `{ "data": [card, ...], "meta": {current_page, last_page, per_page, total} }`.
`per_page` defaults to 9 and is held between 1 and 50. `tag` lists the posts that carry that tag, `q` the posts whose title,
summary, text or tags contain the words, both in English or Bangla and ignoring case; a `%` or `_` typed by a visitor is a plain character.
A card is `id, slug, title, excerpt, cover_image_url, cover_alt, tags, author_name, published_at, reading_minutes, has_bangla`:
`has_bangla` is true when the post has a Bangla title or text (so a list or a sitemap can link the Bangla page only where it exists), `tags` is a list (the admin types them with commas), `published_at` an ISO 8601 time, `reading_minutes` the length of
the text in the shown language at 200 words a minute (at least 1), and `excerpt` / `cover_alt` / `cover_image_url` are `null` when empty. A card has no article text.

`GET /blog/{slug}` returns `{ "data": card + {content_markdown, meta_title, meta_description, updated_at}, "related": [card, card, card] }`.
`content_markdown` is the article as the admin wrote it, **Markdown** (headings, lists, tables, links, bold), for the website's own Markdown renderer.
`meta_title` and `meta_description` fall back to the title and the summary (`null` when there is no summary);
`related` is the three newest other published posts. A draft, a post in Trash, an unknown slug or another company's slug is
`404 {"ok":false,"error":"post_not_found"}`.

### Blog engagement: comments, likes, views, the newsletter
The calls the Noor Solar website had under its own `/api/blog/...` (website-admin move step 1b). Only **published**
posts of the key's company; anything else is `404 {"ok":false,"error":"post_not_found"}`. Send the visitor's address
as `client_ip` on every call: each limit counts per visitor. Every blog **card** (the items of `GET /blog`, the
`related` posts and `GET /blog/{slug}` itself) carries `likes_count`, `views_count` and `comments_count` (approved
comments only), so the list pages can show them too (added 2026-12-11, step 1b part 2).

| Call | Body | Answer |
|---|---|---|
| `GET /blog/{slug}/engagement` | – | `{data: {likes_count, views_count, comments_count, comments: [comment, ...]}}` |
| `GET /blog/{slug}/comments` | – | `{data: [comment, ...]}`: the approved comments and replies, newest first, at most 500. |
| `POST /blog/{slug}/comments` | `author_name` (2–80), `author_email?` (e-mail, never shown), `company?` (max 100), `content` (3–2000), `parent_id?` | `201 {data: comment}`. A reply's `parent_id` must be an approved comment of the same post (`422 {"ok":false,"error":"parent_not_found"}`). Field mistakes: `422` with `errors`. Limit 8 in 10 minutes per visitor (`429`). |
| `POST /blog/{slug}/like` | `action?`: `like` (default) or `unlike` | `{data: {likes_count}}`; never below 0. Limit 30 a minute per visitor and post. |
| `POST /blog/{slug}/view` | – | `{data: {views_count}}`. More than 10 a minute from one visitor for one post are not counted and answer `{data: {views_count: null}}` (200, with the `X-RateLimit-*` headers): route throttle `storefront-blog-view`, per key, visitor and slug. |
| `POST /blog/comments/{id}/like` | `action?`: `like` or `unlike` | `{data: {likes_count}}`; `404 {"ok":false,"error":"comment_not_found"}` unless the comment is approved and its post published. Limit 20 a minute per visitor and comment. |
| `POST /blog/subscribe` | `email`, `locale?` (`en` default, or `bn`) | `{data: {subscribed: true, already_subscribed}}`; the address is kept in lower case, one per company. Limit 5 in 10 minutes per visitor. |

A `comment` is `{id, parent_id, author_name, company, content, likes_count, created_at}`; render `content` as plain text.
A new comment is shown at once (as on the old website); staff hide it, set it to wait, or approve it again under
**Site → Website content → Blog comments**, and see the subscribers (with a CSV download) under **Site → Website content → Blog subscribers**.
The website keeps "already liked" in the visitor's browser; the ERP only keeps the counters.

### `POST /api/v1/blog/articles` (the daily article automation)
Publishes one article, for the GitHub workflow that posts the files of `articles/queue/`. It needs a key of the type
**Blog publishing** (*Settings → Integrations → Website API → Generate API key → Key type*), sent as `Authorization: Bearer <key>`.
That key opens this one route and nothing else, and a Website key cannot publish (`403 wrong_key_scope`). At most 30 calls a minute.

The body is the article file exactly as the old site took it, so the files and the program that writes them need no change
(camel-case names, the same limits): `slug` (lower case, hyphens, 10 to 120 characters), `title` (3-200), `titleBn` (3-200),
`excerpt` (50-400), `excerptBn` (50-400), `content` (Markdown, at least 2000 characters), `contentBn` (at least 2000), and optional
`coverImage` (an `http(s)` address; a website that keeps the picture in its own folder sends the full address of it, and the Noor Solar workflow adds its domain to a path like `/photos/x.webp`), `tags`, `tagsBn` (200), `metaTitle`, `metaTitleBn` (200), `metaDescription`, `metaDescriptionBn` (300), `authorName` (100).
The post is **published at once**, dated now, and the website is told to refresh.

| Answer | When |
|---|---|
| `201 {"ok":true,"id":..,"slug":".."}` | published |
| `409 {"ok":false,"error":"slug_taken","slug":".."}` | the slug exists, even as a post in Trash; nothing is changed (the workflow reads it as "already published, skip") |
| `422` with the field errors | a rule above is broken; nothing is saved |
| `401` / `403` | no key, a wrong key, a revoked key / a key of another type |

### The site design: `design`, `home_sections` and the footer

Everything below is set in the Next.js row's **Website Design** tab (and the Footer Builder) and is already
cleaned by the ERP — text trimmed and cut to its limit, numbers clamped, colours `#RRGGBB`, links only a path,
`http(s)`, `mailto:` or `tel:` — so the website never has to trust raw admin input (it still escapes it and drops
unsafe links). A site with nothing saved gets the defaults below; the default layout carries no copy of its own.

**`design`**

| Key | Contents |
| --- | --- |
| `topbar` | `enabled`, `show_social`, `message`, `background`, `links` (menu items with `label, type, category_slug, page_slug, url, new_tab, icon`) |
| `header` | `tagline`, `search_placeholder`, `show_search`, `show_theme_toggle`, `show_account`, `show_wishlist`, `show_support`, `support_label`, `support_phone`, `show_categories_menu`, `categories_label`, `sticky` |
| `footer` | `background` (dark mode), `background_light` (light mode) |
| `product_card` | `price_color`, `badge_color`, `show_rating`, `show_stock`, `show_wishlist`, `show_quick_view`, `show_add_to_cart` |
| `floating_help` | `enabled`, `title`, `subtitle`, `url` (null = a WhatsApp chat with `contact.whatsapp_number`) |

**`home_sections`** — the sections to show, in the admin's order, as `[{ "type", "data" }]`. Sections the admin switched
off, a row for a category that is gone, banners without a usable image and text sections without any words are left out.
A `null` title means "use the website's own default heading".
**`home_sections_updated_at`** (ISO 8601 or `null`) — when the sections last changed (not any other save of the row); the
website shows its bundled promo banners until the builder is saved after that design's release (2026-12-04).

| `type` | `data` |
| --- | --- |
| `hero` | `autoplay_seconds`, `show_dots`, `show_arrows`, `height` (`compact` / `standard` / `tall`) — the banners are `GET /slides` |
| `trust_strip` | `items: [{icon, website_icon, title, subtitle}]` (own items, else the site's Trust Strip messages; `website_icon` (2026-12-18) is an optional `sf-…` name or `null`, as in `trust_items`) |
| `category_grid` | `title`, `subtitle`, `category_slugs` (empty = every category with products), `limit`, `style` (`tiles` / `circles`), `show_tagline`, `show_count` |
| `deals_banner` | `title`, `subtitle`, `link_label`, `link_url`, `limit`, `source` (`top_discount` / `flash_sale` / `trending` / `new_arrivals` / `category` — 2026-12-19), `category_slugs` and `category_slug` (when `source` is `category`, as in `product_row`; a category banner whose categories are all gone is left out), `color_from`, `color_to` |
| `product_row` | `title`, `subtitle`, `source`, `category_slugs` (when `source` is `category`: the categories the row mixes, one product from each in turn; `category_slug` is the first of them, kept for older websites), `limit` (≤ 24), `columns` (4 / 5 / 6), `link_label`, `link_url` |
| `flash_sale` | `badge`, `title`, `description`, `countdown_label`, `button_label`, `button_url`, `limit`, `source`, `show_countdown`, `background` |
| `banners` | `columns`, `items: [{image_url, alt, url, new_tab}]` |
| `mobile_cta` | `eyebrow`, `heading`, `text`, `whatsapp_label`, `call_label` (`{phone}` token), `show_whatsapp`, `show_call`, `show_mockups`, `mockup_button_label`, `background` |
| `text` | `heading`, `body`, `button_label`, `button_url`, `align`, `tone` |
| `seo_text` | `heading`, `body` (tokens already filled), `collapsed_lines` |
| `business_callout` | — (uses `business`) |

`source` is `latest`, `category`, `top_discount` (`GET /products?sort=discount&on_sale=1`) or a collection kind
(`flash_sale`, `trending`, `new_arrivals` — `GET /collections`, in the admin's order).

**`footer_blocks`** — `[{type, data}]` in the admin's order; unknown types are dropped. Types: `brand_about`
(`show_logo`, `text`, `tagline`), `quick_links` (`heading`; the links are `menus.footer`), `custom_links` (`heading`,
`links` resolved like the menus), `contact_info` (`heading`, `address`, `email`, `phones[]`, `hours`, `trade_license` — blanks are
filled from the company's own details), `social_links` (`heading`; the profiles are `social_links`), `payment_methods`
(`heading`, `items: [{label, tone}]`), `custom_text` (`heading`, `text`, `button_label`, `button_url`), `image`
(`heading`, `image_url`, `alt`, `url`) and `bottom_bar` (`copyright_text` with `{year}` and `{company_name}` tokens,
`center_text` and an optional `center_url` that makes it a link, `right_text` with a `{heart}` token,
`legal_links: [{label, page_slug}]`). The website fills the `{year}` / `{company_name}` tokens itself when it renders.
`own_column` (on `social_links`, `custom_text`, `payment_methods`, `image`) asks for a column of its own instead of sitting
under the previous one.

## 4. Collections, deals and the ERP price

Flash Sale / Trending / New Arrivals are **managed by the admin** as an Offer of type *Collection*:
a title, products in order, an optional start and end time (a Flash Sale requires an end time —
it drives the countdown) and an optional **deal price** per product. A collection is *live* while
it is Published and now is inside its window. Collections never appear as landing pages and cannot
be bought through the offer checkout (`/offers`).

The ERP price itself is never rewritten: `selling_price` stays `sale_price ?? price`. While a
collection is live, `deal.price` is reported separately. If a product is in several live
collections the Flash Sale deal wins.

**The price the server charges (owner decision 2026-10-04).** Checkout re-prices every line on the
server — a price from the browser is never read. Per line, in this order:

1. a **variation** keeps its own price (a product-level deal and wholesale tiers do not apply to variations);
2. otherwise a **live Collection deal price** wins over the wholesale tiers;
3. otherwise the deepest **wholesale tier** reached by the quantity (`tier_prices`);
4. otherwise the normal **selling price** (`sale_price ?? price`).

A deal that is not lower than the normal selling price is ignored (`deal` is `null` on the card and
checkout never charges it). The website shows the same rule (`src/lib/pricing.ts`).

## 5. Checkout (quote → order → hosted payment)

The website never sends a price, a fee or a total to charge — only **what** the customer wants and
**who** they are. The ERP decides everything through the same `StorefrontCheckoutService` the Blade
checkout uses, so a rule changed in **Website → More → Site Theme** (delivery charges and areas, VAT,
checkout policy, advances, payment methods) applies to both sites at once.

A cart line is `{ "slug": "crystal-gift-box", "quantity": 12, "variant_id": 7 }` (`variant_id` only
for products with variations; at most 100 lines).

### `POST /checkout/quote`
Body: `items` and an optional `address`. Answers what the cart costs **right now**:

| Field | Meaning |
| --- | --- |
| `lines` | Priced lines: `slug, name, variant_id, variant_label, image_url, unit, quantity, unit_price, subtotal, moq, is_preorder` |
| `issues` | What the ERP changed or dropped: `{ slug, variant_id, code, requested, quantity? }` with `code` = `unavailable` (not sold / no such variation), `variant_required`, `out_of_stock`, `quote_only` (the product's price is hidden, so it is not sold through the cart: the line is dropped), `quantity_adjusted` (raised to the minimum order quantity or capped at stock — `quantity` is the accepted amount). **The quote already shows the adjusted quantity; an order is refused until the customer has seen it.** |
| `subtotal`, `vat` | `vat` = `{ active, label, inclusive, amount, included }` — exclusive VAT is added to the total, inclusive VAT is only informational |
| `delivery` | `inside` and `outside` rows (`fee, weight, billed_weight, time`) and `area` — the area the ERP detects from `address` (`null` without one). The client can never choose the area |
| `totals`, `total` | Order total per area; `total` is for the detected area, `null` until an address is given |
| `advance` | `preorder_due` (online advance for pre-order lines), `new_customer_delivery_enabled`, `risk_payment_enabled` |
| `online_payment_available` | A ZiniPay/PayStation gateway is configured. Pre-order lines cannot be ordered without it |
| `payment_methods` | The admin-managed options: `{ value, type: cod\|manual\|online_gateway, name, account_number, instructions }`. Send `value` back as `payment_method` |
| `messages` | The owner's own customer-facing text for the new-customer advance and the verified-advance rule (show it as written) |

### `POST /checkout`
Body:

| Field | Notes |
| --- | --- |
| `items` | as above |
| `name`, `phone`, `address` | required; `email`, `note` optional. A Bangladesh phone is normalised (`+8801…` → `01…`) |
| `payment_method` | one of the quote's `payment_methods[].value` (defaults to the first) |
| `sender_number`, `trx_id` | required only for a `manual:<id>` (send-money) method |
| `expected_total` | optional; the `total` the customer saw. If the server total differs by more than ৳0.01 → `409 price_changed` |
| `client_request_id` | optional idempotency key (≤100 chars). Same key → the same order/payment, never a second one (kept 30 minutes) |
| `return_url`, `cancel_url` | required, https and **on the company's own Next.js domain** (Storefront Settings → the Next.js row → Next.js Site). `http://localhost` / `127.0.0.1` are accepted only when the ERP's `APP_ENV` is `local`/`testing` |
| `client_ip`, `client_user_agent` | the **visitor's** IP and browser, forwarded by the Next.js server. The checkout policy (blocked IPs, orders per IP) uses `client_ip`; when it is missing the IP rules are skipped — the Next.js server's own IP is never used instead |
| `meta` | optional `fbp`, `fbc`, `event_source_url`, `consent_granted` for Meta conversion events (the current website sends none) |

Answers:

* `201 { data: { status: "placed", order } }` — a cash-on-delivery or manual-payment order, or an
  order that needed no advance. `order` is the summary below.
* `200 { data: { status: "placed", repeated: true, order } }` — the buyer had already placed this same order **today**
  (same phone, name, address, products, quantities and coupon, still open): `order` is that one and no second order was
  made. Show the usual success page; the website may add a line saying so. A send-money payment with another `trx_id`,
  and paying online, are never treated as a repeat. A new order carries `repeated: false`.
* `200 { data: { status: "payment_required", payment_url, payment: { id, amount, reasons, message } } }`
  — an advance (or the full amount, when the customer chose online payment) must be paid first.
  **No order exists yet**; it is created only after the gateway verifies the payment. Redirect the
  browser to `payment_url`. `reasons` are `preorder`, `new_customer_delivery`, `courier_low_success_ratio`,
  `courier_no_history`, `full_online_payment`; `message` is the owner's text for that rule. The gateway sends the
  customer back to `return_url` with `payment=<id>&ref=<signature>` appended (and `cancel_url` on cancel).
* `409` — `cart_unavailable` (nothing left to order), `cart_changed` (something was adjusted/dropped),
  `price_changed` (`expected_total` no longer matches), `request_in_progress` (the same
  `client_request_id` is being processed). The first three carry a fresh `quote`.
* `422` — validation (`{ message, errors }`), a checkout-policy refusal (`errors.checkout`), an
  unavailable or unknown payment method, or a return/cancel URL that is not on the company's site.

### `POST /checkout/payments/{payment}/finalize`
Body: `ref` (from the return URL) and optionally `trx_id` (PayStation sends it on return). The ERP
verifies the payment **with the gateway**, then places the order. `200 { data: { status: "placed", order } }`;
calling it again returns the same order. `404 payment_not_found` for an unknown id **or** a wrong
`ref` (same answer on purpose); `422 payment_not_completed` when the gateway does not confirm it —
no order is placed. The gateways' own webhooks finalize the payment too, so a customer who closes the
tab after paying still gets the order.

### `GET /orders/{order_number}?token=…`
The order summary for the success page. `token` is the unguessable value returned when the order was
placed; order numbers alone read nothing, and another company's key gets `404 order_not_found`.

`order` fields: `order_number, token, status, created_at, customer{name,phone,email,address},
delivery_area, items[{name,variant_label,quantity,unit_price,subtotal,image_url}], shipping_fee, vat,
total_amount, paid_amount, due_amount, payment{kind: manual|online, amount, status, paid_in_full}|null,
whatsapp_group{url,message}, meta{purchase_event_id, fire_browser_purchase}`.

`meta` (added 2026-12-18) is for the browser Meta Pixel on the success page: fire `Purchase` with `eventID:
purchase_event_id` only when `fire_browser_purchase` is `true` (the browser pixel and its Purchase event are on, and the owner's
purchase rule lets Purchase go out at checkout instead of after confirmation, when the ERP sends it from the server). The
website's own consent rule still applies on top.

### What the website must do
* Call these endpoints **from its server** (route handlers), never from the browser, and add
  `client_ip` (the visitor's IP — behind Coolify's proxy use the Nth address from the right of
  `X-Forwarded-For`, see the website README) and `client_user_agent`.
* Fix `return_url` / `cancel_url` itself (`<SITE_URL>/checkout/payment/return`, `<SITE_URL>/checkout`);
  never take them from a browser request.
* Use a new `client_request_id` for every edited form, and the same one for a retry of the same form.
* Rate limit its own public checkout routes per visitor IP: the ERP limit is per API key, shared by all
  visitors.

## 6. Customer accounts, order tracking and reviews

Same rules as the Blade storefront's account pages: the service behind both is `CustomerAccountService`
(registration reuses the CRM record of the same phone, so earlier orders appear; a wrong password is
counted per account; a login code is valid for 3 minutes and five tries; a reset code for 3 minutes. No one-time code lives longer than 3 minutes: `App\Support\OtpLifetime`),
`StorefrontOrderTrackingService` (the status history) and the review rules below. All of it is switched by
**Customer accounts** in Storefront Settings (answer `403 customer_accounts_disabled` while off) — except
order tracking, which works for everyone like the Blade `/track` page.

**How a customer is "logged in".** A successful sign-in answers with an opaque `token` (64 characters) and
`expires_at`. The website keeps it in an **httpOnly cookie on its own server** and sends it back as the
header `X-Customer-Token` next to the company API key. The ERP stores only a SHA-256 hash
(`storefront_customer_tokens`), the token only works for the company whose API key is sent, expires after
48 hours (30 days with `remember: true`) and stops working when an admin deactivates the customer, the
password is reset, or — for every other device — the password is changed. No token (or an expired one) →
`401 customer_unauthenticated`.

Failures answer `{ok:false, error:"<code>"}` so the website can word them in Bangla or English itself.
Field mistakes are the usual `422` with `errors`. Always send the visitor's `client_ip` (and
`client_user_agent`) on the public sign-in calls: the sign-in limiter (`storefront-auth`, 20 a minute) is
per visitor, not per website server.

### Sign in (public)
| Call | Body | Success | Errors |
|---|---|---|---|
| `POST /account/register` | `name, phone, email?, address?, password (min 8), password_confirmation, remember?, code?` | `201 {data:{customer, token, expires_at}}`, or `202 {verification_required:true, masked_identifier, expires_in_minutes}` when the phone must be proven first (see below) | `409 account_exists`, `409 email_taken`, `422 otp_invalid`, `422 verification_unavailable`, `422` |
| `POST /account/login` | `identifier` (phone or email), `password, remember?, device_token?, captcha_token?` | `200` same shape plus `device_token` (see below) | `422 invalid_credentials`, `429 too_many_attempts` (+`retry_after`, `challenge`), `429 captcha_required` (+`captcha`, see below), `403 account_disabled` |
| `POST /account/otp` | `identifier` | `202 {ok, masked_identifier}` — the same answer whether or not an account exists | `422 otp_unavailable` (phone code but no SMS gateway) |
| `POST /account/otp/verify` | `identifier, code (6 digits), remember?` | `200` token | `422 otp_invalid` |
| `POST /account/password/forgot` | `phone` | `202 {ok}` (generic) | `422 sms_unavailable` |
| `POST /account/password/reset` | `phone, code, password, password_confirmation` | `200` token — every older login is signed out | `422 reset_code_invalid`, `429 too_many_attempts` |

**Phone verification on sign-up (2026-10-06).** A new account takes over the customer record (and order
history) of the same phone, so the phone is proven first. When the store has an SMS gateway, the first
`POST /account/register` (no `code`) texts a 6-digit code and answers `202 verification_required`; the
website asks for the code and sends **the same form again with `code`** → `201` and the token. A wrong or
expired code is `422 otp_invalid`; five wrong codes or 3 minutes throw the code away. Sending the form again
without `code` within a minute keeps the code already sent (a "resend" after that sends a new one). With no
SMS gateway, a brand-new number still signs up in one step, but a number that already has a customer
record answers `422 verification_unavailable` (also when the SMS could not be sent).

Phones are accepted as typed (`+880 1712-345678`, `8801712345678`, `01712345678`) and stored in the local
`01XXXXXXXXX` form checkout already uses. Five wrong reset codes lock that account's reset until the
15-minute window ends.

**Sign-in protection (`LoginGate`, `docs/login-protection.md`).** The password hash is slow on purpose, so
`POST /account/login` is judged *before* it is computed. The ERP counts wrong passwords per account **and
device** (the visitor's `client_ip` + `client_user_agent` — send both on this call), per account from every
device, and for the whole site. `429 too_many_attempts` carries `retry_after` (seconds) and `challenge`
(`true` while the account or the site is under attack and this device is not one the account has signed in
from). A client that only ever fails is answered `422 invalid_credentials` like a wrong password, without the
password being checked.

**CAPTCHA step (Cloudflare Turnstile).** When the owner has switched it on (Settings → Login Security) and a
sign-in is *challenged*, the answer is `429 captcha_required` instead of `too_many_attempts`:
`{ok:false, error:"captcha_required", challenge:true, retry_after, captcha:{provider:"turnstile", site_key}}`.
The website shows the Turnstile widget with that **public** `site_key` (or, when it knows its own site key, any
time it likes), then sends the same sign-in again with the widget's response token as `captcha_token`. A normal
sign-in never needs it, a token works once, and a token Cloudflare does not accept (or Cloudflare being
unreachable) leaves the challenge in place. A website that does not know `captcha_required` shows its generic
error: nothing breaks, the visitor just cannot get past the challenge until the attack stops. With no CAPTCHA
set up the answer stays `429 too_many_attempts` with `challenge:true` — a wait.

**Device trust.** A successful `POST /account/login` also answers `data.device_token`. The website keeps it in
**its own httpOnly cookie** (never visible to browser scripts, like the customer token) and sends it back as
`device_token` (or the header `X-Device-Token`) on that visitor's later sign-ins. A device the account has
signed in from is not judged by other people's guessing at the account. The token is bound to the account and
company and stops working when the password changes or after 90 days; the website needs no change to keep
working — without it every visitor is simply treated as a new device.

### The account (needs `X-Customer-Token`)
* `POST /account/logout` — ends only this login.
* `GET /account` — `customer`, `stats{order_count, active_order_count, completed_order_count, total_spent}`,
  `recent_orders` (3), `recent_activity` (5).
* `PATCH /account/profile` (`name, email?, address?`; `409 email_taken`) and `PUT /account/password`
  (`current_password, password, password_confirmation`; `422 current_password_incorrect`).
* `GET /account/orders?page=` — `{data:[{order_number, order_date, status, status_label, delivery_status,
  total_amount, due_amount, item_count, items[3], can_review}], meta}`; `GET /account/orders/{order_number}` —
  the order summary of §5 plus `tracking`, and per item `slug, review{status,rating,comment}|null, can_review`.
  Another customer's (or company's) order is `404 order_not_found`.
* `POST /account/orders/{order_number}/reorder` — `{data:{lines:[{slug, quantity, variant_id}], skipped}}`.
  The ERP does not touch a cart (the website's cart lives in the browser): it names the lines that can be
  ordered again; the website adds them and the normal quote re-prices and re-checks them.
* `POST /account/orders/{order_number}/reviews` — `product_slug, rating (1–5), comment?`. Only for a product on
  the customer's own **completed** order, once per product and order (`409 order_not_completed`,
  `409 already_reviewed`, `404 product_not_in_order`). A review starts **pending**; it shows up in
  `GET /products/{slug}` (`reviews`) only after the owner approves it in the ERP.
* `GET /account/activity?page=`.

### Order tracking (public)
* `POST /orders/track` — `order_number` + `phone` (the phone the order was placed with). A wrong phone is
  indistinguishable from a missing order (`404 order_not_found`), and eight wrong guesses lock that order
  number for 15 minutes (`429 too_many_attempts`). The answer is the order summary **without the customer's
  name, e-mail and address**.
* `GET /orders/{order_number}/tracking?token=…` — the same with the unguessable order `token` from checkout (the
  success link), no phone needed, customer details included.

Both add `status_label, order_date` and `tracking{delivery_status, delivery_status_label,
courier{tracking_id, status, status_label}|null, updates[{time, type: order|delivery|courier, status, label,
note}]}` (newest first). `status`/`delivery_status` are stable keys; the `label`s are English for any key the
website has no translation for.

Passing `X-Customer-Token` on `POST /checkout` (or the payment finalize call) also records "Order placed" in the
customer's account activity; a missing or expired token never affects the order.

## 6.0 Quotation requests (the website's quote form)

`POST /quote-requests` — a buyer asks for a quotation. It lands on the CRM as a **Lead** (source
`website`, status `new`) with the products they listed, so the sales team answers it where they answer every
other enquiry: it joins **Needs attention**, and a Quotation is priced from it. The ERP answers with the
buyer's reference (`Q-<year>-<serial>`, for example `Q-2026-000123`; the serial restarts every year and counts
per company, and a request in Trash still holds its number).

Body (only `name` and `phone` are required):

| Field | Meaning |
|---|---|
| `name`, `phone`, `email?` | Who. The phone is stored in the local `01XXXXXXXXX` form. |
| `company?`, `location?`, `quantity?` | The buyer's company, place and quantity in their own words (`"2 containers"`). |
| `message?` | Free text (max 4000). Becomes the lead's note. |
| `items?` | Up to 50 lines: `{ "product_slug"?, "name"?, "model"?, "quantity"?, "unit_note"? }`. A line needs a `product_slug` or a `name`. |
| `details?` | Up to 20 more answers from the form as `[{label, value}]` (label max 60, value max 500), e.g. `{"label":"Fabric type","value":"Single jersey"}`. A pair with an empty label or value is dropped. Staff see them on the lead under *Other answers*; the staff e-mail lists them. |
| `source_page?`, `utm_source?`, `utm_medium?`, `utm_campaign?` | Where on the site it was sent from and the campaign that brought the buyer. |
| `capture_key?` | The browser tab's key of the unfinished-form capture (`POST /form-captures`): its rows are marked converted. |
| `external_reference?` | Any unique string the website makes per form submit. Sending it again returns the request already received (`200`, not a second lead, and its file is not stored again). |
| `attachment?` | One file (a BOQ, datasheet or photo), sent as `multipart/form-data` instead of JSON. PDF, `xlsx`, `xls`, `csv`, `jpg`, `jpeg`, `png` or `webp`, up to 10 MB, and the first bytes must match the type. |
| `client_ip` | The visitor's address. The limiter (`storefront-lead`, 10 a minute) counts per visitor, not per website server. |
| `X-Customer-Token` (header, optional) | A signed-in customer's token (§6). It ties the request to their account so it appears in `GET /account/quote-requests`. A missing, expired or wrong token never affects the request: it is just not linked. |

A line whose `product_slug` is one of the company's products is stored under the **product's own name** and linked
to it; any other line keeps the name the buyer typed. A line with a slug that matches no product and no typed
name is left out (the request is still saved). Another company's products are never matched.

E-mails (nothing for the website to do): when a request is saved the ERP may mail the buyer an acknowledgment (only
when the owner wrote the wording under CRM → Emails → Email Templates → Quotation emails, and only when the buyer
gave an `email`) and may mail the staff addresses the owner listed on the Next.js site row in Storefront Settings.
A mail problem never changes the answer below.

Answers: `201 {data:{reference, external_reference, status, items_count, attachments_count, created_at}}` (`200`
with the same shape for a repeated `external_reference`), `422` with `errors` for field mistakes, `429` when one
visitor sends too many. A refused file is `422` with `errors.attachment[0]` set to a code the website words in
Bangla or English itself: `type_not_allowed`, `not_a_valid_file` (the bytes do not match the type), `too_large`
or `upload_failed`; nothing is saved then. If the file could not be stored (the ERP's storage is down) the
request is still saved and `attachments_count` is `0`, so the website can ask the buyer to send the file another
way. Staff see the request on the lead's page, under **Website request**, and download the file there: it is on
the company's private storage, offered only as a download, only to staff of that company who may use CRM.

### `POST /quote-requests/track` (public)
A buyer looks up a request without an account: body `reference` (the `Q-…` reference **or** the website's
`external_reference`) and `phone` (the phone the request was sent with, any common form). Answers `200
{data:{reference, external_reference, status, company, quantity, items[{name, model, quantity}], details, created_at,
updated_at}}`, or `404 request_not_found` when either does not match (also for another company's or a trashed
request). No quotation, money, notes or files are shown. Limit: 30 in 15 minutes per visitor (`client_ip`).

### `GET /account/quote-requests` (needs `X-Customer-Token`)
The signed-in customer's own requests, newest first, 10 a page (`?page=`): `data[{reference, status, company,
location, quantity, message, items[{name, model, quantity, unit_note, product_slug}], attachments[{filename, size,
mime}], quotation, tracking, created_at}]` and `meta{current_page, last_page, total}`. Only requests sent **while signed in** are listed
(a request sent as a guest is not linked afterwards); one in the ERP's Trash is not listed. `status` is the lead's
stable key (`new`, `contacted`, `quoted`, `won`, `lost`); staff notes, the assignee and any value are never in the
answer, and there is no file download link for customers.

`quotation` is the newest quotation staff have **shared** for the request (a draft is never shown), or `null`:
`{number, status (sent, accepted, rejected or expired), valid_until (date or null), is_expired, can_accept, discount, total,
items[{name, variant_label, quantity, unit_price, subtotal}], view_url}`. A quotation is valid **through** its
`valid_until` day (the same rule as the nightly expiry command), so `is_expired` is true from the next day even before
the command marks it. `can_accept` is true only for a `sent` quotation that is still valid. `view_url` is the signed
page staff share on WhatsApp (the ERP's own printable quotation); it is `null` for a rejected or expired quotation.

`tracking` is `null` until staff have turned the quotation into an order, then `{order_number, stage (confirmed,
processing, shipping, delivered, completed, cancelled, returned or refunded), stage_label, delivery_status,
delivery_status_label, courier: {tracking_id, status, status_label} or null}`. It never carries the order's money,
lines or customer details; the order itself stays on the order endpoints. It replaces the old site's
`erpTrackingStatus` and `trackingNumber`.

### `POST /account/quote-requests/{reference}/accept` (needs `X-Customer-Token`)
The signed-in customer accepts the quotation staff sent for their **own** request (the old site's "Accept
Quotation" button). Only the newest shared quotation can be accepted, and only while it is `sent` and still valid.
No body. Answers `200 {data: <the request, as in the list>}`, with `quotation.status` now `accepted`; accepting a
second time answers the same `200` and changes nothing more. Errors: `401` without a live customer login, `404
request_not_found` (an unknown reference, another customer's request, one sent as a guest, one in Trash, or another
company's), `409 no_quotation` (staff have shared none yet), `409 quotation_expired`, `409 quotation_closed` (staff
already rejected it or marked it expired). Limit: the account limiter (`storefront-auth`, 20 a minute per visitor).

What accepting does in the ERP: the quotation becomes **Accepted**, the request's activity timeline gets a line, and
staff who may use CRM get a bell notification. It does **not** make the lead *won*: staff turn the accepted quotation
into an order (Quotations → Accepted → Convert to Order), and that is what wins the lead. The old site marked a
request WON on accept; here the website should show the quotation as accepted and the request as still being
prepared until `tracking` appears.

### `POST /reviews` (a review without an account)
A visitor who is not a customer reviews a product. **Off** until the owner turns on *Visitors can review
products without an account* on the Next.js site row (`403 guest_reviews_disabled` while off). Body:
`product_slug`, `author_name` (2-100), `rating` (1-5), `comment` (10-2000, plain text: `<` and `>` are refused),
and optional `author_role`, `company`, `title` (max 150), `client_ip`. The product must be one the website shows
(`404 product_not_found` otherwise). The review is stored as **pending** and is shown on the website (`reviews`
of `GET /products/{slug}`, now with `title`, `author_role` and `company`) and counted in the rating only after
the owner approves it under Reviews. Limit: 5 in 10 minutes per visitor (`client_ip`), wrong input counts too.
Answers `201 {data:{status:"pending", rating}}`. A spam-trap field is the website's job. Reviews from customers
with an order stay on `POST /account/orders/{order_number}/reviews`.

### `POST /testimonials` (a general review of the company)
Same switch as `POST /reviews` (`403 guest_reviews_disabled` while off) and the same limiter. Body: `author_name`
(2–100), `rating` (1–5), `comment` (10–1500, no `<` `>`), optional `author_role`, `company`, `client_ip`. Stored as
an **inactive** testimonial with source *Website visitor*; it appears in `GET /testimonials` only after the owner
switches it on. Answers `201 {data:{status:"pending", rating}}`.

### `POST /form-captures` (unfinished forms)
What a visitor typed into a form **before sending it** (the website's `<FormCapture>` sends it with
`navigator.sendBeacon`; the Next.js server forwards it here with the company key). Only contact fields and the
page context, never a password or the message text. Staff see the rows under **CRM → Unfinished forms**.

Body (JSON, every field optional except the first two and a phone or an e-mail):

| Field | Meaning |
|---|---|
| `capture_key` | A random key per browser tab, 8–64 characters of `A–Z a–z 0–9 -`. |
| `form_id` | `quote`, `contact`, `closing-cta`, `advisor`, `affiliate`, `register` or `footer`. |
| `phone?`, `email?` | At least one. The phone is stored as `01XXXXXXXXX`, the e-mail in lower case. |
| `name?`, `location?` | As typed (max 120 / 150). |
| `product_slug?`, `product_name?` | The product the form was opened from. A slug of one of the company's products links it (and gives its name when `product_name` is empty). |
| `page_path?`, `locale?`, `utm_source?`, `utm_medium?`, `utm_campaign?` | Where it was typed and the campaign that brought the visitor. |
| `user_agent?` | The visitor's browser (the Next.js server's own is no use). |
| `client_ip` | The visitor's address: the limit (`storefront-capture`, 30 in 10 minutes) counts per visitor. Only a hash of it is kept. |
| `website` | The honeypot: a real browser leaves it empty; anything in it and nothing is stored. |

The answer is always **`204 No Content`** (also when the call is ignored: honeypot, bad `capture_key`, unknown
`form_id`, neither phone nor e-mail), except `401`/`403` for the key and `429` for the limit. One row is kept per
`capture_key` + `form_id`: a later call updates it while it is still being typed or "not sent", and never reopens
a row staff already handled or put in Trash. A call that comes after the visitor already sent a quotation request
(same phone or e-mail, last 30 minutes) is stored as converted.

**Send `capture_key` with the real form too:** `POST /quote-requests` and `POST /account/register` accept an optional
`capture_key` (the same tab's key). The rows of that tab, and the rows with the same phone or e-mail touched in the
last 7 days, are then marked converted, so nobody chases a visitor who did send the form. A form untouched for 15
minutes becomes "not sent" and the CRM staff get an alert (bell, ERP app and IMS app), unless the phone or e-mail is
already a customer or a lead; forms never converted are removed after 90 days (`crm:process-form-leads`, every 5
minutes).

## 6.1 Support chat (the website chat button)

The company switches it on in **CRM → Support chat → Website**. Until then every call below answers `404`. `GET /site` carries `support_chat.enabled` so the site knows whether to draw the button. The bot answers from the company's FAQs, knowledge documents and product prices, hands a visitor who asks for a person the phone / WhatsApp numbers set for the website, and (when the company AI is on and live) uses the company AI. It never answers from any dashboard's guide or chats.

The Next.js **server** creates one random token per browser (16–80 characters of `A–Z a–z 0–9 _ -`), keeps it in a cookie, and sends it as `X-Support-Visitor` on every call, with the company API key. The token is the visitor's only credential; the ERP stores only its hash.

| Call | Body | Answer |
|---|---|---|
| `GET /support-chat` | – | `{data: {enabled, messages[], contact{phone, whatsapp, phone_url, whatsapp_url, hours}}}`. Starts a chat (greeting) if the visitor has none open. |
| `POST /support-chat/send` | `{text}` (max 1000) | `{data: {messages: [the visitor's message, the answer]}}`. Answer `source` is `contact`, `saved_answer`, `guide`, `ai` or `fallback`; `contact` and `fallback` carry `contact` (show Call / WhatsApp buttons from `phone_url` / `whatsapp_url`). `429` after 15 messages a minute per visitor. |
| `POST /support-chat/reset` | – | A fresh chat: `{data: {messages: [greeting]}}`. |

Messages look like `{id, role: "user"|"assistant", body, source, contact, at}`. Render `body` as plain text (keep line breaks), never as HTML.

## 7. Keeping the website fresh

The website caches ERP responses and refreshes them when the ERP sends a signed
`product.updated` webhook (price/sale price/stock changes, a slug change, and a change to a product's website listing fields,
specification rows or downloadable files — see [`website-integration.md`](website-integration.md) §3). The payload carries
`sku`, `slug` (added 2026-12-18), `name`, `price`, `sale_price`, `stock` and `updated_at`, plus `previous_slug` when the save
changed the slug (drop that page too), so the website can refresh one product instead of the whole catalogue; a product sent to
Trash comes as `{sku, slug, name, removed: true, updated_at}`. Other changes (banners, menus, categories,
descriptions, collections) show up when the website's safety-net cache expires (default 2 minutes).

## 8. Not in this API yet

Inline pictures inside a blog article: the article editor has no "attach file" button yet, so a picture in the text has to be a full web address typed in Markdown. The cover picture works.

Not translated yet: the bulk-pricing rows. (The menus, footer, `design`, `home_sections`, trust items and variation
names have a Bangla version since 2026-12-18, see §2.1; search by a Bangla name works since the same day.)

A coupon / promo code is not built: it waits for the owner's rules (who may use a code, how much it takes off, limits).

Reseller pricing, offer landing pages and review photos. (Meta: the ERP already sends server events for
Next.js orders from `meta.fbp` / `meta.fbc` / `meta.consent_granted`, and `GET /site` → `tracking.meta` gives the browser pixel
settings since 2026-12-18; the cookie-consent banner itself is the website's.) These follow in later phases. The OpenAPI file
[`website-integration.openapi.yaml`](website-integration.openapi.yaml) does not describe the storefront
endpoints yet.
