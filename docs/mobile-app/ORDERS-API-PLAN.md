# Orders / Sales Module — Mobile API ও Screen নকশা

> উৎস: `ERP-MODULES.md`, `Order.php`, `OrderStatusWorkflowService.php`, `OrderWorkflowService.php`, `OrderDeliveryService.php`, `CourierService.php`, `CustomerOrderSummaryService.php`, `OfficeRecordsController.php`।
> কোনো কোড বদলানো হয়নি। সব নিয়ম ERP-র এখনকার কোড থেকে নেওয়া — কোনো নতুন business rule নেই।

---

## ১. ERP-তে এখন কী আছে

| অংশ | Filament Resource | মূল Service / Model | Permission (`User::ROLE_PERMISSIONS`) |
|---|---|---|---|
| **Orders** | `app/Filament/Resources/Orders/OrderResource.php` (`ListOrders`, `CreateOrder`, `EditOrder`, `ViewOrder`) | `Order`, `OrderItem`, `OrderPayment`, `OrderWorkflowService`, `OrderStatusWorkflowService`, `OrderStockCheckService`, `OrderDeliveryService`, `OrderPaidAmountService`, `CourierService`, `OrderSummaryCardPdfService` | `sales.view`, `sales.create`, `sales.update`, `sales.delete` |
| **Customers** | `app/Filament/Resources/Customers/CustomerResource.php` | `Customer`, `CustomerOrderSummaryService`, `CustomerAccountService`, `CustomerRiskService`, `CustomerBlacklist` | `sales.view`, `sales.create`, `sales.update`, `sales.delete` |
| **Customer Payments** | `app/Filament/Resources/CustomerPayments/CustomerPaymentResource.php` | `CustomerPayment`, `CustomerAccountService` | `sales.view`, `sales.create`, `accounts.view` / `accounts.create` |
| **Quotations** | `app/Filament/Resources/Quotations/QuotationResource.php` | `Quotation`, `QuotationItem` | `crm.view`, `crm.manage`, `crm.delete` (অর্ডারে রূপান্তরে `sales.create`) |

---

## ২. Order-এর Status ও Transition নিয়ম (`Order.php` + `OrderStatusWorkflowService`)

- **মূল Status (`Order::STATUSES`):** `draft`, `confirmed`, `processing`, `completed`, `cancelled`, `returned`, `refunded`।
  - স্টক কাটে ও বিক্রিতে হিসাব হয় (`Order::ACCOUNTED_STATUSES`): `confirmed`, `processing`, `completed`।
- **Workflow Stage (`Order::WORKFLOW_STAGES`):** `confirmed`, `processing`, `shipping`, `delivered`, `completed`, `cancelled`, `returned`, `refunded`।
- **বৈধ পরিবর্তন (`Order::WORKFLOW_TRANSITIONS`):**
  - `draft` → `confirmed`, `cancelled` *(confirm-এ `OrderStockCheckService` স্টক যাচাই করে)*
  - `confirmed` → `processing`, `shipping`, `delivered`, `completed`, `cancelled`, `returned`
  - `processing` → `confirmed` *(পেছনে ফেরা)*, `shipping`, `delivered`, `completed`, `cancelled`, `returned`
  - `shipping` → `confirmed` / `processing` *(পেছনে ফেরা; কুরিয়ার বুকিং অক্ষুণ্ণ রেখে delivery state রিসেট হয়)*, `delivered`, `returned`, `cancelled`
  - `completed` → `returned`, `refunded`
  - `returned` → `refunded`
  - `cancelled` / `refunded` → আর বদলানো যায় না।
- **কারণ বাধ্যতামূলক (`Order::REASON_REQUIRED_STAGES`):** `cancelled`, `returned`, `refunded` — কারণ ছাড়া `OrderStatusWorkflowService::transition()` 422 দেয়।
- **কে পারে:** `sales.update` অনুমতি থাকা স্টাফ (Super Admin, Manager, Sales Staff)।

---

## ৩. প্রস্তাবিত Mobile API (`/api/v1/app/office/*`)

> ধাঁচ: `OfficeRecordsController`-এর মতো `eachCompany()` / `inCompany()` দিয়ে `CompanyContext::within()`, সব টাকার মান **decimal string** (`"12500.00"`), সব POST রুটে `throttle:30,1`।

