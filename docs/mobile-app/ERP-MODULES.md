# ERP Module-এর মানচিত্র (অফিস কর্মচারীর দিকের প্রস্তুতি)

> উৎস: `APP-VISION.md` §৩, `docs/codebase-map/*.md` এবং ERP-র আসল কোড। কোনো কোড বদলানো হয়নি — শুধু মানচিত্র ও API প্রস্তাব।

---

## ১. Email ও SMS

- **Filament resource / page:**
  - `app/Filament/Pages/EmailInbox.php` (বা CRM → Emails মেনুর পেজসমূহ: Email inbox, Email inbox settings, Email delivery, Email Templates, Amazon SES)
  - `app/Filament/Resources/Broadcasts/BroadcastResource.php`
  - `app/Models/EmailLog.php` (Settings → Logs-এ Email Log ট্যাব), `app/Models/SmsLog.php`, SMS Dashboard
- **মূল কাজ:**
  - মেইল দেখা (Inbox, Sent, Drafts, Snoozed, Unread, Needs reply), উত্তর দেওয়া/নতুন মেইল লেখা, ড্রাফট ও undo-send, ফোল্ডার/লেবেল বদলানো।
  - Broadcast (SMS / Messenger) তৈরি ও পাঠানো; Email ও SMS লগ এবং ডেলিভারি অবস্থা দেখা।
- **Service ও Model:**
  - `OutboundEmailService`, `EmailThreadQuery`, `EmailThreadActions`, `EmailTemplateService`, `EmailLogService`, `EmailUsageService`
  - `BroadcastService`, `SmsTemplateService`, `SmsLogService`, `SmsBalanceService`
  - Models: `EmailMailbox`, `EmailThread`, `EmailMessage`, `EmailAttachment`, `EmailLog`, `SmsLog`, `Broadcast`
- **Permission (`User::ROLE_PERMISSIONS`):** `crm.view`, `crm.manage`, `marketing.view` / `marketing.create` / `marketing.update` (ইমেইল/বক্স অ্যাক্সেস `EmailMailboxAccess` দিয়েও যাচাই হয়)।
- **ফোনে যা কঠিন:** HTML টেমপ্লেট ডিজাইন, IMAP মেইল ইম্পোর্ট, বড় ফাইল (১২ MB পর্যন্ত) অ্যাটাচমেন্ট ম্যানেজমেন্ট, Amazon SES/DKIM সেটআপ।
- **প্রস্তাবিত API (`/api/v1/app/erp/email/*`, `sms/*`):**
  - `GET email/threads?folder=&q=`, `GET email/threads/{id}`, `POST email/threads/{id}/reply`, `POST email/compose`
  - `GET sms/summary` (ব্যালেন্স ও আজকের সংখ্যা), `GET broadcasts`

---

## ২. Products (পণ্য)

- **Filament resource / page:**
  - `app/Filament/Resources/Products/ProductResource.php` (`ListProducts`, `CreateProduct`, `EditProduct`, `ViewProduct`, `BulkUpdateStock`, `TrashedProducts`)
  - `app/Filament/Resources/Categories/CategoryResource.php`
  - `app/Filament/Resources/Media/MediaResource.php`
  - `app/Filament/Resources/ProductCarousels/ProductCarouselResource.php`
  - `app/Filament/Resources/ProductReviews/ProductReviewResource.php`
- **মূল কাজ:**
  - পণ্যের তালিকা (ছবি, দাম, স্টক, লো-স্টক), নতুন পণ্য যোগ, দাম/স্টক/বিবরণ বদলানো, ভ্যারিয়েশন দেখা, রিভিউ অনুমোদন/বাতিল।
- **Service ও Model:**
  - `ProductCsvService`, `ProductTrashService`, `StockMovementService`
  - Models: `Product`, `ProductVariant`, `Category`, `Media`, `ProductCarousel`, `ProductSpec`, `ProductDocument`, `ProductReview`
- **Permission:** `inventory.view`, `inventory.create`, `inventory.update`, `inventory.delete` (Trash/Restore)।
- **ফোনে যা কঠিন:** বড় ভ্যারিয়েশন ম্যাট্রিক্স সম্পাদনা, একাধিক স্পেসিফিকেশন/ডাউনলোড টেবিল, CSV বাল্ক ইম্পোর্ট/এক্সপোর্ট, Media Hub-এ একসাথে অনেক ফাইল আপলোড।
- **প্রস্তাবিত API (`/api/v1/app/erp/products/*`):**
  - `GET products?q=&category=&low_stock=`, `GET products/{id}`
  - `POST products` (সহজ ফর্ম + ফোনের ক্যামেরা/গ্যালারি থেকে ছবি), `PATCH products/{id}` (দাম/নাম/স্ট্যাটাস)
  - `GET categories`

