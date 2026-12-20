# Storefront redesign: plan and progress

Owner request 2026-12-16. Branch: `claude/lucid-pasteur-vl06f0`. Read `DESIGN.md` and `ARCHITECTURE.md` first.
Tick a box in the same commit that finishes the step. A resumed session starts at the first unticked box.

## Phase 0: preparation
- [x] Read the reference design (`reference/home-design.jpg`) and sample its colours
- [x] Map every design section to real ERP data (DESIGN.md §4)
- [x] Write DESIGN.md, ARCHITECTURE.md and PLAN.md
- [x] Record the owner decisions in this file (§Owner decisions)

## Phase 1: foundation (one agent), with the colour mechanism (second agent) running alongside
- [x] F1 Registry: `market_hub` theme + `market_hub_home` template + banner spec; `market_hub` palette preset; label and description keys
- [x] F2 `resources/css/storefront-market-hub.css` (tokens + `mh-*` components), imported in `app.css`
- [x] F3 `themes/market-hub/layout.blade.php` + `partials/header.blade.php` + `partials/footer.blade.php` (company and reseller variants, mobile)
- [x] F4 `partials/product-card.blade.php`, `section-heading`, `category-circles`, `product-rail`, `hero`
- [x] F5 Tests: the registry lists the theme; a Market Hub store renders its layout for the company and for a reseller store
- [x] C1 `App\Support\LogoPalette` + unit tests
- [x] C2 Migration `reseller_color_mode` / `reseller_logo_palette`; `Customer` presets and casts
- [x] C3 My Store "Store colour" section (four modes, swatches, Detect again) + feature tests
- [x] C4 Storefront Settings "Use colours from logo" action + test

## Phase 2: pages (three agents in parallel, after Phase 1 F1–F4)
- [x] P1 `home.blade.php` (company home: categories, hero/promos, deals, popular searches, wide banner, best sellers tabs, suggested tabs, featured slider, new arrivals, CTA)
- [x] P2 `products/index.blade.php` (catalog + reseller-store home variant) and `products/show.blade.php`
- [x] P3 `cart/show`, `checkout/show`, `checkout/success`, `track/show`, plus a check that pages/account/contact/complaints look right inside the new layout

## Phase 3: finish (lead)
- [x] Merge the agents' lang fragments into `lang/en.json` + `lang/bn.json`; check parity
- [x] `npm run build`; screenshots of company home, reseller home, catalog, product, cart and checkout (desktop + phone) compared with the reference
- [x] Full `php artisan test`
- [x] `CHANGELOG.md` (Unreleased → Added/Changed), `UPDATE_NOTES.md`, `PROJECT_GUIDE.md`, `docs/codebase-map/storefront-blade.md` + `reseller.md` (Last checked lines)
- [x] Commit and push to `claude/lucid-pasteur-vl06f0`
- [x] Tell the owner how to switch offer.zamzamint.com to Market Hub (Storefront Settings → Blade row → Theme)

## Notes from Phase 1
- The announcement bar reads `marketplace_utility_bar_enabled` / `marketplace_utility_bar_text`; the older `marketplace_announcement_*` columns are marked unused by a migration.
- The BN/EN switch shows only once a storefront locale middleware exists; there is none today, so it stays hidden.
- Star ratings show on a card only when the query loaded `reviews_avg_rating` / `reviews_count`.

- Checked inside the new layout, no override needed: pages/about, contact, complaints, offers, login, register, reseller join, reseller contact/about. The contact page hero is wider than 1300 px (optional later override).
- After an order in a path-based reseller store, `CheckoutController::signedSuccessUrl()` used to send the buyer to `/checkout/success/{order}` without the `/store/{slug}` prefix; fixed 2026-12-16 with the route `storefront.reseller_store.checkout.success`.

## Owner decisions (2026-12-16)
- The redesign covers the Blade storefront (offer.zamzamint.com) **and** every reseller store. It does not cover the reseller dashboard (`/portal`).
- The reference design's colours are the global default colours.
- A store may change its colour from the dashboard (company: Storefront Settings; reseller: My Store), or let the colour follow its uploaded logo (automatic detection).
- The work stays in Blade. Moving to Next.js was discussed and not chosen.

## Phase 4: second pass, exact to the Figma (owner request 2026-12-20; DESIGN.md §0)
Branch: `claude/trusting-wozniak-swri0u`.
- [x] D1 Record the owner decisions (DESIGN.md §0)
- [x] D2 Layout chrome exact: announcement bar, header (logo + tagline, search, hotline, wishlist heart + count, cart badge), nav row (menu, Sell link, order tracking, recently viewed, language), subscribe band, trust row, footer columns, bottom bar (payments, language)
- [x] D3 Storefront language switch (middleware + cookie)
- [x] D4 Home sections exact (categories, hero with dots, full-bleed promo row, deals + sold bar, trending search, wide banner, best seller with dots, popular brands, suggest today + % OFF tabs, featured band, just landing, blog + testimonial)
- [x] D5 Product card exact (heart, badges, no installment pill)
- [x] D6 Wishlist + recently viewed (browser lists, product-cards endpoint, wishlist page)
- [x] D7 Trending searches (search log, admin hide)
- [x] D8 Reseller store front page = company home layout; reseller banner override in My Store
- [x] D9 Tests, screenshots against the reference (1920 px and phone), docs, commit