| Method & Path | কাজ | কোন Service ডাকবে | Permission |
|---|---|---|---|
| `GET /office/orders?status=&q=&period=&company_id=` | অর্ডার তালিকা + ৪টি KPI সারাংশ (`all`, `confirmed`, `processing`, `waiting_courier`) | `Order::query()` (`eachCompany`), `OrderListData` | `sales.view` |
| `GET /office/orders/{company}/{id}` | অর্ডার বিস্তারিত: কাস্টমার, আইটেম (ছবি সহ), মোট/বকেয়া, `allowed_stages`, কুরিয়ার অবস্থা, পেমেন্ট তালিকা | `Order::with(...)`, `OrderActivityFeedService`, `CourierService::codMismatch()` | `sales.view` |
| `POST /office/orders/{company}` | দ্রুত নতুন অর্ডার (কাস্টমার + আইটেম + ডেলিভারি মাধ্যম + অগ্রিম) | `OrderWorkflowService`, `OrderStockCheckService`, `ShippingFeeService` | `sales.create` |
| `POST /office/orders/{company}/{id}/stage` | ধাপ বদল (`{ stage, reason? }`) | `OrderStatusWorkflowService::transition()` | `sales.update` |
| `POST /office/orders/{company}/{id}/book-courier` | কুরিয়ার বুকিং (`{ provider_id, note? }`) | `CourierService::confirmDraftOrder()` + `CourierManager` | `sales.update` |
| `POST /office/orders/{company}/{id}/handover` | ইনস্ট্যান্ট রাইডার / পিকআপ হাতে বুঝিয়ে দেওয়া | `OrderDeliveryService::markHandedOver()` | `sales.update` |
| `POST /office/orders/{company}/{id}/payment` | অর্ডারে পেমেন্ট যোগ (`{ amount, method, reference? }`) | `OrderDeliveryService::recordPayment()` বা `OrderPaidAmountService` | `sales.update` |
| `GET /office/orders/{company}/{id}/summary-pdf` | শেয়ার করার ১-পৃষ্ঠার অর্ডার সারাংশ PDF | `OrderSummaryCardPdfService` | `sales.view` |
| `GET /office/customers?q=` | কাস্টমার তালিকা (নাম, ফোন, বকেয়া, রিস্ক স্কোর) | `Customer::query()` (`eachCompany`) | `sales.view` |
| `GET /office/customers/{company}/{id}` | কাস্টমার বিস্তারিত + বকেয়া সারাংশ + সাম্প্রতিক অর্ডার | `CustomerOrderSummaryService`, `CustomerRiskService` | `sales.view` |
| `POST /office/customers/{company}/{id}/payments` | সাধারণ কাস্টমার বকেয়া পেমেন্ট রেকর্ড | `CustomerPayment` + `CustomerAccountService` | `sales.create` |
| `GET /office/quotations?status=&q=` | কোটেশন তালিকা (শুধু দেখা ও অবস্থা যাচাই) | `Quotation::query()` (`eachCompany`) | `crm.view` |

---

## ৪. কোন কাজ ওয়েবসাইটেই থাকা ভালো (এবং কেন)

- **Nuport CSV ইম্পোর্ট ও পুরোনো অর্ডার স্টক সমন্বয়** (`NuportOrderImportService`, `NuportHistoryStockService`): বড় CSV ফাইল, SKU skip তালিকা ও প্রিভিউ টেবিল ফোনে ঝুঁকিপূর্ণ।
- **বড় হোলসেল অর্ডার / কোটেশন সম্পাদনা, শর্ট-শিপমেন্ট ও Order Samples**: বহু আইটেম, ডিসকাউন্ট, কস্ট হেড ও ভ্যারিয়েশন একসাথে ফোনে এডিট করা কঠিন।
- **বাল্ক ইনভয়েস প্রিন্ট ও কুরিয়ার হ্যান্ডওভার শিট প্রিন্ট** (`CourierHandoverSheet`): প্রিন্টার ও A4/থার্মাল লেআউট দরকার।
- **অর্ডার ডিলিট / Trash / Restore** (`TypeToConfirmDelete`): ভুল ক্লিক এড়াতে ওয়েবসাইটেই নিরাপদ।

---

## ৫. App-এ যে Screen-গুলো লাগবে

1. **Orders তালিকা স্ক্রিন:** উপরে status চিপ (`All`, `Confirmed`, `Processing`, `Shipping`, `Completed`), সার্চ বক্স (ইনভয়েস/নাম/ফোন); প্রতি কার্ডে ইনভয়েস নম্বর, কাস্টমার, আইটেম সংখ্যা, মোট/বকেয়া, কুরিয়ার ব্যাজ ও এক-ট্যাপ কল/হোয়াটসঅ্যাপ।
2. **Order বিস্তারিত স্ক্রিন:** কাস্টমার কার্ড (কল/ঠিকানা কপি), আইটেম তালিকা, টাকার হিসাব (মোট, জমা, বাকি), কুরিয়ার ট্র্যাকিং, এবং নিচে প্রধান অ্যাকশন বোতাম — **ধাপ বদলান** (`allowed_stages` থেকে), **কুরিয়ার বুক করুন**, **পেমেন্ট নিন**, **PDF শেয়ার করুন**।
3. **নতুন Order স্ক্রিন (সহজ ৩ ধাপ):** (১) কাস্টমার বাছাই বা নতুন ফোন/নাম, (২) পণ্য ও পরিমাণ যোগ (লাইভ স্টক ও মোট টাকা দেখায়), (৩) ডেলিভারি মাধ্যম (`courier` / `instant` / `pickup`), অগ্রিম ও সেভ।
4. **Customers তালিকা ও বিস্তারিত স্ক্রিন:** সার্চ, রিস্ক ব্যাজ, মোট ক্রয়/জমা/বকেয়া কার্ড, **পেমেন্ট নিন** বোতাম ও অর্ডার ইতিহাস।
