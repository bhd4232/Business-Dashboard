# Alibaba / 1688 সাপ্লায়ার ইমপোর্ট — ফুল প্ল্যান

> **Status:** Final plan — বাস্তবায়িত (Phases 0–7 ও hardening ship হয়েছে) + Amazon support আলাদা `feature/amazon-supplier-import` branch-এ
> **Owner request:** ২০২৬-১১-১০
> **Entry point:** **Purchasing → Purchases → New purchase → Import from supplier link**
> **Branch:** `feature/warehouse-master` — main feature commit `dcc0ca5` (Alibaba/1688 extension import); warehouse/status work lives on the same branch
> **মূল নীতি:** ERP সার্ভার কোনো মার্কেটপ্লেস scrape করবে না। ইউজারের নিজের ব্রাউজারে খোলা পেজ থেকে ব্রাউজার এক্সটেনশন ডেটা পাঠাবে।

---

## ০. Owner-এর চূড়ান্ত সিদ্ধান্ত

1. **এন্ট্রি পয়েন্ট Purchase create page**, Product create page নয়।
2. প্রথমে শুধু **Alibaba + 1688** (Amazon/অন্য সাইট পরে)।
3. **AI নেই, server-side scraping নেই** — ব্রাউজার এক্সটেনশনই ডেটা আনে।
4. এক্সটেনশন থেকে আসবে: নাম, description, সব ছবি, সব ভিডিও, MOQ/price tier, সম্ভাব্য variants।
5. **cost_price** = মার্কেটপ্লেসের দাম (MOQ/tier দাম কোম্পানির currency-তে convert করে)।
6. **sale_price manual** — staff review panel-এ নিজে দেবে; কখনো অটো সেট হবে না।
7. ইমপোর্ট করা প্রোডাক্ট ওয়েবসাইটে **Upcoming / Pre-order** হিসেবে দেখাবে; কাস্টমার প্রি-অর্ডার করতে পারবে।
8. Purchase **Received** হয়ে stock এলে প্রোডাক্ট অটো **Available** হবে, প্রি-অর্ডার বন্ধ হবে।
9. **সব ছবি ও সব ভিডিও** ডাউনলোড হবে; ভিডিও FFmpeg দিয়ে compress হবে (থাকলে)।
10. প্রতিটি কোম্পানির একাধিক **warehouse** থাকতে পারে; purchase-এ destination warehouse select হবে।
11. Purchase status flow-এ **Narayanganj** শব্দ থাকবে না — শুধু **warehouse**।
12. 1688-এর **browser-translated DOM** সাপোর্ট করবে।
13. এক্সটেনশন **Chrome/Edge (MV3) + Firefox** — দুটোই।

---

## ১. শুরুর ধারণা থেকে সংশোধন

প্রথম প্রস্তাব ছিল **Product create page**-এ লিংক পেস্ট করে ফর্ম অটো-ফিল। Owner সংশোধন করেন:

| প্রথম ধারণা | চূড়ান্ত সিদ্ধান্ত |
|---|---|
| Product create-এ link import | **Purchase create-এ supplier link import** |
| Server HTTP fetch / headless browser / AI mapper | **Browser extension** — logged-in পেজ থেকে capture |
| যেকোনো সাইট | প্রথমে **Alibaba + 1688** |
| শুধু product তৈরি | **Draft purchase + Upcoming/pre-order product** একসাথে |
| Stock সরাসরি সেট | Stock শুধু **purchase received** হলে ledger-এ book |

শিক্ষা: anti-bot সাইটে সার্ভার-সাইড scraping ভঙ্গুর; ইউজারের ব্রাউজার থেকে capture করলে IP block/captcha সমস্যা থাকে না।

---

## ২. চূড়ান্ত আর্কিটেকচার

