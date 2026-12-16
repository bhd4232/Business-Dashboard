# ERP page audit — design rollout

> Generated 2026-11-14 from the admin panel navigation, resource registry and page registry with a super-admin session. This is the inventory the design rollout works from; hidden-by-permission pages must be checked again per role.

## Summary

- **82 resources** and **77 pages** are registered in the admin panel.
- This audit lists **159 visible surfaces**: Tier A 10, Tier B 113, Tier C 32, exception 4.
- Orders list, Order view and New order are the **reference freeze** pages; they must not change visually when the shared layer arrives.
- The phone shell is implemented (L+ dock, minimal header, search, profile alerts); this audit covers the page interiors.

## Tiers used

| Tier | Treatment |
| --- | --- |
| **A — operational** | Header + KPI strip where meaningful, real-workflow tabs, quick filters, two-line rows, one primary action, phone cards, empty/loading states. |
| **B — supporting** | Cards, compact rows, quick filters, Open/Edit only; fewer or no KPIs. |
| **C — system/log/settings** | Filter-first dense rows, copyable IDs, section cards for settings; no decorative KPIs. |
| **Exception** | Inbox, POS/chat, scan/fraud/handover keep their specialised layout; only tokens, header and buttons are shared. |

## Tier A pages and KPI owner input

KPI **numbers and definitions are not invented here**. The owner approves the metrics below before the pilot; where no decision exists the page uses a plain header + filters, not an empty KPI row.

| Page | Candidate KPI strip (owner to approve) |
| --- | --- |
| Orders | Open orders, today’s orders, due amount, confirmed-but-unshipped, returns. |
| Customers | New customers, active customers, due balance, at-risk customers. |
| Products | Active products, low stock, out of stock, stock value. |
| Vouchers | This month’s vouchers, pending approval, debit/credit total, cash/bank movement. |
| Expenses | This month’s expenses, unpaid, top category, cash/bank paid. |
| Purchases | Open purchases, received this month, owed to suppliers, landed cost pending. |
| Courier bookings | In transit, delivered this month, failed/returned, COD due. |
| Resellers | Active resellers, pending withdrawals, commission due, reseller sales this month. |
| Quotations | Open quotations, expiring this week, converted this month, value. |

## Proposed rollout order (owner approval required)

1. **Shared layer + reference freeze** — tokens, card/fold/row/header/empty/filter/save classes; before/after screenshots of Orders list, Order view and New order.
2. **Pilot** — Customers (list/view/form), Products (list/form), Vouchers (list/form); desktop + phone, dark, empty, permission, build/tests.
3. **Wave 1 — daily sales** — Orders list/new-order, Purchases, Expenses, Customer payments, Supplier payments.
4. **Wave 2 — fulfilment/partners** — Courier bookings/dashboard, Resellers, Quotations, Supplier orders, Goods receipts.
5. **Wave 3 — master data** — Inventory (products, categories, warehouses, stock pools/movements), CRM master pages, Storefront offers/carousels/pages/payment methods.
6. **Wave 4 — money/insight** — Vouchers already piloted, Accounts, Transaction ledgers, Investment projects/investors, Reports, Ads/AI tools.
7. **Wave 5 — system/settings/exceptions** — Settings, Users/Roles, logs/backups/versions, Inbox/POS/scan/fraud/handover; shared shell only.

## Shared layer required before the pilot

| Layer | Purpose |
| --- | --- |
| Page header | Same title/subtitle/actions scale as Orders; phone action menu stays. |
| KPI strip | 2-up phone / 4-up desktop; values, labels and trend only where owner-approved. |
| Card + fold | One surface, one border, one radius; fold summary 48px; no nested cards. |
| List rows | Two-line operational rows; flat rows inside ledgers; status chips. |
| Filters | Quick filter pills + search; no permanent dense filter panel on phone. |
| Empty/loading | Compact one-card states; no screen-sized empty illustration. |
| Save/footer | Existing floating-save and action docks; no second save UI. |

## Full inventory

