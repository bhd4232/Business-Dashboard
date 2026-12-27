# IMS Android App — TRD (কোডে কীভাবে)

> Status: খসড়া (2026-12-06)। গঠন: `ARCHITECTURE.md`। লুক: `DESIGN.md`।

## ১. Technology

| অংশ | যা | কেন |
|---|---|---|
| ভাষা ও UI | Kotlin 2.3 + Jetpack Compose (Material 3, BOM 2026.01) | Android-এর আধুনিক native পদ্ধতি, হালকা, মসৃণ animation |
| Build | Gradle 9.3, AGP 9.0.1, compileSdk 36, targetSdk 35, minSdk 26 | এই কম্পিউটারে আগে থেকে পরীক্ষিত |
| Network | Retrofit 3 + OkHttp 5 + kotlinx.serialization | ছোট, দ্রুত |
| সেভ | DataStore (token: Android Keystore দিয়ে encrypted, Play Store-এর আগে) | |
| ছবি | WebP (`drawable-nodpi`) | PNG-এর চেয়ে ৭০–৮০% ছোট |
| Push | Firebase Cloud Messaging (ফেজ ২) | পুরনো `android/` app-এ আগে থেকেই ব্যবহার হয় |

## ২. API (ERP দিকে, `routes/api.php`)

- Prefix: `/api/v1/app`। সব উত্তর JSON-এ, আর টাকা decimal string হিসেবে (যেমন `"2500000.00"`)।
- **Token:** Laravel Sanctum দিয়ে personal access token (নতুন package `laravel/sanctum`, Laravel-এর অফিসিয়াল)। দুই ধরনের মালিক: `User` (office) আর `InvestorPortalAccount` (investor)।
  - বিকল্প হলো নতুন package ছাড়া নিজের token table। প্রস্তাব: Sanctum।
- **অনুমতি:** office endpoint-এ `ims.office.access` আর প্রতিটা কাজের নিজস্ব permission (web-এর মতোই)। Investor endpoint শুধু নিজের তথ্য দেয়।
- **Company:** office-এ `ImsOfficeCompanies::choose()`, investor-এ `InvestorPortfolio` (প্রতিটা company নিজের context-এ)। প্রতিটা request-এ `CompanyContext` বসানো আর শেষে মুছে ফেলা হবে।
- **Rate limit:** login, register আর OTP-তে throttle।