```
Alibaba / 1688 product page
(ইউজারের ব্রাউজারে খোলা, logged-in, 1688 হলে translated DOM)
        ↓
Browser Extension (Chrome/Edge + Firefox)
  • pairing code
  • title, description
  • all images
  • all videos
  • MOQ price / price tiers
  • best-effort variants (size/colour/SKU)
        ↓  POST /api/v1/purchase-import/items  (Bearer token)
ERP API
        ↓
supplier_imports (status = pending, company-scoped)
        ↓
Supplier Imports page (প্রতি ১৫ সেকেন্ডে poll)
        ↓  Review & import
Draft Purchase + Product
  • product: status = coming_soon, is_preorder = true, awaiting_purchase_id
  • purchase: draft (অথবা china_purchased)
  • media download background job
        ↓
Website: Upcoming / Pre-order → customer pre-order
        ↓
Purchase status: ৮ ধাপ → Received
        ↓
Stock booked in selected warehouse
Product auto Available, is_preorder = false
```

---

## ৩. ডেটা মডেল

### ৩.১ `supplier_import_tokens`

Extension pairing ও API auth:

| Column | Notes |
|---|---|
| `id` | |
| `company_id` | company-scoped |
| `user_id` | যে staff pair করেছে |
| `label` | যেমন "Chrome on Windows" |
| `token_hash` | SHA-256; plain token কখনো 저장 নয় |
| `pairing_code_hash` | one-time code-এর hash |
| `pairing_expires_at` | ১০ মিনিট |
| `paired_at` | |
| `last_used_at` | |
| timestamps | |

- একই টেবিলে pairing code ও long-lived token — আলাদা pairing table নেই।
- Code one-time; pair হওয়ার পর code hash মুছে যায়, token hash থেকে যায়।
- ERP থেকে revoke করা যায় (token hash null / row delete)।

### ৩.২ `supplier_imports`

| Column | Notes |
|---|---|
| `id` | |
| `company_id` | |
| `user_id` | |
| `supplier_import_token_id` | |
| `source` | `alibaba` / `1688` |
| `source_url` | original product URL |
| `title` | |
| `payload` | JSON: title, description, price, images, videos, variants, MOQ |
| `status` | `pending` / `imported` / `discarded` |
| `purchase_id` | import হলে তৈরি purchase |
| timestamps | |

### ৩.৩ Product-এ নতুন ফিল্ড

- `products.supplier_url` — source link
- `products.awaiting_purchase_id` → `purchases.id` — যে purchase receive হলে product available হবে
- `product_videos` table — `company_id`, `product_id`, `path`, `sort_order`
  - প্রথম video `products.video_path`-এ-ও থাকে (storefront main video)
  - product page-এ read-only **Videos** tab

### ৩.৪ Warehouse ও stock (আগের ধাপে তৈরি)

- `warehouses` — name, code, address, contact, phone, `is_default`, `is_active`, `sort_order`, SoftDeletes
- `stock_movements.warehouse_id`
- `product_variant_warehouse_stocks`
- `purchases.warehouse_id`, `orders.warehouse_id`
- `purchase_status_transitions` — from/to, changed_by, note, created_at

---

## ৪. API contract

Base: `/api/v1/purchase-import`

### ৪.১ Pair

`POST /pair` — public, throttle 10/min/IP

```json
{ "code": "123456", "label": "Chrome on Windows" }
```

Response:

```json
{
  "data": {
    "token": "long-random-token",
    "company": "ZamZam International",
    "paired_at": "..."
  }
}
```

- Code one-time, ১০ মিনিটে expire।
- Token একবারই দেখানো হয়; server শুধু SHA-256 hash রাখে।
- Invalid/used/expired code → `422`।

### ৪.২ Capture page

`POST /items` — `Authorization: Bearer <token>`

```json
{
  "source": "alibaba",
  "source_url": "https://www.alibaba.com/product-detail/...",
  "title": "Wireless Earbuds",
  "items": [{
    "title": "Wireless Earbuds",
    "price": 8.5,
    "currency": "USD",
    "moq": 20,
    "description": "Bluetooth earbuds …",
    "images": ["https://cbu01.alicdn.com/..."],
    "videos": ["https://.../video.mp4"],
    "variants": [
      { "options": { "Color": "Black" }, "price": 8.5, "moq": 1 }
    ]
  }]
}
```

