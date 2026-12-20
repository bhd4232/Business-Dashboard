# Storefront redesign: "Market Hub" theme (Blade storefront and every reseller store)

> Owner request 2026-12-16. Scope: the **Blade storefront** (Zam Zam International runs it on **offer.zamzamint.com**) **and every reseller's own store** (`/store/{slug}`, the reseller's subdomain, the reseller's custom domain). **Not** the reseller dashboard (`/portal`). The owner will change that separately.
> Design reference: `reference/home-design.jpg`, a render of the owner's Figma file "Home 3" (1920 px wide desktop home page). The owner said: "build it like this design, and keep the colours of this design as the global colours."

## 0. Second pass: owner decisions 2026-12-20 (these win where an older section disagrees)

The first build (2026-12-16) left out every design part without data and gave the reseller store a front page of its own. The owner was not satisfied: **the page must be the Figma "Home 3" exactly — layout, spacing, sizes, colours, every section. Only the content changes** (our products, our banners, our texts, our language). Reference: `reference/home-design.jpg` (and the owner's PDF export of the same frame).

Decisions, by the numbers the owner answered (chat 2026-12-20):

| # | Design part | Decision |
| --- | --- | --- |
| 1 | Heart button (wishlist) | **Build.** A real wishlist: the heart saves the product in the visitor's browser, the header heart shows the count, a Wishlist page lists them. |
| 2 | "0% Installment" pill | **Drop.** Not drawn. (The card keeps its MOQ pill there when the product has one.) |
| 3 | "Sold 24 / 80" bar | **Build** from real sales: sold = units on the product's orders that are not cancelled; the bar's total = sold + stock now. On the deals cards. |
| 4 | Currency switch (USD) | **Drop.** We sell in taka only. |
| 5 | Recently viewed | **Build.** The product page remembers what the visitor opened (browser), the nav row's "Recently viewed" lists it. |
| 6 | Trending search | **Build.** Every catalog search is counted per company; the most searched words show as the chips. Staff can hide a word (Site → Trending searches). With no searches yet, the chips are the categories. |
| 7 | Popular Brands cards | **Build, managed from the dashboard:** Market Hub slides 7–9 are the three brand cards. |
| 8 | "70% / 50% / 30% OFF" tabs | **Build.** Extra tabs in "Suggest today": products with at least that discount. A tab with no product is not drawn. |
| 9 | Language switch (Eng) | **Build** the storefront BN / EN switch (`?lang=`, remembered in a cookie), drawn as in the design (nav row and bottom bar). |
| 10 | Which sites | **Both:** offer.zamzamint.com (company Blade site) **and** every reseller store. |
| 11 | Reseller store banners | **Yes:** the company sets the banners once (Market Hub slides) and every reseller store shows them; a reseller may replace any of them with their own from Portal → My Store. |

Consequences for the reseller store: its front page is the **same page** as the company home (all sections, same order). Its products are the reseller's own; sections built from the company's homepage carousels show only the reseller's products from them (a carousel with none of them falls back to the reseller's newest products); the company's blog and testimonials are not shown in a reseller's store (they speak for the company), so those two panels appear on the company site only. The old "Best picks" rail and the full "All products" grid are no longer on the front page; "View all" / "See all products" open the store's catalog page.

Banner cards: a slide's picture **fills its card** (cover, anchored right) and its text sits on top at the left, as in the design. A picture made for the card (product on its own background, like the design's) gives the design's look.

## 1. What the owner asked for

1. Change the look of the Blade storefront completely, following the reference design, on offer.zamzamint.com **and** in every reseller store.
2. **The reference design's colours are the global default.**
3. **Colour mechanism:**
   - From the dashboard, a store can change its colour or theme. The company does this in Storefront Settings; a reseller does it on Portal → My Store.
   - **Or the colour follows the logo:** when a logo is uploaded, the system detects its colours and the store can use them.
4. Real data only. A design section with no real data source in the ERP is either shown from existing admin-managed data or left out (§4). Nothing is invented: no wishlist, no installments, no currency switcher, no fake "sold 24/80" counters, no fake reviews.

## 2. Design tokens (taken from the reference by sampling pixels)

| Token | Hex | Used for |
| --- | --- | --- |
| `primary` (brand) | `#4B3EC4` | top announcement bar, search button, active chips/tabs, "Best seller" badge, progress bars, footer hotline, links. **Changes per store** (company palette / reseller colour / logo colour). |
| `primary-contrast` | `#FFFFFF` | text on primary |
| `ink` | `#000000` / `#1F1F24` | headings, product names, prices without discount |
| `muted` | `#666666` | secondary text, footer links |
| `dark-surface` | `#222127` | dark hero card, dark promo banner |
| `dark-surface-2` | `#32333B` | dark wide promo banner |
| `soft-surface` | `#EBEEF6` | big rounded section panels (deals, brands), footer bottom bar, category circles (`#E9EAF2`) |
| `surface` | `#FFFFFF` | page background, cards |
| `border` | `#E5E7EB` | card borders (1 px), chip borders |
| `sale` | `#F1352B` | discounted price, "% OFF" badge, countdown pill |
| `success` | `#009900` | rating stars, "Top rated" badge, highlighted "starting at" price |
| `info` | `#41C2F2` | "New" badge |
| `accent-teal` | `#53B6B3` | accent words on dark banners |

