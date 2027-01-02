# ZamZam ERP Dashboard - Project Guide

এই গাইডটি নতুন developer, maintainer, অথবা AI agent-কে project-এর বর্তমান অবস্থা দ্রুত বুঝতে সাহায্য করার জন্য। কাজ শুরু করার আগে এই ফাইল এবং `ERP_PHASE_ROADMAP.md` পড়ুন।

## 1. Project Overview

- Project type: China to Bangladesh wholesale ERP management app
- Backend framework: Laravel 12
- Admin panel: Filament 4
- Frontend build tool: Vite
- Styling stack: Tailwind CSS 4
- Admin route: `/admin`
- Public route: `/`
- Main business focus: product inventory, purchase costing, sales invoice, supplier/customer due, accounts, reports, and audit trail
- Architecture: single application and database with company-wise business data isolation
- Delivery support: company-specific manual/custom courier and Steadfast API integration

## 1.1 Current Platform Foundations

### Multi-Company System

The application now supports multiple companies inside one Laravel installation and one database.

Core companies:

- Garments Machinery Company (`GM`)
- Solar Items Company (`SOL`)
- Gadget Items Company (`GAD`)
- Gift Items Company (`GFT`)

Important behavior:

- `companies` stores company profile, branding, currency, timezone, invoice prefix, active state, and JSON settings.
- `company_user` assigns users to companies with a company-specific role and default-company flag.
- Super Admin can select a company or `All Companies` from the Filament top-bar switcher.
- Staff can only select companies assigned to them.
- The selected company is stored in session key `current_company_id`; `current_company_selection_explicit` distinguishes a deliberate switcher choice from an automatic fallback.
- `SetCurrentCompany` resolves the session selection and initializes `CompanyContext` for each admin request. When the session has no selection, the user's active `company_user.is_default` company is selected for both staff and Super Admin; Super Admin falls back to `All Companies` only when no active default exists. An explicit `All Companies` choice remains selected. Saving a new default while editing the signed-in user immediately updates both the active session and request context, so refreshes do not revert to `All Companies`.
- `SetCurrentCompany` is pinned before `SubstituteBindings` in the middleware priority list (`bootstrap/app.php`) so route model binding is always company-scoped; do not remove this ordering — without it an implicit binding like `/admin/orders/{order}/pdf` can resolve another company's record. Regression coverage: `tests/Feature/CrossCuttingIsolationAuditTest.php`.
- Queued jobs run without a request, so any new job touching company-scoped models must set `CompanyContext` explicitly and clear it in `finally` (see `ProcessCourierWebhook`); scheduled commands must loop per company with explicit `company_id` filters (see `SendAbandonedCartReminders`).
- `BelongsToCompany` automatically assigns `company_id` to new business records and applies `CompanyScope` to queries.
- Core business records require `company_id`; existing records were backfilled to `Main Company` during migration.
- Company-scoped models include inventory, sales, purchasing, accounts, expenses, ledger, audit, and courier models.
- Company invoice numbers use the selected company's prefix, date, and daily sequence, for example `GAD-20260623-0001`.
- Dashboard summaries, reports, and widgets follow the active company context.
- `App\Support\MoneyFormatter` is the single monetary presentation boundary: it removes insignificant decimal zeroes and renders an amount with its currency symbol (`BDT` → `৳`, `USD` → `$`, and so on). Filament money columns, entries, summaries, stat values, storefront prices, invoice/PDF/receipt values, alerts, and money input prefixes must use this convention; do not add visible `BDT ` text before an amount. Currency-code fields show the `BDT (৳)` convention as guidance.
- User create/edit screens support assigned companies and a default company.
- Company-specific profile and branding are resolved through `CompanySettingsService`.
- **Company Management** is a native Filament cluster at `/admin/company-management`. It exposes **Companies** and **Company Settings** through Filament's top sub-navigation (desktop tabs and mobile selector) while keeping one sidebar entry. Company Settings remains visible in `All Companies` mode but shows a native select-company empty state; its form and save action are available only after one specific company is selected, so profile and invoice changes can never fall through to an arbitrary default company.
- The **Companies** list follows the top-bar `CompanyContext`: selecting a company displays only that company, while explicit **All Companies** mode displays every company the signed-in user may access. A missing context fails closed rather than exposing the full list. Regression coverage: `tests/Feature/CompanySettingsTest.php`.
- Super admins can delete an unused company from the Companies list, view, or edit screen through Filament's confirmed Delete action. The legacy `Main Company` is created only by the historical multi-company migration and is no longer recreated at runtime after deletion; fallback resolution uses the oldest active existing company. `CompanyDeletionService` transactionally removes company-scoped audit metadata and generated permanent system accounts before deletion. Any remaining product, order, manual account, or other database-linked business record blocks the deletion and rolls the transaction back, so those records must be migrated or removed first.
- The Company Settings Livewire page pins its mounted company ID and rejects a save if another browser tab changes the active company, preventing stale cross-company writes.
- Invoice prefix, header/footer contact details, thank-you text, image/weight/barcode/cut-slip toggles, currency, date format, and branding are maintained per company from Company Settings. Prefixes are normalized and protected by a database unique index. Both printable and downloadable PDF invoices resolve settings from the order's own company.
- **Dashboard colour and button text:** Company Settings → **Dashboard Color** and the Companies form set `companies.dashboard_color` and `dashboard_color_foreground` (`auto` / `white` / `dark`). Filled primary buttons across the admin panel use the exact company colour (`--company-color`) and the chosen text colour (`--primary-foreground`); Auto picks white or dark from the WCAG contrast. All admin page headers use the compact Orders list header scale (20/22px title, 13px subheading, 8px rhythm, 40px actions). Important files: `App\Services\DynamicColorService`, `App\Providers\Filament\AdminPanelProvider`, `resources/css/filament/admin/theme.css`.
- **Phone floating save/create bar:** on a form page below 1024px the header submit button steps aside and a floating bar above the phone bottom navigation appears only while the form differs from its first values. It submits the real form by id; a validation error brings it back and a success notification hides it. Create pages label the action **Create** and show a non-highlighted **Save and create another** below it (the page's own `createAnother` action, form resets and stays open); edit pages have only **Save changes**. Important files: `resources/views/filament/partials/floating-save.blade.php`, `app/Filament/Concerns/HasStickyHeaderFormActions.php`, `.zz-floating-save` in `resources/css/filament/admin/theme.css`.
- Company creation must finish before its logo can be uploaded, because the immutable storage UUID does not exist until the company record is saved. Upload the logo from the edit screen after creation.
- Cross-company courier selection and booking are rejected at the service layer.
- While `All Companies` is selected, Super Admin can create a courier provider only by explicitly selecting its owner company; order booking actions still require a specific active company context.

Important files:

```text
app/Models/Company.php
app/Models/Concerns/BelongsToCompany.php
app/Scopes/CompanyScope.php
app/Services/CompanyContext.php
app/Http/Middleware/SetCurrentCompany.php
app/Http/Controllers/Admin/CompanySwitchController.php
app/Filament/Clusters/CompanyManagement.php
app/Filament/Resources/Companies/
app/Filament/Pages/CompanySettings.php
resources/views/filament/partials/company-switcher.blade.php
tests/Feature/MultiCompanyIsolationTest.php
```

### Admin home page

The home page (`App\Filament\Pages\Dashboard`, redesigned 2026-12-26) holds four figures (`HomeSummary`: today's sales, collected today, customer due, account balance), "Today's work" (`HomeTodo`: website orders to confirm, orders to book with a courier, low stock, risk reviews, chats and leads waiting; a row shows only while something waits and only to someone who may open its list) and one chart of six months of sales and purchases. The backup cards appear only while a backup is overdue or needs attention. **Home → All figures** (`AllFigures`) has every card with its pop-up list and the top products, customers and suppliers. Courier health is on the courier dashboard, customer risk figures on the risk profiles list; customers with due and low-stock products are filters of their own lists.

A new kind of waiting work is a row in `HomeTodo::checks()`: its count must come from the same rule as the list the row opens. Tests: `HomePageTest`.

### Admin menu and navigation clusters

What the `/admin` menu shows is one table, `App\Support\Menu\AdminMenu` (menu redesign, 2026-12-26). The sidebar has one entry per section, without sub-menus; a section's pages are tabs under the page title (a tab with several pages has a second row, rarely used tabs are under **More**), and **Settings** is one page of cards. On desktop the sidebar rests icon-only and expands on hover or keyboard focus. On phones the bottom bar has Home, Inbox, Sales, Menu (all sections) and "+". The top-bar search and the phone search find pages as well as records. An entry, tab or search result is shown only when the person may open the page.

| Group | Section | Tabs (rarely used ones under More) |
| --- | --- | --- |
| | Home | Today, All figures |
| Daily work | Inbox | Chat, Email, Leads, Follow-up · More: Broadcasts, Staff sheets |
| | Sales | Orders, Customers, Quotations, Payments |
| | Delivery | Courier, Scan, Handover, Risk check |
| | Products & stock | Products, Stock, Categories, Warehouses · More: Shared Stock Pools |
| | Purchasing | Purchases, Goods Receipts, Suppliers, Payments · More: Supplier Orders |
| Money and accounts | Accounts | Accounts, Vouchers, Expenses |
| | Reports | Business, Supplier, Chat & AI, SMS cost · More: Reseller sales report |
| | Investors | Projects, Investors, Requests, Payouts · More: Channel Partners, Exchange Rates |
| Online | Website | Offers, Pages & banners, Content, Reviews & complaints, Checkout · More: Site Theme, Payment Methods, Redirects, Media Hub |
| | Marketing | Ads, AI images, AI videos, Ad assistant · More: Ad Accounts, Events Manager, Tool Menu |
| | Resellers | Resellers, Prices & levels, Money in and out |
| | Settings | cards: Company, Users & security, Connections, Chat & AI, Email, Delivery/resellers/investors, App & system, Help |

**Adding a page:** register it as before (cluster, permissions) and add its class to the right tab in `AdminMenu`; `AdminMenuTest::test_every_page_of_the_panel_is_placed_in_the_menu_once` fails until it is there. A page's `$navigationSort` and `$shouldRegisterNavigation` still count (a page that does not register navigation is not listed).

Clusters (`app/Filament/Clusters/`) still give the pages their addresses (`/admin/sales/...`, `/admin/inventory/...`), access check and breadcrumbs; they no longer draw any menu. Child pages keep their own authorization rules, and every cluster root checks whether the user can access at least one child before redirecting. `Site` is the cluster behind the Website section. Hidden support resources remain hidden: Shipment and Container stay embedded in Purchases; Expense Categories and Transaction Ledgers remain routable support pages; User Roles remains reachable from Users. Fund Transfers are embedded on the Vouchers page, while the legacy Fund Source and standalone Fund Transfer resources do not register navigation or routes.

Former top-level Filament child URLs are handled by `LegacyAdminClusterRedirectController`, which preserves nested record paths and query strings. Existing custom operational URLs such as order print/PDF, report exports, CSV import/export samples, backup downloads, and private attachment downloads remain unchanged.

Important files:

```text
app/Support/Menu/{AdminMenu,MenuSection,MenuTab}.php
app/Filament/Search/AdminSearchProvider.php
app/Filament/Clusters/
app/Http/Controllers/Admin/LegacyAdminClusterRedirectController.php
app/Providers/Filament/AdminPanelProvider.php
app/Livewire/AdminBottomNavigation.php
resources/css/filament/admin/theme.css
resources/views/filament/partials/{section-tabs,sidebar-navigation,admin-bottom-navigation}.blade.php
resources/views/filament/clusters/settings.blade.php
tests/Feature/{AdminMenuTest,AdminNavigationClustersTest,AdminBottomNavigationTest}.php
```

Reports, Release Notes, Backups, and Product Setup follow Filament's native page UI patterns:

- Reports uses Filament field wrappers and inputs for filters, native tabs and metric sections, a Filament table for every report result, and table header actions for CSV/PDF exports.
- Release Notes uses Filament sections, badges, buttons, and empty states for current-release and changelog content.
- Backups uses schema sections, header actions, a native modal form for Google Drive settings, and infolist repeatable tables for backup files.
- Product Setup uses schema sections, native form controls and actions for onboarding/license changes, and an infolist checklist.
- These four pages have no page-local CSS or custom component styling. Backups and Product Setup keep only the standard Filament page wrapper in their Blade view; their content is declared in the page schema.

Verification:

```bash
php artisan test --filter='AdminMenuTest|AdminNavigationClustersTest|AdminBottomNavigationTest'
php artisan route:list --path=admin --except-vendor
```

Production migration note:

- The safe schema migration puts historical records in `Main Company` first.
- Moving real historical records from `Main Company` into Garments, Solar, Gadget, or Gift must be done with verified business mapping and backups.
- Never guess the destination company for existing production records.
- Use `php artisan companies:migrate-data {company-slug} {mapping.json} --dry-run` to validate an explicit mapping. A real run creates a database backup automatically; `--no-backup` is rejected in production.
- `docs/company-data-migration.example.json` documents the accepted aggregate mapping keys. Child purchase/order/stock/payment records move transactionally with their selected parent.
- The isolation contract test covers every current company-owned model, including courier, shipment, and container records.
- Current business decision: no bulk legacy reassignment is planned because almost all records will be entered fresh under the correct company. Any small number of historical exceptions should be reviewed and moved manually; do not run the bulk migration command without a new explicit decision.

### One timezone and the local date style (2026-12-17)

The app, the database session and every screen use one timezone from the configuration (`APP_TIMEZONE`, default `Asia/Dhaka`) and one local date style (`APP_DATE_FORMAT` `d M Y`, `APP_TIME_FORMAT` `h:i A`). Use `App\Support\LocalTime`; never a company's timezone, UTC, or the US / ISO style on a screen. The migration `2026_12_17_120000_move_stored_times_to_the_app_timezone` moved the times stored before. See `CLAUDE.md`.

### Company Media and Cloudflare R2 Storage

Cloud credentials are global infrastructure settings, while every stored business object is company-scoped. Do not create one R2 credential set per company and do not rebind Laravel's stable `public` or `local` disks at runtime.

Storage contract:

- Each company has a generated, immutable UUID `companies.storage_key`. Never derive object ownership from a mutable company name, slug, or database ID.
- Public media keys use `companies/{storage_key}/public/{area}/{filename}`. Product/category images, company/storefront logos, hero slides, page covers, imported WooCommerce images, and demo images belong here.
- Private object keys use `companies/{storage_key}/private/{area}/{filename}`. Conversation media and voucher attachments belong here and must never be exposed through `Storage::url()`.
- `r2_public` and `r2_private` are stable named cloud disks and their bucket names must be different. The public bucket is served through its configured custom domain. Every r2.dev/custom-domain public-access option must be disabled on the private bucket; the Cloud Storage form records an explicit Super Admin confirmation because S3 credentials cannot inspect Cloudflare domain exposure.
- Cloudflare R2 does not implement S3 object ACLs. Do not add Flysystem `visibility` options to an R2 write. Public/private access is enforced by separate bucket configuration and authenticated application routes.
- R2 settings are managed globally at `/admin/settings/cloud-storage-settings` and are restricted to Super Admin. The secret access key remains encrypted in `app_settings`; a blank secret field preserves the stored value.
- The Cloud Storage page has a native Filament **R2 setup guide** plus a keyboard-accessible information action beside every R2 field. These explain the exact Cloudflare dashboard path, token permission/scope, one-time secret handling, S3 endpoint format, public custom-domain setup, private-bucket exposure checks, and the save/test/enable order. Each help modal links to the relevant official Cloudflare documentation; essential instructions are inside the modal rather than relying on hover-only tooltips.
- Stage credentials and bucket names while R2 is disabled, successfully test the public bucket/custom domain and any configured private bucket, then enable uploads. A **Test** action validates and persists the current Filament form draft before probing R2, preserves an existing encrypted secret when its password field is blank, and never changes the saved enable switch. Missing test requirements are attached to the exact form fields; the example bucket/domain text is prefixed with `e.g.` so it cannot be mistaken for a saved value. Activation is rejected until the required tests pass. Verified bucket/account topology is locked to prevent an in-place switch that would strand objects; any later account/bucket rotation requires a separately planned copy-and-verify operation.
- A green public-bucket test alone does **not** switch R2 on. The Cloud Storage status explicitly distinguishes a verified-but-disabled connection from **R2 uploads active**; turn on **Enable R2 for new uploads** and save after the test passes. When it is off, new public media continues to use the stable local `public` disk.
- A Filament image selection has three stages: native FilePond pre-resizes eligible JPEG/PNG files in the browser (1600px standard media / 800px compact media, `contain`, never upscale), Livewire posts that result to local `livewire-tmp`, then the final form save performs the authoritative server-side WebP/metadata optimization and writes public media to `r2_public` when enabled. SVG, GIF, and WebP bypass browser transformation to preserve vector/animated formats. A red `data.image.… failed to upload` message therefore happens before an R2 write and should be investigated as an HTTP upload limit, signed URL/proxy, or temporary-storage permission issue.
- `config/livewire.php` pins temporary uploads to the dedicated local `livewire-tmp` disk. Keep `FILESYSTEM_DISK=local` and `LIVEWIRE_TEMPORARY_UPLOAD_DISK=livewire-tmp` in production; do not point either setting at `r2_public`, which would require a separate browser-to-R2 CORS/presigned-upload design.
- Nixpacks deployments use the repository `nginx.template.conf`, which raises Nginx to a 16 MB request body and PHP-FPM to a 12 MB file / 16 MB POST limit. Image fields intentionally accept 12 MB sources so browser pre-compression can reduce camera photos before transfer; voucher attachments retain their 10 MB limit. The `ext-gd` Composer platform dependency ensures Nixpacks installs GD for the final WebP optimization step.
- When R2 is disabled, new writes return to the stable local `public`/`local` disks. Reads continue checking configured R2 disks, so disabling cloud writes does not hide previously uploaded cloud objects.
- `CompanyStorageService` is the storage boundary for disk selection, safe path construction, ownership validation, dual-read lookup, writes, and legacy copy operations. `CompanyMedia`/`StorageUrl` are the public-media presentation helpers.
- Filament product list/view image components must use `CompanyMedia::filamentPublicUrl()`. It converts local `/storage/...` URLs to fully-qualified URLs so Filament does not mistake them for paths on its default disk, while preserving absolute CDN/R2 URLs. Verify with `php artisan test --compact tests/Feature/CompanyStorageServiceTest.php tests/Feature/WooCommerceImportTest.php`.
- `CompanyStorageService` deliberately rejects malformed, wrong-scope, and cross-company paths. Optional UI branding/media resolvers fail closed to `null` when a stale database value violates that contract, so login and `/admin/company-management/companies` remain usable without exposing another company's object. The stored value is not rewritten automatically; audit it, keep a recovery copy, and re-upload the affected logo under the owning company's generated storage UUID.
- Private downloads use authenticated routes `conversation-messages.media` and `voucher-attachments.download`. Both resolve the selected company and return `404` for cross-company records; voucher downloads also enforce voucher permissions and own/all visibility.
- `DownloadConversationMediaJob` must resolve the channel's company explicitly, write through `putPrivate()`, and clear `CompanyContext` in `finally`.
- Long-lived queue workers refresh database-backed storage settings and disk instances before each loop. Deployment should still restart workers normally after application releases.

Legacy rollout:

- Existing unscoped public paths remain readable during rollout. An unscoped private path is readable only when `legacy_private_storage_paths` maps its exact case-sensitive SHA-256 identity to one company; paths referenced by multiple companies are marked conflicted and denied for every tenant until manually resolved.
- Run `php artisan storage:migrate-company-files --company={slug} --scope=all` first. This is a dry-run and does not change files or database paths.
- The command prints its public/private destination disks. Execution refuses an unintended local destination unless `--allow-local` is explicitly supplied. For an R2 rollout, configure, test, and enable both required R2 scopes before execution.
- After reviewing the counts and taking a database backup, run `php artisan storage:migrate-company-files --company={slug} --scope=all --execute --force` in production.
- The migration copies and SHA-256 verifies each destination before updating its database path. It never deletes source objects, refuses conflicting destinations, and is safe to resume.
- Verified public R2 copies write a small local preference manifest so retained local source files no longer shadow the CDN URL after cutover; URL rendering does not perform one S3 HEAD request per storefront image.
- Keep the legacy source objects until production validation and a separately approved cleanup plan are complete.

Important files:

```text
app/Services/StorageSettingsService.php
app/Services/CompanyStorageService.php
app/Services/CompanyStorageMigrator.php
app/Support/CompanyMedia.php
app/Support/StorageUrl.php
app/Console/Commands/MigrateCompanyStorage.php
app/Http/Controllers/Admin/ConversationMediaController.php
app/Http/Controllers/Admin/VoucherAttachmentDownloadController.php
app/Models/LegacyPrivateStoragePath.php
database/migrations/2026_07_21_000000_add_storage_key_to_companies_table.php
database/migrations/2026_07_21_000100_create_legacy_private_storage_paths_table.php
database/migrations/2026_07_21_000200_add_unique_invoice_prefix_to_companies_table.php
tests/Feature/CompanyStorageServiceTest.php
tests/Feature/CompanyStorageMigrationTest.php
tests/Feature/CompanyStorageSchemaMigrationTest.php
tests/Feature/CloudStorageSettingsTest.php
tests/Feature/PrivateAttachmentStorageTest.php
```

Verification:

```bash
php artisan test --compact tests/Feature/CompanyStorageServiceTest.php tests/Feature/CompanyStorageMigrationTest.php
php artisan test --compact tests/Feature/CloudStorageSettingsTest.php tests/Feature/PrivateAttachmentStorageTest.php
php artisan test --compact tests/Feature/CompanySettingsTest.php tests/Feature/WooCommerceImportTest.php tests/Feature/InboxPageTest.php
php artisan storage:migrate-company-files --company={company-slug} --scope=all
php artisan storage:migrate-company-files --company={company-slug} --scope=all --execute --force
```

### Courier and Delivery Integration

Courier data is company-specific. A company can have its own Custom/manual partners and its own encrypted API credentials.

Supported provider choices:

- Custom/manual
- Steadfast
- Pathao (live client)
- RedX (live client)
- E-Courier (live client)

Implemented behavior:

- Manual/custom courier booking from Order list and Order detail.
- Active Custom provider selection during manual booking.
- Automatic manual tracking ID generation when none is supplied.
- Steadfast order creation through `https://portal.packzy.com/api/v1/create_order`.
- Steadfast status sync by tracking code or invoice.
- Steadfast consignment ID and tracking code storage.
- Steadfast API key and secret key are stored in the encrypted `credentials` model cast.
- Provider settings support contact person, phone, warehouse, delivery fees, courier costs, return costs, COD percentage, and base URL.
- The Courier Provider form's `Delivery Partner` section is collapsible and remains expanded by default.
- The `Courier` cluster uses concise page-only selector labels: `Providers`, `Bookings`, `Status Logs`, and `Webhook Logs`; full resource titles remain on their pages.
- Delivery status is independent from the sales Order status.
- Normalized delivery statuses are `not_booked`, `booking_pending`, `booked`, `picked_up`, `in_transit`, `delivered`, `partial_delivered`, `returned`, `cancelled`, and `failed`.
- Order status is controlled after creation through the default Filament **Change status** action. Supported accounting statuses are `draft`, `confirmed`, `processing`, `completed`, `cancelled`, `returned`, and `refunded`; list rows, detail/edit pages, and a bulk action expose only legal next workflow stages.
- The operational `shipping` and `delivered` stages map to the existing delivery status instead of duplicating courier state: Shipping sets order `processing` + delivery `in_transit`; Delivered sets order `completed` + delivery `delivered`. Incomplete checkouts remain `storefront_cart_records`, and recovered checkouts retain their recovery link/metadata rather than becoming sales statuses.
- `confirmed`, `processing`, and `completed` reserve stock and count toward customer dues and sales reports. Cancelling, returning, or refunding releases the order's sale stock movement and removes its due/sales contribution. Cancellation, return, and refund transitions require a reason.
- Every order/delivery status mutation that uses model events writes a company-scoped immutable `order_status_transitions` row with before/after states, source, actor, workflow stage, and optional reason. The Order resource exposes this through the read-only **Status History** relation manager. Courier adapter updates keep their separate courier status log.
- Every manual or synchronized status change creates a courier status log.
- **A courier booking confirms the order, "in transit" makes it Processing (owner request 2026-11-13).** Any courier booking (API or manual, even without parcel details yet) moves a Draft order to Confirmed (`CourierService::confirmDraftOrder()`, source `courier`); the courier's In Transit sets order `processing` (shown as the Shipping stage) as before. A booking never takes a Confirmed / Processing order back, and a Draft order whose stock is short is refused before the courier is called (`OrderStatusWorkflowService::assertCanConfirm()`). Verify: book a courier on a Draft order, the order shows Confirmed and the Activity says the courier did it. Test: `CourierBookingConfirmsOrderTest`.
- **Orders imported from Nuport are taken out of stock (owner request 2026-11-14).** A Nuport import is history and by itself never touches stock (`Order::isHistoricalImport()`); the owner's ERP stock is the old total, so the imported Confirmed / Processing / Completed orders must come off it. In **Orders**: the **Import Orders** form has a switch "Take the imported orders out of stock" (on by default), and the button **Stock for imported orders** handles orders already imported (preview first, then apply; also "Take back an earlier deduction" and "Also take the returned, cancelled or damaged pieces"). Terminal: `orders:deduct-nuport-stock <company-slug> [--gross] [--undo] [--apply] [--skip=SKU,SKU]`, `orders:import-nuport ... --deduct-stock`. **Stock already counted (owner report 2026-12-06):** the ERP stock is a mix, some products hold the old total (the old sales must come off) and some were counted after the sales (taking the orders off again counts them twice), so the button's box "Stock already counted (leave these products alone)" takes SKUs (a colour's SKU leaves only that colour; remembered in the setting `nuport_stock_skip_<company id>`) and the preview notification has "Download the full list (CSV)" (`NuportStockListController`, route `orders.nuport-stock-list`: every product / colour, stock now, pieces in the old orders, stock after, what happens). A colour and its warehouse row may go below zero for this job (`StockMovement::$allowNegativeVariantStock`), a pool pass-through follows the sale's negative permission, a line on a product with colours but no colour is listed as not taken out, and each line is checked on its own. Verify: open the button, read the preview and the CSV, fill the "already counted" box, turn Preview off and start, then check a product's stock and its movement history. Tests: `NuportHistoryStockTest`, `NuportOrderImportTest`.
- **The order summary PDF is a real PDF (owner request 2026-11-13).** `OrderSummaryCardPdfService` draws it with mPDF (text, shapes, the embedded Anek Bangla font from `resources/fonts/anek-bangla/AnekBangla-*.ttf`, rebuilt from the installed woff2 files by `scripts/build-anek-bangla-ttf.py`; the whole "Track your Parcel" button is one link); the page views are `resources/views/orders/summary-card-pdf/*.blade.php`. The card's WhatsApp / WeChat / Messenger / Telegram buttons send that PDF (`ZzShareBridge.shareFile` in the Android app, the share sheet in a phone browser, a download plus the web app on a computer); Download image and Copy text are unchanged. Verify: open Order summary card, press Download PDF and tap the button in a PDF viewer; press WhatsApp in the Android app (needs the APK built from this version). Tests: `OrderSummaryCardPdfTest`, `OrderManagementFeaturesTest`.
- Orders expose booking, Steadfast booking, delivered, returned, and status information actions.
- **Order Trash workflow** (`2026_08_14_030000_add_soft_deletes_to_orders_table`): `Order` uses Laravel `SoftDeletes`, so the Orders list bulk delete action is labelled **Move to trash** and removes selected orders from the active list without immediately destroying their records. A default Filament **Trash** toolbar action sits beside Bulk actions, shows a count badge, and opens a company-scoped embedded Filament table containing invoice, customer, total, deletion time, and row-level **Restore** actions. The trash table exposes native row checkboxes, header **Select all**, and a confirmed **Restore selected** bulk action, so one, several, or every trashed order can be restored together. Restore re-runs the order workflow sync so accounted stock movements and customer balance contributions are rebuilt rather than merely clearing `deleted_at`. The parent modal's danger-coloured **Delete permanently** confirmation force-deletes all orders shown in that company-scoped trash. Only users with the existing sensitive-delete permission (Super Admin) can see these actions; the Trash action is hidden in **All Companies** mode, and both the parent and embedded table queries fail closed without a specific active company, so restore/delete can never cross company boundaries. Permanent deletion explicitly removes associated courier bookings first because their order foreign key is restrictive; courier status logs/returns then follow their existing cascade rules. Important implementation files: `app/Models/Order.php`, `app/Filament/Resources/Orders/OrderResource.php`, `app/Filament/Resources/Orders/Tables/OrdersTable.php`, `app/Livewire/OrderTrashTable.php`, `resources/views/livewire/order-trash-table.blade.php`, and `tests/Feature/OrderTrashWorkflowTest.php`. Verify with `php artisan test tests/Feature/OrderTrashWorkflowTest.php`.
- Courier booking detail includes provider, invoice, recipient, COD amount, tracking data, and status history.
- Manual and Steadfast booking services verify that Order and Courier Provider belong to the same company.
- `CourierManager` and `CourierProviderInterface` provide the provider adapter boundary; Manual and Steadfast use concrete adapters.
- Pathao, RedX, and E-Courier have live adapters and API clients (`PathaoCourierClient` with cached issue-token auth, `RedxCourierClient` with API-ACCESS-TOKEN header, `ECourierClient` with API-KEY/API-SECRET/USER-ID headers). Driver-specific encrypted credential fields live on the Courier Provider form; booking without credentials fails with a clear validation message. Orders list exposes Book Pathao / Book RedX / Book E-Courier actions; the booking sync action covers all API drivers.
- The Courier Providers list has a Steadfast "Balance" action that shows the current merchant balance via `get_balance`.
- API calls use bounded timeouts and retry/backoff.
- Signed incoming webhooks are deduplicated, logged, queued, retried, and processed inside the provider's explicit company context.
- Courier Status Log and Webhook Log resources provide operational diagnostics. Status Logs, Returns, Webhook Logs and the Steadfast settlement list (`CourierPaymentHistory`) show a card per row on a phone (`resources/views/filament/courier-logs/`, `courier-payments/`); settlements list six fields and keep the others behind the column button and in View. Verify with `php artisan test tests/Feature/CourierLogListsTest.php`.
- The parcel and return scan pages share one scan box (`resources/views/filament/courier-scan/scanner.blade.php`: typed number or camera); on a phone, scanned parcels and the courier handover sheet show one card per parcel, and Print sheet is a page action.
- Booking actions support cancellation and configurable tracking/label URL templates.
- `CourierReportService` exposes provider/company delivery, return, cancellation, success-rate, and COD aggregates.
- Production monitoring: `couriers:sync-statuses` runs every 30 minutes (per company, cooldown/batch limit/thresholds admin-configurable on the provider's Monitoring & Alerts section). `CourierAlertService` sends persistent database notifications (admin panel bell) to super admins and the owning company's managers on repeated sync failures, stale bookings, and webhooks that fail after all retries — deduplicated once per subject per day. The courier dashboard shows the Courier Health figures only when one of them needs a look (stale bookings, failed webhooks, sync errors).
- **Courier Merchant Dashboard** (`Courier` cluster, first item): single-screen view of the current company's *entire* courier integration (every configured provider — Steadfast, Pathao, RedX, E-Courier, Manual — not Steadfast-only) so staff never need any courier's own website — live balance per provider, delivery/return performance and margin totals (`CourierReportService`), a **Booking Status Summary** card grid (All / In Progress / Delivered / Partial Delivered / Returned / Cancelled / Failed, counted from ZamZam's own local `CourierBooking` rows; the Partial Delivered, Cancelled and Failed cards are drawn only when they hold something), a recent-returns preview (only when there is one) and a recent-consignments table (one card per row on a phone). Every Booking Status Summary card is clickable — it opens a modal (`CourierMerchantDashboard::bookingStatusAction()`, latest 50 rows) listing that status's own bookings live. This is a plain `Action` defined directly on the page rather than a link to `CourierBookingResource` with `?tableFilters=...`: that deep-link approach was tried first and abandoned after confirming live in a browser that this Filament install doesn't apply table filters from a cold GET request (the filter badge stayed at 0 and every row still showed even with a correctly-encoded URL) — `Filament\Pages\Page` already implements `HasActions`/`InteractsWithActions` via `BasePage`, so a page-level modal action needed no extra scaffolding. Bookings, Returns, Payments, Status Logs and Webhook Logs are the second row of tabs under **Courier** (`AdminMenu`); the earlier quick-link cards on the dashboard were removed (redesign, 2026-12-29).
- **Multi-courier selector**: a "Courier" `<select>` at the top of the dashboard (`providerFilter`, `#[Url(as: 'courier')]` — kept as a *string* sentinel `'all'`/provider-id rather than `?int`, because `wire:model.live` assigning the "All Couriers" option's empty-ish value to a genuinely nullable-int property throws a TypeError; `selectedProviderId()` is the one place that turns it into a real `?int`) drives every section: Balance, Delivery Performance, Booking Status Summary, Recent Consignments and Recent Returns. Default is **All Couriers** (aggregated across every provider the company has); picking one scopes everything to just that provider. Recent Consignments and the Booking Status Summary modal both show a **Courier** column/badge per row so a multi-provider company can tell which courier a booking went through even in the aggregated view. The Balance section (hidden when no courier can report a balance) shows one card per active API-driver provider in All-Couriers mode, silently skipping couriers whose adapter has no balance endpoint (`AbstractCourierAdapter::balance()` returns `null` — only `SteadfastCourierAdapter` overrides it today); explicitly selecting an unsupported courier still says so rather than showing nothing.
- **Livewire hydration pitfall (found live, not by a test)**: `CourierReportService::providerPerformance()` returns raw `stdClass` rows from a manual `->select()`, not Eloquent models. Storing that collection in a public Livewire property (`public Collection $performance`) appeared to work on first render but silently reset to an empty collection after any subsequent Livewire AJAX round-trip (e.g. opening then closing the Booking Status Summary modal) — Livewire's wire:snapshot hydration doesn't reliably round-trip plain `stdClass` objects. Fixed by not storing it as a property at all: `performance()`, `balances()`, and `recentReturns()` are all plain methods recomputed fresh on every render (the same pattern already used by `statusCounts()`/`providers()`), which sidesteps the hydration question entirely. Worth remembering before adding any new public Livewire property whose value isn't an Eloquent model, a scalar, or a Collection of either.
- **Card design**: the Booking Status Summary buttons are hand-built (`wire:click="mountAction(...)"`, not a link, so a native `Stat`'s `->url()`-only navigation can't be used) but reuse Filament's own compiled `.fi-wi-stats-overview-stat*` CSS classes verbatim — shipped in `vendor/filament/filament/dist/theme.css` and loaded on every panel page regardless of which PHP component emitted the class name — so they look like Filament's native `Stat` cards rather than an approximated Tailwind card. The grid uses `grid-cols-2 lg:grid-cols-5` (2 cards per row on mobile, 5 on desktop). No description text under the count; each card gets its own soft, semi-transparent color tint via `CourierMerchantDashboard::statCardTint(string $color)` (used by the Blade view), which maps a Filament color name to `!bg-{color}-50 dark:!bg-{color}-400/10` (+ a slightly stronger `hover:` shade). The `!` (Tailwind important) prefix is required because Filament's own `.fi-wi-stats-overview-stat` class already bakes in `bg-white`/`dark:bg-gray-900` at the same utility specificity. Only Filament's default-registered color names are safe here — `primary`, `info`, `success`, `warning`, `danger`, `gray` (see `Filament\Support\Colors\ColorManager::$defaultColors`) — anything else silently fails to resolve a background. `primary` tracks the active company's own dynamic brand color (`DynamicColorService`), so its exact hue varies per company by design.
- The Bookings list (`CourierBookingResource`) now also supports filtering by **Provider** and multiple **Status** values at once (`SelectFilter::make('status')->multiple()`), independent of the dashboard cards above.
- **Return requests**: `SteadfastCourierClient::createReturnRequest()` (`POST /create_return_request`), `returnStatus()` (`GET /get_return_request/{id}`), and `returnRequests()` (`GET /get_return_requests`) call Steadfast's return endpoints; `CourierService::requestReturn()` submits the request and records it locally in `courier_returns` (company-scoped, `BelongsToCompany`) so history is browsable without re-hitting the API. The "Request return" booking action is Steadfast-only for now.
- **Payment/settlement history**: `SteadfastCourierClient::payments()` (`GET /payments`) backs a read-only **Payments** page (`Courier` cluster) that fetches live and caches 10 minutes; no local table for this yet since it changes rarely. Columns are still derived dynamically from whatever keys the response returns rather than a hardcoded schema, but the real shape is confirmed live: each row is keyed by `payment_id` (e.g. `SFC-20293988`). Each row has a **View** action that drills into `SteadfastCourierClient::payment()` (`GET /payments/{payment_id}`, 10-minute cache) — confirmed to return the settlement's `consignments[]` (consignment_id, invoice, tracking_code, recipient info, cod_amount, status, ...) under a top-level `payment` key, rendered recursively as readable "key: value" lines, mirroring the Steadfast merchant app's own "Payment Details" screen.
- **Return/payment endpoint paths were live-verified against a real merchant account** and corrected: on 2026-08-13 the original guessed `/payment` and `/return/{id}` paths both 404'd; `/payments` and `/get_return_request/{id}` (cross-checked against two independent open-source Steadfast API wrapper packages) were substituted and `get_balance`/`payments()` confirmed working. On 2026-08-14, with real API credentials connected on the local dev server, both the Payments list and the "View" drill-down (`payment()`) were exercised end-to-end and returned real settlement + consignment data — confirming the real response shape: `/payments` returns a flat list keyed by `payment_id`/`amount`/`method`/`due_bills`/`paid_bills`/`charges`/`total`/`status_label`/`created_at`/`ready_at`/`paid_at`; `/payments/{payment_id}` wraps the same fields plus a `consignments[]` array under a top-level `payment` key. `returnStatus()`/`returnRequests()` are corrected by the same cross-check but not yet exercised against a live return. See the docblocks on `SteadfastCourierClient` and `CourierPaymentHistory` for the full trail.
- **Not exposed by Steadfast's public API** (confirmed by reviewing the Steadfast merchant mobile app and cross-checking two independent open-source API wrappers, none of which implement either): paying a due balance to Steadfast ("Bill Payment" in their app) and merchant support tickets ("Tickets" in their app). Both remain manual actions on Steadfast's own app/website; do not build against guessed endpoints for these.
- **No "list all consignments" API exists** (confirmed 2026-08-14 by cross-checking three independent sources — two open-source Laravel wrapper packages plus an integration tutorial — none implement or mention such an endpoint): Steadfast's public API only supports creating orders and checking a *specific* consignment's status by an ID you already know (consignment ID/invoice/tracking code); there is no endpoint to enumerate everything in a merchant account. Consequence: our Courier Merchant Dashboard/Bookings list can only ever be a live mirror of consignments *booked through ZamZam ERP itself* — parcels added directly on steadfast.com.bd (manual Add Parcel or their own Bulk Import) are structurally invisible to any API-based integration, ours included, since there is no way to discover a tracking code we were never told. The agreed rule going forward: **all parcels must be booked from ZamZam ERP, not steadfast.com.bd directly**, so the local `CourierBooking` table stays a complete, real-time record.
- **Courier navigation icons**: the visible child items use distinct semantic Filament Heroicons—`OutlinedRectangleGroup` for Dashboard and the courier-appropriate `OutlinedTruck` for Providers—so adjacent menu entries are visually distinguishable.
- **Courier Dashboard filter UI**: `CourierMerchantDashboard::form()` defines `Select::make('providerFilter')->native(false)->live()->maxWidth(Width::ExtraSmall)` and the Blade view renders `{{ $this->form }}` only when `hasMultipleActiveProviders()` is true. This keeps the selector compact and inside Filament's default form UI/accessibility behavior; do not replace it with a raw `<select>` or custom dropdown CSS. With zero or one active provider the selector stays hidden.
- **Delivery fees and booking economics**: the Courier Provider form exposes only **Set Delivery Fees** (`settings.delivery_fees.{inside,outside,suburb}`) for outbound delivery pricing; the duplicate "Courier Delivery Cost" section is intentionally absent. Every booking records the configured `delivery_fee_charged` and `cod_charge_amount`. Existing providers that already contain legacy `settings.delivery_costs` values can still populate `delivery_cost` and `margin`, preserving historical reporting without keeping duplicate inputs in the form. The Bookings table/view expose these economics fields and `CourierReportService` sums available `margin` values per provider/company.
- **Customer Delivery Success Rate**: the "Courier Fraud Check" panel on the Order form now also runs automatically (cached, 24h) when a customer is selected, not only on manual button click, and renders as a per-courier table (Total / Delivered / Undelivered / Confidence) instead of plain text.
- Webhook signature enforcement is per-provider: `settings.webhook_signature_required` (default `true`) can be turned off if a courier is confirmed not to sign its webhook requests, without a code change.
- `courier_providers.credentials` must remain a nullable text column because `CourierProvider` uses Laravel's `encrypted:array` cast. The stored value is opaque encrypted ciphertext, not database JSON. Existing MySQL installations are corrected by `2026_08_13_000000_change_courier_provider_credentials_to_text`; deploy it before saving provider API credentials.
- **Default courier + order-level courier assignment** (`2026_08_14_000000_add_default_courier_and_order_courier_preference`): `courier_providers.is_default` (boolean) marks one provider per company as default — toggled from the Courier Provider form ("Set as default courier"); `CourierProvider::booted()`'s `saved` hook unsets it on every other provider in the same company so at most one stays true, and `CourierProvider::defaultForCompany(?int $companyId)` resolves it (falling back to the company's sole active provider when none is explicitly flagged, so a single-courier company needs no manual toggle). `orders.courier_provider_id` (nullable FK, `nullOnDelete`) is the order's *assigned* courier — separate from `latestCourierBooking()->provider`, which only exists once actually booked. `Order::booted()`'s `creating` hook pre-fills it from `CourierProvider::defaultForCompany()` whenever it isn't explicitly set, and since both storefront checkout (`CheckoutController`) and admin order creation ultimately call `Order::query()->create()`, this one hook covers both without either caller needing to know about couriers. The Order form exposes it as a plain Filament `Select::make('courier_provider_id')` (native UI, not disabled — editable up until the order is actually booked, unlike the Order/Delivery Status selects next to it).
- **Unified "Book courier" row action** (`OrdersTable::unifiedBookingForm()`): replaces the five separate per-driver buttons (Book courier / Book Steadfast / Book Pathao / Book RedX / Book E-Courier) that used to sit side by side on every Orders list row. One popup has a `Select::make('courier_provider_id')` (`->live()`, default: the order's assigned courier or `CourierProvider::defaultForCompany()`) that drives which driver-specific field group is visible via `Get`-based `->visible()` closures — Manual bookings need only the shared fields, so no extra group shows for them. Three field names genuinely collide across drivers with different meanings — `recipient_city` (Pathao: numeric city ID; E-Courier: plain city name), `recipient_area` (Pathao: numeric area ID; E-Courier: plain area name), `delivery_type` (Steadfast: home/point; Pathao: normal/on-demand) — so the driver-specific fields are prefixed (`sf_`/`ph_`/`rx_`/`ec_`) to avoid two Filament components sharing one state path, and `OrdersTable::bookingPayloadFor(CourierProvider, array $data)` strips the prefix back off into the flat shape each `CourierService::create*Booking()` method already expects (those methods themselves are unchanged).
- **Bulk "Book courier"** (Orders list bulk action, `sales.update` permission): a popup with one `Select::make('courier_provider_id')`, pre-filled from `CourierProvider::defaultForCompany()` and changeable, applies to every selected order in that one submission — this is a single courier chosen for the whole batch, not each order's individually assigned provider. The Select's options are restricted to `OrdersTable::BULK_SAFE_DRIVERS` (Steadfast, Manual) via `providerOptions($companyId, $drivers)` — Pathao/RedX/E-Courier need structured per-order fields (city/zone/area IDs, delivery area names, ...) that don't exist on the Order model and can't be safely guessed for a batch of different recipients, so they're left out of the bulk popup's options entirely (not offered and then silently skipped) — book those individually via the row-level "Book courier" instead. The confirmation notification reports booked vs. already-booked vs. failed counts.
- **Bulk "Print invoices"** (Orders list bulk action, `OrdersTable::printInvoicesBulk()`; route/view details under Sales → Orders below): opens every selected order's invoice in one new tab and auto-triggers `window.print()`, same print-preview UX as the row-level "print" action, for a whole batch at once. Deliberately uses `->action()` + `$livewire->js('window.open(...)')` rather than `->url()`/`openUrlInNewTab()`: a bulk action's trigger link is rendered once and does not re-evaluate as checkboxes are (de)selected client-side, so a static `->url()` closure kept opening the print view with whatever selection existed at the table's *last full render* (often empty) — confirmed live in the browser before switching to `->action()`, where `$records` always reflects the true current selection, matching how `bookCourierBulk` already works.

Not implemented yet:

- Provider-native remote cancellation/label endpoints where an official API contract is required; current actions use normalized cancellation and configurable label URLs.
- Return/payment endpoints for Pathao, RedX, and E-Courier (Steadfast only for now, per current scope).
- A locally-persisted payment/settlement history table (currently fetched live + cached; revisit with a `couriers:sync-payments` scheduled command if offline history/reporting is needed).

Important files:

```text
app/Models/CourierProvider.php
app/Models/CourierBooking.php
app/Models/CourierStatusLog.php
app/Models/CourierWebhookLog.php
app/Models/CourierReturn.php
app/Models/OrderStatusTransition.php
app/Services/CourierService.php
app/Services/OrderStatusWorkflowService.php
app/Services/CourierManager.php
app/Contracts/CourierProviderInterface.php
app/Services/Couriers/
app/Services/Couriers/PathaoCourierAdapter.php
app/Services/Couriers/RedxCourierAdapter.php
app/Services/Couriers/ECourierAdapter.php
app/Services/SteadfastCourierClient.php
app/Services/CourierReportService.php
app/Filament/Resources/CourierProviders/
app/Filament/Resources/CourierBookings/
app/Filament/Resources/CourierStatusLogs/
app/Filament/Resources/CourierWebhookLogs/
app/Filament/Resources/CourierReturns/
app/Filament/Pages/CourierMerchantDashboard.php
app/Filament/Pages/CourierPaymentHistory.php
tests/Feature/CourierIntegrationTest.php
tests/Feature/OrderStatusWorkflowTest.php
```

- **Courier costs (2026-12-17):** the courier's delivery charge (as the courier reports it, else the provider's "Courier charge to us" rate) and its COD charge (`cod_charge_percent` of the cash it collects) are kept as order costs (`CourierCostService`), so the order profit and the Sales / Profit reports include them; `couriers:sync-costs --apply` fills past bookings. The zone is the order's, else the one found in the delivery address; a parcel keeps the rate and COD percent it was first given (`--refresh-rates` takes today's). Pathao and RedX get the order's own weight.

- **Lots and lot stickers (2026-12-24):** a booking keeps the number of cartons (`courier_bookings.lot_count`, default 1), sent to Steadfast; the order page prints a sticker for carton 2 onwards (`/admin/orders/{order}/lot-stickers`) and the invoice slip shows Lot 1/N.
- **Parcel barcode (2026-12-25):** only the lot stickers encode the courier's parcel (consignment) ID (`Order::parcelBarcodeValue()`, the invoice number until there is one); the invoice and its cut slip keep the invoice number (owner: the invoice stays as it was). Scan parcels and Scan returns read all of them (`App\Support\ScannedOrder`).

### Meta Ads Manager (Phase A: integration/sync/dashboard; Phase B: Pause/Resume + budget editing; Phase C: create Campaign/Ad Set/Ad; Phase D: AI Marketing Assistant; Phase E: Events Manager — Pixel Health + Audiences)

- Image Generation now uses the approved compact workspace: a small composed form and recent-generation thumbnail rows, with a 56px reference-image preview and compact per-output actions; labels/options are translated.

- Image Library now uses a compact gallery with search, status chips, context/filter controls and 4-column desktop / 2-column phone cards; Reuse prompt, favourite, video-reference and review actions are unchanged.

- Video Generation now uses the same compact workspace: a New video composer, small starting-image preview, poster-style result rows with play/duration and compact attach/download actions; labels/options are translated.

- Video Library now uses a gallery grid with status chips, search, context/filter controls and compact poster cards; Play, Reuse, favourite, Drive and review actions are unchanged.

- Video Governance now uses compact limit/approval cards with a usage summary; desktop Save stays in the header and phones get a Save footer above the app bar. Caps, review rules, usage figures and super-admin access are unchanged.

- Image Governance now mirrors that compact layout: limit/approval cards and a usage summary, with desktop Save in the header and a phone Save footer; caps, review rules, usage figures and super-admin access are unchanged.

- AI Tools menu now uses compact tool cards with an available/coming-soon distinction and translated labels; the cluster still redirects to Tool Menu, and governance/provider configuration is unchanged.

- Ads cluster root is now a module launcher with cards for the Meta Ads Dashboard, Ad Accounts, AI Assistant, Events Manager and New Campaign; no counts are fabricated and each card keeps its destination permissions.

- New Meta Ad Campaign is now a compact carded form: AI prefill notice, Campaign/Audience/Ad sections, product/copy fields, and a phone Create/Cancel bar; creation, validation, always-paused Meta writes and proposal handoff are unchanged.

- Meta Events Manager now uses a compact Pixel Health card and audience cards on phones; filters sit two-up, audiences keep type/size/delivery/origin/last-sync, and delete stays under `⋯`.

- Meta Ads AI Assistant list now uses compact recommendation cards on phones; generation, guardrails, Review & Launch, dismissal and permissions are unchanged.

- Meta Ads Dashboard now keeps Ad Account and Sync Window in one row on phones and desktop, uses compact two-column phone stats and phone campaign/ad-set/ad cards; its account selection, drill-down, Meta sync/write-back, budget editing and permissions are unchanged.

- Meta Ad Accounts list/create/edit/Trash now use the compact card language; encrypted credentials, sync data, default-account rules, AI guardrails and permissions are unchanged.

- Real integration with Meta's Marketing (Graph) API — not the separate Meta Pixel/Conversions API feature (`MetaCapiSettings`, Site cluster), which only sends storefront events *to* Meta and has no campaign data. A company can connect one or more `MetaAdAccount` rows (App ID, App Secret, Access Token, Ad Account ID — encrypted `credentials`, same `text` column + `encrypted:array` cast shape as `CourierProvider`, for the same reason: encrypted ciphertext is not valid JSON) under **Ads → Ad Accounts**, with a **Test Connection** action. Unlike `CourierProvider`, `credentials` is Eloquent-`$hidden` (kept out of Filament's default form fill, which would otherwise send the real App Secret/Access Token to the browser as plaintext) — `EditMetaAdAccount::mutateFormDataBeforeFill()`/`mutateFormDataBeforeSave()` re-include the non-secret sub-fields and apply the same "blank means keep the existing value" pattern already used by `EditConversationChannel` for the two actual secrets.
- `MetaMarketingApiClient` wraps the real endpoints: `campaigns()`/`adSets()`/`ads()` (each requests the object's own fields plus a nested `insights.date_preset(...)` edge in the same call — spend/impressions/clicks/ctr/cpc/reach/actions — to avoid an extra round trip per row) and `verifyCredentials()`. `MetaAdsSyncService` pulls Campaigns → Ad Sets → Ads for one account and upserts local `meta_ad_campaigns`/`meta_ad_sets`/`meta_ads` rows by `meta_id`, stamping `last_synced_at`/`last_sync_error`/`sync_failure_count` on the account — a failing account never throws or blocks the rest, same shape as `SyncCourierStatuses`. The `meta-ads:sync` artisan command loops every active account per company (not wired into a Laravel `Schedule::` — this repo has none; invoke it the same external way `couriers:sync-statuses` is invoked).
- **Ads → Meta Ads Dashboard** (`MetaAdsDashboard`, a `Page implements HasTable` mirroring `BulkUpdateStock`): an account selector (only shown with >1 account), a Sync Window (`date_preset`: today/yesterday/last_7d/last_30d/this_month/last_month — Meta's own presets) that applies the *next* time **Sync Data** is clicked, Spend/Impressions/Clicks/CTR/CPC stat cards (CTR/CPC recomputed as weighted aggregates across the account's campaigns, never a naive average of each row's own ratio), and one table that drills **Campaigns → Ad Sets → Ads** in place via `#[Url]`-bound `campaignId`/`adSetId` properties with a clickable breadcrumb — same URL-state approach as `BulkUpdateStock`/`CourierMerchantDashboard`, chosen because this Filament install doesn't apply `?tableFilters=...` from a cold GET.
- All numbers are "as of last sync" — there is no per-day history table, so changing the Sync Window only affects what the *next* sync fetches. Every metric comes from Meta's own Insights API or this app's own tables; there is no order-to-ad attribution pipeline (no UTM/click-id capture on the storefront), so no "revenue per campaign" figure is shown or invented.
- New `marketing.view`/`marketing.create`/`marketing.update`/`marketing.delete` permissions (`User::CUSTOM_PERMISSION_OPTIONS`, `MODEL_MODULES`), granted to the Manager role by default alongside Super Admin's blanket access.
- **Phase B write-back**: every Campaign/Ad Set/Ad row has a **Pause**/**Resume** row action (`requiresConfirmation()`), and Campaigns/Ad Sets have an inline-editable **Daily Budget** column (`TextInputColumn`) — Ads have no budget of their own in Meta's model, so that level stays read-only. **Lifetime Budget** is read-only everywhere (a campaign/ad set uses one budget type or the other in Meta's model; Daily Budget is the common case). Both `MetaMarketingApiClient::updateStatus()`/`updateBudget()` (`updateBudget()` converts our major-unit values to Meta's minor-unit/cents contract, the mirror of `MetaAdsSyncService::minorToMajor()`) call Meta first — the local row (and the input's value) is only updated once Meta actually confirms; a failed call leaves both Meta and the local row untouched and shows a danger notification.
- **Phase C creation**: **Ads → Meta Ads Dashboard → New Campaign** opens `CreateMetaAdCampaign` — Campaign name/Daily Budget, Audience (age range, gender, Bangladesh-only geo — no interest/behavior targeting, needs Meta's separate targeting-search API), and Ad (a `Select` of products with a real image only, whose name/price/image/storefront-URL auto-fill headline/primary text/destination — all editable — plus a Call To Action). `MetaAdsCreationService` drives the real chain: `MetaMarketingApiClient::createCampaign()` → `createAdSet()` → `uploadAdImage()` (raw bytes via `CompanyStorageService::locatePublic()`, never a public-URL fetch) → `createAdCreative()` → `createAd()`. **Every create call hard-codes `status: PAUSED`** regardless of the form — the Phase B Resume action is the only way anything created here starts spending. Local rows (`source: 'erp'`, `product_id` set) are persisted immediately after each Meta call succeeds — not one wrapped transaction — so a mid-chain failure leaves the database matching whatever Meta actually has, never silently orphaning an already-created campaign. Deliberately scoped to one objective (`OUTCOME_TRAFFIC`/`LINK_CLICKS`/`IMPRESSIONS` — no pixel/conversions setup needed) and Product-sourced images only (no separate manual upload).
- `MetaAdAccount` gained a **Facebook Page ID** (`credentials.page_id`/`pageId()`/`canCreateAds()`) — Meta requires every ad creative to attach to a real Page (`object_story_spec.page_id`); only needed for Phase C, existing accounts keep viewing/syncing/pausing without it.
- **Phase D AI Marketing Assistant** (**Ads → AI Assistant**, `MetaAdsAiAssistant`): `MetaAdsAiAssistantService` is a grounded, tool-calling agent in the same shape as `App\Services\Crm\AiReplyService`, reusing the exact same per-company `AiSettingsService`/`AiLlmClient` provider+model+API-key configuration shared with the WhatsApp assistant — zero new credential UI. Each `MetaAdAccount` gained `ai_daily_budget_min`/`ai_daily_budget_max`/`ai_max_duration_days`; **the assistant is switched off entirely for an account until `ai_daily_budget_max` is set** (`aiGuardrailsConfigured()`) — there is no invented default spending ceiling.
- Tools: `get_candidate_products` (real, company-scoped, in-stock/active/imaged products with margin and trailing 30/60-day sales velocity from `OrderItem`/`Order::ACCOUNTED_STATUSES`), `get_product_ad_history` (real past `MetaAd`-level performance for a product, ad-level only — deliberately not also summing Ad Set level, since this app's own create flow puts the same `product_id` on both and summing both would double-count), `get_account_summary` (real account totals + its own guardrails), `submit_recommendation` (a `recommended` pick plus up to 2 `alternatives`, each with real per-pick reasoning, plus a `comparison_reasoning`), and `report_no_candidates`.
- Two safety nets, deliberately different in kind from `AiReplyService`'s "every ৳ must match a tool result" check (that check exists because that text is sent straight to a paying customer — here `reasoning_text` is internal/owner-facing only, never sent anywhere): any `product_id` the model proposes that `get_candidate_products` didn't actually return this run gets the whole submission rejected (no rows created — no hallucinated products); `daily_budget`/`duration_days`/age-range/gender/call-to-action are all hard-clamped in code against the account's own guardrails regardless of what the model outputs. `suggested_duration_days` is advisory-only guidance text — Phase C's create form has no start/stop-time field, so it's never wired into a real Meta value.
- Every run persists 1–3 new `MetaAdProposal` rows (`status: draft`, one `is_recommended = true`), first marking the account's previous drafts `dismissed` (kept, not deleted, as an audit trail). The **AI Assistant** page lists them per account with a Reasoning modal and **Review & Launch** / **Dismiss** row actions; Review & Launch opens `CreateMetaAdCampaign` pre-filled (`?proposalId=...`) — the owner reviews/edits and explicitly submits; on success the proposal is marked `launched` and linked to the real (still-PAUSED) campaign it created. **The AI itself never calls Meta and never activates anything** — Phase C's PAUSED-on-create rule and Phase B's explicit Resume are the only paths to real spending, unchanged.
- **Phase E Events Manager** (**Ads → Events Manager**, `MetaEventsManager`): an account + Pixel + date-window selector (Pixel options come live from the company's already-configured `StorefrontSetting`/Meta CAPI pixels via `StorefrontMetaTrackingService::pixelConfigurations()` — no new pixel-credential field anywhere; empty state links to Storefront → Meta CAPI when none is configured yet). A **Pixel Health** panel shows real Pixel identity (`MetaMarketingApiClient::pixel()`) and real event-volume-by-type for the window (`pixelEventStats()`, `GET /{pixel_id}/stats?aggregation=event`) next to — never merged with — this app's own local `storefront_meta_events` send-attempt counts for the same pixel/window, labeled "What Meta recorded" vs "What we attempted to send." Meta's public docs don't fully specify the stats endpoint's row shape, so rows are parsed defensively (best-effort key detection) with a graceful fallback notice instead of guessing — covered by a deliberate regression test. Pixel Health is fetched explicitly (page load + selector change + a **Refresh Pixel Health** action), never on an unrelated render, since (unlike `MetaAdsDashboard::stats()`) these are live Meta calls.
- Below that, a real **Audiences** table (`meta_audiences`, `MetaAudience`, `source: 'meta'`/`'erp'` mirroring `MetaAdCampaign`'s convention): **Sync Audiences** (`MetaAudienceSyncService`) pulls Website/Lookalike Custom Audiences from Meta and upserts locally by `meta_id`, deliberately never touching `source`/`pixel_id`/`retention_days`/`rule`/origin/lookalike fields on an existing row so a periodic sync can't clobber what **New Audience** set at creation time; a sync failure is left to propagate (there's no per-audience-sync failure column) and the page's action catches/reports it, rather than being silently swallowed. **New Audience** creates either a **Website Visitors** audience (from a configured Pixel, retention 1–180 days, optional "URL contains" filter — `MetaMarketingApiClient::websiteAudienceRule()` is a shared, pure rule-builder used both for the real request and for what's persisted locally, so they can never drift apart) or a **Lookalike** (sourced only from this account's own Website-subtype audiences — never an arbitrary Meta-side audience — with an editable target country defaulting to `BD` and a 1–20% size). **Delete** calls Meta first and only removes the local row once Meta confirms, the same "Meta first, then local" discipline as Phase B's Pause/Resume.
- Deliberately out of scope: "Customer List" (bulk hashed-PII-upload) audiences — a materially bigger, separate privacy-sensitive ask; a fabricated Pixel "match quality" score (Meta doesn't expose this via public API).

Important files:

```text
database/migrations/2026_08_14_040000_create_meta_ad_accounts_table.php
database/migrations/2026_08_14_050000_create_meta_ad_campaigns_table.php
database/migrations/2026_08_14_060000_create_meta_ad_sets_table.php
database/migrations/2026_08_14_070000_create_meta_ads_table.php
database/migrations/2026_08_15_010000_add_ai_guardrails_to_meta_ad_accounts_table.php
database/migrations/2026_08_15_020000_create_meta_ad_proposals_table.php
database/migrations/2026_08_15_030000_create_meta_audiences_table.php
app/Models/MetaAdAccount.php
app/Models/MetaAdCampaign.php
app/Models/MetaAdSet.php
app/Models/MetaAd.php
app/Models/MetaAdProposal.php
app/Models/MetaAudience.php
app/Services/MetaMarketingApiClient.php
app/Services/MetaAdsSyncService.php
app/Services/MetaAdsCreationService.php
app/Services/MetaAdsAiAssistantService.php
app/Services/MetaAudienceSyncService.php
app/Console/Commands/SyncMetaAdsData.php
app/Filament/Clusters/Ads.php
app/Filament/Resources/MetaAdAccounts/
app/Filament/Pages/MetaAdsDashboard.php
app/Filament/Pages/CreateMetaAdCampaign.php
app/Filament/Pages/MetaAdsAiAssistant.php
app/Filament/Pages/MetaEventsManager.php
resources/views/filament/pages/meta-ads-dashboard.blade.php
resources/views/filament/pages/create-meta-ad-campaign.blade.php
resources/views/filament/pages/meta-ads-ai-assistant.blade.php
resources/views/filament/pages/meta-events-manager.blade.php
tests/Feature/MetaMarketingApiClientTest.php
tests/Feature/MetaAdsSyncServiceTest.php
tests/Feature/MetaAdsDashboardPageTest.php
tests/Feature/MetaAdsCreationServiceTest.php
tests/Feature/CreateMetaAdCampaignPageTest.php
tests/Feature/MetaAdsAiAssistantServiceTest.php
tests/Feature/MetaAdsAiAssistantPageTest.php
tests/Feature/MetaAdAccountResourceTest.php
tests/Feature/MetaAudienceSyncServiceTest.php
tests/Feature/MetaEventsManagerPageTest.php
```

### Customer Success and Risk Score

- The module uses explainable rules rather than machine learning. Every deduction is stored as a named factor.
- Company-level profiles track courier totals plus delivered, returned, and cancelled ratios by customer phone.
- Scores map to Low (`80-100`), Medium (`50-79`), and High (`0-49`) risk; an active global/company blacklist produces the separate Blacklisted level.
- Checks run when an Order enters an accounted status (`confirmed`, `processing`, or `completed`) and again immediately before courier booking.
- Global or company blacklist matches block courier booking pending owner review.
- Terminal courier status changes create idempotent customer risk events and refresh the profile.
- Risk badges appear in Customer and Order lists/details; booking forms show the current score before submission.
- Super Admin manages global/company blacklist entries under the `Customer Success` cluster.
- High-risk orders create manager approval requests before courier booking can continue.
- Blacklisted matches create owner approval requests before courier booking can continue.
- Risk review, risk event, and rule settings screens live under the `Customer Success` cluster.
- The risk profiles list shows the Customer Success & Risk figures above the table (the home page's to-do list counts waiting risk reviews).
- Super Admin can tune risk thresholds and deduction weights without changing code.
- On a phone the risk profile, review, event and blacklist lists show one card per row (`resources/views/filament/customer-risk/`); events are named in words with the score change signed, and the stored raw data is behind the column button. Verify with `php artisan test tests/Feature/CustomerRiskListsTest.php`.

Important files:

```text
app/Services/CustomerRiskService.php
app/Services/CustomerRiskSettingsService.php
app/Models/CustomerRiskProfile.php
app/Models/CustomerRiskEvent.php
app/Models/CustomerBlacklist.php
app/Models/CustomerRiskReview.php
app/Models/FraudCheck.php
app/Filament/Resources/CustomerRiskProfiles/
app/Filament/Resources/CustomerBlacklists/
app/Filament/Resources/CustomerRiskReviews/
app/Filament/Resources/CustomerRiskEvents/
app/Filament/Pages/CustomerRiskSettings.php
tests/Feature/CustomerRiskTest.php
tests/Feature/CustomerRiskListsTest.php
```

### Shipment and Container Tracking

- Company-scoped containers track container number, shipping line, route, lifecycle status, and estimated/actual departure and arrival dates.
- Company-scoped shipments link an optional Purchase and Container and track carrier, transport mode, tracking number, status, shipped/ETA/received dates, and notes.
- Shipment validation rejects a Purchase or Container from another company.
- Shipment and container tracking is embedded inside each Purchase View/Edit page; the standalone Shipment and Container resources are intentionally hidden from sidebar navigation.
- Draft purchases allow shipment planning and inline container creation. Received purchases show read-only logistics history. Cancelled purchases show existing logistics history only when records exist.

### Release and Update Safety

Release-note audience filtering in `app/Support/AppRelease.php` recognizes inline `Technical Notes:` labels as well as technical section headings and operational keywords. Managers receive ordinary feature entries; technical entries remain available to super admins. Verify `/admin/settings/release-notes` with `php artisan test --compact tests/Feature/ReleaseNotesTest.php`, including the inline-label regression fixture.

- Human-readable release metadata is centralized in `AppRelease`, `CHANGELOG.md`, and `config/release.php`; machine deployment identity is resolved separately by `AppDeployment`.
- `npm run build` writes `public/build/deployment.json` atomically. Its artifact identity combines Git/platform commit (when available), a deterministic whole-source hash (including PHP, routes, migrations, views, frontend source, public static files, locks, and changelog), and the built Vite manifest hash. Same-commit source/asset changes therefore still produce a new identity.
- Runtime readiness compares the metadata asset hash with the actual Vite manifest and fails closed when build metadata is missing, mixed, or belongs to another runtime commit.
- The no-cache `/health/version` response exposes `deployment_id`, readiness, source/assets hashes, build time, configured version, and latest published version. The admin updater requires two matching observations before treating a different deployment as ready, reducing false prompts during rolling replacement.
- Both browser and server compare deployment build times. A confirmed update remains sticky, older rolling nodes cannot overwrite the latest database baseline or masquerade as an upgrade, and the POST must carry the exact deployment ID the user confirmed before acknowledgement/cache clearing is allowed.
- An open admin/browser/Capacitor session never auto-reloads across a detected deployment. Save-result refresh, mobile pull-to-refresh, focus/online checks, and the 15-second poll reveal a warning-colored **Upgrade App** action immediately above **Sign out** instead. While that update remains pending, same-origin `/admin` anchor and cancellable Livewire SPA navigation are held on the loaded screen and open the upgrade prompt; hash-only navigation and normal save/Livewire actions remain available.
- The native confirmation modal warns the user to save unfinished work. Only its authenticated `POST /admin/app-upgrade` request can acknowledge the exact confirmed deployment and perform the deliberate cache-cleared full reload; notification delivery, viewing Release Notes, dismissing the modal, receiving a push, or tapping a push must never acknowledge it.
- Per-user acknowledgement lives on `users.acknowledged_app_deployment_id`. `app_update_deliveries` has a unique user/deployment pair, so retries and concurrent scheduler/request discovery cannot duplicate an update alert.
- The acknowledged deployment also records `acknowledged_app_version`, `acknowledged_app_commit`, and `acknowledged_app_built_at`. A newly created user is initialized to the then-current ready deployment; after that baseline, these values change only when Upgrade App is explicitly confirmed, allowing Release Notes to distinguish installed from available release state honestly.
- Release Notes resolves state through `AppReleaseStateService`: the acknowledged version is labelled **Installed version**, a newer unacknowledged release is labelled **Update available**, and release history is capped at the installed version so a deployment is never presented as installed merely because its code is now on the server.
- `AppUpdateService` writes Filament-format database notifications synchronously; update alerts do not depend on a queue worker. Request-time sync is non-blocking and delivers only to the current user; `release:notify-deploy` fills missing active users. Existing delivery rows provide a fast path for users who intentionally leave an update pending.
- Native Android push registration uses authenticated, throttled `POST /admin/push-devices` (`admin.push-devices.store`) and `DELETE /admin/push-devices` (`admin.push-devices.destroy`) endpoints. FCM tokens are encrypted at rest and indexed only by a SHA-256 lookup hash; token rotation and user changes update ownership idempotently.
- `resources/js/push-notifications.js` runs only in native Android, requests notification permission, registers the Capacitor/FCM token after an authenticated admin screen loads, and forwards foreground receipt or notification taps to `window.ZamZamAppUpdater.receiveUpdateNotification()`. That bridge verifies the server deployment before showing the prompt and never reloads or acknowledges on its own.
- `release:notify-deploy` also sends high-priority FCM HTTP v1 alerts when Firebase is enabled. `app_update_push_deliveries` uniquely identifies each device/deployment, transient failures are retried, and only provider-confirmed unregistered/mismatched tokens are disabled.
- The Firebase service-account JSON is a server secret. Prefer a read-only mounted file through `FIREBASE_CREDENTIALS`; the base64 environment alternative is supported when secret files are unavailable. Never put either credential in a `VITE_*` variable or commit it.
- Filament database notifications are eagerly mounted and poll every 15 seconds. The mobile avatar-menu notification badge is a matching Livewire poller and counts only unread Filament-format rows.
- Business alerts are company-scoped: `notifications.company_id` (indexed) is set on create, `App\Models\DatabaseNotification` has a `company` global scope, and `User::notifications()` uses it, so the bell, badge, mobile menu, mark-all-read and clear show only the active company plus system-wide (`company_id = null`) rows. Super admins receive every company's alerts (`BusinessNotificationService::notifyCompany()`), and `GET /admin/notifications/open?token=...` switches the session to the alert's company before redirecting. Push links are host-independent `/admin` paths (`App\Support\NotificationActionUrl`); an absolute storefront/reseller URL is what made the Capacitor APK open the system browser and hit a 404. Phone browsers no longer register web push (the APK is the mobile channel). Verify with `php artisan test --filter=Notification` and a real company-B push tap.
- The Android app defaults the admin panel to **90% zoom**: the panel's HEAD_END render hook sees the WebView's `; wv` user-agent and adds `html { zoom: 0.9; width: 100%; }`. A normal mobile browser is untouched. No APK rebuild; test `AppWebViewZoomTest` in both cases.
- **The Android APK built by CI updates the app without an uninstall (owner report 2026-11-16).** Android accepts an update only when it carries the same signing key, and a fresh build machine makes a new random debug key, so the `erp` debug APK is now signed with one fixed key from the repository secret `ERP_KEYSTORE_BASE64` (`android/app/build.gradle` `signingConfigs.debug`, `.github/workflows/deploy.yml` step "Prepare the app signing key"; setup in `docs/deployment.md`, "Android app signing key"). The version code is the workflow run number. Without the secret the job warns and signs with the runner's own debug key. The run's summary page shows the signing certificate (SHA-256); the same value in two builds means an update installs over the old app. After the key changes once, the app on the phone has to be uninstalled once.
- **The Android app updates itself from the ERP (owner request 2026-11-16).** CI posts every APK to `POST /api/android-releases` (Bearer token a super admin makes on Settings → App releases, GitHub secret `ERP_APK_UPLOAD_TOKEN`); the ERP keeps it as a draft (`android_releases`, files in `storage/app/private/android-releases`), a super admin **Publish**es one, phones that are behind get the push `android-app-update` and an in-app notice, and the **App update** page (`/admin/android-app`, profile menu) downloads and installs it through `window.ZzAppUpdate` (`AppUpdateBridge.java`: https + own host only, size + SHA-256, same package, newer version, Android's PackageInstaller; the person confirms in Android's window). The update must be signed with the same key as the installed app (see the signing-key bullet). ERP app only; a phone browser gets the APK as a download (also the first install). Details, owner steps and the phone check: `docs/android-app-update.md`. Tests: `AndroidReleaseUpdateTest`, `AndroidAppUpdatePagesTest`, `npm run test:android-app-update`, `AppUpdatePolicyTest`.
- **The IMS app for iPhone is served by the ERP at `/zamzam-one/` (owner 2026-12-16).** CI job `release-ims-web` (`ims-app.yml`) builds the web version of `ims-app/` on every `main` push that changes `ims-app/` and posts it to `POST /api/ims-web-releases` (same token as the APK); it goes live at once (`ims_web_releases`, files in `storage/app/private/ims-web-releases`), and Settings → **iPhone app releases** switches back to an earlier build. Served outside the `web` group by `ImsWebAppController` (no-cache + ETag, gzip). Details: `docs/mobile-app/WEB-IPHONE-PLAN.md` §5b. Tests: `ImsWebAppReleaseTest`.
- The avatar menu exposes native **Profile Settings** at `/admin/profile`. It edits only the signed-in user's name, email, and password; role/company access remains outside that form.
- Deferred upgrade retains the currently loaded frontend shell only. The server-side PHP/backend changes when the release is deployed, and a refresh, sign-in, Android process restart/WebView eviction, deep link, or app reopen can load that current backend before acknowledgement. Preserving the old full application until a device approves requires immutable old/new blue/green releases, restart-safe per-device or per-user sticky routing, shared sessions/database/object storage, backward-compatible migrations, and explicit promotion/retirement; a single replaced Coolify container cannot guarantee that behavior.
- The admin panel includes a Release Notes page rendered with native Filament sections, badges, buttons, and empty states without page-local CSS.
- `CHANGELOG.md` records notable production changes.
- Current published release is **v2.2.0** (2026-08-26), covering real-time push notifications, dashboard-managed checkout payment methods, shared stock pools, on-device Android crash reporting, a consolidated Integrations settings page, and a race-condition/quotation-link/storefront-preview/courier-webhook security pass; the configured version, release type, date, and latest `CHANGELOG.md` entry are covered by `ReleaseNotesTest` so they cannot drift apart.
- Production deployment documentation requires a database backup before migrations.
- Routine production updates must not run broad seeders, `migrate:fresh`, or other destructive commands.
- Release types include major, minor, patch, security, hotfix, and maintenance updates.

Important files:

```text
app/Support/AppRelease.php
app/Support/AppDeployment.php
app/Services/AppReleaseStateService.php
app/Services/AppUpdateService.php
app/Services/AppUpdatePushService.php
app/Services/FirebaseHttpV1Sender.php
app/Notifications/AppUpdateAvailable.php
app/Http/Controllers/Admin/AppUpgradeController.php
app/Http/Controllers/Admin/PushDeviceController.php
app/Http/Middleware/SyncAppUpdates.php
app/Models/AppUpdateDelivery.php
app/Models/AppUpdatePushDelivery.php
app/Models/PushDevice.php
app/Filament/Pages/ReleaseNotes.php
app/Providers/Filament/AdminPanelProvider.php
resources/views/filament/pages/release-notes.blade.php
resources/views/filament/partials/app-updater.blade.php
resources/js/app-updater.js
resources/js/push-notifications.js
scripts/write-deployment-metadata.mjs
database/migrations/2026_07_23_000000_create_app_update_tracking.php
database/migrations/2026_07_23_120000_create_native_push_tracking_tables.php
config/release.php
config/native_push.php
capacitor.config.json
android/app/src/main/AndroidManifest.xml
CHANGELOG.md
docs/release-policy.md
docs/update-safety.md
tests/Feature/AppUpgradeTest.php
tests/Feature/ReleaseNotificationTest.php
tests/Feature/MobileDatabaseNotificationsMenuItemTest.php
tests/Unit/Support/AppDeploymentTest.php
tests/Feature/ReleaseNotesTest.php
tests/Feature/AppUpdatePushTest.php
tests/Feature/PushDeviceRegistrationTest.php
tests/Node/app-updater.test.mjs
tests/Node/push-notifications.test.mjs
tests/Unit/Services/FirebaseHttpV1SenderTest.php
```

Verification:

```bash
npm run test:deployment-metadata
npm run test:app-updater
npm run test:push-notifications
npm run build
npx cap sync android
php artisan migrate --force
php artisan config:cache
php artisan release:notify-deploy
php artisan test tests/Feature/AppUpgradeTest.php tests/Feature/ReleaseNotificationTest.php tests/Feature/AppUpdatePushTest.php tests/Feature/PushDeviceRegistrationTest.php tests/Unit/Services/FirebaseHttpV1SenderTest.php
```

The committed `.env.testing` forces both the default SQLite and explicit
`demo` connections used by standalone Artisan `--env=testing` commands onto
in-memory SQLite. `demo:refresh` also respects its configured demo path and
skips filesystem setup for `:memory:`. This prevents CLI migration checks from
falling back to a persisted local/demo database; `TestingEnvironmentSafetyTest`
locks that contract.

### Storefront Foundation

The project includes a native Laravel Blade storefront foundation. Do not install Lunar or create a duplicate ecommerce model layer. Storefront work must reuse the existing ERP `Company`, `Product`, `Category`, `Customer`, `Order`, stock, risk, and courier flows.

Current behavior:

- Public storefront routing is custom-domain aware through `ResolveCompanyFromDomain`.
- Company domains live on `companies.domain`; verification state lives on `companies.domain_verified`.
- Storefront publishing and brand settings live in `storefront_settings`.
- The Filament admin resource is shown as `Settings` in the `Site` cluster; its internal resource and model names remain `StorefrontSettingResource` and `StorefrontSetting`.
- Site `Settings` also acts as the admin launch-readiness dashboard using Filament default table columns/actions: readiness score, missing setup checklist, domain verification, visible product count, published page count, Preview, and Open Site. Its table is fail-closed without a resolved context, shows only the selected company's storefront when one company is active, and shows every accessible storefront only in explicit `All Companies` mode.
- Site → Settings is the only admin editor for storefront domain and domain verification even though the canonical fields remain on `companies.domain` and `companies.domain_verified`. Company create/edit forms do not expose either writable control; Company list/view may show their values as read-only status. Storefront Settings create/edit synchronizes the company fields inside a database transaction, rejects duplicate domains before the unique constraint can throw a 500, and automatically clears verification whenever the normalized hostname changes. Save the new hostname first, verify DNS/server routing, then enable **Domain verified** in a second save.
- Storefront content pages live in `storefront_pages`.
- The Filament admin resource is shown as `Pages` in the `Site` cluster for About, Return Policy, Privacy Policy, Terms, and similar public pages; the underlying `StorefrontPageResource` name and routes remain unchanged.
- Site Settings create/edit submit actions use the default Filament page header; the custom Storefront edit header is sticky below the 4rem Filament top bar and keeps **Save changes** available while scrolling without duplicating a footer save button. Shared sticky save actions submit through Filament's native form flow and explicitly target the resource page's `form` element (with a non-form fallback), so the same control reliably saves both Site Settings and Company edit/create forms. Page management is intentionally available only from the main **Pages** navigation item, so Site Settings list, edit, and table rows do not duplicate page shortcuts. Company Settings uses the same header pattern and hides its save action in All Companies mode.
- Site Settings create/edit forms use the same section navigation pattern as the Meta CAPI page. Desktop shows an icon-only rail that expands on hover/focus; mobile shows a sticky menu button above the page title. The active section is highlighted and stored in the `section` query string, and only that section group is rendered while hidden form state remains available to the normal Filament save flow. The groups are Publishing, Theme & Layout, Design System, Homepage, Launch & Branding, Checkout & Protection, Payments & Integrations, Notifications, and Navigation & SEO. Homepage shows hero/trust/countdown fields for the Built-in theme, Marketplace Pro campaign fields for the Marketplace Pro theme, and hero heading/subheading/call-to-action fields for Noor Solar Energy, so the destination never becomes empty solely because of the selected theme. WooCommerce synchronization is available only inside the **Payments & Integrations → WooCommerce Import** section after saved credentials are present; it is not duplicated in page headers or Site Settings table actions.
- Verify the Site Settings navigation by opening `/admin/storefront/storefront-settings/{record}/edit`, switching several sections, confirming the `section` query value and active highlight change together, and checking the mobile menu at a width below 1024px. The focused automated coverage is `php artisan test tests/Feature/PhaseFourAdminPagesTest.php`.
- Product storefront URLs use company-scoped product slugs.
- Orders have a `source` value so future checkout orders can be identified as `storefront`.
- Production storefront URLs are domain based, for example `/products`, `/category/{slug}`, and `/product/{slug}` on the mapped company domain.
- Local development preview URLs are available without editing the hosts file:
  - `/storefront`
  - `/storefront/{company-slug}`
  - `/storefront/{company-slug}/products`
  - `/storefront/{company-slug}/category/{slug}`
  - `/storefront/{company-slug}/product/{slug}`
  - `/storefront/{company-slug}/cart`
- The demo seeder creates a published Main Company storefront setting so `/storefront` shows products immediately after `php artisan demo:refresh`.
- Storefront cart is session based and company scoped. Cart keys are isolated by company ID, so items added on one storefront domain/company do not appear in another company cart.
- Cart supports add, update quantity, remove item, stock capping, empty-cart state, and subtotal summary.
- Variable products can be added to the storefront cart by option/variant. Cart line keys include product and variant IDs so multiple options of the same product remain separate lines.
- Cart routes on production custom domains:
  - `GET /cart`
  - `POST /cart/items/{product-slug}`
  - `PATCH /cart/items/{product-slug}`
  - `DELETE /cart/items/{product-slug}`
- Cart routes on local preview:
  - `GET /storefront/{company-slug}/cart`
  - `POST /storefront/{company-slug}/cart/items/{product-slug}`
  - `PATCH /storefront/{company-slug}/cart/items/{product-slug}`
  - `DELETE /storefront/{company-slug}/cart/items/{product-slug}`
- Checkout is now implemented for storefront carts. Customers submit name, phone, optional email, delivery address, and note.
- Checkout reuses or updates an existing company-scoped Customer by phone; new storefront customers use `customer_source = website`.
- Checkout creates existing ERP `Order` and `OrderItem` records with `source = storefront`.
- Storefront checkout stores `product_variant_id` and a human-readable `variant_label` on order items when the customer buys a product variant. Variant unit price and cost are used when present.
- Storefront orders are created as `draft` by design. Stock is not deducted until an admin reviews and confirms/completes the order through the ERP order workflow.
- Draft storefront orders do not increase `Today Sales`; the dashboard shows them separately as `Storefront Pending` with pending order count and amount.
- The Orders table and Order detail page display the order `Source` badge, and the Orders table can be filtered by `Admin` or `Storefront` source.
- Checkout validates current cart stock and clears the cart after successful order creation.
- Checkout protection is company-configurable from **Site → Site Theme → Checkout Protection**. `off` preserves the legacy checkout, `observe` records policy signals without blocking, and `enforce` rejects a policy violation with a generic customer-facing message. The policy can require a valid Bangladesh mobile number, enforce global/company phone/email/IP blacklist entries, and limit recent non-cancelled storefront orders by phone, email, and IP over a configurable time window. Valid `+880`/`880`/local submissions are normalized to `01XXXXXXXXX` before customer matching. `StorefrontCheckoutPolicyService` is authoritative for both production and preview checkout paths.
- Policy evaluations are written to company-scoped `storefront_checkout_attempts`. Raw identity values are not copied into this audit table: keyed hashes support rate-limit matching and masked phone/email/IP values support staff review. Outcomes progress through allowed/observed/blocked and, where applicable, pending-payment/accepted; accepted attempts link to the resulting ERP Order. The same record stores the courier success ratio (when a provider answered), required advance, and internal advance-reason keys. Staff with sales-view access get the read-only Filament default table at **Site → Checkout Attempts**. Blacklist reasons, courier scores, thresholds, and exact policy signals are never exposed to the customer.
- Checkout advances now use one server-authoritative eligibility decision in `StorefrontPaymentEligibilityService`. It takes the maximum—not the sum—of applicable pre-order, new-customer delivery, and courier-risk requirements, capped at the checkout total, so one checkout is never double-charged. The customer and final Order are not created until the company's active online payment gateway verifies the exact expected amount; the encrypted `storefront_payments.checkout_data` snapshot is then consumed atomically, the advance is recorded in `orders.paid_amount`, and the full invoice total/due balance remains intact. Legacy `new_customer_delivery` payments remain finalizable for deployment compatibility, while new flows use `checkout_advance`.
- **Two selectable online payment gateways**: each company picks **ZiniPay** or **PayStation** at Storefront Settings → **Online Payments** → **Active gateway**, and configures only that gateway's own encrypted credentials (`payment_credentials` JSON — never shared across companies or gateways). `App\Contracts\PaymentGatewayClient` is the shared interface (`isConfigured()`, `createPayment()`, `verifyPayment()`), implemented by `ZiniPayClient` and `PayStationClient`; `App\Services\PaymentGatewayResolver` resolves the right client (mirrors `CourierManager`'s adapter-map pattern). A payment is always verified through the gateway it was **created** with (`$payment->gateway`), not the setting's currently-selected one, so switching gateways mid-flight never breaks a payment already in progress. PayStation has only one callback URL (no separate success/cancel/webhook) and never returns its own invoice id, so the app generates one (`(string) $payment->getKey()`); its browser-return route uses `hasValidSignatureWhileIgnoring(['invoice_number', 'trx_id'])` since PayStation appends those onto the signed return URL.
- Courier-history advance eligibility is opt-in per company at **Site → Site Theme → Checkout Protection**. Admins choose the minimum successful-delivery ratio, fixed or percentage advance, and whether a genuine zero-history response permits COD or requires the advance. `ExternalCourierFraudService` checks configured Pathao/Steadfast/RedX merchant accounts and reuses its 24-hour cache. A risk rule is applied only when at least one courier actually answers; missing credentials, timeouts, or all-provider failure are treated as `unavailable` and fail open. The storefront shows only the configurable generic advance notice.
- Storefront delivery is weight based: `weight_kg × quantity` is summed (a variation's own `product_variants.weight_kg` when set, else `products.weight_kg`), rounded up to a minimum/started whole kilogram, then charged using company-specific first-kg rates (default BDT 70 inside Dhaka, BDT 110 outside) plus the additional-kg rate (default BDT 20). `StorefrontDeliveryService` is the single calculator used by both the checkout display and persisted order.
- Checkout payment returns use temporary-signed `/checkout/payment/{payment}/return` URLs. The return and each gateway's own webhook (`/webhooks/zinipay/{payment}`, `/webhooks/paystation/{payment}`) both call `StorefrontPaymentService`, so verification and order creation are idempotent; successful delivery advance is stored in `orders.paid_amount`, leaving only the product balance due on delivery.
- Checkout success pages show the generated ERP order number and order summary. Production success URLs are temporary-signed for 24 hours; an unsigned URL is accepted only for the authenticated customer who owns that order. Gateway redirect/cancel URLs use the same signed success URL. Local admin preview remains unsigned.
- Thank-you pages show customer/delivery data, item and payment breakdowns, a company-configurable WhatsApp group CTA, and a prefilled complaint link. Public complaints are accepted at `/complaints` (preview: `/storefront/{company}/complaints`) using an order ID, invoice/order number, or phone number. Records live in company-scoped `storefront_complaints`, receive a sequential `CMP-YYYYMMDD-####` reference, and are managed with Filament's default UI under **Site → Complaints**.
- Each company's Site Theme record has its own encrypted Telegram bot token and chat ID. When complaint Telegram delivery is enabled, `TelegramComplaintService` sends the complaint to that company's configured chat and retains sent/failed diagnostics on the complaint; a Telegram failure never loses the database complaint.
- Production checkout routes on custom domains:
  - `GET /checkout`
  - `POST /checkout`
  - `GET /checkout/success/{order}`
- Storefront order tracking lets customers search by ERP order number and view order status, the current delivery status only after an admin/courier update, latest courier/provider/tracking ID, totals, due amount, and ordered items. Default `Not Booked` delivery status stays hidden on the customer-facing page.
- Admin/courier status changes appear as chronological `Tracking Updates` rather than a fixed list of possible statuses. Order status and delivery status updates come from order audit logs; courier updates come from courier status logs.
- Tracking update markers and the `Latest` badge are styled in `resources/views/storefront/track/show.blade.php`; markers use 100px rounded corners and the latest badge uses compact 10px horizontal padding.
- Tracking only exposes orders from the current storefront company and only when `source = storefront`; admin orders and other-company orders are never revealed. Public search requires both order number and checkout phone. A temporary-signed tracking link or an authenticated owning customer may open the same order without putting the phone number in the URL.
- Production customer order history at `/account/orders` requires the company-scoped `customer` guard and shows only that customer's current-company storefront orders. Signed-out visitors are sent to account login; when customer accounts are disabled they are sent to manual order tracking. Phone-only history lookup is retained only on the local/authenticated admin preview route.
- Customer account settings use one responsive account shell: mobile gets horizontally scrollable 44px-touch navigation and desktop gets a sticky sidebar. `/account` shows order metrics, recent orders, and recent account activity; `/account/profile`, `/account/orders`, and `/account/activity` share the same private navigation and opaque dark-mode card surfaces.
- Customer activities persist in `storefront_customer_activities`, scoped by both company and customer. Registration, successful login, profile updates, password changes/resets, authenticated checkout, and successful reorder actions write customer-facing timeline events. Activity metadata may link an owned storefront order, but another customer or company cannot read it.
- Deployments and existing demo databases must run the customer-activity migration (`php artisan migrate`, demo: `php artisan migrate --database=demo`). Account actions remain available if the table is temporarily absent during deployment; activity recording resumes after migration instead of failing registration with a 500 response.
- B2B wholesale rules live on products: `products.moq` (nullable minimum order quantity) and `products.tier_prices` (nullable JSON list of `{min_qty, price}` rows), edited in the Product form's "Wholesale (B2B)" section. On the storefront, cart quantities are clamped up to the MOQ; quantity 0 still removes a normal line. Non-preorder stock remains the upper cap, while non-variant preorders can reach `StorefrontCart::PREORDER_STOCK_CEILING` (100,000) even at zero current stock. Non-variant cart lines use `Product::priceForQuantity()` — the deepest matching tier price, falling back to `selling_price`; variant lines keep their variant price. Covered by `tests/Feature/StorefrontB2bTest.php` and `tests/Feature/StorefrontPreorderPaymentTest.php`.
- Customer balances remain staff-only and are not rendered in storefront order history.
- Each order card has a `Reorder` button (`POST /account/orders/{orderNo}/reorder`, preview: `POST /storefront/{company-slug}/account/orders/{orderNo}/reorder`). Production requires the authenticated customer who owns the order; local preview retains phone verification. Reorder adds still-available products/variants with the same stock/preorder caps, skips discontinued items, and redirects to the cart with a status message. Covered by `tests/Feature/StorefrontReorderTest.php`.
- Published storefront pages are available from footer links and at `/pages/{slug}`. Unpublished pages and other-company pages return 404.
- In local/testing, `/pages/{slug}` falls back to the first published storefront company so admins can preview content pages on `127.0.0.1`; local company-scoped preview still works at `/storefront/{company-slug}/pages/{slug}`.
- **Error messages (2026-12-27):** field rules in Bangla are `lang/bn/validation.php`; a message written by hand in `withMessages()` or `$fail()` goes through `__()` (guarded by `BanglaErrorMessagesTest`). An empty field's wording comes from `App\Support\FieldErrors` (choose / enter / upload / add).
- **Order form layout (2026-12-27):** items are a table repeater (one line each); status, delivery method and courier are in **Delivery**; invoice number, date, warehouse, reseller and delivery status in the closed **More options** section; the header card shows on the edit page only; Totals and Payment stay separate cards. A new order field goes into the section it belongs to, a rarely used one into More options.
- Admin Order forms use two explicit labels: `Order Status` for invoice/stock/accounts/reporting workflow and `Delivery Status` for storefront tracking/courier progress; courier booking actions may update delivery status automatically.
- Existing Order forms show those status fields read-only; staff use the controlled **Change status** action for workflow updates. Mixed selections can use the bulk action, which updates legal records and reports skipped incompatible transitions without partially changing them.
- Production tracking routes on custom domains:
  - `GET /track`
  - `GET /track/{orderNo}`
- Production customer account routes on custom domains:
  - `GET /account`
  - `GET /account/orders`
  - `GET /account/activity`
  - `POST /account/orders/{orderNo}/reorder`
  - `GET|POST /account/login`
  - `GET|POST /account/otp`
  - `GET|POST /account/otp/verify`
  - `GET|POST /account/register`
  - `GET|POST /account/forgot-password`
  - `GET|POST /account/reset-password`
  - `GET|PATCH /account/profile`
  - `PUT /account/password`
  - `POST /account/logout`
- Production storefront content routes on custom domains:
  - `GET /pages/{slug}`
- Local preview checkout routes:
  - `GET /storefront/{company-slug}/checkout`
  - `POST /storefront/{company-slug}/checkout`
  - `GET /storefront/{company-slug}/checkout/success/{order}`
- Local preview tracking routes:
  - `GET /storefront/{company-slug}/track`
  - `GET /storefront/{company-slug}/track/{orderNo}`
- Local preview customer account routes:
  - `GET /storefront/{company-slug}/account`
  - `GET|POST /storefront/{company-slug}/account/login`
  - `GET|POST /storefront/{company-slug}/account/otp`
  - `GET|POST /storefront/{company-slug}/account/otp/verify`
  - `GET|POST /storefront/{company-slug}/account/register`
  - `GET|POST /storefront/{company-slug}/account/forgot-password`
  - `GET|POST /storefront/{company-slug}/account/reset-password`
  - `GET|PATCH /storefront/{company-slug}/account/profile`
  - `PUT /storefront/{company-slug}/account/password`
  - `GET /storefront/{company-slug}/account/orders`
  - `GET /storefront/{company-slug}/account/activity`
  - `POST /storefront/{company-slug}/account/logout`
- Local preview storefront content routes:
  - `GET /storefront/{company-slug}/pages/{slug}`
- Storefront UI should use Tailwind CSS 4 via Vite and should aim for a polished Shopify-style ecommerce look: image-first product cards, clean collection tiles, strong CTA buttons, responsive mobile layout, and dark/light compatibility.
- Storefront layout includes SEO/Open Graph/Twitter metadata from storefront settings, compact mobile-safe header actions, footer WhatsApp contact, banner-image hero support, and explicit out-of-stock product states.
- Storefront SEO (2026-10-10): each indexable page sets its own title, description, share image and structured data through `App\Support\StorefrontSeo::current()` in its controller (every theme shares it); the layout prints the `<title>`, canonical link, robots tag, Open Graph tags and JSON-LD. A page is **not** indexable until its controller calls `index()`, so cart, checkout, tracking, account and any new page start out `noindex`. `/robots.txt` and `/sitemap.xml` are routes (`Storefront\SeoFilesController`), answered per domain; there is no static `public/robots.txt`. JSON-LD is built by `StorefrontSchema` from real catalog data only (no rating, because product pages show no reviews).
- Dark mode is a real class-based toggle, not just `prefers-color-scheme`. `resources/css/app.css` declares `@custom-variant dark (&:where(.dark, .dark *));` (storefront only; Filament's own dark mode is unaffected). `resources/views/storefront/layout.blade.php` sets the `dark` class before paint from `localStorage.storefrontTheme`, falling back to the company's `storefront_settings.theme_mode` (`system`/`light`/`dark`) on first visit. The toggle exposes its current action and pressed state; quantity steppers and shell controls use plain JavaScript, while page-level disclosure/checkout state may use Alpine from `resources/js/app.js`.
- Product listing supports `?sort=price_asc|price_desc` (default newest) and category quick-filter chips, handled in `StorefrontProductIndexController` and `PreviewController::products`.
- Product detail pages show a breadcrumb, a compact premium gallery capped at 480px on desktop, pointer-position hover zoom for fine-pointer devices, a sticky buy box with a quantity stepper, and a "You may also like" related-products rail (same category, excludes current product, limit 4), sourced from `StorefrontProductShowController` and `PreviewController::product`.
- Variable product detail pages show available variants/options, variant images, per-option stock/price, and quantity inputs so customers can add multiple variants in one submit.
- When no hero slide exists, the Built-in homepage fallback heading/subheading/CTA remain admin-editable via `storefront_settings.hero_heading`, `hero_subheading`, `hero_cta_label` (all nullable; blank falls back to the default "Shop the latest from {company}." copy in `home.blade.php`). Configured hero slides render through one shared image-only carousel in both Built-in and Marketplace Pro themes: full viewport width, one-third viewport height on desktop, one-sixth viewport height on mobile, `object-cover` cropping, no visible slide heading/subheading/CTA overlay, and a smooth 700ms autoplay transition for multiple images. `cta_url` or a linked product can still make the entire clean image clickable. Reduced-motion preferences disable autoplay and transitions.
- Marketplace Pro no longer renders the announcement/quote strip above the homepage banner. Its legacy database fields remain readable for backward compatibility, but the storefront and Site Settings form do not expose or use them.
- Public storefront copy should not expose implementation details such as unfinished roadmap steps; customer-facing text should describe direct ordering, review, confirmation, and tracking.
- Header includes a hover mega menu ("Categories") listing the current company's active categories that have available products, plus an optional call button (`storefront_settings.phone_number`, `tel:` link) next to the WhatsApp button. Both are queried inline in `layout.blade.php`.
- Homepage hero banners support separate desktop and mobile images through `storefront_slides.image` and `storefront_slides.image_mobile`, swapped via a `<picture>` breakpoint at 640px in `partials/image-banner.blade.php`. Both variants use `object-cover` inside the viewport-based banner stage documented above.
- Homepage includes a static 4-step "how to order" explainer section (no backend data) between the hero and the category grid.
- Footer includes a "Our other brands" cross-promotion section listing other active companies that have a published storefront and a domain set, linking to `https://{domain}`.
- A fixed mobile bottom nav bar (Home/Category/Cart/Account, `sm:hidden`) is rendered in `layout.blade.php`; `<main>` gets `pb-16 sm:pb-0` and the footer gets `mb-16 sm:mb-0` so content does not sit under it on small screens.
- Curated homepage product carousels are implemented through the `Product Carousels` Filament resource. Active carousels are company scoped, ordered by sort order, hidden when empty/inactive, and rendered on the storefront homepage.
- Avoid broad inline CSS for storefront pages unless it is a small dynamic CSS variable such as company theme color.
- The 2026-07-20 storefront hardening pass added: keyboard-visible focus styles, touch-safe targets, automatic readable foreground text on merchant brand backgrounds, an accessible mobile menu and theme state, `aria-current` navigation, FAQ and product-tab semantics, a two-column 390px catalog, intrinsic product/content image dimensions, mobile safe-area spacing, pending/double-submit states, and checkout error-summary focus. Key UI files are `resources/views/storefront/layout.blade.php`, `home.blade.php`, `products/index.blade.php`, `products/show.blade.php`, `partials/product-card.blade.php`, `cart/show.blade.php`, `checkout/show.blade.php`, and `resources/css/app.css`.
- The 2026-08-01 mobile-responsive storefront pass standardizes primary controls at a minimum 44px touch target, makes category chips horizontally scrollable on narrow screens, keeps sort controls full-width and labeled on mobile, aligns product-card heights, compacts cart lines into an 80px thumbnail layout, stacks checkout delivery areas below 640px, and reduces mobile checkout padding. The homepage carousel now exposes a 44px Pause/Play control, avoids nested slide/CTA links, follows the resolved product CTA URL, and runs the decorative "How to order" sequence once instead of looping indefinitely. Verify at 375px, 768px, 1024px, and 1440px using the preview routes listed below, then run `npm run build` and the storefront feature tests.
- The 2026-08-02 dense-commerce storefront pass introduces a storefront-only Arial/system type stack, a flexible 1480px maximum content canvas, 16/20/24px responsive page gutters, a 60px primary header plus 40px desktop navigation row, 26-32px page-title scale, 14-15px body copy, compact 24-32px section spacing, 8px structural card radii, and opaque dark-mode cards. These rules apply across home, catalog, product detail, cart, checkout, tracking, account, reseller, contact, and content pages through `resources/css/app.css` and the shared Blade layout. Product detail uses a maximum 460px gallery with pointer-position hover zoom while preserving the mobile purchase bar and 44px touch targets. Verify representative pages at 375px, 768px, 1024px, and 1440px, then run `npm run build`, `php artisan view:cache`, and storefront feature tests.
- Storefront theme contrast is controlled from **Storefront → Settings → Theme Color Palette → Text on primary**. `Auto contrast` calculates a WCAG-oriented black/white foreground from `theme_color`; `Light text` and `Dark text` are explicit brand overrides. The persisted `storefront_settings.theme_foreground_mode` is resolved by `StorefrontSetting::themeForegroundColor()` and exposed as `--storefront-brand-contrast`, which covers solid theme buttons, badges, selected navigation, CTA sections, hover states, and the 90%-opacity pre-order badge. The same pass reduces profile-dropdown rows to 40px and compacts the account shell, sidebar, statistics, profile, order, and activity cards without changing their functionality.
- The professional storefront design system is managed from **Storefront → Settings → Theme Color Palette**, **Storefront Typography**, and **Modern Appearance**. The palette form uses separate Filament sections for shared Brand & Interaction colors, Light Mode surfaces, and Dark Mode surfaces so each semantic role is immediately visible. Palette presets (`Emerald Commerce`, `Ocean Blue`, `Royal Indigo`, `Premium Black & Gold`, and `Modern Rose`) populate editable primary, secondary, accent, light/dark canvas, card surface, text, muted text, and border colors; primary foreground can remain automatic or be overridden. Every native Filament color picker commits on blur, so the selected value survives moving between fields and is included in the normal **Save changes** form action. Typography presets provide system, Inter, commerce (Rubik/Nunito Sans), Bangla-optimized (Hind Siliguri/Noto Sans Bengali), and editorial pairings, plus independent heading/body fonts, an accessibility-oriented 16px default (14–18px selectable), weights, heading scale, 1.4–1.65 line height, heading/body tracking, and 62/70/78-character long-form measures. Modern Appearance presets configure content width, responsive gutters, corner radius, card depth, hover feedback, and 0/150/220ms motion. `StorefrontSetting` validates every stored option and emits safe CSS-ready values; `resources/views/storefront/layout.blade.php` exposes them as scoped tokens and `resources/css/app.css` applies them across storefront pages, cards, controls, responsive wrappers, rich content, transitions, and hover states. Global `prefers-reduced-motion` handling always suppresses storefront animation regardless of the merchant setting.
- Product categories support an optional square image and any solid or outline Heroicon bundled with Filament. **Inventory → Categories** opens the company-scoped category list with view/edit actions, and the same media fields are available from category create/edit forms and the Product form's inline **Create category** action. Clicking **Category icon** opens a Filament modal containing the complete visual icon library with live search, scrolling, Enter-key filtering, selected-icon feedback, and a category-initial reset action. Icon tiles update only the modal's local pending selection, so selecting one does not trigger a Livewire re-render or reset the current search results; the sticky-footer **Add Icon** action explicitly applies that pending icon to the form, while **Cancel** leaves the existing field value unchanged. Each tile exposes its validated key through `data-zz-category-icon-value`, and its static Alpine handler reads `$el.dataset.zzCategoryIconValue`; do not embed `@js(...)` inside a quoted Blade-component attribute because Blade leaves that directive literal and produces invalid browser JavaScript. Search uses one delegated Filament panel script (`resources/views/filament/partials/category-icon-search.blade.php`) that directly toggles matching tile visibility on input/search/Enter events, resets only when the picker is opened, and shows a native empty state when nothing matches. Category images are compressed to WebP and take priority over icons; the storefront falls back from image → selected icon → category initial in both Built-in Theme and Marketplace Pro. `App\Support\StorefrontCategoryIcons` derives and validates the catalog directly from Filament's `Heroicon` enum, maps the earlier curated icon keys for backward compatibility, and `resources/views/storefront/partials/category-icon.blade.php` renders the selected library icon. `database/migrations/2026_08_03_020000_expand_category_icon_length.php` expands the icon key column for the longest Filament names. Verify with `php artisan test tests/Feature/CategoryMediaTest.php tests/Feature/AdminNavigationClustersTest.php`, `php artisan view:cache`, and `npm.cmd run build`.
- Storefront theme selection is managed from **Site → Site Theme**. The existing storefront is registered as **Built-in Theme** and remains the database/default fallback. **Marketplace Pro** is based on `ERP Frontend Design System/ইকমার্স স্টোরফ্রন্ট ডিজাইন/Storefront Home Concepts.dc.html` and provides three responsive homepage templates: **Hero-driven**, **Campaign-driven**, and **Compact & dense**. **Noor Solar Energy** is based on `ERP Frontend Design System/noor-solar-tailwind-livewire-threejs-v6.html` and `ERP Frontend Design System/noor-solar-energy-storefront-specification.md`; it provides the **Solar engineered** template with application-led discovery, ERP-backed product/availability signals, an accessible three-step system brief, project CTAs, engineering/trust content, and a viewport-lazy interactive solar-module viewer. Selecting Noor Solar automatically applies its approved deep-green/gold palette and Sora/Inter typography presets, which then continue through the shared catalog, product, cart, checkout, tracking, contact, and account layouts. `App\Support\StorefrontThemeRegistry` remains the source of truth for labels, template options, safe normalization, and homepage view resolution; `HomeController` and `PreviewController` render the selected registered view. Noor's Blade implementation is `resources/views/storefront/themes/noor-solar/home.blade.php`, its scoped/responsive styles live in `resources/css/app.css`, and `resources/js/storefront/noor-solar.js` is dynamically imported only for the selected theme; Three.js itself loads only when the module lab approaches the viewport and falls back to a static module when WebGL is unavailable. The persisted design decisions are recorded in `design-system/noor-solar-energy/MASTER.md`. Verify with `php artisan test tests/Feature/StorefrontThemeTest.php`, `vendor/bin/pint --test app/Support/StorefrontThemeRegistry.php app/Models/StorefrontSetting.php app/Filament/Resources/StorefrontSettings/StorefrontSettingResource.php tests/Feature/StorefrontThemeTest.php`, `php artisan view:cache`, and `npm.cmd run build` on Windows.
- In dark mode, each homepage "How to order" step uses an opaque `gray-900` card with a `gray-800` border so the animated progress track remains visually behind the cards instead of bleeding through their surfaces. Light-mode cards remain white.
- The responsive storefront header keeps the logo/search/actions in the primary row and renders desktop navigation in a separate row from 1024px upward so menu items cannot overlap the logo. Below 1024px the hamburger opens the existing mobile menu; below 640px the duplicate header cart is hidden because Cart remains available in the fixed bottom navigation. An authenticated profile dropdown exposes Account Overview, Profile Settings, My Orders, Account Activity, tracking, reseller status, logout, and the light/dark switch with icons and current-page highlighting.
- Variable-product cards never submit an incomplete quick-add request: they open the product option selector. On the detail page, desktop and mobile add buttons share the selected-variant quantity state. Checkout renders one shared manual-payment sender/transaction field pair, defaults to the first enabled payment method, and blocks submission only when no valid payment path exists or required preorder advance payment is unavailable.
- Checkout no longer asks the customer to select a delivery area. `StorefrontDeliveryAreaResolver` detects inside/outside Dhaka from the submitted delivery address, and `CheckoutController` performs the authoritative server-side calculation before creating an order or delivery-advance payment. Unknown addresses default to outside Dhaka. The browser mirrors the result only for the live order-summary preview. Admins can override the built-in English/Bangla locality list from **Storefront → Settings → Checkout & Delivery → Inside-Dhaka address keywords**. Key files: `app/Services/StorefrontDeliveryAreaResolver.php`, `app/Http/Controllers/Storefront/CheckoutController.php`, and `resources/views/storefront/checkout/show.blade.php`.
- Registered, active customer accounts support password-free login through a six-digit OTP sent to the submitted account email or phone. Email delivery uses Laravel's configured mailer; phone delivery uses the company-specific SMS URL template in **Storefront → Settings → Customer Notifications & Reminders**. Codes are hashed, single-use, expire after 3 minutes (`CustomerAccountService::LOGIN_CODE_MINUTES`, owner decision 2026-10-24), allow five failed attempts, have a one-minute resend cooldown, and use generic responses for unknown accounts. OTP does not turn checkout-created CRM rows without a password into accounts. Key files: `app/Http/Controllers/Storefront/AccountAuthController.php`, `app/Services/CustomerAccountService.php`, `app/Mail/StorefrontLoginOtp.php`, and `resources/views/storefront/account/otp-*.blade.php`. Verify with `php artisan test tests/Feature/StorefrontCustomerAuthTest.php tests/Feature/StorefrontManualPaymentTest.php tests/Feature/StorefrontCustomerAdvanceAndComplaintTest.php`.
- Pre-order: products with `is_preorder = true` can be ordered beyond current stock ("Pre-order now" button/badge replaces "Out of stock"). The per-product `preorder_advance_percent` (default 100) of any pre-order quantity beyond stock feeds the unified checkout-advance decision; checkout is blocked when an advance is required but the company's active online payment gateway is not configured (`App\Services\PaymentGatewayResolver::isConfigured()` checks the *selected* gateway's own credentials, not "any gateway ever configured"). No Customer or Order is created before exact server-side gateway verification (ZiniPay `/v1/payment/verify`, PayStation `/retrive-transaction`; each gateway's webhook route is CSRF-exempt and amount-matched). Gateway credentials: storefront settings **Online Payments** section (`online_payment_enabled` + `online_payment_gateway` + encrypted `payment_credentials`).
- **Offers module** (Filament **Offers**/**Reviews** resources, Storefront cluster; public `/offers` funnel): `App\Models\Offer` is `single` or `combo`, with `offer_items` rows (product + optional variant + quantity) shared by both types. `App\Services\OfferPricingService` computes `componentsSubtotal()` (sum of each component's `Product::$selling_price`/`ProductVariant::effectiveSalePrice()` × quantity), `finalPrice()` (`auto_sum` or a `manual_price` base, then an optional percent/flat discount, floored at 0), and `explodeToOrderLines()` — a combo order becomes N plain `OrderItem` rows (one per component, quantity = component qty × ordered qty, price allocated proportionally to each component's normal-price share of the subtotal) so the existing stock/accounting pipeline (`OrderWorkflowService`, `StockMovementService`) needs zero changes; it has no idea "combo" exists. Each offer has its own landing page built from a `blocks` JSON array (`hero`, `product_gallery`, `usp_list`, `how_to_buy`, `faq`, `testimonials`, `rich_text`), editable as a Filament `Repeater` and optionally AI-drafted (`App\Services\OfferLandingPageAiGenerator`, reusing the same per-company `AiSettingsService`/`AiLlmClient` credential already used by the CRM WhatsApp assistant — the AI only ever writes marketing copy, never a price/stock/delivery number; malformed AI output throws without touching existing blocks). The public funnel (`/offers`, tab-filterable Single/Combo; `/offers/{slug}`) renders those blocks and a **separate, standalone** one-product-line checkout (`App\Http\Controllers\Storefront\OfferCheckoutController` — not the cart/`CheckoutController` flow) that validates name/phone/email/address/quantity/payment method, calls `assertInStock()`, explodes the combo, and auto-registers a storefront login for a new phone via the existing `CustomerAccountService::register()`; the generated password is flashed through session and shown exactly once on a **signed** thank-you URL (`storefront.offers.thank-you`), never placed in a URL or sent by SMS/WhatsApp. Orders from this funnel carry `Order::SOURCE_OFFER` and are included everywhere `SOURCE_STOREFRONT` orders are shown to the customer (My Orders, tracking, checkout order-limit counting) — but deliberately excluded from the three Meta CAPI/Pixel dispatch checks, since this checkout doesn't collect Meta browser-tracking context. A new customer-review system lets a logged-in customer rate+comment on any product from their own **completed** orders (`/account/orders/{orderNumber}/review`, one review per customer+product+order via a unique index); every review starts `pending` and only becomes publicly visible — including in an offer's `testimonials` block, which defaults to the offer's own component products' top-rated `approved` reviews when no specific ones are picked — after an admin approves it from the Filament **Reviews** list (row/bulk Approve, Reject, Delete). Verify with `php artisan test tests/Unit/Services/OfferPricingServiceTest.php tests/Feature/OfferCheckoutTest.php tests/Feature/ProductReviewTest.php tests/Feature/OfferLandingPageAiGeneratorTest.php tests/Feature/MultiCompanyIsolationTest.php`.
- Reseller applications: public `/reseller` page (preview: `/storefront/{company-slug}/reseller`) creates/updates a company-scoped Customer with `reseller_status = pending`, `business_name`, `reseller_note`. Admin approves from the Customer form's Reseller section; the Customers table shows a reseller badge. Approved customers keep their status if they re-apply. Wholesale price gating per reseller is intentionally deferred until a customer login/OTP system exists — tier prices are currently public.
- Resellers admin list/view/edit/Trash use the compact card language: four live KPIs, real-status tabs, phone cards, conditional Approve/Open primary action, identity/facts view and Restore-first Trash. The reseller portal and money/status rules are unchanged; screenshots in `docs/design/resellers-pilot/`.
- Reseller profits use the compact read-only ledger with phone cards; purchase/order-driven commission creation, statuses, filters and module access are unchanged.
- Reseller deposits use compact read-only ledger cards with card-styled Add/Deduct dialogs; balances, adjustment reasons, audit logging, approved-reseller rules and module access are unchanged.
- Reseller withdrawal requests use the compact queue and card-styled Mark paid/Reject dialogs; approve/pay/reject, balance hold/release, Finance vouchers, SMS notification and module access are unchanged.
- Reseller levels use compact list/phone cards and one card-styled create/edit modal; ordering, lower-amount rules, company fallbacks, Trash and permissions are unchanged.
- Reseller product selling prices use the existing desktop quick table and editable phone cards; suggested-price fallback, wholesale rate, bulk actions, filters and permissions are unchanged.
- Reseller variation selling prices use the existing desktop quick table and editable phone cards; wholesale price, suggested-price rule, bulk actions, filters and permissions are unchanged.
- Reseller Sales Report now uses compact KPI cards and phone reseller cards; the sales, paid-out, period, filter, company-scope and module-gate rules are unchanged.
- Reseller Settings now uses compact section cards, desktop header Save and a phone Save bar; every setting, validation, Super Admin lock, settings permission and portal-domain rule is unchanged.
- **Whose order it is** (`App\Services\OrderBuyerService`, 2026-12-24): every order form (store checkout, website API, order API, WooCommerce, offers, a reseller's order) finds the buyer by phone through this one service. A record somebody signs in with (reseller or registered customer) is never changed by a form; the typed name and address are kept on the order (`orders.delivery_address`), so always read `Order::deliveryAddress()` / `deliveryName()`, never `$order->customer->address`. Verify: `php artisan test --filter=OrderFormAccountSafetyTest`.
- **Duplicate orders** (`App\Services\DuplicateOrderService`, 2026-12-25): a checkout that repeats an open order of today (same phone, name, address, lines and coupon) gets that order back (`CheckoutOutcome::$repeated`, API `repeated: true`); the reseller portal asks first ("This is a separate order"). Orders that only look alike (same customer or name, same day, one same product) are marked red in Orders, on the order's page and in the portal, with "Not a duplicate" (`orders.duplicate_checked_at`). A new order path that a buyer uses should call `repeatOf()` inside `onePerPhone()`. Verify: `php artisan test --filter=DuplicateOrderTest`.
- **One transaction ID on more than one payment** (`App\Services\PaymentTransactionCheckService`, 2026-12-25) is a warning in Storefront Payments, both verify windows, the order's page and the reseller's payment box; never a refusal. Verify: `php artisan test --filter=PaymentTransactionCheckTest`.
- **Reseller money in the company's reports:** a reseller's profit (and a leader's share) is a cost of the order that earned it; the expense booked when a withdrawal is paid is left out of the profit (`App\Support\ResellerPayoutExpenses`) and shown as "Paid to resellers" in the Expenses report. What an order still holds of a reseller's balance is `ResellerOwnCourierService::openBalance()`. Verify: `php artisan test --filter=ResellerAuditFixesTest`.
- **Reseller team leader program** (`21_RESELLER_TEAM_REFERRAL_PLAN.md`; off for every company until Reseller Settings → Team turns it on): a leader's member pays the company's price plus the team rate and the leader earns the difference on delivered orders; the company gets the same as before. Reseller side: `/portal/join/{code}`, the application form's referral code (link or code = in that leader's team, nothing is asked; one tick agrees to the terms: the reseller terms, plus the team terms for a team applicant, each in a pop-up and editable in Reseller Settings, `App\Support\ResellerTerms`), the "My team" page. Staff side: Team leader applications, Team commissions (read-only), the Team cards and tabs of a reseller, block / unblock / decide on held shares. The ledger `reseller_team_commissions` is written only by `ResellerTeamService`; a member never sees the company's price. Nightly check: `php artisan reseller:team-reconcile`. Verify with `php artisan test --filter=ResellerTeam`. The leader's page is **Referral team** (`Pages/ReferralTeam.php`); **My team** is the reseller's staff logins (`Pages/Team.php`), who never see cost or profit on orders.
- **Headless Next.js storefront** (owner decisions 2026-10-03; contract in `docs/api/storefront-api.md`): the rebuilt zamzamint.com website (repo `sajiduzzaman-im/zamzam-international`, working fork `bhd4232/zamzamint-new-website-theme`, Next.js 14, hosted on Coolify) has no backend of its own — this ERP is it. The Blade storefront is **not** retired: it is the **reseller store**, the Next.js site is the **main storefront**, and each has **its own row** in Site → Storefront Settings (`storefront_settings.site_type` = `blade` | `nextjs`, unique per company and type; owner decision 2026-10-07). The Next.js row holds the switch (`nextjs_site_enabled`, default off), the domain (`nextjs_site_domain`, unique across companies, reseller store domains and other Next.js sites) and its verified flag; the Blade domain stays on `companies.domain`; the list shows one row per site with a **Site** badge and its own domain. A new Next.js site can start as a copy of the Blade settings. `$company->storefrontSetting` is still the Blade row (Blade storefront, reseller store, Blade carts); the Next.js row is `$company->nextjsSetting` and what the API reads; WooCommerce, CRM messaging and lead reminders read `StorefrontSetting::primaryFor()` (Next.js row, else Blade); hero slides and pages have a **Show on** site (NULL = all); orders/payments from the Next.js site keep `storefront_setting_id` (NULL = Blade) so webhooks and Meta use that site's keys. `routes/api.php` → `v1/storefront/*` (`site`, `categories`, `products`, `products/{slug}`, `slides`, `collections`, `pages`, `pages/{slug}`) is read-only, uses the company API key (`ResolveCompanyFromApiKey`), is gated by `EnsureNextjsSiteEnabled` and rate limited per key (`storefront-api`). `StorefrontCatalogService` mirrors the Blade visibility rules (active + available products, approved reviews only, active variations) and adds wholesale data (`moq`, `tier_prices`); `StorefrontSiteConfigService` exposes the same resolved theme palette/fonts/appearance, menus and Footer Builder the Blade site uses. Flash Sale / Trending / New Arrivals are **Offers of type Collection** (`Offer::TYPE_COLLECTION`, `collection_kind`, `starts_at`/`ends_at`, `offer_items.deal_price`): live while Published and inside the window; never shown as landing pages or sold through the offer checkout. The key must stay in the Next.js *server* environment. Verify with `php artisan test --filter='StorefrontApiTest|OfferCollectionTest|NextjsSiteSettingsTest'`. **Checkout (phase 2, built 2026-10-04):** `POST v1/storefront/checkout/quote`, `POST …/checkout`, `POST …/checkout/payments/{payment}/finalize`, `GET …/orders/{order_number}?token=` (`Api\V1\StorefrontCheckoutController`). Every rule lives in `StorefrontCheckoutService::process()`, which the Blade `Storefront\CheckoutController` also calls — delivery area/fee, VAT, checkout policy, pre-order / new-customer-delivery / courier-risk advance, ZiniPay/PayStation (advance or full online payment), COD, manual send-money. Cart lines come in as `{slug, quantity, variant_id}` and are priced by `StorefrontApiCartResolver` + `StorefrontCatalogService::unitPrice()` (variation price → live deal price → wholesale tier → selling price; owner decision 2026-10-04); a browser price is never read, `expected_total` guards against drift, `client_request_id` makes retries safe, `return_url`/`cancel_url` must be https on `nextjs_site_domain`, the visitor IP is forwarded as `client_ip`, and a hosted-payment order is created only after the gateway verifies (payment `ref` / order `token` are HMACs from `APP_KEY`, see `Support\StorefrontApi\Signing`). Verify with `php artisan test --filter='StorefrontApiCheckoutTest|StorefrontApiTest'` plus the Blade checkout tests (`php artisan test --filter=Storefront`). Not yet built (next phases): customer login/order tracking/reviews, Meta events for the Next.js site, DNS cut-over. **Customer accounts, tracking and reviews (phase 3, built 2026-10-06):** `storefront_customer_tokens` + `X-Customer-Token`, `Api\V1\StorefrontAccountAuthController`/`StorefrontAccountController`/`StorefrontOrderTrackingController`, shared `StorefrontOrderTrackingService`; see `docs/api/storefront-api.md` §6.
- **Code provides the default, ERP overrides (2026-12-04):** the Next.js website ships its design pictures and shows them on deploy; ERP slides, category pictures and Home Page Builder banners saved after the website's `DESIGN_RELEASED_AT` win. The API sends `updated_at` on `GET /slides` and `GET /categories` and `home_sections_updated_at` on `GET /site` (`storefront_settings.home_sections_updated_at`, stamped in `StorefrontSetting::saving()` only when `home_sections` changes). Verify with `php artisan test --filter=NextjsSiteDesignTest`.
- **Product website fields (Noor Solar move, step 3, 2026-11-22):** the product form has *Website listing*, *Specifications*, *Downloads* and *Search engine text* sections (`Filament\Resources\Products\Schemas\ProductWebsiteSections`), all texts with a Bangla version (`HasTranslations`). `products` gained `model_number`, `short_description`, `lead_time`, `availability_mode` (`auto` | `in_stock` | `incoming` | `on_request`), `show_price`, `meta_title`, `meta_description`; `product_specs` (`ProductSpec`) and `product_documents` (`ProductDocument`, public disk) are company-owned child rows. `availability_mode` other than `auto` keeps a product listed with no stock (`Product::scopeListedOnWebsite()`, used by the Next.js API only) and never changes stock or checkout; `show_price` off removes every price of the product from the API, sorts it last by price and makes the cart refuse it (`quote_only`). Changes tell the website to refresh the product (`product.updated`). Contract: `docs/api/storefront-api.md` §3 and §5. **Step 8 (2026-11-26):** `products.moq_text` is the minimum order as text ("31 pcs (1 Pallet)", Bangla in `translations`), edited in *Website listing* and sent as `moq_text` next to the numeric `moq` the cart enforces; every storefront card also carries `key_specs` (the first two specification rows).
- **Website Content tab of the Next.js row (Noor Solar move, step 2, 2026-11-22):** Storefront Settings → Next.js row → **Website Content** (`Filament\Resources\StorefrontSettings\Schemas\NextjsContentSections`, tab key `nextjs_content`) holds the company-wide text, photos and links the old Noor Solar backend kept in one `site_config` value: tagline, address, labelled phone lines (`contact_lines`), the hero's second button, the *How it works* steps, the closing call to action, the About text, nine business photo slots (`StorefrontSetting::BUSINESS_PHOTO_SLOTS`), the Google links and the three warranty/support sentences. Plain columns on `storefront_settings` with their Bangla text in `translations`; the lists are JSON and each item keeps its own `translations`. Served by `GET /site` as `content` and `contact` (`StorefrontWebsiteContent`, `PhoneDisplay`). Old-setting map: `docs/noor-solar-website-settings-map.md`.
- **Website content lists (Noor Solar move, step 5a, 2026-11-22):** **Website → Content** holds the five short lists the Next.js website shows: Testimonials, FAQ, Statistics, Certificates, Partners (`storefront_testimonials`, `storefront_faqs`, `storefront_stats`, `storefront_certifications`, `storefront_partners`; models `Storefront*`, resources `Filament\Resources\Storefront{Testimonials,Faqs,Stats,Certifications,Partners}`, shared `Concerns\ManagesWebsiteContent`). Each item is company-owned, has Active and Sort order, goes to Trash, and refreshes the website on save; texts have a Bangla version (`translations`) except a partner. Served by `GET /api/v1/storefront/testimonials|faqs|stats|certifications|partners` (`Api\V1\StorefrontContentController`, `docs/api/storefront-api.md`). Settings managers add and edit, Super Admins delete. A statistic is a typed number, never counted from the ERP. The CRM's `CompanyFaq` (chat answers by keyword) is a different list. The blog follows as step 5c (next paragraph).
- **Website projects (Noor Solar move, step 5b, 2026-11-23):** **Website → Content → Projects** holds the finished jobs the Next.js website shows as references (`storefront_projects`: `title`, unique-per-company `slug`, `client_name`, `location`, `project_type`, `products_supplied`, `capacity`, `completion_date`, `summary`, `image`, Bangla in `translations` except the date; model `StorefrontProject`, resource `Filament\Resources\StorefrontProjects`). Same rules as the other lists (Active, Sort order, Trash, website refresh; settings managers edit, Super Admins delete). The title fills the slug on a new project. Served by `GET /api/v1/storefront/projects` and `/projects/{slug}` (`StorefrontContentController`, 404 `project_not_found`). Not the ERP's own work projects. How to check: add a project, open `/api/v1/storefront/projects?lang=bn` with the company key.
- **Website blog (Noor Solar move, step 5c, 2026-11-23):** **Website → Content → Blog posts** holds the articles of the Next.js blog (`storefront_blog_posts`: `title`, per-company unique `slug`, `excerpt`, `content` as Markdown, `cover_image`, `cover_alt`, comma-separated `tags`, `author_name`, `meta_title`, `meta_description`, Bangla in `translations`, `is_published`, `published_at`; model `StorefrontBlogPost`, resource `Filament\Resources\StorefrontBlogPosts`). A draft is only visible in the admin; publishing fills the date. Served by `GET /api/v1/storefront/blog` and `/blog/{slug}` (`StorefrontBlogController`) and fed by `POST /api/v1/blog/articles` (`StorefrontBlogArticleController`, the daily article automation) with a **Blog publishing** API key (`CompanyApiKey::SCOPE_BLOG_PUBLISH`), a key that opens that one route only. Not built: a picture attached inside the article text. How to check: make a Blog publishing key, post an article file with `curl`, then read `/api/v1/storefront/blog?lang=bn` with the Website key.
- **Reseller portal** (`13_RESELLER_PORTAL_PLAN.md`): a second Filament panel (`reseller`, guard `customer`, `App\Providers\Filament\ResellerPanelProvider`) at `reseller.<company-domain>/portal` or `companies.reseller_portal_domain`. Host → company is resolved by `ResolveCompanyFromResellerPortalDomain`; `RestrictPortalHosts` (formerly `RestrictResellerPortalHost`; it now also covers the investor portal) keeps the portal and the shop/admin hosts apart (`Company::forResellerPortalHost()` / `resellerPortalHost()` are the single rule). Pages (`app/Filament/Reseller/Pages`): Dashboard (pending/rejected status page for applicants), Orders, Products, Earnings, Withdrawals, Saved payout accounts, My Store, Profile; applications go through the portal's `Apply` page (creates a pending reseller with a password). Portal pages other than Dashboard use `ForApprovedResellers`; every query is scoped to the signed-in reseller. A rejected applicant may sign in (owner decision 2026-12-23) and gets only that status page: the reason from `customers.reseller_rejection_reason` (never `reseller_note`) and Apply again as a page action. The old `/account/reseller` page redirects an approved reseller to the portal (staff preview keeps it), and the account sidebar's "Your Store" links there. Reseller store URLs stay `{domain}/store/{slug}`; inside them the header shows only the reseller's `Customer::resellerStoreName()`. Storefront links resolve through `App\Support\StorefrontUrl`. `AuditLogService` stores staff in `audit_logs.user_id` and any other signed-in model (reseller `Customer`, `InvestorPortalAccount`) in `actor_type` / `actor_id`. DNS/Coolify steps: `docs/deployment.md` → Reseller Portal Domain. Withdrawal requests share `ResellerCommissionService::requestPayout()`. **Create order pricing (owner report 2026-11-11):** a simple product with no wholesale tier can be priced in the portal order form; its normal (suggested) price is the floor, the reseller may type a higher customer price, and the difference is their commission (`ResellerOrderPlacementService`, `CreateOrder`, `EditOrder`). A variation with no price of its own still cannot be sold. Products and variations can also carry an explicit **Reseller wholesale rate** (`products.reseller_wholesale_rate` / `product_variants.reseller_wholesale_rate`), set before Suggested selling price on the product form and the Product/Variation selling price lists; it replaces the tier/sale-price rate and the company's reseller cost per unit is still added. **Reseller store pages (owner request 2026-12-10):** the footer of a reseller's store links only to its own About us / Privacy policy / Contact us pages (`App\Support\ResellerStorePages`, `storefront/pages/reseller.blade.php`; other page addresses are 404 there). They show the reseller's company details (My Store → Company details: `customers.reseller_company_*`) and use built-in wording unless Reseller Settings → Reseller store pages holds the company's own (`storefront_settings.reseller_page_about` / `reseller_page_privacy`, placeholders `:company :store :address :phone :email :license`). `StorefrontSetting::forResellerStore()` keeps the company's phone / WhatsApp / helpline out of a reseller's store. Verify with `php artisan test --filter=ResellerStorePagesTest`. **Store link needs the minimum setup (owner request 2026-12-10):** the portal's Dashboard, My Store and Products buttons that open or share the store link only warn ("Set up your store first") until `ResellerStoreSetup::mandatory()` is filled (store name, about text, phone or WhatsApp, company address); `ResellerStoreSetupWarningTest`. **Alerts and the installable portal (owner request 2026-12-17):** a new reseller application (`reseller_status` becomes `pending`, also a rejected reseller applying again) and an approval send a `BusinessAlert` through `ResellerStaffAlertService` to the company's staff with the permission `notifications.resellers` (ERP bell + phone-app push; default on manager and sales staff). `Customer` is `Notifiable` (company-scoped `notifications()`), the panel shows Filament's database-notification bell (30 s polling) and the five reseller SMS moments also write a bell message through `ResellerNotificationService::sendInApp()` (run first by `SendResellerNotificationJob`). The portal installs from the browser (no Capacitor): `ResellerPwaController` serves `portal/manifest.webmanifest`, `portal/pwa/icon-{180|192|512|maskable}.png` (180 is the iPhone's apple-touch-icon) and `portal/sw.js` (scope `/`, nothing cached, offline page only), `ResellerPwa` builds them (icon from the company logo or a bag in the store colour), the shared partials `reseller/partials/pwa-head` / `pwa-script` are used by the panel and the landing page, and the dashboard card, sign-in offer and landing button carry the install steps in an ⓘ (Android Chrome button; iPhone / iPad Safari has no install popup, so its ⓘ gives Share → Add to Home Screen; a page inside Facebook / Messenger / Instagram is told to open Safari first). Web Push to a closed installed app is not built (needs VAPID keys). Verify with `php artisan test --filter='ResellerAppAlertsTest|ResellerPwaTest'`. Since 2026-12-23 the Products list sorts by name / most profit per piece / newest, a product in the reseller's store has "Copy caption" (name, short description, their price, store link), the Dashboard lists up to six products that sold best across the company in 30 days (names and order only, only sellable ones, cached 30 minutes), and the landing page has a profit calculator and explains Zero condition. Resellers are also told (bell, and SMS where it costs nothing twice) about a turned-down application or withdrawal with its reason, a returned or cancelled order and a changed wholesale rate of a product in their store; the dashboard names their sold-out store products. The landing page can show a video, counted numbers, reviews, levels and the payout time, all set in Reseller Settings and hidden until set. Resellers also download their statement and earnings, print an order's invoice in their store's name, upload many cash-on-delivery orders from a CSV file (`ResellerOrderImportService`: all rows or none), see low-stock marks on Products, read the store's Training and tips links, and set their own Meta / GA4 / TikTok pixels and link preview on My Store (`App\Support\ResellerPixels`).
- **Bangla versions of storefront text** (2026-11-18; owner decisions and status in `docs/i18n-bangla-english-plan.md` Phase 4; contract in `docs/api/storefront-api.md` §2.1): `translations` JSON on products, categories, offers (collections), storefront pages, storefront slides and the storefront settings row, read through `App\Models\Concerns\HasTranslations::translated()` in `StorefrontCatalogService`, `StorefrontSiteConfigService` and `Api\V1\StorefrontController`, in the language of `?lang=` / `X-Locale` (`App\Support\Locale\ContentLocale`). The admin's "Bangla version" field (`App\Filament\Forms\BanglaCompanion`) fills in from the English field when it loses focus, through `App\Services\ContentTranslationService` (Google Cloud Translation, the company's encrypted key in Storefront Settings → Next.js row → "Website text in Bangla"). Existing content: `php artisan storefront:translate-drafts [--company=] [--dry-run]`. Since 2026-12-18 also the menus, the Website Design texts, the Home Page Builder and Footer Builder texts (Bangla kept next to each English text inside the JSON, `BanglaCompanion::nested()`, `StorefrontSiteDesign::withBangla()` / `localized()`), variation names (`product_variants.translations`, `ProductVariant::websiteLabel()`) and search by a Bangla name; not yet: bulk-pricing rows. Verify: `php artisan test --filter='HasTranslationsTest|ContentTranslationServiceTest|StorefrontApiTranslationTest|TranslateStorefrontDraftsCommandTest'`. From 2026-11-19 nothing is translated on its own: the AI icon inside a Bangla field and the page's "Translate all to Bangla" button write it, through the engine chosen in Storefront Settings (Google Cloud Translation, Microsoft Azure Translator, or an AI model; see `App\Services\Translation\*`).
- **Investor portal** (`15_INVESTOR_PORTAL_IMPLEMENTATION_PLAN.md`, Phases 1–2 built 2026-10-07): a third Filament panel (`investor`, guard `investor`, provider `investor_portal_accounts`, `App\Providers\Filament\InvestorPanelProvider`) at `investor.<company-domain>/investor` or `companies.investor_portal_domain`, only while `companies.investor_portal_enabled` (Investments → Investor Portal Settings, permission `investments.portal_manage`). Host → company: `Company::forInvestorPortalHost()` / `investorPortalHost()` in `ResolveCompanyFromInvestorPortalDomain` and `RestrictPortalHosts`. Sign-ins are `InvestorPortalAccount` rows (one per phone per company, linked to an `Investor`, a `ChannelPartner` or both; statuses invited / active / disabled), managed by `InvestorPortalAccountService`: staff invite from the investor's or partner's page (`App\Filament\Actions\InvestorPortalAccessAction`, SMS link, 7 days), the person sets a password on `/investor/invite/{token}`, then signs in with phone + password or phone + SMS code (hashed, 10 min, 5 tries, 1 send/min); reset by SMS code. Every portal query goes through `InvestorPortalService` (pinned to the account's investor / partner; settlement figures only once the settlement is confirmed; shared project papers limited to contract, cost receipts and purchase documents). Pages (`app/Filament/Investor/Pages`): Dashboard, My investments, Statement (+ printable `/investor/statement/print`), Payouts (+ the existing payout report via `/investor/payouts/{id}/report`), Documents (download via `/investor/documents/{id}/download`), My investors and Commissions (partners), Profile. The statement is built from the records each time (no stored sub-ledger yet). Phases 3–4 (2026-10-08): self sign-up through a partner's invite link (`Register` page, `?code=`; `ChannelPartner::invite_code` / `invite_enabled`, turned on from Portal access) → an `InvestorDraft` with source `portal` and the KYC files (`InvestorOnboardingService`; confirm activates the account and moves the files, reject/discard sets `rejected` with a reason); applicants (`pending` / `rejected`) sign in to a status page only. `InvestorBankAccount` (bank with routing number or MFS; portal adds pending, staff approve on the Payment accounts tab, approval = default, approved rows locked, number encrypted). `AgreementTemplate` / `AgreementAcceptance` (Investments → Portal agreements; published = immutable, new version re-asks; acceptance stores time, IP, user agent, SHA-256 of the text). `InvestorRequest` (top-up / withdrawal / reinvest / support; Investments → Investor Requests; `InvestorRequestService::approve()` runs the existing flows). Phase 5 (2026-10-08): **payout batches** (Investments → Payout Batches; `PayoutBatch` / `PayoutBatchItem`, `PayoutBatchService`): pending payouts of confirmed settlements to each payee's approved default payment account; maker (`investments.payout_batch_create`) ≠ checker (`investments.payout_batch_approve`); CSV payment list stored privately with SHA-256, downloads audited; failed items free the payout; Record as paid books one investor-payout voucher for the batch. Single-row Mark as Paid and batches share `PayoutCompletionService`. Not built yet: the NCC BEFTN file (waits for the bank's template), notifications and the period pool engine (Phases 6–7, waiting on owner answers). DNS/Coolify steps: `docs/deployment.md` → Investor Portal Domain.
- **Headless Next.js storefront** (owner decisions 2026-10-03; contract in `docs/api/storefront-api.md`): the rebuilt zamzamint.com website (repo `sajiduzzaman-im/zamzam-international`, working fork `bhd4232/zamzamint-new-website-theme`, Next.js 14, hosted on Coolify) has no backend of its own — this ERP is it. The Blade storefront is **not** retired: it is the **reseller store**, the Next.js site is the **main storefront**, and each has **its own row** in Site → Storefront Settings (`storefront_settings.site_type` = `blade` | `nextjs`, unique per company and type; owner decision 2026-10-07). The Next.js row holds the switch (`nextjs_site_enabled`, default off), the domain (`nextjs_site_domain`, unique across companies, reseller store domains and other Next.js sites) and its verified flag; the Blade domain stays on `companies.domain`; the list shows one row per site with a **Site** badge and its own domain. A new Next.js site can start as a copy of the Blade settings. `$company->storefrontSetting` is still the Blade row (Blade storefront, reseller store, Blade carts); the Next.js row is `$company->nextjsSetting` and what the API reads; WooCommerce, CRM messaging and lead reminders read `StorefrontSetting::primaryFor()` (Next.js row, else Blade); hero slides and pages have a **Show on** site (NULL = all); orders/payments from the Next.js site keep `storefront_setting_id` (NULL = Blade) so webhooks and Meta use that site's keys. `routes/api.php` → `v1/storefront/*` (`site`, `categories`, `products`, `products/{slug}`, `slides`, `collections`, `pages`, `pages/{slug}`) is read-only, uses the company API key (`ResolveCompanyFromApiKey`), is gated by `EnsureNextjsSiteEnabled` and rate limited per key (`storefront-api`). `StorefrontCatalogService` mirrors the Blade visibility rules (active + available products, approved reviews only, active variations) and adds wholesale data (`moq`, `tier_prices`); `StorefrontSiteConfigService` exposes the same resolved theme palette/fonts/appearance, menus and Footer Builder the Blade site uses. Flash Sale / Trending / New Arrivals are **Offers of type Collection** (`Offer::TYPE_COLLECTION`, `collection_kind`, `starts_at`/`ends_at`, `offer_items.deal_price`): live while Published and inside the window; never shown as landing pages or sold through the offer checkout. The key must stay in the Next.js *server* environment. Verify with `php artisan test --filter='StorefrontApiTest|OfferCollectionTest|NextjsSiteSettingsTest'`. **Checkout (phase 2, built 2026-10-04):** `POST v1/storefront/checkout/quote`, `POST …/checkout`, `POST …/checkout/payments/{payment}/finalize`, `GET …/orders/{order_number}?token=` (`Api\V1\StorefrontCheckoutController`). Every rule lives in `StorefrontCheckoutService::process()`, which the Blade `Storefront\CheckoutController` also calls — delivery area/fee, VAT, checkout policy, pre-order / new-customer-delivery / courier-risk advance, ZiniPay/PayStation (advance or full online payment), COD, manual send-money. Cart lines come in as `{slug, quantity, variant_id}` and are priced by `StorefrontApiCartResolver` + `StorefrontCatalogService::unitPrice()` (variation price → live deal price → wholesale tier → selling price; owner decision 2026-10-04); a browser price is never read, `expected_total` guards against drift, `client_request_id` makes retries safe, `return_url`/`cancel_url` must be https on `nextjs_site_domain`, the visitor IP is forwarded as `client_ip`, and a hosted-payment order is created only after the gateway verifies (payment `ref` / order `token` are HMACs from `APP_KEY`, see `Support\StorefrontApi\Signing`). Verify with `php artisan test --filter='StorefrontApiCheckoutTest|StorefrontApiTest'` plus the Blade checkout tests (`php artisan test --filter=Storefront`). Not yet built (next phases): customer login/order tracking/reviews, Meta events for the Next.js site, DNS cut-over. **Customer accounts, tracking and reviews (phase 3, built 2026-10-06):** `storefront_customer_tokens` + `X-Customer-Token`, `Api\V1\StorefrontAccountAuthController`/`StorefrontAccountController`/`StorefrontOrderTrackingController`, shared `StorefrontOrderTrackingService`; see `docs/api/storefront-api.md` §6. **Home page / header / footer design (owner request 2026-10-08):** the Next.js row's **Website Design** tab (`Filament\Resources\StorefrontSettings\Schemas\NextjsDesignSections`) edits `home_sections` (Home Page Builder) and `site_design` (top bar, header, product cards, footer colour, floating help); `App\Support\StorefrontSiteDesign` cleans them and `StorefrontSiteConfigService` serves them as `home_sections` / `design` in `GET /site`, together with the extra Footer Builder blocks (custom links, custom text, payment badges, image). Verify with `php artisan test --filter=NextjsSiteDesignTest`.
- **Quotation requests from the Next.js site (2026-11-19):** `POST v1/storefront/quote-requests` (`Api\V1\StorefrontQuoteRequestController`, limiter `storefront-lead`: 10 a minute per visitor `client_ip`) turns the site's quote form into a CRM **Lead** (source `website`, status `new`, on Needs attention) plus `LeadItem` rows for the products the buyer listed (`lead_items`: product link when it is the company's own product, name copied, model, quantity in the buyer's words, unit note). `leads` gained `reference` (`Q-<year>-<serial>`, unique per company, made by `Lead::nextReference()` through `GeneratesSequentialNumber`; Trash counts), `company_name`, `location`, `quantity_note`, `source_page` and the three `utm_*` columns, all nullable. `external_reference` makes a retry return the request already received. Staff see it on the lead's page under **Website request** (`LeadInfolist`). Contract: `docs/api/storefront-api.md` §6.0. First step of moving the Noor Solar website's own backend into the ERP. **Files, the customer's own list and guest reviews (2026-11-21):** `POST …/quote-requests` also takes one multipart `attachment` (`QuoteDocument`: pdf/xlsx/xls/csv/jpg/jpeg/png/webp, 10 MB, first bytes must match; stored with `CompanyStorageService::putPrivate()` as `lead_attachments`, random name, never a public URL; staff download through `lead-attachments.download`, `crm.view`, same company, always an attachment) and an optional `X-Customer-Token` that sets `leads.submitted_by_customer_id`; `GET …/account/quote-requests` lists only that customer's own requests (no staff notes, assignee or value). `POST …/reviews` (`StorefrontReviewController`) stores a pending `ProductReview` with no order or customer (`title`, `author_role`, `company_name` are new nullable columns), only while `storefront_settings.guest_reviews_enabled` is on (default off; toggle on the Next.js row), limited to 5 in 10 minutes per visitor (`storefront-review`). Verify with `php artisan test --filter='StorefrontApiQuoteRequestTest|StorefrontApiGuestReviewTest|LeadWebsiteRequestViewTest|WebsiteApiLeadTest'`.
- **The customer's side of a quotation request (2026-11-23, Noor Solar move step 4c):** `GET …/account/quote-requests` now returns, per request, the quotation staff shared (`quotation`: lines, discount, total, `valid_until`, `can_accept`, signed `view_url`; a draft is never shown) and, once staff converted it to an order, `tracking` (stage, delivery status, courier tracking id; no money). `POST …/account/quote-requests/{reference}/accept` (`StorefrontQuoteRequestController@accept`, customer token) accepts the newest `sent` quotation that is still valid (valid through its `valid_until` day), writes a user-less `LeadActivity` line and sends a bell alert to staff with `crm.manage`; the lead is **not** made *won* (converting the accepted quotation to an order does that). Already in the ERP and reused, not rebuilt: lead assignment, the activity timeline, the `source_page` / `utm_*` columns and the first-response clock on Needs attention (`AttentionItem.due_at` / `first_response_at`). Contract: `docs/api/storefront-api.md` §6.0.
- **The staff side of a quotation request (2026-11-23, Noor Solar move step 4d):** `StorefrontQuoteRequestController@store` queues `SendQuoteRequestEmailJob` only when there is something to send. `QuoteRequestEmailService` mails (1) the buyer, with the wording written under CRM → Emails → Email Templates → **Quotation emails** (`quote.received`; no wording = no mail; no e-mail address or opted out = skipped with the reason in the Email Log) and (2) the staff addresses in `storefront_settings.quote_alert_emails` (up to five, a field on the Next.js site row in Storefront Settings; empty = none; sent as `ImsMessage` with a link to the lead). Email Log kinds `quote_request` and `quote_alert`; both go through the company's own e-mail account, duplicates are blocked with a cache key, and a mail problem never loses the request. The Leads list has **Export website requests (CSV)** (`WebsiteRequestCsvService`, route `leads.export.website-requests`, `viewAny` on `Lead`), and the lead page shows the first-response clock of Needs attention (`Lead::attentionItem()`: *First response*, *Answer due by*). Contract and decisions: `docs/api/storefront-api.md` §6.0 and `docs/noor-solar-website-settings-map.md` §4a.
- **Unfinished website forms (2026-12-11, website-admin move step 1b):** `POST v1/storefront/form-captures` (`Api\V1\StorefrontFormCaptureController`, limiter `storefront-capture`: 30 in 10 minutes per visitor, always `204`) keeps what a visitor typed into a website form before sending it (`form_leads`, model `FormLead`, rules in `Services\Crm\FormLeadService`, the Noor website's own `form-leads.ts`). `POST …/quote-requests` and `POST …/account/register` take an optional `capture_key` and convert the matching rows (same tab, or same phone / e-mail within 7 days). `crm:process-form-leads` (every 5 minutes, per company) marks rows untouched 15 minutes as "Not sent" and alerts `crm.manage` staff (bell, ERP app, IMS app; not for a phone / e-mail that is already a customer or lead), and removes never-converted rows after 90 days. Staff work them under **CRM → Unfinished forms** (`FormLeadResource`: tabs Open / Contacted / Converted / Dismissed / All, Call, WhatsApp, Set status + note, Convert to lead = a website lead with page and campaign, Trash with `crm.delete`). Verify with `php artisan test --filter=FormLeadsTest`.
- **Unfinished forms screen (redesign page 6, 2026-12-28):** the list shows Visitor, Form, Status (note underneath) and Last activity; the Lead column only on Converted / All and in Trash; below 768px each row is a card (`filament/form-leads/list-card`, the same CSS as the lead cards).
- **Stock desk (2026-12-11, website-admin move step 1b part 2):** Inventory → **Stock desk** (`Filament\Pages\StockDesk`, rules in `Services\Inventory\StockDeskService`) records Sale / Goods in / Return / Count correction as rows of the stock ledger (`stock_movements.unit_price`, `customer_name`, `customer_phone`, `lead_id`, `created_by`), shows the summary cards and the ledger by Dhaka dates. Sale / return need `inventory.sell` (or `inventory.create`), goods in / count correction `inventory.create`, profit / stock value `inventory.update`. `LowStockAlertService::notifyIfCrossed()` alerts `inventory.view` staff when stock falls to a `reorder_level` above 0. Verify with `php artisan test --filter=StockDeskTest`.
- **Staff sheets (2026-12-11, step 1b part 2):** CRM → **Staff sheets** (`StaffSheetResource`, `StaffSheet`, `StaffSheetService`): the Noor website's sheets (Jspreadsheet JSON ≤ 2 MB, team / private, blank or price-list template), edited as a table of rows headed by the column names (the list and its Trash are phone cards); a stale save is refused (`StaffSheetConflictException`, 409 for an API). Permission `sheets.use`; delete by the owner or (team sheet) `users.manage`. Verify with `php artisan test --filter=StaffSheetsTest`.
- **Website staff roles (2026-12-11, step 1b part 2):** roles **Website sales** (`crm.view`, `crm.manage`, `inventory.view`, `inventory.sell`, `sales.view`, `sheets.use`, `dashboard.view`) and **Blog writer** (`website.blog`: only Site → Website content → Blog posts, no delete), seeded by migration `2026_12_11_140000`. Verify with `php artisan test --filter=WebsiteStaffRolesTest`.
- **Quotations and quick sales from ZamZam One (2026-12-27):** the Staff home has a black "+" at the far right (`ui/home/StaffHomeScreen.kt`) that opens New quotation / New sale / Quotations (`ui/staff/QuickSaleScreens.kt`). Server: `Api\MobileApp\OfficeQuotationsController` (`GET office/quotations`, `GET office/quotations/create-options`, `POST office/quotations/{company}`, `GET office/quotations/{company}/{quotation}`, `…/pdf`, `POST …/convert`); a sale goes through the existing `POST office/orders/{company}`. The quotation PDF (`QuotationPdfService` + `quotations/pdf.blade.php`, mPDF) carries the company's letterhead: logo, address, phone, hotline, e-mail and website from Company settings, colour from the storefront theme. Lithium products (lithium / Li-ion / LiFePO4 / LFP in product or category name, `App\Support\UnitSerials::needsScan`) get one code per unit, scanned with the camera (`platform/QrScanner*`: Google Play services code scanner on Android, `BarcodeDetector` or bundled jsQR on the web); codes are kept in `quotation_items.serial_numbers` / `order_items.serial_numbers` and a code on a live order cannot be sold again. Verify: `php artisan test --filter=MobileAppQuotationsApiTest`; in the app (sample mode works) press "+" on Staff home → New quotation → add the LiFePO4 battery, scan or type codes, make the PDF, then share / open / convert.
- **E-mail inbox mapping (2026-12-11, step 1b part 2):** incoming mail is tied to a lead by its `Q-` reference in the subject, else the sender's newest lead, else to the sender's unfinished form (`email_threads.form_lead_id`); staff link / unlink a lead in the customer panel; **Attach quotation PDF** in the compose window (`Services\Crm\QuotationPdfService`). Verify with `php artisan test --filter=EmailLeadMappingTest`.
- **Lead outreach (2026-12-11, website-admin move step 1b):** the lead page and the Leads row menu have **Log contact** (call / WhatsApp / e-mail / visit, outcome *Reached* or *No answer*, note, optional follow-up date), **Set follow-up** and **Clear follow-up** (`Filament\Resources\Leads\Actions\LeadOutreachActions`, rules in `Services\Crm\LeadOutreachService`). Reached turns a new lead into contacted (and answers its Needs attention item), stamps `leads.last_contacted_at` / `last_contacted_by` and resets `contact_attempts`; No answer adds one attempt. Each step is a `LeadActivity` (`type` = channel or `follow_up`, new `outcome` column). The follow-up date is the existing `next_follow_up_at` with its reminder; an unassigned lead is given to the person who sets a date. New list filters: **Not contacted yet**, **Follow-up due**. Verify with `php artisan test --filter=LeadOutreachTest`.
- **Blog engagement (2026-12-11, website-admin move step 1b):** `Api\V1\StorefrontBlogEngagementController` serves `GET v1/storefront/blog/{slug}/engagement` and `/comments`, `POST …/blog/{slug}/comments` (reply with `parent_id`), `/like` and `/view`, `POST …/blog/comments/{id}/like` and `POST …/blog/subscribe` (contract: `docs/api/storefront-api.md`). Comments (`storefront_blog_comments`, `StorefrontBlogComment`) go live at once with status `approved`, as on the Noor website; staff moderate them under **Site → Website content → Blog comments**. Likes and views are counters on the post and the comment, changed in the database directly so the post's update time and the website cache stay. Newsletter addresses (`storefront_blog_subscribers`, one per company and e-mail) are listed and downloaded as CSV under **Blog subscribers**; nothing is mailed to them yet. Access follows `canManageSettings()`; delete is Super Admin only and goes to Trash. Verify with `php artisan test --filter='StorefrontApiBlogEngagementTest|WebsiteBlogEngagementAdminTest'`.
- **StorX reseller panel API (2026-12-24):** `/api/v1/reseller/*` (`Api\V1\Reseller\*`, contract in `docs/api/reseller-api.md`) lets the separate panel at storx.cc take reseller applications, reset forgotten passwords, sign resellers in, place, change, print and list orders, check a phone at the couriers, set prices, request withdrawals, see reports and notifications, and keep expenses, staff logins and coupons with the reseller portal's own services. On only with an API key of the type "Reseller panel (StorX)". Verify: `php artisan test --filter=ResellerApiTest`.
- **StorX stores (2026-12-24):** `/api/v1/stores/{label}/*` (`Api\V1\Store\*`, contract in `docs/api/store-api.md`) serves a reseller's public store at `label.storx.cc`: their picked products at their prices, quote, checkout (with the reseller's coupons) and the customer's order page. The reseller chooses the store name and `customers.storx_label` once in the panel (`/api/v1/reseller/store*`); only staff correct them. A store answer never carries the cost, wholesale prices or the company's name.
- **Moving existing resellers to StorX (2026-12-30):** `php artisan storx:shift-resellers --company=<id or domain>` (dry run; `--apply`, `--csv=<file>`, `--rollback`) gives each approved reseller the StorX address made from their old subdomain or store link when valid and free (`App\Support\StorxShift`, `customers.storx_shifted_at`) and lists the rest for the owner. Reseller Settings → **Send old store links to StorX** (`companies.storx_old_store_redirect`, off) makes the old store's reading pages redirect (308) to `<label>.storx.cc`. Verify: `php artisan test --filter=StorxShiftResellersTest`.
- **Tasneem Knit website pieces (2026-12-11, website-admin move step 2a):** what the Tasneem Knit Industry website's own admin had and the ERP lacked; the field-by-field mapping is `docs/website-admin-move/tasneem-mapping.md`. Site → Website content gains **Verified reviews** (`StorefrontCaseStudy`: customer story with up to 12 photos and a YouTube / Drive / file video; pending → approved / rejected), **Management team** (`StorefrontTeamMember`), **Guest-post requests** (`StorefrontPortalRequest`, sent by the website's portal form; staff set the status and notes) and **Redirects** (`StorefrontRedirect`, old address → new one, permanent or temporary). Projects can be a video with a cover picture and a category; testimonials have a rating and come from staff or a website visitor (a visitor's one waits switched off). Categories can sit under a top-level category and carry a key fact and tags for the cards; products have the pinned label *Out of stock*. Machine details (gauge, feeders …) are specification rows with fixed English labels (`MachineSpecLabels`), filtered by `spec[<label>]`. The Next.js row in Storefront Settings gains *Company details* (legal name, offices, BIN / ETIN / trade licence, e-mails, map) and *Guest-post portal* (open, domain rating, contacts, niches). A quote request keeps the form's extra answers (`leads.request_details`, shown as *Other answers*) and can be tracked with reference + phone. API: `GET team`, `redirects`, `case-studies`, `case-studies/{slug}`, `portal`, `POST portal/requests`, `POST testimonials`, `POST quote-requests/track` (`docs/api/storefront-api.md`). Same access rules as the other website lists (settings managers edit, Super Admins delete, Trash). Not built: affiliates and e-mail-only customer accounts with approval (owner questions). Verify with `php artisan test --filter='StorefrontApiTasneemContentTest|StorefrontApiPortalTest|TasneemWebsiteAdminScreensTest'`.
- **The Noor Solar import (2026-11-24, step 6a):** `php artisan noorsolar:import <export folder> --company=… [--apply] [--confirm=…] [--only=…]` (`Console\Commands\ImportNoorSolar`, `Services\NoorImport\*`) reads the folder the website's `scripts/export-for-erp.ts` wrote. A dry run (no `--apply`) is the real import inside a rolled-back transaction with no file written and no webhook; the rows of the short lists (testimonials, FAQ, figures, certificates, partners) are imported only when listed with `"confirm": true` in the review file; projects and blog posts come in as described in `docs/noor-solar-import.md`; `import_records` makes a re-run skip what is in. **Step 6b (2026-11-24):** the same command also brings in the categories, the products (with pictures, specification rows and documents; a product flagged demo waits for the owner's yes; one found by address or by its old ERP link is left alone; `show_price` is set on every product and a priceless one never shows a price) and the product reviews. **Step 6c, first part (2026-11-25):** the command also brings in the customer accounts (only when the export has them: they sign in with their old password; phone required; a phone or e-mail already used here is never taken over) and the quotation requests (leads under their old `Q-` number, CLOSED = lost, SPAM = Trash, with items, history, private files and the first-response time; a request still new waits on Needs attention with its real age). **Second half of 6c:** the website's `site_config` and a few other settings keys go into the company's Next.js row in Storefront Settings (only empty fields are filled, a field filled once is not filled again, the phone lines that were in the website's code are entered by hand).
- **The Tasneem Knit import (2026-12-11, website-admin move step 2b):** `php artisan tasneem:import <export folder> --company=… [--apply] [--confirm=…] [--only=…] [--with-accounts]` (`Console\Commands\ImportTasneem`, `Services\TasneemImport\*`, reusing the Noor import's context, report and base importer) reads the folder the Tasneem website's `scripts/export-for-erp.ts` wrote (tables plus the content its pages kept in the code) and follows `docs/website-admin-move/tasneem-mapping.md`: categories, machines → products with specification rows, blog, gallery → projects, reviews, verified reviews → case studies, team, FAQ, redirects, guest-post portal, company facts (only empty fields), quote requests → leads (`external_reference` = the TK-QUOTE id) and, with `--with-accounts`, approved accounts. Sample content and closed requests wait in `tasneem-import-review.json`. Runbook and rules: `docs/tasneem-import.md`; check: `php artisan test --filter=TasneemImportTest`.
- **Reseller portal** (`13_RESELLER_PORTAL_PLAN.md`): a second Filament panel (`reseller`, guard `customer`, `App\Providers\Filament\ResellerPanelProvider`) at `reseller.<company-domain>/portal` or `companies.reseller_portal_domain`. Host → company is resolved by `ResolveCompanyFromResellerPortalDomain`; `RestrictResellerPortalHost` keeps the portal and the shop/admin hosts apart (`Company::forResellerPortalHost()` / `resellerPortalHost()` are the single rule). Pages (`app/Filament/Reseller/Pages`): Dashboard (pending/rejected status page for applicants), Orders, Products, Earnings, Withdrawals, Saved payout accounts, My Store, Profile; applications go through the portal's `Apply` page (creates a pending reseller with a password). Portal pages other than Dashboard use `ForApprovedResellers`; every query is scoped to the signed-in reseller. A rejected applicant may sign in (owner decision 2026-12-23) and gets only that status page: the reason from `customers.reseller_rejection_reason` (never `reseller_note`) and Apply again as a page action. The old `/account/reseller` page redirects an approved reseller to the portal (staff preview keeps it), and the account sidebar's "Your Store" links there. Reseller store URLs stay `{domain}/store/{slug}`; inside them the header shows only the reseller's `Customer::resellerStoreName()`. Storefront links resolve through `App\Support\StorefrontUrl`. `AuditLogService` attributes only staff `User`s (the portal's default guard is `customer`). DNS/Coolify steps: `docs/deployment.md` → Reseller Portal Domain. Withdrawal requests share `ResellerCommissionService::requestPayout()`. **Create order pricing (owner report 2026-11-11):** a simple product with no wholesale tier can be priced in the portal order form; its normal (suggested) price is the floor, the reseller may type a higher customer price, and the difference is their commission (`ResellerOrderPlacementService`, `CreateOrder`, `EditOrder`). A variation with no price of its own still cannot be sold. Products and variations can also carry an explicit **Reseller wholesale rate** (`products.reseller_wholesale_rate` / `product_variants.reseller_wholesale_rate`), set before Suggested selling price on the product form and the Product/Variation selling price lists; it replaces the tier/sale-price rate and the company's reseller cost per unit is still added.
- Incomplete checkout recovery extends the existing company-scoped `storefront_cart_records` lifecycle instead of creating draft ERP orders. When **Site → Site Theme → Customer Notifications & Reminders → Capture incomplete checkout details** is enabled, checkout entry records the cart subtotal/start time and a throttled same-origin endpoint debounces valid name/phone/email/address input; email and address use encrypted model casts. Raw card/payment credentials are never captured. The read-only default Filament resource at **Site → Incomplete Checkouts** provides status/contact/cart/recovered-order details, filters, and 30-day started/open/recovered/revenue stats.
- The hourly `storefront:send-abandoned-cart-reminders` command sends one SMS and/or Meta Cloud WhatsApp template per stale active/checkout-started cart with a valid phone. SMS includes a company-domain recovery URL protected by a keyed HMAC token that is not stored in the database. Existing two-variable WhatsApp templates remain compatible; an optional approved three-variable recovery template receives customer name, store name, and the recovery URL. Opening a valid company-scoped link restores the original items, and successful checkout links the recovered ERP Order and revenue. Cart tokens rotate after conversion so a new cart cannot overwrite historical recovery analytics.
- WooCommerce product import: `php artisan woocommerce:import-products {company-slug}` (optional `--no-images`) reads `woocommerce_base_url` + encrypted `woocommerce_credentials` (consumer key/secret) from that company's storefront settings, pages through `/wp-json/wc/v3/products?status=publish`, matches by SKU then slug (re-running updates rather than duplicates), maps regular/sale price, first category (created if missing), weight (product and each variation; empty variation weight = use the product's), the full description, and optionally downloads the first image to the public disk. The description is kept as HTML, the format the product form's rich editor stores (`App\Support\WooCommerceDescription`): paragraph tags WordPress only adds on display are added back, then the same sanitising renderer the storefront uses drops scripts and unsupported markup. Images inside the description still point at the old site. On a re-run an existing description is only replaced while it is still the untouched plain text of an older import (or empty), never one the team edited (`WooCommerceDescription::decide()`). Products imported before the formatting was kept are repaired with `php artisan woocommerce:repair-descriptions {company-slug}` (dry run; add `--apply` to write, `--sku=` to limit, `--fill-blank` to also fill empty ones): it reads the old site's public Store API, matches by SKU then slug, and backs up every replaced text to `storage/app/private/description-repair/`. Imported products start with stock 0 — stock must enter through stock movements.
- Meta commerce tracking is configured per company on the consolidated **Site → Meta CAPI** page. Its in-page section rail uses Filament controls and mirrors the main sidebar: on desktop it stays icon-only at 4.5rem, each menu button and its right border contract to the rail's 2.5rem inner width, and every text label is removed from layout until pointer hover or keyboard focus expands the buttons and rail over the content. On mobile the horizontal scroller is replaced by a Filament hamburger icon and vertical dropdown navigation with a 10px top offset, theme-aware top border, current-section label, and highlighted active item. The mobile navigation renders before the page title, and the combined custom Meta header remains sticky directly below the 4rem Filament topbar while the settings page scrolls. The header subtitle uses Filament's `text-sm` scale to match section descriptions; the rest of the page retains Filament's default typography. The selected item is deep-linked through the `section` query parameter and renders only its own content while preserving unsaved form state across section switches. Each section's primary controls remain configurable while the master tracking switch is off; only genuinely dependent fields are progressively disclosed by their own CAPI, browser, consent, purchase-timing, custom-event, or status-event controls. The page contains Overview, Connection & Pixels, Consent & Matching, Browser Events, Purchase Delivery, Status Events, and the authorized Event Log & Retries table. The former Site Theme Meta section was removed, and the old Meta Events URL redirects directly to the Event Log section. New/existing settings default to requiring an explicit storefront Meta-consent choice: the accessible consent panel stores a company-specific accept/decline cookie for 180 days, and neither browser Pixel nor CAPI customer context/delivery runs before acceptance. Domain-verification meta tags can still render independently. Local/admin preview routes never emit live tracking. Disabling the consent requirement is an admin/legal-policy decision, not an application default.
- Browser tracking can select `PageView`, `ViewContent`, `AddToCart`, `InitiateCheckout`, `Purchase`, `ViewCart`, `RemoveFromCart`, `ViewCategory`, `ViewItemList`, `Search`, and `CompleteRegistration`. Admins may also define selector-based link/click, scroll-visibility, and elapsed-time custom events through native Filament controls; invalid selectors fail safely. One primary and multiple additional Pixel/Dataset IDs are supported. Optional advanced matching initializes each Pixel with SHA-256-hashed authenticated-customer email/phone/external ID and never embeds raw identifiers in the rendered page.
- `Purchase` is sent server-side only after a storefront ERP Order exists, including orders created after verified checkout advance. Browser and server use deterministic `purchase-{company_id}-{order_id}` IDs for deduplication. Delivery timing is configurable as immediate, always after confirmation, or risk-aware: risk-aware orders with a known courier success ratio below the configured threshold wait until confirmation, while an unavailable ratio fails open to immediate delivery. The success page suppresses its browser Purchase when server delivery is intentionally delayed. `StorefrontMetaDispatchService` persists the consented matching context encrypted, associates any recovery cart, and clears the context after successful Purchase delivery; the scheduled retry command also expires remaining context after 30 days.
- Optional status-based CAPI events emit `Recovered` from the incomplete-checkout recovery subsystem and `Confirmed`, `Processing`, `Shipping`, `Delivered`, `Completed`, `Cancelled`, `Returned`, and/or `Refunded` after the corresponding committed lifecycle transition. Transition events use `status-{stage}-{company_id}-{order_id}-{transition_id}`; recovery uses a cart-specific ID. These `system_generated` events deliberately exclude staff browser IP/user-agent/cookies. The jobs are fail-open: Meta failure cannot reject checkout, payment verification, recovery, or an order transition.
- Meta CAPI credentials are separate from CRM channel tokens and encrypted in `storefront_settings.meta_tracking_credentials`; each configured Pixel can carry its own access token and test code. Email, normalized phone, and external customer ID are SHA-256 hashed before transmission. Company-scoped `storefront_meta_events` records one privacy-minimized delivery audit per Pixel/event with order, transition, or recovery-cart references. Under **Site → Meta CAPI → Event Log & Retries**, authorized staff can inspect delivery and retry failed/pending rows with the existing native Filament action. `php artisan storefront:retry-meta-events` queues bounded retries (maximum five attempts, failures at least ten minutes old), runs every ten minutes, skips already-sent Pixel deliveries, and clears encrypted attribution contexts older than 30 days. Production therefore requires the Laravel scheduler and queue worker to be running.
- Whenever storefront UI/routes/settings/cart/checkout are changed, update this guide with the affected files and verification steps.
- Verify checkout protection with `php artisan test tests/Feature/StorefrontCheckoutPolicyTest.php tests/Feature/StorefrontManualPaymentTest.php tests/Feature/StorefrontCustomerAdvanceAndComplaintTest.php tests/Feature/CustomerRiskTest.php tests/Feature/MultiCompanyIsolationTest.php`.
- Verify incomplete checkout recovery with `php artisan test tests/Feature/StorefrontIncompleteCheckoutRecoveryTest.php tests/Feature/StorefrontResellerAndAbandonedCartTest.php tests/Feature/StorefrontCustomerAdvanceAndComplaintTest.php`.
- Verify Meta Pixel/CAPI tracking with `php artisan test tests/Feature/StorefrontMetaTrackingTest.php tests/Feature/StorefrontFoundationTest.php tests/Feature/StorefrontPreorderPaymentTest.php tests/Feature/StorefrontRiskPaymentEligibilityTest.php` and compile the storefront with `php artisan view:cache` plus `npm.cmd run build` on Windows.

Important files:

```text
app/Http/Middleware/ResolveCompanyFromDomain.php
app/Http/Controllers/Storefront/
app/Http/Controllers/Storefront/AccountController.php
app/Http/Controllers/Storefront/AccountOrdersController.php
app/Http/Controllers/Storefront/CartController.php
app/Http/Controllers/Storefront/CheckoutController.php
app/Http/Controllers/Storefront/ComplaintController.php
app/Http/Controllers/Storefront/OrderTrackController.php
app/Http/Controllers/Storefront/PageController.php
app/Http/Controllers/Storefront/OfferController.php
app/Http/Controllers/Storefront/OfferCheckoutController.php
app/Http/Controllers/Storefront/ProductReviewController.php
app/Models/Offer.php
app/Models/OfferItem.php
app/Models/ProductReview.php
app/Services/OfferPricingService.php
app/Services/OfferLandingPageAiGenerator.php
app/Filament/Resources/Offers/
app/Filament/Resources/ProductReviews/
resources/views/storefront/offers/
resources/views/storefront/account/reviews/
app/Services/StorefrontCart.php
app/Services/StorefrontDeliveryService.php
app/Services/StorefrontPaymentService.php
app/Services/StorefrontOrderPlacementService.php
app/Services/StorefrontCheckoutPolicyService.php
app/Services/StorefrontMetaDispatchService.php
app/Services/StorefrontMetaConversionsService.php
app/Services/StorefrontMetaTrackingService.php
app/Filament/Pages/MetaCapiSettings.php
resources/views/filament/pages/meta-capi-settings.blade.php
app/Filament/Resources/StorefrontSettings/Pages/Concerns/HasStorefrontSettingsNavigation.php
resources/views/filament/resources/storefront-settings/settings-page.blade.php
resources/views/filament/resources/storefront-settings/partials/settings-header.blade.php
app/Services/TelegramComplaintService.php
app/Models/StorefrontComplaint.php
app/Services/StorefrontCustomerActivityService.php
app/Models/StorefrontCustomerActivity.php
app/Models/ProductCarousel.php
app/Models/ProductVariant.php
app/Models/StorefrontPage.php
app/Models/StorefrontSetting.php
app/Models/StorefrontCheckoutAttempt.php
app/Models/StorefrontMetaAttribution.php
app/Models/StorefrontMetaEvent.php
app/Models/OrderStatusTransition.php
app/Jobs/SendStorefrontMetaPurchaseJob.php
app/Jobs/SendStorefrontMetaRecoveredJob.php
app/Jobs/SendStorefrontMetaOrderStatusJob.php
app/Jobs/RetryStorefrontMetaEventJob.php
app/Console/Commands/RetryStorefrontMetaEvents.php
resources/views/storefront/partials/meta-pixel.blade.php
resources/views/storefront/partials/meta-consent.blade.php
resources/views/storefront/partials/image-banner.blade.php
app/Support/StorefrontCategoryIcons.php
app/Support/StorefrontThemeRegistry.php
app/Filament/Resources/ProductCarousels/
app/Filament/Resources/StorefrontPages/
app/Filament/Resources/StorefrontSettings/
app/Filament/Resources/StorefrontCheckoutAttempts/
app/Filament/Resources/StorefrontSettings/Pages/CreateStorefrontSetting.php
app/Filament/Resources/StorefrontSettings/Pages/EditStorefrontSetting.php
database/migrations/2026_06_25_000000_add_storefront_foundation_fields.php
database/migrations/2026_08_09_050000_add_storefront_meta_status_events.php
database/migrations/2026_06_25_001000_create_storefront_settings_table.php
database/migrations/2026_06_28_001000_create_storefront_pages_table.php
database/migrations/2026_08_02_000000_create_storefront_customer_activities_table.php
database/migrations/2026_08_02_010000_add_theme_foreground_mode_to_storefront_settings_table.php
database/migrations/2026_08_02_020000_add_theme_palette_and_typography_to_storefront_settings_table.php
database/migrations/2026_08_02_030000_add_advanced_theme_controls_to_storefront_settings_table.php
database/migrations/2026_08_03_000000_add_theme_selection_to_storefront_settings_table.php
database/migrations/2026_08_09_000000_add_storefront_checkout_protection.php
database/migrations/2026_08_03_010000_add_icon_to_categories_table.php
database/migrations/2026_07_03_000000_add_hero_and_theme_fields_to_storefront_settings_table.php
database/migrations/2026_07_03_010000_add_dual_banner_and_phone_to_storefront_settings_table.php
database/migrations/2026_07_03_020000_create_product_carousels_tables.php
database/migrations/2026_07_03_040000_create_product_variants_and_gallery.php
database/migrations/2026_07_03_050000_add_product_variant_id_to_stock_movements.php
database/seeders/DemoDataSeeder.php
routes/web.php
resources/views/storefront/
resources/views/storefront/cart/show.blade.php
resources/views/storefront/checkout/
resources/views/storefront/track/show.blade.php
resources/views/storefront/layout.blade.php
resources/views/storefront/home.blade.php
resources/views/storefront/themes/marketplace-pro/home.blade.php
resources/views/storefront/partials/product-card.blade.php
resources/views/storefront/partials/category-icon.blade.php
resources/views/storefront/products/index.blade.php
resources/views/storefront/products/show.blade.php
resources/views/storefront/cart/show.blade.php
resources/views/storefront/checkout/show.blade.php
app/Http/Controllers/Storefront/ProductIndexController.php
app/Http/Controllers/Storefront/ProductShowController.php
app/Http/Controllers/Storefront/PreviewController.php
resources/css/app.css
tests/Feature/StorefrontFoundationTest.php
tests/Feature/StorefrontCustomerAuthTest.php
tests/Feature/StorefrontManualPaymentTest.php
tests/Feature/StorefrontMenuTest.php
tests/Feature/StorefrontPreorderPaymentTest.php
tests/Feature/StorefrontReorderTest.php
```

Verification:

```bash
php artisan demo:refresh
php artisan test --filter=StorefrontFoundationTest
php artisan test --filter=StorefrontCustomerAuthTest
php artisan test --filter=PhaseFourAdminPagesTest
php artisan test --filter=ProductCarouselTest
php artisan test --filter=ProductVariantTest
php artisan test --filter=StorefrontMenuTest
php artisan test --filter=StorefrontManualPaymentTest
php artisan test --filter=StorefrontPreorderPaymentTest
php artisan test --filter=StorefrontReorderTest
php artisan view:cache
npm run build
```

Optional local HTTP smoke check after `php artisan serve --host=127.0.0.1 --port=8000`:

```bash
GET /storefront
GET /storefront/{company-slug}/products
GET /storefront/{company-slug}/cart
GET /storefront/{company-slug}/track
GET /storefront/{company-slug}/account/orders
```

Test note:

- `StorefrontFoundationTest` disables Vite and Laravel's `ValidateCsrfToken` middleware inside the test case so CI can verify storefront routing, rendering, carts, checkout, tracking, and public pages without requiring a prebuilt Vite manifest or browser-generated CSRF tokens.

### Storefront themes: page resolver, Marketplace Pro layout, VAT, delivery time (2026-09-25)

- **Theme page resolver:** `StorefrontThemeRegistry::view($theme, 'products.show')` returns `storefront.themes.{directory}.products.show` when that file exists, else `storefront.products.show`. Controllers call `StorefrontThemeRegistry::page('products.show', [...])`, which reads the theme from the `setting` entry. To redesign a page for one theme, add the same relative file under `resources/views/storefront/themes/{directory}/`. Nothing else changes.
- **Layout parts:** `storefront.layout` includes `partials.layout.header`, `partials.layout.footer` and `partials.layout.mobile-nav` through the same resolver. Marketplace Pro overrides all three in `resources/views/storefront/themes/marketplace-pro/partials/layout/`. Form names, routes and account actions stay identical to the default partials.
- **Marketplace Pro content fields** (Storefront Settings → Marketplace Pro Content): utility bar message, helpline, trust strip items, bulk pricing rows and business callout heading/text. Empty fields are hidden, and no copy is invented. The hero is the Hero Slides banner; when there is no slide, it falls back to the owner's campaign heading.
- **VAT:** `vat_enabled`, `vat_rate`, `vat_mode` (exclusive/inclusive), `vat_label` and `vat_use_product_rate` live on `storefront_settings`. `StorefrontSetting::vatAmountForItems()` (exclusive, stored in `orders.vat`) and `vatIncludedInItems()` (display only) are used by `CheckoutController`, `StorefrontOrderPlacementService` and `OfferCheckoutController`. Delivery is never taxed.
- **Delivery time:** `delivery_time_inside` / `delivery_time_outside` hold free text shown on the product page and live at checkout. Charges still come from `delivery_first_kg_*` / `delivery_additional_per_kg`.
- **Bangla/English:** follow `docs/i18n-bangla-english-plan.md`. Every new visible string goes through `__()` with keys in both `lang/en.json` and `lang/bn.json`. `TranslationParityTest` enforces this.
- **Verify:** `php artisan test --filter='StorefrontThemeTest|StorefrontVatAndDeliveryTimeTest|TranslationParityTest'`.

### Storefront theme "Market Hub" and store colours (2026-12-16)

- **What:** a new Blade storefront theme following the owner's design (`docs/storefront-redesign/reference/home-design.jpg`). It is used by offer.zamzamint.com and every reseller store once the company picks **Market Hub** in Storefront Settings → Theme (Blade row). The plan, design tokens and the data source of every section are in `docs/storefront-redesign/DESIGN.md`, `ARCHITECTURE.md` and `PLAN.md`.
- **Files:** `app/Support/StorefrontThemeRegistry.php` (`market_hub`), `resources/views/storefront/themes/market-hub/**`, `resources/css/storefront-market-hub.css` + `resources/css/market-hub/{home,catalog,checkout}.css`. The theme overrides the layout, home, products index/show, cart, checkout, success and track. Other pages fall back to the default views.
- **Colours:** the default is the design palette (preset `market_hub`, primary `#4B3EC4`). It applies while a Market Hub store keeps the database default colours. A company changes colours in Storefront Settings, where **Use colours from logo** fills the form from the logo. A reseller chooses on My Store between Theme colour, Ready colour (six checked swatches), Own colour or Match my logo. The result is always written to `customers.reseller_brand_color`, which the layout already uses.
- **Reseller store:** `/store/{slug}` (ProductIndexController) draws a store front page on its first page. The thank-you page stays under `/store/{slug}/checkout/success/{order}`.
- **Verify:** `php artisan test --filter='MarketHub|LogoPalette|MyStoreColour|StorefrontLogoColoursAction|ResellerStoreLook|TranslationParity'`, and `npm run build`.

### IMS Android app (2026-12-06, phase 1 in progress)

- **What:** a native Android app (`ims-app/`, Kotlin + Jetpack Compose) for the IMS. One sign-in screen: an e-mail signs staff in to the CEO/office side, a phone number signs investors in to the investor side. Final design: lime + black (`docs/mobile-app/DESIGN.md`); the investor side follows the owner's glass image (`DESIGN.md` §10, 2026-12-10). Start with `docs/mobile-app/CONTEXT.md`; the page plan is `docs/mobile-app/ARCHITECTURE.md`.
- **API:** `/api/v1/app/*` in `routes/api.php`; `MobileAppToken` + `AuthenticateMobileApp`; controllers in `app/Http/Controllers/Api/MobileApp/`. The app does no money maths: figures come from `AllCompaniesFigures` (office) and `InvestorPortfolio` (investor), so the app and the web `/office` / `/investor` panels always show the same numbers.
- **Pages so far:** office — CEO home, Investment Center, Investors (search, detail), Projects (list, detail), Office work (to-do), Money to confirm (confirm / remove through `MoneyConfirmationService`), Notifications; investor — home, My projects (+ detail via `InvestorProjectSummary`), Profit history, Statement, Documents (download), Notifications; both sides — Profile + password change (`ProfileController`, the web's own password rules; a change signs other phones out and returns a new token for this one), a "More" tab (profile, Bangla/English on Android 13+, sign out) and a bottom bar (2026-12-07). Permissions are the web's: `investments.view` to look, `ims.investments.confirm` to confirm money. The phone keeps the token encrypted with the Android Keystore (`data/TokenCipher.kt`); the 14 3D illustrations are `res/drawable-nodpi/ill_*.webp` (512 px, 328 KB in total), looked up by name.
- **Phase 2 (2026-12-08):** office — KYC review (pictures, checklist, approve / turn down through `KycService`), Investor requests (answer a question, approve a withdrawal notice or a payout choice, reject any; a top-up or emergency withdrawal needs the web's money form, so the app says "approve on the website"), New applications (investor drafts: confirm a ready one through `InvestorImportService`, reject a portal application through `InvestorOnboardingService`; editing stays on the web). `OfficeReviewController.php`; the same permissions as `KycReviewResource`, `InvestorRequestResource` and `InvestorDraftResource`. Reached from the Office work tab.
- **Phase 2, part 2 (2026-12-08):** office — Profit proposals (accept the figures, enter the profit by hand, or dismiss, through `ProposalService`; a loss asks who bears it and why, like the web form; the result is a draft settlement that is still confirmed on the website) and Support messages (open conversations, unread first; opening one marks it read; answer, optionally closing it, or close it, through `SupportService`). `OfficeProposalSupportController.php`; the same permissions as `ProfitProposalResource` and `SupportThreadResource`.
- **Phase 2, part 4 (2026-12-08):** office — Project updates (write with photos from the phone's camera or gallery; show a hidden one to investors), Feed (write a post with pictures), Investor invites (make the join link, share it by WhatsApp/SMS or copy it, cancel) and All companies (each company's figures on its own), through `ProjectUpdateService`, `FeedService`, `InviteService` and `AllCompaniesFigures`. `OfficeOutreachController.php`. Phase 2 is complete.
- **2026-12-17:** a common calendar for every date (`platform/DatePicker.kt`, `ui/components/DateFields.kt`; reports "Pick dates" → `office/reports?period=range&from&to`); Project updates rebuilt Facebook-like (`ui/pages/ProjectUpdateScreens.kt`: feed, full-screen viewer, composer; Delete → Trash via `POST office/project-updates/{company}/{id}/trash`, web Trash page `TrashedProjectUpdates`); a stand-alone project can be moved to Trash (`POST office/projects/{company}/{project}/trash`, refused for group projects and linked money records); loading skeleton and page transitions (`ui/components/Loading.kt`); CEO home tiles drawn in their own layer. Verify: `MobileAppOutreachApiTest`, `MobileAppOfficeInvestorManageTest`, `./gradlew :app:assembleDebug :shared:testAndroidHostTest :shared:webAppDevelopment`.
- **Phase 2, part 3 (2026-12-08):** office — Settlements (confirm a draft, mark one investor payout paid), Capital returns (due within 30 days; pay back with money account, method and an optional proof; void a wrong entry) and Payout batches (approve by someone other than the maker, record as paid, cancel, mark one payment failed), through `SettlementService`, `PayoutCompletionService`, `CapitalReturnService` and `PayoutBatchService`. `OfficeMoneyOutController.php`; settling a project and making a batch stay on the website. The owner's full plan for the app is `docs/mobile-app/APP-VISION.md`.
- **Settling from the phone (2026-12-11):** office — Finished projects to settle (every project whose period is over and that has no settlement), its Profit share report (typed lines; the server works out the figures while typing), Share profit (close + settle from the report + confirm, through `ProjectProfitShareService`) and Settle several at once (`GroupPendingSettlementService`); permission `investments.settle`. The cycle-end proposal news also goes to the phone as a push (route `proposals`); a tapped push opens its page. Controller `OfficeSettleController`; app `ui/pages/SettleScreens.kt`. Verify: `php artisan test --filter=MobileAppSettleApiTest`.
- **Group or project with the money when the app adds an investor (2026-12-17):** `InvestorPlacementService` (open groups via `InvestorGroupService::addMember`, stand-alone projects via a new `Investment`); the app's add-investor and invite endpoints require `place` (`group:<id>` / `project:<id>`), `POST office/investors/{company}/{investor}/place` adds money later, invites keep `group_id` / `project_id` and the investor detail returns `invited_for`. App `ui/pages/PlaceMoneyForm.kt`. Verify: `php artisan test --filter=MobileAppOfficeInvestorManageTest` and `--filter=MobileAppOutreachApiTest`.
- **Account form and keep profit on the phone (2026-12-17):** the web's two-step account form (`POST office/settle/{company}/{id}/account`, saves a draft through `ProjectProfitShareService::calculate()`; the settlement page then has Show to the investors and Change the account until someone is paid) and Keep Profit in the Group on a payout (`POST office/settlements/{company}/{id}/payouts/{payout}/keep`, `CycleElectionService::recordElection()`). App `AccountFormScreen` (`ui/pages/SettleConfirmScreen.kt`), `KeepProfitDialog` (`ui/pages/MoneyOutScreens.kt`). Verify: `php artisan test --filter=MobileAppSettleApiTest` and `--filter=KeepProfitInGroupTest`.
- **Look (2026-12-08):** inner pages use the soft Bento pieces in `ims-app/.../ui/components/SoftBento.kt` (`PageFrame` header, `BentoCard`, `LimeHighlightCard`, `MetricTile`, `SoftListRow`, floating `GlassBottomBar`); rules in `docs/mobile-app/DESIGN.md` §9. Done so far: Approvals, Notifications, Profile, More; the ERP and investor pages follow.
- **Motion (2026-12-30, micro-interactions):** every animation of the app and the web app takes its timing and easing from `ims-app/.../ui/theme/Motion.kt` (`Motion.enter / exit / move / press`, `Motion.PressScale`); `Motion.reduced` follows Android "Remove animations" and the browser's reduce-motion (`platform/systemReducedMotion`, set at `AppRoot` by `FollowSystemMotion`). Shared pieces: `BusyContent` / `InkButton(busy)` (button keeps its size while working), `FigureText` (key figures ease to a new value), `rememberReveal` (fetched pictures fade in). Rules: `docs/mobile-app/DESIGN.md` §6. Verify: `./gradlew :app:assembleDebug :shared:testAndroidHostTest :shared:webAppDevelopment`, then switch the bottom-bar tabs, press cards, and turn the device's reduce-motion on.
- **Stock card and the ERP audit (2027-01-02):** every product page (Warehouse → Stock, Staff stock, Products) has a "Stock card" section (`StockCardSection` in `ui/pages/ProductsScreens.kt`) from `GET api/v1/app/office/inventory/{company}/products/{product}/card` (`OfficeInventoryController::stockCard`): pieces per godown and the newest 60 stock movements with what each left. The app's product API sends and accepts the buying price only with `inventory.view_cost_price` (`User::canSeeCostPrice()`). The audit against industrial ERPs and the plan for moving the Business Dashboard into ZamZam One: `docs/mobile-app/ERP-AUDIT-2027-01.md`. Verify: `php artisan test --filter='MobileAppInventoryApiTest|MobileAppProductsApiTest'`; app `ApiJsonStockCardTest`.
- **Pop-ups and messages (2026-12-14):** every window is `ImsAlertDialog` and every short message `AppToast` (`ims-app/.../ui/components/ImsDialog.kt`; screens import them as `AlertDialog` / `TextButton`); company switches show the ERP company logo (`CompanyLogo.kt`, `logo_url` from `GET /api/v1/app/office/website`). Rules: `docs/mobile-app/DESIGN.md` §13. Verify: `php artisan test --filter=MobileAppOfficeWebsiteTest` and `./gradlew assembleDebug`.
- **Stock pictures, e-mail company switch, Feed writer (2026-12-15):** `GET /api/v1/app/office/inventory/stock` rows carry `image_url` + `short_description` (drawn by `StockCard` with `RemoteImage`); `GET /api/v1/app/office/email/threads` mailboxes carry `company_logo_url` (`MailCompanyCard`, `MailBottomBar` in `ui/pages/EmailInboxScreens.kt`, also on the Staff e-mail page); `GET /api/v1/app/office/feed` carries `companies` with `logo_url` for `ui/pages/FeedComposer.kt`; post text marks (`**bold**`, `_italic_`) are drawn by `FeedPost::bodyHtml()` on the web and `feedText()` in the app. Verify: `php artisan test --filter='MobileAppInventoryApiTest|MobileAppEmailResellersApiTest|MobileAppOutreachApiTest'`, `./gradlew assembleDebug testDebugUnitTest`.
- **Warehouse logos, NID upload, investor menu (2026-12-15):** the Warehouse company switch draws `CompanyLogo` from `logo_url` on `GET /api/v1/app/office/warehouse/home`; "Add new investor" pictures offer Scan + Upload image (`PictureSlot(onUpload)`, `rememberImagePicker`) and each nominee takes NID front / back (`nominee_nid_files[]` + `nominee_nid_labels[]` → `nominee_nid` papers); investor Home has a `HomeMenu` grid and Feed is a bottom-bar tab. Verify: `php artisan test --filter=MobileAppOfficeInvestorManageTest`, `--filter=MobileAppWarehouseTest`, `./gradlew assembleDebug`.
- **Rules kept:** LoginGate on both sides, staff two-factor code, office access re-checked on every request, one company's data never shown to someone who may not open it, tokens revoked on a new password or a disabled account. Investor sign-up stays invite-only, as on the web.
- **Two looks (2026-12-09):** the CEO/office side keeps the lime Executive Command Center (`ui/components/`, `ui/home/`, `ui/pages/`). The investor side has its own "Clean Minimal Fintech" look (`ui/theme/FinTheme.kt`, `ui/investor/`; green `#5ED21C` + `#111411` + white, bottom bar with a round green Transactions button). See `docs/mobile-app/DESIGN.md` §9.
- **CEO Quotations (2026-12-26, `docs/mobile-app/CEO-QUOTATIONS-PLAN.md`):** a Quotations card under the CEO home's four tiles opens a read-only page, one company at a time (days chips, status chips, search): total quoted, became a sale, waiting, sold from quotations (the linked orders, cancelled left out), win rate, who is making them, and the list with name, phone, number, amount and stage; one quotation shows its products, total and the order it became. API `GET office/ceo-quotations` and `office/ceo-quotations/{company}/{quotation}` (`OfficeCeoQuotationsController`, `App\Ims\Quotations\CeoQuotationFigures`), `crm.view` (every company) or `quotations.access` (Quotation portal companies) to open, another company 404; retail / wholesale split and reference from the Noor Solar quotation fields; `office/home` carries `quotations`. App: `ui/pages/CeoQuotationsScreens.kt`, `data/CeoQuotations.kt`. "New quotation" opens the one quotation form (`QuoteFormBody`, `QuotationService`) in the CEO look (`CeoQuoteLook`, route `ceo/quotation-new/{company}`) when `can.create` (`quotations.manage` + Quotation portal on); the staff portal keeps `StaffQuoteLook`. Verify: `php artisan test --filter=MobileAppCeoQuotationsTest` and `./gradlew :shared:testAndroidHostTest`.
- **Manager portal (2026-12-11, phase M1 of `docs/mobile-app/MANAGER-PORTAL-PLAN.md`):** a Trade-only role (only `trade.*` permissions, `trade.access`, a Trade Portal company) signs in on the same page and gets `portal: manager`; the app opens the Manager portal (`ims-app/.../ui/manager/`, Staff look). It reaches only `/api/v1/app/office/trade/*` (`OfficeTradeController`, guard `Concerns\OpensTradeCompany`); `AuthenticateMobileApp` refuses every other office route with 403 `manager_portal_only`. M1 = Home (`office/trade/home`, from `TradePortalHome`) and Menu; Sales / Stock / Dues, imports, accounts and setup follow in M2–M5. Verify: `php artisan test --filter=MobileAppManagerPortalTest`.
- **Manager portal M2 (2026-12-11):** Sales (delivery challans: list, new, view, print / share PDF, receive money, serials, cancel), Dues (list, receive money) and Stock (list, low stock, new item, edit, correct count) under `office/trade/challans|dues|stock` (`OfficeTradeSalesController`). The web Trade pages and the app call the same services: `DeliveryChallanService` (form rules, totals, options, `receiveFromBuyer()`, `printData()`, `pdf()`) and `TradeStockService`; the PDF is the web print view in PDF mode. App: `ui/manager/ManagerKit.kt`, `ManagerSalesScreens.kt`, `ManagerDuesStockScreens.kt`. Verify: `php artisan test --filter="MobileAppManagerSalesTest|TradePortal|DeliveryChallan"`.
- **Manager portal M3 (2026-12-11):** Imports (the web Goods in + the CEO Warehouse import journey: steps with their papers, next step, Goods arrived, sea / air, LC / TT, papers and PDFs), LC files (list, full web form, next stage, five papers as PDF, scans, serial numbers), Landed cost (lines, bank rate, apply to the stock buying price) and Serial numbers, under `office/trade/imports|lc-files|serials` (`OfficeTradeImportController`, `trade.purchases` / `trade.lc` / `trade.landed_cost`, serials also with `trade.sales`). The CEO Warehouse and the Manager endpoints share `App\Ims\Warehouse\ImportJourneyActions` and `LcFileActions`; steps and "Goods arrived" go through `PurchaseWorkflowService` (`receiveNow()`), so `ImportTrackerSync` moves the LC stage, shipment and container. The web Goods in save is `TradeGoodsInService::create()`. App: `ui/manager/ManagerImportScreens.kt`, `ManagerLcScreens.kt`. Verify: `php artisan test --filter="MobileAppManagerImportsTest|MobileAppWarehouse|TradePortal|LcFile|Purchase"`.
- **Manager portal M4 (2026-12-11):** Cash and bank accounts, Cash book (day / month + move money, pay a supplier, other cost, receive money), Balance sheet and the 9 Reports (screen, PDF, Excel) under `office/trade/accounts|cash-book|balance-sheet|reports` (`OfficeTradeMoneyController`), through `TradeMoneyAccountService`, `TradeCashBookService`, `TradeReportService`, `TradeReportFileService`. App: `ManagerMoneyScreens.kt`, `ManagerReportScreens.kt`. Verify: `php artisan test --filter=MobileAppManagerMoneyTest`.
- **Manager portal M5 (2026-12-12):** Bring in old data (two cards, sample CSVs, CSV / Excel upload with the web's checks and answers) and Business profile (every web field, bank accounts, letterhead upload / remove) under `office/trade/import|profile` (`OfficeTradeSetupController`, `trade.import` / `trade.profile.manage`). Shared with the web pages: `TradeImportService::bringIn()` and the new `TradeBusinessProfileService`. App: `ManagerSetupScreens.kt`; every Menu tile is now live. The whole portal was checked against `docs/mobile-app/MANAGER-PORTAL-PLAN.md` §3 (checklist §8 there). Verify: `php artisan test --filter="MobileAppManagerSetupTest|TradePortal"`.
- **Noor Solar quotations (2026-12-26, `docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md`):** a company switch *Quotation portal* (`companies.quotation_portal_enabled`, Super Admin) and permissions `quotations.access` / `quotations.manage`. Staff of such a company make quotations from the app's Staff portal: customer by name + mobile number (`Customer::matchOrRestore` by phone), reference, where the customer came from, retail / wholesale price, lines (catalogue product or typed item, model, unit), needed by, payment / delivery terms, details. API `office/quotations*` (`OfficeQuotationsController`, companies from `QuotationPortalCompanies`, another company → 404); all writing through `App\Services\Crm\QuotationService` (also the web form's price rule); PDF `QuotationPdfService` in the Noor Solar layout; the sign-in payload has `quotation_companies`. Verify: `php artisan test --filter="MobileAppQuotationsTest|Quotation"`.
- **Notifications (2026-12-13, `CEO-030`):** a tap opens the whole message and marks it read (`POST office/notifications/{id}/read`, `read-all`); the bottom bar shows the unread count; tech-team server alerts get a plain title. One `Repository` per app process (`LiveSession.repo`) so a language change keeps the sign-in. Verify: `php artisan test --filter=MobileAppApiTest`.
- **CEO Accounts Center (2026-12-26, plan `docs/mobile-app/ACCOUNTS-PLAN.md`):** a wide Accounts card under the four CEO tiles (`office/home` `accounts`) opens one company's money (`GET office/accounts`, `App\Ims\Accounts\AccountsFigures`): money now and in / out for the days picked, Needs a look (account below zero, vouchers waiting, supplier and customer dues), each bank / cash / mobile account and its lines, has and owes (`TradeCashBookService::balanceSheet()`), profit (`ReportService::profit()`), kinds and cost heads, and five ERP report files. Move money / Pay a supplier / Record a cost go through `TradeCashBookService` with the account picked from a dropdown (no bank integration); each needs the permission of the record it makes. Verify: `php artisan test --filter=MobileAppAccountsTest`.
- **ZamZam One purchase summary ("ক্রয় সামারি", 2027-01-02):** Warehouse → Purchasing (a module row) → one month's buying on one page in the style of the owner's hand-made report: total in lakh / thousand words, a picture card per product category (at most five), a tap for every product and the C&F / duty / truck split, an at-a-glance table and a trust line. `GET office/accounts/purchase-summary` built by `App\Ims\Accounts\PurchaseSummary` (item subtotal + `allocated_cost`, not cancelled or draft); needs `OfficeAccountsImportsController::canSeeSummary()` (view purchases + cost prices). App `ui/pages/PurchaseSummaryScreen.kt`, `Money.words()`. A card under the Accounts card on the CEO home (`office/home` `purchases`, `OfficeAccountsImportsController::homeCard()`) gives the month's total over every company. Verify: `php artisan test --filter=MobileAppPurchaseSummaryTest`.
- **ZamZam One supplier account (ERP audit A6 + A9, 2027-01-02):** Warehouse → Purchasing → Suppliers → a supplier: the web's Supplier Account (`SupplierAccountService::statement()`), products, goods receipts (GRN) and payments, read only with `purchasing.view`. `GET office/warehouse/suppliers/{company}/{supplier}` (`OfficeSupplierAccountController`). Verify: `php artisan test --filter=MobileAppSupplierAccountTest`.
- **ZamZam One receipt scan and shelf count (ERP audit A4, A7, 2027-01-02):** Accounts → Record a cost reads a receipt photo through the website's Smart Scan and saves through its Publish (`OfficeCostScanController`, `expenses.ai_scan`); Stock → Adjust has a Count choice (`type=count`, the server books the difference in that warehouse). Verify: `php artisan test --filter='MobileAppCostScanTest|MobileAppInventoryApiTest'`.
- **ZamZam One scan parcels and returns (ERP audit A5, 2027-01-02):** Staff → Orders header → scan button, two tabs: the website's Scan parcels and Scan returns (`OfficeScanReturnsController`, `ReturnedGoodsService`); Scan parcels (`ScannedOrder::find()`, batch move through `OrderStatusWorkflowService`, source `scan`), `sales.update`. `OfficeScanParcelsController`. Verify: `php artisan test --filter='MobileAppScanParcelsTest|MobileAppScanReturnsTest'`.

- **Warehouse → Selling (2026-12-24, plan `docs/mobile-app/SELLING-PLAN.md`):** a third door on the CEO Warehouse Center, beside Stock and Purchasing, for the chosen company. It has the days (Today / 7 days / This month / calendar), the total sold, orders, received and still to get, "Where it sold" (by order source, a website order by its site, with share bars), a day/month chart, the products sold most, the orders in hand (waiting / confirmed / processing / shipping) and links to Orders, Customers and New order. Everything comes from `App\Ims\Warehouse\SellingFigures` over `ReportService::salesBetween()` (counted orders by order date, the ERP sales report's rule). API: `GET office/warehouse/selling`, plus `warehouse/home` `can_selling` / `can_orders` / `selling`. The app's orders list takes `source` / `site` / `counted` / `period` (shown as a pill with ✕, `narrowed` in the answer) and has a Waiting chip; customers take `company_id`. App: `ui/pages/WarehouseSellingScreens.kt`, the door in `WarehouseScreens.kt`, routes `warehouse/selling*` in `ImsApp.kt`. Access: `sales.view`, or the sales figures (`reports.view` / `finance.dashboard`) without stages or order links. Verify: `php artisan test --filter="MobileAppWarehouseSellingTest|MobileAppOrdersApiTest|MobileAppWarehouseTest"`, `./gradlew :shared:testAndroidHostTest`.
- **Warehouse → Selling, second part (2026-12-24, plan §7):**
  - **What the Selling Center adds:** up or down against the same number of days just before (`SellingFigures::previousRange()`); four money tiles (profit + margin, collected, customers owe → dues page, cancelled / returned → orders with those chips); the top 5 products with their profit and "All products, or find one"; the top 5 customers; resellers; and the Reports rows (Sales / Profit / Customer dues as PDF or Excel through the phone's share sheet).
  - **Pages:** products list (`warehouse/selling/products`, search finds unsold products too), one product (`warehouse/selling/product`: pieces, money, profit, average / lowest / highest price, last sold, stock, sources, chart in pieces, latest orders → order) and dues (`warehouse/selling/dues` → customer).
  - **Where the figures come from:** profit uses the rule of `ReportService::profitForExport()` (items' sales − pieces × (unit cost, else product cost price) + delivery and packaging charges − discount − order costs; no VAT); collected uses `ReportService::collectedBetween()` (`customer_payment` ledger); dues use `CustomerDueAlertService`; resellers use `ResellerSalesReportService::rows()`.
  - **API:** `selling/products`, `selling/products/{product}`, `selling/dues`, `selling/report/{sales|profit|customer-dues}` (`reports.export`; same files and audit as the web Reports page).
  - **Access:** the reseller part needs the reseller report (`ResellerCommission` viewAny + the company's reseller module).
  - **Verify:** `php artisan test --filter=MobileAppWarehouseSelling`.
- **Warehouse → Selling, "Needs a look" (2026-12-24, plan §8):**
  - **What it adds:** `SellingFigures::attention()` lists products sold at a loss (item profit < 0) and products sold while `stock <= reorder_level` (the Low Stock report's rule), 5 each, sent as `attention` on `office/warehouse/selling`. The app shows them under "Needs a look" only when there are some.
  - **Products list:** sorts by `sort=quantity|revenue|profit`.
  - **One product:** `previous` (`SellingFigures::productPrevious()`, same days-before rule) plus `reorder_level` / `low_stock`.
  - **Verify:** `php artisan test --filter=MobileAppWarehouseSellingReportsTest`.
- **CEO Warehouse one company at a time (2026-12-13):** no "All"; `WarehouseCompanySwitcher` on the Warehouse Center picks the company (remembered on the phone) and Stock (`warehouse/stock?company=`, `GET office/inventory/stock?company_id=&category_id=`) and Purchasing pages inherit it without their own company tabs. The Investment Center opens with the compact money card; the office Documents page groups papers per investor (`owner_type` / `owner_id` on `GET office/documents`). Verify: `php artisan test --filter=MobileAppInventoryApiTest`.
- **Warehouse import papers (2026-12-13):** the app's new purchase asks the PI number, factory price (USD) and HS code per item; the journey shows the PI (PDF / Word / E-mail / Share), the bank request letter (LC or TT; NCC Bank or Al-Arafah Islami Bank only, branch typed with a "remember" tick; PDF or Word; `App\Ims\Warehouse\BankRequestLetter`), and asks the bank's LC / TT copy at factory pickup (app, Manager portal and the web purchase page's "Move to …" button), which `BankCopyCheck` reads before accepting it. Since 2026-12-26 the step can be taken without the copy ("Move without LC / TT copy"; audit log `purchase.bank_copy_skipped`). E-mail opens the phone's own mail app. Dates are picked on a calendar. Endpoints `office/warehouse/imports/{company}/{purchase}/pi-details|bank-letter` and `office/trade/imports/{company}/{purchase}/pi-details|bank-letter` (Manager portal), `documents/pi?format=docx`. Verify: `php artisan test --filter="MobileAppImportPapersTest|MobileAppWarehouseJourneyTest|MobileAppManagerImportsTest|PurchaseViewPageTest"`.
- **Fine-tune (2026-12-16):** one Back press always goes back (`MainActivity.dispatchKeyEvent`, Android side); search lists wait for a pause in typing (`Loadable`); reference data cached 5 minutes (`Repository.cached(ttlMs)`); pictures in the cache (`cacheDir/logos`, Android), one download per picture (`LogoStore`); Feed "Post as" shows how many investors read each company's feed and starts on the one with the most; website tools use the website picked on the Website page. Verify: `php artisan test --filter=MobileAppOutreachApiTest` and on the phone `ims-app-testing/05-RELEASE-CHECK-2026-12-16.md`.
- **The same app on iPhone, as a web app (2026-12-15, `docs/mobile-app/WEB-IPHONE-PLAN.md`):** the app's code is in `ims-app/shared` (Kotlin Multiplatform: Android + Kotlin/Wasm); the web build draws the very same screens with the same engine, so it looks exactly like the Android app, and every app change reaches both. `app/` only starts it on Android. Phone-specific pieces are `expect` declarations in `shared/src/commonMain/.../platform/` with an Android and a web side; never import `android.*` in `commonMain`. Compose Multiplatform stays on the 1.10 line that matches the Android app's Compose. The Compose resource class is `com.zamzamint.ims.Res` (never `R`: Android strips `R` classes from libraries and the app crashed at start, CEO-035); files write `R.string.x` via `import com.zamzamint.ims.Res as R`.
- **Build the app:** Android: `cd ims-app; .\gradlew.bat assembleDebug` (server address in `ims-app/local.properties` as `imsApiBaseUrl=`). Web (iPhone): `.\gradlew.bat :shared:webAppProduction` → `ims-app/shared/build/webApp/production`, plain files for any web server (`.wasm` as `application/wasm`); it talks to the site it is served from. Unit tests: `.\gradlew.bat :shared:testAndroidHostTest`.
- **Verify:** `php artisan test --filter=MobileAppApiTest` and `--filter=MobileAppReviewApiTest` and `--filter=MobileAppProposalSupportApiTest`; deploy runs `php artisan migrate` (table `mobile_app_tokens`).

## 2. Important Folders

```text
app/Models/                         Eloquent models
app/Services/                       Business/report services
app/Filament/Resources/             Filament admin resources
app/Filament/Pages/                 Custom Filament pages
app/Filament/Widgets/               Dashboard widgets
app/Providers/Filament/             Admin panel setup

database/migrations/                Database schema changes
database/seeders/                   Seed data
database/factories/                 Model factories

routes/web.php                      Web routes and CSV exports
resources/views/                    Blade views
resources/css/                      App CSS
resources/js/                       App JavaScript
public/                             Public assets and built files
storage/                            Runtime storage, logs, uploads
```

## 3. Current Core Modules

### Inventory

- Categories
- Products
- Stock Movements
- Warehouses (physical stock locations; one default per company, seeded as **Main Warehouse**)
- Stock by Warehouse (read-only: on-hand in the selected warehouse + company total, **Low stock only** filter)
- Transfer history (read-only: every warehouse-to-warehouse stock transfer with its source, destination, product and quantity)

Products support:

- name, description, SKU, barcode, unit, brand
- cost price, sale price, legacy price
- stock, reorder level, VAT rate
- active/inactive status
- product status: `available`, `coming_soon`
- image upload
- optional gallery images and product variants with per-variant SKU, options, price, cost, stock, and images
- category relationship

The Products list header shows 10 stat cards — **Total SKU, Total Variants, New SKU, Active SKU, Inactive SKU, Total Available Quantity, Total Stock Value, Total Purchase Cost, Total Shortage, Total Damage** (`app/Filament/Resources/Products/Widgets/ProductStatsOverview.php`, registered via `ListProducts::getHeaderWidgets()`). The first 5 count every SKU-bearing row — `Product::count() + ProductVariant::count()` — matching a competitor ERP's convention where a variant-bearing product contributes one base-product SKU plus one SKU per variant, not just one row per product. "New SKU" uses a 7-day `created_at` window (adjustable, no documented reference value existed to match exactly). The next 3 are quantity/value aggregates and must NOT naively sum `Product` + `ProductVariant`: a variant-bearing product's own `stock` is already a live mirror of the sum of its variants' stock, so these only include simple (`has_variants = false`) products' own stock/cost, plus the full `ProductVariant` sum on top (`ProductVariant::effectiveCostPrice()` falls back to the parent product's `cost_price`, mirroring `effectiveSalePrice()`). Total Purchase Cost sums `PurchaseItem.subtotal + PurchaseItem.allocated_cost` (the item's own cost plus its allocated share of landed costs — `allocated_cost` alone is only the landed-cost share) across `received`-status purchases only. **Total Shortage** reuses `ProductsTable`'s existing "Low stock" filter predicate (`whereColumn('stock', '<=', 'reorder_level')`, `Product` rows only — variants have no `reorder_level`) and is the only clickable card, linking to `BulkUpdateStock::getUrl().'?shortageOnly=1'`. **Total Damage** sums `StockMovement` rows of the `'damage'` type. Nuport's own "Total Expired" has no backing concept anywhere in this app (no expiry-date field) and is deliberately not built — a flagged finding for the owner. The widget is a hand-built `Widget` (not `StatsOverviewWidget`) with its own view (`resources/views/filament/resources/products/widgets/product-stats-overview.blade.php`) reusing Filament's native `fi-wi-stats-overview-stat*` CSS classes — same technique as `CourierMerchantDashboard`'s status cards — because the layout needs a precise 5-column-desktop/2-column-mobile grid, a 20px value font size, and 10px card padding that `Stat::make()` can't express; the blade renders each stat as an `<a>` (if it has a `url` key) or a plain `<div>`. Changes to that view need `npm run build` if they introduce new Tailwind arbitrary-value classes. Verify with `php artisan test tests/Feature/ProductStatsOverviewTest.php`.

On screens below the desktop `lg` breakpoint, the Products page header replaces its five separate actions (**Import CSV, Sample CSV, Bulk Update Stock, Export CSV, New product**) with one icon-only native Filament `ActionGroup` labelled **Product actions**. Its dropdown contains the same permission-aware actions and opens from the right side of the title row; at `lg` and above, the original individual buttons remain visible. The responsive header alignment is scoped by `.zz-products-mobile-actions` in `resources/css/filament/admin/theme.css`, so no other Filament page header changes. Verify with `php artisan test tests/Feature/ProductHeaderActionsResponsiveTest.php` and `npm.cmd run build`.

**Bulk Update Stock** (`app/Filament/Resources/Products/Pages/BulkUpdateStock.php`, a custom Filament page registered on `ProductResource::getPages()` at `/admin/inventory/products/bulk-stock`, reached via the Products list's own **Bulk Update Stock** header action or the Total Shortage stat card) — every `Product` row appears in one searchable table (name/SKU/ID/category, via Filament's built-in table search) showing In Stock, Reorder Level, computed **Short By**, and an inline **New Stock** `TextInputColumn`. New Stock starts blank for every row. Editing a field only stages the validated non-negative integer in the page's public `stockUpdates` Livewire state; it does not touch the database. The page has one native Filament **Save changes** header action (the former **Upload Stock CSV** and **Stock CSV Sample** actions were removed), which validates all staged values again, resolves only company-scoped products, locks them in one database transaction, and calls `Product::setStockFromProductForm()` for every changed row. This preserves the stock-movement ledger and leaves rows with blank inputs untouched; after saving, all inputs clear again. `#[Url] public bool $shortageOnly` scopes the table's base query directly (`->when($this->shortageOnly, ...)`) rather than relying on Filament's own `?tableFilters=...` URL hydration. Verify the page flow with `php artisan test tests/Feature/BulkUpdateStockPageTest.php`; the standalone stock-CSV service/routes remain covered separately by `tests/Feature/ProductStockCsvTest.php` but are no longer exposed as this page's header actions.

On a phone each product in Bulk Update Stock is one card with its own New Stock box under it (`resources/views/filament/products/bulk-stock-card.blade.php`); the ⓘ by the title says that nothing is saved until Save changes. The Products list and its Trash show the same product card (no link for a trashed product). Verify with `php artisan test tests/Feature/ProductPhoneCardsTest.php`.

On a phone the stock desk ledger (`filament/stock-desk/ledger-card.blade.php`), stock by warehouse, stock movements and transfer history are cards, with numbers and dates in the screen's language; the stock desk keeps Sale as a button and the other entries in the page menu. Verify with `php artisan test tests/Feature/StockPagesPhoneTest.php`.

Category and warehouse cards show a status only when a record is inactive; the shared stock pool card names the companies that share the stock. Verify with `php artisan test tests/Feature/CatalogPagesPhoneTest.php`.

Products money stats use `ProductStatsOverview::formatCurrency()`: `৳` replaces `BDT`, exact whole amounts render without `.00`, and meaningful fractional amounts render with up to two decimal places and no insignificant trailing zeroes. In the custom stat view, mobile labels use 12px (`text-xs`) and values use 16px (`text-base`); at `lg` and above labels return to Filament's 14px (`text-sm`) and values to the owner-requested 20px. The Products stat widget explicitly sets `columnSpan = 'full'` and its custom Blade view is wrapped in Filament's native `<x-filament-widgets::widget>` component, matching `StatsOverviewWidget` and the main Dashboard's full-width layout. Both pieces are required: the wrapper emits the widget's `--col-span-lg: 1 / -1` CSS onto the Livewire root; without it, the inner 5-column grid is compressed into only one of the page header's two desktop columns.

All monetary UI output must use `App\Support\MoneyFormatter` (or the registered Filament `moneyWithoutTrailingZeroes()` macro for table columns, infolist entries, and summarizers). It formats up to two decimal places, removes only insignificant trailing zeroes, and is applied to dashboard widgets, reports, resources, storefront pages, print/PDF documents, receipts, quotations, and price text generated by the app. Do not introduce a new `number_format(..., 2)` money formatter; values such as `2,520.5` must retain their meaningful fractional part while `2,520.00` renders as `2,520`.

Stock behavior:

- Stock is calculated from stock movements.
- Every stock movement stores the warehouse it moved in; the product's own `stock` remains the company-wide total for the storefront.
- Per-warehouse stock is the signed sum of that warehouse's movements. A sale or damage is checked against the chosen warehouse only, so stock in another warehouse cannot cover it.
- Products marked `has_variants` use active variant stock as the parent product stock total; each variation's `product_variant_warehouse_stocks` rows split that total by warehouse.
- Opening, purchase, and return movements increase stock.
- Sale and damage movements reduce stock; damage requires a `reason` (same as adjustment) explaining how the stock was damaged.
- Sale stock movements can reference `product_variant_id`; variant stock is validated against the variant's current stock, adjusted by signed movement delta, and restored when the movement is deleted.
- Adjustment movements use signed quantity.
- Movements that would make product stock negative are blocked.
- Product view includes stock movement history.
- Warehouses used by purchases, orders or stock history cannot be deleted; the default warehouse can never be deleted.
- Stock Movement → **Transfer stock** moves pieces between two warehouses as a transaction of one negative and one positive adjustment; the total stock is unchanged and the source warehouse is checked. Both ledger legs share a `transfer_group`, and **Inventory → Transfer history** lists one row per transfer with its destination. The **Low stock only** toggle on **Stock by warehouse** filters the selected warehouse's on-hand quantity against each product's reorder level.

### Purchasing

- Suppliers
- Purchases
- Purchase Items
- Supplier Payments

Purchase behavior:

- Each purchase is **by sea or by air** ("Shipped by", changeable until the goods leave China). Air has its own steps: China airport shipped → Dhaka airport arrived → Customs cleared. Moving a step also moves the LC stage, shipment and container status forward. The purchase page has **Upload paper** and an **Import papers** card (the bank's LC / TT copy, factory documents); the Trade Portal LC page lists them with its own scans.
- Each purchase names the destination **Warehouse** (the company default is preselected). The Purchase report, Supplier report (screen and PDF) and the dashboard's purchase drilldowns show that warehouse.
- Suppliers list/view/create/edit/Trash now use the compact card language (Tier B, no invented KPI strip); supplier balance/bank fields are unchanged.
- Courier Bookings list/view now use the compact card language with four KPIs, phase tabs and phone cards; courier workflow rules are unchanged.
- Courier Providers list/create/edit now use the compact card language; the optional Steadfast balance action remains, and partner, fee and API rules are unchanged.
- Storefront Complaints list/edit now use the compact card language; issue, Telegram delivery and resolution rules are unchanged.
- Leads list/view/create/edit/Trash now use the compact card language; lead conversion, activities, quotations and follow-up rules are unchanged. Since the page-by-page redesign (2026-12-28) the view page shows each fact once (head, figures, Details; Conversion only after one), its main button is Log contact and Edit / Convert sit under ⋯ (`ListHeaderActions::menu()`, listed directly in the phone page menu); the create form keeps Sales qualification closed.
- Broadcasts list/create/edit now use the compact card language; test-before-send and messaging rules are unchanged.
- Accounts list/view/create/edit/Trash now use the compact card language; system-account protection, opening balances and ledger rules are unchanged.
- Expense Categories list/view/create/edit/Trash now use the compact card language; slug uniqueness, active state, expense guard rules and permissions are unchanged.
- Inventory Categories list/view/create/edit/Trash now use the compact card language; image/icon/tagline/description, storefront fallback, slug uniqueness, product links, Trash rules and permissions are unchanged.
- Inventory Warehouses list/create/edit/Trash now use the compact card language; the one-default rule, delete/history guards, code rules, filters, stock links, Trash rules and permissions are unchanged.
- Inventory Stock Movements now use the compact ledger cards and phone cards; the immutable no-delete ledger, transfer validation, damage source, stock rules and permissions are unchanged.
- Inventory Shared Stock Pools and the Bulk link products tool now use compact cards and phone matching cards; source/member stock sync, delete/release/restore, superadmin access and bulk-link validation are unchanged.
- Inventory Stock by warehouse uses compact report rows and phone cards; warehouse filtering, low-stock SQL, stock calculations and the read-only permission are unchanged.
- Inventory Transfer history uses compact report rows and phone transfer cards; filters, paired transfer-leg query and the read-only permission are unchanged.
- Storefront Offers list/create/edit/Trash now use compact offer cards and phone cards; collection/Next.js behavior, pricing, schedules, AI landing pages, Preview/Open actions and permissions are unchanged.
- Storefront Homepage Carousels list/create/edit/Trash now use compact cards; product visibility, ordering, company scope, Delete → Trash and permissions are unchanged.
- Smart Scans list/view/create/review now use the compact card language; AI configuration, private photo storage, all-or-nothing publishing and permissions are unchanged.
- Transaction Ledgers list/view now use the compact flat-row/phone-card language; the ledger is read-only and its amounts, references and note are unchanged.
- Supplier Orders list/view/create/edit now use the compact card language; deleting an order still returns stock or is refused when the pieces were sold.
- Goods Receipts list/view/create/edit now use the compact card language; deleting a receipt still returns stock or is refused when the goods were sold.
- Purchases list now uses the compact card language: four live KPIs, phase tabs, phone cards and a Restore-first Trash; the approved view/create wizard/edit form and money rules are unchanged.
- The Dashboard's **Purchases in progress** card counts purchases that have left Draft and are still walking the eight-step flow; its drilldown lists supplier, status, warehouse and amount.
- The import flow has eight steps after Draft: **China purchased → Factory pickup → China port shipped → Chittagong arrived → Chittagong unload / truck loading → On the way to warehouse → Warehouse unloaded → Received**. `draft` and `cancelled` remain outside the eight steps.
- The View Purchase page has **Move to :status** for the next step, an optional note, and a status history. Steps cannot be skipped. The pop-up (web and app) also has a **Date**: today to start with, an earlier day allowed, a later one refused (2026-12-26). It is stored in `purchase_status_transitions.happened_on` and used by the history, the shipment / container dates, the days at the port and the received day in reports; `php artisan test --filter=PurchaseStepDate`. A finished step in "Import progress" shows its date and opens a pop-up to correct the date and note (`PurchaseWorkflowService::correctStep()`, audit-logged; the app's three journey screens have the same through the `…/step-date` endpoints).
- Stock increases only when purchase status is `received`, and it is booked into the purchase's warehouse.
- Draft, in-progress and cancelled purchases do not affect product stock.
- Cancelling a received purchase removes related purchase stock movements.
- Cancelling is blocked if stock would become negative.
- Purchase can optionally update product cost price.
- Supplier balance is synced from received purchase due minus supplier payments.
- Order forms also choose a **Fulfillment warehouse** (default preselected); a sale takes stock from that warehouse only.

### Supplier Import (Alibaba / 1688 / Amazon)

Owner request 2026-11-10; Amazon/multi-site support 2026-11-12. **Purchases → New purchase → Import from supplier link** opens the hidden **Supplier imports** page.

- **Sources:** `config/supplier_import.php` is the allow-list: Alibaba, 1688 and Amazon (`amazon.com`, `.ae`, `.co.uk`, `.de`, `.in`), with each source's page/media domains. Add a marketplace there plus an extractor in `browser-extension/content.js`.
- **Pairing:** press **Pair browser extension** and enter the six-digit code in the Chrome/Edge/Firefox extension (`browser-extension/`). The code is one-time and expires in 10 minutes; only hashes are stored (`supplier_import_tokens`). The server URL is shown in the modal.
- **Capture:** the extension reads the Alibaba/1688/Amazon page the user has open (the 1688 browser-translated DOM is fine) and posts title, description, price, images, videos and best-effort variants to `POST /api/v1/purchase-import/items`. There is **no server-side scraping**. Amazon uses its own title/price/image/Twister adapter; MOQ is 1 and the marketplace currency is sent.
- **Review:** the page polls every 15 seconds. **Review & import** asks for product name, cost price, selling price (manual; marketplace price fills the cost), and purchase details. It previews the detected variations and has a **Create the detected variations** toggle; turning it off imports one simple product if the captured options are wrong.
- **Purchase or catalog only:** **Create a draft purchase too** is on by default. Turn it off for research/catalog: no purchase, supplier, quantity or warehouse is needed, and the product is saved **inactive** so it is not on the storefront until staff publish it.
- **Purchase result:** a **Draft purchase** plus a product with `status = coming_soon`, `is_preorder = true`, the chosen advance %, and `awaiting_purchase_id = purchase`. The product is visible as Upcoming/pre-order on the storefront.
- **Media:** `ImportSupplierMediaJob` downloads only allow-listed marketplace media hosts into company media. Every captured video is kept (first one also in `products.video_path`), compressed with FFmpeg (1280 px, H.264 CRF 28) — both production images install FFmpeg; otherwise the original is kept. The product page shows them in a read-only **Videos** tab.
- **CDN fallback:** before posting the capture, the extension fetches each image/video in the owner's browser and uploads it to `POST /api/v1/purchase-import/media`. The ERP keeps it privately (`supplier_import_media`) until **Review & import**, then the job copies it into product media instead of the CDN. A failed upload falls back to the original URL; discarding a capture deletes its private uploads.
- **On receipt:** the eight-step purchase flow books stock. Only when **Received** and stock > 0 does `PurchaseWorkflowService` turn the product to `available`, `is_preorder = false`.
- Extension install/use: `browser-extension/README.md`. Server contract: `docs/api/purchase-import-api.md`. The **Pair browser extension** popup on the Supplier imports page has the one-click **Download extension (.zip)** button (`admin.supplier-import.extension`); page headers no longer repeat it.

### China to BD Purchase Costing

The app includes dedicated China-to-Bangladesh wholesale purchase cost fields on the Purchase form.

Fixed optional purchase cost fields:

- Machine Purchase
- Inspection
- Freight to Ctg
- Duty
- C&F
- Misc
- Truck
- Load & Unload
- Spare Parts
- CAM
- Positive Feeder
- Cylinder

Important behavior:

- These fields are optional.
- They are purchase-level costs, not product dropdown items.
- They are included in `total_amount` and `due_amount`.
- They are stored directly on the `purchases` table.
- The `China to BD Costs` section is collapsible.

Custom purchase cost fields:

- The `China to BD Costs` section has an `Add new field` button.
- Clicking the button opens a modal/popup.
- The popup form accepts `Field Name` and `Amount`.
- Custom fields are stored in `purchases.custom_costs` as JSON.
- Custom costs are included in purchase total and due calculations.
- The `Custom Fields` block stays hidden until at least one custom field exists.
- Custom fields show on View Purchase.
- Purchase reports and CSV exports dynamically add custom cost columns based on labels used in the selected report date range.

Related files:

```text
app/Models/Purchase.php
app/Models/Warehouse.php
app/Models/ProductVariantWarehouseStock.php
app/Filament/Resources/Warehouses/WarehouseResource.php
app/Filament/Resources/Purchases/Schemas/PurchaseForm.php
app/Filament/Resources/Purchases/Schemas/PurchaseInfolist.php
app/Filament/Resources/Purchases/Tables/PurchasesTable.php
database/migrations/2026_06_07_010000_add_china_to_bd_costs_to_purchases_table.php
database/migrations/2026_06_07_020000_add_custom_costs_to_purchases_table.php
```

### Coming Soon Products

The app has placeholder products for future China-to-BD purchase-related items.

Placeholder product names:

- Machine Purchase
- Inspection
- Freight to Ctg
- Duty
- C&F
- Misc
- Truck
- Load & Unload
- Spare Parts
- CAM
- Positive Feeder
- Cylinder

Important behavior:

- They are created/ensured by `Product::ensureComingSoonPurchaseProducts()`.
- They use product status `coming_soon`.
- They are inactive so they do not appear in active product purchase dropdowns.
- Product page can show them with Coming Soon status.
- Dashboard can count Coming Soon products.

Related files:

```text
app/Models/Product.php
database/migrations/2026_06_07_000000_add_status_to_products_table.php
database/seeders/DatabaseSeeder.php
app/Filament/Resources/Products/
app/Filament/Widgets/BusinessOverview.php
```

### Sales

- Customers
- Orders
- Order Items
- Printable invoice page
- Customer Payments

Sales behavior:

- Orders are multi-product sales invoices.
- Order items store product, quantity, unit price, and subtotal.
- Order totals are calculated from items, discount, VAT, and paid amount.
- Confirmed/completed orders create grouped sale stock movements.
- Draft/cancelled orders do not affect stock.
- Customer current balance is opening balance plus confirmed/completed invoice due minus customer payments.
- Printable invoice route: `/admin/orders/{order}/print`
- Bulk printable invoice route: `/admin/orders/print-bulk?orders=1,2,3` — the Orders list's **Print invoices** bulk action opens this in one new tab for every selected order and auto-triggers `window.print()`; IDs outside the current company are silently dropped (relies on `Order`'s `CompanyScope`), and the route 404s if nothing valid remains. Both print routes share `resources/views/orders/partials/invoice-styles.blade.php` and `orders/partials/invoice.blade.php` — a shared `.invoice-page` wrapper adds `page-break-before: always` between orders on the bulk page and is a no-op on the single-order page.
- Downloadable company-aware PDF route: `/admin/orders/{order}/pdf`
- Company invoice settings and the normalized, database-unique invoice prefix are edited at `/admin/company-management/company-settings` after selecting that company from the top-bar switcher. The page always stays in the Company Management cluster's native Filament sub-navigation; in `All Companies` mode it shows a native select-company empty state instead of a writable form. With one company selected, it uses default form sections and pins the mounted company against cross-tab context drift. Legacy `/admin/company-settings` and `/admin/companies` entry URLs redirect to their cluster destinations.
- Print and PDF rendering use `$order->company`, not the currently selected company, so a permitted cross-company view cannot inherit the wrong branding or invoice contacts.
- Printable invoices hide zero-value discount, VAT, paid, and advance-style paid rows; paid amounts display as a negative deduction when greater than zero.
- The responsive stacked invoice layout is restricted to screen media. A4 printing keeps the desktop header, metadata, totals, contact strip, and courier-slip columns intact, and requests exact print colors for the gray rows and black due-amount bars.
- Printable invoice typography follows the compact reference hierarchy: 7.5pt-equivalent table/body/totals text, 9pt-equivalent supporting and thank-you text, 9–10.5pt customer/meta text, a 21pt-equivalent company title, and a smaller 7.5pt-equivalent courier-slip body. Product thumbnails are also reduced to 34px so item rows remain compact in physical prints.
- When a company logo is configured, the print view and downloadable PDF render that order company's light logo (falling back to its configured dark logo) in both the main header and courier-slip footer. Only the reference invoice's physical dimensions are followed: a left-aligned 90pt-by-48.7pt (31.8mm-by-17.2mm) main logo box and a 48pt-by-26.2pt (16.9mm-by-9.2mm) slip logo box, both preserving the uploaded logo's aspect ratio. The reference logo asset itself is never bundled or used. Upload the logo from the selected company's Company Settings; invoices never borrow another company's branding when their own logo is blank.
- Verify company invoice behavior with `php artisan test --compact tests/Feature/CompanySettingsTest.php tests/Feature/InvoiceDesignTest.php tests/Feature/OrderBulkPrintTest.php`.

Order detail page (`ViewOrder` / `OrderInfolist`) — metrics parity work added 2026-08-14:

- **Order view ledgers are collapsible cards, not tabs:** Payments History, Associated Costs, Extra shipments and Status History are mounted eagerly below the order (`ViewOrder::getRelationManagersContentComponent()`); each uses `OrderLedgerRelationManager` + `ledger-relation-manager.blade.php`. Filled ledgers open by default, empty ones stay collapsed. Both phone and desktop rows come from `resources/views/filament/orders/relation-cards/` as flat rows; CSS `.zz-ov-ledger*` in the admin `theme.css`. The phone bottom action bar is frozen and must not be changed.
- **New-order form uses the order view's card language:** Customer, Items, Totals and Payment are open cards with uppercase muted headings; Invoice details and Note are folds; a selected customer appears in a compact card with a copyable address. Section classes `zz-pv zz-pf-card` in `OrderForm`, view `form-customer-address`, CSS `.zz-pf-*` in the admin `theme.css` scoped to `.fi-resource-orders`. Fields, validation and saving rules are unchanged; the order view's phone bottom bar is frozen.
- **Payments History** — `OrderPayment` (`app/Models/OrderPayment.php`) is a per-order ledger (type, method, amount, note, received by, paid at), managed via `PaymentsRelationManager` on the order view page. `Order::paid_amount`/`due_amount` are derived from `SUM(order_payments.amount)` via `Order::recalculatePaidAmount()`, called from `OrderPayment`'s own `saved`/`deleted` hooks — the same forceFill+saveQuietly pattern `OrderWorkflowService::sync()` and `Customer::syncCurrentBalance()` already use. Creating an order still auto-seeds one `advance` payment row from the one-field "Paid Amount" input (`Order::booted()`'s `created` hook); after that, `OrderForm`'s `paid_amount` field is read-only (`readOnly(fn (string $operation) => $operation === 'edit')`) — corrections go through the ledger instead.
- **Associated Costs** — `OrderCost` (`app/Models/OrderCost.php`, heads: purchase/courier_delivery/cod/other) is a manual, itemized per-order cost ledger, managed via `CostsRelationManager`. Feeds `Order::profit()` = `total_amount` − per-line COGS (`OrderItem::unit_cost`) − `Order::totalCost()` (the ledger sum), shown on `OrderInfolist`'s Totals section next to a computed Total Weight figure (`sum(quantity × Product::weight_kg)`).
- `OrderInfolist` also shows the customer's type badge (`Customer::typeLabel()`), a click-to-WhatsApp phone link (same local-to-`88`-prefix normalization `QuotationsTable`'s "Share on WhatsApp" action uses), and each line item's `variant_label` and `Product::weight_kg`.
- **Activity feed** — `app/Services/OrderActivityFeedService.php` narrates the order's existing `AuditLog` rows (including its `OrderPayment`/`OrderCost` children) plus `latestCourierBooking.statusLogs` into short sentences on a new Activity section. `AuditLogService::record()` takes an arbitrary action string with no schema change, so `ViewOrder::mount()` now logs `'viewed'` (deduped 5 minutes per user per order via cache) and both `orders.print`/`orders.print.bulk` routes log `'printed'`.
- **Previous/Next** — two header icon-button actions on `ViewOrder` resolve the id-adjacent `Order` (company-scoped) and link to it.
- New models follow the standard `BelongsToCompany`/`CompanyScope` contract and are registered in `MultiCompanyIsolationTest`. Verify with `php artisan test tests/Feature/OrderLedgersTest.php`.

- **Customer credit (2026-12-17):** money paid above an order's total stays with the customer as credit (`customer_credit_entries`, `CustomerCreditService`); the customer page shows it, the invoice says "Kept as customer credit", and staff use it on another order with "Pay from customer credit" (Payments History method "Customer credit", no money account). Reseller orders keep their own deposit instead.
- **Website payments (2026-12-17):** a gateway payment is entered in the order's Payments History and alerts the staff ("Payment received online"); a manual Send Money / merchant QR / bank payment is verified by a person on Storefront Payments, who enters the amount and the account, and it goes into the Payments History. `orders:record-online-payments` repairs / lists older ones.

### Accounts and Ledger

- Accounts
- Customer Payments
- Supplier Payments
- Expense Categories
- Expenses
- Transaction Ledger

Accounts are part of the Finance cluster. Their canonical route is `/admin/finance/accounts`; the former `/admin/accounts` entry redirects there. Expenses and the hidden Expense Categories/Transaction Ledger support pages also use the `/admin/finance/...` route prefix.

Money behavior:

- Account balance = opening balance + ledger inflow - ledger outflow.
- Customer payments create ledger entries with direction `in`.
- Supplier payments create ledger entries with direction `out`.
- Expenses create ledger entries with direction `out`.
- Expenses admin list/view/create/edit/Trash now use the shared compact card language; the live category-summary cards, money rules and permissions are unchanged. Review captures: `docs/design/expenses-pilot/`.
- Expense Number is generated automatically by the `Expense` model, is hidden on create/edit forms, and cannot be changed after creation.
- Overpayments are blocked.
- Supplier payments and expenses are blocked if account balance would become negative.
- Transaction Ledger is intended as read-only history.

### Permanent Finance Accounts

- The Accounts UI no longer exposes Opening Balance. New manually created accounts start from the database default of zero, and `Current Balance` is presented simply as `Balance`.
- Every company automatically owns three permanent, read-only system accounts:
  - `Inventory Value` (`inventory`) = current non-variant product stock × cost price, plus active variant stock × variant cost price (falling back to the parent product cost). With all companies shown, a shared stock pool is counted once, at its source product's cost price (else its first member's); a single company's figure counts the full pool stock.
  - `Customer Due` (`customer_due`) = the total of all positive customer current balances for that company.
  - `New Shipment` (`shipment`) = the total value of distinct purchases linked to planned/booked/shipped/in-transit/customs shipments. Received and cancelled shipments are excluded.
- System account balances are calculated live from company data; they are not ledger-operated cash/bank accounts.
- In `All Companies` mode, the Accounts list displays one aggregated set of the three permanent accounts instead of repeating one set per company. Selecting a specific company returns to that company's three rows and company-specific live balances.
- System accounts cannot be edited, deleted, bulk-selected, or selected in Voucher, Fund Transfer, Customer Payment, Supplier Payment, Expense, or legacy Fund Source account fields.
- The system-only `inventory`, `customer_due`, and `shipment` types are displayed in the Accounts list but are not offered on the New Account form.

Important files:

```text
app/Models/Account.php
app/Services/AccountBalanceService.php
app/Filament/Resources/Accounts/
database/migrations/2026_07_30_000000_add_permanent_system_accounts.php
tests/Feature/PermanentSystemAccountsTest.php
tests/Feature/StockPoolTest.php
```

### Vouchers and Fund Transfers

- Canonical Vouchers route: `/admin/finance/vouchers`.
- Voucher forms select an `Account` directly for every transaction type, including inventory purchases.
- Fund Source is retained only as legacy data compatibility; it has no admin navigation or registered Filament page.
- Voucher Type offers Credit Voucher, Debit Voucher, and Fund Transfer on the create form.
- Credit Voucher uses a focused receipt form only: Receiving Account, Amount, Confirmed Via, Transaction / Reference ID, optional Order Invoices, Customer Account, and Notes & Attachments.
- Customer Account is optional for a Credit Voucher. If neither Customer Account nor Order Invoice is selected, approval records a direct account inflow without creating a Customer Payment.
- Order Invoices is an optional searchable multi-select. It searches customer name, customer phone, invoice number, and numeric invoice ID.
- When a customer is selected, invoice search results are limited to that customer. Server-side validation rejects mixed-customer invoices and invoices belonging to anyone other than the selected customer; when Customer Account is blank, the selected invoices supply the customer automatically.
- Credit Voucher invoice associations are stored in `order_voucher`; the legacy `vouchers.order_id` retains the first selected invoice for backward compatibility.
- On Debit Voucher, selecting `Inventory Purchase` uses the field order `Transaction Type → Purchase Number → Account → Amount`. Purchase Number is searchable: opening it lists only the latest 5 `draft` purchases, while search can find older draft purchase numbers. `received` (completed) and `cancelled` purchases are excluded in both the UI and server-side submission validation.
- Voucher forms do not expose a Payment Method field; downstream payment records continue to use the existing `other` fallback when no legacy method value is present.
- On Debit Voucher, selecting `Refund` requires a searchable Order Invoice. Only confirmed/completed invoices are eligible; search supports customer name, customer phone, invoice number, and numeric invoice ID. The selected invoice also supplies the voucher's customer reference.
- Voucher forms expose one `Notes` field backed by the existing `purpose` column. The redundant `remarks` field is no longer shown on Voucher or Fund Transfer forms; legacy stored remarks remain untouched.
- Voucher form fields do not display helper/instruction text beneath the controls.
- Selecting Fund Transfer shows `From Account`, `To Account`, and `Transaction Cost` in the same Voucher section; transaction-specific voucher fields, including the Debit Refund `Order Invoice`, are hidden and not required.
- Submitting that form creates a pending `FundTransfer`, not an invalid third value in the persisted credit/debit voucher enum.
- Fund Transfers appear as the owner-approved folded ledger below the Vouchers list: a live pending/month summary when closed and compact rows when opened. It is not a table.
- Authorized users create transfers from the Voucher form and approve or reject them from the fold; the **New transfer** button opens the voucher form with Fund Transfer already selected (`?type=fund_transfer`).
- `?ftStatus=pending|approved|rejected` opens the fold filtered, for the existing summary-card drilldown links.
- On approval, the destination receives the transfer amount. The source is debited by the transfer amount plus `transaction_cost`; a non-zero cost creates a separate `fund_transfer_cost` ledger entry for audit visibility.
- Existing transfers remain compatible because `transaction_cost` defaults to `0.00`.
- The former standalone Fund Transfer resource has no registered Filament page.

Important files:

```text
app/Filament/Resources/Vouchers/VoucherResource.php
app/Filament/Resources/Vouchers/Pages/ListVouchers.php
app/Filament/Resources/Vouchers/Widgets/FundTransfersWidget.php
app/Filament/Resources/Accounts/AccountResource.php
app/Services/VoucherService.php
app/Services/FundTransferService.php
app/Http/Controllers/Admin/LegacyAdminClusterRedirectController.php
database/migrations/2026_07_29_000000_add_transaction_cost_to_fund_transfers_table.php
database/migrations/2026_07_29_010000_create_order_voucher_table.php
```

Verification:

```bash
php artisan test --filter=AdminNavigationClustersTest
php artisan test --filter=AccountingRulesTest
php artisan test --filter=VoucherWorkflowTest
```

### Reports and Dashboard

Dashboard widget:

- Today Sales
- Today Purchases
- Customer Payments
- Supplier Payments
- Today Expenses
- Customer Due
- Supplier Payable
- Account Balance
- Low Stock Items
- Coming Soon Products

Reports page (redesigned 2026-12-24):

```text
app/Filament/Pages/Reports.php
resources/views/filament/pages/reports.blade.php
app/Reports/            (ReportDefinition, ReportColumn, ReportMetric, ReportChart, ReportBreakdown, ReportFilters,
                         DatePresets, ReportRegistry, ReportSections, Definitions/*, Figures/*)
app/Livewire/Reports/ReportChartWidget.php
app/Support/DivisionResolver.php       (division and district from the delivery address)
app/Services/ReportService.php          (dashboard queries and the shared sales/purchase/expense queries)
app/Services/ReportExportService.php   (CSV, Excel, PDF and print data)
resources/views/reports/{pdf,print}.blade.php
```

The product view page also shows the Product report of that product (`app/Filament/Resources/Products/Widgets/ProductReportPanel.php`): cards, charts, latest 10 orders, the purchases it came in on and who bought it, for all time or a quick period, with the same PDF / Excel / CSV files. It draws with `app/Reports/ReportSections.php`, which the Reports page uses too.

Each report is one `ReportDefinition` class listed in `ReportRegistry`. The screen, CSV (UTF-8 BOM), Excel (openspout, with a second sheet for the grouped tables), PDF (mPDF) and the printable page all read the same definition, so they cannot differ. To add a report: write the definition, add it to `ReportRegistry`, add its labels to `lang/en.json` and `lang/bn.json` (column and card names must be unique within a report).

A definition gives columns and rows, and may add: `metrics()` (cards, one of them the lead figure), `charts()`, `breakdowns()` (grouped tables), `summary()` (profit and loss, or a supplier's account), `views()` (tabs over the list), a product or supplier that must be picked, or an "as of" date. A period is chosen with quick buttons (today, yesterday, last 3 / 7 / 30 days, this month, last month, this year) or two dates.

Available reports (`report_type`):

- Overview: `summary` (sales, costs, profit or loss, orders, purchases, money in and out, what is owed and in stock)
- Sales: `sales`, `product` (one product: units, sales, profit, buyers, purchases), `product-sales`, `profit`, `customer-dues`
- Purchasing: `purchases`, `supplier-dues`
- Inventory: `stock`, `low-stock`
- Accounts: `expenses`, `ledger`
- Suppliers: `supplier-account` (one supplier, as of a date, with the account block), `supplier-accounts` (all suppliers)

Who sees what: cost and profit figures need the "See cost price" permission (the `profit` report needs it to open), purchasing and supplier reports need the Purchasing permission, and the export buttons need `reports.export`. The Blade view keeps no page-local CSS; styling is in the Filament theme.

How to verify: `php artisan test --filter='Report'`, then open Reports, pick a report and a quick date button, and press PDF.

Purchase report special behavior:

- Shows China to BD cost total and Landed Cost Total.
- Dynamically shows custom cost field labels as columns.
- CSV/Excel include the fixed China-to-BD cost columns.

Export routes:

```text
GET /admin/reports/export/{type}        CSV
GET /admin/reports/export/{type}/xlsx   Excel
GET /admin/reports/export/{type}/pdf    PDF
GET /admin/reports/print/{type}         printable page (?print=1 opens the print dialog)
```

All four check `reports.export` and write a `report_exported` audit row. Query string: `date_from`, `date_to` (for "as of" reports only `date_to`), `supplier_id`.

### Supplier Account

Full description in `docs/supplier-account.md`. In short: Goods Receipts (received / short / damage / buy price / cartons), Supplier Orders (goods a supplier gives his own customers from our stock, with the advance he collected), Account Entries, expenses and supplier payments tied to a supplier, and the Supplier Account report that works out `value received - goods taken - customer advance - (cash + shipping + ad cost)`. Key files: `app/Services/SupplierAccountService.php`, `PurchaseReceiptService.php`, `SupplierOrderService.php`, `SupplierWorkbookImportService.php`; models `PurchaseReceipt(Item)`, `SupplierOrder(Item)`, `SupplierAccountAdjustment`.

### Users, Roles, Permissions, Audit

Roles:

- `super_admin`
- `manager`
- `sales_staff`
- `inventory_staff`
- `accountant`

Permission behavior:

- Super Admin has full access.
- Manager can work with sales, purchasing, inventory, accounts, and reports.
- Sales Staff can work with sales, view inventory, and view reports but cannot export reports.
- Inventory Staff can work with inventory, view purchasing, and view reports.
- Accountant can work with accounts, view sales/purchasing, and export reports.
- Inactive users cannot access the admin panel.
- User and Audit Log resources are restricted to Super Admin.

Audit behavior:

- Core model create/update/delete events create audit log entries.
- Audit logs store user, action, model type, model id, changed values, IP address, and user agent.
- Sensitive user fields are not stored in audit payloads.

### Lead/CRM Module

#### WhatsApp sales list (2026-12-24)

- **CRM → WhatsApp sales list** (`/admin/crm/whatsapp-sales-list`) turns the chats of every WhatsApp channel (Cloud API, Business app, QR-linked) into a list of whom to call: one row per customer number with who wrote last, orders, last order date and when they were last contacted. Tabs: all, waiting for our reply, never ordered, old buyers (no order for 30-365 days, 90 by default) and contacted; filters behind the filter button for how recent the last message is, for words in the customer's messages and to include people already contacted. A row opens the inbox; Call, WhatsApp and Mark contacted are under ⋯.
- Rules: numbers are compared by their last 10 digits; cancelled, returned and refunded orders do not count; opted-out leads and customers (also in Trash) and chats with no phone number are left out; Messenger chats are not listed. "Mark contacted" uses the same `chase_marks` as CRM → To chase; a marked person comes back only when they write again.
- Nothing is sent from the page and the chat archive is not changed (`docs/whatsapp-web-rules.md`). `crm.view` opens it; `crm.manage` marks people and downloads the CSV (numbers with country code).
- Code: `app/Services/Crm/ChatSalesListService.php`, `app/Filament/Pages/WhatsAppSalesList.php`, phone card `resources/views/filament/whats-app-sales-list/card.blade.php`. Tests: `WhatsAppSalesListTest`.

#### Sales automation implementation (2026-09-10)

- Image/echo verification (2026-09-12): **92 tests / 370 assertions passed** across `CrmSalesAutomationTest`, `AiAutoReplyTest`, `ConversationIngestTest`, `MetaMessagingReliabilityTest` and `IntegrationsPageTest`. Coverage includes captionless private image input, Anthropic/OpenAI payload shapes, duplicate Business Suite echoes, and an own-send echo arriving before the API response. Pint and scoped diff checks passed. Real Meta subscription permissions, incoming echo delivery and model recognition quality still require a configured live channel/model.
- Enabling vision in the dashboard raises the visible per-run token budget to at least 30,000 before Save, leaving it editable. This gives the default Bengali playbook plus image input enough request allowance; daily cost/run ceilings still apply. Images remain disabled until explicitly enabled for a vision-capable provider/model.
- **Record names (2026-12-26):** a new resource returns `__()` names from `getModelLabel()` and `getPluralModelLabel()`, and a relation manager returns `__()` from `getTitle()`; other tables take the translated model name, so add that word and its plural to both language files. `RecordNamesBanglaTest` enforces it.
- **Integrations page (2026-12-26):** opens as one card per service (On/Off); `?service=` opens that service's settings, where the Save button is. So a path such as "Settings → Integrations → AI Integration" now means the AI card.
- **Long settings forms (2026-12-27):** Reseller Settings and Company Settings group their sections in tabs (`zz-form-tabs`, as the product form does). A new setting goes into the section it belongs to inside one of those tabs.
- **Images and Business Suite replies (2026-09-12):** enable **Settings → Integrations → Auto Messaging → Read customer images (vision)** only with a model supporting image input. `DownloadConversationMediaJob` queues AI after an inbound image is stored; `AiImageInput` reads company-private storage (no arbitrary remote URLs), accepts JPEG/PNG/WebP up to 8 MB and 20 MP, resizes to a 1024 px long edge, and supplies the most recent image within conversation context. `AiLlmClient` sends Anthropic image blocks or OpenAI-compatible data-URL blocks. Unsupported/unavailable images request a written product name; prices and stock still use verified tools. Image token reservations allow 4096 tokens per normalized image, with actual provider usage replacing estimates. No live model-quality guarantee is implied by mocked tests.
- Messenger echoes are ingested by `StoreIncomingMessageJob` only for the matching Page and recipient, stored as outgoing `generated_by=page`, and shown as **Page / Business Suite**. Duplicate message IDs are ignored; `crm-message:<local ID>` metadata correlates our own send before the HTTP response so it is not mistaken for staff takeover. New external replies pause AI until 24 hours after their timestamp. Attachments use the existing private media downloader. In **CRM → Chat Channels**, run **Test & Subscribe** for the Messenger channel; the Page subscription includes `message_echoes` and retains existing subscribed fields. Also enable the corresponding Page webhook fields in Meta App configuration. This synchronizes newly delivered echo events, not historical Business Suite messages. Existing token permissions and a running queue worker are required; no real Page settings are changed by tests.
- Profile-name/order-clarification verification (2026-09-12): Inbox/ingestion/AI regression suite passed **70 tests / 269 assertions**; after adding the existing-product-context test, `CrmSalesAutomationTest` passed again (**25 tests / 60 assertions**). Pint, PHP syntax and scoped diff checks passed. Meta and LLM calls were mocked; live profile retrieval still depends on channel permissions. Deploy code and restart workers; an already paused conversation stays paused until staff explicitly resume AI.
- Inbox profile names: `Conversation::profileDisplayName()` hides generated contact-ID/phone placeholders in chat titles. `RefreshMessengerProfileJob` resolves Messenger first/last names through the channel token on inbound messages and opening a nameless conversation; failed lookups are throttled for one hour and do not stop replies. Existing generated lead names are repaired when a profile is found. Meta must permit profile access; otherwise the UI shows `নাম পাওয়া যায়নি`, never an invented profile name. `AiReplyService` directly answers a generic Bengali order request with a product-name/photo clarification only when prior incoming context has no product information. Staff pause, handoff state, review mode and delivery guards still apply. Verify `CrmSalesAutomationTest`, `ConversationIngestTest`, `InboxPageTest`, `InboxSmoothnessTest`, and `AiAutoReplyTest`.
- Guideline-editor verification (2026-09-10): **65 tests / 269 assertions passed** across `IntegrationsPageTest`, `AiSettingsServiceTest`, `CrmSalesAutomationTest` and `AiAutoReplyTest`; native editor rendering/save/reload, company/tool isolation, default/blank behavior and outbound prompt wiring are covered. Pint and scoped diff checks passed. Provider requests were mocked; no live-model or browser interaction test was performed.
- **Visual conversation-guideline editor:** open **Settings → Integrations → AI Integration → Auto Messaging**, edit **সেলস এজেন্টের কথাবার্তার নির্দেশনা**, then press **Save changes**. Native Filament Markdown controls support headings, lists, tables and emphasis. **ডিফল্ট লেখা ফিরিয়ে আনুন** restores the supplied playbook in the editor; Save changes persists it. Existing AI-management permissions apply. Each company stores its own `settings.ai_tools.messaging.sales_guidelines`; other AI tools are unaffected. Empty text intentionally disables the extra playbook; omitted fields preserve saved guidance. Defaults live in `resources/ai/sales-agent-guidelines.bn.md`. `AiSettingsService`, `Integrations` and `AiReplyService::systemPrompt()` connect default, editing, persistence and runtime use. This controls model guidance within the structured reply contract; it does not add photo recognition, override handoffs, translate saved FAQ answers, or replace fixed server-rendered facts. Examples must never be treated as actual prices, delivery promises or confirmed orders. No new migration is required for this editor. Verify persistence/reload, company isolation and prompt wiring with `IntegrationsPageTest`, `AiSettingsServiceTest`, `CrmSalesAutomationTest` and `AiAutoReplyTest`.
- **Wholesale chat flow (2026-12-23):** the agent reads a product's **MOQ** (`lookup_product` returns `moq`; reply key `moq:<id>` renders the condition in Bangla, Banglish or English) and `create_order_link` makes no link below it (no quantity named: the link starts at the MOQ). **Proactive follow-up questions** adds the combined question "which product and how many pieces" (`SalesReplyRenderer::PROMPTS['product_quantity']`). **Send product photos on WhatsApp** (`whatsapp_product_photos_enabled`, off by default) sends up to 4 captioned product photos after an answer that names products, on Cloud API / Coexistence numbers. QR-linked numbers get no AI reply (`docs/whatsapp-web-rules.md`). Verify with `php artisan test --filter=AiWholesaleFlowTest`.
- Verification on 2026-09-10: the 13-file CRM regression suite below passed **143 tests / 596 assertions**. After final formatting and stopping tool execution on handoff, the AI/automation subset passed again (**37 tests / 100 assertions**). Laravel Pint and scoped `git diff --check` completed successfully. Native Filament reports were rendered through Livewire tests; no live provider calls or production migrations were run.
- Bengali/Banglish behavior: `AiReplyService::systemPrompt()` recognizes colloquial spellings such as `tumi kmn aso`, `daam koto`, `ase naki`, and `nibo`; the model selects `language` (`bn`, `banglish`, `en`) and `product_detail` (`price`, `stock`, `both`). `SalesReplyRenderer` has short native Bengali/Banglish/English prompts and a recent-message language fallback. Price-only replies omit stock; availability-only replies omit price. Rendered facts suppress appended clarification prompts. No automatic introduction, unsolicited pitch, follow-up question or qualification interview; disclose AI identity when explicitly asked. Approved FAQ answers remain verbatim, so maintain concise FAQ copy in the intended customer language. Automated tests cover output constraints and prompt wiring; live dialect understanding still depends on the configured model.
- New native Filament pages: **CRM → Sales Automation** (`/admin/crm/sales-automation`) shows AI runs, evidence, review suggestions and 30-day sales metrics; **CRM → Sales Follow-ups** (`/admin/crm/sales-follow-ups`) shows triggers, due dates, outcomes and staff cancellation. Both require `crm.view`; mutation/composer actions require `crm.manage`. Run **Use AI suggestion** in Inbox (the header button shows only while a draft is waiting) to copy it into the normal editable composer; staff still press Send.
- Settings → Integrations → AI Integration → Auto Messaging configures review mode, daily run limit, per-run token budget, optional daily estimated USD ceiling and provider token rates. Rates are entered by the administrator; unknown costs are not reported as zero. Budget reservations serialize on the company row; request bounds include output allowance, each run has a 40-second inference deadline, and AI jobs have a 70-second worker timeout (queue retry/visibility must exceed this). HTTP failures retain conservative usage estimates. Model self-reported confidence cannot authorize factual prose.
- `SalesReplyRenderer` accepts only tool-derived evidence keys or a fixed clarification prompt. Current company product/variant prices, stock, FAQs, delivery fees and checkout URLs are rendered from records; model-authored price/stock/URL prose is never sent. FAQ text remains administrator-maintained content and is not automatically translated. The legacy free-text `submit_reply.answer` contract is replaced by `reply_keys` plus optional `prompt_key`.
- `SalesQualificationService` stores exact incoming message IDs/quotes for product interest, variant preference, quantity, budget, area, purchase timeframe and language. It derives a summary and completion score (15 points per populated field, capped at 100; warm ≥30, hot ≥75). This is qualification completeness, not a purchase probability. Staff can override temperature and lock their selection. Unassigned hot leads notify staff. Three recent linked-customer order statuses are included as context; private staff notes and failed outbound messages are excluded.
- AI checkout uses `SalesCartService` to validate active company product/variant, quantity, current price and stock; repeated identical live carts reuse a link. `create_quotation` creates a draft only and hands off to staff. Chat-link and quotation conversion lock/recheck their source rows inside transactions. Stock reservation still occurs through the existing order workflow; creating a draft does not reserve stock.
- `SalesFollowUpService` schedules one follow-up per sent AI checkout link, opened checkout link or sent lead quotation. **Disabled by default.** Configure an approved WhatsApp template accepting one customer-name body parameter and its language, then enable sales follow-ups. The scheduler runs `crm:process-sales-follow-ups` every five minutes. Delivery rechecks company/channel, opt-out, staff ownership, customer reply, source completion/expiry and recent purchase; at most one follow-up per conversation per day. Active staff presence defers it. Review mode hands off; unknown provider outcomes are recorded for manual reconciliation and never automatically retried. Existing `crm:send-follow-up-reminders` retains staff reminder behavior and now respects contact opt-out for customer delivery.
- `ContactSuppressionService` normalizes Bangladesh local/international phone formats and checks lead/customer suppression at send time. Broadcast delivery uses atomic recipient claims and bounded job slices; a `sending` recipient after a crashed transport requires reconciliation before any resend.
- Apply migration `database/migrations/2026_09_09_160000_add_crm_sales_automation.php` through the normal deployment migration step. It adds qualification fields plus `crm_ai_runs` and `crm_sales_follow_ups`. Restart queue workers after deployment. No provider credentials, production migration, or real customer messaging is performed by the implementation tests.
- Verify with `php artisan test --compact tests/Feature/CrmSalesAutomationTest.php tests/Feature/AiAutoReplyTest.php tests/Feature/AiSettingsServiceTest.php tests/Feature/IntegrationsPageTest.php tests/Feature/LeadConversionTest.php tests/Feature/ChatOrderLinkTest.php tests/Feature/BroadcastTest.php tests/Feature/LeadFollowUpReminderTest.php tests/Feature/InboxPageTest.php tests/Feature/InboxSmoothnessTest.php tests/Feature/MetaMessagingReliabilityTest.php tests/Feature/ConversationIngestTest.php tests/Feature/QuotationTest.php`. Live model quality, production database concurrency, provider-specific template approval and revenue lift need a production-like pilot; fixture tests are not evidence of those outcomes.

Tracks business inquiries (Facebook/WhatsApp/phone/walk-in) and converts them to customers and orders.

Flow:

- `Lead` (status: new → contacted → quoted → won/lost) with follow-up activities (`LeadActivity`).
- `Quotation` (+ `QuotationItem`) with auto QT-number (`GeneratesSequentialNumber`), reactive item repeater, auto total recalculation.
- Public, unauthenticated quotation page: `GET /quotation/{quotationNumber}` (`quotation.public`) with a WhatsApp share action in the admin table.
- `LeadConversionService` (`app/Services/Crm/`) converts Lead → Customer (phone-deduplicated, idempotent) and accepted Quotation → draft Order (`source = crm`); stock/totals/balances flow through the existing Order lifecycle.
- `quotations:mark-expired` runs daily at 00:30 to expire past-`valid_until` sent quotations.
- All three company-owned models (`Lead`, `Quotation`, `QuotationItem`) use `BelongsToCompany` and are covered by `MultiCompanyIsolationTest`.

Admin resources live under the "CRM" navigation group: `app/Filament/Resources/Leads/`, `app/Filament/Resources/Quotations/`. Quotations now uses the shared compact list language (four KPIs, real-status tabs, two-line rows, phone cards, Edit + workflow menu), a card/fold create/edit form with sticky save, and the same list layer on Trash; the public quotation link is unchanged.

Conversation Inbox and chat-to-order:

- `ConversationChannel` is the company-owned source of truth for WhatsApp Cloud API / Messenger credentials. Its encrypted `access_token`/`app_secret`, Phone Number ID or Page ID, separate WABA ID, callback verification, WABA subscription, last connection test/webhook/inbound/outbound times, and sanitized latest error are managed from **CRM → Chat Channels**. An existing channel cannot be reassigned to another company because its conversations and credentials are tenant-bound. Storefront WhatsApp reminders should select the same active company channel; the older storefront token/Phone Number ID fields remain only as a migration-safe fallback.
- Meta Graph calls use `MetaGraphService` (`app/Services/Meta/`) and `META_GRAPH_API_VERSION` (currently `v25.0`). Access tokens are bearer headers, never query parameters or diagnostic payloads. Non-idempotent message sends are not automatically retried; media downloads accept HTTPS Meta CDN hosts only and enforce `META_MAX_MEDIA_BYTES`. Outbound root-relative catalog images are expanded with the public `APP_URL`; loopback/private-IP media is omitted with a text-only fallback so Meta never receives an unusable local URL.
- Webhook endpoint `GET|POST /webhooks/meta` (`MetaWebhookController`) accepts Meta's dotted handshake parameters and verifies `X-Hub-Signature-256` against the exact raw bytes. Every WhatsApp entry/change is routed by Phone Number ID plus WABA ID (Messenger by Page ID) to its own company. The core incoming message/status, dedupe, unread count, and channel timestamps are persisted synchronously before returning `200`; media copying, AI follow-ups, and read receipts are placed on the durable queue after core persistence and run with their own company context.
- Outgoing replies via `ConversationMessengerService` are archived as `sending` before Meta is called, then become `sent` or a persistent, sanitized `failed` bubble that staff can retry atomically. `sent → delivered → read/played` updates do not regress. WhatsApp free-form messages are blocked outside the 24-hour customer-service window (72 hours for CTWA); manual/phone activity remains internal-only.
- `MarkConversationReadJob` queues WhatsApp read receipts so opening a chat never waits on Meta. Incoming media is copied from Meta's expiring CDN into company-private storage by `DownloadConversationMediaJob`; declared and transferred sizes are capped before a large response can exhaust the worker.
- Filament **Inbox** (`app/Filament/Pages/Inbox.php` and `resources/views/filament/pages/inbox.blade.php`) uses a native Filament channel dropdown on the right side of the page header, URL-backed search (contact fields **and** message bodies)/status/unread/assignment filters, a chat-style "Load more conversations" expanding list (30 per step, up to 300), newest-50 chronological message loading, and repeated bottom synchronization after chat open, reload/navigation, layout changes, and lazy media so the latest bubble stays visible. The header holds the channel menu, the AI suggestion while one is waiting, and the test-chat mark under **More actions**; the list filters open from the funnel beside the search; company names show only when no single company is selected; channel health is closed while healthy. The list has no header card: above it are the search, the filters and the new-conversation button, then chip buttons that filter by **All**, **Unread** or one label at a time (`Inbox::showChats()`, `ChatLabelService::choices()`); the chip that is on shows how many chats match. Below `xl` an open chat has a one-line header and a **⋮** window (`inbox-chat-tools`) with status, assignment, AI or team, labels, contact and channel health; below `lg` the chat pane is fixed over the page down to the bottom bar, the writing box is one row (**+** for order link, quick reply and internal note), and a chat that cannot be answered here shows one short line with a **WhatsApp** button that opens the phone's own app (never after an opt-out). Inbox-only density rules in `resources/css/filament/admin/theme.css` reduce the page/header gap and section, callout, and fieldset padding to 5px without changing other admin pages; the thread fills the available viewport height at every breakpoint, its message log flexes and scrolls independently, and the composer stays bottom-aligned. An empty thread centers its Filament empty state vertically in the chat area, while threads containing messages remain bottom-aligned. The composer starts at one 40px line and auto-grows with its content (up to ~8 lines, then scrolls internally), resetting on conversation switch or send; internal-note submission is a primary-color icon-only control with an accessible label. The desktop Conversations pane persists its expanded/collapsed preference; collapsed mode follows Filament's sidebar pattern with customer profile icon buttons and unread badges while the thread flexibly fills the released width. It also provides preserved scroll when loading history, contained anywhere-wrapping bubbles, compact clickable product thumbnails, reply/internal-note modes, failed-message retry, product order links, assignment/status/AI controls, company-aware currency/timezone, channel health, and a responsive list/thread/details layout. It polls only while visible, and the poll's human-present renewal write is throttled to once every 10 seconds (explicit selections still mark presence immediately). Super Admin, Manager, and Sales Staff can use it; Inventory Staff and Accountant cannot read private CRM conversations. Custom roles use `crm.view` and `crm.manage`. Verify the layout at 375px, 768px, 1024px, and 1440px, then run `php artisan test --compact tests/Feature/InboxPageTest.php tests/Feature/InboxSmoothnessTest.php` and `npm run build`; the Android Capacitor shell (`android/app/src/main/AndroidManifest.xml`) declares `windowSoftInputMode="adjustResize"` so the soft keyboard resizes the viewport and the composer stays visible.
- Chat order links: `ChatOrderLink` token links (`GET|POST /o/{token}`, throttled + honeypot, 7-day default expiry). Submission creates a draft Order (`source = chat`) through the existing lifecycle, converts Lead → Customer, locks the link, and archives a confirmation message to the thread.

WhatsApp Business App connection (Meta Coexistence, `connection_type = 'coexistence'`):

- Lets the owner's real, already-in-use WhatsApp Business App number run the phone app *and* this Cloud API integration on the same number at once — the phone app keeps working, and the Inbox gains the same replies plus up to ~180 days of synced 1:1 chat history and contacts. Connected once from **CRM → Connect WhatsApp App** (super admin only): save the Meta App ID/Secret/Embedded Signup Configuration ID/verify token there first, then "Connect via WhatsApp Business App" opens Meta's Embedded Signup popup (Facebook JS SDK). `EmbeddedSignupSettingsService` stores the app credentials the same encrypted-per-company way as `AiSettingsService`; `EmbeddedSignupService::complete()` exchanges the popup's short-lived code for a long-lived token (`MetaGraphService::exchangeEmbeddedSignupCode()`) and creates/updates the `ConversationChannel` row.
- Reuses the existing Cloud API pipeline entirely — same `/webhooks/meta` URL, same `ConversationChannel`/`Conversation`/`ConversationMessage` models, same `ConversationMessengerService` outbound path. Only three extra webhook `field` values are new, all routed by `MetaWebhookController`/`StoreIncomingMessageJob` alongside the standard `messages` field: `smb_app_state_sync` (contacts, sent after the ERP asks for them — matched/linked to a `Customer`/`Lead` by phone, same rule as live inbound messages), `history` (past messages, sent after the ERP asks; queued to `ImportConversationHistoryJob`, which reads who sent each message from the business's own number since a full backfill can be large and arrives over several webhook deliveries — idempotent via the same `external_message_id` dedupe, does not bump unread counts or trigger AI replies), and `smb_message_echoes` (live copies of messages the owner sends from the phone app, archived as outgoing with `generated_by = 'phone_app'` and shown with a phone icon in the Inbox).
- How the popup finishes (Meta docs, checked 2026-12-23): `FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING` carries only the WABA ID, so the number is read from the WABA (`MetaGraphService::businessAppPhoneNumber()`). The number is not sent to `/register`. After the webhook subscription, `EmbeddedSignupService::syncBusinessAppData()` calls `POST /<PHONE_NUMBER_ID>/smb_app_data` for `smb_app_state_sync`, then `history`; Meta accepts each once, within 24 hours, and a sync missed past the 24 hours means disconnecting the number in the phone app and connecting again. The page sends no Embedded Signup `version` (Meta serves v4). Meta side: a Tech Provider or Solution Partner app, and the webhook fields `messages`, `history`, `smb_app_state_sync`, `smb_message_echoes`.
- Retry and diagnosis (2026-12-25): what Meta accepted is kept in `conversation_channels.business_app_sync` (reset on each new onboarding, saved before the webhook subscription). The page lists these numbers under **Connected numbers** with history progress and **Request sync** (only what is missing, 24 hours). A closed or failed popup is shown to the super admin and logged (`reportSignupProblem`). On a WABA with several numbers, one not connected here yet is looked at first.
- Not built: catalog/product message sending (would need a new Facebook Commerce Catalog integration — none exists in this codebase) and general document/video attachment sending beyond what Coexistence needs. Both are deferred to a future decision.

WhatsApp Cloud setup and recovery checklist:

1. In **CRM → Chat Channels**, enter the correct company, Phone Number ID, WABA ID, Meta App Secret, shared webhook verify token, and a permanent System User access token with `whatsapp_business_messaging` and `whatsapp_business_management`.
2. In Meta, set the displayed HTTPS callback URL, complete **Verify and Save**, enable the WhatsApp `messages` webhook field, and keep the app in Live mode. Callback verification and WABA app subscription are separate requirements.
3. Save the ERP channel, then run **Test & Subscribe**. Callback verification plus a successful `/{WABA-ID}/subscribed_apps` POST shows `Configured`; only a real received customer message shows `Inbound confirmed`. Meta does not expose an API that proves the dashboard's `messages` checkbox, so that item still needs manual confirmation.
4. Send a real customer message and confirm **Last Webhook** and **Last Inbound** update before troubleshooting the Inbox. A valid callback with neither timestamp usually means the WABA/app or `messages` field is not subscribed; a webhook timestamp without an inbound timestamp points to payload/signature/processing diagnostics.
5. Core ingest is synchronous, but production should keep `QUEUE_CONNECTION=redis` (recommended — `predis/predis` is installed, `config/queue.php`/`config/cache.php` ship ready `redis` blocks; see `docs/deployment.md` "Redis on Coolify") or `database`, plus a supervised queue worker running for media, AI, and read-receipt follow-ups. A stopped worker no longer hides the core text message, but those follow-up tasks will remain pending.

Focused verification:

```bash
php artisan test --compact tests/Feature/MetaMessagingReliabilityTest.php tests/Feature/ConversationIngestTest.php tests/Feature/ConversationChannelResourceTest.php tests/Feature/InboxPageTest.php tests/Feature/EmbeddedSignupTest.php tests/Feature/CoexistenceSyncTest.php tests/Feature/QuickReplyTest.php
```

#### Chat labels (2026-12-31)

- A label is put on a **customer**, not on one chat: the number's last 10 digits (the chat's own id when there is no number), so it shows in every chat of that customer. Inbox and WhatsApp sales list show and filter them; a label is put on from the Inbox (**Labels** above the messages), from a row of the sales list (⋯ → Labels) or for many rows at once (**Add label**).
- Three kinds show together. **ERP labels** are made and put on by staff. **Phone labels** are the WhatsApp Business labels of a QR-linked number, copied by the bridge: read only, changed on the phone (`docs/whatsapp-web-rules.md` rule 11). **Automatic labels** are worked out each time: Repeat customer (2 or more orders by default), New order (last order within a number of days; off until set) and Reseller (an approved reseller's number). Cancelled, returned and refunded orders do not count.
- **Inbox → Follow-up → Chat labels** lists them with how many customers carry each, sets the automatic rules, asks a connected phone for its labels again, and deletes to Trash (needs `crm.delete`).
- Deploy order: the ERP first, then redeploy `whatsapp-bridge`. A number linked before this reads its labels once by itself about 20 seconds after it connects.

### Investor / Mudarabah Module

The company-scoped Mudarabah module lives under **Investments** in the Filament admin panel:

- **Projects** (`InvestmentProject`) hold the deal/purchase link, trade-cycle dates, target, status, and configurable profit split. The current default is Investor 40%, Channel Partner 10%, Company 50%. The form shows a live total with a success/error callout, blocks submission unless the split is exactly 100%, and the model repeats the same financial guard.
- Every Create/Edit Investment Project field has a Filament-default information icon. Its accessible tooltip and modal explain what to enter and whether the field affects funding progress, annualized reporting, or settlement calculations.
- **Investors** (`Investor`) hold legal identity and optional channel-partner assignment. Once assigned, a channel partner can only be changed by a Super Admin and a written reason is required and audited.
- **Company investors, several nominees, joint investors (owner request 2026-11-28).** An investor is a person or a company (`investor_type`): a company gives its trade licence and TIN (both required, one investor each per company) and an authorised representative (name, designation, NID, phone), uploads its trade licence and TIN certificate, and has no nominees. A person can name one to five nominees on the investor form (shares add up to 100%; every nominee shows on the investor page, the register and the portal profile). An investment or group deposit can carry a **Joint investor** (`co_investor_id`): one amount, one payout to the main investor, both names printed on the register, profit share report and payout slip. Files: `Investor`, `InvestorResource`, `CreateInvestor`/`EditInvestor`, `NomineeService`, `Investment::checkJointInvestor()`, `ProfitShareReportService::lines()`. Verify: `php artisan test --filter=InvestorTypesNomineesAndJointTest`. On a new investor the Nominees, Security Documents and Paper copies sections start closed (2026-12-27, `InvestorFormTest`).
- **Settlement confirm opens the profit share report (owner request 2026-12-13).** "Share profit with investors" (project page) and "Confirm Settlement" (draft settlement) open the project's profit share report: purchase lines (machine price, unit price, freight …), selling amount and local BD expenses are editable; purchase total, gross and net profit, the investors' share, the rate per lakh and each investor's profit are worked out live. Confirming saves the report and settles from it; a draft is replaced by one worked out from the report on its own date, then confirmed. Files: `app/Filament/Resources/InvestmentProjects/ProfitReportForm.php`, `ViewInvestmentProject`, `ViewProjectSettlement`, `ProjectProfitShareService::confirmDraftFromReport()`. Verify: `php artisan test --filter=ProfitShareReportTest`.
- Investors list/view/create/edit now use the compact card language; the project picker, portal actions, paper copies, channel-partner bulk action and permissions are unchanged.
- Investor Groups list/view/create/edit now use the compact card language; start/close/cycle actions, member deposits, projects and permissions are unchanged.
- Channel Partners list/view/create/edit now use the compact card language; partner ID/NID uniqueness, portal invite/open actions, documents, payment accounts, commission figures and permissions are unchanged.
- **Investor Google Sheet sync (owner request 2026-12-30).** Investments → Google Sheet sync reads the company's private investor sheet (shared with a Google service account) every 10 minutes or on "Sync now": a new row makes the investor at once (approved bank account, open-group deposit), a corrected row corrects the investor; booked money is never changed from the sheet (rows that need attention). Setup: `docs/investor-google-sheet-sync.md`. Verify: `php artisan test --filter=InvestorSheetSyncTest`.
- **Investor import reads bank columns (owner request 2026-11-28).** The INV sheets' `A/C Name`, `Bank`, `Branch`, `A/C Number`, `Routing` become the draft's Bank account; confirming makes an **approved** payment account (source Import), the default unless the investor already has one, never a duplicate number. A short routing number is padded to 9 digits; a half-filled bank block blocks the draft. Verify: `php artisan test --filter=InvestorImportBankAccountTest`.
- Investor Drafts list/review/Trash now use the compact card language; import parsing, blocking issues, confirmation, reject/discard, portal documents and permissions are unchanged.
- Investor Requests now uses the compact request queue and decision dialogs; Approve/Answer and Reject workflows, permissions, filters and money rules are unchanged.
- Payout Batches list/view/new-batch now use the compact card language; approval by a different user, exports, item failures, paid recording, vouchers and permissions are unchanged.
- Investor Portal Settings now uses compact cards with desktop header Save and a sticky phone Save footer; portal domain, IMS domain, validation, audit logging and permissions are unchanged.
- Exchange Rates list/forms/Trash now use compact cards; timestamp uniqueness, allowed currencies, newest-rate lookup, permissions and Trash behaviour are unchanged.
- Portal Agreements list/forms/Trash now use compact cards; published versions stay immutable, new versions keep their number, and publishing/acceptance/permissions are unchanged.
- Project Settlements list/view now use the compact card language; settlement confirmation/void, payout completion and permissions are unchanged.
- Customer Payments list/view/create/edit/Trash now use the compact card language; account/customer balance updates, test-payment Trash rules, filters and permissions are unchanged.
- Supplier Payments list/view/create/edit/Trash now use the compact card language; account/supplier balance updates, supplier-account advances, test-payment Trash rules, filters and permissions are unchanged.
- Project lists show a Filament funding badge with the invested/target amount and percentage. Project View also shows the current funding percentage.
- Investment Projects list/view/create/edit/Trash now use the compact card language; on phones the five project relation managers become compact cards. Funding, settlement, direct-cost and permission rules are unchanged.
- **Investments** belong to a project and investor, record receipt details, and currently enforce at most one channel partner per project. Each project investment row shows its security-record count and has a direct **View** action. Signed contracts, security cheque, and guarantor data are managed from that investment view; contract files use company-private storage and the authenticated download route `investor-security-instruments.contract`. The hidden investment resource sends its breadcrumb back to the Investment Projects list instead of requiring a nonexistent index page.
- Investment record View uses a compact identity/facts/details card, a withdrawal card once withdrawn, and compact Security Instruments / Deed Witnesses tables with phone cards; their card-styled forms keep the same private contract, cheque, guarantor, Trash and permission rules.
- **Direct Costs** (`ProjectCostItem`) are itemized as landed cost or local expense and may link to an existing purchase. The project cost table is grouped by category and shows category subtotals plus a grand total. Project View and Settlement View show Total Landed Cost, Total Local Expense, and Total Direct Cost separately. Settlement cost is always calculated from these items; ordinary business overhead is not entered here.
- **Settlement** is available only for a closed project and only to a Super Admin. `SettlementService` locks the project, blocks duplicate/loss settlements, calculates investor payouts by invested-capital ratio, and writes immutable confirmed amounts. Channel share is paid only for the proportion of capital referred by the project's single channel partner; any unallocated channel share is added to Company Net.
- Investor payouts aggregate multiple deposits by the same investor. The rounding remainder is assigned to the final investor so the payout schedule equals the configured investor pool exactly. Payout recipient/bank details may be completed before **Mark as Paid**.
- Permissions: `investments.view` (Manager and Accountant by default), `investments.manage` (Manager), `investments.settle` and `investments.manage_channel_partner` (Super Admin through wildcard permission).
- Core models are registered with `AuditObserver`; settlement also writes a dedicated `project_settled` event containing request IP/user-agent through `AuditLogService`.
- The financial regression suite includes the signed Shearing Machine example: BDT 6,199,942 landed cost + BDT 255,500 local expense, BDT 544,558 net profit, and BDT 217,823.20 investor pool at 40%.

Important files:

```text
database/migrations/2026_07_27_120000_create_investor_mudarabah_tables.php
app/Models/InvestmentProject.php
app/Models/Investor.php
app/Models/Investment.php
app/Models/ProjectSettlement.php
app/Services/Investment/SettlementService.php
app/Filament/Clusters/Investments.php
app/Filament/Resources/InvestmentProjects/
app/Filament/Resources/Investors/
app/Filament/Resources/InvestmentRecords/
app/Filament/Resources/ProjectSettlements/
app/Http/Controllers/Admin/InvestorContractDownloadController.php
tests/Feature/InvestmentSettlementTest.php
```

Focused verification:

```bash
php artisan test --compact tests/Feature/InvestmentSettlementTest.php tests/Feature/MultiCompanyIsolationTest.php tests/Feature/PhaseSixPermissionsTest.php tests/Feature/AdminNavigationClustersTest.php
```

#### IMS v2 (investor system on its own domain, 2026-10-19)

Plan and owner decisions: `IMS-V2/` (start with `IMS-V2/README.md` and `IMS-V2/AGENT.md`). Phases 1–6 are built; phase 7 (old IMS data) waits for the owner.

- **Domain:** `companies.ims_enabled` + `ims_domain` (Super Admin, ERP → Investments → Investor Portal Settings). `Company::forImsHost()` matches the exact domain (with or without `www.`), no subdomain rule. `RestrictPortalHosts` serves only `/investor` (portal) and `/office` (office) on that host, redirects everything else to `/investor`, 404s `/office` elsewhere, and sends the company's old investor-portal host to the IMS domain. `Company::investorPortalHost()` returns the IMS domain once IMS is on, so every invite link follows.
- **Office panel** `ImsOfficePanelProvider` (id `office`, guard `web`, `ResolveCompanyFromImsDomain`, `SetImsOfficeLocale`): the ERP's ten investor resources (registered as they are, under `/office/investments/...`) + `app/Filament/Ims/Office` (Home, IMS Settings, Money to confirm, KYC, Invites, Profit proposals, Capital returns, Project updates, Project reports, Feed, Support, Statement matching). Menu: `OfficeNavigation`. `User::canAccessPanel('office')` needs `ims.office.access` and the company. File links of the shared screens go through `App\Support\ImsPanelLinks` (office copies under `/office/files/...`; vouchers open in the ERP at `config('app.url')`). When IMS is on, `RedirectInvestmentsToImsOffice` sends `/admin/investments/...` to the office and the Investments menu becomes two links.
- **Portal** (same `InvestorPanelProvider`, new pages in `app/Filament/Ims/Portal`): KYC, Nominees, Projects / ProjectDetail, Notifications, Feed, Support, `join/{token}` (JoinWithInvite); bell (`filament.ims.portal.bell`), 5-tab phone bar, Profile menu list. Theme `resources/css/filament/ims/theme.css` (DESIGN.md tokens; also maps the old `--portal-*` tokens).
- **Money:** `App\Ims\Capital\CapitalCalculator` is the only place capital is worked out (loss from confirmed payouts' `capital_loss_amount`, returns, payout principal); `SettlementService::allocateLoss()` = loss × project investor %, capped at capital, groups allowed; `GroupCapitalSync` lowers later snapshot rows after a confirmed loss; `CapitalReturnService` (voucher, partial, void); `MaturityQueue`; `ProposalService` + `ProjectFinancials` (linked purchases' goods/import, cost lines, sales of confirmed/processing/completed orders in the project dates, products shared with another project left out); frozen cycle = `project_settlements.locked_at` (set at `paid_out`).
- **Joining / KYC:** `InviteService`, `OtpService`, `NomineeService`, `KycService` + `NidOcr` (Tesseract `ben+eng`, `config/ims.php`), `MoneyConfirmationService`; `KycService::blocksNewMoney()` only while IMS is on.
- **News:** `ImsNotifier` → `ImsPortalNotification` (database) + `SendImsMessageJob` (SMS via SMS Templates → IMS news, e-mail via the company SMTP); per-event switches in `ImsSettings` (`companies.settings['ims']`).
- **Jobs** (`app/Console/Commands/Ims`, scheduled in `bootstrap/app.php`): `ims:profit-proposals`, `ims:maturity-reminders`, `ims:owner-digest`, `ims:monthly-statements`, `ims:shipment-delays`.
- **Statement matching:** `StatementImporter` (CSV/XLSX, headings detected, duplicates skipped by `line_hash`) + `Matcher` (exact amount; reference first).

How to check it: set a company's IMS domain to a host that points at the app (locally e.g. `ims.test` in the hosts file), open `http://ims.test/office` as a manager, and `http://ims.test/investor` as an investor.

```bash
php artisan test tests/Feature/Ims tests/Feature/InvestmentSettlementTest.php tests/Feature/InvestorGroupExitTest.php tests/Feature/InvestorPortalTest.php tests/Feature/MultiCompanyIsolationTest.php
```

AI auto-reply (grounded-only assistant):

- `AiReplyService` (`app/Services/Crm/`) — tool-calling agent (Anthropic or OpenAI via `AiLlmClient`, per-company encrypted settings in `companies.settings['ai']` via `AiSettingsService`, admin page "AI Assistant"). Dispatched by `AiAutoReplyJob` after every incoming text message.
- Tools: `lookup_product`, `lookup_faq` (`CompanyFaq` model + FAQs resource, keyword shortcut answers without any LLM call), `lookup_delivery_charge`, `create_order_link`, `escalate_to_human`, `submit_reply`.
- Guardrails: replies only via structured `submit_reply`; confidence threshold; code-level price cross-check (every ৳ amount must match a tool result — "Never Echo"); complaint/negotiation/human-request keywords skip AI entirely; max consecutive AI replies then handoff; human reply pauses AI for 24h (`human_handled_until`); a staff member simply having the conversation open in the Inbox pauses AI for a rolling 30s (`Conversation::markHumanPresent()`/`hasHumanPresent()`, renewed each visible poll tick) so it never races a human about to type; AI identity is disclosed when asked; unsolicited introductions are omitted. Handoff sets conversation to `pending`, disables AI until staff resume it, and sends a database notification.
- Speed: `lookup_faq`/`lookup_delivery_charge` results are cached per company for 5 minutes (`Cache::remember`, invalidated by TTL only — an admin FAQ/delivery-fee edit is picked up within 5 minutes); `lookup_product` is never cached since price/stock must always be exact. The system prompt encourages calling multiple lookup tools in one turn when a question needs more than one.
- CTWA Free Entry Point: conversations opened from a Click-to-WhatsApp ad (`entry_point = 'ctwa_ad'`, parsed from the webhook `referral`) get a 72h messaging window instead of 24h; the Inbox badge shows hours left.
- AI messages saved with `generated_by = 'ai'`, `ai_confidence`, and `ai_meta` (tool trace + token usage); `'phone_app'` marks a message the owner sent from the WhatsApp Business App itself (Coexistence echo, see above). LLM calls are always `Http::fake()`d in tests.
- Quick Replies (`QuickReply` model, mirrors `CompanyFaq`) are saved text snippets managed from **CRM → Quick Replies** and inserted into the Inbox composer via the bookmark icon — no Meta API involved, works regardless of connection type.

### Documentation Module

An in-app, step-by-step guide hub for the application itself (not business data). Not company-scoped — the same guides show for every company.

- **`Settings → Documentation`** (`DocumentationArticleResource`, gated by `canManageSettings()`): admins write and edit articles with a rich-text editor, grouped into categories. A new category can be created inline from the article's Create/Edit form. A **Published** toggle hides drafts from the public browsing page.
- **`Documentation`** (`App\Filament\Pages\Documentation`, standalone top-level nav item, route `/admin/documentation`): open to every signed-in user (`Auth::check()`). Lists published articles grouped by category with a live search box; content is rendered with Filament's `RichContentRenderer`.
- Access model: writing is admin-only (same gate as other Settings pages); reading is open to any authenticated user, by design — everyone needs the guides.

Important files:

```text
database/migrations/2026_09_28_140000_create_documentation_tables.php
app/Models/DocumentationCategory.php
app/Models/DocumentationArticle.php
app/Filament/Resources/DocumentationArticles/
app/Filament/Pages/Documentation.php
resources/views/filament/pages/documentation.blade.php
tests/Feature/DocumentationModuleTest.php
```

Focused verification:

```bash
php artisan test --compact tests/Feature/DocumentationModuleTest.php
```

## 4. Admin Panel

Filament admin panel is configured in:

```text
app/Providers/Filament/AdminPanelProvider.php
```

Panel settings:

- Panel ID: `admin`
- Path: `/admin`
- Login enabled
- SPA mode enabled
- Primary color: Amber
- Sidebar collapses to icons on desktop and expands on hover/focus
- Resources auto-discovered from `app/Filament/Resources`
- Every Filament page header uses shared rules in `resources/css/filament/admin/theme.css`. `.fi-page-header-main-ctn` sets the space above the header and between the header and page content to 5px across Dashboard, resource pages, custom settings headers, and Release Notes. `.fi-header-heading` keeps page-title sizes at 20px below 640px, 22px from 640px through 1023px, and 25px from 1024px upward. These rules affect the page-header region only; section, card, modal, and body headings retain Filament defaults. Verify representative pages at 375px, 768px, and 1024px or wider, then run `npm run build`.
- The unauthenticated Filament `/admin/login` page uses the oldest active company's configured name, light logo, and dark logo through the panel's native brand hooks. After authentication, branding continues to follow the selected company; **All Companies** mode retains the neutral/global fallback. This guest-only fallback is intentionally implemented in `AdminPanelProvider::brandCompany()` rather than `CompanySettingsService::currentCompany()`, so unauthenticated branding cannot weaken company-context safeguards elsewhere.

## 5. Main Resources

```text
app/Filament/Resources/Categories/
app/Filament/Resources/Products/
app/Filament/Resources/StockMovements/
app/Filament/Resources/Suppliers/
app/Filament/Resources/Purchases/
app/Filament/Resources/Customers/
app/Filament/Resources/Orders/
app/Filament/Resources/CustomerPayments/
app/Filament/Resources/SupplierPayments/
app/Filament/Resources/Accounts/
app/Filament/Resources/ExpenseCategories/
app/Filament/Resources/Expenses/
app/Filament/Resources/TransactionLedgers/
app/Filament/Resources/Users/
app/Filament/Resources/AuditLogs/
app/Filament/Resources/Companies/
app/Filament/Resources/CourierProviders/
app/Filament/Resources/CourierBookings/
```

## 6. Important Migrations

Inventory and products:

```text
2026_05_25_122248_create_products_table.php
2026_05_26_140736_create_categories_table.php
2026_05_26_141301_add_category_id_to_products_table.php
2026_05_28_213000_add_inventory_details_to_products_table.php
2026_05_29_000000_create_stock_movements_table.php
2026_05_29_010000_backfill_opening_stock_movements.php
2026_06_07_000000_add_status_to_products_table.php
```

Purchasing:

```text
2026_05_29_020000_create_suppliers_table.php
2026_05_29_021000_create_purchases_table.php
2026_05_29_022000_create_purchase_items_table.php
2026_06_07_010000_add_china_to_bd_costs_to_purchases_table.php
2026_06_07_020000_add_custom_costs_to_purchases_table.php
```

Sales:

```text
2026_05_25_123544_create_orders_table.php
2026_05_25_123604_create_order_items_table.php
2026_05_26_163719_add_details_to_orders_table.php
2026_05_30_000000_create_customers_table.php
2026_05_30_001000_add_invoice_fields_to_orders_table.php
2026_06_03_000000_add_profile_fields_to_customers_table.php
```

Accounts and audit:

```text
2026_06_02_010000_create_accounts_table.php
2026_06_02_011000_create_expense_categories_table.php
2026_06_02_012000_create_customer_payments_table.php
2026_06_02_013000_create_supplier_payments_table.php
2026_06_02_014000_create_expenses_table.php
2026_06_02_015000_create_transaction_ledgers_table.php
2026_06_03_010000_add_role_fields_to_users_table.php
2026_06_03_011000_create_audit_logs_table.php
```

Multi-company and courier:

```text
2026_06_22_000000_create_companies_table.php
2026_06_22_001000_add_company_id_to_core_business_tables.php
2026_06_22_002000_require_company_id_on_core_business_tables.php
2026_06_22_003000_create_courier_tables_and_delivery_status.php
2026_06_22_004000_add_provider_reference_to_courier_bookings.php
```

## 7. Local Setup

From project root:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
```

Run locally:

```bash
php artisan serve
npm run dev
```

Open:

```text
http://localhost:8000
http://localhost:8000/admin
```

Seeded admin account:

```text
Email: value of ADMIN_EMAIL, for example admin@example.com
Password: value of ADMIN_PASSWORD
```

`ADMIN_PASSWORD` is required before running `php artisan db:seed` and must be a strong password. Do not publish real admin credentials in documentation or commits.

## 8. Coolify Deployment with GitHub

Recommended deployment flow:

1. Push the Laravel project to GitHub.
2. In Coolify, create a new Application from GitHub App.
3. Select the repository and branch.
4. Use build pack: `Nixpacks`.
5. Expose port: `80`.
6. If the repository root contains `zamzam-erp-v12`, set Base Directory to `zamzam-erp-v12`.
7. Add MySQL or MariaDB resource in Coolify.
8. Configure Laravel environment variables.

Required production environment variables:

```env
APP_NAME="ZamZam ERP"
APP_ENV=production
APP_KEY=base64:YOUR_APP_KEY
APP_DEBUG=false
APP_URL=https://your-domain.com

DB_CONNECTION=mysql
DB_HOST=your-db-host
DB_PORT=3306
DB_DATABASE=your-db-name
DB_USERNAME=your-db-user
DB_PASSWORD=your-db-password

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
LIVEWIRE_TEMPORARY_UPLOAD_DISK=livewire-tmp
LOG_CHANNEL=stack
MAIL_MAILER=log
MAIL_FROM_ADDRESS=admin@example.com
```

For larger MySQL/Redis production deployments, `SESSION_DRIVER`, `CACHE_STORE`, and `QUEUE_CONNECTION` can be moved to `database` or `redis`. For SQLite or small single-server installs, prefer `file` sessions/cache and `sync` queue to avoid database write contention.

Generate `APP_KEY` locally:

```bash
php artisan key:generate --show
```

Post-deployment command:

```bash
php artisan migrate --force && php artisan storage:link && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Persistent storage recommendation:

```text
/app/storage
```

At minimum, persist:

```text
/app/storage
```

## 9. Development Workflow

### Add a new module

1. Create migration.
2. Create Eloquent model.
3. Add relationships.
4. Create Filament resource.
5. Configure form, table, infolist, and pages.
6. Add business logic in model/service if needed.
7. Add tests.
8. Run migrations and tests.
9. Update `PROJECT_GUIDE.md` and `ERP_PHASE_ROADMAP.md`.

### Add a new field

1. Create a migration.
2. Add field to model `$fillable`.
3. Add cast if needed.
4. Add form field.
5. Add table/infolist/report/export display if relevant.
6. Update calculations if the field affects money or stock.
7. Add or update tests.
8. Update documentation.

### Add purchase cost behavior

1. Decide if the field is fixed or custom.
2. Fixed fields belong in `Purchase::CHINA_TO_BD_COST_FIELDS` and a migration column.
3. Custom fields belong in `custom_costs` JSON.
4. Update `Purchase::chinaToBdCostTotal()` if the cost affects totals.
5. Ensure reports and CSV exports expose the field where relevant.
6. Add tests in `PurchaseTest` and `ReportsTest`.

### Add instruction text to a screen (ⓘ icon, owner request 2026-11-01)

Help / instruction text under a page title, subtitle, section heading or field label goes inside an ⓘ icon in every panel (ERP `/admin`, IMS `/office`, Investor `/investor`, Reseller `/portal`, Trade `/trade`), the way Ads → Meta Ad Accounts shows it. Hover (tap on a phone) opens the text.

1. Field / infolist entry / `Section`: `->infoTip(__('English text'))`. Page heading: `getHeading()` returns `InfoTip::heading(__('Title'), __('English text'))`. Custom Blade view: `<x-info-tip :text="__('English text')" />`. A state-dependent text is a closure; empty = no icon. Helper: `app/Support/InfoTip.php`, Blade component `resources/views/components/info-tip.blade.php`.
2. Add the key to `lang/en.json` and `lang/bn.json`.
3. Text that must stay visible (live status, warnings the owner wants shown) is marked `// info-tip:keep (reason)`.
4. Verify: `php scripts/info-tip-audit.php --file=<your file>` lists nothing; `php artisan test --filter=InfoTip` and `--filter=TranslationParityTest`; look at the screen in Bangla and English at 1366 px and 360 px (hover and tap).  The guard is strict: `InfoTipGuardTest` fails on any plain instruction text, so there is no allowance list to update.
5. The rule, the phased conversion of the existing screens and the guard: `CLAUDE.md`, `docs/info-icon-instructions-plan.md`, `tests/Unit/InfoTipGuardTest.php`.

### Make a record deletable (type the name, then Trash, owner request 2026-11-01)

Pressing Delete asks for the record's name (a bulk delete: the word DELETE) and the record goes to Trash, from where it is restored or deleted permanently.

1. Use Filament's `DeleteAction` / `DeleteBulkAction`: the name prompt is added to all of them in `App\Support\TypeToConfirmDelete` (registered in `AppServiceProvider`). A hand-made delete action calls `TypeToConfirmDelete::apply($action, permanent: true|false)`.
2. If users may bring the record back: the model uses `SoftDeletes` (migration with `softDeletes()`; check unique indexes and every place that counts, lists or exports the model, and use `withTrashed()` where history points at it; a lookup by phone / e-mail that creates a record when none is found uses `matchOrRestore()` from `RestoresFromTrashWhenTheyReturn` for a person-like model), then add the Trash page described in `app/Filament/Resources/Pages/TrashedRecords.php`, register `'trash'` before `'view'` in `getPages()`, and put `use TrashFollowsDelete;` (`app/Filament/Concerns/TrashFollowsDelete.php`) on the resource so Restore and Delete permanently follow `canDelete()` / `canDeleteAny()`. A row in Trash still holds its unique slug / name, so code that checks or generates one uses `withTrashed()`, and any list, picker, webhook, job or public page that strips global scopes (`withoutGlobalScopes()`) adds `->withoutTrashed()` (a chat channel in Trash must receive and send nothing: see `tests/Feature/CrmTrashTest.php`). For a table inside a record (relation manager) use the trait `app/Filament/Concerns/HasTrashView.php` instead (see `PaymentsRelationManager`).
3. If deleting or restoring moves money or stock, write the reverse effect in the model's `deleted` / `restored` handling (see `Expense`, `Order`, `VoucherTrashService`) and test it; do not use the generic Trash page without it.
3a. Who may delete: Filament asks the Gate, and `Gate::before` answers from `User::MODEL_MODULES` (`<module>.delete`). A model that is in neither place lets anyone who can open its screen delete it; give it a module or a rule of its own (`crm.delete` for leads, quotations and lead activities) and add the permission to `User::CUSTOM_PERMISSION_OPTIONS`.
4. The name comes from the resource's record title: set `$recordTitleAttribute`, or define `getRecordTitle()` and `hasRecordTitle()` when the record has no name-like column.
5. Add the bilingual keys, then run `php artisan test --filter=DeleteTypeNameAndTrash`. A test that runs a delete action passes `data: ['confirmation' => $name]`.
6. Rule, phases and the models still to convert: `CLAUDE.md`, `docs/delete-and-trash-plan.md`.

## 10. Testing Checklist

Before handoff:

```bash
php artisan test
npm run build
```

Focused test commands:

```bash
php artisan test --filter=StockMovementTest
php artisan test --filter=PurchaseTest
php artisan test --filter=SalesOrderTest
php artisan test --filter=OrderStatusWorkflowTest
php artisan test --filter=AccountsAndPaymentsTest
php artisan test --filter=ReportsTest
php artisan test --filter=PhaseSixPermissionsTest
php artisan test --filter=MultiCompanyIsolationTest
php artisan test --filter=CourierIntegrationTest
php artisan test --filter=ReleaseNotesTest
php artisan test --filter=AppUpgradeTest
php artisan test --filter=ReleaseNotificationTest
```

Manual admin smoke checks:

1. Login to `/admin`.
2. Create category and product.
3. Create stock movements and confirm stock changes.
4. Create supplier and purchase.
5. Add China-to-BD costs and custom cost fields.
6. Confirm purchase total and due calculations.
7. Mark purchase received and confirm stock increases.
8. Create customer and sales invoice.
9. Confirm stock decreases for confirmed/completed sales.
10. Add customer/supplier payments.
11. Add expense and confirm account balance changes.
12. Check dashboard metrics.
13. Check purchase report and CSV export dynamic custom cost columns.
14. Check user permissions and audit logs.
15. Switch between assigned companies and confirm lists, reports, widgets, and invoice prefixes change correctly.
16. Confirm staff cannot select or access an unassigned company.
17. Create separate courier providers for two companies and confirm they never appear across company contexts.
18. Create a Custom courier booking and update it to delivered/returned.
19. Configure a Steadfast test provider and verify booking/status sync with safe non-production credentials.
20. Select `All Companies` and confirm courier provider creation and booking actions are unavailable.
21. Create Pathao, RedX, and E-Courier providers and confirm live booking fails with the explicit official-API setup message until credentials and field mappings are supplied.
22. Open the avatar menu and confirm Profile Settings edits only the current user.
23. Simulate a new deployment ID and confirm Upgrade App appears directly above Sign out without reloading the open page.
24. Confirm the bell receives one app-update notification, its Release Notes action works, and Upgrade App clears the matching unread state.

## 11. Known Notes and Cleanup

- Some historical migrations are no-op/compatibility migrations. Keep them unless a fresh migration squash is intentionally planned.
- Product `price` is kept for legacy compatibility; `sale_price` is preferred for current UI.
- Coming Soon placeholder products are inactive to avoid appearing in active product dropdowns.
- Purchase fixed/custom costs are purchase-level costs, not product lines.
- `storage:link` is needed for public uploads.
- If deploying on Coolify, make sure migrations run after deployment.
- On HTTPS deployments behind Coolify/Traefik, set both `APP_URL` and `ASSET_URL` to the public `https://` URL and keep trusted-proxy handling enabled; otherwise Filament lazy component scripts may be blocked as mixed content.
- Run rollback tests only on disposable databases before production rollback work.
- Historical records initially belong to `Main Company`; production reassignment requires verified company mapping.
- `All Companies` is intended for owner-level reporting. Company-specific write actions must require one selected company.
- Pathao, RedX, and E-Courier live API clients are implemented and tested against faked responses; live sandbox verification still requires the owner's merchant credentials in each provider's encrypted credential fields.
- `courier_webhook_logs` stores signed inbound courier webhook delivery attempts for supported live adapters.
- Courier provider API credentials use an encrypted model cast; never expose them in logs, exports, or documentation.

## 12. Quick File Map

```text
Product model             app/Models/Product.php
Purchase model            app/Models/Purchase.php
Order model               app/Models/Order.php
Stock movement model      app/Models/StockMovement.php
Report service            app/Services/ReportService.php
Company model             app/Models/Company.php
Company context           app/Services/CompanyContext.php
Company scope             app/Scopes/CompanyScope.php
Courier service           app/Services/CourierService.php
Steadfast API client      app/Services/SteadfastCourierClient.php

Purchase form             app/Filament/Resources/Purchases/Schemas/PurchaseForm.php
Purchase infolist         app/Filament/Resources/Purchases/Schemas/PurchaseInfolist.php
Purchase table            app/Filament/Resources/Purchases/Tables/PurchasesTable.php
Reports page              app/Filament/Pages/Reports.php
Reports view              resources/views/filament/pages/reports.blade.php
CSV exports               routes/web.php
Dashboard widget          app/Filament/Widgets/BusinessOverview.php
Dashboard theme           resources/css/filament/admin/theme.css
Admin panel provider      app/Providers/Filament/AdminPanelProvider.php
Company switcher          resources/views/filament/partials/company-switcher.blade.php
Courier providers         app/Filament/Resources/CourierProviders/
Courier bookings          app/Filament/Resources/CourierBookings/
Release notes             app/Filament/Pages/ReleaseNotes.php
App deployment identity   app/Support/AppDeployment.php
App update orchestration  app/Services/AppUpdateService.php
App updater browser code  resources/js/app-updater.js
Seeder                    database/seeders/DatabaseSeeder.php
```

The main Dashboard's **Business Overview** remains a native Filament
`StatsOverviewWidget`. Its grid is explicitly two cards per row on mobile and
five cards per row from the desktop (`lg`) breakpoint. Only these cards receive
the scoped `zz-business-overview-stat` theme hook: card padding is `10px` and
the number/value text is `20px`; other Filament stat widgets keep their default
spacing and typography. Business Overview, Customer Success & Risk, and Courier
Health stat cards intentionally omit Filament's secondary description/status
line; their title, primary value, icon, and state color remain. Verify the layout
at `/admin` in both a phone-width and a desktop-width viewport. Monetary values
in Business Overview omit trailing decimal zeroes while retaining meaningful
fractions (for example, `BDT 0`, `BDT 1,625,000`, and `BDT 2,520.25`).

## 13. Documentation Rule

Every feature change should update:

- `PROJECT_GUIDE.md` for current behavior and implementation notes
- `ERP_PHASE_ROADMAP.md` for phase status, done criteria, and future work

Do not leave business-critical behavior only in code or conversation history.

### Messenger connection and profile diagnostics (2026-09-13)
- `MetaGraphService::testAndSubscribe` records subscription failures with Messenger-specific permission guidance. Chat Channels Last Error shows the saved error.
- `RefreshMessengerProfileJob` records sanitized profile failures without overwriting other channel errors. Requests are throttled five minutes per conversation/token; a different token allows the next chat selection/inbound message to retry immediately. A running queue worker is required; staff names remain protected.
- Verify with `php artisan test tests/Feature/MetaMessagingReliabilityTest.php tests/Feature/CrmSalesAutomationTest.php`. After deployment, run Test & Subscribe and inspect Last Error, then open a nameless conversation. No live Meta permissions are changed; name availability still depends on Meta returning a name.

### Phone shell (2026-11-14)

- The admin phone shell is L+: `App\Livewire\AdminBottomNavigation` + `resources/views/filament/partials/admin-bottom-navigation.blade.php`. Four fixed tabs (Dashboard, Orders, Products, More), company favicon at the left, quick-create at the right; More and quick-create open sheets above the dock.
- The topbar is overridden by CSS in `resources/css/filament/admin/theme.css`: below 1024px it shows the full logo, search icon and profile avatar only. The search icon opens the fetch-backed top sheet from `App\Http\Controllers\Admin\QuickSearchController` at `GET /admin/quick-search`.
- Profile menu additions live in `resources/views/filament/partials/mobile-profile-menu-items.blade.php`; alert state is written by `profile-alert-state.blade.php`. App errors are persistent (DeploymentError log), app updates use the existing updater + floating notice, and the language switch is the two-option control.
- The order view's own `.zz-ov-dock` is excluded from the global dock; verify `mobile-view.blade.php` has no diff.
- Tests: `AdminBottomNavigationTest`, `QuickSearchTest`, `AdminLanguageSwitchTest`, `PageHeaderMobileMenuTest`; build with `NODE_OPTIONS=--max-old-space-size=8192 npm run build`.

### Customers list pilot / shared list layer (2026-11-14)

- `App\Filament\Concerns\HasListPageDesign` adds `zz-list-page` to a Filament list page. Orders is the visual reference and opts in first; the old Order-list CSS selectors are now generic `.zz-list-page` rules.
- **One main button on a list page (2026-12-26).** `App\Support\ListHeaderActions`, applied by the page header view to admin list pages and Reports: the Create action (or, on a page without one, its first action) stays a button, `data-header-pinned` actions too, and everything else is under "⋯". Declare header actions as before; do not build your own "⋯" group for this.
- Customers list uses `CustomerListData::cards()` and `filament/customers/list-kpis.blade.php` for the four approved KPIs; `ListCustomers::getTabs()` adds All/Active/Inactive/With due; `CustomersTable` builds two-line rows and `filament/customers/list-card.blade.php` supplies the phone card.
- Tests: `ListPageDesignTest`, `CustomersPilotTest`; verify at 1440/390px and in both locales. No migration.

### Products list and form pilot (2026-11-14)

- Product list uses `ProductListData::cards()` + `filament/products/list-kpis.blade.php`, tabs in `ListProducts::getTabs()`, and `filament/products/list-card.blade.php` for phone cards. `ProductStatsOverview` remains available but is no longer the list header widget.
- Product form sections use `zz-pv zz-pf-card` with consistent icons; all existing fields, validation, stock and saving rules stay in `ProductForm`. Since 2026-12-26 the sections sit in four tabs (`zz-form-tabs`); every field a new product needs stays on the first tab (`ProductFormTabsTest`). Do not give these tabs a `->key()`: it changes the schema paths of the fields inside.
- Product view (`ViewProduct`) uses the same identity/fact/card/fold language: image + category/status chips, sale/cost/stock/value facts, product and wholesale cards, variations, media gallery and description; Stock Movement History and Videos are stacked folds instead of tabs. Values and rules stay in `ProductViewData`.
- Product media follow-up (2026-11-22): the list shows a 40px thumbnail in desktop rows and a 44px image in phone cards, with an initial-tile fallback; the phone list is card-only with no duplicate desktop cells. The view keeps an 88px desktop thumbnail and uses a full-width 4:3 image on phones. `ProductsTable` uses `filament/products/table-thumbnail.blade.php`, and `filament/products/list-card.blade.php` carries the card media.
- Tests: `ProductsPilotTest`, `ProductViewDesignTest`, `ProductQuickEditTest`, `ProductTrashTest`, `ProductHeaderActionsResponsiveTest`, `ProductStatsOverviewTest`, `TranslationParityTest`, `InfoTipGuardTest`.

### Knowledge Base pilot (2026-11-22)

- CRM → Knowledge Base now has pinned New knowledge document, search, an Active filter, compact desktop rows with title/file, active state and updated time, and card-only phone documents with content excerpt and Edit primary.
- Create/edit use one Document card; the existing Import file action, content InfoTip and dirty-only save flow remain. Test a question and Trash remain in the header; Trash uses Restore primary and permanent delete under `⋯`.
- `ListKnowledgeDocuments` / `TrashedKnowledgeDocuments` use `HasListPageDesign`; `KnowledgeDocumentResource` provides the phone `ViewColumn`, and `filament/knowledge-documents/list-card.blade.php` carries the card. AI lookup, active filtering, content limits, content.delete permission and cache clearing are unchanged. No KPI strip was added.
- Tests: `KnowledgeDocumentsPilotTest`, `KnowledgeBaseTest`, `SystemContentTrashTest`, `TranslationParityTest`, `InfoTipGuardTest`, `AdminNavigationClustersTest`.

### Sales automation and follow-ups pilots (2026-11-23)

- CRM → Sales automation: all 14 existing metrics remain, now bilingual with 2 cards per phone row, 3 on tablets and 5 per desktop row in the previous vertical card design, a 0.5rem gap and no caption lines inside the cards; AI runs use two-line rows/phone cards with status, reason, model, cost and token facts. Review is primary; Open inbox/Dismiss are icons.
- CRM → Sales follow-ups: compact due rows/phone cards with trigger, step, status, reason, sent time, Open inbox and confirmed Cancel.
- `SalesAutomation`/`SalesFollowUps` add page classes/headings; shared `sales-automation.blade.php` gets a list wrapper; scoped `zz-sales-*` CSS lives in `theme.css`. Metrics/formulas, queries, filters, actions and crm permissions are unchanged.
- Tests: `SalesOperationsPilotTest`, `CrmSalesAutomationTest`, `SalesFollowUpScheduleTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/sales-automation-pilot/`, `docs/design/sales-followups-pilot/`.
- **Redesign page 8 (2026-12-28) replaces the follow-ups lines above:** tabs Scheduled / Needs review / Sent / Cancelled / All (`HasTabs`, `?tab=`) in place of the status filter; Open inbox on the row, Cancel reminder under ⋯; the offer as Checkout link or Quotation; stored reasons shown in the admin's language (`SalesFollowUpService::reasonText()`); the default page view.

### Support chat pilot (2026-11-23)

- CRM → Support chat: surface tabs, one compact settings card, desktop two-column/phone stacked fields, card saved answers and card-only recent chats with message bubbles.
- Phone/WhatsApp fallback help and saved-answer keyword help are ⓘ icons. `SupportChatSettings` adds a bilingual page heading and `zz-support-page`; scoped `zz-support-*` CSS lives in `theme.css`. Per-surface settings, access, handoff and limits are unchanged.
- Tests: `SupportChatTest`, `InfoTipGuardTest`. Captures: `docs/design/support-chat-pilot/`.

### WhatsApp Web login pilot (2026-11-23)

- CRM → WhatsApp Web Login: visible read-only callout, four ⓘ how-it-works tiles, compact bridge form, stacked phone fields/actions and channel cards with 2×2 saved facts.
- `WhatsAppWebLogin` adds a bilingual page heading and `zz-wa-web-page`; scoped `zz-wa-*` CSS lives in `theme.css`. Archive, QR linking, logout, bridge settings, polling and super-admin access are unchanged.
- Tests: `WhatsAppWebArchiveTest`, `InfoTipGuardTest`, `TranslationParityTest`. Captures: `docs/design/whatsapp-web-login-pilot/`.

### Replies from the ERP on a QR-linked number (2026-12-23)

- Off for every number. **CRM → WhatsApp Web Login**, on the number's card: **Turn on replies from the ERP** (tick the risk box), then **Turn on AI auto-reply** if wanted, **Sending limits**, **Resume sending** after a pause.
- Path: `ConversationMessengerService` → `WhatsAppWebSender` → bridge `POST /sessions/{id}/messages` → queue in `whatsapp-bridge/src/sender.js` → `send_status` / `send_paused` webhook. Who may be answered: `WhatsAppWebSendPolicy`. Rules: `docs/whatsapp-web-rules.md`.
- Chat minimum order: **Integrations → Auto Messaging → Minimum order quantity in chats** (used when a product's own MOQ is 1 or blank).
- Deploy: redeploy the **bridge app** as well as the ERP (the old bridge cannot send), then `php artisan migrate` (`2026_12_23_100000_add_whatsapp_web_sending`).
- Verify: `php artisan test --filter=WhatsAppWeb` and `npm test` in `whatsapp-bridge/`; on a phone test with a chat marked as a staff test first.

### Email inbox pilot (2026-11-23)

- CRM → Email inbox: bilingual page title/ⓘ summary; the existing full-screen mailbox keeps folders, list and conversation together on desktop and one pane on phones. Inbox, Starred, Sent and Drafts are listed; Snoozed, Scheduled, Spam, Trash and All mail open under More.
- Phone conversation toolbar wraps so actions, assignee/status and star are never clipped. Scoped mail overrides live at the end of `theme.css`; page title/help are in `EmailInbox`.
- Tests: `EmailInboxPageTest`, `EmailsMenuTest`, `InfoTipGuardTest`, `TranslationParityTest`. Captures: `docs/design/email-inbox-pilot/`.

### Email inbox settings pilot (2026-11-23)### Email inbox settings pilot (2026-11-23)

- CRM → Email inbox settings uses compact sections and phone-friendly label/rule actions; the page heading uses the shared ⓘ.
- Mailbox add/switch, forwarding token/test mail, provider readiness, signature/behaviour/AI settings, labels, rules, import, AI log, validation, company scope and settings access are unchanged. Scoped `zz-mail-settings-*` CSS lives in `theme.css`.
- Tests: `EmailInboxSettingsPilotTest`, `EmailInboxSettingsPageTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/email-inbox-settings-pilot/`.

### Email Templates pilot (2026-11-23)### Email Templates pilot (2026-11-23)

- CRM → Email Templates uses scrolling chip tabs, compact collapsed message sections and a full-width phone Save changes. The page heading uses the shared ⓘ.
- Template definitions/placeholders, preview, suggested wording, test email, custom templates, order-email rules, validation, audit log and access are unchanged. Scoped `zz-templates-*` CSS lives in `theme.css`.
- Tests: `EmailTemplatesPilotTest`, `EmailTemplatesTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/email-templates-pilot/`.

### Email delivery pilot (2026-11-23)### Email delivery pilot (2026-11-23)

- CRM → Email delivery now wraps the site picker and provider block in compact cards and keeps the existing responsive usage report. The page heading uses the shared ⓘ.
- Provider detection, usage/cost calculations, free limit, month switch, Amazon SES/Email Setup links, company scope and settings access are unchanged. Scoped `zz-delivery-*` CSS lives in `theme.css`.
- Tests: `EmailDeliveryPilotTest`, `EmailDeliveryPageTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/email-delivery-pilot/`.

### AI / Team Activity pilot (2026-11-23)### AI / Team Activity pilot (2026-11-23)

- CRM → AI / Team Activity uses compact switch rows and card-only phone cards; customer/time, change, source, reason/note, back-to-AI, by and Open inbox remain. Scoped `zz-activity-*` CSS is in `theme.css`.
- `ConversationActivity` adds `getHeading`/`getPageClasses`; source/date filters, polling, mode labels, Open inbox and CSV export are unchanged.
- Tests: `ConversationActivityPilotTest`, `ConversationModeTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/conversation-activity-pilot/`.

### Connect WhatsApp App pilot (2026-11-23)### Connect WhatsApp App pilot (2026-11-23)

- CRM → Connect WhatsApp App uses compact Meta App Credentials and Connect a Number cards, two-column desktop fields, full-width phone actions, InfoTip hints and a Saved secret badge.
- Meta Embedded Signup JS, credential save/encryption, super-admin access, callback, coexistence channel creation/reuse and notifications are unchanged. Scoped `zz-connect-wa-*` CSS is in `theme.css`.
- Tests: `ConnectWhatsAppPilotTest`, `EmbeddedSignupTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/connect-whatsapp-app-pilot/`.

### Amazon SES pilot (2026-11-23)### Amazon SES pilot (2026-11-23)

- CRM → Amazon SES keeps the five numbered sections but uses compact provider cards, checklist hint InfoTips, identity/suppression rows and phone-friendly actions. `zz-ses-*` styles are scoped in `theme.css`.
- AWS key handling, per-site credentials, account facts, identity/DNS data, tracking, suppression, audit logs, super-admin removal and the Email delivery link are unchanged.
- Tests: `AmazonSesPilotTest`, `AmazonSesPageTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/amazon-ses-pilot/`.

### Setup checklist pilot (2026-11-23)### Setup checklist pilot (2026-11-23)

- CRM → Setup checklist uses a compact progress panel and compact step rows/cards. Step hints are in the shared ⓘ; mobile Set up/Open buttons are full width.
- `AiSetupChecklist` adds `getHeading` with the shared ⓘ; scoped `zz-setup-*` CSS is in `theme.css`. Nine steps, detail counts, links, live/practice mode and Go live actions are unchanged.
- Tests: `AiSetupChecklistPilotTest`, `AiSetupChecklistTest`, `PracticeModeTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/setup-checklist-pilot/`.

### AI Inbox Report pilot (2026-11-23)### AI Inbox Report pilot (2026-11-23)

- CRM → AI Inbox Report uses compact 2-column phone / 3-column desktop KPI cards, a compact reasons list and card-only channel figures on phones. The same nine measures, period switch and formulas are unchanged.
- `AiInboxReport` adds `getHeading` with the shared ⓘ; the custom `zz-air-*` styles live in `theme.css`. Tests: `AiInboxReportPilotTest`, `AiInboxReportTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/ai-inbox-report-pilot/`.

### Unanswered questions (redesigned 2026-12-28)

- CRM → Unanswered questions lists, for 30 days, the chats the AI handed over because it had no verified answer: customer and time, the question, and under it why it was handed over. The row button is Add FAQ answer; Add to knowledge base and Open inbox are under ⋯. Search takes a name or number.
- The app's own handover reasons are shown in the reader's language; reasons the AI wrote are shown as written.
- `UnansweredQuestions` with the view `filament/pages/unanswered-questions.blade.php`; the phone card is `filament/unanswered-questions/card.blade.php` on the shared `x-record-card`.
- The query, FAQ / knowledge creation, FAQ cache clearing, company scope and crm permissions are unchanged. Test: `UnansweredQuestionsPilotTest`.

### To chase (redesigned 2026-12-28)

- CRM → To chase is a table with tabs: All, Cart, Checkout, Lead (where the person stopped) and Contacted. Each row shows the customer and number, where they stopped, what they wanted and when; the row button is WhatsApp, with Call and Mark contacted / Undo under ⋯. Phones get a card whose number can be tapped to call.
- `ToChaseService::views()` gives every tab's list from one read. A source tab is built from that source alone, so its time and detail are that source's.
- The 7 / 14 / 30 days choice is the filter; search takes a name or number, Bangla digits too. The page explanation is in the shared ⓘ heading.
- Ordered-after-interest exclusion, one row per phone, the contacted hide / return rule, company scope and crm permissions are unchanged.
- Tests: `ToChasePilotTest`, `ToChaseListTest`, `BladePagesInfoTipTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures of the earlier layout: `docs/design/to-chase-pilot/`.

### Needs attention pilot (2026-11-22)

- CRM → Needs attention now has compact desktop rows with customer/opened time, reason/note, waited/Late, first reply, handled by and outcome. Phones use card-only items with the same facts, Open inbox/Open lead primary and Claim/Done direct icon actions.
- The page heading uses the shared ⓘ for the queue explanation. Search is first on phones, followed by the filter control, active filters and cards.
- `NeedsAttention` adds `getHeading` and `getPageClasses`; `resources/views/filament/pages/needs-attention.blade.php` is the page view and `filament/needs-attention/card.blade.php` is the phone card. Scoped `zz-attention-*` CSS is in `theme.css`.
- Search/filter queries, 15-second polling, Open inbox/Open lead, Claim, Done, response target, company scope and `crm.view`/`crm.manage` permissions are unchanged. No KPI strip, create/edit page or Trash was added.
- Tests: `NeedsAttentionPilotTest`, `AttentionQueueTest`, `AiHandoverRulesTest`, `CrmTrashTest`, `AdminNavigationClustersTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/needs-attention-pilot/`.
- **Redesign page 7 (2026-12-28) replaces the above where they differ:** tabs Waiting / Late / Given to me / Done / All (`HasTabs`, `?tab=`); one row button (Open inbox or Open lead), Claim and Done under ⋯; no First reply column (who answered sits under the waiting time); Outcome and Closed only on Done and All; times in the admin's language; the default page view (the pilot's own page view is gone).

### Agent Desk pilot (2026-11-22)

- CRM → Agent Desk now uses a compact Instructions card, Test chat card and version history. On desktop About/Voice sit side by side and Test chat is beside the editor; phones stack them and make the test controls full width.
- The three block hints moved from grey lines to the shared ⓘ icon. The draft save/discard state stays in the Instructions footer; versions use compact Live/meta rows with Open in editor and confirmed Make live again.
- `resources/views/filament/pages/agent-desk.blade.php` carries the `zz-agent-*` layout and `theme.css` holds its scoped desktop/phone rules. `AgentDesk` only tightens the textarea row counts; no service, model, validation, rate limit, publish/restore, test-chat or permission rule changed. No KPI strip was added.
- Tests: `AgentDeskPilotTest`, `AgentDeskTest`, `AdminSettingsPagesInfoTipTest`, `AdminNavigationClustersTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/agent-desk-pilot/`.

### Inbox pilot (2026-11-22)

- CRM → Inbox remains a layout exception: the three-pane chat workspace, message bubbles, composer, polling, filters, AI controls and order links are unchanged. The shared header now leaves **Use AI suggestion** as the only primary action; the channel selector and test-chat control are neutral.
- A selected conversation is a quiet tinted row with a primary left edge. On phones the thread heading spans the first line and the back control, status and reply-window badges move underneath; the below-1280px rule is scoped in `resources/css/filament/admin/theme.css`.
- `resources/views/filament/pages/inbox.blade.php` adds bilingual chrome around the existing workspace without moving the grid, poll, message log or composer. `app/Filament/Pages/Inbox.php` translates the page title/navigation and action notifications.
- Search, status/unread/assignment filters, manual conversation, send/retry, internal notes, order links, quick replies, reply windows, read state, assignment, conversation state, AI takeover/practice mode, read-only access, company scope and permissions are unchanged. No KPI strip, record cards, table or Trash was added.
- Tests: `InboxPilotTest`, `InboxPageTest`, `InboxSmoothnessTest`, `ConversationModeTest`, `PracticeModeTest`, `CrmTrashTest`, `AdminNavigationClustersTest`, `TranslationParityTest`, `InfoTipGuardTest`. Captures: `docs/design/inbox-pilot/`.

### Chat Channels pilot (2026-11-22)

- CRM → Chat Channels now has pinned New chat channel, search, Provider/Active filters, compact desktop rows with channel/company/provider, external ID, diagnostics, active state and conversations, and card-only phone channels with last webhook and Edit/`⋯`. Test & Subscribe sits under `⋯`.
- Create/edit use Chat Channel and Credentials & Webhook Setup cards. Secret fields stay blank until replaced; the existing conditional validation, InfoTips and secret-preservation logic remain.
- `ListConversationChannels` / `TrashedConversationChannels` use `HasListPageDesign`; `ConversationChannelResource` provides the phone `ViewColumn`, and `filament/conversation-channels/list-card.blade.php` carries the card. Trash uses Restore primary and permanent delete under `⋯`.
- Meta credentials/Test & Subscribe, provider/external-ID uniqueness, superadmin-only access, Trash/webhook behavior, company scope and permissions are unchanged. No KPI strip was added.
- Tests: `ChatChannelsPilotTest`, `ConversationChannelResourceTest`, `CrmTrashTest`, `AdminNavigationClustersTest`, `TranslationParityTest`, `InfoTipGuardTest`.

### Quick Replies pilot (2026-11-22)

- CRM → Quick Replies now has pinned New quick reply, search, an Active filter, compact desktop rows with shortcut/body excerpt, active state and updated time, and card-only phone quick replies with a bookmark tile and Edit primary.
- Create/edit use one Quick Reply card; the existing Shortcut/Body InfoTips and dirty-only save flow remain. Trash uses Restore primary and permanent delete under `⋯`.
- `ListQuickReplies` / `TrashedQuickReplies` use `HasListPageDesign`; `QuickReplyResource` provides the phone `ViewColumn`, and `filament/quick-replies/list-card.blade.php` carries the card. Inbox insertion, active filtering, company scope, Delete → Trash and permissions are unchanged. No KPI strip was added.
- Tests: `QuickRepliesPilotTest`, `QuickReplyTest`, `CatalogTrashTest`, `TranslationParityTest`, `InfoTipGuardTest`, `AdminNavigationClustersTest`.

### Storefront Settings pilot (2026-11-22)

- The list now has pinned New site, compact desktop site rows with company/site type, domain/verification, theme/homepage, Published/Draft and launch readiness, and card-only phone site cards with missing setup and Edit/`⋯` actions. Preview/Open sit under `⋯`.
- Create/edit keep the existing section-navigation settings page, sticky save and all sections/rules. `ListStorefrontSettings` uses `HasListPageDesign`; `StorefrontSettingResource` supplies the compact table and `filament/storefront-settings/list-card.blade.php` supplies the phone card.
- Blade/Next.js rules, readiness, domain verification, settings fields/sections, Preview/Open, company scope and permissions are unchanged. No KPI strip or Trash was added.
- Tests: `StorefrontSettingsPilotTest`, `PhaseFourAdminPagesTest`, `StorefrontClusterInfoTipTest`, `AdminNavigationClustersTest`, `TranslationParityTest`, `InfoTipGuardTest`.

### Media Hub pilot (2026-11-22)

- Settings → Media Hub now renders a responsive gallery with five cards per row on wide desktops and two per row on phones. Each card has a square thumbnail, filename, size/uploaded time and company context when viewing all companies.
- Individual cards have no Delete button. Selecting images reveals the bulk action control in the section header; **Bulk actions** opens **Delete selected**, with the existing permanent-delete confirmation. Select all/Deselect all and the selected count remain visible.
- Upload Images stays pinned; search, Media Hub picker reuse, per-company scoping, bulk delete, upload compression/validation and access rules are unchanged. There is still no create/edit page or Trash because media deletion permanently removes the file.
- `MediaResource` uses a Filament `Stack` + content-grid layout and `filament/media/card.blade.php`; no model or delete rule changed.
- Tests: `MediaHubPilotTest`, `MediaHubTest`, `MediaHubBackfillTest`, `ResourceAccessGuardTest`, `TranslationParityTest`, `InfoTipGuardTest`, `AdminNavigationClustersTest`.

### Payment Methods pilot (2026-11-22)

- The list has pinned New payment method, search, Type and Active filters, compact desktop rows with method/account, type, company, active state and sort order, and card-only phone methods with type icons and instruction excerpts. Existing sort reorder stays.
- Create/edit use Payment Method and conditional Manual transfer details cards; type/name validation, COD / online-gateway uniqueness including Trash, InfoTips and the dirty-only save flow remain. The Edit header has Save changes and Delete.
- `ListStorefrontPaymentMethods` / `TrashedStorefrontPaymentMethods` use `HasListPageDesign`; `StorefrontPaymentMethodResource` provides the phone `ViewColumn`, and `filament/storefront-payment-methods/list-card.blade.php` carries the card. Trash uses Restore primary and permanent delete under `⋯`.
- Reseller-only filtering, checkout visibility, account/instructions, company scope and permissions are unchanged. No KPI strip was added.
- Tests: `StorefrontPaymentMethodsPilotTest`, `ResellerPaymentMethodsTest`, `CatalogTrashTest`, `TranslationParityTest`, `InfoTipGuardTest`, `AdminNavigationClustersTest`.

### FAQs pilot (2026-11-22)

- CRM → FAQs now has pinned New FAQ, search, an Active filter, compact desktop rows with question/answer excerpt, keywords, active state and updated time, and card-only phone FAQs with keyword chips and Edit primary.
- Create/edit use FAQ and Matching cards; the existing answer/keyword InfoTips and dirty-only save flow remain. Trash uses Restore primary and permanent delete under `⋯`.
- These are the same company FAQs used by the storefront contact page and the keyword-based AI auto-reply shortcut. Question/answer text, matching, active state, Delete → Trash, company scope and permissions are unchanged. No KPI strip was added.
- Tests: `CompanyFaqsPilotTest`, `CatalogTrashTest`, `ResourceAccessGuardTest`, `TranslationParityTest`, `InfoTipGuardTest`, `AdminNavigationClustersTest`.

### Storefront Pages pilot (2026-11-22)

- The list has pinned New page, search, a Published/Draft filter, compact desktop rows with cover thumbnails and card-only phone pages. Each card shows title, slug, excerpt, site, published/draft state, sort order and updated time; Edit is primary.
- Create/edit use Page, Cover image, Content and SEO cards. The existing rich editor, image upload/editor, Media Hub picker, InfoTips, slug validation and dirty-only save flow remain; the Edit header has Save changes and Delete.
- `ListStorefrontPages` / `TrashedStorefrontPages` use `HasListPageDesign`; `StorefrontPageResource` provides the cover/phone `ViewColumn`s, and `filament/storefront-pages/list-card.blade.php` carries the mobile card. Trash uses Restore primary and permanent delete under `⋯`.
- Site scope, publishing/404 behavior, slug uniqueness including Trash, SEO, media, Delete → Trash, company scope and `canManageSettings` access are unchanged. No KPI strip was added.
- Tests: `StorefrontPagesPilotTest`, `StorefrontSiteContentTest`, `PhaseFourAdminPagesTest`, `CatalogTrashTest`, `TranslationParityTest`, `InfoTipGuardTest`, `AdminNavigationClustersTest`.

### Hero Slides pilot (2026-11-22)

- The list has a pinned New hero slide, search, an Active filter, compact desktop rows with a cover thumbnail and card-only phone banners. Each card shows heading/eyebrow/subheading, active status, site/company, theme, sort order, destination and optional schedule; Edit is primary.
- Create/edit use Slide, Images, Content and Schedule cards. The existing image upload/editor, Media Hub picker, Fit-to-frame toggle, InfoTips, theme/template/site controls and dirty-only save flow remain; the Edit header has Save changes and Delete.
- `ListStorefrontSlides` / `TrashedStorefrontSlides` use `HasListPageDesign`; `StorefrontSlideResource` provides the cover/phone `ViewColumn`s, and `filament/storefront-slides/list-card.blade.php` carries the mobile card. Trash uses Restore primary and permanent delete under `⋯`.
- Banner pagination display, theme/template tagging, site scope, scheduling, image specs, Delete → Trash, company scope and `canManageSettings` access are unchanged. No KPI strip was added.
- Tests: `StorefrontSlidesPilotTest`, `StorefrontSlideTest`, `CatalogTrashTest`, `TranslationParityTest`, `InfoTipGuardTest`, `AdminNavigationClustersTest`.
- **Any picture size (owner request 2026-12-20):** the two slide uploads no longer resize to the theme's banner size and offer a free crop first (`StorefrontSlideResource::SLIDE_IMAGE_MAX_EDGE`, 3840 px, is the only cap, shape kept). The ZamZam websites (Next.js, own repositories) show a slide with no text whole, full width, at its own shape (`docs/api/storefront-api.md` → `GET /slides`). Verify with `php artisan test --filter=StorefrontSlideTest`.

### Product Reviews moderation pilot (2026-11-22)

- The desktop list shows product, customer/order, rating stars, comment, status and submitted time in compact rows; phones show card-only review cards with a rating tile, quoted comment, Approve primary and Reject under `⋯`.
- `ListProductReviews` / `TrashedProductReviews` use `HasListPageDesign`; `ProductReviewResource` feeds the compact table and `filament/product-reviews/list-card.blade.php` supplies the phone card. Trash uses Restore primary and permanent delete under `⋯`.
- Search, status filter, bulk Approve/Reject, Delete → Trash, company scope and `canManageSettings` access are unchanged. No create/edit/view page or KPI strip was added.
- Tests: `ProductReviewsPilotTest`, `ProductReviewTest`, `CatalogTrashTest`, `TranslationParityTest`, `InfoTipGuardTest`, `AdminNavigationClustersTest`.

### Vouchers list and form pilot (2026-11-14)

- `VoucherListData::cards()` + `filament/vouchers/list-kpis.blade.php` feed the four KPI cards; `ListVouchers::getTabs()` provides All/Pending/Verified/Paid; `filament/vouchers/list-card.blade.php` is the phone card.
- `VoucherResource` form sections use `zz-pv zz-pf-card`; Notes & Attachments is a persisted fold. Workflow/permissions/saving remain in the existing resource/service.
- The Fund Transfers fold lives in `FundTransfersWidget` + `resources/views/filament/vouchers/fund-transfers.blade.php` (`zz-ft-*` CSS), with `ftStatus`, approve/reject actions and the `?type=fund_transfer` form default.
- Voucher view (`ViewVoucher`) uses the identity/amount header, fact cards, voucher details, approval trail, notes and attachments card; `VoucherViewData` carries the recorded values, and `VoucherInfolist` draws it.
- Tests: `VouchersPilotTest`, `FundTransfersWidgetTest`, `VoucherViewDesignTest`, plus the existing voucher workflow, trash, isolation, translation and InfoTip suites.

### Scan returns and courier return webhooks (2026-11-21)

- **Courier → Scan returns** (`App\Filament\Pages\ScanReturns`, view `filament/pages/scan-returns.blade.php`): scan the invoice barcode / QR (camera or USB scanner), the courier tracking code or consignment id, or type the invoice number. It shows the receipt and a count form (good / damaged pieces per item); only counted pieces go back in stock through `ReturnedGoodsService::checkIn()`, the same rule as the order page's "Put returned goods back in stock". An order the courier did not report as returned is first marked Returned with a reason; a cancelled order only gets its parcel marked received.
- **Webhooks:** `CourierService::updateStatus()` calls `expectReturnedParcel()`, which makes one `courier_returns` row (status `expected`) per booking when the courier says Returned, Cancelled for a parcel that had left, or `partial_delivered_return_*`; the last scan that leaves nothing to count sets it to `received`. A courier-reported Cancelled (a status that carries the courier's own word, `$providerStatus`) also cancels the order; a staff click on the booking does not.
- Verify: `php artisan test --filter=ScanReturnsTest`, plus `OrderReturnedStockTest`, `Courier*`, `TranslationParityTest`, `InfoTip`.

### Order samples, description views and import, order popup draft, popup buttons (2026-11-28)

- **Samples on an order.** The order page (view and edit) has a **Samples** tab beside Payments History (`SamplesRelationManager`, table `order_samples`, `App\Models\OrderSample`, `OrderSampleService`): **Record a sample** with the day, how it was handed over (office / sent / other), what was given (product or typed name, quantity, several lines), who took it and a note. A product picked from the list leaves stock and its cost is booked as the order's **Sample Product Cost**; a sample sent by courier keeps the courier, the parcel / tracking ID, a tracking link and who paid the delivery charge (the shop's charge is the order's **Sample Delivery Cost**). Changing, deleting (to the table's Trash) and restoring a record keep stock and costs right; a record the stock cannot cover is refused. Verify: record an office sample and a courier sample, check the product's stock and the Associated Costs tab, delete and restore; `tests/Feature/OrderSampleTest.php`.
- **Description fields.** `DescriptionEditor::pair()` / `components()` gives a rich description the **Visual / HTML / Markdown** buttons and **Import a file** (`.md`, `.html`; 2 MB). Used on the product description, storefront page content and documentation article content; use it for any new rich description. What is saved is the editor's HTML; every source goes through the editor's sanitiser (`DescriptionFormats`). Verify: product edit, HTML view, change, Visual view; Import a file; `tests/Feature/DescriptionEditorTest.php`, `tests/Unit/DescriptionFormatsTest.php`.
- **Order popup draft.** The phone bottom bar's **Create New Order** popup is kept saved as a draft order once it has a customer and a product (`OrderPopupDraftService`); Create Order replaces the draft with the real order, closing the popup leaves the draft in Orders; silent (no customer message, no staff alert), no stock, no paid amount. Verify: open the popup, pick a customer and a product, close it, find the draft in Orders; `tests/Feature/OrderPopupDraftTest.php`.
- **Phone Save bar and popups.** The floating Save bar now also notices selects, toggles and pickers (Livewire `data`). On a phone every popup keeps its buttons in view above the bottom bar (`theme.css`, "Popups on a phone").

- **Product cost price permission (2026-12-07).** `inventory.view_cost_price` ("Inventory: See product cost price", ticked per role in User Roles; a Super Admin always has it). Without it a product's cost price, the stock value and the total purchase cost figures, the stock report's cost column and the CSV export's cost column are hidden, and saving or importing products keeps the stored cost. Check with `User::currentCanSeeCostPrice()`.

- **Order lines for variable products (2026-12-12).** The order form's Items section has **Add several variations** (pick a variable product, a quantity per variation). The invoice and the order summary card (PDF, picture, WhatsApp text) show a variable product ordered in 2+ variations as the product once with a row per variation (`App\Support\OrderItemGroups`).

### AI Content Creation (2026-12-29)

- **AI Tools → Content Creation** (`App\Filament\Resources\AiContentDrafts\AiContentDraftResource`, model `AiContentDraft`, soft-deleted): drafts of social posts, product descriptions, ad text and SMS offers. Permission `ai_tools.content_creation` (Gate rule in `AppServiceProvider`); no built-in role but Super Admin holds it.
- **Writing** (`App\Services\Ai\ContentWriter`, own AI settings tool `content_creation`, no legacy key): only the product's real details and the person's notes are given to the model; prices come from the product.
- **Steps, each pressed by a person:** approve → make a picture (`ProductImageDrafter`, review rules apply, nothing attached) → create a paused ad (`CreateMetaAdCampaign?draftId=`). Editing a text removes its approval.
- **Writing style** (`App\Services\Ai\AiWritingStyle`, `ai_tools.writing_style`): language and brand voice appended to the content, ad assistant and landing page prompts; empty means unchanged.
- Verify: `php artisan test --filter='ContentCreation|AiToolMenu'`.

### AI tools: shared rules (2026-12-29)

- **Every text AI feature calls `App\Services\Crm\AiLlmClient`** (Anthropic Messages or any OpenAI-compatible Chat Completions). Check the returned `problem` (`cut_off` / `refused`) before using the text; `AiLlmClient::problemMessage()` is the sentence to show. It adds room for models that think first and refuses a switched-off model with its replacement.
- **Switched-off models** are listed with dates in `App\Support\AiModelCatalog`; add a provider's new shutdown there. Settings pages show it under each model field (`App\Filament\Support\ModelEndCallout`).
- Verify: `php artisan test --filter='AiLlmClientTest|AiModelCatalogTest|AiAutoReplyTest'`.
- **Image providers** (`App\Services\ImageGeneration`): OpenAI GPT Image, Google Gemini "Nano Banana" (Interactions API), OpenRouter, custom; Stability AI is switched off. What a profile can do depends on its model (`ImageProviderResolver::profileSupports()`); background removal needs `gpt-image-2.6-*` or `gemini-nano-banana-3`. Verify: `php artisan test --filter='ImageGeneration|GenerateImageJob|ImageProvider'`.
- **Video providers** (`App\Services\VideoGeneration`): Google Gemini Omni and a custom async endpoint; Stability is switched off. A status check that fails temporarily is retried until the deadline. Verify: `php artisan test --filter=Video`.
- **Language:** AI jobs keep the requester's language (`App\Jobs\Concerns\KeepsRequesterLocale`), so stored errors and notifications match the screen that started them.
- **Testing a connection:** every AI key field has a **Test** button (`App\Filament\Support\AiTestAction`, `App\Services\Ai\AiConnectionCheck`). Text and voice send one tiny request; image and video providers are only asked about their model (free). The saved key is used only when the address is unchanged.
- **Daily check:** `php artisan ai:check-models` (07:40) looks at every switched-on connection of every company (`App\Services\Ai\AiModelCheck`) and tells Super Admins about a switched-off model or a refused key, at most once a week for the same problem. Verify: `php artisan test --filter=AiProviderCheckTest`.
- **Usage log and budget:** every AI call is recorded in `ai_usage_logs` through `App\Services\Ai\AiUsage` (text calls: `AiLlmClient::logAs(AiUsage::X, $companyId)`; a new AI feature must add its constant and call it). `App\Services\Ai\AiBudget` holds the monthly budget (`ai_tools.budget`); a blocked budget throws `AiBudgetExceeded` before anything is sent. Screen: Reports → AI usage.
- **Scheduled helpers (both off by default):** `ads:weekly-review` (Sunday 09:15) for ad accounts with "Weekly AI review" on, and `ai:draft-product-images` (01:40) for companies with draft pictures on under Image Governance. Drafts and notifications only. Verify: `php artisan test --filter=AiAutomation`.
- **Review gate:** every output is registered in the Media Hub, so a picker or reuse path must leave out `App\Support\UnclearedAiMedia::paths()` (pending or rejected files).
- **Slow text jobs:** an offer's AI landing page (`GenerateLandingPageJob`) and the ad recommendations (`GenerateAdRecommendationsJob`) run on the queue, one at a time per offer / ad account, and notify whoever asked. Verify: `php artisan test --filter=BackgroundAiGeneration`.