- `source` শুধু `alibaba` / `1688`; `source_url` সেই মার্কেটপ্লেসের হতে হবে।
- প্রতি item-এ সর্বোচ্চ ৫টি product, ১৫টি image, ৮টি video।
- Media URL আবার download-এর সময় allowlist-এ যাচাই হয়।
- Capture `supplier_imports`-এ `pending` হিসেবে জমা হয়।

Response: `201 { "data": { "id": 42, "status": "pending" } }`

- Missing token → `401`
- Contract: `docs/api/purchase-import-api.md`

---

## ৫. Browser extension

### ৫.১ সাপোর্ট

- Chrome / Edge — Manifest V3 (`browser-extension/manifest.json`)
- Firefox — `manifest.firefox.json`

### ৫.২ Install ও pairing

1. Chrome: `chrome://extensions` → Developer mode → **Load unpacked** → `browser-extension/`
2. Firefox: `manifest.firefox.json` কে `manifest.json`-এর জায়গায় copy → `about:debugging` → Load Temporary Add-on
3. ERP: **Purchases → New purchase → Import from supplier link → Pair browser extension**
4. ERP দেয় **six-digit code** (১০ মিনিট)
5. Extension-এ ERP server URL + code দিয়ে **Pair**
6. Alibaba/1688 product page খুলে **Capture this page**

> Supplier import page-এর **Pair browser extension** popup-এ **Download extension (.zip)** বাটন আছে; পেজ হেডারে আলাদা ডাউনলোড বাটন নেই। Android WebView-এ zip bytes render না করে download হয়।

### ৫.৩ Capture logic

- Page-এর visible DOM থেকে পড়ে — 1688-এর browser-translated DOM ঠিক আছে।
- Best-effort:
  - title/description
  - সব high-res image
  - সব video URL
  - price range + MOQ + tier price
  - variant (Size/Colour/SKU/price/image)
- Embed করা Chinese JSON-এর বদলে visible DOM prioritize করে।
- Page translate না হলে "আগে Translate করুন" warning।
- Extension install/update-এর পর পেজ reload করতে হয়।

### ৫.৪ Media host allowlist

শুধু Alibaba/1688 property host:

- `alibaba.com`
- `1688.com`
- `alicdn.com`
- `taobao.com`
- `tbcdn.cn`
- `126.net` (1688 CDN)

Private/local URL সার্ভারে গ্রহণ করা হয় না; redirect-ও allowlist-এর বাইরে follow করে না।

---

## ৬. Purchase create ও ৮-ধাপ status flow

### ৬.১ Entry point

**Purchases → New purchase → Import from supplier link** → hidden **Supplier imports** page।

- প্রতি ১৫ সেকেন্ডে poll
- **Review & import** মোডালে চায়:
  - product name
  - cost price (মার্কেটপ্লেস দাম)
  - **selling price** (manual)
  - quantity (MOQ)
  - pre-order advance %
  - supplier
  - warehouse
  - detected variations-এর preview + **Create the detected variations** toggle (বন্ধ করলে একটি simple product তৈরি হয়)
- Confirm করলে:
  - **Draft purchase** তৈরি
  - **Upcoming/pre-order product** তৈরি
  - media download job queue

### ৬.২ Status (৮ + draft/cancelled)

| # | Key | English | বাংলা |
|---|---|---|---|
| — | `draft` | Draft | ড্রাফট |
| 1 | `china_purchased` | Purchased in China | চায়না থেকে প্রোডাক্ট কেনা হয়েছে |
| 2 | `factory_pickup` | Picked up from factory | ফ্যাক্টরি থেকে পিকআপ |
| 3 | `china_port_shipped` | Loaded on ship at China port | চায়না পোর্টে জাহাজে লোড |
| 4 | `chittagong_arrived` | Arrived at Chittagong port | চিটাগাং বন্দরে পৌঁছেছে |
| 5 | `chittagong_unloaded` | Chittagong unload / truck loading | চিটাগাং খালাস, ট্রাকে লোড |
| 6 | `in_transit_to_warehouse` | **On the way to warehouse** | **ওয়ারহাউসে যাচ্ছে** |
| 7 | `warehouse_unloaded` | Unloaded at warehouse | ওয়ারহাউজে আনলোড |
| 8 | `received` | Received | মাল রিসিভ হয়েছে |
| — | `cancelled` | Cancelled | বাতিল |