| Area | Page / resource | Path | Registered pages | Tier |
| --- | --- | --- | --- | --- |
| Ads | Ads | `/ads` | page | B |
| Ads | New meta ad campaign | `/ads/create-meta-ad-campaign` | page | B |
| Ads | Meta ad accounts | `/ads/meta-ad-accounts` | index, trash, create, edit | B |
| Ads | Ai assistant | `/ads/meta-ads-ai-assistant` | page | B |
| Ads | Dashboard | `/ads/meta-ads-dashboard` | page | B |
| Ads | Events manager | `/ads/meta-events-manager` | page | B |
| AI Tools | Ai tools | `/ai-tools` | page | B |
| AI Tools | Image generation | `/ai-tools/image-generation` | page | B |
| AI Tools | Image governance | `/ai-tools/image-governance` | page | B |
| AI Tools | Image library | `/ai-tools/image-library` | page | B |
| AI Tools | Tool menu | `/ai-tools/tool-menu` | page | B |
| AI Tools | Video generation | `/ai-tools/video-generation` | page | B |
| AI Tools | Video governance | `/ai-tools/video-governance` | page | B |
| AI Tools | Video library | `/ai-tools/video-library` | page | B |
| Company | Company management | `/company-management` | page | B |
| Company | Companies | `/company-management/companies` | index, create, view, edit | B |
| Company | Company settings | `/company-management/company-settings` | page | B |
| Courier | Courier | `/courier` | page | B |
| Courier | Courier bookings | `/courier/courier-bookings` | index, view | A |
| Courier | Handover sheet | `/courier/courier-handover-sheet` | page | B |
| Courier | Dashboard | `/courier/courier-merchant-dashboard` | page | B |
| Courier | Payments | `/courier/courier-payment-history` | page | B |
| Courier | Courier providers | `/courier/courier-providers` | index, create, edit | B |
| Courier | Courier returns | `/courier/courier-returns` | index | B |
| Courier | Courier status logs | `/courier/courier-status-logs` | index | C |
| Courier | Courier webhook logs | `/courier/courier-webhook-logs` | index | C |
| Courier | Customer blacklists | `/courier/customer-blacklists` | index, create, edit | B |
| Courier | Customer risk events | `/courier/customer-risk-events` | index | B |
| Courier | Customer risk profiles | `/courier/customer-risk-profiles` | index | B |
| Courier | Customer risk reviews | `/courier/customer-risk-reviews` | index | B |
| Courier | Risk settings | `/courier/customer-risk-settings` | page | B |
| Courier | Fraud checker | `/courier/fraud-checker` | page | B |
| Courier | Scan parcels | `/courier/scan-parcels` | page | B |
| CRM | Crm | `/crm` | page | B |
| CRM | Agent desk | `/crm/agent-desk` | page | B |
| CRM | Ai inbox report | `/crm/ai-inbox-report` | page | Exception |
| CRM | Setup checklist | `/crm/ai-setup-checklist` | page | B |
| CRM | Amazon ses | `/crm/amazon-ses` | page | B |
| CRM | Broadcasts | `/crm/broadcasts` | index, create, edit | B |
| CRM | Faqs | `/crm/company-faqs` | index, trash, create, edit | B |
| CRM | Connect whatsapp app | `/crm/connect-whats-app-business-app` | page | B |
| CRM | Ai / team activity | `/crm/conversation-activity` | page | B |
| CRM | Chat channels | `/crm/conversation-channels` | index, create, trash, edit | B |
| CRM | Email inbox | `/crm/email` | page | B |
| CRM | Email delivery | `/crm/email-delivery` | page | B |
| CRM | Email inbox settings | `/crm/email-inbox` | page | Exception |
| CRM | Email templates | `/crm/email-templates` | page | B |
| CRM | Inbox | `/crm/inbox` | page | Exception |
| CRM | Knowledge base | `/crm/knowledge-documents` | index, trash, create, edit | B |
| CRM | Leads | `/crm/leads` | index, create, trash, view, edit | B |
| CRM | Needs attention | `/crm/needs-attention` | page | B |
| CRM | Quick replies | `/crm/quick-replies` | index, trash, create, edit | B |
| CRM | Quotations | `/crm/quotations` | index, create, trash, edit | A |
| CRM | Sales automation | `/crm/sales-automation` | page | B |
| CRM | Sales follow-ups | `/crm/sales-follow-ups` | page | B |
| CRM | Support chat | `/crm/support-chat-settings` | page | Exception |
| CRM | To chase | `/crm/to-chase` | page | B |
| CRM | Unanswered questions | `/crm/unanswered-questions` | page | B |
| CRM | Whatsapp web login | `/crm/whats-app-web-login` | page | B |
| Documentation | Documentation | `/documentation` | page | B |
| Finance | Finance | `/finance` | page | B |
| Finance | Accounts | `/finance/accounts` | index, create, trash, view, edit | B |
| Finance | Expense categories | `/finance/expense-categories` | index, create, trash, view, edit | B |
| Finance | Smart scans | `/finance/expense-scans` | index, create, view, edit | B |
| Finance | Expenses | `/finance/expenses` | index, create, trash, view, edit | A |
| Finance | Transaction ledgers | `/finance/transaction-ledgers` | index, view | C |
| Finance | Vouchers | `/finance/vouchers` | index, create, trash, view, edit | A |
| General | Dashboard | `/admin` | page | B |
| General | Fund sources | `—` | — | B |
| General | Fund transfers | `—` | — | B |
| General | Investments | `—` | view | B |
| Inventory | Inventory | `/inventory` | page | B |
| Inventory | Categories | `/inventory/categories` | index, trash, create, view, edit | B |
| Inventory | Products | `/inventory/products` | index, create, bulk-stock, trash, view, edit | A |
| Inventory | Stock movements | `/inventory/stock-movements` | index, create, view, edit | B |
| Inventory | Stock pools | `/inventory/stock-pools` | index, create, trash, bulk-link, edit | B |
| Inventory | Stock by warehouse | `/inventory/warehouse-stock-report` | page | B |
| Inventory | Transfer history | `/inventory/warehouse-transfer-history` | page | B |
| Inventory | Warehouses | `/inventory/warehouses` | index, create, trash, edit | B |
| Investments | Investments | `/investments` | page | B |
| Investments | Portal agreements | `/investments/agreement-templates` | index, trash, create, edit | B |
| Investments | Channel partners | `/investments/channel-partners` | index, create, view, edit | B |
| Investments | Exchange rates | `/investments/exchange-rates` | index, trash, create, edit | B |
| Investments | Investment projects | `/investments/investment-projects` | index, create, trash, view, edit | B |
| Investments | Investor drafts | `/investments/investor-drafts` | index, trash, edit | B |
| Investments | Investor groups | `/investments/investor-groups` | index, create, view, edit | B |
| Investments | Investor portal settings | `/investments/investor-portal-settings` | page | B |
| Investments | Investor requests | `/investments/investor-requests` | index | B |
| Investments | Investors | `/investments/investors` | index, create, view, edit | B |
| Investments | Payout batches | `/investments/payout-batches` | index, view | B |
| Investments | Project settlements | `/investments/project-settlements` | index, view | B |
| Purchasing | Purchasing | `/purchasing` | page | B |
| Purchasing | Goods receipts | `/purchasing/purchase-receipts` | index, create, view, edit | B |
| Purchasing | Purchases | `/purchasing/purchases` | index, create, trash, view, edit | A |
| Purchasing | Account entries | `/purchasing/supplier-account-adjustments` | index | B |
| Purchasing | Supplier imports | `/purchasing/supplier-imports` | index | B |
| Purchasing | Supplier orders | `/purchasing/supplier-orders` | index, create, view, edit | B |
| Purchasing | Supplier payments | `/purchasing/supplier-payments` | index, create, trash, view, edit | B |
| Purchasing | Suppliers | `/purchasing/suppliers` | index, trash, create, view, edit | B |
| Reports | Reports | `/reports` | page | B |
| Reports | Reports | `/reports/reports` | page | B |
| Reports | Supplier product account | `/reports/supplier-product-account` | page | B |
| Reports | Supplier report | `/reports/supplier-report` | page | B |
| Resellers | Resellers | `/resellers` | page | B |
| Resellers | Reseller profits | `/resellers/reseller-commissions` | index | B |
| Resellers | Deposit entries | `/resellers/reseller-deposits` | index | B |
| Resellers | Reseller levels | `/resellers/reseller-levels` | index, trash | B |
| Resellers | Withdrawal requests | `/resellers/reseller-payout-requests` | index | B |
| Resellers | Products | `/resellers/reseller-product-prices` | index | A |
| Resellers | Reseller sales report | `/resellers/reseller-sales-report` | page | B |
| Resellers | Reseller settings | `/resellers/reseller-settings` | page | B |
| Resellers | Variations | `/resellers/reseller-variation-prices` | index | B |
| Resellers | Resellers | `/resellers/resellers` | index, trash, view, edit | A |
| Sales | Sales | `/sales` | page | B |
| Sales | Customer payments | `/sales/customer-payments` | index, create, trash, view, edit | B |
| Sales | Customers | `/sales/customers` | index, trash, create, view, edit | A |
| Sales | Orders | `/sales/orders` | index, create, view, edit | A |
| Settings | Settings | `/settings` | page | C |
| Settings | App versions | `/settings/app-versions` | page | C |
| Settings | Audit logs | `/settings/audit-logs` | index, view | C |
| Settings | Backups | `/settings/backups` | page | C |
| Settings | Cloud storage | `/settings/cloud-storage-settings` | page | C |
| Settings | Deployment settings | `/settings/coolify-deployment-settings` | page | C |
| Settings | Deployment errors | `/settings/deployment-errors` | index, view | C |
| Settings | Documentation articles | `/settings/documentation-articles` | index, trash, create, edit | C |
| Settings | Email log | `/settings/email-logs` | index | C |
| Settings | Smart scan | `/settings/expense-scan-settings` | page | C |
| Settings | Image providers | `/settings/image-provider-settings` | page | C |
| Settings | Integrations | `/settings/integrations` | page | C |
| Settings | Login security | `/settings/login-security-settings` | page | C |
| Settings | Logs | `/settings/logs` | page | C |
| Settings | Media hub | `/settings/media` | index | C |
| Settings | Mobile crash reports | `/settings/mobile-crash-reports` | index, view | C |
| Settings | Order whatsapp card | `/settings/order-whats-app-card` | page | C |
| Settings | Product setup | `/settings/product-setup` | page | C |
| Settings | Prompt enhancer | `/settings/prompt-enhancer-settings` | page | C |
| Settings | Push notifications | `/settings/push-notification-settings` | page | C |
| Settings | R2 backups | `/settings/r2-backups` | page | C |
| Settings | Release notes | `/settings/release-notes` | page | C |
| Settings | Sms dashboard | `/settings/sms-dashboard` | page | C |
| Settings | Sms log | `/settings/sms-logs` | index | C |
| Settings | User roles | `/settings/user-roles` | index, trash, create, edit | C |
| Settings | Users | `/settings/users` | index, trash, create, view, edit | C |
| Settings | Video providers | `/settings/video-provider-settings` | page | C |
| Shipping | Containers | `/containers` | index, create, edit | B |
| Shipping | Shipments | `/shipments` | index, create, edit | B |
| Site | Site | `/storefront` | page | B |
| Site | Offers | `/storefront/offers` | index, trash, create, edit | B |
| Site | Product carousels | `/storefront/product-carousels` | index, trash, create, edit | B |
| Site | Product reviews | `/storefront/product-reviews` | index, trash | B |
| Site | Incomplete checkouts | `/storefront/storefront-cart-records` | index, view | B |
| Site | Storefront checkout attempts | `/storefront/storefront-checkout-attempts` | index | C |
| Site | Storefront complaints | `/storefront/storefront-complaints` | index, edit | B |
| Site | Storefront meta events | `/storefront/storefront-meta-events` | index | C |
| Site | Storefront pages | `/storefront/storefront-pages` | index, trash, create, edit | B |
| Site | Payment methods | `/storefront/storefront-payment-methods` | index, trash, create, edit | B |
| Site | Storefront payments | `/storefront/storefront-payments` | index | B |
| Site | Storefront settings | `/storefront/storefront-settings` | index, create, edit | B |
| Site | Storefront slides | `/storefront/storefront-slides` | index, trash, create, edit | B |

