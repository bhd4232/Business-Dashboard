# Catalog & Inventory
> Last checked: 2027-01-02 (b), branch `claude/jolly-davinci-nph2kb` (app supplier account: `Api\MobileApp\OfficeSupplierAccountController::show`, route `GET api/v1/app/office/warehouse/suppliers/{company}/{supplier}`, reads `SupplierAccountService::statement()`, `PurchaseReceipt`, `SupplierPayment`; test `MobileAppSupplierAccountTest`)
> Last checked: 2027-01-02, branch `claude/jolly-davinci-nph2kb` (ERP audit: app stock card `GET api/v1/app/office/inventory/{company}/products/{product}/card` in `Api\MobileApp\OfficeInventoryController::stockCard`; `OfficeProductsController` sends `cost_price` only with `User::canSeeCostPrice()`; `docs/mobile-app/ERP-AUDIT-2027-01.md`)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (purchase section phone cards `filament/{containers,shipments,supplier-account-adjustments,supplier-imports}/list-card.blade.php`; `ShipmentResource::statusLabel/modeLabel`)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (category, warehouse and pool cards: localized numbers and dates, status chip only when inactive)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (stock desk phone cards `filament/stock-desk/ledger-card.blade.php`; localized numbers and dates on the four stock pages)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (bulk stock phone cards `filament/products/bulk-stock-card.blade.php`; product list and Trash use `HasCardListPage`)
> Last checked: 2026-12-26, branch `claude/wonderful-planck-li886q` (`purchase_status_transitions.happened_on`: the day picked in the step pop-up, `PurchaseStatusTransition::happenedAt()`; `PurchaseWorkflowService::transition()` takes the date; `correctStep()` changes a finished step's date and note, with `POST office/{purchases,warehouse/imports,trade/imports}/{company}/{purchase}/step-date` for the app)
> Last checked: 2026-12-24, branch `feature/product-page-report` (product view page shows `Widgets/ProductReportPanel`; see "Reports module" in accounts-finance.md)

> Last checked: 2026-12-27, branch `feature/ims-app-owner-test` (Selling API follows `User::canSeeCostPrice()`: `profit` / `margin_percent` / `cost` null, `attention.loss` empty, no `sort=profit`, `can.cost_price`; Profit report 403 without it; `sellingReport()` PDF via `ReportExportService::pdfData()` + `BanglaPdf`)
> Last checked: 2026-12-24 (c), branch `feature/ims-app-warehouse-selling` (Selling "Needs a look": `SellingFigures::attention()` (loss + `stock <= reorder_level`), `products(..., $sort)`, `productPrevious()`, product `reorder_level` / `low_stock`)
> Last checked: 2026-12-24 (b), branch `feature/ims-app-warehouse-selling` (Selling second part: `SellingFigures::profit()` / `products()` / `product()` / `previousRange()` / `previous()` / `lost()` / `customers()` / `dues()` / `resellers()` / `collected()`; `OfficeWarehouseController::sellingProducts()` / `sellingProduct()` / `sellingDues()` / `sellingReport()`; routes `office/warehouse/selling/products[/{product}]`, `/dues`, `/report/{type}`; `ReportService::collectedBetween()`)
> Last checked: 2026-12-24, branch `feature/ims-app-warehouse-selling` (app Warehouse → Selling: `App\Ims\Warehouse\SellingFigures` (range / totals / sources / trend / products / stages / door), `OfficeWarehouseController::selling()` + `canSalesFigures()`, route `GET office/warehouse/selling`, `warehouse/home` `can_selling` / `can_orders` / `selling`; `OfficeOrdersController::orders` `source` / `site` / `counted` / `period` filters, `counts.waiting`, `narrowed`; `customers` `company_id`; `ReportService::salesBetween()`)
> Last checked: 2026-12-18, branch `claude/dazzling-bohr-8pn3aq` (`product_variants.translations`: a variation's Bangla name, `ProductVariant::websiteLabel()`, product form *Bangla name of this variation*)
> Last checked: 2026-12-17 (product weight: `ProductViewData` variant weights + `kg()`, `ProductCsvService` `weight_kg` column, mobile `OfficeProductsController` `weight_kg`; `Order::totalWeightKg()` / `courierWeightKg()` feed Pathao / RedX bookings)
> Last checked: 2026-12-14, branch `claude/tender-volta-lo31ln` (banks only NCC / Al-Arafah with a "remember" tick; Manager portal `office/trade/imports/{company}/{purchase}/pi-details` + `/bank-letter`; web `ViewPurchase` advance follows the factory-pickup rule. 2026-12-13: import papers: `BankRequestLetter` LC / TT bank letter as PDF + Word, `ProformaInvoiceDocx`, `BankCopyCheck` guard on LC / TT copies, `purchases.bank_letter`, app endpoints `…/pi-details`, `…/bank-letter`, `documents/pi?format=docx`; leaving factory pickup asks for an LC / TT copy; since 2026-12-26 it can be skipped)
> Last checked: 2026-12-07 (product cost prices, stock value and the cost report/CSV columns need `inventory.view_cost_price`; Super Admin always; `User::currentCanSeeCostPrice()`)
> Last checked: 2026-12-11, branch `feature/ims-app-manager-portal` (Manager portal M3: the import journey and LC code shared by the CEO Warehouse and the Manager app in `App\Ims\Warehouse\ImportJourneyActions` / `LcFileActions` / `ImportPermissions`; `PurchaseWorkflowService::receiveNow()`; `LcFileService::formRules()` / `paperPdf()`; new `TradeGoodsInService`; `OfficeTradeImportController` under `office/trade/imports|lc-files|serials`)
> Last checked: 2026-12-11, branch `claude/trusting-ptolemy-xyfoy5` (stock desk, Noor Solar move step 1b part 2: `Services\Inventory\StockDeskService`, page `Filament\Pages\StockDesk` + widget `Pages\StockDeskWidgets\StockDeskSummary`, `stock_movements.unit_price` / `customer_name` / `customer_phone` / `lead_id` / `created_by`, `LowStockAlertService::notifyIfCrossed()` called from `StockMovementService::syncProductStock()`, permission `inventory.sell`) Also (from main): 2026-12-07 (product cost prices, stock value and the cost report/CSV columns need `inventory.view_cost_price`; Super Admin always; `User::currentCanSeeCostPrice()`)
> Last checked: 2026-12-10 (c), branch `feature/ims-app-warehouse-2` (import journey: `purchases.transport_mode` sea / air with its own air steps (`Purchase::AIR_FLOW`, `flow()`, `transitions()`); `purchase_attachments` + `PurchaseAttachment` (LC / TT copy, factory documents, other); `ImportTrackerSync` moves LC stage / shipment / container forward on each step; `ImportPapers`; `PurchaseQuickCreate` shared by the web form and the app's new supplier / item; web Upload paper + Import papers card; Trade Portal LC scans)
> Last checked: 2026-12-10 (b), branch `feature/ims-mobile-app` (import alerts: `App\Ims\Warehouse\ImportAlerts` — late = ETA passed before the port, stuck = at the port past 4 free days; warehouse home `late_count` / `port_overdue_count` / `money_in_imports`; import rows and detail carry `eta`, `days_late`, `days_at_port`, `port_overdue`)
> Last checked: 2026-12-10, branch `feature/ims-app-warehouse` (Warehouse Command Center completion: `LcFileAttachment` model + `lc_file_attachments` table for private LC paper/scan uploads; `OfficeWarehouseController` company row/filtering, purchase creation, step logistics update, LC create/update/upload)
> Last checked: 2026-11-22, branch `claude/funny-lamport-a3a61v` (product website fields: `ProductSpec`, `ProductDocument`, `ProductWebsiteSections`, `availability_mode`, `show_price`)
> Last checked: 2026-11-22, branch `feature/erp-pages-pilot` (Media Hub uses a responsive 5/2-card gallery; per-card Delete removed in favour of header bulk actions; permanent file deletion, upload, picker reuse, scoping and permissions unchanged)
> Last checked: 2026-11-22, branch `feature/erp-pages-pilot` (Product Reviews use compact moderation rows/phone cards; Approve primary, Reject under `⋯`, Restore-first Trash; no model, visibility, bulk-action or permission change)
> Last checked: 2026-11-22, branch `feature/erp-pages-pilot` (Product list/view show media thumbnails; desktop rows 40px and view 88px, phone cards 44px and view full-width 4:3; missing-image initials fallback and card-only phone list; no model, query, stock, pricing or permission change)
> Last checked: 2026-11-22, branch `feature/erp-pages-pilot` (Transfer history uses compact report rows and phone transfer cards; no query, filter, stock or permission change)
> Last checked: 2026-11-21, branch `feature/erp-pages-pilot` (Stock by warehouse uses compact report rows and phone cards; no stock query, low-stock or permission change)
> Last checked: 2026-11-21, branch `feature/erp-pages-pilot` (Shared Stock Pools list/create/edit/Trash and the Bulk link tool use compact pool/matching cards; no pool, stock-sync, delete/restore or permission change)
> Last checked: 2026-11-21, branch `feature/erp-pages-pilot` (Stock Movements list/view/create/edit and the Transfer stock dialog use compact cards; no model, stock rule, permission or no-delete change)
> Last checked: 2026-11-21, branch `feature/erp-pages-pilot` (Warehouses list/create/edit/Trash use compact cards and phone cards; no model, guard, stock-link or Trash rule changed)
> Last checked: 2026-11-21, branch `feature/erp-pages-pilot` (Categories list/view/form/Trash use compact cards and phone cards; no model, storefront fallback, product-link or Trash rule changed)
> Last checked: 2026-11-19, branch `ccr-842c0724-ddqvqb` (Bangla versions of product and category text: `Product`, `Category` use `HasTranslations` with a `translations` JSON column; `App\Filament\Forms\BanglaCompanion` adds the Bangla field with its AI icon in the product form, its Quick Edit and the category form; the product page's "Translate all to Bangla" button fills them)
> Last checked: 2026-11-18, branch `claude/upbeat-franklin-hy6fhr` merged with `origin/main` (T9: `SupplierOrder`, `PurchaseReceipt` and `SupplierAccountAdjustment` are soft-deleted; their lines are hidden with them; `Trashed*` pages; restore re-books stock in one transaction; Products view page uses the card/fold design: identity/fact cards, details, wholesale, variations, media, description, and stacked Stock Movement History/Videos folds; list/form pilot from 2026-11-14 is unchanged)
> Last checked: 2026-11-16, branch `feature/erp-pages-pilot` (Suppliers pilot: compact list/phone cards, identity/facts view, open-card form, Restore-first Trash; Tier B keeps its plain header)
> Last checked: 2026-11-16, branch `feature/erp-pages-pilot` (Purchases list pilot: KPI/tabs, compact rows/phone cards, View primary + `⋯`, Restore-first Trash; existing purchase view/wizard/edit unchanged)
> Last checked: 2026-11-15, branch `feature/erp-pages-pilot` (Products view page now uses the card/fold design: identity/fact cards, details, wholesale, variations, media, description, and stacked Stock Movement History/Videos folds; list/form pilot from 2026-11-14 is unchanged)
> Last checked: 2026-11-12, branch `feature/amazon-supplier-import` (Amazon.com/.ae/.co.uk/.de/.in support through the config source registry; Amazon Twister parser; catalog-only imports with inactive products; before it: review popup variation preview; before it: browser-side media upload fallback; before it: Phase 6 warehouse reports)
> Last checked: 2026-11-05, branch `claude/order-management-features-nafks7` (Purchase view page, Create purchase wizard, Edit purchase redesign, out-of-stock products hidden from the storefront and resellers)
> Last checked: 2026-11-03, branch `claude/upbeat-franklin-hy6fhr` (T5b: `Product` is soft-deleted; `ProductTrashService` moves its orders and purchases to Trash with it, `TrashedProducts` page; T5a: purchases and stock pools are soft-deleted; `PurchaseItem` and `LcFile` hide the rows of a purchase in Trash; `StockPoolMembership`; `StockMovementService::syncProductStock` works by product id; the stock movements list has no bulk delete); before it: 2026-11-01 (T4a: suppliers soft-deleted; delete = Trash, phase T3: soft deletes on this module's catalog / storefront / CRM rows); before it: 2026-10-25, branch `feature/trade-portal-landed-cost` (Trade Portal landed cost and machine serials)

## What it does
The Catalog & Inventory module manages products, variants, categories, digital media assets, and stock lifecycle across warehouses and companies. It implements an immutable stock movement ledger where on-hand quantities are strictly computed from transactional movements (opening, purchase, sale, return, damage, adjustment, and internal transfers). It provides multi-company physical inventory sharing through Stock Pools, allowing different companies to sell from the same physical stock without inventory drift. For purchasing and supply chain operations, it tracks suppliers, import purchase orders with detailed China-to-BD landed costs, shipping containers, and customs tracking. Additionally, it provides batch operations for bulk stock updates, product setup onboarding, and CSV import/export capabilities.

## Where to start
- `app/Models/Product.php` — Core product model supporting simple and variant products, tier pricing, and preorder flags.
- `app/Models/Warehouse.php` — A physical stock location; one default per company (Main Warehouse seeded for existing companies).
- `app/Models/StockMovement.php` — Ledger entry recording quantity adjustments, sales, returns, and damages with company + warehouse scoping.
- `app/Services/StockMovementService.php` — Business service calculating signed stock totals, per-warehouse stock, synchronizing pooled inventory, and enforcing damage rules.
- `app/Models/ProductVariantWarehouseStock.php` — Splits a variation's live stock counter across warehouses.
- `app/Models/StockPool.php` — Cross-company inventory bridge linking multiple product rows to a single physical stock source.
- `app/Models/Purchase.php` — Import purchase tracking international shipping expenses, LC/PI references, and unit cost breakdowns.
- `app/Filament/Resources/Products/ProductResource.php` — Primary Filament resource for managing products, prices, and variant attributes.
- `app/Filament/Resources/StockPools/StockPoolResource.php` — Admin interface for configuring cross-company shared inventory pools.
- `app/Services/ProductCsvService.php` — CSV importer and exporter for catalog listings and stock levels.

## Files

### Models
| Path | What it does |
| --- | --- |
| `app/Models/Product.php` | Product entity with pricing tiers, MOQ, preorder settings, and company scoping. |
| `app/Models/ProductVariant.php` | Product variant entity storing distinct SKUs, attribute sets, and variant-level stock. |
| `app/Models/Warehouse.php` | Physical warehouse master (`name`, `code`, address/contact, `is_default`, `is_active`); default moves atomically, Main Warehouse is created with every company, and a warehouse used by purchases/orders/stock history (or the default) cannot be deleted. |
| `app/Models/ProductVariantWarehouseStock.php` | Per-variation, per-warehouse stock counter (`product_variant_id` + `warehouse_id` unique); a variation's own `stock` stays the company total. |
| `app/Models/PurchaseStatusTransition.php` | One purchase import milestone row (from/to status, the day it happened `happened_on`, scoped company, user, note) drawn as the purchase status history; `happenedAt()` falls back to `created_at`. |
| `app/Models/SupplierImport.php` | A product page captured by the paired Alibaba/1688 extension (`payload`, source, `status`, created purchase). |
| `app/Models/SupplierImportToken.php` | Pairing code / long token pair for the extension (HMAC code hash, SHA-256 token hash, expiry, last use). |
| `app/Models/SupplierImportMedia.php` | Private image/video the extension uploaded when the marketplace CDN blocked the ERP; attached to a capture and copied into product media on import. |
| `app/Models/ProductVideo.php` | Extra imported product videos (`path`, `sort_order`); the first one is also copied to `products.video_path`. |
| `app/Models/Category.php` | Hierarchical product taxonomy with company-scoped slugs and icons. Soft-deleted (T3): a category in Trash keeps its slug and its products keep their link. |
| `app/Models/Media.php` | Central media library records tracking uploaded image files, hashes, and mime types. |
| `app/Models/StockMovement.php` | Transactional inventory movement record (sale, return, damage, transfer, adjustment); a warehouse transfer's two legs share `transfer_group`. |
| `app/Models/StockPool.php` | Shared stock group linking products across companies to a physical source product. Soft-deleted (T5a): a pool in Trash is empty (its products went back to their own ledgers) and remembers them in `member_product_ids`; Restore links them again, unless the source product is gone or in another pool. |
| `app/Services/ProductTrashService.php` | Product to Trash (plan T5b): `blockers()` (more than 2 orders, money received or shipped/completed orders, returned/refunded orders, pool source; reason "Test product" lifts the first two), `moveToTrash()` trashes the product's orders and purchases and leaves its pool, `restoreFromTrash()` brings back exactly those (`products.trash_cascade`), `tryMoveToTrash()` for screens. |
| `app/Filament/Resources/Products/Pages/TrashedProducts.php` | Trash page of products. |
| `app/Services/StockPoolMembership.php` | Who is in a pool: `sync()` (the resource's old `syncMembers`), `release()` (pool to Trash), `assertCanRestore()` / `restoreMembers()` (Restore). |
| `app/Models/PurchaseReceipt.php`, `PurchaseReceiptItem.php`, `app/Models/SupplierOrder.php`, `SupplierOrderItem.php`, `app/Models/SupplierAccountAdjustment.php` | Goods the supplier delivered, what he took from our stock, and the cash / shipping / ad-cost entries of his account (read by `SupplierAccountService`). Soft-deleted (T9): a receipt or order in Trash has released / given back its stock and is out of the account (its lines are hidden by the global scopes `receiptNotInTrash` / `orderNotInTrash`); Restore re-books the stock in one transaction and is refused with a reason when the stock is not enough; an entry in Trash is out of the account. Trash pages `Pages/TrashedPurchaseReceipts.php`, `Pages/TrashedSupplierOrders.php`, `Pages/TrashedSupplierAccountAdjustments.php`; need `purchasing.delete`. |
| `app/Models/Purchase.php` | Supplier purchase orders with China-to-BD landed freight and duty cost fields and a destination `warehouse_id`. The import flow is `Purchase::FLOW` (8 sea steps after Draft) or `Purchase::AIR_FLOW` (8 air steps: China airport → Dhaka airport → customs cleared) by `transport_mode` (`flow()`, `transitions()`; sea / air can change only up to factory pickup, `canChangeTransportMode()`); `nextStatus()` / `canTransitionTo()` enforce it, `attachments()` holds the journey's papers (`PurchaseAttachment`) and `statusTransitions()` holds the history. Soft-deleted (T5a): in Trash its stock movements are gone and its amount is out of the supplier's balance (the `deleted` hook, as a delete always did); Restore works both out again (restoring saves the model); its number stays reserved; a save while in Trash leaves the stored totals alone (`PurchaseWorkflowService::sync`). Trash page `Pages/TrashedPurchases.php`; needs `purchasing.delete`. |
| `app/Models/PurchaseItem.php` | Line items associated with a purchase order, tracking unit costs and quantities. A global scope `purchaseNotInTrash` hides the lines of a purchase in Trash (`LcFile` has the same scope); queries that use raw tables or joins (`AccountBalanceService::newShipmentValue`, `ReportService::topSuppliers`, `ProjectFinancials`) add `deleted_at IS NULL` themselves. |
| `app/Models/Container.php` | Shipping container tracking departure, arrival, and shipping line status. |
| `app/Models/Shipment.php` | Logistics shipment linking purchases to containers and transport modes. Stays on its list when its purchase is in Trash (`purchase()` is `withTrashed()`); shipments themselves are still deleted for good. |
| `app/Models/Supplier.php` | Vendor records tracking balances, purchase history, and payment ledgers. Soft-deleted (T4a, Trash page): purchases and payments keep pointing at a supplier in Trash (`->withTrashed()`), its balance still re-syncs, and the supplier CSV import restores a match from Trash. |
| `app/Models/SupplierPayment.php` | Financial payment vouchers issued to suppliers against purchases. |
| `app/Models/ProductCarousel.php` | Curated product groupings displayed in storefront slider carousels. Soft-deleted (T3). |
| `app/Models/ProductSpec.php` | One row of a product's specification table (`label`, `value`, Bangla versions in `translations`, `sort_order`); saving or removing one refreshes the website (`RefreshesProductOnWebsite`). |
| `app/Models/ProductDocument.php` | A file a visitor can download from the product page (`kind` datasheet / manual / warranty / other, `title`, `path` on the public disk, Bangla title in `translations`); deleting the row deletes the file. |
| `app/Models/ProductReview.php` | Product reviews with approval statuses and ratings: a customer's (with order) or a website visitor's (no order or customer; optional `title`, `author_role`, `company_name`; only while the site's `guest_reviews_enabled` is on). Soft-deleted (T3): a review in Trash still counts as "already reviewed" (unique customer + product + order). |

### Services
| Path | What it does |
| --- | --- |
| `app/Services/StockMovementService.php` | Computes signed stock sums, per-warehouse stock (`stockForProductInWarehouse`), validates sales/damage against the movement's warehouse, synchronizes pool balances, and prepares movements. |
| `app/Services/WarehouseTransferService.php` | Moves stock between two warehouses as one negative and one positive adjustment in a transaction; both legs store the same `transfer_group`, and source validation refuses more than the source shelf holds. |
| `app/Services/SupplierImportService.php` | Validates marketplace page/media hosts from `config/supplier_import.php`, creates either an Upcoming/pre-order product + Draft purchase or an inactive catalog-only product from a reviewed capture, and queues media import. |
| `app/Jobs/ImportSupplierMediaJob.php` | Downloads allowed supplier images to company media, keeps up to five videos, compresses each with FFmpeg when available, and fills `image`, `gallery_images`, `video_path` and `product_videos`. It first uses the extension's private `supplier_import_media` uploads and only falls back to the CDN URL for missing files. |
| `app/Services/OrderStockCheckService.php` | Validates inventory availability during checkout and order status transitions. |
| `app/Services/LowStockAlertService.php` | Generates system notifications when inventory dips below configured reorder levels. `notifyIfCrossed()` (called by `StockMovementService::syncProductStock()` for every simple / pooled product) sends the bell + app alert `inventory.low_stock` to `inventory.view` staff once, when the stock falls to or below a `reorder_level` above 0 (after commit; a failure is logged, never blocks the stock change). |
| `app/Services/Inventory/StockDeskService.php` | The stock desk (Noor website's `inventory.ts`): `record()` goods in (`purchase`) / sale / return / count correction (`adjustment` = counted − current, note required) as ledger rows with price, buyer, lead and `created_by`; `canRecord()` (sale / return: `inventory.sell` or `inventory.create`; in / adjust: `inventory.create`), `seesBuyingPrices()` (`inventory.update`), `ledgerQuery()` / `ledgerTotals()` by Dhaka dates, `summary()` (today, month net of returns, profit when every cost and price is known, 7 days, low stock, stock value, top 5 in 30 days). Variable products are refused (their stock lives on the variations). |
| `app/Services/PurchaseWorkflowService.php` | Books purchase stock on Received, records supplier balances, sets landed costs, and advances a purchase one milestone at a time (`transition()`, which then calls `ImportTrackerSync`); `changeTransportMode()` switches sea / air before the goods leave China; `receiveNow()` walks every step left to Received through `transition()` (the app's "Goods arrived", 2026-12-11). |
| `app/Services/PurchaseQuickCreate.php` | The purchase form's "new supplier" and "new product" pop-ups (rules + saving), shared by `PurchaseForm` and the app's `warehouse/suppliers` / `warehouse/products` endpoints. |
| `app/Ims/Warehouse/ImportTrackerSync.php` | One tap keeps the trackers together: each purchase step moves the LC stage, the shipment status and the container status forward (`STEP_TARGETS`), never back, skipping what does not exist; an uploaded LC copy marks the LC file `lc_opened`. |
| `app/Ims/Warehouse/BankRequestLetter.php` | The bank request letter made from an import's PI (owner 2026-12-13): LC opening ("Request for Opening Letter of Credit", with margin) or TT payment, to NCC Bank or Al-Arafah Islami Bank only (branch typed, kept for next time when "remember" is ticked); PDF (`resources/views/purchases/documents/bank-letter.blade.php`, letterhead + signature) or Word (`phpoffice/phpword`); keeps the choices on `purchases.bank_letter` and prefills a bank's branch / account / margin from its last remembered letter in the company. |
| `app/Ims/Warehouse/ProformaInvoiceDocx.php` | The PI as a Word file, the same blocks as `purchases/documents/pi.blade.php`. |
| `app/Ims/Warehouse/BankCopyCheck.php` | Guard on uploaded `lc_copy` / `tt_copy` papers: a kind marker (SWIFT / pacs.008 / MT103 / UETR, or Documentary Credit / MT700 …) and at least one fact of the import (supplier name, PI no., PI amount in USD). PDF text via `smalot/pdfparser`; photos and scanned PDFs via the Smart Scan vision model (`ExpenseScanConfigService`), refused when it is not set up. Called by `ImportPapers::storePurchasePaper()`. |
| `app/Ims/Warehouse/ImportPapers.php` | Stores a journey paper (`PurchaseAttachment`) or an LC scan (`LcFileAttachment`): PDF / JPG / PNG up to 10 MB, private company storage. Used by the app API, the purchase page and the Trade Portal LC page. |
| `app/Models/LcFile.php` | The Trade Portal's LC file of a purchase (`Purchase::lcFile()`, one per purchase): opening bank, margin, bank trade office + BIN, insurer and cover note, PSI, goods description, used-machine flag, this shipment's weights / packages / CBM, carrier, vessel, B/L, container, seal, paper dates, `stage` (`STAGES`), `doc_status` (`DOC_STATUSES`), and `attachments()` (`LcFileAttachment`); `missingFor($document)` lists the empty fields of each paper (`DOCUMENTS`). |
| `app/Models/PurchaseAttachment.php` | A paper of an import's journey (`kind`: `lc_copy`, `tt_copy`, `factory_documents`, `other`), private company storage under `purchases/{id}` via `CompanyStorageService`; `email_attachment_id` set when saved from the mailbox; the file is removed when the row is deleted (no delete screen yet). |
| `app/Models/LcFileAttachment.php` | Private company-scoped uploaded LC paper/scan (`PDF`, `JPG`, `PNG` up to 10 MB) stored via `CompanyStorageService::putPrivate()`; auto-deletes underlying private file on row deletion (`BelongsToCompany`). |
| `app/Models/LandedCostLine.php` | A cost of an import beyond the goods on the LC file's worksheet (`KINDS` with default `SOURCES`: C&F agent, owner, bank, other). Kept apart from the purchase's own cost fields, which the ERP adds to the purchase total and the supplier's due. |
| `app/Services/LandedCostService.php` | Landed cost worksheet: goods = LC value × `lc_files.exchange_rate` (else the purchase lines' buying price) + cost lines = total; shared over the purchase lines by FOB USD, else buying price, else quantity (last line takes the rounding); `applyToStock()` writes each landed unit cost to the product's `cost_price` and stamps `landed_cost_applied_at`. Never changes the purchase total or supplier due. |
| `app/Models/MachineSerial.php` | A machine serial number: product, the purchase it came with, the Delivery Challan it left on (null = in the shop). |
| `app/Services/MachineSerialService.php` | Adds serials to a purchase (not more than its quantity of the item, unique per item), sets a challan's serials (not more than the challan's quantity), frees them when the challan is cancelled (`DeliveryChallanService::cancel()`). |
| `app/Services/LcFileService.php` | Saves the LC file form: LC / PI / CI numbers and dates, ports, delivery terms and country of origin to the purchase, address and contacts to the supplier, the rest to the `LcFile`; `nextStage()`, `formData()`; `formRules()` = every web form field (used by the Manager app, 2026-12-11); `paperPdf()` renders one of the five papers (web `TradeLcDocumentController` and the app). |
| `app/Services/TradeGoodsInService.php` | The web Trade "Goods in" save (`create()`, used by `CreateGoodsIn`), the app's version that receives through the journey (`createThroughJourney()`), "+ supplier" (`addSupplier()`) and the goods text (`goodsText()`). |
| `app/Ims/Warehouse/ImportJourneyActions.php` | The import journey endpoints' work shared by the CEO Warehouse (`purchasing.*`) and the Manager app (`trade.purchases`), told apart by `ImportPermissions`: show, advance, correct a step's date, logistics, PI/CI/PL PDF, sea / air, LC / TT, journey papers, row and detail payloads. |
| `app/Ims/Warehouse/LcFileActions.php` | The LC file and Landed cost endpoints' work shared by the CEO Warehouse and the Manager app: show, next stage, scans, papers (422 with what is missing), cost lines, bank rate, apply. |
| `app/Services/ProductCsvService.php` | Parses product import spreadsheets and streams CSV catalog exports. |
| `app/Services/SupplierCsvService.php` | Manages CSV import and export for supplier contact and balance data. |
| `app/Services/SupplierReportService.php` | Aggregates purchase totals, payments, and outstanding balances for supplier PDF reports. |
| `app/Services/ProductSetupService.php` | Manages system installation state, onboarding status, and demo mode flags. |

### Filament Clusters, Resources, Pages & Widgets
| Path | What it does |
| --- | --- |
| `app/Filament/Clusters/Inventory.php` | Navigation cluster for products, categories, stock ledgers, and media hub. |
| `app/Filament/Clusters/Purchasing.php` | Navigation cluster for purchases, suppliers, shipments, and containers. |
| `app/Filament/Resources/Products/ProductResource.php` | Filament resource for catalog management, pricing, and variants. |
| `app/Filament/Resources/Products/Schemas/ProductWebsiteSections.php` | The product form's website sections: Website listing, Specifications (relationship repeater), Downloads (relationship repeater with a public-disk file, PDF / Office / ZIP / image only, 10 MB) and Search engine text; every text through `BanglaCompanion::pair()`. |
| `app/Filament/Resources/Products/Pages/ListProducts.php` | Product listing table with KPI/tabs, search, category filtering, export actions and card-only phone lists. |
| `app/Filament/Resources/Products/Tables/ProductsTable.php` | Product list columns, filters and actions; the Image column uses `table-thumbnail.blade.php`, and the phone card is hidden from `md`. |
| `resources/views/filament/products/table-thumbnail.blade.php` | Desktop product thumbnail with an initial-tile fallback for a missing or failed image. |
| `resources/views/filament/products/list-card.blade.php` | Phone product card with a 44px image/initial tile, status, stock/reorder and price. |
| `app/Filament/Resources/Products/Pages/CreateProduct.php` | Create form for new simple or variable catalog items. |
| `app/Filament/Resources/Products/Pages/EditProduct.php` | Edit page for product data, variant matrices, and media. |
| `app/Filament/Resources/Products/Pages/ViewProduct.php` | Product view page with the approved identity/fact/card/fold layout; the identity image is an 88px desktop thumbnail and a full-width 4:3 image on phones, with an initials/icon fallback; relation managers render as stacked folds. |
| `app/Filament/Resources/ProductReviews/ProductReviewResource.php` | Storefront review moderation list: product, customer/order, stars, comment, status and submitted time; Approve primary and Reject under `⋯`; no create/edit/view. |
| `app/Filament/Resources/ProductReviews/Pages/ListProductReviews.php` | Compact review list layer with Trash action and card-only phone rows. |
| `app/Filament/Resources/ProductReviews/Pages/TrashedProductReviews.php` | Restore-first review Trash with permanent delete under `⋯`. |
| `resources/views/filament/product-reviews/list-card.blade.php` | Phone review card with rating tile, quoted comment, status and submitted/trash time. |
| `app/Filament/Resources/Products/Support/ProductViewData.php` | Read-only product view data: image/gallery URLs, prices, stock facts, tiers, variants, status and labels. |
| `resources/views/filament/products/view-*.blade.php` | Product view head, facts, details/wholesale, variations, media and description partials. |
| `resources/views/filament/products/ledger-relation-manager.blade.php` | Product support-table fold used by Stock Movement History and Videos. |
| `app/Filament/Resources/Products/RelationManagers/ProductVideosRelationManager.php` | Read-only product **Videos** fold listing every imported clip (`product_videos`) with an Open action. |
| `app/Filament/Resources/Products/Pages/BulkUpdateStock.php` | Bulk inventory update tool allowing rapid tabular stock level adjustments. |
| `app/Filament/Resources/Products/Widgets/ProductStatsOverview.php` | Dashboard widget showing total catalog count, out-of-stock items, and low-stock counts. |
| `app/Filament/Resources/Categories/CategoryResource.php` | Category taxonomy management with hierarchy and icon selection. Has a Trash page (`Pages/TrashedCategories.php`, T3). |
| `app/Filament/Resources/StockMovements/StockMovementResource.php` | Stock movement ledger resource for manual adjustments and historical audit; each row shows its warehouse. The list header has **Transfer stock** (two adjustment movements via `WarehouseTransferService`). |
| `app/Filament/Resources/Warehouses/WarehouseResource.php` | Warehouse master under Inventory (list/create/edit, default + active toggles, Trash page `Pages/TrashedWarehouses.php`); guards the default and any warehouse with history from deletion. |
| `app/Filament/Pages/StockDesk.php`, `app/Filament/Pages/StockDeskWidgets/StockDeskSummary.php`, `resources/views/filament/pages/stock-desk.blade.php` | Inventory → **Stock desk** (`inventory.view`): header actions Sale / Goods in / Return / Count correction (each shown per `StockDeskService::canRecord()`), summary cards (profit and stock value only with `inventory.update`), ledger table with Dhaka date range (default this month) and entry filter, totals line. |
| `app/Filament/Pages/WarehouseStockReport.php` | Inventory → **Stock by warehouse**: product search, warehouse filter (default preselected), **Low stock only** toggle (warehouse quantity at or below the product's reorder level), on-hand in that warehouse and company-wide total; variable products use their per-warehouse counters. |
| `app/Filament/Pages/WarehouseTransferHistory.php` | Inventory → **Transfer history**: one row per `WarehouseTransferService` transfer (date, product/variation, from and to warehouse, quantity, note, warehouse/product filters), read from the paired ledger legs by `transfer_group`. |
| `app/Filament/Resources/StockPools/StockPoolResource.php` | Resource for creating and managing cross-company shared inventory pools. |
| `app/Filament/Resources/StockPools/Pages/BulkLinkStockPools.php` | Tool for rapidly linking corresponding products into stock pools. |
| `app/Filament/Resources/Media/MediaResource.php` | Central Media Hub resource for asset browsing and reuse; responsive gallery cards (5 desktop / 2 phone), pinned upload, header bulk Delete (no per-card Delete), permanent file deletion and Media Hub picker integration. |
| `app/Filament/Resources/SupplierImports/SupplierImportResource.php` | Hidden Purchasing resource listing extension captures (15-second poll), the pairing-code modal and **Review & import** (name, cost, sale price, quantity, pre-order %, supplier, warehouse). The review popup previews the captured variations, has **Create the detected variations**, and **Create a draft purchase too** (off = inactive catalog-only product). The **Pair browser extension** popup has **Download extension (.zip)** (`SupplierImportExtensionDownloadController`, route `admin.supplier-import.extension`); page headers do not repeat it. |
| `app/Filament/Resources/Purchases/PurchaseResource.php` | Purchase order management, landed cost entry, and receipt workflows. |
| `app/Filament/Resources/PurchaseReceipts/Tables/PurchaseReceiptsTable.php` | Compact goods-receipt rows, View primary action, Edit under `⋯` and phone cards. |
| `app/Filament/Resources/SupplierOrders/Tables/SupplierOrdersTable.php` | Compact supplier-order rows, View primary action, Edit under `⋯` and phone cards. |
| `app/Filament/Resources/SupplierOrders/Schemas/SupplierOrderInfolist.php` | Identity/facts/Order/Goods/Totals view built from the supplier-order cards. |
| `app/Filament/Resources/PurchaseReceipts/Schemas/PurchaseReceiptInfolist.php` | Identity/facts/Receipt/Goods/Totals view built from the purchase-receipt cards. |
| `app/Filament/Resources/Purchases/Tables/PurchasesTable.php` | Compact purchase rows, phase tabs, View primary action, Edit/documents under `⋯` and phone cards. |
| `app/Filament/Resources/Purchases/Support/PurchaseListData.php` | Four Purchases KPI values inside ModuleGuard. |
| `app/Filament/Resources/Purchases/Pages/ListPurchases.php` | Adds the KPI/tabs/content layer to the existing import/new/trash actions. |
| `app/Filament/Resources/Purchases/Pages/CreatePurchase.php` | Create purchase as five steps (owner request 2026-11-05): `HasWizard` with `Schemas/PurchaseWizard::steps()` (Supplier, Items with a product search box, Costs, Trade documents, Review). Header Save as draft; last step Create & add another / Create purchase (confirm when Received); Cancel confirms only when something was typed. Numbers for the Review step and item cards come from `Purchases/Support/PurchaseWizardData`; views `resources/views/filament/purchases/wizard-*.blade.php`. The Edit page uses `PurchaseForm` (two-column layout), whose builders (supplier, product search, item cards, costs) the wizard shares. |
| `app/Filament/Resources/Purchases/Pages/EditPurchase.php` | Edit purchase (redesign 2026-11-05): layout in `Schemas/PurchaseForm::configure()` (top card `edit-head`, main column, sticky side column with Status / Payment / `edit-summary`); header Save + Generate PI/CI/PL/View, phone-only footer Save/Cancel (`zz-pe-footer`). `Pages/Concerns/SummarisesPurchaseForm::formSummary()` feeds the views. |
| `app/Filament/Resources/Purchases/Pages/ViewPurchase.php` | The Purchase view page (owner request 2026-11-05): `content()` draws header card, main column, shipments table, note and side cards from `resources/views/filament/purchases/{head,main,side,note}.blade.php` (`.zz-pv-*` in `theme.css`; one set of blocks, phone vs wide by CSS); header actions Generate PI/CI/PL, Edit, `advanceStatus` (one import milestone at a time, optional note) and `cancelPurchase` (open purchases only). The main column draws the eight-step timeline and status history. Numbers come from `Purchases/Support/PurchaseViewData`. The shipments relation manager is editable on this page for a draft (`isReadOnly()` = status is not draft) and listens for `zz-purchase-add-shipment` from the phone sheet. |
| `app/Filament/Resources/Suppliers/SupplierResource.php` | Supplier profile management, phone, address, and balance ledgers. |
| `app/Filament/Resources/Suppliers/Tables/SuppliersTable.php` | Compact supplier rows, View primary action, Edit under `⋯` and phone cards. |
| `app/Filament/Resources/Suppliers/Support/SupplierViewData.php` | Balance/purchase/account facts for the supplier view. |
| `app/Filament/Resources/Suppliers/Schemas/SupplierInfolist.php` | Identity/facts/details view built from `resources/views/filament/suppliers/view-*.blade.php`. |
| `app/Filament/Resources/SupplierPayments/SupplierPaymentResource.php` | Records payment disbursements made to suppliers. |
| `app/Filament/Resources/Containers/ContainerResource.php` | Shipping container registry tracking tracking numbers and arrival dates. |
| `app/Filament/Resources/Shipments/ShipmentResource.php` | Shipment tracking linking containers and purchase consignments. |
| `app/Filament/Pages/ProductSetup.php` | Settings wizard configuring company product defaults and demo flags. |
| `app/Filament/Pages/SupplierReport.php` | Admin page for generating supplier statements and balance overviews. |
| `app/Filament/Widgets/LowStockProducts.php` | Dashboard widget highlighting items nearing their reorder levels. |
| `app/Filament/Concerns/PersistsProductFormData.php` | Trait preserving draft product input state across form wizard steps. |
| `app/Filament/Concerns/SelectableFromMediaHub.php` | Trait allowing image pickers to pull directly from the centralized media library. |
| `app/Filament/Forms/Components/CategoryIconPicker.php` | Custom form component for selecting visual icons for categories. |

### Controllers
| Path | What it does |
| --- | --- |
| `app/Http/Controllers/Admin/ProductCsvController.php` | Handles product CSV export, blank template downloads, and bulk uploads. |
| `app/Http/Controllers/Admin/SupplierCsvController.php` | Handles supplier CSV export and template generation. |
| `app/Http/Controllers/Admin/SupplierReportPdfController.php` | Generates downloadable PDF statements for selected suppliers. |
| `app/Http/Controllers/Api/V1/SupplierImportController.php` | Receives a capture; attaches the extension's uploaded media ids and stores the original URLs as the fallback. |
| `app/Http/Controllers/Api/V1/SupplierImportMediaController.php` | `POST /api/v1/purchase-import/media`: validates and stores one browser-uploaded image/video privately for the paired company. |
| `app/Http/Controllers/Admin/PurchasePaperController.php` | `GET /admin/purchases/{purchase}/papers/{attachment}` (`purchases.papers`): opens a journey paper; purchase viewers, or `trade.lc` holders when the purchase has an LC file. |
| `app/Http/Controllers/Trade/TradeLcScanController.php` | `GET trade/lc-files/{lcFile}/scans/{attachment}` (`filament.trade.lc-files.scan`, `trade.lc`): opens an uploaded LC scan. |
| `app/Http/Controllers/Admin/PurchaseDocumentController.php` | `GET /admin/purchases/{purchase}/documents/{type}` (`purchases.documents`, `pi` / `ci` / `pl`): streams the Proforma Invoice, Commercial Invoice or Packing List PDF; buttons from `Purchases/Support/PurchaseDocumentActions` (numbers filled by `PurchaseWorkflowService::ensureDocumentNumber()`, amounts in words by `App\Support\NumberToWords`). |
| `app/Ims/Warehouse/ImportAlerts.php` | When an import is late (ETA passed, not yet at the port) or stuck at the port (longer than `PORT_FREE_DAYS` = 4, Chattogram free storage); also `APPROVAL_SLA_DAYS` = 2. Used by the warehouse home, import rows/detail and the CEO business-health card (owner 2026-12-10: ERP-standard rules). |
| `app/Http/Controllers/Api/MobileApp/OfficeInventoryController.php` | Mobile app stock, purchases and suppliers (`/api/v1/app/office/inventory/*`, `purchases*`, `suppliers`): stock list with warehouse / category filters, adjust and damage, warehouse transfer (`WarehouseTransferService`), and the **stock card** (`inventory/{company}/products/{product}/card`, `inventory.view`): pieces per active warehouse and the newest 60 movements with a running `balance_after` (none for pooled products or products with variants). |
| `app/Http/Controllers/Api/MobileApp/OfficeProductsController.php` | Mobile app products (`/api/v1/app/office/products*`): list, categories, page, create, edit, photo. `cost_price` is sent, asked for and changed only with `User::canSeeCostPrice()` (`inventory.view_cost_price`), as the web `ProductForm` / `ProductsTable`; `can_see_cost_price` tells the app. |
| `app/Http/Controllers/Api/MobileApp/OfficeSupplierAccountController.php` | App Warehouse → Purchasing → Suppliers → one supplier (ERP audit A6 + A9): the web's Supplier Account (`SupplierAccountService::statement()`, `SupplierStatement::lines()`), products, newest 20 goods receipts (`PurchaseReceipt`, GRN) and payments; read only, `purchasing.view`. |
| `app/Http/Controllers/Api/MobileApp/OfficeWarehouseController.php` | Mobile app Warehouse Center & Import Journey API (W1–W6 + Command Center completion, `/api/v1/app/office/warehouse/*`): active company row & `?company_id=` scoping, home summary, new purchase creation (`purchasing.create`, `PurchaseWorkflowService`), 8-step imports with per-step transition history + logistics updates (`purchasing.update`) + PI/CI/PL PDFs, Trade Portal LC files create/edit/next-stage/scan-upload (`TradePortalCompanies`, `trade.lc`, `LcFileService::save()`, `LcFileAttachment`) + 5 PDF papers, Landed Cost worksheet + apply to stock (`trade.landed_cost`), Shipments & Containers status updates, and read-only Suppliers & Payments. |
| `app/Ims/Warehouse/SellingFigures.php` | Warehouse → Selling figures for one company (2026-12-24): the days (`range()`), totals, sales by order source and site, day/month trend, products sold most, orders in hand, the door's today figures. Counts what `ReportService::salesBetween()` counts. Second part: profit (the `profitForExport()` rule), products sold / found and one product's selling, the days before, cancelled / returned, top customers, customer dues, resellers, money collected. |

### Console Commands
| Path | What it does |
| --- | --- |
| `app/Console/Commands/BackfillMediaHub.php` | Backfills legacy product image uploads into the centralized `Media` library. |

### Views
| Path | What it does |
| --- | --- |
| `resources/views/filament/pages/product-setup.blade.php` | Blade view for product setup and onboarding settings. |
| `resources/views/filament/pages/supplier-report.blade.php` | Blade view for generating supplier financial reports. |
| `resources/views/purchases/documents/{pi,ci,pl}.blade.php` | The printed trade documents (English on purpose: they go to suppliers and banks). Company trade fields (BIN/IRC/TIN, signatory) and supplier bank fields fill the buyer and seller blocks; default wording from Company Settings → Purchase Documents. |

### Migrations (name pattern only)
- Find a table's migrations by searching `database/migrations/` for the table name: several tables are created together in one migration, so the file name does not always match the table.
- `database/migrations/*create_categories_table.php`
- `database/migrations/*create_products_table.php`
- `database/migrations/*create_stock_movements_table.php`
- `database/migrations/*create_stock_pools_table.php`
- `database/migrations/*create_suppliers_table.php`
- `database/migrations/*create_purchases_table.php`
- `database/migrations/*create_purchase_items_table.php`
- `database/migrations/*create_media_table.php`
- `database/migrations/2026_11_16_110000_create_supplier_import_media_table.php`
- `database/migrations/2026_12_10_120000_create_lc_file_attachments_table.php`
- `database/migrations/2026_12_11_090000_add_transport_mode_and_attachments_to_purchases.php`

### Tests
| Path | What it does |
| --- | --- |
| `tests/Feature/ProductStockFormTest.php` | Tests product creation with initial stock and movement creation. |
| `tests/Feature/StockMovementTest.php` | Tests ledger math, movement types, and signed stock recomputations. |
| `tests/Feature/WarehouseTest.php` | Warehouse master, default swap, Trash, company scope, resource access and delete guards. |
| `tests/Feature/WarehouseStockTest.php` | Per-warehouse ledger sums, warehouse-scoped sale validation, variant warehouse split, purchase eight-step flow, defaults and guarded deletion, low-stock filter and transfer history. |
| `tests/Feature/SupplierImportTest.php` | Pairing code/token, extension capture API (Alibaba/1688/Amazon), domain allow-list, browser media upload fallback, Amazon lookalike rejection, catalog-only import, Upcoming product + Draft purchase, Received → available, media download and review-page access. |
| `tests/Feature/StockPoolTest.php` | Tests cross-company pool transfers and mirrored balance syncing. |
| `tests/Feature/StockPoolResourceTest.php` | Tests Filament admin resource for stock pool configuration. |
| `tests/Feature/BulkLinkStockPoolsTest.php` | Tests bulk association tool for shared inventory pools. |
| `tests/Feature/BulkUpdateStockPageTest.php` | Tests bulk tabular stock adjustments in the Filament panel. |
| `tests/Feature/ProductCsvTest.php` | Tests CSV import/export parsing and validation rules. |
| `tests/Feature/ProductStockCsvTest.php` | Tests CSV-based bulk stock adjustment workflows. |
| `tests/Feature/ProductVariantTest.php` | Tests variant generation, SKUs, and attribute matrices. |
| `tests/Feature/PurchaseCreateWizardTest.php` | The five-step Create purchase page: search-to-add, totals, Save as draft, Received confirm, Create & add another, Cancel, Review lines. |
| `tests/Feature/PurchaseTest.php` | Tests purchase creation, cost field calculations, and receipt status changes. |
| `tests/Feature/SupplierCsvTest.php` | Tests supplier CSV import and sample template downloads. |
| `tests/Feature/SupplierReportTest.php` | Tests supplier balance aggregation and PDF statement generation. |
| `tests/Feature/StockDeskTest.php` | Stock desk: the four entries, sale never below 0, count correction rules, sales role limits, low-stock alert once per downward crossing, Dhaka-day ledger, summary with profit / stock value rules, the page. |
| `tests/Feature/LowStockNotificationTest.php` | Tests low-stock alert triggers when inventory crosses reorder thresholds. |
| `tests/Feature/ProductWebsiteFieldsFormTest.php` | The product form's website sections: listing facts with Bangla versions, specification rows (add / edit / remove, required fields), downloads (public disk, allowed types, file deleted with the row). |
| `tests/Feature/StorefrontApiProductWebsiteFieldsTest.php` | The API side: new card/detail fields, availability label and listing rule, hidden prices (payload, sort order, cart), specs, downloads, SEO text, company isolation, refresh webhook. |
| `tests/Feature/MediaHubTest.php` | Tests media uploads, deduplication, and attachment to catalog products. |

## Routes and panels
- **Panels**:
  - `admin` panel:
    - Inventory Cluster (`admin/inventory/*`): Products, Categories, Stock Movements, Stock Pools, Media Hub, Warehouses, Stock by warehouse, Transfer history.
    - Purchasing Cluster (`admin/purchasing/*`): Purchases, Suppliers, Supplier Payments, Containers, Shipments.
- **Admin HTTP Routes**:
  - `GET|HEAD admin/products/export/csv` (name `products.export.csv`) -> `App\Http\Controllers\Admin\ProductCsvController@export`
  - `GET|HEAD admin/products/import/sample` (name `products.import.sample`) -> `App\Http\Controllers\Admin\ProductCsvController@sample`
  - `GET|HEAD admin/products/stock/sample` (name `products.stock.sample`) -> `App\Http\Controllers\Admin\ProductCsvController@stockSample`
  - `GET|HEAD admin/suppliers/export/csv` (name `suppliers.export.csv`) -> `App\Http\Controllers\Admin\SupplierCsvController@export`
  - `GET|HEAD admin/suppliers/import/sample` (name `suppliers.import.sample`) -> `App\Http\Controllers\Admin\SupplierCsvController@sample`
  - `GET|HEAD admin/reports/supplier/{supplier}/pdf` (name `reports.supplier.pdf`) -> `App\Http\Controllers\Admin\SupplierReportPdfController`
- **Supplier import API**:
  - `POST /api/v1/purchase-import/pair` -> `App\Http\Controllers\Api\V1\SupplierImportPairController`
  - `POST /api/v1/purchase-import/items` -> `App\Http\Controllers\Api\V1\SupplierImportController@store`
  - `POST /api/v1/purchase-import/media` -> `App\Http\Controllers\Api\V1\SupplierImportMediaController@store` (Bearer extension token; multipart file)

## Data
- `products`: Product catalog table. Key columns: `id`, `company_id`, `stock_pool_id`, `name`, `slug`, `sku`, `price`, `sale_price`, `reseller_wholesale_rate` (nullable; what the reseller pays before the company cost per unit, else the lowest tier), `cost_price`, website fields `model_number`, `short_description`, `lead_time`, `moq_text` (the minimum order as text, Bangla in `translations`), `availability_mode` (`auto` default), `show_price` (default true), `meta_title`, `meta_description`, `translations` (JSON), `stock`, `reorder_level`, `moq`, `has_variants`, `is_active`, `category_id`, `barcode`, `unit`, `brand`, `supplier_url`, `awaiting_purchase_id`, `vat_rate`, `status`, `gallery_images` (JSON), `variant_attributes` (JSON), `tier_prices` (JSON), `is_preorder`, `preorder_advance_percent`, `weight_kg`, `video_path`, `created_at`, `updated_at`.
- `product_specs`: `id`, `company_id`, `product_id`, `label`, `value`, `translations` (JSON), `sort_order`.
- `product_documents`: `id`, `company_id`, `product_id`, `kind`, `title`, `translations` (JSON), `path`, `sort_order`.
- `product_variants`: Variant SKU table. Key columns: `id`, `company_id`, `product_id`, `sku`, `options` (JSON), `cost_price`, `sale_price`, `reseller_wholesale_rate` (nullable; else the variation sale price), `stock`, `images` (JSON), `is_active`, `sort_order`, `weight_kg`, `reseller_suggested_price`, `created_at`, `updated_at`.
- `categories`: Category taxonomy. Key columns: `id`, `company_id`, `name`, `slug`, `description`, `is_active`, `image`, `icon`, `tagline`, `created_at`, `updated_at`, `deleted_at` (T3).
- `media`: Centralized media library. Key columns: `id`, `company_id`, `path`, `original_filename`, `mime_type`, `size`, `uploaded_by`, `created_at`, `updated_at`.
- `stock_movements`: Immutable inventory movement ledger. Key columns: `id`, `company_id`, `warehouse_id`, `product_id`, `product_variant_id`, `type`, `quantity`, `reference_type`, `reference_id`, `transfer_group`, `note`, `reason`, `damage_source`, stock desk columns `unit_price`, `customer_name`, `customer_phone`, `lead_id`, `created_by` (all nullable), `created_at`, `updated_at`.
- `warehouses`: Physical stock locations. Key columns: `id`, `company_id`, `name`, `code` (unique per company), address/contact fields, `is_default`, `is_active`, `sort_order`, `created_at`, `updated_at`, `deleted_at`.
- `product_variant_warehouse_stocks`: Per-variation shelf split. Key columns: `id`, `company_id`, `product_variant_id`, `warehouse_id` (unique together with the variant), `stock`, timestamps.
- `purchase_attachments`: Journey papers. Key columns: `id`, `company_id`, `purchase_id`, `uploaded_by`, `kind`, `label`, `filename`, `mime`, `size`, `path`, `email_attachment_id`, timestamps.
- `purchase_status_transitions`: Purchase import history. Key columns: `id`, `company_id`, `purchase_id`, `changed_by`, `from_status`, `to_status`, `source`, `note`, timestamps.
- `supplier_import_tokens`: Extension pairing. Key columns: `id`, `company_id`, `user_id`, `label`, `token_hash`, `pairing_code_hash`, `pairing_expires_at`, `paired_at`, `last_used_at`.
- `supplier_imports`: Captured supplier pages. Key columns: `id`, `company_id`, `user_id`, `supplier_import_token_id`, `source`, `source_url`, `title`, `payload` (JSON), `status`, `purchase_id`, timestamps.
- `supplier_import_media`: Private browser uploads for a capture. Key columns: `id`, `company_id`, `supplier_import_token_id`, `supplier_import_id`, `kind`, `path`, `original_url`, `original_name`, `mime_type`, `size`, `sort_order`, timestamps.
- `product_videos`: Extra product videos. Key columns: `id`, `company_id`, `product_id`, `path`, `sort_order`.
- `stock_pools`: Cross-tenant inventory pool. Key columns: `id`, `source_product_id`, `created_at`, `updated_at`.
- `suppliers`: Vendor registry. Key columns: `id`, `company_id`, `name`, `phone`, `email`, `address`, `company_name`, `opening_balance`, `current_balance`, `is_active`, `created_at`, `updated_at`.
- `lc_files`: Trade Portal LC file per purchase (unique `company_id, purchase_id`); columns as in `LcFile::$fillable` (incl. `exchange_rate`, `landed_cost_applied_at`).
- `landed_cost_lines`: `id`, `company_id`, `lc_file_id`, `kind`, `label`, `source`, `amount`, `paid_on`, `note`.
- `machine_serials`: `id`, `company_id`, `product_id`, `purchase_id`, `delivery_challan_id`, `serial_number` (unique per company + product), `note`.
- `purchases`: Purchase orders and shipments. Key columns: `id`, `company_id`, `warehouse_id`, `supplier_id`, `purchase_number`, `purchase_date`, `transport_mode` (`sea` / `air`), `subtotal`, `discount`, `vat`, `total_amount`, `paid_amount`, `due_amount`, `status`, `update_cost_price`, `note`, `custom_costs` (JSON), `funding_sources` (JSON), `product_costs` (JSON), `created_at`, `updated_at`.
- `purchase_items`: Purchase line items. Key columns: `id`, `company_id`, `purchase_id`, `product_id`, `quantity`, `unit_cost`, `subtotal`, `allocated_cost`, `landed_unit_cost`, `short_quantity`, `damaged_quantity`, `created_at`, `updated_at`.
- `containers`: Shipping containers. Key columns: `id`, `company_id`, `container_number`, `shipping_line`, `origin`, `destination`, `status`, `estimated_departure`, `actual_departure`, `estimated_arrival`, `actual_arrival`, `notes`, `created_at`, `updated_at`.
- `shipments`: Freight consignments. Key columns: `id`, `company_id`, `container_id`, `purchase_id`, `tracking_number`, `carrier`, `transport_mode`, `status`, `shipped_at`, `estimated_arrival`, `received_at`, `notes`, `ims_delay_alerted_at`, `created_at`, `updated_at`.

## Rules that matter
- **Stock Derived from Ledger**: Product `stock` is never edited directly; it is derived and synchronized strictly from the `stock_movements` ledger via `StockMovementService`. Enforced by `app/Services/StockMovementService.php` and `app/Models/StockMovement.php`.
- **Per-Warehouse Stock**: Every stock movement carries `warehouse_id`; product `stock` stays the company-wide total. `StockMovementService::stockForProductInWarehouse()` sums one warehouse's ledger, and a sale/damage is validated against that warehouse only. Variations split their live count through `product_variant_warehouse_stocks`; a direct variant stock edit lands in the default warehouse.
- **Warehouse Default**: Each company has exactly one default warehouse (Main Warehouse seeded by migration and company creation). New purchases, orders and manual movements preselect it. The default cannot be deleted, and a warehouse with purchase/order/stock history is kept for the records.
- **Stock by Warehouse**: the read-only report reads simple products from the warehouse-filtered movement ledger and variable products from `product_variant_warehouse_stocks`; the column uses `StockMovementService::stockForProductInWarehouse()`. The **Low stock only** filter uses the equivalent SQL predicate (`WarehouseStockReport::filterLowStock()`) so filtering and paging happen in the database; shared-pool products compare the pool-wide `products.stock`.
- **Warehouse Transfers**: Stock Movement → **Transfer stock** books a negative adjustment at the source and a positive one at the destination in one transaction (`WarehouseTransferService`), so the company total is unchanged and the source shelf is validated. Both legs carry the same `transfer_group`; Inventory → **Transfer history** reads that pair as one row, and the destination is its positive leg.
- **Purchase Import Flow**: `Purchase::FLOW` is the eight-step China → warehouse journey; only moving from `warehouse_unloaded` to `received` books stock, into the purchase's warehouse, and every step is recorded in `purchase_status_transitions`.
- **Supplier-link import**: the extension (in `browser-extension/`) reads the page the owner has open; the ERP never scrapes. `config/supplier_import.php` is the allow-list for Alibaba, 1688 and Amazon page/media hosts. Pairing is a one-time six-digit code → long hashed token (`supplier_import_tokens`). A reviewed capture (`supplier_imports`) creates either a **coming_soon + is_preorder** product and Draft purchase, or an inactive catalog-only product with no purchase; `products.awaiting_purchase_id` links purchase products, and `received` flips them to available once stock > 0. Media hosts are allow-listed; the extension uploads images/videos itself (`supplier_import_media`) when the CDN blocks the server, and `ImportSupplierMediaJob` prefers those over the original URLs. Discarding a capture deletes its private uploads. Variation capture reads a group's own title/label (`Color`, `Size`, …) and the review popup previews the combinations; the reviewer can turn them off and import one simple product.
- **Cross-Company Stock Pooling**: `StockPool` models intentionally do NOT use `BelongsToCompany` or `CompanyScope` (deliberate carve-out in `MultiCompanyIsolationTest`). A pool links products from different companies to one `source_product_id`. When a pooled product moves stock, `StockMovementService::maybeCreatePoolTransfer` automatically generates equal-and-opposite `transfer` movements to keep all member companies in sync without changing pool net totals. Enforced by `app/Models/StockPool.php` and `app/Services/StockMovementService.php`.
- **Damage Source Mandate**: A stock movement of type `damage` must provide a valid `damage_source` (`customer_return`, `shipment`, or `other`). Non-damage movements must have `damage_source = null`. Enforced by `app/Services/StockMovementService.php`.
- **Variant vs Simple Stock Isolation**: For products where `has_variants = true`, stock is maintained and tracked per `product_variant_id`. Stock pooling is strictly restricted to simple products. Enforced by `app/Models/Product.php` and `app/Filament/Resources/StockPools/StockPoolResource.php`.
- **Shipment Tenant Alignment**: When assigning a `container_id` or `purchase_id` to a shipment, both the container and purchase must belong to the exact same `company_id` as the shipment. Enforced by `app/Models/Shipment.php`.
- **Landed Cost Breakdown**: China-to-BD import purchases track distinct cost fields (`machine_purchase`, `freight_to_ctg`, `duty`, `c_and_f`, `truck`, `load_unload`, etc.) which are factored into unit landed costs upon receiving the purchase. Enforced by `app/Models/Purchase.php` and `app/Services/PurchaseWorkflowService.php`.

## Links to other modules
- **core-platform.md**: All models except `StockPool` use `BelongsToCompany` and respect `CompanyScope`.
- **sales-orders-couriers.md**: Sales order creation checks inventory availability via `OrderStockCheckService`, and order fulfillment/returns create `StockMovement` records via `PutReturnedGoodsBackInStockAction`.
- **accounts-finance.md**: Supplier purchases and supplier payments generate financial vouchers and affect cash accounts.
- **storefront-blade.md**: Storefront catalog rendering, price displays, preorder flags, and stock validation query `Product` and `Category`.
- **api-integrations.md**: Website API routes export product listings, and WooCommerce sync updates product stock and prices.
- **reseller.md**: Reseller catalog links wholesale prices to `Product` and overrides customer-facing pricing.

## Related docs
- `docs/import-export.md` — Guide for CSV import and export templates for products and suppliers.
- `01_INVESTOR_MUDARABAH_MODULE_PLAN.md` — Explains landed cost structures and purchase-linked investor capital.
- `07_OFFERS_COMBO_LANDING_PAGE_PLAN.md` — Specifications for product bundle pricing and promotional reviews.

- **Out-of-stock rule (2026-11-05):** `Product::scopeAvailableToBuy()` (`stock > 0` or `is_preorder`) hides sold-out products from the Blade storefront, the Next.js feed (`StorefrontCatalogService::visibleProducts()`), reseller stores and the reseller portal. `StorefrontListingCache::forgetCompanyIfAvailabilityChanged()` runs from `StockMovementService::syncProductStock()` and `ProductVariant::syncProductStock()` when stock crosses zero.
- **Website listing rule (2026-11-22):** `Product::scopeListedOnWebsite()` = `availableToBuy()` OR `availability_mode` is `in_stock` / `incoming` / `on_request`; only the Next.js API (`StorefrontCatalogService`) uses it. `show_price` off removes the product's prices from the API and the cart refuses it (`quote_only`). Neither switch touches stock or the Blade storefront.

## Categories pilot (2026-11-21)

- `CategoryResource`, `ListCategories`, `TrashedCategories` — shared list layer, pinned New category, Active filter, compact rows and phone cards; Restore primary and permanent delete under the menu in Trash.
- `CategoriesTable` — product category + slug/tagline, product count, icon fallback and status, View primary / Edit under the menu; no change to Delete → Trash or permissions.
- `CategoryForm` — Product category / Description / Category media cards around the same image, icon, tagline and active fields.
- `CategoryInfolist` and `resources/views/filament/categories/view-{head,facts,details}.blade.php` — image/icon/initial identity, status/products/icon/updated facts and description.
- `resources/views/filament/categories/list-card.blade.php` and `zz-category-*` CSS — phone cards and table layer. No model, service, route, storefront fallback, product-link or Trash rule change.

## Warehouses pilot (2026-11-21)

- `WarehouseResource`, `ListWarehouses`, `TrashedWarehouses` — shared list layer, pinned Add warehouse, search and Default/Active filters, compact rows and phone cards; Restore primary and permanent delete under the menu in Trash.
- The table uses a building icon, two-line warehouse identity (name + address), code badge, contact/phone, Default and Status badges; Edit is primary and Delete is in a guarded `⋯` menu. The default warehouse has no Delete menu.
- `resources/views/filament/warehouses/list-card.blade.php` and `zz-warehouse-*` CSS — phone cards.
- Create/edit keep the existing Warehouse details card, InfoTip, fields and validation; the sticky form save action is the shared one. No model, service, route, guard, stock-link or permission change.

## Stock Movements pilot (2026-11-21)

- `StockMovementResource`, `ListStockMovements`, `ViewStockMovement` — translated resource/page labels, shared list layer, pinned Add movement, existing Transfer stock action and compact view title.
- `StockMovementsTable` — product/SKU or variation, warehouse, translated type, signed impact + entered quantity, reason/date, View primary and a guarded Edit menu; no Delete or bulk action.
- `resources/views/filament/stock-movements/{list-card,view-head,view-facts,view-details}.blade.php` and scoped `zz-movement-*` CSS — phone cards and compact view.
- Create/Edit use the shared sticky save action and Movement details card; the Transfer stock dialog groups the same fields in a card. No model, service, route, stock rule, permission or immutable-ledger change.

## Shared Stock Pools pilot (2026-11-21)

- `StockPoolResource`, `ListStockPools`, `TrashedStockPools` — shared list layer, pinned Link products, compact pool rows and phone cards, Edit primary / Delete under the menu; Restore primary and permanent delete under the menu in Trash.
- `CreateStockPool`/`EditStockPool` — existing Shared Stock source/member form in a card, shared sticky save action; pool membership sync and delete/release/restore are unchanged.
- `resources/views/filament/stock-pools/list-card.blade.php` and `zz-pool-*` CSS — phone pool cards.
- `BulkLinkStockPools` — companies card, shared list table layer, phone matching cards before the existing match SelectColumn, translated labels/notifications, pinned Save links; the existing suggest/save path and stock validation are unchanged.
- `resources/views/filament/stock-pools/bulk-link-card.blade.php` and `zz-bulk-pool-*` CSS — bulk matching cards. Superadmin-only cross-company behavior is unchanged.

## Stock by warehouse pilot (2026-11-21)

- `WarehouseStockReport` — compact report table with product/SKU/category identity, selected-warehouse stock, total stock and status; phone `ViewColumn` card with Low stock and reorder context.
- `resources/views/filament/pages/warehouse-stock-report.blade.php` and `resources/views/filament/warehouse-stock-report/card.blade.php` — table-only page and phone card.
- Scoped `zz-stock-report-*` CSS; existing warehouse filter, low-stock toggle, search, pagination and read-only behavior. No model, service, route, query, low-stock predicate or permission change.

## Transfer history pilot (2026-11-22)

- `WarehouseTransferHistory` — compact report table and phone `ViewColumn` card with product/SKU or variation, date, From → To warehouses, quantity and note.
- `resources/views/filament/pages/warehouse-transfer-history.blade.php` and `resources/views/filament/warehouse-transfer-history/card.blade.php` — table-only page and phone card.
- Scoped `zz-transfer-*` CSS; existing paired transfer-leg query, filters, search, pagination and read-only permission. No model, service, route, query or filter change.
