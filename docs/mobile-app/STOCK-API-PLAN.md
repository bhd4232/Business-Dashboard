# Inventory ও Purchasing — Mobile API ও Screen নকশা

> উৎস: `ERP-MODULES.md`, `StockMovement.php`, `StockMovementService.php`, `WarehouseTransferService.php`, `Purchase.php`, `PurchaseWorkflowService.php`, `Shipment.php`, `Container.php`, `OfficeRecordsController.php`।
> কোনো কোড বদলানো হয়নি। সব নিয়ম ERP-র কোড থেকে নেওয়া।

---

## ১. ERP-তে এখন কী আছে

### ১.১ Inventory (স্টক ও ওয়্যারহাউস)
| অংশ | Filament Resource / Page | Service / Model | Permission |
|---|---|---|---|
| **Stock Movements** | `StockMovementResource` | `StockMovement`, `StockMovementService`, `WarehouseTransferService` | `inventory.view`, `inventory.create`, `inventory.update` |
| **Warehouses & Reports** | `WarehouseResource`, `WarehouseStockReport`, `WarehouseTransferHistory` | `Warehouse`, `ProductVariantWarehouseStock`, `LowStockAlertService` | `inventory.view`, `inventory.create`, `inventory.update`, `inventory.delete` |
| **Stock Pools** | `StockPoolResource`, `BulkLinkStockPools` | `StockPool`, `StockPoolMembership` | `inventory.view`, `inventory.update`, `inventory.delete` |
| **Containers & Shipments** | `ContainerResource`, `ShipmentResource` | `Container`, `Shipment` | `purchasing.view`, `purchasing.create`, `purchasing.update` |

### ১.২ Purchasing (ক্রয় ও সাপ্লায়ার)
| অংশ | Filament Resource / Page | Service / Model | Permission |
|---|---|---|---|
| **Purchases** | `PurchaseResource` (`ListPurchases`, `CreatePurchase`, `EditPurchase`, `ViewPurchase`) | `Purchase`, `PurchaseItem`, `PurchaseWorkflowService`, `PurchaseStatusTransition`, `LandedCostService` | `purchasing.view`, `purchasing.create`, `purchasing.update`, `purchasing.delete` |
| **Purchase Receipts & Supplier Orders** | `PurchaseReceiptResource`, `SupplierOrderResource` | `PurchaseReceipt`, `SupplierOrder` | `purchasing.view`, `purchasing.create`, `purchasing.update`, `purchasing.delete` |
| **Suppliers & Payments** | `SupplierResource`, `SupplierPaymentResource`, `SupplierReport` | `Supplier`, `SupplierPayment`, `SupplierReportService` | `purchasing.view`, `purchasing.create`, `purchasing.update`, `accounts.create` |

---

## ২. Status নিয়ম (কোড থেকে)

- **StockMovement ধরণ (`StockMovement::userSelectableTypes()`):** `opening`, `purchase`, `sale`, `return`, `damage` (সাথে `damage_source`: `customer_return` / `shipment` / `other`), `adjustment`। *(`transfer` কখনো হাতে বেছে নেওয়া যায় না — শুধু স্টক পুল বা `WarehouseTransferService` তৈরি করে।)*
- **Purchase ৮ ধাপের ইম্পোর্ট প্রবাহ (`Purchase::FLOW` ও `Purchase::TRANSITIONS`):**
  `draft` → `china_purchased` → `factory_pickup` → `china_port_shipped` → `chittagong_arrived` → `chittagong_unloaded` → `in_transit_to_warehouse` → `warehouse_unloaded` → `received` (অথবা শেষ হওয়ার আগে `cancelled`)।
  - **গুরুত্বপূর্ণ:** শুধু শেষ ধাপ `received`-এ পৌঁছালে `PurchaseWorkflowService::transition()` স্টক লেজারে মাল যোগ করে।
- **Shipment status (`Shipment::STATUSES`):** `planned`, `booked`, `shipped`, `in_transit`, `customs`, `received`, `cancelled`।
- **Container status (`Container::STATUSES`):** `planned`, `booked`, `in_transit`, `customs`, `arrived`, `released`, `cancelled`।

---

## ৩. মালিকের Home-এর **Warehouse** টাইল (O20) কীভাবে হিসাব হবে

`OfficeController::home()`-এ এখন `warehouse_in_stock` ও `warehouse_in_transit` দুটিই `null` (অ্যাপে **"শীঘ্রই"** দেখায়)। আসল হিসাব আসবে নিচের দুটি উৎস থেকে (`eachCompany` দিয়ে, অনুমতিপ্রাপ্ত কোম্পানিগুলোর ওপর):

1. **`warehouse_in_stock` (স্টকে আছে / লো-স্টক সতর্কতা):**
   - `Product::query()->where('is_active', true)->where('stock', '>', 0)->exists()` (অথবা মোট সক্রিয় পণ্যের সংখ্যা ও `stock <= reorder_level` লো-স্টক সংখ্যা — `LowStockAlertService` / `ProductStatsOverview`-এর একই নিয়ম)।