## Audit findings

- The admin panel has **82 resources** but only a subset are high-traffic daily work; treat logs, settings and AI tools as Tier C/B, not card-heavy dashboards.
- Several registered resources are cluster landing pages or read-only logs; the wave plan must cover list/view/form pages, not every route equally.
- Inbox, Email inbox, support chat, scan parcels, fraud checker and handover sheet are layout exceptions; changing their cards would break their workflows.
- Some resources have no index route in the current registry (`fund sources`, `fund transfers`, `investments`). They are hidden or reached from another page; fix the route/registry separately, not by inventing a list page.
- Orders list/view/new-order are already the reference design; the shared layer must be a no-op there after the freeze check.

## Open owner decisions

1. Approve the Tier A pages and the actual KPI numbers/definitions (or say “no KPI” for a page).
2. Approve the wave order above, or move pages between waves.
3. Confirm whether app-wide 90/95% screen zoom should be applied in production; it scales the frozen order action dock and needs an exception. Screen crops at 90/95% and a CSS-zoom probe were checked 2026-12-16 (`docs/design/screen-zoom-qa/`); production zoom remains off.
4. Confirm whether the per-error Retry/Details center is required now; `DeploymentError` currently has no retry contract.

No page code is changed by this audit. The next implementation step is the shared layer + Customers/Products/Vouchers pilot after decisions 1–2.

