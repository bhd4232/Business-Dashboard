# Storefront redesign: plan and progress

Owner request 2026-12-16. Branch: `claude/lucid-pasteur-vl06f0`. Read `DESIGN.md` and `ARCHITECTURE.md` first.
Tick a box in the same commit that finishes the step. A resumed session starts at the first unticked box.

## Phase 0: preparation
- [x] Read the reference design (`reference/home-design.jpg`) and sample its colours
- [x] Map every design section to real ERP data (DESIGN.md §4)
- [x] Write DESIGN.md, ARCHITECTURE.md and PLAN.md
- [x] Record the owner decisions in this file (§Owner decisions)

## Phase 1: foundation (one agent), with the colour mechanism (second agent) running alongside
- [ ] F1 Registry: `market_hub` theme + `market_hub_home` template + banner spec; `market_hub` palette preset; label and description keys
- [ ] F2 `resources/css/storefront-market-hub.css` (tokens + `mh-*` components), imported in `app.css`
- [ ] F3 `themes/market-hub/layout.blade.php` + `partials/header.blade.php` + `partials/footer.blade.php` (company and reseller variants, mobile)
- [ ] F4 `partials/product-card.blade.php`, `section-heading`, `category-circles`, `product-rail`, `hero`
- [ ] F5 Tests: the registry lists the theme; a Market Hub store renders its layout for the company and for a reseller store
- [ ] C1 `App\Support\LogoPalette` + unit tests
- [ ] C2 Migration `reseller_color_mode` / `reseller_logo_palette`; `Customer` presets and casts
- [ ] C3 My Store "Store colour" section (four modes, swatches, Detect again) + feature tests
- [ ] C4 Storefront Settings "Use colours from logo" action + test

## Phase 2: pages (three agents in parallel, after Phase 1 F1–F4)
- [ ] P1 `home.blade.php` (company home: categories, hero/promos, deals, popular searches, wide banner, best sellers tabs, suggested tabs, featured slider, new arrivals, CTA)
- [ ] P2 `products/index.blade.php` (catalog + reseller-store home variant) and `products/show.blade.php`
- [ ] P3 `cart/show`, `checkout/show`, `checkout/success`, `track/show`, plus a check that pages/account/contact/complaints look right inside the new layout

## Phase 3: finish (lead)
- [ ] Merge the agents' lang fragments into `lang/en.json` + `lang/bn.json`; check parity
- [ ] `npm run build`; screenshots of company home, reseller home, catalog, product, cart and checkout (desktop + phone) compared with the reference
- [ ] Full `php artisan test`
- [ ] `CHANGELOG.md` (Unreleased → Added/Changed), `UPDATE_NOTES.md`, `PROJECT_GUIDE.md`, `docs/codebase-map/storefront-blade.md` + `reseller.md` (Last checked lines)
- [ ] Commit and push to `claude/lucid-pasteur-vl06f0`
- [ ] Tell the owner how to switch offer.zamzamint.com to Market Hub (Storefront Settings → Blade row → Theme)

## Owner decisions (2026-12-16)
- The redesign covers the Blade storefront (offer.zamzamint.com) **and** every reseller store. It does not cover the reseller dashboard (`/portal`).
- The reference design's colours are the global default colours.
- A store may change its colour from the dashboard (company: Storefront Settings; reseller: My Store), or let the colour follow its uploaded logo (automatic detection).
- The work stays in Blade. Moving to Next.js was discussed and not chosen.
