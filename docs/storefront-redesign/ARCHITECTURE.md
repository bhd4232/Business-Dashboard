# Storefront redesign: architecture

Companion to `DESIGN.md` (the look) and `PLAN.md` (the steps and progress). Read all three before touching this work.

## 1. Where the Blade storefront and the reseller store come from

- **One code path serves both.** The company's Blade site (offer.zamzamint.com) and every reseller store run through the same controllers (`app/Http/Controllers/Storefront/*`). A reseller store is the route group `/store/{resellerSlug}` in `routes/web.php`. It also answers on the reseller's subdomain and custom domain, which are resolved to the same group. `ResolveResellerFromSlug` sets the request attribute `storefront_reseller` (a `Customer`).
- **Store-scoped URLs** are built only through `App\Support\StorefrontUrl::route()` / `::home()` (they add `/store/{slug}` or keep the reseller's host). New views never call `route('storefront.…')` directly.
- **Theme resolution** happens in `App\Support\StorefrontThemeRegistry`:
  - `themes()` lists the themes: `builtin`, `marketplace_pro`, `noor_solar`, and now **`market_hub`**.
  - `layoutView($theme)` gives the layout every page extends.
  - `view($theme, $page)` gives `storefront.themes.{directory}.{page}` when that file exists, else the default `storefront.{page}`. A theme overrides only the pages it redesigns.
  - `page($page, $data)` renders through the active theme and, inside a reseller store, swaps the setting's contact details for the reseller's (`StorefrontSetting::forResellerStore()`).
  - `homeView($theme, $template)` gives the home page view.
- **The active theme is the Blade row's** (`$company->storefrontSetting->storefrontTheme()`). A reseller store always shows the company's Blade theme, with the reseller's logo, name, colour, banner and footer layered on top in `storefront/layout.blade.php`.
- **Reseller store root** (`/store/{slug}/`) is `ProductIndexController` (`products.index`), not `HomeController`. The Market Hub `products/index` view therefore draws a **home-style layout** when it runs as a reseller store's first page (reseller present, no category, no search, page 1), and the normal catalog layout otherwise. No route or controller change is needed.

## 2. New files (Market Hub theme)

```
app/Support/StorefrontThemeRegistry.php          + MARKET_HUB = 'market_hub', MARKET_HUB_HOME = 'market_hub_home', entry in themes(), BANNER_SPECS
app/Models/StorefrontSetting.php                 + 'market_hub' palette preset (DESIGN.md §5.1); default palette for the theme
resources/views/storefront/themes/market-hub/
    layout.blade.php                             full layout (copies the head/SEO/pixel/consent/theme-variable logic of storefront/layout.blade.php, new header/footer markup)
    partials/header.blade.php                    announcement bar, header, nav row, mobile header + menu
    partials/footer.blade.php                    CTA band, trust row, footer columns (Footer Builder blocks / reseller footer), bottom bar
    partials/product-card.blade.php              DESIGN.md §3 product card (quick-add kept)
    partials/section-heading.blade.php           title + "View all"
    partials/category-circles.blade.php
    partials/product-rail.blade.php              tabbed / sliding product row (Alpine)
    partials/hero.blade.php                      slides → hero / side promo / promo row / wide banner
    home.blade.php                               company home (DESIGN.md §3/§4)
    products/index.blade.php                     catalog; reseller-store home variant
    products/show.blade.php                      product page
    cart/show.blade.php
    checkout/show.blade.php, checkout/success.blade.php
    track/show.blade.php
    pages/*.blade.php                            only where the default page clashes with the new layout
resources/css/storefront-market-hub.css          theme CSS (tokens as CSS variables, component classes `mh-*`), imported from resources/css/app.css
```

**Rules for the theme views:**
- Keep every **behaviour** of the default view they replace: the same form actions and field names, Meta pixel `data-*` hooks, `listing-meta-events`, quick-add script, cart/checkout Alpine state, SEO `@section`s, the preview-slug handling (`$previewSlug`) and the reseller attributes. Copy the logic, change the markup.
- The checkout reuses the default checkout's form fields and scripts. Only the wrapper and visual classes change. Checkout and price logic stay on the server (`StorefrontCheckoutService`, `StorefrontCatalogService::unitPrice()`).
- CSS variables come from the existing palette pipeline (`--storefront-brand`, `--storefront-brand-contrast`, `--storefront-secondary`, …). Market Hub adds fixed semantic variables (`--mh-sale`, `--mh-success`, `--mh-info`, `--mh-soft`, `--mh-dark`) in its CSS. Primary is always `var(--storefront-brand)`, so the company palette and the reseller colour flow through without extra code.
- Tailwind v4 utility classes are fine. Any arbitrary colour must be a CSS variable, never a hard-coded brand hex.

## 3. Colour mechanism (DESIGN.md §5)

```
app/Support/LogoPalette.php                       extract(string $disk, string $path): list<string>; best(list): ?string; ensureReadable(hex): hex
database/migrations/2026_12_16_100000_add_reseller_colour_mode_to_customers.php
    customers.reseller_color_mode   string(16) nullable (null/'theme' | 'preset' | 'custom' | 'logo')
    customers.reseller_logo_palette json nullable (list of hex)
app/Models/Customer.php                           fillable + casts; RESELLER_COLOR_PRESETS (6 checked swatches)
app/Filament/Reseller/Pages/MyStore.php           "Store colour" section: mode radio, preset swatches, colour picker, logo swatches + "Detect again"; save() writes reseller_brand_color per mode
resources/views/filament/reseller/...            swatch picker view if Filament's default components cannot show swatches
app/Filament/Resources/StorefrontSettings/...    "Use colours from logo" action on the palette section (fills the form, the admin saves)
tests/Unit/LogoPaletteTest.php                   GD-made PNGs: single colour, two colours, transparent background, grey logo, SVG
tests/Feature/Reseller/MyStoreColourTest.php     each mode saves the right reseller_brand_color; logo mode extracts on save
```

`ResellerStoreSetup::color()` / `::contrast()` stay the single place that normalises a hex and picks the text colour.

## 4. Things that must not break (checked by existing tests)
- `MultiCompanyIsolationTest`, `TranslationParityTest` (en/bn keys, same placeholders), `InfoTipGuardTest` (no `helperText`/`description`/`hint`), `ModuleGuardTest`, `MigrationIdentifierLengthTest` (index names ≤ 64), and the storefront feature tests under `tests/Feature/Storefront*` (they assert routes, prices and reseller scoping, and some assert view names).
- Reseller store rules (`docs/codebase-map/reseller.md`): MOQ is 1 in a reseller store; the reseller's contacts replace the company's; About/Privacy/Contact pages come from `ResellerStorePages`; advance payment follows `StorefrontCheckoutService::advanceApplies()`.
- Run tests only as plain `php artisan test` (never `--env`), never seed, and never touch `database/demo.sqlite`.
