# Sales, Orders & Couriers
> Last checked: 2027-01-02, branch `claude/jolly-davinci-nph2kb` (app scan parcels and returns, ERP audit A5: `OfficeScanReturnsController` (`find`, `mark`, `count`, `parcel`, routes `office/orders/{company}/returns-scan*`); `Api\MobileApp\OfficeScanParcelsController` (`find`, `move`), routes `GET office/orders/{company}/scan`, `POST office/orders/{company}/scan/move`; reads `App\Support\ScannedOrder`, moves through `OrderStatusWorkflowService` with source `scan`; test `MobileAppScanParcelsTest`)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (risk lists have phone cards in `filament/customer-risk/`; `CustomerRiskEvent` has `customer()`)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (scan pages share `filament/courier-scan/scanner.blade.php`; handover sheet fields are a Filament form, print is a page action)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (courier status, return, webhook and settlement lists have phone cards in `views/filament/courier-logs/` and `courier-payments/`)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (courier booking view has no facts row; extra actions under the header menu)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (courier pages are menu tabs; courier dashboard simplified)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (customer payment view no longer has a facts row)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (quotation form order, delete under the header menu)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (customer list row actions, form sections)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (order list Trash is a page action under ⋯; order page button row)
> Last checked: 2026-12-27, branch `claude/inspiring-cannon-e8db84` (battery codes per unit: `order_items.serial_numbers` (JSON) set by the app's sale form and copied from a quotation; `App\Support\UnitSerials` cleans them, finds lithium products and refuses a code already sold; `OfficeOrdersController::store` accepts `items.*.serial_numbers`, `createOptions` adds `needs_serial`)
> Last checked: 2026-12-27 (order form layout in `Orders/Schemas/OrderForm.php`: items as a table repeater, Delivery and closed "More options" sections, header card on edit only; `OrderFormData::productLabel()`)
> Last checked: 2026-12-25 (duplicate orders: `DuplicateOrderService`, columns `orders.duplicate_checked_at` / `duplicate_checked_by`, tab `ListOrders::TAB_DUPLICATES`, action `notDuplicate`, `filament/orders/warnings.blade.php`; the same transaction ID twice: `PaymentTransactionCheckService`)
> Last checked: 2026-12-24 (whose order it is: `OrderBuyerService`; column `orders.delivery_address`, `Order::deliveryAddress()` / `deliveryName()` / `buyerEmail()`)
> Last checked: 2026-12-24 (courier lot count and lot stickers)

> Last checked: 2026-12-24 (b) (app orders list counts `cancelled` / `returned` (returned + refunded) and filters `status=returned`; Selling report files reuse `ReportExportService` + `reports.pdf` with the `reports.export` permission and audit)
> Last checked: 2026-12-24 (app orders list narrowed by Warehouse → Selling: `OfficeOrdersController::orders` `source` / `site` / `counted` / `period` / `from` / `to`, `counts.waiting`, `narrowed`; `customers` `company_id`; `ReportService::salesBetween()` public wrapper of the sales query)
> Last checked: 2026-12-23 (courier cost zone from the address, rates kept per parcel, `couriers:sync-costs --refresh-rates`)
> Last checked: 2026-12-17 (customer credit: table `customer_credit_entries`, `CustomerCreditEntry`, `CustomerCreditService`, `OrderPayment::METHOD_CUSTOMER_CREDIT` / `freshOrder()`, ViewOrder action `payFromCustomerCredit`; manual website payment Verify: `StorefrontPaymentService::verifyManual()`); 2026-12-17 (courier costs on orders: `CourierCostService`, `couriers:sync-costs`, columns `courier_bookings.courier_charge` / `order_costs.courier_booking_id`, provider setting "Courier charge to us" `settings.delivery_costs`, Sales / Profit report courier columns); 2026-12-17 (online money on website orders: `OnlinePaymentAlertService`, `orders:record-online-payments`, the paid checkout's Payments History row `StorefrontOrderPlacementService::onlinePaymentRow()`); 2026-12-12 (`app/Support/OrderItemGroups.php` groups an order's variation lines for the invoice and the summary card; the order form has an Add several variations action)
> Last checked: 2026-12-11, branch `feature/ims-app-manager-portal` (`DeliveryChallanService` holds the Trade challan / dues form rules, totals, options, `receiveFromBuyer()`, `printData()` and `pdf()`, shared by the web Trade pages and the app)
> Last checked: 2026-11-28 (order samples: table `order_samples`, `OrderSample`, `OrderSampleService` (stock out, order costs, courier / tracking / delivery charge), `SamplesRelationManager`; the phone order popup keeps a draft order: `OrderPopupDraftService`, `Order::$suppressPlacedNotifications`)
> Last checked: 2026-11-17 (Courier Bookings pilot: KPI/tabs, compact rows/phone cards, identity/facts view; courier workflow unchanged)
> Last checked: 2026-12-06 (the Nuport stock deduction has a "Stock already counted" SKU list, a full-list CSV `NuportStockListController`, and colours / pool pass-through that may go below zero for this job), before that: 2026-11-15 (orders imported from Nuport are taken out of stock afterwards: the Import Orders switch, the Orders list button "Stock for imported orders" (`ListOrders::deductNuportStockAction()`) and `orders:deduct-nuport-stock`, all through `NuportHistoryStockService`), before that: 2026-11-13 (a courier booking confirms a Draft order and a booking is refused when its stock is short: `CourierService::confirmDraftOrder()` + `OrderStatusWorkflowService::assertCanConfirm()`; the order summary PDF is a real mPDF PDF, `OrderSummaryCardPdfService` + `resources/views/orders/summary-card-pdf/*`, and the card's share buttons send it), before that: 2026-11-13 (order view ledgers are stacked sections, not relation-manager tabs; phone rows are cards), before that: 2026-11-15 (extra shipments: `OrderExtraShipment` / `OrderExtraShipmentItem`, `OrderExtraShipmentService::record()`, `ExtraShipmentsRelationManager`, reseller `Orders` action `extraShipment`; before that: 2026-11-10 manual courier parcels: `CourierService::recordManualParcel()`, `OrderForm::courierParcelSection()` + `EditOrder` fill/save, customer address copy view `filament/orders/form-customer-address` and `list-customer`; before that: orders choose a Fulfillment warehouse; sale movements are booked against it; before that, 2026-11-07 Steadfast's tracking link is the one its API returns, `courier_bookings.tracking_link` via `CourierService::trackingLinkFrom()`, no guessed default; before that: couriers have a logo, `CourierProvider::logoPath()` in `settings.logo`, shown by `OrderListData::courierLine()` (the summary card and PDF keep the name); before that: the courier tracking link works without a template: `AbstractCourierAdapter::trackingUrl()` + `defaultTrackingUrl()` in the Steadfast / RedX / Pathao adapters, copy partial `filament/orders/copy-value`; before that: courier checks and webhooks write an Activity line only on a real change: `courier_bookings.provider_status`, `CourierService::updateStatus(..., providerStatus:)`, `OrderActivityFeedService::courierEntries()`, timeline view `filament/orders/activity-timeline`; before that: the Orders list phone card has one status row, the invoice's parcel ID with copy buttons and items with photos: `OrderListData::courierLine()` / `itemLines()`, views `filament/orders/list-courier-line|list-phone-row|list-items-visual`; before that: orders have a delivery method, `Order::$delivery_method` courier / instant / pickup, with `OrderDeliveryService`, `Orders\Actions\DeliveryMethodActions`, view `filament/orders/delivery-card.blade.php` and the backend-only `entered_at` log; before that: the order page shows an item photo per line, `OrderItem::imageUrl()`, and a "Reseller: <company>" chip after the source chip; before that: the Orders list was matched to the design: quick Delivery / Source / Date buttons (`OrdersTable::quickFilter()`, `order_period` filter), phone `money_summary` column and call / WhatsApp row actions; before that it was redesigned: `ListOrders::content()` adds the four cards, `Orders/Support/OrderListData`, views `filament/orders/list-*.blade.php`, `OrdersTable` two-line columns + `trackParcel` / `openOrder` row actions); before it, 2026-11-06 (the customer page is redesigned: `CustomerInfolist` = head card + money widget + contact / balance / risk cards, `Customers/Support/CustomerViewData`, views `filament/customers/view-*.blade.php`); before it, 2026-11-05 (the Create / Edit order pages are redesigned: `OrderForm` is a head card + main and side columns, `Orders/Support/OrderFormData`, `SummarisesOrderForm`, views `filament/orders/form-*.blade.php`); before it (the new-order form has an Assign to reseller box, `reseller_customer_id`, handled by `ResellerOrderAssignmentService`, see reseller.md); before it, 2026-11-04 (the order view page has a phone layout and a wide layout, `desktop-*.blade.php`; before it: the phone layout, `resources/views/filament/orders/mobile-view.blade.php` + `ViewOrder::content()` / `mobileActions()`); before it, 2026-11-02 (the new-order form has a Fill with AI button, `OrderForm::fillWithAi()`, see crm-messaging.md; before it, 2026-10-24: the order email twin of the status SMS, and the Email the customer button; before it: main merged with the Trade Portal's Delivery Challan); the order edit page lets the Advance / paid amount be typed (`OrderPaidAmountService`, 2026-11-05) Also merged from `feature/erp-pages-pilot` 2026-11-15: Customers/Products/Vouchers list pilots, the Fund Transfers fold under Vouchers, and the L+ phone shell; order-ledger card work is included.
> Last checked: 2026-12-25 (parcel ID in lot sticker barcodes, `ScannedOrder`). Before that 2026-11-21 (Scan returns: `ScanReturns` page + `ReturnedGoodsService`; courier Returned / Cancelled / partial-return webhooks make an expected `CourierReturn` once per booking; a courier-reported Cancelled cancels the order), before that: 2026-11-15 (orders imported from Nuport are taken out of stock afterwards: the Import Orders switch, the Orders list button "Stock for imported orders" (`ListOrders::deductNuportStockAction()`) and `orders:deduct-nuport-stock`, all through `NuportHistoryStockService`), before that: 2026-11-13 (a courier booking confirms a Draft order and a booking is refused when its stock is short: `CourierService::confirmDraftOrder()` + `OrderStatusWorkflowService::assertCanConfirm()`; the order summary PDF is a real mPDF PDF, `OrderSummaryCardPdfService` + `resources/views/orders/summary-card-pdf/*`, and the card's share buttons send it), before that: 2026-11-13 (order view ledgers are stacked sections, not relation-manager tabs; phone rows are cards), before that: 2026-11-15 (extra shipments: `OrderExtraShipment` / `OrderExtraShipmentItem`, `OrderExtraShipmentService::record()`, `ExtraShipmentsRelationManager`, reseller `Orders` action `extraShipment`; before that: 2026-11-10 manual courier parcels: `CourierService::recordManualParcel()`, `OrderForm::courierParcelSection()` + `EditOrder` fill/save, customer address copy view `filament/orders/form-customer-address` and `list-customer`; before that: orders choose a Fulfillment warehouse; sale movements are booked against it; before that, 2026-11-07 Steadfast's tracking link is the one its API returns, `courier_bookings.tracking_link` via `CourierService::trackingLinkFrom()`, no guessed default; before that: couriers have a logo, `CourierProvider::logoPath()` in `settings.logo`, shown by `OrderListData::courierLine()` (the summary card and PDF keep the name); before that: the courier tracking link works without a template: `AbstractCourierAdapter::trackingUrl()` + `defaultTrackingUrl()` in the Steadfast / RedX / Pathao adapters, copy partial `filament/orders/copy-value`; before that: courier checks and webhooks write an Activity line only on a real change: `courier_bookings.provider_status`, `CourierService::updateStatus(..., providerStatus:)`, `OrderActivityFeedService::courierEntries()`, timeline view `filament/orders/activity-timeline`; before that: the Orders list phone card has one status row, the invoice's parcel ID with copy buttons and items with photos: `OrderListData::courierLine()` / `itemLines()`, views `filament/orders/list-courier-line|list-phone-row|list-items-visual`; before that: orders have a delivery method, `Order::$delivery_method` courier / instant / pickup, with `OrderDeliveryService`, `Orders\Actions\DeliveryMethodActions`, view `filament/orders/delivery-card.blade.php` and the backend-only `entered_at` log; before that: the order page shows an item photo per line, `OrderItem::imageUrl()`, and a "Reseller: <company>" chip after the source chip; before that: the Orders list was matched to the design: quick Delivery / Source / Date buttons (`OrdersTable::quickFilter()`, `order_period` filter), phone `money_summary` column and call / WhatsApp row actions; before that it was redesigned: `ListOrders::content()` adds the four cards, `Orders/Support/OrderListData`, views `filament/orders/list-*.blade.php`, `OrdersTable` two-line columns + `trackParcel` / `openOrder` row actions); before it, 2026-11-06 (the customer page is redesigned: `CustomerInfolist` = head card + money widget + contact / balance / risk cards, `Customers/Support/CustomerViewData`, views `filament/customers/view-*.blade.php`); before it, 2026-11-05 (the Create / Edit order pages are redesigned: `OrderForm` is a head card + main and side columns, `Orders/Support/OrderFormData`, `SummarisesOrderForm`, views `filament/orders/form-*.blade.php`); before it (the new-order form has an Assign to reseller box, `reseller_customer_id`, handled by `ResellerOrderAssignmentService`, see reseller.md); before it, 2026-11-04 (the order view page has a phone layout and a wide layout, `desktop-*.blade.php`; before it: the phone layout, `resources/views/filament/orders/mobile-view.blade.php` + `ViewOrder::content()` / `mobileActions()`); before it, 2026-11-02 (the new-order form has a Fill with AI button, `OrderForm::fillWithAi()`, see crm-messaging.md; before it, 2026-10-24: the order email twin of the status SMS, and the Email the customer button; before it: main merged with the Trade Portal's Delivery Challan); the order edit page lets the Advance / paid amount be typed (`OrderPaidAmountService`, 2026-11-05) Also merged from `feature/erp-pages-pilot` 2026-11-15: Customers/Products/Vouchers list pilots, the Fund Transfers fold under Vouchers, and the L+ phone shell; order-ledger card work is included.
> Last checked: 2026-11-02, branch `claude/upbeat-franklin-hy6fhr` (T4b: quotations are soft-deleted; a quotation in Trash has no public link and is skipped by the expiry job); before it: 2026-11-01, branch `claude/upbeat-franklin-hy6fhr` (delete = Trash, phase T4a: customers, resellers and suppliers are soft-deleted); before it: 2026-10-24 (the order email twin of the status SMS, and the Email the customer button; before it: main merged with the Trade Portal's Delivery Challan)

## What it does
The Sales, Orders & Couriers module orchestrates customer acquisition, order fulfillment, multi-carrier parcel delivery, and delivery fraud prevention. It manages the full lifecycle of orders from draft quotations to confirmed, processing, delivered, or returned states, while tracking payments and stock reservations. It integrates with major Bangladeshi courier logistics APIs (Steadfast, Pathao, RedX, eCourier, and manual delivery), automating airway bill booking, webhook tracking, parcel barcode scanning, and driver handover sheets. For fraud mitigation, it runs an intelligent customer risk scoring engine that evaluates historical courier return ratios, first-time high COD thresholds, phone number reuse, and a dual-tier (global and tenant-scoped) customer blacklist.

## Where to start
- `app/Models/Order.php` — Primary sales order model with sequential numbering, soft deletes, and status-driven stock reservation flags.
- `app/Services/OrderWorkflowService.php` — Manages order status transitions, cancellation rollbacks, and payment status recalculation.
- `app/Services/CourierManager.php` — Courier driver gateway resolving configured providers (Steadfast, Pathao, RedX, eCourier, Manual).
- `app/Services/CustomerRiskService.php` — Evaluates customer trust scores (0–100) and flags delivery risk factors.
- `app/Models/CustomerBlacklist.php` — Dual-tier customer blacklist supporting both tenant-scoped and global (cross-company) blocks.
- `app/Filament/Resources/Orders/OrderResource.php` — Filament admin interface for managing sales orders, line items, and courier bookings.
- `app/Http/Controllers/Api/MobileApp/OfficeScanReturnsController.php` — The app's Scan returns (the Came back tab of the same window): `state()` as the web page, count through `ReturnedGoodsService::checkIn()`, mark Returned with a reason, confirm the parcel; `sales.update`, counting needs create StockMovement.
- `app/Http/Controllers/Api/MobileApp/OfficeScanParcelsController.php` — The app's Scan parcels (Staff → Orders header): the same `ScannedOrder` lookup and batch move as the web page, `sales.update`.
- `app/Filament/Pages/ScanParcels.php` — Barcode scanning interface for warehouse fulfillment and parcel verification.
- `app/Http/Controllers/CourierWebhookController.php` — Entry point for carrier tracking and delivery status webhooks.

## Files

### Models
| Path | What it does |
| --- | --- |
| `app/Models/Order.php` | Main sales order entity tracking items, total, shipping, courier booking, payment status and the `warehouse_id` its stock comes from (default warehouse on create). |
| `app/Models/OrderItem.php` | Line items attached to an order, recording unit price, variant ID, and quantity. `serial_numbers` (JSON list, nullable) holds one scanned code per unit, e.g. each lithium battery's QR code. |
| `app/Support/UnitSerials.php` | Unit codes on a line: `needsScan(Product)` (lithium / Li-ion / LiFePO4 / LFP in the product or category name), `clean()` (trim, no blanks or repeats, at most the quantity, 120 characters), `assertUniqueAcross()` (one code on one line) and `assertNotSold()` (refuses a code on a live order; cancelled, returned and refunded orders do not count). |
| `app/Models/OrderCost.php` | Operational costs associated with fulfilling an order (packaging, ad allocation, handling). |
| `app/Models/OrderSample.php` | A sample a wholesale customer took or was sent with an order (owner requests 2026-11-28 / 2026-11-29): day, how handed over (office / sent / other), `items` JSON lines (`product_id`, `name`, `quantity`; `normalizeItems()`), who took it, note, for a courier sample the courier, `tracking_id`, `tracking_link`, `charge_paid_by` (none / customer / shop), `delivery_charge`, `goods_cost` and the two order-cost ids. Soft-deleted (the order's Samples Trash), company scoped, `Order::samples()`, `sales` module for delete / restore. Its delete / restore events give back / re-book stock and costs. |
| `app/Services/OrderSampleService.php` | `record()` / `update()` (stock check naming the short products; products picked from the list leave stock as `sale` movements with `reference_type` `OrderSample`; cost x quantity booked as the order cost `sample_goods`; the shop's delivery charge as `sample_delivery`), `applyEffects()` / `revokeEffects()`, `assertStockFor()`. |
| `app/Models/OrderPayment.php` | Payments received against an order (COD, advance gateway payment, bank deposit). |
| `app/Models/OrderStatusTransition.php` | Audit trail of order status changes, recording previous/next status and user ID. |
| `app/Filament/Resources/Orders/RelationManagers/SamplesRelationManager.php` | The order's **Samples** table (ledger card + Trash via `HasTrashView`): Record a sample / edit / delete; card `resources/views/filament/orders/relation-cards/sample.blade.php`. |
| `app/Services/OrderPopupDraftService.php` | Keeps the phone "Create New Order" popup saved as a draft order while it is filled in (customer + a product needed; lines synced in place; no paid amount; `discard()` before the real order is made; `find()` only returns an untouched draft of the last 24 hours). Called from `AdminBottomNavigation::dehydrate()` / `createOrder`'s `using()`; the draft is silent (`Order::$suppressPlacedNotifications`: no customer message, no staff alert). |
| `app/Models/Quotation.php` | Price quotation estimates with validity expiry and conversion to confirmed orders. Soft-deleted (T4b): the number stays reserved; `lead()` is `withTrashed()` so a quote keeps its lead's name. |
| `app/Models/QuotationItem.php` | Items attached to a price quotation. |
| `app/Models/Customer.php` | Customer profiles recording contact details, delivery addresses, and lifetime order values. Soft-deleted (T4a): the Customers resource (non-resellers) has a Trash page; a customer in Trash keeps orders / payments / balance, cannot sign in, and is restored by an order from the same phone (`RestoresFromTrashWhenTheyReturn`). Every `belongsTo(Customer)` is `->withTrashed()` except the login token's. |
| `app/Models/CustomerPayment.php` | General customer payment receipts credited towards outstanding account dues. |
| `app/Models/CustomerBlacklist.php` | Fraud prevention blacklist matching phone, email, address, or IP across companies. |
| `app/Models/CustomerRiskProfile.php` | Cached customer risk score, delivery success ratios, and return history. |
| `app/Models/CustomerRiskEvent.php` | Logged risk occurrences (e.g. repeated cancellations, address mismatch, high COD). |
| `app/Models/CustomerRiskReview.php` | Staff review decisions approving or flagging high-risk customers. |
| `app/Models/CourierProvider.php` | Configured courier API credentials and account settings per company. |
| `app/Models/CourierBooking.php` | Courier consignment record storing consignment ID, tracking code, status, and fee. |
| `app/Models/CourierReturn.php` | Tracks returned parcels received back from couriers and reason for return. |
| `app/Models/CourierStatusLog.php` | Historical timeline of status events received from courier webhooks or polls. |
| `app/Models/CourierWebhookLog.php` | Raw HTTP payload log of incoming webhook events from logistics carriers. |
| `app/Models/DeliveryChallan.php` | The Trade Portal's sale paper (pad SL no., buyer as written, advance / cash / cheque / due terms, signer); the sale itself is its `order` (`Order::SOURCE_TRADE_CHALLAN`). |
| `app/Models/DeliveryChallanItem.php` | A challan line: description, quantity, unit, optional price and product, remarks. |
| `app/Models/ChatOrderLink.php` | Secure one-time links sent to customers via chat to complete checkout. |

### Services
| Path | What it does |
| --- | --- |
| `app/Services/OrderWorkflowService.php` | Coordinates order status flows, stock reservation checks, and payment reconciliations. |
| `app/Services/OrderPaidAmountService.php` | Order edit page: turns a typed Advance / paid amount into Payments History changes (adds a row, or lowers the newest rows), so accounts, due and customer balance follow. |
| `app/Services/OrderDeliveryService.php` | Instant-rider and office-pickup orders: `markHandedOver()` (delivery state Delivered + who / when), `recordPayment()` (final or part payment, never above the due amount), `recordShopPaidFee()` (an `OrderCost` with head `instant_delivery`), `completeWhenSettled()` (Completed = handed over + paid in full; also called from `Order::recalculatePaidAmount()`). |
| `app/Services/OrderStatusWorkflowService.php` | Enforces valid status transitions and triggers SMS notifications on stage changes. Processing / Shipping orders may also go back to an earlier open stage (`Order::stepBackWorkflowStages()`); a step back resets the delivery state, leaves the courier booking alone and sends no customer message (`OrderStatusTransition::isStepBack()`). |
| `app/Services/OrderStockCheckService.php` | Checks inventory levels before confirming an order to prevent overselling. |
| `app/Services/OrderSummaryCardService.php` | Builds the shareable order summary card data (logo, contact, order and customer details, items with pictures, totals, payment state); the browser draws it on the order page. |
| `app/Services/OrderSummaryCardPdfService.php` | The summary card as a real one-page PDF (mPDF, Anek Bangla embedded from `resources/fonts/anek-bangla/AnekBangla-*.ttf`, Bangla shaped by mPDF): written section by section (`resources/views/orders/summary-card-pdf/{style,header,details,items,totals,due,footer}.blade.php`) on a tall page to measure, then on a page exactly as tall as its products need, with the rounded boxes drawn behind each section; the whole "Track your Parcel" button is one link (placeholder address replaced by the real tracking page). The tracking code is not printed. Opened from the order page (`orders.summary-card.pdf`) and fetched by the card's share buttons. |
| `app/Services/ShortShipmentService.php` | "Fewer pieces sent": per-line pieces really sent, the new courier amount (current minus the price of the pieces left out), cuts the order's quantities in one transaction and records how the customer confirmed. |
| `app/Services/OrderSummaryCardImageService.php` | Draws the same card as a PNG on the server (Imagick + Pango, Bangla-safe) for the automatic WhatsApp card. |
| `app/Services/DuplicateOrderService.php` | The same order placed more than once: `othersOf()` / `ids()` find the ones that look alike (red mark, tab), `repeatOf()` + `onePerPhone()` give a repeated checkout its first order back, `resellerOrderToday()` for the portal's question, `markSeparate()` takes the mark off. |
| `app/Services/PaymentTransactionCheckService.php` | One transaction ID on more than one `StorefrontPayment`: the warnings of the Payments list, the verify windows and the order's page. |
| `app/Support/TableRowFacts.php` | A fact about each row of a Filament table page that costs a query, worked out once for the whole page. |
| `app/Services/OrderActivityFeedService.php` | Combines audit logs, status changes, and courier events into a unified order timeline. |
| `app/Services/OrderStatusSmsService.php` | Texts the customer when an order is created (`order.placed`) and at each new stage, using the owner's SMS Templates wording. |
| `app/Models/CustomerCreditEntry.php` | One movement of a customer's credit (`customer_credit_entries`): `overpayment` (+, paid above an order's total) or `used` (−, tied to a "Customer credit" Payments History row). Company-owned, never typed or deleted by hand. |
| `app/Services/CustomerCreditService.php` | `balance()`, `syncOverpayment()` (called by `Order::recalculatePaidAmount()` and `OrderWorkflowService::sync()`), `usableOn()`, `useOnOrder()`, `syncUse()` (OrderPayment hooks). Reseller orders are left out (their extra goes to the reseller deposit). `Customer::syncCurrentBalance()` subtracts the credit. |
| `resources/views/orders/lot-stickers.blade.php` | Printable sticker for every carton after the first (route `orders.lot-stickers`); `courier_bookings.lot_count` via `CourierBooking::lotCount()` / `CourierService::changeLotCount()`. |
| `app/Services/CourierCostService.php` | Keeps the courier's delivery charge (courier-reported `courier_charge`, else the provider's `delivery_costs` / `return_costs` rate) and COD charge (`cod_charge_percent` of the amount to collect) as `OrderCost` rows linked by `courier_booking_id`; synced on booking, status change, COD change and courier-reported charge; a cost typed by staff of the same kind wins. Zone via `zoneFor()` (order, else delivery address, else outside); rate, COD percent and return charge stay with the parcel. |
| `app/Console/Commands/SyncCourierCosts.php` | `couriers:sync-costs` (read-only unless `--apply`, `--from=`): puts those costs on past bookings. `--refresh-rates` takes the current rates; prints totals before writing. |
| `app/Services/OnlinePaymentAlertService.php` | "Payment received online" staff alert (`order.payment_received`, permission `notifications.orders`), sent after commit. Called only where online money is entered: `StorefrontOrderPlacementService::placePaidCheckout()` and `ResellerOwnCourierService::recordOnlinePayment()`. |
| `app/Console/Commands/RecordOnlineOrderPayments.php` | `orders:record-online-payments` (read-only unless `--apply`): adds the missing Payments History row of website orders paid online before 2026-12-16, only when the paid amount is above the history by exactly the online amount; lists every other case for a person. |
| `app/Services/OrderStatusEmailService.php` | The same for email (CRM → Emails → Email Templates): `Order::created` and `OrderStatusTransition::created` queue `SendOrderEmailJob` only when that stage has a written template. |
| `app/Services/OrderWhatsAppCardService.php` | Sends the summary card picture on WhatsApp (official Cloud API, approved image-header template) on order creation and each stage change. |
| `app/Services/OrderWhatsAppSettings.php` | Company settings for the WhatsApp order card (on/off, channel, template), stored in `companies.settings`. |
| `app/Services/ShippingFeeService.php` | Calculates inside/outside Dhaka shipping fees based on customer address and weight. |
| `app/Services/CustomerRiskService.php` | Calculates risk scores from return ratios, duplicate orders, and blacklist hits. |
| `app/Services/CustomerRiskSettingsService.php` | Manages risk factor thresholds and score deduction weights. |
| `app/Services/OrderBuyerService.php` | Finds or makes the buyer of an order by phone for every order form; never changes a record somebody signs in with (the typed name and address go on the order). |
| `app/Services/CustomerAccountService.php` | Calculates customer balance dues and payment summaries. |
| `app/Services/CustomerOrderSummaryService.php` | The customer page's numbers: accounted orders (confirmed / processing / completed), total purchased, paid on orders + the customer's own payments, current due, first and last order date. |
| `app/Services/CustomerCsvService.php` | Exports customer contact databases and processes CSV imports. |
| `app/Services/CustomerDueAlertService.php` | Identifies customers with overdue payment balances and triggers alerts. |
| `app/Services/CourierManager.php` | Factory resolving carrier adapter instances based on provider configurations. |
| `app/Services/CourierService.php` | Business service executing consignment creation, cancellation, and fee balance syncing. `codMismatch()` / `recordCodChange()`: the booking's COD against what the order now needs, shown as a red box on the order page. `recordManualParcel()`: Parcel ID / Tracking ID / tracking link typed by hand on the order Edit page. |
| `app/Services/CourierAlertService.php` | Raises alerts for stuck shipments, delayed deliveries, and abnormal return rates. |
| `app/Services/DeliveryChallanService.php` | Trade Portal Delivery Challan: one transaction makes the `DeliveryChallan` (+ items), an order with `source = trade_challan` (completed, delivered, no shipping fee), order lines for product lines (stock leaves; short stock refused by item name) and the advance / cash paid as `OrderPayment`s; `receivePayment()`, `receiveOldDue()` (a `CustomerPayment`), `cancel()` (order cancelled, stock back), `nextNumber()` (pad SL no.). Order-status SMS skip `trade_challan` orders. Since 2026-12-11 also the web form's rules and sums shared with the app: `formRules()`, `totalOf()`, `dueOf()`, `stockProducts()` / `productOptions()`, `againstOptions()` + `receiveFromBuyer()` (Dues: a challan or `OLD_DUE`), `printData()` / `pdf()` (the printed challan, `BanglaPdf`). |
| `app/Services/NuportOrderImportService.php` | Copies past orders out of a Nuport CSV export (orders, lines, payments, status, sales channel, returned pieces, finished courier bookings) without touching stock or accounts; run from the Orders list or `orders:import-nuport`. Orders still open in Nuport can come in as live orders (`Order::SOURCE_NUPORT_OPEN`) that take stock. |
| `app/Services/NuportHistoryStockService.php` | Takes the pieces of imported Nuport history orders (Confirmed / Processing / Completed, no sale yet) out of stock afterwards: `plan()` previews, `apply()` posts one Sale movement per product, colour and order (dated like the order, reason `MARKER`, negative stock allowed also for colours and warehouse rows, checked line by line, one website update per product including pool members), `undo()` removes exactly those movements. `skipping()` / `skippedSkus()` leave products whose stock is already counted alone (remembered per company in `nuport_stock_skip_<company id>`); lines on a product with colours but no colour are reported as `unsplit` and not taken out; `listRows()` feeds the CSV. Net of Nuport's returned pieces unless gross. |
| `app/Http/Controllers/Admin/NuportStockListController.php` | `GET /admin/orders/nuport-stock-list.csv` (`orders.nuport-stock-list`): the full "Stock for imported orders" preview as a spreadsheet, read-only; needs create + update on Order. |
| `app/Services/CourierReportService.php` | Aggregates courier delivery performance, success rates, and COD settlement totals. |
| `app/Services/CourierHandoverSheetService.php` | Generates printable handover manifests with barcodes for carrier pickup. |
| `app/Services/ExternalCourierFraudService.php` | Queries third-party courier fraud databases (Pathao, Steadfast, RedX) by phone number. |
| `app/Services/Couriers/AbstractCourierAdapter.php` | Base contract defining standard courier API methods. |
| `app/Services/Couriers/SteadfastCourierAdapter.php` | Steadfast Courier API driver implementation. |
| `app/Services/Couriers/PathaoCourierAdapter.php` | Pathao Courier API driver implementation. |
| `app/Services/Couriers/RedxCourierAdapter.php` | RedX Logistics API driver implementation. |
| `app/Services/Couriers/ECourierAdapter.php` | eCourier API driver implementation. |
| `app/Services/Couriers/ManualCourierAdapter.php` | Adapter for internal delivery staff or manual local messengers. |
| `app/Services/SteadfastCourierClient.php` | Low-level HTTP client for Steadfast courier endpoints. |
| `app/Services/PathaoCourierClient.php` | Low-level HTTP client with OAuth token caching for Pathao endpoints. |
| `app/Services/RedxCourierClient.php` | Low-level HTTP client for RedX logistics endpoints. |
| `app/Services/ECourierClient.php` | Low-level HTTP client for eCourier endpoints. |
| `app/Services/CourierFraud/CourierFraudClient.php` | Shared interface for third-party courier fraud and delivery ratio checks. |
| `app/Services/CourierFraud/PathaoFraudClient.php` | Queries Pathao historical delivery performance for a phone number. |
| `app/Services/CourierFraud/RedxFraudClient.php` | Queries RedX parcel delivery success records for a customer. |
| `app/Services/CourierFraud/SteadfastFraudClient.php` | Queries Steadfast delivery history and return rates. |

### Filament Clusters, Resources, Pages & Widgets
| Path | What it does |
| --- | --- |
| `app/Filament/Clusters/Sales.php` | Navigation cluster grouping orders, quotations, customers, and payments. |
| `app/Filament/Clusters/Courier.php` | Navigation cluster grouping courier bookings, providers, returns, and reports. |
| `app/Filament/Resources/Orders/OrderResource.php` | Primary sales order management resource with filters for stages and payment statuses. |
| `app/Filament/Resources/Orders/Pages/ListOrders.php` | Tabbed order listing (All, Confirmed, Processing, Completed, Cancelled, Returned). Redesign 2026-11-06: `content()` puts the four cards (`filament/orders/list-kpis`, numbers from `Orders/Support/OrderListData::cards()`) above the tabs and table, `getSubheading()` shows the count and how many orders wait for a courier; `Tables/OrdersTable` has two-line cells, an Items column and one next-step button per row (`bookCourier` / `trackParcel` / `openOrder`, the rest in an `ActionGroup`); CSS `.zz-ol-*` (phone cards included) in the admin `theme.css`. |
| `app/Filament/Resources/Orders/Pages/CreateOrder.php` | Form for entering customer details, selecting line items, and setting shipping. Opened with `?customer=ID` (CRM → Email's "Create order") it picks that active customer of the company and runs the customer field's own after-update (name, shipping fee, courier check). Layout (redesign 2026-11-05; card language aligned with the order view 2026-11-13): `Schemas/OrderForm::configure()` draws the top card (`filament/orders/form-head`), open Customer / Items / Totals / Payment cards, Invoice Details and Note folds, and a sticky side column (Totals, Payment + `form-summary`); the chosen customer is a card from `filament/orders/form-customer-address`. Live numbers from `Orders/Support/OrderFormData`; `Pages/Concerns/SummarisesOrderForm` gives the page `formSummary()` and the phone Save / Cancel footer (`.zz-pe-*` / `.zz-pf-*` CSS; the order form header is scoped to `.fi-resource-orders`). |
| `app/Filament/Resources/Orders/Pages/EditOrder.php` | Edit page for adjusting order items, courier booking, and operational costs. Same layout as CreateOrder (`SummarisesOrderForm`). |
| `app/Filament/Resources/Orders/Pages/ViewOrder.php` | Infolist view with activity feed, fraud checks, and summary KPI cards. Also draws the phone layout (`content()`, `mobileActions()`; markup `resources/views/filament/orders/mobile-view.blade.php`, CSS `.zz-ov-*` in the admin `theme.css`) and the wide layout (`desktop-head`, `desktop-main`, `desktop-side`, `desktop-activity` views, CSS `.zz-og*` / `.zz-od-*`); the infolist is no longer drawn there. The relation managers are stacked as collapsible ledgers, not tabs (`getRelationManagersContentComponent()`, eager `lazy(false)`, `OrderLedgerRelationManager`, view `filament.orders.ledger-relation-manager`); filled ledgers open, empty ones stay collapsed, and both phone and desktop rows come from `resources/views/filament/orders/relation-cards/{payment,cost,extra-shipment,status}.blade.php` as flat rows, CSS `.zz-ov-ledger`. |
| `app/Filament/Resources/Orders/Actions/ChangeOrderWorkflowAction.php` | Quick action dropdown to advance order workflow stages. |
| `app/Filament/Resources/Orders/Actions/EmailCustomerAction.php` | "Email the customer" on the order page: mails one of the company's own email templates to the customer, with the order's values filled in. |
| `app/Filament/Resources/Orders/Actions/CourierBookingFeedback.php` | Modal action to create an airway bill booking with the selected courier. |
| `app/Filament/Resources/Orders/Actions/DeliveryMethodActions.php` | Order-page buttons of an instant-rider / office-pickup order: Mark handed over, Payment complete (full or part), Delivery fee we paid (instant only). Rules in `OrderDeliveryService`. |
| `app/Filament/Resources/Orders/Actions/PutReturnedGoodsBackInStockAction.php` | Action allowing returned goods to be inspected and restored to inventory. |
| `app/Filament/Resources/Quotations/QuotationResource.php` | Manages sales quotations and conversion into orders. Trash page `Pages/TrashedQuotations.php` (T4b). |
| `app/Filament/Resources/Customers/CustomerResource.php` | Customer directory, risk badges, address book, and order histories. |
| `app/Filament/Resources/Customers/Widgets/CustomerPurchaseSummaryWidget.php` | The four money cards on the customer page (drawn in the page body, under the head card): Orders, Total purchased, Total paid, Current due. |
| `app/Filament/Resources/Customers/Support/CustomerViewData.php` | The figures of the redesigned customer page: initials, call / WhatsApp / email links, risk tone, paid share. Drawn by `resources/views/filament/customers/view-head` and `view-cards`. |
| `app/Filament/Resources/Customers/RelationManagers/OrdersRelationManager.php` | Order History on the customer page (read-only): date, invoice, items, stage, money, newest first. The order page's customer name links here (`OrderInfolist::customerUrl()`). |
| `app/Filament/Resources/CustomerPayments/CustomerPaymentResource.php` | Logs customer payments and allocates credits across orders. |
| `app/Filament/Resources/CustomerBlacklists/CustomerBlacklistResource.php` | Manages global and company-specific blacklist entries (Super Admin only). |
| `app/Filament/Resources/CustomerRiskProfiles/CustomerRiskProfileResource.php` | Displays computed customer risk scores and warning flags. |
| `app/Filament/Resources/CustomerRiskEvents/CustomerRiskEventResource.php` | Audit table of logged risk occurrences. |
| `app/Filament/Resources/CustomerRiskReviews/CustomerRiskReviewResource.php` | Interface for manual risk assessment reviews. |
| `app/Filament/Resources/CourierProviders/CourierProviderResource.php` | Manages carrier API keys, secret tokens, and pickup store IDs. |
| `app/Filament/Resources/CourierBookings/CourierBookingResource.php` | Searchable listing of all carrier bookings and live tracking statuses. |
| `app/Filament/Resources/CourierReturns/CourierReturnResource.php` | Tracks parcels marked returned by couriers awaiting warehouse check-in. |
| `app/Filament/Resources/CourierStatusLogs/CourierStatusLogResource.php` | Timeline log of external courier status changes. |
| `app/Filament/Resources/CourierWebhookLogs/CourierWebhookLogResource.php` | Log viewer for inspecting incoming courier webhook HTTP requests. |
| `app/Filament/Pages/FraudChecker.php` | Interactive tool to check any phone number across courier fraud APIs and blacklists. |
| `app/Filament/Pages/ScanReturns.php` | Courier → Scan returns (2026-11-21): scan the invoice barcode / QR, the courier tracking code or type the invoice number; shows the receipt, staff count good / damaged pieces (stock moves only by the count), marks the parcel received; an order the courier did not report is first marked Returned with a reason. View `filament/pages/scan-returns.blade.php`. |
| `app/Services/ReturnedGoodsService.php` | The returned-goods check-in shared by the order action and Scan returns: `lines()`, `checkIn()` (Return + customer-return Damage movements), `markParcelReceived()` (closes open `CourierReturn`s). |
| `app/Filament/Pages/ScanParcels.php` | Warehouse barcode scanning station for packing and dispatch verification; takes an invoice number, a courier parcel ID or a tracking code. |
| `app/Support/ScannedOrder.php` | The order behind a scanned code (both scan stations): invoice number, else the booking's tracking code / parcel ID. Lot sticker barcodes hold `Order::parcelBarcodeValue()`; the invoice keeps the invoice number. |
| `app/Filament/Pages/CourierHandoverSheet.php` | Generates and prints daily carrier parcel handover sheets. |
| `app/Filament/Pages/CourierMerchantDashboard.php` | Courier dashboard: booking state cards, balances, delivery performance, recent returns, recent consignments (phone card `filament/courier-dashboard/consignment-card`). The other courier pages are its menu tabs. |
| `app/Filament/Pages/CourierPaymentHistory.php` | Tracks COD payment disbursements and settlement reconciliations from couriers. |
| `app/Filament/Pages/CustomerRiskSettings.php` | Settings page for configuring risk scoring deduction weights and thresholds. |
| `app/Filament/Widgets/CourierHealthWidget.php` | Courier figures: active deliveries, stale bookings, failed webhooks, sync errors. Above the courier dashboard only the ones that need a look (`problemsOnly`, `hasProblems()`). |
| `app/Filament/Widgets/CustomerRiskOverview.php` | Risk figures above the risk profiles list (high risk, blacklisted, pending reviews). |
| `app/Filament/Widgets/CustomerRiskAlerts.php` | Alerts staff to orders placed by high-risk or blacklisted customers. |
| `app/Filament/Widgets/CustomerDueNotifications.php` | Highlights customers with overdue credit balances. |
| `app/Filament/Concerns/ChecksCourierFraud.php` | Reusable trait adding fraud check badges and actions to customer and order forms. |

### Support
| Path | What it does |
| --- | --- |
| `app/Support/FraudCheckReport.php` | DTO encapsulating third-party courier fraud check responses and success ratios. |
| `app/Support/Code128.php` | Barcode generation utility creating SVG Code128 barcodes for parcel labels. |

### Controllers
| Path | What it does |
| --- | --- |
| `app/Http/Controllers/Admin/OrderPdfController.php` | Invokable controller generating printable PDF invoices for single orders. |
| `app/Http/Controllers/Admin/CustomerCsvController.php` | Handles customer CSV data exports and bulk imports. |
| `app/Http/Controllers/CourierHandoverSheetController.php` | Renders the printable HTML handover sheet for carrier driver signoff. |
| `app/Http/Controllers/CourierWebhookController.php` | Unauthenticated public webhook endpoint receiving carrier tracking updates. |
| `app/Http/Controllers/QuotationPublicController.php` | Public customer-facing view for reviewing and accepting quotations. |
| `app/Http/Controllers/ChatOrderController.php` | Renders chat-initiated order checkout forms for customers. |

### Jobs, Commands & Schedule
| Path | What it does |
| --- | --- |
| `app/Jobs/CheckExternalCourierFraudJob.php` | Background job fetching delivery success ratios from external courier APIs. |
| `app/Jobs/ProcessCourierWebhook.php` | Background job updating courier booking status and order status from webhook data. |
| `app/Jobs/SendOrderStatusSmsJob.php` | Queued job dispatching order status update SMS messages to customers. |
| `app/Jobs/SendOrderPlacedSmsJob.php` | Queued (delayed) job texting the customer a new order's details. |
| `app/Jobs/SendOrderWhatsAppCardJob.php` | Queued job sending the order summary card on WhatsApp. |
| `app/Console/Commands/ImportNuportOrders.php` | `orders:import-nuport {file} {company-slug}`: previews or applies a Nuport order import from the terminal (`--deduct-stock` also takes the imported orders out of stock). |
| `app/Console/Commands/DeductNuportOrderStock.php` | `orders:deduct-nuport-stock {company-slug} [--gross] [--undo] [--apply] [--skip=SKU,SKU]`: previews, applies or undoes the stock deduction for imported Nuport history orders (`NuportHistoryStockService`). |
| `app/Console/Commands/SyncCourierStatuses.php` | Cron job polling courier APIs for live parcel tracking updates. |
| `app/Console/Commands/MarkExpiredQuotations.php` | Nightly cron job expiring quotations that have exceeded their valid date. |

### Views
| Path | What it does |
| --- | --- |
| `resources/views/courier/handover-sheet.blade.php` | Printable carrier dispatch handover sheet with barcodes and package list. |
| `resources/views/filament/pages/courier-handover-sheet.blade.php` | Filament page wrapper for generating handover sheets. |
| `resources/views/filament/pages/courier-merchant-dashboard.blade.php` | View template for courier analytics and delivery stats. |
| `resources/views/filament/pages/courier-payment-history.blade.php` | View template for COD payment settlements. |
| `resources/views/filament/pages/scan-parcels.blade.php` | Barcode scanning UI for parcel dispatch. |
| `resources/views/orders/pdf.blade.php` | Standard single-order PDF invoice template. |
| `resources/views/orders/print.blade.php` | Printable browser invoice layout. |
| `resources/views/orders/print-bulk.blade.php` | Bulk batch thermal printer layout for packing slips. |
| `resources/views/quotations/public.blade.php` | Public client view for estimates and quotations. |

### Migrations (name pattern only)
- Find a table's migrations by searching `database/migrations/` for the table name: several tables are created together in one migration, so the file name does not always match the table.
- `database/migrations/*create_customers_table.php`
- `database/migrations/*create_orders_table.php`
- `database/migrations/*create_order_items_table.php`
- `database/migrations/*create_order_payments_table.php`
- `database/migrations/*create_courier_returns_table.php`
- `database/migrations/*create_customer_risk_*`

### Tests
| Path | What it does |
| --- | --- |
| `tests/Feature/SalesOrderTest.php` | Tests order creation, total calculations, and line item persistence. |
| `tests/Feature/OrderStatusWorkflowTest.php` | Tests order stage progression, transitions, and stock reservation. |
| `tests/Feature/OrderStepBackTest.php` | Tests going back to an earlier stage: which stages, delivery state reset, courier booking untouched, no customer message, scan stays forward-only. |
| `tests/Feature/CourierCodMismatchTest.php` | Tests the courier-amount check after booking and recording the new amount. |
| `tests/Feature/ShortShipmentTest.php` | Tests fewer pieces sent: the new amount, the order and stock, refusals. |
| `tests/Feature/OrderSummaryCardPdfTest.php` | Tests the PDF card: tracking button instead of the code, a real PDF (embedded font, no picture of the card), page width and height, one link the size of the button with the address kept, taller with more products, Bangla and markup stay text. |
| `tests/Feature/AnekBanglaPdfFontTest.php` | Tests that mPDF loads the static Anek Bangla files, keeps their `blws` / `cjct` shaping features, and joins the u-kar forms and conjuncts. Rebuild the files with `scripts/build-anek-bangla-ttf.py`. |
| `tests/Feature/CourierBookingConfirmsOrderTest.php` | Tests that a courier booking confirms a Draft order, never takes Confirmed / Processing back, that in transit makes it Processing, and that a Draft with short stock is not booked. |
| `tests/Feature/InvoiceEmptyFieldsTest.php` | Tests that empty invoice fields are hidden and filled ones shown. |
| `tests/Feature/CustomerOrderHistoryTest.php` | Tests the customer page's money numbers, order history list and the order page's customer link. |
| `tests/Feature/CourierIntegrationTest.php` | Tests courier booking creation, airway bill generation, and webhooks. |
| `tests/Feature/DeliveryChallanServiceTest.php` | Tests the Delivery Challan against the owner's paper: totals, stock, due, later payments, cancel, numbering, old due. |
| `tests/Feature/NuportOrderImportTest.php` | Tests the Nuport order import: mapping, statuses, SKU mapping, sales channel, returned pieces, courier bookings. |
| `tests/Feature/NuportHistoryStockTest.php` | Tests the Nuport stock deduction: preview saves nothing, statuses and sources included or left alone, idempotent, returned pieces net / gross, negative stock, variants, undo, one website update per product, the command. |
| `tests/Feature/CourierHandoverSheetTest.php` | Tests handover sheet manifest filtering and printable output. |
| `tests/Feature/CustomerRiskTest.php` | Tests risk scoring algorithm, return ratio deduction, and blacklist matching. |
| `tests/Feature/FraudCheckerPageTest.php` | Tests live phone check queries against external fraud adapters. |
| `tests/Feature/ScanReturnsTest.php` | Tests Scan returns and the return webhooks: returned / cancelled / partial-return webhooks, expected return once per booking, scan by invoice or tracking code, counted check-in, over-count refused, mark-Returned first, cancelled parcel received. |
| `tests/Feature/ScanParcelsTest.php` | Tests barcode scanning parcel verification and state updates. |
| `tests/Feature/QuotationTest.php` | Tests quotation issuance, expiry commands, and order conversion. |

## Routes and panels
- **Panels**:
  - `admin` panel:
    - Sales Cluster (`admin/sales/*`): Orders, Customers, Customer Payments.
    - Courier Cluster (`admin/courier/*`): Courier Bookings, Courier Providers, Courier Returns, Courier Status Logs, Courier Webhook Logs, Scan Parcels, Handover Sheet, Merchant Dashboard, Payment History, Customer Blacklists, Customer Risk Profiles, Customer Risk Events, Customer Risk Reviews, Customer Risk Settings, Fraud Checker.
    - CRM Cluster (`admin/crm/*`): Quotations.
- **Admin & Public HTTP Routes**:
  - `GET|HEAD admin/orders/{order}/print` (name `orders.print`) -> `Closure`
  - `GET|HEAD admin/orders/print-bulk` (name `orders.print.bulk`) -> `Closure`
  - `GET|HEAD admin/orders/{order}/pdf` (name `orders.pdf`) -> `App\Http\Controllers\Admin\OrderPdfController`
  - `GET|HEAD admin/courier-handover-sheet` (name `courier.handover-sheet`) -> `App\Http\Controllers\CourierHandoverSheetController`
  - `GET|HEAD quotation/{quotationNumber}` (name `quotation.public`) -> `App\Http\Controllers\QuotationPublicController@show`
  - `GET|HEAD o/{token}` (name `chat-order.show`) -> `App\Http\Controllers\ChatOrderController@show`
  - `POST o/{token}` (name `chat-order.store`) -> `App\Http\Controllers\ChatOrderController@store`
  - `POST webhooks/couriers/{provider}` (name `couriers.webhook`) -> `App\Http\Controllers\CourierWebhookController`
  - `GET|HEAD admin/leads/export/website-requests` (name `leads.export.website-requests`) -> `App\Http\Controllers\Admin\WebsiteRequestCsvController@export`
  - `GET|HEAD admin/storefront/blog-subscribers/export/csv` (name `storefront-blog-subscribers.export`) -> `App\Http\Controllers\Admin\StorefrontBlogSubscriberCsvController`
  - `GET|HEAD admin/customers/export/csv` (name `customers.export.csv`) -> `App\Http\Controllers\Admin\CustomerCsvController@export`
  - `GET|HEAD admin/customers/import/sample` (name `customers.import.sample`) -> `App\Http\Controllers\Admin\CustomerCsvController@sample`

## Data
- `orders`: Core sales order records. Key columns: `id`, `company_id`, `warehouse_id`, `customer_id`, `order_number`, `status` (`pending`, `processing`, `completed`, `cancelled`), `delivery_status`, `order_date`, `subtotal`, `shipping_fee`, `shipping_zone`, `discount`, `vat`, `total_amount`, `paid_amount`, `due_amount`, `source`, `sales_channel`, `courier_provider_id`, `packaging_fee`, `external_reference`, `deleted_at`, `created_at`, `updated_at`. Adding, changing or deleting an `OrderPayment` re-syncs the order's paid/due and the customer's `current_balance` (`Order::recalculatePaidAmount()`).
- `delivery_challans`: Trade Portal challans. Key columns: `id`, `company_id`, `order_id`, `customer_id`, `challan_number` (unique per company), `challan_date`, `buyer_name`, `buyer_phone`, `buyer_address`, `total`, `advance_amount`, `advance_date`, `advance_note`, `cash_amount`, `cash_date`, `payment_account_id`, `cheque_number`, `cheque_bank`, `due_terms`, `authorised_name`, `authorised_designation`, `authorised_phone`, `note`, `status` (`confirmed`, `cancelled`), `cancelled_at`, `cancel_reason`, `created_by`.
- `delivery_challan_items`: `id`, `company_id`, `delivery_challan_id`, `product_id`, `description`, `quantity`, `unit`, `unit_price`, `remarks`, `sort_order`.
- `order_items`: Order line items. Key columns: `id`, `company_id`, `order_id`, `product_id`, `product_variant_id`, `variant_label`, `quantity`, `returned_quantity`, `unit_price`, `subtotal`, `unit_cost`, `reseller_base_price`, `reseller_retail_price`, `is_upsell`, `created_at`, `updated_at`.
- `customers`: Customer registry. Key columns: `id`, `company_id`, `name`, `phone`, `email`, `address`, `opening_balance`, `current_balance`, `is_active`, `customer_type`, `customer_source`, `reseller_status`, `business_name`, `created_at`, `updated_at`.
- `customer_blacklists`: Dual-tier blacklist. Key columns: `id`, `company_id` (NULL for global across all companies), `phone`, `email`, `ip_address`, `address`, `reason`, `is_active`, `created_by`, `created_at`, `updated_at`.
- `customer_risk_profiles`: Computed risk profile. Key columns: `id`, `company_id`, `customer_id`, `phone`, `total_courier_orders`, `delivered_orders`, `returned_orders`, `cancelled_orders`, `success_ratio`, `return_ratio`, `cancel_ratio`, `risk_score`, `risk_level`, `is_blacklisted`, `factors` (JSON), `evaluated_at`, `created_at`, `updated_at`.
- `courier_providers`: Courier API configuration. Key columns: `id`, `company_id`, `name`, `slug`, `driver`, `credentials` (JSON), `settings` (JSON), `is_active`, `is_default`, `sync_failure_count`, `last_sync_error`, `last_synced_at`, `created_at`, `updated_at`.
- `courier_bookings`: Logistics airway bills. Key columns: `id`, `company_id`, `courier_provider_id`, `order_id`, `tracking_id`, `tracking_link` (the page the courier's API returned), `provider_reference`, `provider_status` (the courier's own last word, 2026-11-07), `recipient_name`, `recipient_phone`, `recipient_address`, `cod_amount`, `status`, `delivery_fee_charged`, `delivery_cost`, `cod_charge_amount`, `margin`, `booked_at`, `delivered_at`, `returned_at`, `note`, `last_synced_at`, `created_at`, `updated_at`.
- `courier_returns`: Returned parcels registry (statuses `expected` / `received` added 2026-11-21 for parcels the courier reported). Key columns: `id`, `company_id`, `courier_provider_id`, `courier_booking_id`, `provider_reference`, `reason`, `status`, `requested_at`, `resolved_at`, `note`, `created_at`, `updated_at`.

## Rules that matter
- **Stock Reservation on Accounted Statuses**: Only orders in `confirmed`, `processing`, or `completed` reserve inventory and count towards customer dues. Moving an order to `cancelled` or `returned` releases stock reservations. The sale movements carry the order's `warehouse_id`, and availability is checked against that warehouse only. Enforced by `app/Models/Order.php`, `app/Services/OrderWorkflowService.php` and `app/Services/OrderStockCheckService.php`.
- **Courier COD = the due amount**: every booking (popup, bulk action, API) asks the courier to collect `Order::courierCodAmount()` = grand total (`courierInvoiceTotal()`: `total_amount`, plus the customer's zone delivery fee when the order has no shipping fee of its own) minus `paid_amount` (the Payments History ledger), never below 0; an advance of ৳200 on a ৳560 order sends ৳360, a fully paid order sends 0. The booking popups show the sum under the COD field (`CourierService::codHelperText()`); the field stays editable. The order form (`OrderForm`) and view page (the phone and wide layouts, `filament.orders.*`) keep the advance / paid amount, payment method and due amount in their own **Payment** section, apart from **Totals**. Covered by `CourierIntegrationTest` and `OrderFormTest`.
- **Global vs Company-Scoped Blacklist**: `CustomerBlacklist` explicitly does NOT use `BelongsToCompany` or `CompanyScope` (deliberate carve-out from `MultiCompanyIsolationTest`). A record with `company_id = NULL` is global across all companies, while a record with a company ID applies only to that company. `CustomerRiskService::blacklistMatch` queries both `whereNull('company_id')->orWhere('company_id', $companyId)`. Enforced by `app/Models/CustomerBlacklist.php` and `app/Services/CustomerRiskService.php`.
- **Fraud Risk Score Calculation**: Every customer has an evaluated risk score (0–100). Points are deducted for high courier return ratios (> threshold), low delivery success ratios, incomplete addresses (< 10 characters), recent duplicate orders within 24 hours, high COD amounts on first orders, and active blacklist hits. Enforced by `app/Services/CustomerRiskService.php`.
- **Returned Goods Restocking Separation**: Parcels returned by couriers are NOT automatically put back into available stock. Restocking requires explicit physical verification by warehouse staff using `PutReturnedGoodsBackInStockAction`, which generates a `return` stock movement. Enforced by `app/Filament/Resources/Orders/Actions/PutReturnedGoodsBackInStockAction.php`.
- **Courier Webhook Exemption & Asynchronous Processing**: Carrier webhook endpoints (`/webhooks/couriers/*`) are exempt from CSRF verification in `bootstrap/app.php`, logged in `courier_webhook_logs`, and dispatched to `ProcessCourierWebhook` for background processing to avoid timing out carrier HTTP calls. Enforced by `bootstrap/app.php` and `app/Http/Controllers/CourierWebhookController.php`.
- **Scheduled Status Polling**: Scheduled command `couriers:sync-statuses` runs every 30 minutes to fetch tracking updates for in-transit shipments where webhooks may have failed. Enforced by `bootstrap/app.php` and `app/Console/Commands/SyncCourierStatuses.php`.

## Links to other modules
- **core-platform.md**: All models except `CustomerBlacklist` use `BelongsToCompany` and are scoped by `CompanyScope`.
- **catalog-inventory.md**: Orders check stock via `OrderStockCheckService`, and returned items create stock movements via `PutReturnedGoodsBackInStockAction`.
- **accounts-finance.md**: Order payments create credit vouchers, and courier COD settlement receipts create accounting ledger entries.
- **storefront-blade.md**: Online checkouts create orders in `Order` and invoke `CustomerRiskService` to flag fraudulent orders.
- **api-integrations.md**: Next.js storefront API and WooCommerce order synchronization push and pull order status changes through `OrderStatusWorkflowService`.
- **reseller.md**: Resellers place wholesale orders through `ResellerOrderPlacementService`, with custom reseller profit margins and own-courier options.

## Related docs
- `02_LEAD_CRM_MODULE_PLAN.md` — CRM lead generation and conversion to sales orders.
- `docs/roles-and-permissions.md` — Explains sales staff permissions (`sales.view`, `sales.create`, `sales.update`).
- `docs/screenshots/orders-create.png` — Visual reference for the admin order creation interface.


## Courier Bookings pilot

- `app/Filament/Resources/CourierBookings/Tables/CourierBookingsTable.php` — compact booking rows, View primary, workflow `⋯` and phone card.
- `app/Filament/Resources/CourierBookings/Support/CourierBookingListData.php` — four live KPI values.

- `app/Filament/Resources/CourierProviders/Tables/CourierProvidersTable.php` — compact provider rows, Edit primary, balance `⋯` and phone card; API Integration folds when empty.