## Completed since this audit

- **2026-12-16 — Phone bulk actions on custom phone-card lists.** The bespoke phone-card layouts hid Filament's selection column along with the desktop cells, so Products, Customers, Offers, Resellers and the other bulk-enabled card lists could only be selected on desktop. One phone-only (≤767px) grid rule in `theme.css` now keeps the selection checkbox in a `1.75rem` leading column beside the card (card in column 2, actions underneath), restores the selection cell hidden by the resource card CSS, gives the checkbox a `1.25rem` box with the theme accent and keeps Filament's focus ring. The existing selection indicator, Select all/Deselect all, bulk-actions trigger, selected-row highlight and Bangla strings work unchanged. Crawl of 182 simple admin GET routes at 390 and 320: 60 phone-card pages checked, all 31 bulk-enabled card pages show the checkbox on every card row, 0 overflow, 0 missing checkbox, 0 overlap; light/dark/Bangla/dark+Bangla at 390/320 and desktop 1440 unchanged. On a fresh DB copy at 390, tapping a checkbox selects without navigating, Select all 18 selects across pages, the Move to trash menu opens the bottom-sheet delete modal, and DELETE + reason + note moved 16 products to trash (2 shared-pool sources kept with their existing notification). New `PhoneCardBulkSelectionTest` 2 (19), related pilot/CSS/parity run 39 (44,570), `vite build`; 26 screenshots and notes in `docs/design/phone-bulk-actions/`.

- **2026-12-16 — Dark + Bangla sweep of admin list pages.** All 59 admin list/table pages plus the Admin Dashboard were swept in dark mode and Bangla at 320, 390 and 1440: 0 page overflow, 0 clipped interactive/heading labels, 0 large light surfaces left in dark, 0 real outside elements (only decorative SVG paths on the two AI media libraries), 0 app console errors. The visual pass caught raw enum labels on custom phone cards that bypassed `__()`: Product status, Voucher status/type/transaction type, Customer risk level, Purchases/Quotations/Resellers/Supplier Orders/Courier Bookings/Storefront Complaints statuses, Expense supplier cost type, ledger type and the order relation-card payment/status labels; all 13 partials now translate through the existing en+bn keys. New `AdminListCardBanglaTest` 3 (11), affected pilot tests 36 (44,548), Bangla guards 8 (141); 20 screenshots and notes in `docs/design/dark-bangla-sweep/`.