> বাস্তবায়নে status 5-এর key `chittagong_unloaded` (প্ল্যানে প্রথমে `chittagong_truck_loading` ছিল)।

### ৬.৩ Flow

```
draft
  → china_purchased
  → factory_pickup
  → china_port_shipped
  → chittagong_arrived
  → chittagong_unloaded
  → in_transit_to_warehouse
  → warehouse_unloaded
  → received
```

- Normal flow: **এক ধাপ করে Next**
- Admin correction: previous/cancel; received থেকে পিছালে stock adjust
- **Stock শুধু `received`-এ book**; 1–7 ধাপে stock বাড়ে না
- Timeline-এ `"On the way to warehouse — {warehouse name}"`
- প্রতি ধাপে history: `purchase_status_transitions`

### ৬.৪ View Purchase page

- ৮-ধাপ timeline (done/current/next)
- **Next: [status]** বাটন
- Received-এর আগে stock warning: "X pcs stock-এ যোগ হবে"
- Cancel শুধু received-এর আগে
- প্রতি ধাপে timestamp + changed by

### ৬.৫ Create / Edit

- Manual purchase: default `draft`
- Imported supplier purchase: default `china_purchased` (step 1)
- "Create as received" option থাকলে stock এখনই book
- Edit-এ correction status select; received থেকে পিছালে confirmation

---

## ৭. Product lifecycle

### Review & import-এর সময়

Product তৈরি হয় এবং সাথে সাথে website-এ **Upcoming / Pre-order** হিসেবে দেখায় (Draft purchase-এর সাথে linked থাকে):

- `status = coming_soon`
- `is_preorder = true`
- `preorder_advance_percent` = review panel-এর %
- `supplier_url` = source link
- `awaiting_purchase_id` = purchase
- images/videos/variants/cost/MOQ save
- `sale_price` review panel থেকে

### Purchase draft/চলমান থাকলে

- Storefront card-এ **Pre-order** badge
- Product page-এ advance % note
- Customer pre-order করতে পারে

### Purchase `received` হলে

- selected warehouse-এ stock book
- stock > 0 হলে auto:
  - `status = available`
  - `is_preorder = false`
  - `awaiting_purchase_id` clear
- নতুন customer আর pre-order নয়

### Purchase `cancelled` হলে

- Upcoming product website থেকে hide/inactive

> Stock 0 কিন্তু received (short/damaged) হলে product upcoming/pre-order-ই থাকবে।

---

## ৮. Field mapping

| Purchase / Product field | Source |
|---|---|
| `name` | page title |
| `description` | page description (HTML sanitize) |
| `image` / `gallery_images` | সব image download + optimize |
| `product_videos` | সব video download + compress |
| `cost_price` | MOQ/tier price, company currency-তে convert |
| `sale_price` | **manual** (review panel) |
| `moq`, `tier_prices` | Alibaba/1688 tier |
| `variants` | size/colour/SKU/price/image |
| `supplier_id` | review panel |
| `warehouse_id` | review panel |
| `preorder_advance_percent` | review panel |
| `category_id` | নাম মিলিয়ে map; না মিললে খালি |
| `stock` | 0 (source stock বিশ্বাসযোগ্য নয়) |
| `hs_code`, `weight_kg`, `pcs_per_carton` | থাকলে |
| `reseller_suggested_price` | ❌ auto নয় |
| `supplier_url` | source URL |
| `awaiting_purchase_id` | নতুন draft purchase |

---

## ৯. Price / currency

