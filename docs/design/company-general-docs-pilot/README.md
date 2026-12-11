# Company + General + Documentation — the last small admin surfaces

Production screenshots from `feature/erp-pages-pilot` (2026-12-10). This batch
closes the small Company and General group and the Documentation reader before
the Settings/System block.

The surfaces change; the numbers, counts, permissions, routes and money
definitions do not. No new KPI was added. Tier A figures keep their approved
definitions.

## Company

### Companies

- Status tabs with counts: All, Active, Inactive. The old boolean column is a
  status chip now.
- Ink-rail rows: a building identity tile with the company name and
  `business type · slug`, the storefront domain with its verified state, the
  invoice prefix, the currency with the timezone underneath, and the active
  chip.
- One primary **View** action plus an ellipsis holding Edit and Delete, so the
  row reads as a record with a next step rather than a grid of switches.
- Below 1280px the table becomes one card per company (logo or the company
  colour initial, identity, prefix, currency, timezone, domain and verified
  state), because the expanded sidebar at 1024px leaves too little width for
  the columns. The phone card is the same layout with full-width row actions.

### Company view

- A dossier: the company identity band (logo/colour initial, name, slug,
  business type, active chip) with invoice prefix, currency, timezone and
  dashboard colour as the fact strip.
- Contact, Storefront, Registration, Branding and Record cards sit in two
  columns; the phone stacks them. The light and dark logos, BIN/IRC/TIN,
  signatory and reseller/trade flags stay available.
- The existing Edit and Delete header actions are unchanged.

### Company settings

- The page opens on the company identity band — logo, name, status, invoice
  prefix, currency, timezone and dashboard colour — then a section index:
  Business Profile, Branding, Dashboard Color, Invoice Settings, Purchase
  Documents and Shipping Zones.
- The section index is a sticky rail on desktop and a wrapped chip row on
  tablet and phone; every link jumps to its form section.
- The form itself is unchanged: same fields, same save action, same sticky
  header and `⌘/Ctrl+S` binding. Section headings now read as tracked uppercase
  ink labels on warm cards, and the phone keeps the existing dirty-only
  floating save bar.

## General

### Admin Dashboard

- A dark **Business desk** band greets the signed-in user, names the current
  company and the day, and offers four quiet ways in: Orders, Purchases,
  Customers and Reports (each shown only when the user may open it).
- The existing widgets are grouped under ink headings: Money today, The last
  six months, Top performers, Customer health, Needs attention and Operations.
  Empty groups disappear for users who cannot see any of their widgets.
- The widgets keep their definitions and drilldowns. The six-month chart is
  full width with a 20rem canvas; the low-stock, customer-due and risk tables
  and the courier/backup health cards are the same widgets as before.
- Dashboard widget labels and stat labels now go through the translation
  layer, so the Bangla dashboard reads in Bangla (the chart's month labels
  remain the report service's short English month names).

> The dashboard screenshots in this folder record the 2026-12-10 state. The
> 2026-12-11 density pass in `../dashboard-density/` replaces the current
> dashboard look; the widget definitions and numbers are the same.

### Investments

`/investments` is the cluster root and redirects to Investor groups. The
Investor groups list is already on the shared list language, so this batch
only confirms the redirect; there is no separate Investments page surface.

## Documentation

- A dark guide band with the library eyebrow, title, one-line promise and a
  search field.
- The category rail lists published guides grouped by category with counts.
  Each row is a button with a hover surface, focus ring and chevron; the active
  guide gets a 3px brand bar and a soft surface.
- The article sheet keeps the rich editor content: heading, category kicker,
  last-updated line and prose with lists, tables, links and headings. On
  tablet and phone the rail becomes a wrapped chip list above the article.
- The empty state is a quiet book tile with the existing copy.

## Responsive

- Companies: columns above 1280px, record cards from 1024–1279px and the phone
  card below 768px. No horizontal scroll at 390px.
- Company settings: two columns above 1280px; single column with the section
  chips from 1024px down. The form stays one column on phones, and the
  floating save bar only appears when the form is dirty.
- Company view: two columns above 1280px, stacked below.
- Documentation: rail + article above 1280px, single column below.
- Dashboard: the desk band stacks at 1024px and the quick links stay a 2×2
  grid on phones.

## Screenshots

All files are in `screenshots/`.

- `companies-all.png` — All Companies, 1440px, five companies, tabs and rail.
- `companies-tablet.png` — 1024px record card.
- `companies-phone.png` — 390px company cards with View and ⋯ actions.
- `companies-dark.png` — 1440px dark.
- `companies-bangla.png` — 1024px Bangla.
- `company-view.png` — the dossier at 1440px.
- `company-view-phone.png` — the dossier stacked at 390px.
- `company-view-dark.png` — the dossier in dark.
- `company-settings.png` — the identity band, section index and form.
- `company-settings-tablet.png` — 1024px stacked settings.
- `company-settings-phone.png` — 390px settings with section chips.
- `company-settings-dark.png` — settings in dark.
- `company-settings-bangla.png` — settings in Bangla at 1024px.
- `dashboard.png` — the desk band and the six widget groups at 1440px.
- `dashboard-phone.png` — the phone desk band and grouped widgets.
- `dashboard-dark.png` — the dashboard in dark.
- `dashboard-bangla.png` — the dashboard in Bangla at 1024px.
- `documentation.png` — the reader at 1440px.
- `documentation-tablet.png` — 1024px article with chip rail.
- `documentation-phone.png` — 390px reader.
- `documentation-dark.png` — the reader in dark.
- `documentation-bangla.png` — the reader in Bangla at 1024px.

The demo database has five companies, one document category set and six seeded
guides. The guides were added to the local demo database for the screenshots;
they are not part of the commit.

## Verification

- `php artisan test tests/Feature/CompanyGeneralDocsPilotTest.php` — 6 passed,
  47 assertions. Covers the list layer and tabs, the dossier, the settings
  identity band and anchors, the guide reader, the dashboard groups and the
  theme hooks.
- The affected existing files: Company settings, Documentation module,
  Business overview layout, Dashboard colour/drilldown/summary cards, Customer
  due, Low stock, Admin navigation clusters, English/Bangla leftovers,
  settings Bangla, multi-company isolation, info-tip guard and translation
  parity — 109 passed, 41,020 assertions.
- `npm run build` with `NODE_OPTIONS=--max-old-space-size=4096`.
- Playwright at 1440, 1024 and 390px, light, dark and Bangla; no horizontal
  overflow on the company list, dossier, settings, documentation or dashboard.

## Known limits

- The six-month chart's month labels are still the report service's English
  short month names; the dashboard labels around them are translated.
- The dashboard tables keep the widget table design rather than the main list
  rail; they are alert tables inside the dashboard, not list pages.
- Company settings still saves the whole form in one action. This batch only
  changed the surface; no second save flow was added.