- **2026-12-16 — QA matrix remaining checks: search paths/recents, app-error banner, 1-row & 100+ row bulk actions and screen zoom.** Phone universal search now shows the full navigation path under each page result (`Sales · Orders`, `Purchasing · Supplier Orders`, …) and the section path under record results, remembers the last five searches in `localStorage` with a `Clear` action, supports ArrowUp/ArrowDown/Enter, and navigates explicitly when a result is clicked. The last missing app-error piece, a compact persistent banner below the header (`App errors need attention` + count, latest message, View errors, dismiss for the session) was added for super admins with open deployment errors; avatar danger ring/badge, pinned profile row, error center actions and clearing after deleting the error were verified in light/dark/Bangla at 1440/390/320. Bulk actions were audited on an isolated DB copy: one-row Deployment Errors and a full phone one-order trash flow (`DELETE` confirm → success, no overflow), 126-customer Select all across 13 pages and batch delete in ~2.6s, 138-product list (14 pages, ~2.0–2.4s warm); custom phone-card lists (Products/Customers/Offers/Resellers) keep bulk actions desktop-only as before. Screen crops at 320×90% (288×649) and 390×95% (371×762) cover search/recents, results, More/company sheets, toast and Order view dock, plus a CSS-zoom probe with 0 clipped fixed elements. New strings: `Recent searches`, `App errors need attention`, `View errors` (en+bn). Formatted/focused tests 42 passed (44,524 assertions), build passed; 20 screenshots in `docs/design/qa-matrix-remaining/` and 12 crops + board in `docs/design/screen-zoom-qa/`.

- **2026-12-16 — QA matrix edge checks: All Companies, app upgrade notice and 320px phone.** App upgrade notice measured on desktop 1440 and phone 390/320: version, Upgrade confirmation modal, Not now/Escape, Later hiding until reload, profile-menu fallback, dark mode all pass; fixed the notice overlapping the two-button create save bar by 32px (new 13.25rem stacking offset) and lowered notice/save-bar z-index from 44/45 to 33/34 so they no longer intercept Filament modals (z 40) or bottom sheets/scrim (z 35/40); notice buttons now use the 2px focus ring. All Companies super-admin crawl of 92 admin pages at 1440/390 found Support chat settings 500 (null company) and Agent Desk 409; both now show the standard "Select a company first" empty state (new en+bn descriptions, Publish hidden, save/test guarded), all other 90 pages clean with 12 dashboard cards loaded. 320px crawl of all 92 pages: 0 page overflow, 0 errors; fixed phone empty-list layout (empty state now a full-width card after tabs, search no longer squeezed to 28px), SMS Dashboard/Release Notes hero overflow (settings shell grid constrained to 288px), Backups infolist encryption badge clipping, and Release Notes "Awaiting your approval" ellipsis (section-header badge wraps at ≤480px). Bottom nav/company/quick-create 50px equal circles, sheets above notice/save, profile menu, Order view dock and company sheet All Companies Current verified at 320. New `AllCompaniesPagesTest` 1 (9), `PageHeaderMobileMenuTest` 10 (46), combined 52 (40,649), build; 19 screenshots and notes in `docs/design/qa-matrix-edge/`.
- **2026-12-16 — Keyboard-only and 200% zoom QA.** The QA matrix's keyboard
  and zoom rows were run across all 92 admin pages (102 navigation links minus
  the 10 `/admin/investments/*` redirects to the IMS office). First keyboard
  sweep: 4,990 controls at 1440px and 2,498 live controls at 390px, finding
  615 desktop and 570 phone controls without a visible focus indicator (plus
  1,588 controls whose focus only changed a background tint). Final sweep
  tested 5,013 controls at 1440px and 2,507 live controls at 390px with 0
  Tab-reachable controls lacking a visible ring. Fixed: restored 2px focus
  outlines for all buttons, table/list/tab/icon/filter/select/badge controls,
  search field wrappers, sidebar links, dropdown rows, language options and
  FilePond upload roots in the admin and shared IMS list themes; closed
  phone/tablet sidebar is hidden from Tab order (20 invisible stops removed per
  page); drilldown stat cards on Dashboard, Accounts, Expenses and
  VoucherSummaryWidget are now keyboard `role="button"` cards with Enter/Space
  activation, modal Escape and focus return; phone More/Quick
  create/Company sheets trap focus via `x-trap`, More level navigation focuses
  the visible Back/next row, and Escape returns focus to the opener; phone
  search traps Tab and restores focus to the search trigger; dropdown menus
  restore focus to their trigger on Escape. All 92 pages loaded 200 with **0
  page-level horizontal overflow** at 640, 720 and 960 CSS px
  (1280/1440/1920 screens at 200%); only the Reports matrix, Orders/Logs tab
  strips and at 960px tablet-width generic list tables scroll inside their own
  container. New `KeyboardFocusTest` 4 (60), related run 65 (629), build;
  notes and 22 screenshots in `docs/design/keyboard-zoom-qa/`.
- **2026-12-12 — Logs desktop lists compacted.** Owner feedback on the
  Settings/System batch: the eight log tabs kept the old airy desktop grid. All
  tabs now share dense 38–56px rows with a 1.75rem identity tile, hairline
  separators, dotted status chips, compact `d M, H:i` dates and one-line
  truncated reasons/errors with the full text in the tooltip. SMS and Email start
  on the time + result, Audit on the date + action, Meta events and the two
  Courier logs keep their record identity, and Deploy errors / Mobile crashes
  fold the date, app version and device into the identity description. The empty
  state and the warning banner are shorter; phone cards, filters, search, sort,
  permissions, actions and stored values are unchanged. Notes and screenshots:
  `docs/design/settings-system-pilot/`.