- Alibaba → USD; 1688 → CNY
- MOQ/tier price নেওয়া হবে `cost_price`-এ
- `ExchangeRate` দিয়ে company currency (BDT)-তে convert
- rate না থাকলে দাম খালি + warning
- `sale_price` কখনো অটো সেট হবে না
- source price/currency review panel-এ দেখানো হবে

---

## ১০. Media

### Images

- hotlink নয় — server download
- `ImageOptimizerService` দিয়ে WebP/resize
- প্রথম image featured, বাকি gallery
- variant image থাকলে variant-এ
- max 10 MB/image
- allowlisted host only

### Videos

- **সব video download** — শুধু প্রথমটা নয়
- `product_videos` table-এ সব; প্রথমটা `products.video_path`
- FFmpeg থাকলে compress: `scale='min(1280,iw)'`, H.264 CRF 28
- FFmpeg না থাকলে original রাখা হয়
- max 120 MB/video
- background job: `ImportSupplierMediaJob`
- product page-এ read-only **Videos** tab (`ProductVideosRelationManager`)

---

## ১১. Variants

Alibaba/1688 variant → ERP `variants`:

- `options`: `{"Size":"M","Color":"Red"}`
- `sku`
- `cost_price` (variant/MOQ price converted)
- `sale_price`: খালি (product-level selling price inherit)
- `stock`: 0
- `images`: variant images
- `has_variants = true`

Variants detection best-effort — site markup বদলায়, তাই import-এর পর review করতে হবে।

---

## ১২. Warehouse (আগের ধাপ, এই ফিচারের ভিত্তি)

### ১৩.১ Warehouse master

- প্রতি company-তে একাধিক warehouse
- একটি default; নতুন default দিলে আগেরটা off
- নতুন company-তে auto **Main Warehouse**
- পুরোনো company/purchase/order/stock movement → Main Warehouse backfill
- stock/purchase থাকলে delete নয়; Trash
- Permission: `warehouses.manage`

### ১৩.২ Per-warehouse stock

- `products.stock` = company-wide total
- per-warehouse stock = `stock_movements`-এর signed sum
- Purchase received → purchase warehouse-এ stock
- Sale/return/damage/adjustment → selected/default warehouse
- `WarehouseTransferService` — warehouse A → B (দুটি movement, total unchanged)

### ১৩.৩ Purchase / Order

- Purchase-এ **Destination Warehouse** (required, default preselected)
- Order-এ **Fulfillment Warehouse** (default preselected)
- অন্য company-র warehouse block
- selected warehouse-এ পর্যাপ্ত stock না থাকলে warning

---

## ১৩. Security / legal

- Pairing code one-time + hashed token; revocable
- API rate limit per token
- **SSRF guard**: শুধু allowlisted media host; private IP/localhost/metadata (`169.254.169.254`) block
- Redirect follow করলে আবার allowlist check
- Description HTML sanitize (XSS)
- Media content-type/size validate
- FFmpeg timeout/sandbox
- Permission: purchase view/create (`inventory.create`-এর সাথে সামঞ্জস্যপূর্ণ)
- Audit: কে, কখন, কোন URL import করেছে
- Alibaba/1688 ToS/robots মানা; captcha bypass নয়
- `/items` শুধু `alibaba.com` / `1688.com` page গ্রহণ করে

---

## ১৪. UI

| Screen | কী থাকে |
|---|---|
| **New purchase** | **Import from supplier link** বাটন |
| **Supplier imports** (hidden) | pending capture list, ১৫ সেকেন্ড poll, **Review & import** modal; **Pair browser extension** popup-এ **Download extension (.zip)** |
| Review modal | name, cost, selling price, quantity, advance %, supplier, warehouse |
| **Product page** | read-only **Videos** tab |
| **View purchase** | ৮-ধাপ timeline, Next/Cancel, warehouse |
| **Website** | Upcoming products, Pre-order badge, advance % note, pre-order checkout |

---

## ১৫. ফেজ প্ল্যান

### Phase 0 — Status label correction ✅

- `in_transit_to_warehouse` → **"On the way to warehouse"**
- বাংলা → **"ওয়ারহাউসে যাচ্ছে"**
- Narayanganj শব্দ বাদ
- Timeline-এ warehouse name

