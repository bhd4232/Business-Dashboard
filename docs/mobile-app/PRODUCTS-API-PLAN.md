# Products (যোগ ও Upload) — Mobile API ও Screen নকশা

> উৎস: `ERP-MODULES.md`, `Product.php`, `Media.php`, `ProductCsvService.php`, `ProductResource.php`, `StockMovementService.php`, `OfficeRecordsController.php`।
> কোনো কোড বদলানো হয়নি। সব নিয়ম ERP-র কোড থেকে নেওয়া।

---

## ১. ERP-তে এখন কী আছে

| অংশ | Filament Resource | মূল Service / Model | Permission (`User::ROLE_PERMISSIONS`) |
|---|---|---|---|
| **Products** | `app/Filament/Resources/Products/ProductResource.php` (`ListProducts`, `CreateProduct`, `EditProduct`, `ViewProduct`, `BulkUpdateStock`, `TrashedProducts`) | `Product`, `ProductVariant`, `ProductSpec`, `ProductDocument`, `ProductVideo`, `StockMovementService`, `ProductTrashService` | `inventory.view`, `inventory.create`, `inventory.update`, `inventory.delete` |
| **Categories** | `app/Filament/Resources/Categories/CategoryResource.php` | `Category` (`HasTranslations`, company-scoped slug) | `inventory.view`, `inventory.create`, `inventory.update`, `inventory.delete` |
| **Media Hub** | `app/Filament/Resources/Media/MediaResource.php` | `Media`, `CompanyStorageService`, `CompanyMedia`, `ImageOptimizerService` | `inventory.view`, `inventory.create`, `inventory.delete` |
| **CSV / Bulk Upload** | `app/Http/Controllers/Admin/ProductCsvController.php` | `ProductCsvService` (`HEADINGS`: `sku`, `name`, `category`, `barcode`, `brand`, `unit`, `cost_price`, `sale_price`, `stock`, `reorder_level`, `vat_rate`, `status`, `is_active`, `description`; আর `STOCK_HEADINGS`: `sku`, `stock`) | `inventory.create`, `inventory.update` |

---

## ২. পণ্যের দরকারি Field, ছবি ও CSV নিয়ম (কোড থেকে)

- **দরকারি Field (`Product`):**
  - বাধ্যতামূলক: `name`, `category_id` (বা ঐচ্ছিক), `sale_price` (বা `price`), `cost_price`, `unit`, `status` (`available` / `coming_soon`), `availability_mode` (`auto` / `in_stock` / `incoming` / `on_request`), `is_active`।
  - ঐচ্ছিক: `sku`, `barcode`, `brand`, `model_number`, `reorder_level`, `moq`, `description`, বাংলা অনুবাদ (`translations` JSON via `HasTranslations`), `reseller_wholesale_rate`, `reseller_suggested_price`।
  - **স্টক নিয়ম:** `Product.stock` সরাসরি ইচ্ছামতো বদলানো হয় না — শুরুর স্টক বা বদল `StockMovement` (`opening` / `adjustment`) দিয়ে লেজারে যায় এবং `StockMovementService` মোট স্টক ও `StockPool` সিঙ্ক করে।
- **ছবি কোথায় থাকে ও কোন ফাইল চলে (`Media.php` + `ImageOptimizerService`):**
  - কোম্পানির স্টোরেজে (`CompanyStorageService` / `CompanyMedia`) সংরক্ষিত হয় এবং `media` টেবিলে এক সারি তৈরি হয় (`path`, `original_filename`, `mime_type`, `size`, `uploaded_by`)।
  - `ImageOptimizerService` অধিকাংশ ছবি (JPG/PNG/WebP) রিসাইজ/WebP-তে অপ্টিমাইজ করে সংরক্ষণ করে।
  - ডাউনলোড ফাইল (`ProductDocument`) শুধু PDF / Office / ZIP / ছবি (সর্বোচ্চ ১০ MB)।
- **একসাথে অনেক পণ্য Upload (`ProductCsvService`):**
  - UTF-8 CSV টেমপ্লেট (`GET /admin/products/csv-sample`) পূরণ করে আপলোড করলে SKU ধরে নতুন পণ্য তৈরি বা পুরোনোটি আপডেট হয় (ভ্যারিয়েশন SKU-ও `STOCK_HEADINGS` দিয়ে আপডেট হয়)।

---

## ৩. প্রস্তাবিত Mobile API (`/api/v1/app/office/*`)

> ধাঁচ: `OfficeRecordsController` (`eachCompany` / `inCompany`), সব দাম **decimal string** (`"1450.00"`), ছবি আপলোড `multipart/form-data`, সব POST/PATCH রুটে `throttle:30,1`।