---

## ৩. Orders / Sales (অর্ডার ও বিক্রি)

- **Filament resource / page:**
  - `app/Filament/Resources/Orders/OrderResource.php` (`ListOrders`, `CreateOrder`, `EditOrder`, `ViewOrder`)
  - `app/Filament/Resources/Customers/CustomerResource.php`
  - `app/Filament/Resources/CustomerPayments/CustomerPaymentResource.php`
  - `app/Filament/Resources/Quotations/QuotationResource.php`
  - `app/Filament/Resources/Leads/LeadResource.php`
  - `app/Filament/Resources/Offers/` (ফ্ল্যাশ সেল/অফার)
- **মূল কাজ:**
  - অর্ডার তালিকা (Confirmed, Processing, Completed, Cancelled, Returned), নতুন অর্ডার তৈরি, ধাপ এগোনো, কুরিয়ার বুকিং, হাতে ডেলিভারি/পেমেন্ট রেকর্ড, কাস্টমারকে ইমেইল/সারাংশ PDF শেয়ার, কাস্টমার বকেয়া ও রিস্ক স্কোর দেখা।
- **Service ও Model:**
  - `OrderWorkflowService`, `OrderStatusWorkflowService`, `OrderDeliveryService`, `OrderPaidAmountService`, `OrderStockCheckService`, `OrderSummaryCardPdfService`, `CustomerRiskService`, `CustomerOrderSummaryService`, `OrderSampleService`
  - Models: `Order`, `OrderItem`, `OrderPayment`, `OrderCost`, `OrderSample`, `Customer`, `CustomerPayment`, `Quotation`, `Lead`
- **Permission:** `sales.view`, `sales.create`, `sales.update`, `sales.delete`, `crm.view`, `crm.manage`, `crm.delete`।
- **ফোনে যা কঠিন:** Nuport CSV ইম্পোর্ট ও স্টক সমন্বয়, লম্বা হোলসেল কোটেশন ফর্ম, বহু আইটেম ও শর্ট-শিপমেন্ট সম্পাদনা।
- **প্রস্তাবিত API (`/api/v1/app/erp/orders/*`, `customers/*`):**
  - `GET orders?status=&q=&period=`, `GET orders/{id}`, `POST orders` (দ্রুত অর্ডার)
  - `POST orders/{id}/stage`, `POST orders/{id}/payment`, `POST orders/{id}/book-courier`, `GET orders/{id}/summary-pdf`
  - `GET customers?q=`, `GET customers/{id}` (বকেয়া ও রিস্ক স্কোর সহ)

---

## ৪. Sales Report (বিক্রির রিপোর্ট)

- **Filament resource / page / widget:**
  - `app/Filament/Clusters/Reports.php` ও রিপোর্ট পেজসমূহ (`ResellerSalesReport`, `WarehouseStockReport`, `CourierMerchantDashboard`, `SupplierReport` ইত্যাদি)
  - `app/Filament/Widgets/*` (ড্যাশবোর্ডের সেলস/ফাইন্যান্স/কুরিয়ার উইজেট)
- **মূল কাজ:**
  - তারিখ অনুযায়ী মোট বিক্রি, অর্ডার সংখ্যা, কালেকশন, বকেয়া, কুরিয়ার ডেলিভারি হার, লাভ/খরচের সারাংশ দেখা।
- **Service ও Model:** `ReportService`, `ResellerSalesReportService`, `CourierReportService`, `AccountBalanceService`।
- **Permission:** `reports.view`, `reports.export`, `finance.dashboard`।
- **ফোনে যা কঠিন:** বড় টেবিলের CSV/Excel এক্সপোর্ট এবং বহু-কলাম তুলনামূলক রিপোর্ট।
- **প্রস্তাবিত API (`/api/v1/app/erp/reports/*`):**
  - `GET reports/sales?from=&to=` (KPI + দৈনিক সারাংশ + টপ পণ্য)
  - `GET reports/overview` (মালিকের 3D Command Center-এর জন্য আজকের সংক্ষিপ্ত সংখ্যা)

---

## ৫. Inventory / Stock (স্টক ও ওয়্যারহাউস)

- **Filament resource / page:**
  - `app/Filament/Resources/StockMovements/StockMovementResource.php`
  - `app/Filament/Resources/Warehouses/WarehouseResource.php`
  - `app/Filament/Resources/StockPools/StockPoolResource.php` (`BulkLinkStockPools`)
  - `app/Filament/Pages/WarehouseStockReport.php`, `WarehouseTransferHistory.php`
  - `app/Filament/Resources/Containers/ContainerResource.php`, `Shipments/ShipmentResource.php`