### Phase 1 — Warehouse master ✅

- `warehouses` table/model/resource/Trash
- default per company + Main Warehouse backfill
- delete guard, permission, bilingual labels
- tests: CRUD, isolation, one default, cross-company, delete guard

### Phase 2 — Stock ledger by warehouse ✅

- `stock_movements.warehouse_id` + backfill
- `product_variant_warehouse_stocks`
- per-warehouse totals
- `WarehouseTransferService`
- warehouse stock report
- tests: assignment, totals, transfer, isolation

### Phase 3 — Purchase & Order warehouse ✅

- `purchases.warehouse_id`, `orders.warehouse_id`
- form/wizard picker, default preselected
- list/filter/view/report
- sale from selected warehouse; return to same
- tests: default, cross-company, insufficient stock

### Phase 4 — Purchase status flow ✅

- ৮ + draft/cancelled
- `Purchase::FLOW` / `TRANSITIONS` / `nextStatus()`
- `PurchaseStatusService` / `PurchaseWorkflowService`
- `purchase_status_transitions`
- timeline UI + actions
- stock only on `received`; auto available; cancel
- tests: chain, stock, auto available, cancel, history

### Phase 5 — Alibaba/1688 import + upcoming/pre-order ✅

- `supplier_import_tokens`, `supplier_imports`
- `POST /api/v1/purchase-import/pair|items`
- extension (Chrome/Edge/Firefox)
- Supplier Imports page + pairing modal
- `SupplierImportService`
- `ImportSupplierMediaJob`
- product `supplier_url`, `awaiting_purchase_id`, `product_videos`
- upcoming/pre-order lifecycle
- one-click extension download (`.zip`)
- videos on product page
- browser-side media upload fallback when the CDN blocks the ERP
- tests: `SupplierImportTest`

### Phase 6 — Reports / dashboard ✅

- warehouse-wise stock report ✅ (`WarehouseStockReport`, **Low stock only** filter ✅)
- purchase pipeline by status ✅ (dashboard/report)
- supplier/purchase report warehouse column ✅
- low stock per warehouse ✅
- transfer history ✅ (`WarehouseTransferHistory`, `stock_movements.transfer_group`)
- dashboard cards/filters ✅ (**Purchases in progress** card + warehouse columns in purchase drilldowns)

### Phase 7 — Rollout ✅

- migrations + Main Warehouse backfill
- MySQL 8.4 migration check
- `php artisan test`
- `npm run build`
- CI green
- deploy/main merge
- APK rebuild লাগে না

---

## ১৬. Tests

- `SupplierImportTest` — pairing, capture, allowlist, review/import (including variation preview and simple-product option), media, extension zip, videos
- `WarehouseTest`, `WarehouseStockTest` — CRUD, default, isolation, ledger, transfer
- `PurchaseCreateWizardTest`, `PurchaseEditPageTest`, `PurchaseViewPageTest` — warehouse + status flow
- `MultiCompanyIsolationTest` — নতুন table/middleware company scope
- `AdminNavigationClustersTest` — Supplier Imports hidden page navigation
- `ResellerPortalProductsTest` — invoice-prefix collision fix (unrelated flake)
- Extension fixture tests (Alibaba/1688 HTML) — best-effort parser

---

## ১৭. Assumptions

1. একটি order-এর সব item একই warehouse থেকে যাবে (per-item warehouse নয়)।
2. Website order default warehouse থেকে যাবে; customer warehouse select করবে না।
3. Warehouse A → B stock transfer থাকবে।
4. StockPool-এর physical stock default/Main warehouse-এ ধরা হবে।
5. Existing stock/purchases/orders/stock movements → Main Warehouse backfill।
6. Warehouse permission `warehouses.manage`; manager + super admin default।
7. Product stock কখনো directly write হবে না — শুধু StockMovement/ledger দিয়ে।
8. Extension user-visible page পড়ে; কোনো captcha bypass নয়।

---