| Method & Path | কাজ | কোন Service ডাকবে | Permission |
|---|---|---|---|
| `GET /office/products?q=&category_id=&low_stock=1&status=` | পণ্যের তালিকা (ছবি URL, নাম, SKU, দাম, বর্তমান স্টক, রিঅর্ডার লেভেল, `is_active`) | `Product::query()` (`eachCompany`) | `inventory.view` |
| `GET /office/products/{company}/{id}` | পণ্য বিস্তারিত (দাম, খরচ, স্টক, ভ্যারিয়েশন তালিকা, গ্যালারি ছবি, ক্যাটাগরি) | `Product::with(['category', 'variants'])`, `ProductViewData` | `inventory.view` |
| `GET /office/categories` | নতুন পণ্যের ফর্মের জন্য ক্যাটাগরি তালিকা | `Category::query()` (`eachCompany`) | `inventory.view` |
| `POST /office/products/{company}` | ফোনের ক্যামেরা/গ্যালারি ছবি সহ নতুন সহজ পণ্য যোগ (`multipart`: `name`, `name_bn?`, `sku?`, `category_id?`, `cost_price`, `sale_price`, `opening_stock?`, `reorder_level?`, `status`, `image?`) | `Product::create()` + `CompanyStorageService` / `ImageOptimizerService` + `Media` + (`opening_stock > 0` হলে `StockMovementService`) | `inventory.create` |
| `PATCH /office/products/{company}/{id}` | দ্রুত দাম, নাম, `status`, `availability_mode` বা `is_active` বদলানো | `Product::save()` (ওয়েবসাইট webhook অটো চলে) | `inventory.update` |
| `POST /office/products/{company}/{id}/image` | ক্যামেরা/গ্যালারি থেকে প্রধান বা গ্যালারি ছবি আপলোড (`multipart`, সর্বোচ্চ ৫ MB, শুধু `jpg/jpeg/png/webp`) | `ImageOptimizerService` + `Media` + `Product` | `inventory.update` |
| `POST /office/products/{company}/{id}/stock` | দ্রুত স্টক সমন্বয় (`{ warehouse_id?, type: "adjustment"|"damage", quantity, reason, damage_source? }`) | `StockMovementService` | `inventory.update` |

---

## ৪. কোন কাজ ওয়েবসাইটেই থাকা ভালো (এবং কেন)

- **CSV / Excel দিয়ে বাল্ক প্রোডাক্ট বা স্টক আপলোড** (`ProductCsvService`): স্প্রেডশিট তৈরি, কলাম মেলানো ও লাইন-বাই-লাইন এরর দেখা বড় স্ক্রিনে নিরাপদ।
- **ভ্যারিয়েশন ম্যাট্রিক্স, টায়ার প্রাইস (MOQ) ও ওয়েবসাইট স্পেসিফিকেশন/PDF ডাউনলোড টেবিল** (`ProductWebsiteSections`): বহু-সারি রিপিটার ফর্ম ফোনে ধীর ও ভুলপ্রবণ।
- **Alibaba/1688/Amazon ব্রাউজার এক্সটেনশন ইম্পোর্ট** (`SupplierImportResource`): ডেস্কটপ ব্রাউজার এক্সটেনশন নির্ভর।
- **পণ্য Trash / Restore** (`ProductTrashService`): অর্ডার ও পারচেজ ক্যাসকেড চেক ওয়েবসাইটেই নিরাপদ।

---

## ৫. App-এ যে Screen-গুলো লাগবে

1. **Products তালিকা স্ক্রিন:** সার্চ (নাম/SKU/বারকোড), ফিল্টার চিপ (`All`, `Low Stock`, `Coming Soon`); প্রতি সারিতে ৪৪dp ছবি, নাম, SKU, বিক্রয়মূল্য ও স্টক ব্যাজ। নিচে **+ নতুন পণ্য** বোতাম।
2. **Product বিস্তারিত ও দ্রুত এডিট স্ক্রিন:** বড় ছবি (+ **ছবি বদলান** ক্যামেরা বোতাম), দাম/খরচ/স্টক কার্ড, ভ্যারিয়েশন তালিকা, এবং দুইটি দ্রুত বোতাম — **দাম/তথ্য বদলান** ও **স্টক সমন্বয়**।
3. **নতুন Product স্ক্রিন:** উপরে ক্যামেরা/গ্যালারি ছবি বাছাই, তারপর নাম (ইংরেজি + বাংলা), ক্যাটাগরি, ক্রয়মূল্য, বিক্রয়মূল্য, শুরুর স্টক ও সেভ।