| Method | Path | কাজ | ফেজ |
|---|---|---|---|
| POST | `auth/login` | {login, password, device_name} → {token, device_token, user{id,name,role,portal,…}} (headers: `X-App-Install` per install, `X-Device-Token` = the last `device_token`; limiter `app-sign-in`, 429 `too_many_attempts` + `retry_after`, 2026-12-14); `portal` = `manager` (শুধু `trade.*` রোল, Trade Portal company আছে — Manager portal), `owner` (Super Admin) বা `staff` (2026-12-11; `is_owner` আগের মতোই থাকে)। Manager শুধু `office/trade/*` খুলতে পারেন, অন্য সব office route-এ 403 `manager_portal_only` | ১ |
| GET | `auth/code-options` | {sms, email}: ERP এখন কোন পথে কোড পাঠাতে পারে ✅ | ১ |
| POST | `auth/code/send` | {phone} → SMS-এ sign-in কোড (ফোন মিলুক বা না মিলুক, উত্তর একই) ✅ | ১ |
| POST | `auth/code/verify` | {phone, code, device_name} → token ✅ | ১ |
| POST | `auth/password/send` | {by: sms\|email, contact} → reset কোড ✅ | ১ |
| POST | `auth/password/reset` | {by, contact, code, password, password_confirmation, device_name} → নতুন পাসওয়ার্ড + token ✅ | ১ |
| POST | `auth/logout` | token মুছে ফেলা | ১ |
| GET | `me` | কে, কোন role, কোন company, অনুমতির তালিকা | ১ |
| GET | `profile` | নাম, role, ফোন, ই-মেইল (শুধু দেখা; বদল অফিসের মাধ্যমে) ✅ | ১ |
| POST | `profile/password` | {current_password, password, password_confirmation} → {token}: ইনভেস্টর portal-এর Profile-এর নিয়মে (`ImsPassword`, ৫ বার ভুলে ১৫ মিনিট বন্ধ), স্টাফ ওয়েবসাইটের Edit profile-এর নিয়মে (`Password::default()`, মিনিটে ৫ বার); অন্য সব ফোন sign out, এই ফোনে নতুন token ✅ | ১ |
| GET | `office/home` | CEO Home-এর সংখ্যা; `todo` (যোগফল) আর `todo_by_company` (company ধরে, `office/todo`-র `by_company`-র মতো, 2026-12-10) | ১ |
| GET | `office/quotations?company=&status=&price_type=&q=` | Noor Solar quotations (2026-12-26, `NOOR-SOLAR-PORTAL-PLAN.md` §4): `company`, `companies`, `can_manage`, `counts` (all + each status), `items` (number, status, price type, customer name / phone, reference, total, valid until, lines). `quotations.access`; company outside `QuotationPortalCompanies::for()` → 404 | ✅ server |
| GET | `office/quotations/options?company=&q=` | Statuses, form statuses, price types, customer sources, units, payment / delivery / needed-by phrases (stored in English), `valid_days` (15), products (retail price, wholesale tiers, variants) | ✅ server |
| GET | `office/quotations/customers?company=&q=` | Existing customers by name or phone | ✅ server |
| GET | `office/quotations/price?company=&product=&variant=&quantity=&price_type=` | Suggested unit price (`QuotationService::suggestedUnitPrice`) | ✅ server |
| POST / PUT | `office/quotations/{company}` / `office/quotations/{company}/{id}` | Create / edit (`quotations.manage`): `customer_id` or `customer {name, phone, email, company, address}`, `customer_source`, `price_type`, `referred_by`, `valid_until`, `required_by`, `payment_terms`, `delivery_terms`, `notes`, `discount_amount`, `status` (draft / sent), `items[] {product_id?, product_variant_id?, name?, model?, unit?, quantity, unit_price?}`; edit only while draft / sent | ✅ server |
| GET | `office/quotations/{company}/{id}` | Whole quotation: lines with amounts, subtotal, discount, total, `total_in_words`, `letterhead`, `pdf_path`, `is_editable` | ✅ server |
| POST | `office/quotations/{company}/{id}/status` | `{status}` draft / sent / accepted / rejected | ✅ server |
| GET | `office/quotations/{company}/{id}/pdf` | The PDF (Noor Solar layout) | ✅ server |
| GET | `office/trade/home?company=` | Manager portal Home (M1, 2026-12-11): the web Trade Home (`TradePortalHome`) for one Trade Portal company — `greeting`, `quick`, `can`, `sales`, `dues`, `low_stock`, `open_lcs`, `money` (only with `trade.cashbook`), `companies` for the tabs. `trade.access`; company outside `TradePortalCompanies::for()` → 404. Every `office/trade/*` endpoint uses the guard `Concerns\OpensTradeCompany` | ✅ M1 |
| GET | `office/trade/challans?company=&q=&status=&with_due=&page=` | Manager M2: the web Delivery Challan list (`trade.challans`) — search, `all` / `given` / `cancelled`, only with due; rows with total, due, status | ✅ M2 |
| GET / POST | `office/trade/challans/new`, `challans/preview`, `challans/{company}` | Manager M2: new challan — form defaults (next number, today, signer from the company, buyers, stock items, accounts); preview = total + due worked out by `DeliveryChallanService::totalOf()/dueOf()`; store = `DeliveryChallanService::create()` with the web form's rules (`formRules()`), 201 | ✅ M2 |
| GET | `office/trade/challans/{company}/{challan}` | Manager M2: the challan page — buyer, goods with serials, payments, paid so far, due now, `can` (receive / serials / cancel), serial options, accounts | ✅ M2 |
| POST | `office/trade/challans/{company}/{challan}/receive`, `/serials`, `/cancel` | Manager M2: receive money (account required), choose machine serials, cancel with a reason (min 5); refusals 422 `refused` with the web's message | ✅ M2 |
| GET | `office/trade/challans/{company}/{challan}/pdf` | Manager M2: the printed challan as a PDF — the same `trade/challan-print` view in PDF mode (`DeliveryChallanService::pdf()`) | ✅ M2 |
| GET / POST | `office/trade/dues`, `dues/{company}/{customer}`, `dues/{company}/{customer}/receive` | Manager M2: the web Dues list (`trade.dues`) with total to collect; what the money can be for (`againstOptions()`); receive = `receiveFromBuyer()` (challan or old due, account required) | ✅ M2 |
| GET / POST | `office/trade/stock?low=`, `stock/{company}`, `stock/{company}/{product}/update`, `/correct` | Manager M2: the web Stock list (`trade.stock`) with the low-stock filter and `low_count`; new item with opening stock, edit, correct count with a reason (`TradeStockService`) | ✅ M2 |
| GET / POST | `office/trade/imports?filter=all\|waiting\|on_the_way\|at_port\|arrived&q=&page=`, `imports/new`, `imports/{company}`, `imports/{company}/suppliers` | Manager M3: the web Goods in list (`trade.purchases`, not cancelled) with `counts` and each purchase's journey place; the form's suppliers and stock items; new purchase = `TradeGoodsInService::createThroughJourney()` ("already in the shop" walks it to Received); "+ supplier" (name only) | ✅ M3 |
| GET / POST | `office/trade/accounts`, `accounts/{company}`, `accounts/{company}/{account}/update` | Manager M4: Cash and bank accounts (`trade.money_accounts`): list with money now, new, edit | ✅ M4 |
| GET / POST | `office/trade/cash-book?mode=day\|month&date=`, `cash-book/{company}/move-money\|pay-supplier\|cost` | Manager M4: the cash book and its three windows (`trade.cashbook`) | ✅ M4 |
| GET | `office/trade/balance-sheet` | Manager M4: balance sheet (`trade.cashbook`) | ✅ M4 |
| GET | `office/trade/reports`, `reports/{report}?from=&to=`, `reports/{company}/{report}/pdf\|xlsx` | Manager M4: the 9 reports on screen, PDF and Excel (`trade.reports`) | ✅ M4 |
| GET | `office/trade/import`, `import/{company}/sample/buyers\|items` | Manager M5: Bring in old data — the two cards, the file rules, the web's sample CSVs (`trade.import`) | ✅ M5 |
| POST | `office/trade/import/{company}/buyers\|items` (multipart `file`, CSV / Excel, max 12 MB) | Manager M5: bring a file in through `TradeImportService::bringIn()`; 200 with the counts, or 422 `refused` with the web's title and the rows to fix (`trade.import`) | ✅ M5 |
| GET / POST | `office/trade/profile`, `profile/{company}` | Manager M5: Business profile — read, save every web field with the web form's rules (`trade.profile.manage`) | ✅ M5 |
| GET / POST / DELETE | `office/trade/profile/{company}/letterhead` (POST multipart `letterhead`, image, max 12 MB) | Manager M5: the letterhead picture — show, upload (stored as the web stores it), remove (`trade.profile.manage`) | ✅ M5 |
| GET / POST | `office/trade/imports/{company}/{purchase}`, `/advance`, `/arrived`, `/logistics`, `/transport-mode`, `/payment-terms`, `/attachments`, `/attachments/{a}`, `/documents/{pi\|ci\|pl}` | Manager M3: the CEO Warehouse journey (`ImportJourneyActions` with `trade.purchases`) plus `goods`, `can_arrive`, `arrive_text`, `paper_kinds`; `arrived` = `PurchaseWorkflowService::receiveNow()` (trackers move on every step) | ✅ M3 |
| GET / POST | `office/trade/lc-files?stage=&q=&page=`, `lc-files/new`, `lc-files/{company}`, `lc-files/{company}/{lc}`, `/update`, `/next-stage`, `/serials`, `/scans`, `/scans/{a}`, `/purchase-papers/{a}`, `/papers/{document}` | Manager M3: the web LC files (`trade.lc`): list with counts; the full web form (`LcFileService::formRules()`, `save()`), bank accounts for "Fill the account"; the file with `facts`, `serials`, `serial_items`, `purchase_papers`, `form`; five papers as PDF (422 `refused` + `missing`), scans (PDF/JPG/PNG ≤ 10 MB), serials (`MachineSerialService::addToPurchase`) | ✅ M3 |
| GET / POST / DELETE | `office/trade/lc-files/{company}/{lc}/landed-cost`, `/lines`, `/lines/{line}`, `/rate`, `/apply` | Manager M3: the web Landed cost (`trade.landed_cost`): worksheet, add (amount ≥ 1, name for "other", paid on ≤ today) / remove a line, bank rate (Taka per USD; empty clears), apply to the stock buying price; `apply_text` = the web's confirm text | ✅ M3 |
| GET | `office/trade/serials?sold=all\|yes\|no&q=&page=` | Manager M3: the web Serial numbers (`trade.lc` or `trade.sales`): serial, item, LC no., in the shop or which challan and buyer | ✅ M3 |
| GET / POST | `office/websites/leads`, `leads/{company}/{lead}` (+ `/contact`, `/follow-up`, `/status`), `forms` (+ `forms/{company}/{form}/status`, `/convert`), `stock` (+ `stock/{company}`), `comments` (+ `comments/{company}/{comment}/status`) | Website-admin move step 3 part 1 (2026-12-12): the website staff's leads (filters `not_contacted`, `follow_up_due`), log contact and follow-up, unfinished forms, Stock desk summary / ledger / record, blog comment moderation. Same permissions and services as the web (`crm.view` / `crm.manage`, `inventory.view` + the desk's record rules, settings manager for comments). `OfficeWebsiteStaffController` | — |
| GET / POST / PATCH / DELETE | `office/websites/content` (the kinds with their fields), `content/{type}`, `content/{type}/{company}[/{id}]` (+ `/picture`), `settings/{company}`, `sheets`, `sheets/{company}[/{sheet}]` | Website-admin move step 3 part 2 (2026-12-12): website content (types in `App\Support\WebsiteContent\WebsiteContentTypes`: projects, blog_posts, testimonials, faqs, stats, certifications, partners, case_studies, team, redirects, portal_requests, subscribers), Bangla as `<field>_bn`, picture upload (multipart `field` + `picture`, or `remove`), delete with `confirm` = the item's name (to Trash); the Next.js site's plain text settings; staff sheets (send back `updated_at` as `base_updated_at`; 409 `sheet_conflict` on a stale save). Permissions are the web resources' own (`canViewAny` / `canCreate` / `canEdit` / `canDelete`; `sheets.use` + Gate). `OfficeWebsiteContentController`, `OfficeStaffSheetController` | — |
| GET / PATCH / POST | `office/websites/products/{company}/{product}` (+ `/gallery`), `office/websites/content/blog_posts/{company}/{id}/inline-picture` | Owner request 2026-12-12 (products, blog posts and leads are the app's three website controls): a product's website part (availability, show price, pre-order, brand, model, texts with `<field>_bn`, `specs` list replaced as a whole, gallery picture add / `remove` = path, at most 10); a picture inside a blog article (answers its `url`). `inventory.view` / `inventory.update`; the blog's own content rights. `OfficeWebsiteProductController`, `OfficeWebsiteContentController@inlinePicture` | — |
| GET | `office/website` | O21: প্রতিটা company-র সাইট খোলা কিনা, আজকের/বাকি ওয়েবসাইট অর্ডার (`settings.manage`) | ✅ ৩ |
| POST | `join/info`, `join/code/send`, `join/code/verify`, `join/complete` | C6 invite-link join (no sign-in; token in the body) | — |
| GET / POST / DELETE | `profile/photo` | the person's own picture (C10); POST is multipart `photo` | ১ |
| POST / DELETE | `push/token` | the phone's Firebase token `{token}` (C8); stored on the sign-in, ends with it | ১ |
| POST | `profile/username` | set or clear the sign-in username (current password needed); `auth/login` also takes a username | ১ |
| GET | `office/investment` | Investment Center (`OfficeFigures`); `?company=<id>` narrows to one company (C11, also on `office/home`); `running_groups` / `running_projects` (2026-12-10) | ১ |
| GET | `office/investors?q=`, `office/investors/{company}/{id}` | তালিকা (নাম/ফোনে খোঁজা) ও বিস্তারিত (তথ্য, ID শেষ ৪, KYC, নমিনি, অ্যাকাউন্ট সংখ্যা, কাগজ শুধু `investments.manage`); অনুমতি `investments.view` | ✅ ১ |
| GET | `office/projects`, `office/projects/{company}/{id}` | প্রজেক্ট ও তার ইনভেস্টর (+ কাগজ, `investments.manage` হলে); অনুমতি `investments.view` | ✅ ১ |
| GET | `office/groups`, `office/groups/{company}/{id}` | O22 গ্রুপ: তালিকা (এখনকার project, টাইমলাইনের জন্য ২৪টা project) আর একটা গ্রুপ (project, সদস্য, নোট, cycle-এর সতর্কতা); অনুমতি `investments.view`; শুধু দেখা | ✅ ৩ |
| GET/POST | `office/email/threads` (folder, q), `office/email/threads/{company}/{id}`, `.../reply`, `office/email/{company}/compose` | O23 CEO-র Email inbox (আগে থেকে থাকা staff Email & SMS-এর route); thread row-এ এখন `mailbox_id`; পড়া `crm.view`, পাঠানো `crm.manage`; 2026-12-10: folder inbox/sent/archived/spam/trash, mailbox-এ `notify` + `can_change_notify`, message-এ `body_html` + `attachments`, reply/compose-এ `body_html` + multipart `attachments[]` | ✅ ৩ |
| GET/POST | `office/email/attachments/{company}/{attachment}`, `office/email/mailboxes/{company}/{mailbox}/notify` | ইমেইলের ফাইল ডাউনলোড (web-এর মতো যাচাই); mailbox-এর "নতুন মেইলে নোটিফিকেশন" (`canManageSettings`) | ✅ ৩ |
| GET/POST | `office/accounts?company_id=&period=today\|week\|month\|range&from=&to=`, `accounts/{company}/accounts/{account}`, `accounts/{company}/options`, `POST accounts/{company}/move\|pay-supplier\|cost`, `accounts/{company}/report/{expenses\|ledger\|customer-dues\|supplier-dues\|profit}?format=pdf\|xlsx` | CEO Accounts Center (2026-12-26): one company's money, Needs a look, accounts and lines, has and owes, profit, kinds, costs, `companies`, `can`; no company_id → the default company. Needs `accounts.view` or `finance.dashboard`; another company → 404. Actions through `TradeCashBookService` (move: `fund_transfer.create` + `.approve`; supplier: SupplierPayment create; cost: Expense create; 422 `refused` with `errors`); files need `reports.export`. `office/home` sends `accounts` (null without the permission). | ✅ |
| GET | `office/accounts/imports?company_id=&filter=open\|due\|all`, `office/accounts/imports/{company}/{purchase}` | Accounts phase 2, import money (2026-12-27): per import invoice, paid, due, China-to-BD costs, the LC landed-cost sheet, per piece buying price / cost / LC cost / selling price. Read only. `accounts.view` or `finance.dashboard` **and** `purchasing.view`; cost figures null without `inventory.view_cost_price`; another company → 404 (`OfficeAccountsImportsController`). | ✅ |

| GET | `office/ceo-quotations` (`?company_id=`, `period=today\|week\|month\|range` + `from`/`to`, `status=all\|waiting\|accepted\|won\|lost`, `q`), `office/ceo-quotations/{company}/{quotation}` | CEO কোটেশন (২০২৬-১২-২৬): এক কোম্পানি করে, মোট কোটেশন, বিক্রি হয়েছে, অপেক্ষায়, কোটেশন থেকে বিক্রি, সফলতার হার, কে বানাচ্ছেন, তালিকা (নাম, ফোন, নম্বর, টাকা, অবস্থা) ও একটার বিস্তারিত; খুচরা/পাইকারি ভাগ, রেফারেন্স; `crm.view` (সব কোম্পানি) বা `quotations.access` (শুধু Quotation portal কোম্পানি), `can.create` = `quotations.manage` + Quotation portal চালু (staff ফর্ম খোলে); অন্য কোম্পানি 404; হোমে `quotations` ব্লক (`OfficeCeoQuotationsController`, `CeoQuotationFigures`) | ✅ |
| GET/POST/DELETE | `office/warehouse/home`, `imports` (+ `create-options`, `POST {company}`, `advance`, `logistics`, `documents/{type}`, `transport-mode`, `payment-terms`, `attachments` (+ `from-email`, `{attachment}`)), `suppliers/{company}`, `products/{company}`, `lc-files` (+ `create-options`, `POST {company}`, `update`, `next-stage`, `attachments`, `papers/{document}`, `landed-cost/*`), `shipments`, `containers`, `suppliers` | Warehouse Command Center: company সারি (`?company_id=`), নতুন পারচেজ (`purchasing.create`, `PurchaseWorkflowService`), ধাপে কে/কখন/নোট + B/L·জাহাজ·ETA আপডেট (`purchasing.update`), LC তৈরি/আপডেট (`trade.lc`, `LcFileService::save()`), LC কাগজ আপলোড (`lc_file_attachments`, PDF/JPG/PNG private storage), সমুদ্র/আকাশপথ (আকাশপথের আলাদা ধাপ), এলসি/টিটি, যাত্রার কাগজ (`purchase_attachments`, ইমেইল থেকেও), নতুন সাপ্লায়ার/পণ্য (`PurchaseQuickCreate`), এক চাপে LC/শিপমেন্ট/কন্টেইনার আগায় (`ImportTrackerSync`), ৫টা LC কাগজ ও ল্যান্ডেড কস্ট (`trade.landed_cost`) | ✅ ৩ |
| GET | `office/warehouse/selling?company_id=&period=today\|week\|month\|range&from=&to=` | Warehouse → Selling (W7, 2026-12-24): one company's totals, sales by source/site, trend, products, stages (with `sales.view`) and `can`. Needs `sales.view`, `reports.view` or `finance.dashboard`; another company → 404. `office/orders` also takes `source`, `site`, `counted`, `period` and returns `narrowed`; `office/customers` takes `company_id`. Second part (2026-12-24) adds `totals.profit` / `margin_percent` / `collected`, `previous`, `cancelled`, `returned`, `customer_due`, `customers`, `resellers`, `can.export` / `can.resellers`. |
| GET | `office/warehouse/selling/products?company_id=&period=&q=` | Products sold in the days (most pieces first, with revenue and profit); `q` also finds products that did not sell (`sold: false`). |
| GET | `office/warehouse/selling/products/{product}?company_id=&period=` | One product: totals with average / lowest / highest price, last sold, stock, sources, trend with pieces, latest 20 orders. Another company's product → 404. |
| GET | `office/warehouse/selling` (plan §8) | Also `attention` {`loss`, `low_stock`}: products sold at a loss / selling while at or below `reorder_level`. `selling/products` takes `sort=quantity\|revenue\|profit`; one product adds `product.reorder_level`, `product.low_stock`, `previous` {quantity, revenue, change_percent}. |
| GET | `office/warehouse/selling/dues?company_id=` | Customers who owe now, biggest first (`CustomerDueAlertService`). |
| GET | `office/warehouse/selling/report/{sales\|profit\|customer-dues}?company_id=&period=&format=pdf\|xlsx` | The ERP's own report file. Needs `reports.export`; audited like the web Reports page. `office/orders` counts `cancelled` / `returned` and filters `status=returned`. |
| GET | `office/investors/new-options` | যে company-তে যোগ করা যায় (`investments.manage`), নমিনির সর্বোচ্চ সংখ্যা, প্রজেক্টের মেয়াদ আর অবস্থার তালিকা, লাভের ভাগের default (৪০/১০/৫০) | ✅ ৩ |
| POST | `office/investors/{company}` multipart: `investor_type` (individual/company), name, phone, email, address; ব্যক্তি: nid_number (দরকারি), guardian_name, date_of_birth, `nominees` (JSON), `nid_files[]`; কোম্পানি: trade_licence_number, tin_number, representative_name/designation/nid/phone (সব দরকারি), `trade_licence_files[]`, `tin_files[]`, `representative_nid_files[]` | ওয়েবের New investor ফর্ম; ফোন, NID, লাইসেন্স আর TIN company-তে একবারই; কোম্পানির নমিনি নেই; কাগজ নিজের category-তে private storage-এ | ✅ ৩ |
| POST | `office/investors/{company}/{id}/nominees` JSON `nominees[]` (name, relation, phone, nid, address, share_percent) | ওয়েবের "Edit nominees": পুরো তালিকা একসাথে বদলায়, সর্বোচ্চ ৫, একাধিক হলে ভাগ = ১০০ (`NomineeService`); কোম্পানি ইনভেস্টর হলে 422 | ✅ ৩ |
| POST | `office/projects/{company}` JSON: name, deal_reference, duration_type, trade_cycle_days, start_date, end_date, target_amount, investor/channel_partner/company_share_percent, status, description | ওয়েবের New project; কোড সেভে তৈরি; ভাগ = ১০০; "settled" দেওয়া যায় না; ফান্ড সোর্স ইত্যাদি ওয়েবে | ✅ ৩ |
| GET | `office/documents`, `office/documents/{company}/{id}/download` | সব ইনভেস্টমেন্ট কাগজ (ইনভেস্টর ও প্রজেক্টের), ডাউনলোড audit log-এ লেখা হয়; অনুমতি `investments.manage` | ✅ ৩ |
| GET | `office/todo` | অপেক্ষার কাজ ও সংখ্যা (`items`, সব company যোগ করে); 2026-12-10 থেকে `by_company` — একই লাইন company ধরে ধরে (`company_id`, `company_name`, `items[]`; শুধু যে company-তে কিছু অপেক্ষায়), Approvals-এর company ট্যাবের জন্য | ✅ ১ |
| GET | `office/money` | যে টাকা নিশ্চিত হওয়ার অপেক্ষায় (web-এর `PendingMoney`-এর একই নিয়মে দেখা) | ✅ ১ |
| POST | `office/money/{company}/{deposit\|investment}/{id}/confirm`, `…/remove` {reason} | টাকা এসেছে / বাদ (`MoneyConfirmationService`, অনুমতি `ims.investments.confirm`) | ✅ ১ |
| GET | `office/notifications` | স্টাফের নিজের notification | ✅ ১ |
| GET | `office/kyc`, `office/kyc/{company}/{investor}` | O9 KYC যাচাইয়ের অপেক্ষায় থাকা তালিকা; একজনের ছবি (id), checklist, `can_review` (অনুমতি `ims.kyc.review` বা `investments.manage`, web-এর `KycReviewResource`) | ✅ ২ |
| GET | `office/kyc/{company}/pictures/{document}` | একটা KYC ছবি (log `ims.kyc_picture_viewed`, `no-store`; app শুধু memory-তে রাখে) | ✅ ২ |
| POST | `office/kyc/{company}/{investor}/approve`, `…/reject` {reason ≥ ৫ অক্ষর} | `KycService::approve()` / `reject()`, অনুমতি `ims.kyc.review` | ✅ ২ |
| GET | `office/requests` | O14 অপেক্ষায় থাকা অনুরোধ; প্রতিটায় `can_decide`, `app_can_approve`, `note_required` (`investments.view`) | ✅ ২ |
| POST | `office/requests/{company}/{id}/approve` {note}, `…/reject` {note} | `InvestorRequestService`; অনুমতি `permissionFor(type)`; top-up / emergency → 422 `website_only` (টাকার form web-এ) | ✅ ২ |
| GET | `office/drafts` | O15 নতুন আবেদন / import করা draft: `ready`, `issues` (`blockingIssues()`), `is_application` (`investments.manage`) | ✅ ২ |
| POST | `office/drafts/{company}/{id}/confirm`, `…/reject` {reason} | `InvestorImportService::confirm()`; বাতিল শুধু portal আবেদন (`InvestorOnboardingService::reject()`), অন্যটা 422 `website_only` | ✅ ২ |
| GET | `office/proposals` | O10 অপেক্ষায় থাকা লাভ প্রস্তাব (বিক্রি, মোট খরচ, নিট লাভ, `is_loss`, `shared_products`, `can_decide`) + `outcomes` (ক্ষতি কে বহন করবে); খোলে `ims.proposals.approve` বা `investments.view` (web-এর `ProfitProposalResource`) | ✅ ২ |
| POST | `office/proposals/{company}/{id}/accept` {outcome, loss_reason}, `…/by-hand` {net_profit ≥ 0}, `…/dismiss` {reason ≥ ৫ অক্ষর} | `ProposalService::accept()` / `enterByHand()` / `dismiss()`, অনুমতি `ims.proposals.approve`; ক্ষতি হলে web-এর form-এর মতো দুইটা উত্তর লাগে; ফল খসড়া settlement (নিশ্চিত web-এ) | ✅ ২ |
| GET | `office/support`, `office/support/{company}/{id}` | O16 খোলা কথোপকথন (না-পড়া আগে); একটা খুললে বার্তাগুলো + `can_reply`, `can_close`, আর web-এর মতো "পড়া হয়েছে" (`markReadByStaff`); খোলে `ims.support.reply` বা `investments.view` | ✅ ২ |
| POST | `office/support/{company}/{id}/reply` {body ≤ ৩০০০, close}, `…/close` | `SupportService::staffReply()` / `close()`, অনুমতি `ims.support.reply`; বন্ধটা আবার বন্ধ করলে 422 | ✅ ২ |
| GET | `office/settlements`, `office/settlements/{company}/{id}` | O11 সেটেলমেন্ট (খসড়া আগে); বিস্তারিত: হিসাব + পেআউট, `can_confirm`, প্রতি পেআউটে `can_mark_paid`, `in_batch` (`investments.view`) | ✅ ২ |
| POST | `office/settlements/{company}/{id}/confirm`, `…/payouts/{payout}/paid` | `SettlementService::confirmSettlement()` / `PayoutCompletionService::markPaid()`, অনুমতি `investments.settle`; ব্যাচে থাকা পেআউট এখানে না | ✅ ২ |
| GET | `office/capital-returns` | O12 `due` (`MaturityQueue::dueWithin(30)`), `paid`, `can_pay`, `accounts` (`FundSource::moneyAccountOptions()`), `methods`; খোলে `ims.capital_returns.manage` বা `investments.view` | ✅ ২ |
| POST | `office/capital-returns/{company}/pay` (multipart: target, amount, returned_on ≤ আজ, account_id, method, reference, note, proof), `…/{id}/void` {reason ≥ ১০} | `CapitalReturnService::record()` / `void()` | ✅ ২ |
| GET | `office/payout-batches`, `office/payout-batches/{company}/{id}` | O13 ব্যাচ (চালু আগে); `can_approve` (বানানো মানুষ নিজে না), `can_complete`, `can_cancel`, item-এ শুধু account-এর শেষ ৪ সংখ্যা | ✅ ২ |
| POST | `office/payout-batches/{company}/{id}/approve`, `…/complete` {bank_reference, paid_on}, `…/cancel` {reason}, `…/items/{item}/failed` {reason} | `PayoutBatchService`; approve = `investments.payout_batch_approve`, বাকি = `…_create` (cancel দুটোর যেকোনো) | ✅ ২ |
| GET | `office/project-updates` | O17 আপডেট, `projects` (settled নয় এমন), `max_photos` ১২; খোলে `ims.updates.manage` | ✅ ২ |
| POST | `office/project-updates/{company}` (multipart: project_id, title, body, video_url, visible, `photos[]`), `…/{id}/show` | `ProjectUpdateService::create()` / `show()` | ✅ ২ |
| GET | `office/feed` | O17 পোস্ট (দেখা, লাইক, মন্তব্যের সংখ্যা), `can_write`, `kinds`, `max_images` ৬; খোলে `ims.feed.write` বা `ims.feed.moderate` | ✅ ২ |
| POST | `office/feed/{company}` (multipart: kind, title, body, link_url, pinned, comments, `images[]`) | `FeedService::post()`, অনুমতি `ims.feed.write` | ✅ ২ |
| GET | `office/invites` | O18 আমন্ত্রণ, `companies` (`ims_live`, `joining_on`), `valid_days`; খোলে `investments.portal_manage` | ✅ ২ |
| POST | `office/invites/{company}` {contact, name}, `…/{id}/cancel` | `InviteService::invite()` (উত্তরে `link`, `sent`) / `revoke()` | ✅ ২ |
| GET | `office/companies` | O19 প্রতিটা company আলাদা (`AllCompaniesFigures::perCompany`), নিজের currency-তে | ✅ ২ |
| GET | `investor/home` | `InvestorPortfolio::summary` | ✅ ১ |
| GET | `investor/projects`, `investor/projects/{company}/{id}` | তালিকা; বিস্তারিত শুধু `InvestorProjectSummary` যা দেখাতে দেয় | ✅ ১ |
| GET | `investor/payouts`, `investor/statement`, `investor/documents` | তালিকা (সব company মিলিয়ে) | ✅ ১ |
| GET | `investor/documents/{company}/{id}/download` | ফাইল, শুধু নিজের document scope থেকে; app-এর private cache-এ রাখা হয়, sign out করলে মুছে যায় | ✅ ১ |
| GET | `investor/notifications` | তালিকা | ✅ ১ |
| GET | `investor/statement/{period}/pdf`, payout slip PDF, প্রজেক্ট রিপোর্ট PDF | ফাইল | ২ |
| … | KYC, proposals, settlement, returns, batches, requests, drafts, support, feed | ফেজ ২ | ২ |

**Office home-এর সংখ্যা কোথা থেকে আসবে:**
- `investment_pool` আসবে `OfficeFigures::capitalAtWork()` থেকে।
- `office_pending` হলো Office Home-এর to-do গণনার যোগফল।
- `warehouse_*` এখন আসল তথ্য দেখায় (O20)। `website_online` কোনো সাইট খোলা থাকলে true, সব বন্ধ থাকলে false, আর কোনো সাইট না থাকলে null। null হলে tile-এ "শীঘ্রই" দেখায়। নিয়ম: `WEBSITE-TILE-PLAN.md`।

## ৩. নিরাপত্তা

- শুধু HTTPS (`usesCleartextTraffic=false`)।
- Token ফোনে encrypted থাকে (✅ 2026-12-07: `data/TokenCipher.kt`, Android Keystore-এর AES-256-GCM key; DataStore-এ শুধু IV + ciphertext; পুরোনো plain token প্রথম চালুতেই encrypted হয়ে যায়; key হারালে আবার sign in)। Sign out করলে server-এ token বাতিল হয়।
- যেকোনো ফাইল (PDF, NID) পাওয়া যাবে শুধু অল্প সময়ের signed URL দিয়ে, আর web-এর মতো একই policy-তে (`ImsFiles`)।
- Release build-এ sample mode থাকবে না (`BuildConfig.SAMPLE_MODE=false`), আর R8 code ছোট করবে।
- অ্যাপ lock (ফেজ ২): BiometricPrompt।

## ৪. Test

- **ERP:** প্রতিটা endpoint-এর feature test:
  - login ঠিক/ভুল;
  - অনুমতি ছাড়া 403;
  - এক company-র তথ্য অন্যটায় যায় না;
  - investor শুধু নিজেরটা দেখে।
- Test চালানো হবে `php artisan test` দিয়ে, কোনো `--env` flag ছাড়া (CLAUDE.md-এর নিয়ম)।
- **App:** `Money` formatter-এর unit test। Release-এর আগে আসল ফোনে প্রতিটা screen-এর ছবি তুলে চেক।

## ৫. Build ও প্রকাশ

- Debug: `cd ims-app; .\gradlew.bat assembleDebug`।
- Server-এর ঠিকানা থাকবে `ims-app/local.properties`-এ (`imsApiBaseUrl=`), git-এ থাকবে না।
- Release: AAB (`bundleRelease`)। Signing key থাকবে environment variable-এ, পুরনো `android/` app-এর মতো।
- পরে CI (GitHub Actions) দিয়ে প্রতি push-এ debug APK বানানো যাবে।