## ১৮. বাস্তবায়নের ফাইল ও কমিট

### মূল commit

- **`dcc0ca5`** — `feat(purchasing): import Alibaba and 1688 pages with a paired browser extension`
- একই ব্রাঞ্চে warehouse, per-warehouse stock, stock transfer ও ৮-ধাপ purchase flow-এর কমিটগুলো আছে
- ভিডিও-সংক্রান্ত ফলো-আপ: `feat(products): show every imported supplier video on the product page`

### Backend

- `app/Models/SupplierImport.php`, `SupplierImportToken.php`, `ProductVideo.php`, `SupplierImportMedia.php`
- `app/Services/SupplierImportService.php`
- `app/Jobs/ImportSupplierMediaJob.php`
- `app/Http/Controllers/Api/V1/SupplierImportController.php`, `SupplierImportPairController.php`, `SupplierImportMediaController.php`
- `app/Http/Middleware/AuthenticateSupplierImportToken.php`
- `app/Http/Controllers/Admin/SupplierImportExtensionDownloadController.php`
- `app/Filament/Resources/SupplierImports/SupplierImportResource.php`, `Pages/ListSupplierImports.php`
- `app/Filament/Resources/Products/RelationManagers/ProductVideosRelationManager.php`
- `app/Models/Warehouse.php`, `PurchaseStatusTransition.php`
- `app/Filament/Pages/WarehouseStockReport.php`, `WarehouseTransferHistory.php`
- `app/Services/WarehouseTransferService.php`, `PurchaseWorkflowService.php`
- `database/migrations/2026_11_14_100000…130000` (warehouse + status)
- `database/migrations/2026_11_14_140000_create_supplier_import_tables.php`
- `database/migrations/2026_11_14_150000_add_supplier_import_fields_to_products.php`
- `database/migrations/2026_11_16_110000_create_supplier_import_media_table.php`
- `database/migrations/2026_11_16_100000_add_transfer_group_to_stock_movements_table.php`

### Frontend / extension

- `browser-extension/manifest.json`, `manifest.firefox.json`
- `browser-extension/background.js`, `content.js`, `popup.html`, `popup.js`
- `browser-extension/README.md`
- `resources/views/filament/supplier-import/pairing.blade.php`

### Docs

- `docs/api/purchase-import-api.md`
- `docs/codebase-map/catalog-inventory.md`
- `docs/codebase-map/api-integrations.md`
- `PROJECT_GUIDE.md` § Alibaba / 1688 Supplier Import
- `CHANGELOG.md`, `UPDATE_NOTES.md`

---

## ১৯. Known limitations / পরবর্তী কাজ

- Live Alibaba/1688 পেজে extraction best-effort — owner-কে প্রতি সাইটে অন্তত একটি আসল পেজ capture করে যাচাই করতে হবে।
- FFmpeg production Docker ও Nixpacks image-এ ইনস্টল করা আছে; কোনো environment-এ FFmpeg না থাকলে video compress হবে না, original রাখা হয়।
- Variation detection markup-নির্ভর; site বদলালে parser update লাগবে। Parser এখন group-এর নাম (Color/Size/Material…), title/alt/data-value এবং junk filter বোঝে; Review popup-এ detected variations preview ও **Create the detected variations** toggle আছে, তাই ভুল হলে simple product হিসেবে import করা যায়।
- Amazon.com / .ae / .co.uk / .de / .in যোগ হয়েছে ✅; Daraz, AliExpress, Temu ইত্যাদি এখনো নেই — প্রতিটির আলাদা adapter লাগবে।
- Media download-এ marketplace CDN সার্ভার IP block করলে extension-upload fallback আছে ✅ — এক্সটেনশন ব্রাউজার থেকে ফাইল এনে `POST /api/v1/purchase-import/media`-তে পাঠায়; ERP প্রাইভেট `supplier_import_media`-তে রাখে এবং import-এ product media-তে কপি করে।
- Extension Chrome Web Store/Firefox Add-ons-এ publish করা হয়নি; load-unpacked/temporary install।