Only `primary` (plus its contrast) is per-store. `sale`, `success` and `info` are semantic and stay fixed, so a reseller's colour never turns prices into a brand colour.

**Typography:** Inter (Google Fonts; the layout already loads Google Fonts), with weights 400/500/600/700. Bangla text falls back to the existing Bangla font stack (Anek Bangla / Noto Sans Bengali). Section titles are 28–32 px bold, card titles 15 px semi-bold, body text 14–16 px.

**Shape:** rounded cards (radius 16–20 px, product cards 8 px), pill buttons and chips (radius 9999), category circles (110 px desktop, 72 px phone). Shadows are almost none; the design separates things by colour panels and 1 px borders.

**Layout:** content width 1300 px (`max-w-[1300px]`, centred, 16 px side padding on phones). Product grid: 5 columns desktop, 4 at lg, 3 at md, 2 on phones. Section spacing 64–80 px desktop, 40 px phone.

## 3. Page anatomy (desktop, top to bottom)

1. **Announcement bar** (primary background, white text, centred, optional pill label and link).
2. **Header:** logo + store name/tagline · search box with a category select and a round primary search button · hotline block ("Hotline 24/7" + large primary number) · account icon · cart icon with a count badge.
3. **Nav row:** menu links on the left; "Order tracking" and the BN/EN language switch on the right. A thin border sits above.
4. **Popular categories:** a row of grey circles holding the category image, with the name below; "View all" on the right. Scrolls sideways on phones.
5. **Hero:** a large dark card (2/3 width) with a big light title, small uppercase sub-text, a pill "Shop now" button and an image, plus a primary-gradient promo card (1/3) with a centred title, a "From" line and a white pill button.
6. **Promo row:** three smaller banner cards (a wide light one plus two).
7. **Deals panel:** a soft-surface rounded panel with the title, a red countdown pill (only when the deal has a real end time) and a product grid with one large "featured" card spanning two rows; "See all products (N)" white pill button at the bottom.
8. **Popular searches:** grey pill chips.
9. **Wide dark promo banner** (one line of text plus a "Discover now" white pill).
10. **Best sellers:** title + "View all", category chip tabs (active = primary), a 5-up product row with dots or arrows.
11. **Brand/feature cards panel:** three large image cards in a soft panel (left out when no data, §4).
12. **Suggested today:** pill tabs with icons and a 2-row product grid.
13. **Featured product + slider:** text and a big image on the left, a 3-card product slider with arrows on the right, on a soft background band.
14. **New arrivals:** category chip tabs and a product row.
15. **Blog posts + testimonial** side-by-side soft panels (left out when no data).
16. **CTA band:** a full-width primary band with a large heading and a form or button on the right.
17. **Trust row:** four icon + uppercase-label items separated by thin dividers.
18. **Footer:** brand column (name, hotline, address, e-mail, round social icons) + link columns.
19. **Bottom bar:** soft-surface background, copyright, payment-method logos and the language switch.

**Product card:** white, 1 px border, radius 8. A badge row at the top-left (outline pill). The image is centred on white with a light grey fade under it. Then the badges ("15% OFF" red, "NEW" cyan, "BEST SELLER" primary, "TOP RATED" green, "OUT OF STOCK" dark), a 2-line name (semi-bold), rating stars (green) + count, and the price: red when discounted, with the old price struck through in grey; black otherwise. The design's heart button is **not** built (there is no wishlist). An add-to-cart button keeps the existing quick-add behaviour (shows on hover on desktop, always visible on phones).

**Phones:** the announcement bar shrinks to one line. The header becomes logo + cart, with search on its own row. The nav moves into the existing mobile menu and bottom nav (`partials/layout/mobile-nav`). Categories scroll sideways. Hero cards stack. Product grids use 2 columns. Panels keep their rounded soft look with 12 px padding.

## 4. Mapping each design section to real ERP data