2. **`warehouse_in_transit` (পথে আছে):**
   - `Purchase::query()->whereIn('status', [STATUS_CHINA_PURCHASED .. STATUS_WAREHOUSE_UNLOADED])->exists()` **অথবা** `Shipment::query()->whereIn('status', ['booked', 'shipped', 'in_transit', 'customs'])->exists()`।
   - চাইলে পিল-এ শুধু হ্যাঁ/না নয়, সাথে `in_transit_count` ও `low_stock_count` সংখ্যাও পাঠানো যেতে পারে।

---

## ৪. প্রস্তাবিত Mobile API (`/api/v1/app/office/*`)

> ধাঁচ: `OfficeRecordsController` (`eachCompany` / `inCompany`), টাকা **decimal string**, সব POST রুটে `throttle:30,1`।

| Method & Path | কাজ | কোন Service ডাকবে | Permission |
|---|---|---|---|
| `GET /office/inventory/stock?warehouse_id=&low_stock=1&q=` | ওয়্যারহাউস অনুযায়ী স্টক ও লো-স্টক তালিকা | `StockMovementService::stockForProductInWarehouse()` + `WarehouseStockReport` কোয়েরি | `inventory.view` |
| `GET /office/inventory/warehouses` | কোম্পানির সক্রিয় ওয়্যারহাউস তালিকা | `Warehouse::query()` (`eachCompany`) | `inventory.view` |
| `POST /office/inventory/adjust` | ড্যামেজ বা স্টক অ্যাডজাস্টমেন্ট রেকর্ড | `StockMovementService` | `inventory.update` |
| `POST /office/inventory/transfer` | এক ওয়্যারহাউস থেকে অন্যটায় স্টক ট্রান্সফার (`{ product_id, variant_id?, from_warehouse_id, to_warehouse_id, quantity, note? }`) | `WarehouseTransferService::transfer()` | `inventory.update` |
| `GET /office/purchases?status=&q=` | পারচেজ তালিকা (চালু/পথে থাকা আগে) | `Purchase::query()` (`eachCompany`) | `purchasing.view` |
| `GET /office/purchases/{company}/{id}` | পারচেজ বিস্তারিত: সাপ্লায়ার, আইটেম, ৮ ধাপের টাইমলাইন, `next_status`, শিপমেন্ট | `Purchase::with(['supplier', 'items', 'shipments', 'statusTransitions'])` | `purchasing.view` |
| `POST /office/purchases/{company}/{id}/advance` | পারচেজ পরের ধাপে এগোনো (যেমন `warehouse_unloaded` → `received`, মাল পৌঁছালে স্টক বুক হয়) | `PurchaseWorkflowService::transition()` | `purchasing.update` |
| `GET /office/shipments?status=` | পথে থাকা শিপমেন্ট ও কন্টেইনার তালিকা | `Shipment::with(['container', 'purchase'])` (`eachCompany`) | `purchasing.view` |
| `GET /office/suppliers?q=` | সাপ্লায়ার তালিকা ও বকেয়া ব্যালেন্স | `Supplier::query()` (`eachCompany`) | `purchasing.view` |

---

## ৫. কোন কাজ ওয়েবসাইটেই থাকা ভালো (এবং কেন)

- **৫ ধাপের নতুন Import Purchase উইজার্ড, LC ফাইল ও Landed Cost ওয়ার্কশিট** (`CreatePurchase`, `LcFileService`, `LandedCostService`): চীন-টু-বিডি ১২টি কস্ট হেড, এক্সচেঞ্জ রেট, PI/CI/PL PDF ও বহু লাইন ফোনে করা কঠিন।
- **Stock Pool তৈরি ও Bulk Link** (`StockPoolResource`, `BulkLinkStockPools`): ক্রস-কোম্পানি স্টক ম্যাপিং ভুল হলে দুই কোম্পানির স্টক নষ্ট হতে পারে।
- **Purchase / Supplier Trash ও Restore** (`TrashedPurchases`, `TrashedPurchaseReceipts`): স্টক ও সাপ্লায়ার ব্যালেন্স একসাথে বদলায় — ওয়েবসাইটেই নিরাপদ।

---

## ৬. App-এ যে Screen-গুলো লাগবে

1. **Stock তালিকা স্ক্রিন:** ওয়্যারহাউস ড্রপডাউন, **Low Stock** টগল, সার্চ; প্রতি সারিতে পণ্য, বর্তমান স্টক, রিঅর্ডার লেভেল এবং দ্রুত **ট্রান্সফার** / **ড্যামেজ** বোতাম।
2. **Stock Transfer / Adjust ডায়ালগ:** পণ্য, কোন ওয়্যারহাউস থেকে কোনটায় (বা ড্যামেজের উৎস), পরিমাণ ও নোট।
3. **Purchases ও Shipments স্ক্রিন:** দুই ট্যাব — **পথে আছে** ও **সব পারচেজ**; পারচেজ খুললে ৮ ধাপের প্রগ্রেস ও এক বোতাম — **পরের ধাপে নিন** (শেষ ধাপে **"মাল পেয়েছি (Received)"** নিশ্চিতকরণ ডায়ালগ)।
4. **Suppliers তালিকা স্ক্রিন:** নাম, ফোন (কল বোতাম), মোট বকেয়া ব্যালেন্স।