- **মূল কাজ:**
  - ওয়্যারহাউস অনুযায়ী স্টক দেখা, লো-স্টক তালিকা, স্টক ট্রান্সফার (এক ওয়্যারহাউস থেকে অন্যটায়), ড্যামেজ/অ্যাডজাস্টমেন্ট, কন্টেইনার ও শিপমেন্টের অবস্থা দেখা।
- **Service ও Model:** `StockMovementService`, `WarehouseTransferService`, `LowStockAlertService`, `StockPoolMembership`; Models: `StockMovement`, `Warehouse`, `ProductVariantWarehouseStock`, `StockPool`, `Container`, `Shipment`।
- **Permission:** `inventory.view`, `inventory.create`, `inventory.update`, `inventory.delete`।
- **ফোনে যা কঠিন:** বাল্ক স্টক আপডেট টেবিল, ক্রস-কোম্পানি স্টক পুল বাল্ক লিংকিং।
- **প্রস্তাবিত API (`/api/v1/app/erp/inventory/*`):**
  - `GET inventory/stock?warehouse_id=&low_stock=1&q=`
  - `GET inventory/warehouses`, `POST inventory/transfer`, `POST inventory/adjust`
  - `GET inventory/shipments` (পথে থাকা শিপমেন্ট — মালিকের Warehouse tile-এও কাজে লাগবে)

---

## ৬. Purchasing (ক্রয় ও সাপ্লায়ার)

- **Filament resource / page:**
  - `app/Filament/Resources/Purchases/PurchaseResource.php` (`ListPurchases`, `CreatePurchase`, `EditPurchase`, `ViewPurchase`, `TrashedPurchases`)
  - `app/Filament/Resources/Suppliers/SupplierResource.php`
  - `app/Filament/Resources/SupplierPayments/SupplierPaymentResource.php`
  - `app/Filament/Resources/PurchaseReceipts/` ও `SupplierOrders/`
  - `app/Filament/Resources/SupplierImports/SupplierImportResource.php`
- **মূল কাজ:**
  - পারচেজ তালিকা ও ৮ ধাপের ইম্পোর্ট স্ট্যাটাস এগোনো, সাপ্লায়ারের বকেয়া ও পেমেন্ট দেখা, গুডস রিসিট দেখা।
- **Service ও Model:** `PurchaseWorkflowService`, `LandedCostService`, `SupplierReportService`, `SupplierImportService`; Models: `Purchase`, `PurchaseItem`, `Supplier`, `SupplierPayment`, `PurchaseReceipt`, `SupplierOrder`, `LcFile`।
- **Permission:** `purchasing.view`, `purchasing.create`, `purchasing.update`, `purchasing.delete`।
- **ফোনে যা কঠিন:** ৫ ধাপের Create Purchase উইজার্ড, LC ফাইল ও ল্যান্ডেড কস্ট ওয়ার্কশিট, PI/CI/PL ডকুমেন্ট ফর্ম, ব্রাউজার এক্সটেনশন ইম্পোর্ট।
- **প্রস্তাবিত API (`/api/v1/app/erp/purchasing/*`):**
  - `GET purchases?status=`, `GET purchases/{id}`, `POST purchases/{id}/advance`
  - `GET suppliers?q=`, `GET suppliers/{id}`

---

## ৭. Courier (কুরিয়ার ও পার্সেল)

- **Filament resource / page:**
  - `app/Filament/Resources/CourierBookings/CourierBookingResource.php`
  - `app/Filament/Resources/CourierReturns/CourierReturnResource.php`
  - `app/Filament/Resources/CourierProviders/CourierProviderResource.php`
  - `app/Filament/Resources/CourierStatusLogs/CourierStatusLogResource.php`
  - `app/Filament/Pages/ScanParcels.php`, `FraudChecker.php`, `CourierHandoverSheet.php`, `CourierMerchantDashboard.php`, `CourierPaymentHistory.php`
- **মূল কাজ:**
  - কুরিয়ার বুকিং (Steadfast, Pathao, RedX, eCourier, Manual), লাইভ ট্র্যাকিং দেখা, ফোনের ক্যামেরা দিয়ে পার্সেল বারকোড স্ক্যান (`ScanParcels`), ফোন নম্বর দিয়ে ফ্রড চেক (`FraudChecker`), রিটার্ন পার্সেল রিসিভ করা।