| Design section | Company site (offer.zamzamint.com) data | Reseller store data | When nothing is there |
| --- | --- | --- | --- |
| Announcement bar | `marketplace_announcement_enabled` / `marketplace_announcement_text` (already admin-managed) | not shown (the company's announcement is not the reseller's) | hidden |
| Logo / name | company logo pair, `meta_title` / company name | `resellerLogoUrl()` / `resellerLogoDarkUrl()`, `resellerStoreName()` | name as text |
| Hotline | setting's phone / WhatsApp (the layout's existing contact source) | reseller phone (`forResellerStore()` already swaps it) | hidden |
| Menu | existing header menu source in `partials/layout/header` | same, store-scoped URLs via `StorefrontUrl` | — |
| Categories | home `$categories` | `$categories` of the reseller's listing | hidden |
| Hero + promo row + wide dark banner | `StorefrontSlide::forCompanyTheme(...)`: slide 1 = big hero, slide 2 = side promo, slides 3–5 = promo row, slide 6 = wide banner | reseller banner image + welcome text as the hero (`partials/reseller-banner` data) | hero hidden; no fake banners |
| Deals panel + countdown | an active Offer with `ends_at` if the Blade site already has a query for it; otherwise the first homepage `ProductCarousel`. Countdown only with a real `ends_at`. | the reseller's discounted products (sale price < regular) | hidden |
| Popular searches chips | categories (link to category pages) | same | hidden |
| Best sellers / Suggested / New arrivals tabs | `ProductCarousel::forHomepage()` (each carousel = one section or tab), plus the home `$products` (newest) for New arrivals; category chips filter on the client | the reseller's products, category chips | hidden |
| Brand cards | none in the ERP | none | **left out** |
| Blog + testimonial | `StorefrontTestimonial` / `StorefrontBlogPost` **only if** they are already scoped to the Blade site (`ListedOnWebsite` / site scope); otherwise left out | left out | left out |
| CTA band | `marketplace_campaign_heading` / `_subheading` / `_cta_label` (admin-managed), plus the company's reseller join link when the reseller program is on | reseller WhatsApp / call CTA from the reseller's own contact | hidden |
| Trust row | `marketplace_trust_strip_enabled` / `marketplace_trust_items` (or `trust_strip_*`) | same company trust items | hidden |
| Footer | the existing Footer Builder (`partials/footer-blocks/*`) restyled | the existing `partials/reseller-footer` restyled | — |
| Payment logos | the `payment_methods` footer block | same | hidden |

All user-visible fixed labels ("Popular categories", "View all", "Hotline", …) go through `__()` and into **both** `lang/en.json` and `lang/bn.json`.

## 5. Colour mechanism (the owner's second request)

### 5.1 Global default
- A new palette preset **`market_hub`** in `StorefrontSetting::THEME_PALETTE_PRESETS` holds the §2 colours (primary `#4B3EC4`, secondary `#222127`, accent `#F1352B`, background `#FFFFFF`, surface `#FFFFFF`, text `#111111`, muted `#666666`, border `#E5E7EB`, plus dark-mode values).
- The Market Hub theme uses this preset whenever the company has not set its own palette.

### 5.2 Company (admin dashboard → Storefront Settings, Blade row)
- The theme select gains **Market Hub**. The owner switches offer.zamzamint.com to it there, so no data migration changes anyone's live site.
- Existing palette fields and presets stay as they are.
- **New action "Use colours from logo":** reads the company's uploaded logo, detects its main colours and fills primary / secondary / accent in the form. The admin sees the result and presses Save. Nothing is saved silently.

### 5.3 Reseller (Portal → My Store, "Store colour" section)
A choice with four options, stored in `customers.reseller_color_mode`:
1. **Theme colour** (`theme`, the default): no own colour. The store uses the company palette, which is the global Market Hub indigo by default.
2. **Ready colour** (`preset`): a row of swatches (Indigo, Ocean blue, Emerald, Sunset orange, Rose, Charcoal). Each is pre-checked for readable white text.
3. **Own colour** (`custom`): the existing colour picker (`reseller_brand_color`).
4. **Match my logo** (`logo`): when a logo is saved (or the reseller presses "Detect again"), the system extracts the logo's colours, stores the swatches in `customers.reseller_logo_palette` (JSON) and applies the best one. The reseller can tap another swatch.

Whatever the mode, the colour the store finally uses is written into `reseller_brand_color`. The storefront layout already reads that column, so nothing else in the storefront needs to know about modes. `theme` mode clears it.

### 5.4 Logo colour detection (server side, `App\Support\LogoPalette`)
- Input: a file on the company public disk (`CompanyMedia`). PNG, JPEG, WebP and GIF go through GD. SVG goes through Imagick when present, otherwise its `fill` / `stroke` / `stop-color` hex values are read.
- Steps:
  1. Scale the image down to at most 96 px.
  2. Skip transparent pixels (alpha > 50 %).
  3. Skip near-white and near-black pixels, and greys with low saturation.
  4. Bucket the colours (5 bits per channel) and score each bucket by pixel count × (0.5 + saturation).
  5. Merge buckets closer than ΔE ≈ 12 and keep up to 5 colours.
- The chosen primary is darkened, if needed, until white text on it reaches a contrast of at least 4.5:1. A logo that is all grey or black returns its darkest strong grey, and an empty result falls back to the theme colour.
- Pure PHP. No external service and no new composer package.

## 6. Accessibility and quality bar
- Text contrast is AA. Tap targets are at least 44 px. Every interactive element is keyboard focusable with a visible focus ring in the primary colour.
- Images use `loading="lazy"` below the fold and keep their width and height (or aspect ratio).
- Dark mode: the layout already supports it. Market Hub maps its tokens to the palette's dark values (soft-surface becomes `#161821`, cards become `#1C1F2A`).
- No layout shift from fonts (`display=swap`).
- The ⓘ rule applies to every new admin and portal field (`->infoTip()`), never `helperText()`.