- **2026-12-12 — Settings/System batch.** The last 25 admin pages joined the
  quiet surface. Every Settings page opens on an identity band (icon, eyebrow,
  title, one-line description, live status chips); sections are warm cards and
  forms keep their exact fields, validation and save rules. Logs, Email/SMS/Audit
  logs, Deployment Errors, Mobile Crash Reports and Documentation Articles keep
  their filter-first read-only tables and gain one record card per row on a
  phone; Users and User Roles show the email/slug under the name and a translated
  Active badge. R2 Backups, SMS Dashboard, App Versions, Release Notes,
  Integrations and Backups keep every figure, forecast, action, tab and
  permission; no KPI or count was added. 80 new strings are in English and
  Bangla. Targeted suites (Cloud storage, Coolify, providers, prompt, push,
  integrations, logs, R2, backups, users/roles, docs, crashes, info-tip and
  Bangla) pass; one pre-existing integrations test crashes the sandbox natively
  on the untouched tree too. Notes and screenshots:
  `docs/design/settings-system-pilot/`.
- **2026-12-11 — Dashboard density pass.** The admin dashboard is shorter:
  page gap ~11px, grid gap 12px desktop and ~6px phone, compact card headers,
  table toolbars, search and pagination, and no table-card shadow. Business
  Overview uses six columns at 1280px+ (two rows for 12 stats), the six-month
  chart is 17rem, and the Top performers rows are smaller with a two-column
  tablet layout. Below 1280px the three Needs-attention tables — Low Stock
  Notifications, Customer Due Notifications and Customer Risk Alerts — are
  compact record rows (name, one alert figure, icon actions, translated meta
  strip) instead of a sideways-scrolling grid, which also fixes the risk
  table clip at the 1024px expanded sidebar. Figures, queries, permissions,
  drilldowns, search, sort, pagination and actions are unchanged. Full-page
  screenshots are ~15% shorter at 1440px and ~24% shorter at 390px. Notes and
  screenshots: `docs/design/dashboard-density/`.
- **2026-12-10 — Company, General and Documentation batch.** The Companies
  list joined the list language with All/Active/Inactive tabs, an ink rail, a
  building identity tile, status chips and one card per company below 1280px;
  row actions are a primary View and an ellipsis for Edit/Delete. The company
  record is a dossier: identity band, invoice/currency/timezone/colour facts,
  and Contact, Storefront, Registration, Branding and Record sheets in two
  columns. Company settings opens on the same identity band and a sticky
  section index (Business Profile, Branding, Dashboard Color, Invoice Settings,
  Purchase Documents, Shipping Zones) above the unchanged form and save action.
  The Admin Dashboard opens on a dark Business desk band with the day, company
  and four permission-aware quick links, then groups the existing widgets under
  Money today, The last six months, Top performers, Customer health, Needs
  attention and Operations; empty groups disappear. The six-month chart is full
  width at 20rem. Dashboard widget and stat labels now pass through the
  translation layer, so they read in Bangla, as do the six-month chart's month
  labels (2026-12-14). The Documentation page is a guide
  reader: a dark library band with search, a category rail of published guides
  with hover/focus and chevrons, and one warm article sheet; the rail becomes a
  chip list on tablet and phone. No count, filter, permission, route, money
  definition or Tier A KPI changed, and no decorative KPI was added. The
  `/investments` cluster root still redirects to the already-redesigned Investor
  groups, so no standalone page was invented. Notes and screenshots:
  `docs/design/company-general-docs-pilot/`.
- **2026-12-10 — Site + Shipping batch.** Incomplete checkouts, Checkout
  attempts, Storefront payments, Containers and Shipments joined the list
  language; the Meta Events table used inside Integrations and Logs got the
  same identity and status treatment. Each list has status/outcome tabs with
  counts, the ink column rail, two-line identity rows with record-icon tiles,
  translated status chips, and one card per record on phones. The incomplete
  checkout record page is now a cart sheet with a hero, cart lines, contact
  facts and a recovery timeline. Payments show the invoice identity and keep
  Verify/Reject as quiet row buttons; the legacy "Payment #id" fallback covers
  rows with no invoice or order. Containers and Shipments gained grouped forms
  (Container/Route/Schedule/Notes and Shipment/Links/Schedule/Notes), and the
  purchase page's Shipment & Container Tracking table uses the same identity,
  chips and Bangla-local dates. Between 1024px and 1279px these tables become
  cards instead of clipping next to the expanded sidebar. No count, filter,
  permission, money definition, destination or Tier A KPI changed, and no new
  KPI was added. Notes and screenshots: `docs/design/site-shipping-pilot/`.