- **Service ও Model:** `CourierService`, `CourierManager`, `CourierAlertService`, `ExternalCourierFraudService`, `CourierReportService`; Models: `CourierBooking`, `CourierProvider`, `CourierReturn`, `CourierStatusLog`।
- **Permission:** `sales.view`, `sales.create`, `sales.update` (বুকিং ও স্ক্যানিং; `CourierProvider` সেটিংস সাধারণত ম্যানেজার/সুপার অ্যাডমিন)।
- **ফোনে যা কঠিন:** কুরিয়ার API কী/ওয়েবহুক সেটআপ, বড় হ্যান্ডওভার শিট প্রিন্ট করা। *(বিপরীতে: পার্সেল স্ক্যান ও ফ্রড চেক ফোনেই সবচেয়ে সুবিধাজনক!)*
- **প্রস্তাবিত API (`/api/v1/app/erp/courier/*`):**
  - `GET courier/bookings?status=&q=`, `POST courier/scan`, `GET courier/fraud-check?phone=`
  - `GET courier/returns`, `POST courier/returns/{id}/receive`

---

## ৮. Reseller (রিসেলার ব্যবস্থাপনা)

- **Filament resource / page:**
  - `app/Filament/Resources/Resellers/ResellerResource.php`
  - `app/Filament/Resources/ResellerPayoutRequests/ResellerPayoutRequestResource.php`
  - `app/Filament/Resources/ResellerCommissions/ResellerCommissionResource.php`
  - `app/Filament/Resources/ResellerDeposits/ResellerDepositResource.php`
  - `app/Filament/Resources/ResellerLevels/ResellerLevelResource.php`
  - `app/Filament/Pages/ResellerSalesReport.php`, `ResellerSettings.php`
- **মূল কাজ:**
  - নতুন রিসেলার আবেদন অনুমোদন/বাতিল, রিসেলার উত্তোলন অনুরোধ (Payout Request) যাচাই/অনুমোদন/বাতিল, ডিপোজিট ও কমিশন লেজার দেখা, রিসেলার সেলস রিপোর্ট।
- **Service ও Model:** `ResellerPayoutService`, `ResellerCommissionService`, `ResellerDepositService`, `ResellerSalesReportService`; Models: `Customer` (`reseller_status`), `ResellerPayoutRequest`, `ResellerCommission`, `ResellerDepositEntry`, `ResellerLevel`।
- **Permission:** `sales.view` / `sales.update` (রিসেলার তালিকা), `voucher.verify` / `voucher.approve` (উত্তোলন ভাউচার অনুমোদন), `reports.view`।
- **ফোনে যা কঠিন:** ভ্যারিয়েশন অনুযায়ী বাল্ক রিসেলার প্রাইস টেবিল, কাস্টম ডোমেইন DNS যাচাই ও সেটিংস।
- **প্রস্তাবিত API (`/api/v1/app/erp/resellers/*`):**
  - `GET resellers?status=`, `POST resellers/{id}/approve`
  - `GET resellers/payout-requests`, `POST resellers/payout-requests/{id}/approve`, `POST resellers/payout-requests/{id}/reject`

---

## ৯. প্রস্তাবিত কাজের ক্রম (কোনটা আগে আনলে সবচেয়ে কাজে লাগবে)

1. **Orders / Sales + Courier (সর্বোচ্চ অগ্রাধিকার):** অফিস কর্মচারীদের প্রতিদিনের ৮০% কাজ এখানেই — অর্ডার দেখা, ধাপ বদলানো, কুরিয়ার বুকিং, ফোনের ক্যামেরায় পার্সেল স্ক্যান ও ফ্রড চেক।
2. **Inventory / Stock (দ্বিতীয়):** ওয়্যারহাউস স্টক দেখা, লো-স্টক অ্যালার্ট, স্টক ট্রান্সফার ও পথে থাকা শিপমেন্ট — এটি মালিকের 3D হোমের **Warehouse** tile-ও চালু করে দেবে।
3. **Sales Report (তৃতীয়):** কম ফর্ম, শুধু রিড-অনলি সংখ্যা — মালিক ও ম্যানেজারের জন্য প্রতিদিন দ্রুত ব্যবসার অবস্থা দেখা সহজ হবে।
4. **Products (চতুর্থ):** পণ্য খোঁজা, দাম/স্টক বদলানো এবং ফোন ক্যামেরা থেকে নতুন পণ্য যোগ।
5. **Email / SMS (পঞ্চম):** মালিকের Command Center থেকে সরাসরি ইমেইল দেখা/পাঠানো এবং কর্মচারীদের ইনবক্স উত্তর।
6. **Reseller (ষষ্ঠ):** রিসেলার আবেদন ও উত্তোলন অনুরোধ অনুমোদন (অল্প বোতামের কাজ, ফোনে দ্রুত হয়)।
7. **Purchasing (সপ্তম):** বড় ফর্ম ও LC ডকুমেন্ট ওয়েবসাইটেই ভালো; অ্যাপে প্রথমে শুধু পারচেজ তালিকা, ধাপ এগোনো ও সাপ্লায়ার বকেয়া দেখা।