- **2026-12-10 — Supplier report rebuilt as a product dossier.** The owner
  rejected the 2026-12-07 Atlas tables on this page — the 11- and 13-column
  tables clipped, eight equal KPI boxes repeated the same weight, and the
  per-product chapters were a wall of small tables — and picked Dossier from
  three HTML directions. The page now opens on the supplier band, a six-fact
  strip and a record rail: products with sold, stock and net; purchases with
  date, number, billed, landed and net. One product account is the workspace:
  a six-segment units flow with the check line, the price ladder and sales
  source, the product profit statement, expandable batch records with a full
  total strip, and the stock check. Selecting a purchase swaps in its receipt
  (eight figures plus that purchase's product lines) with a back button;
  supplier details and the overall profit working are disclosures. No wide
  tables remain, and every figure from Purchase dates, Products overview and
  the batch table is still present. No count, filter, permission, money
  definition, export, destination or Tier A KPI changed; the PDF template is
  unchanged. Notes and screenshots: `docs/design/supplier-report-dossier/`.
  The PDF export followed into the same dossier language on 2026-12-14: A4
  portrait cover (supplier band, facts, supplier details, profit working,
  product rail, purchase receipts) and one product account page per product
  with units flow, prices/sales source, profit, batch records and stock check;
  the dense 11–13-column tables are gone and every figure remains
  (`docs/design/supplier-report-pdf/`). On 2026-12-15 the phone filter card
  became a disclosure: with a supplier loaded it starts as one compact summary
  row (supplier, chosen product, period plus Show/Hide); with no supplier
  selected it starts open. Filters, queries, counts and permissions are
  unchanged. This supersedes the supplier-report part of the 2026-12-07 entry
  in `docs/design/purchasing-atlas-pilot/`.
- **2026-12-15 — Limited-role admin audit (Manager / Sales Staff).** Every
  visible admin link was checked for both built-in roles at 1440px and 390px
  (Sales Staff 88 visits, Manager 62 pages + 10 expected IMS-office redirects;
  no overflow or console errors), with forbidden pages returning 403 and
  row/header actions following the role. Fixed four permission-hidden issues:
  Business Overview shows only the cards the role's module permissions open
  (6 for Sales Staff, 12 for Manager) with permission-gated drilldown actions
  and adaptive grid columns; Top Business Performers hides Top Suppliers
  without `purchasing.view` and uses 2/3/1-column cards; Vouchers KPI cards and
  tabs count only the user's own vouchers without `voucher.view_all`; the
  Events Manager Integrations link shows only when `Integrations::canAccess()`.
  Dashboard group subtitles and chart lines follow the visible widgets, and a
  dashboard-only custom role gets the desk band without business widgets. New
  `LimitedRoleLayoutTest` (10 tests) + Meta Events test; notes and 16
  screenshots in `docs/design/limited-role-audit/`.
- **2026-12-15 — Supplier report phone filters collapse.** Below 768px the
  filter card on `/reports/supplier-report` is a compact summary row with the
  current supplier/product/period and a Show/Hide toggle; tapping opens the
  same four fields in two columns. No supplier selected starts open, the panel
  stays open across Livewire updates, and desktop/tablet keep the always-open
  card. No filter, query, count, permission or translation key changed.
- **2026-12-15 — Supplier report dossier links and long rails.** The report
  keeps filters, the open product account (`account`) and the open receipt
  (`receipt`) in the URL; account/receipt changes push history so browser
  Back/Forward move between them, reload/share keeps the place, and an unknown
  id falls back to the first product. The receipt header links to the purchase
  view when the user may open purchases (`purchasing.view`). Below 768px both
  rail groups cap at four records with Show all products/purchases and Show
  fewer controls; the selected record stays visible when collapsed, while
  tablet/desktop keep the full rail. Four new labels are translated in both
  languages; counts, queries, filters, permissions, calculations and PDF
  routes are unchanged. Tests: SupplierReportTest 22 (165), combined 30 (226),
  related 65 (40,785); notes and screenshots in
  `docs/design/supplier-report-dossier/`.
- **2026-12-15 — SMS dashboard count explanation restored.** The Settings
  follow-up puts the original SMS-log/sent/refused explanation back inside the
  ⓘ tooltip beside the period selector (the hero had absorbed it as visible
  text); `BladePagesInfoTipTest` is green again and `--filter=InfoTip` runs 109
  passed (653 assertions). No settings, query or layout rule changed.
- **2026-11-24 — Courier operations batch.** Handover sheet, Courier dashboard,
  Payments, Courier returns, Courier status logs, Courier webhook logs, Customer
  blacklists, Customer risk events, Customer risk profiles, Customer risk
  reviews and Risk settings now use the list/form/card layer. Scan parcels and
  Fraud checker were reviewed and keep their exception layouts. Pilot notes and
  verification: `docs/design/courier-ops-pilot/README.md`. The visual pass is
  done: 20 screenshots at 1440px, 390px, 320px and 768px, plus dark mode and
  Bangla, in `docs/design/courier-ops-pilot/screenshots/`. That pass fixed a
  clipped risk-card label at 390px, a clipped table at 768px and English dates
  on Bangla pages. The Courier dashboard was rebuilt on 2026-11-29 in the
  Atlas operations layout: one dark pulse band (total plus six proportional
  status segments, each opening the booking list), a company-colour COD and
  margin panel, a six-column courier performance table whose rows open that
  courier's bookings, a wallet footer, a compact Desk rail and interactive
  recent rows (returns open a read-only details modal, consignments link to
  their view page). The 2026-11-26 Bento pass is superseded. All counts,
  provider scope and destinations are unchanged; no Tier A KPI was added.
  The full bookings list remains one click away through the header action.
- **2026-11-30 — Table system refresh.** The owner said the tables still read
  as generic grids. Main list tables now use the shared ink column rail with a
  company-colour edge, airy hairline rows and a warm hover with a brand bar.
  Courier tables add a record icon tile before the first value, row actions are
  compact neutral pills, and status chips are smaller and dotted. The handover
  sheet's custom table uses the same rail, the Payment History empty state no
  longer draws a blank header, and every remaining Filament table gets the
  quieter warm card and search-left toolbar until its page joins the list-page
  layer. No count, filter, permission, money definition, destination or Tier A
  KPI changed. Notes and screenshots: `docs/design/table-system/README.md`.
- **2026-11-30 — Courier dashboard ledger rails.** The owner marked the
  Delivery performance table, the Desk rail and both recent-record cards. They
  now carry the same ink rail, tracked labels and brand edge as the admin
  lists: performance gets the full column rail, Desk gets Queue / Open, and the
  recent cards get Return / Status and Consignment / Status with a record icon
  tile and trailing chevron. Rows use hairlines and a warm hover with the brand
  bar. Queue and Consignment were added to both language files. No count,
  filter, permission, money definition, destination or Tier A KPI changed.
  Screenshots recaptured in `docs/design/courier-ops-pilot/`.
- **2026-12-06 — Purchasing + Reports batch.** The two remaining Purchasing
  lists (Supplier imports, Account entries) now use the shared ink-rail ledger
  and phone cards; New Account Entry moved to the page header and the entry
  row actions are Edit plus Delete under the `⋯` menu. Supplier report and
  Supplier product account moved to the warm report surface: compact filter
  bar, quiet stat and fact tiles, uppercase card rails and hairline report
  tables, with the dense tables scrolling horizontally on phones. No count,
  filter, permission, money definition, export or destination changed. The
  visual surface was superseded on 2026-12-07 by the Atlas pass below; the
  create/trash and ledger behaviour stays. Notes and screenshots from this
  pass: `docs/design/purchasing-reports-pilot/`.
- **2026-12-07 — Purchasing + Reports redo in Atlas Operations.** The owner
  rejected the 2026-12-06 visual surface and picked Atlas Operations. Supplier
  imports and Account entries now open with the Courier dashboard's dark pulse
  band; each status/type in the legend is a button that moves the big figure,
  its caption and the pipe emphasis and filters the table (`?status=`,
  `?type=`), and the big figure clears back to all. The company-colour panel
  is the review queue on imports and the latest entry plus new-entry shortcut
  on entries. Both lists keep the shared ink-rail ledger, identity tiles and
  phone cards. Supplier report gets a dark supplier band (chosen range,
  purchases, net profit, Download PDF), one quiet stat strip and ink-rail
  section headings; Supplier product account gets a hairline fact strip and
  the same rails. The duplicate status/type SelectFilters moved into the pulse
  band; no filter, count, permission, money definition, export, destination or
  Tier A KPI changed. Notes and screenshots:
  `docs/design/purchasing-atlas-pilot/`.

## Admin batches — complete

The Settings/System batch (25 pages) was the last admin block and was finished
on 2026-12-12 (commits 635d4e29, b38e2118; notes and screenshots:
`docs/design/settings-system-pilot/`): Users, User roles, Login security; Audit
logs, Email log, SMS log, SMS dashboard, Logs, Deployment errors, Mobile crash
reports; Backups, R2 backups, Cloud storage, Deployment settings, App versions,
Release notes; Integrations, Image providers, Video providers, Smart scan,
Prompt enhancer, Product setup, Push notifications, Order WhatsApp card,
Documentation articles. Media hub and the Settings landing page were already
covered separately. Earlier waves (Tier A, CRM, Site, Shipping, Inventory,
Investor, Reseller, Ads/AI, Finance) are recorded in their
`docs/design/*-pilot/` folders, and the portal rollout is complete below.

## Portal rollout

The admin rollout is complete. The portals keep their own approved shell, but
the shared list and phone-first rules now apply inside them too.

| Portal | Status | Notes |
| --- | --- | --- |
| IMS Office | First batch done 2026-12-14 | Home, all reused admin lists and relation managers, record heads, settings and companies. Notes and screenshots: `ims-office-pilot/`. |
| Investor | Audited 2026-12-14 | All signed-in pages at 360/768/1024; no code changes needed. |
| Reseller | First batch done 2026-12-14 | Header wrap, Orders cards below 1400px, ink-rail desk lists, method tiles, real empty states and 360px stat figures. 599 reseller tests, dark/Bangla checked. Notes and screenshots: `reseller-portal-pilot/`. |
| Trade | First batch done 2026-12-14 | Two-row menu at 1024–1279px, ink-rail lists with identity marks and soft row actions, compact phone sort, real empty cards, bottom-sheet actions and a full-width sign-in band. 77 trade tests, Bangla checked. Notes and screenshots: `trade-portal-pilot/`. |
