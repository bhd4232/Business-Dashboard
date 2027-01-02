# Accounts & Finance
> Last checked: 2027-01-02 (c), branch `claude/jolly-davinci-nph2kb` (app receipt scan: `Api\MobileApp\OfficeCostScanController` (read / show / save, routes `office/accounts/{company}/cost/scan[/{scan}[/save]]` in `routes/app/accounts-vouchers.php`), `OfficeAccountsController::options` `can_scan`; uses `ExpenseScan`, `ProcessExpenseScanJob`, `ExpenseScanPublisher`; test `MobileAppCostScanTest`)
> Last checked: 2027-01-02, branch `claude/jolly-davinci-nph2kb` (Purchase summary: `App\Ims\Accounts\PurchaseSummary`, `OfficeAccountsImportsController::summary`, route `office/accounts/purchase-summary`, CEO home card `office/home` `purchases`; app `ui/pages/PurchaseSummaryScreen.kt`, `data/PurchaseSummary.kt`)
> Last checked: 2027-01-02, branch `claude/jolly-davinci-nph2kb` (ERP audit A3, "Money came in": `OfficeAccountsVouchersController::moneyIn` / `moneyInCustomers` / `moneyInInvoices`, routes `office/accounts/{company}/money-in*` — the web credit voucher through `VoucherService::submit()`, `voucher.create`; `OfficeAccountsController` `can.money_in`, `confirmation_sources`; app `ui/pages/AccountsMoneyInScreen.kt`)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (localized accounting screens; `TransactionLedger::noteForScreen()`)
> Last checked: 2026-12-27, branch `feature/ims-app-owner-test-imports` (app Accounts phase 2, import money: `Api\MobileApp\OfficeAccountsImportsController` — `index` / `show`, read only from `Purchase`, `PurchaseItem`, `LcFile`, `LandedCostService::worksheet()`, `Product::baseSellingPrice()`; routes `office/accounts/imports*` given to the lead as hook lines; test `MobileAppAccountsImportsTest`)

> Last checked: 2026-12-27, branch `feature/ims-app-owner-test-vouchers` (Accounts phase 3, waiting vouchers: `OfficeAccountsVouchersController`, routes `routes/app/accounts-vouchers.php` → `office/accounts/{company}/vouchers*`; app `ui/pages/AccountsVoucherScreens.kt`, `data/AccountsVouchers.kt`)
> Last checked: 2026-12-27, branch `feature/ims-app-owner-test` (`OfficeAccountsController`: `profit`, `position.stock`, `position.net` null and the Profit report 403 without `User::canSeeCostPrice()`; `can.cost_price`)
> Last checked: 2026-12-26, branch `feature/ims-app-accounts` (app CEO Accounts Center: `App\Ims\Accounts\AccountsFigures`, `OfficeAccountsController`, routes `office/accounts*`, `office/home` `accounts` via `OfficeController::accountsCard()`; `TradeCashBookService::between()`)
> Last checked: 2026-12-26, branch `feature/product-stock-check` (`Reports/Figures/ProductStockCheck`: units sold against stock taken out, in the Product report and on the product page)
> Last checked: 2026-12-24, branch `feature/product-page-report` (the product report on the product page)
> Last checked: 2026-12-24 (reseller withdrawals left out of the profit reports, shown as "Paid to resellers" in `ExpensesReport`)
> Last checked: 2026-12-24, branch `feature/report-module-redesign` (Reports module redesign: see "Reports module" below)
> Last checked: 2026-11-20, branch `claude/reseller-module-status-v9tobe` (share a debit voucher: `VoucherShareService`, `Admin/VoucherShareController`, route `vouchers.share`, `VoucherResource::shareAction()`, `Support/BanglaPdf`).
> Last checked: 2026-11-16, branch `feature/erp-pages-pilot` (Expenses admin pilot: category-summary cards kept, compact list/phone cards, identity/facts view, open-card edit form and same Trash layer; money rules unchanged)
> Last checked: 2026-11-15, branch `feature/erp-pages-pilot` (Voucher view page now uses the identity/fact/approval-trail/notes/attachments design; Fund Transfers folded ledger and prior list/form pilot unchanged)
> Last checked: 2026-11-14, branch `feature/erp-pages-pilot` (Vouchers: Fund Transfers is an owner-approved folded ledger under the list with a closed summary, compact rows, a `⋯` action menu, phone stacking, `ftStatus` deep links and a New transfer link that preselects the transfer voucher form); before it 2026-11-07 (T6c: a payment is deleted only as a test payment — `GuardedDelete::bulkAction(testOption: true)`, `LinkedRecordsGuard::refusal($record, $testDelete)`; an opening balance is no longer a link); before it 2026-11-06 (T6: accounts, expense categories and customer / supplier payments are soft-deleted with a Trash page; `LinkedRecordsGuard` refuses to delete a record other modules or the books rely on); before it 2026-11-01 (Expenses got a Trash page; type-the-name on Voucher / Order trash); before it 2026-10-24, `feature/ims-fund-source-accounts` (fund sources made from money accounts); before it 2026-10-23, `feature/trade-portal-cash-book` (Trade Portal cash book)

## What it does
The Accounts & Finance module manages tenant-level financial accounting, multi-source cash flow, expenditure tracking, and automated financial reporting. It provides double-entry fund tracking across cash, bank, mobile banking, and digital wallet accounts through an immutable transaction ledger. It implements a structured multi-stage voucher approval system (pending, verified, approved, rejected, cancelled) with soft-delete trash governance. For day-to-day bookkeeping, it processes operational expenses, supplier payments, and AI/OCR-assisted optical expense receipt scanning. Additionally, it compiles profit-and-loss statements, cash flow audits, customer balance ledgers, and downloadable supplier payment reports.

## Where to start
- `app/Models/Voucher.php` — Core financial voucher entity supporting debit/credit classification, payment attachments, and sequential numbers.
- `app/Services/VoucherService.php` — Primary accounting workflow service governing voucher verification, approval, ledger posting, and expense invariants.
- `app/Services/VoucherTrashService.php` — Soft-delete and trash management service preventing destruction of money-moving approved vouchers.
- `app/Models/Account.php` — Financial account model supporting standard fund accounts and dynamically calculated system accounts.
- `app/Services/AccountBalanceService.php` — Dynamic calculator resolving real-time inventory valuations, customer dues, and shipment asset values.
- `app/Services/FundTransferService.php` — Dedicated service executing inter-account fund transfers with debit and credit ledger pairs.
- `app/Filament/Resources/Vouchers/VoucherResource.php` — Main Filament interface for voucher preparation, status transitions, and receipt generation.
- `app/Filament/Pages/Reports.php` — The Reports page (all reports: money, sales, purchases, stock, products). See "Reports module" below.

## Files

### Models
| Path | What it does |
| --- | --- |
| `app/Models/Account.php` | Bank, cash, mobile banking, or virtual system account tracking live balances. |
| `app/Models/Voucher.php` | Primary financial voucher tracking debit/credit amounts, approvals, and transaction types. |
| `app/Models/VoucherAttachment.php` | File receipts and paper voucher scans attached to vouchers. |
| `app/Models/FundSource.php` | Funding source linked to an account; its admin page is retired, so IMS pickers list money accounts and make the account's fund source on first use (`moneyAccountOptions()`, `forAccount()`, `accountIdFor()`). |
| `app/Models/FundTransfer.php` | Records movement of funds between two company accounts. |
| `app/Models/TransactionLedger.php` | Immutable double-entry debit and credit ledger for each account. |
| `app/Models/Expense.php` | Operational business expenses linked to approved vouchers and expense categories. |
| `app/Models/ExpenseCategory.php` | Taxonomy of business expense heads (utilities, rent, salaries, packaging). |
| `app/Models/ExpenseScan.php` | Scanned receipt records containing OCR extraction results, merchant, and total. |
| `app/Models/ExpenseScanItem.php` | Parsed line items extracted from scanned expense paper receipts. |

### Services
| Path | What it does |
| --- | --- |
| `app/Services/VoucherService.php` | Enforces accounting rules, handles voucher approvals, and updates transaction ledgers. |
| `app/Services/VoucherTrashService.php` | Governs moving unapproved vouchers to trash and prevents deletion of approved vouchers. |
| `app/Services/VoucherLinkedPayoutsService.php` | Reconciles investor and reseller payouts when linked vouchers are approved or voided. |
| `app/Services/FundTransferService.php` | Executes fund transfers by debiting source and crediting destination accounts. |
| `app/Services/AccountBalanceService.php` | Dynamically evaluates real-time system balances (inventory value, customer dues). |
| `app/Services/ReportService.php` | Aggregates income, expenses, profit/loss, and balance sheet metrics. |
| `app/Services/ReportExportService.php` | Formats and streams accounting ledger data to CSV and Excel exports. |
| `app/Services/TradeCashBookService.php` | Trade Portal cash book and simple balance sheet, read from `TransactionLedger` of the manual accounts (no ledger of its own): `day()`, `month()`, `between()` (any days, all accounts or one; used by the app's Accounts Center), `balanceSheet()`, `openingOn()`; entries through the existing models — `moveMoney()` (FundTransfer submitted and approved via `FundTransferService::approve()`, ledger rows re-dated to the chosen day), `paySupplier()` (`SupplierPayment`), `recordCost()` (`Expense`, new category via `ExpenseCategory::createWithUniqueSlug()`). Moves between own accounts are shown but not counted as money in/out. An account's opening balance counts from the start of the book. |
| `app/Services/SupplierReportService.php` | Generates supplier purchase balances and payment settlement statements. |
| `app/Services/ExpenseScan/ExpenseScanConfigService.php` | Manages AI/OCR credentials and model parameters for receipt scanning. |
| `app/Services/ExpenseScan/ExpenseScanPublisher.php` | Converts reviewed OCR receipt data into approved business expenses and vouchers. |
| `app/Services/ExpenseScan/ExpenseScanReader.php` | Interfaces with vision LLM models to parse receipt merchant, date, tax, and item lines. |

### Filament Clusters, Resources, Pages & Widgets
| Path | What it does |
| --- | --- |
| `app/Filament/Clusters/Finance.php` | Navigation cluster grouping vouchers, accounts, fund transfers, expenses, and scans. |
| `app/Filament/Clusters/Reports.php` | Navigation cluster grouping financial statements and supplier performance reports. |
| `app/Filament/Resources/Accounts/AccountResource.php` | Manages cash, bank, and mobile financial accounts and ledger histories. |
| `app/Filament/Resources/Vouchers/VoucherResource.php` | Main voucher registry with filters for status, approval stage, and debit/credit. |
| `app/Filament/Resources/Vouchers/Pages/ListVouchers.php` | Tabbed voucher listing with status tabs (Pending, Verified, Approved, Rejected). |
| `app/Filament/Resources/Vouchers/Pages/CreateVoucher.php` | Creation form for credit/debit vouchers with invoice and supplier linkers. |
| `app/Filament/Resources/Vouchers/Pages/EditVoucher.php` | Edit page for adjusting pending voucher details before verification. |
| `app/Filament/Resources/Vouchers/Pages/TrashedVouchers.php` | Dedicated page for viewing trashed vouchers with restore or force-delete options. |
| `app/Filament/Resources/FundSources/FundSourceResource.php` | Retired (no pages, hidden from navigation since July 2026); kept for its form/table definition only. |
| `app/Filament/Resources/FundTransfers/FundTransferResource.php` | Manages transfer requests between internal bank and cash accounts. |
| `app/Filament/Resources/TransactionLedgers/TransactionLedgerResource.php` | Read-only ledger audit trail showing debit, credit, balance, and reference links. |
| `app/Filament/Resources/Expenses/ExpenseResource.php` | Registry of operational expenditures and category allocations. |
| `app/Filament/Resources/Expenses/Tables/ExpensesTable.php` | Compact expense rows, View primary action, Edit under `⋯` and phone cards. |
| `app/Filament/Resources/Expenses/Support/ExpenseViewData.php` | Amount/category/account/supplier facts for the Expense view. |
| `app/Filament/Resources/Expenses/Schemas/ExpenseInfolist.php` | Identity/facts/details view built from `resources/views/filament/expenses/view-*.blade.php`. |
| `app/Filament/Resources/Expenses/Pages/TrashedExpenses.php` | Trash page for deleted expenses (restore puts the money movement back on the account unless the balance would go negative; Super Admin only, like Delete). |
| `app/Filament/Resources/ExpenseCategories/ExpenseCategoryResource.php` | Taxonomy of operational expense categories. A category used by an expense, expense scan or voucher cannot be deleted (T6); an unused one goes to Trash (`Pages/TrashedExpenseCategories.php`). |
| `app/Services/LinkedRecordsGuard.php` | Owner rule 2026-11-06 (T6): a record other modules or the money books rely on is never deleted; `LINKS` maps Account, ExpenseCategory, Investment and InvestmentProject (and the voucher-booked payments) to the tables and columns that point at them, `refusal()` returns the warning that names them. Runs in the Filament delete actions, not in a model event (company deletion and test-data clean-up remove whole sets). |
| `app/Support/GuardedDelete.php` | `bulkAction()` / `guard()`: a bulk or single Delete that skips and explains linked records through `LinkedRecordsGuard`. Used by Accounts, Expense Categories, Customer and Supplier Payments, Investment Projects and the project's Investments. |
| `app/Filament/Resources/Accounts/Pages/TrashedAccounts.php`, `CustomerPayments/Pages/TrashedCustomerPayments.php`, `SupplierPayments/Pages/TrashedSupplierPayments.php` | Trash pages (T6). A payment in Trash is taken off its account and added back to the customer's due / supplier's payable; Restore books it again (refused when the account no longer has the money). An account with any ledger row, expense, payment, transfer, voucher or opening balance cannot go to Trash. Test `FinanceTrashTest`. Migration `2026_11_06_130000_add_soft_deletes_to_finance_tables`. |
| `app/Filament/Resources/ExpenseScans/ExpenseScanResource.php` | Interface for uploading and reviewing AI-scanned receipt documents. |
| `app/Filament/Resources/ExpenseScans/Pages/ReviewExpenseScan.php` | Interactive review screen to edit OCR-parsed items before publishing to expenses. |
| `app/Filament/Pages/Reports.php` | One page for every report: report picker by group, date presets, cards, charts, grouped tables, the list, and CSV / Excel / PDF / print. |
| `app/Filament/Pages/SupplierReport.php` | Supplier ledger statement generator and PDF export interface. |
| `app/Filament/Pages/ExpenseScanSettings.php` | Settings page for configuring receipt scan model providers and prompts. |
| `app/Filament/Resources/Vouchers/Widgets/VoucherSummaryWidget.php` | Summary widget displaying total credits, total debits, and pending approvals. |
| `app/Filament/Resources/Vouchers/Pages/ViewVoucher.php` | Voucher view page with identity/amount facts, details, approval trail, notes and attachment downloads. |
| `app/Filament/Resources/Vouchers/Support/VoucherViewData.php` | Read-only voucher view values, workflow trail and attachment URLs. |
| `app/Filament/Resources/Vouchers/Widgets/FundTransfersWidget.php` | Owner-approved folded Fund Transfers ledger under the Vouchers list: live pending/month summary, compact rows, approve/reject actions, `ftStatus` deep links and phone stacking. Also supplies the **New transfer** link to the voucher form. |
| `app/Filament/Resources/Accounts/Widgets/AccountSummaryWidget.php` | Widget detailing total cash on hand, bank balances, and customer credit dues. |
| `app/Filament/Resources/Expenses/Widgets/ExpenseCategorySummaryWidget.php` | Breakdown of current month expenditures grouped by expense category. |

### Controllers
| Path | What it does |
| --- | --- |
| `app/Http/Controllers/Admin/VoucherReceiptController.php` | Generates official printable voucher receipts with signature blocks. |
| `app/Http/Controllers/Admin/VoucherShareController.php` | The signed `vouchers/{id}/share` link of a debit voucher: its PDF while it waits to be paid, a "closed" page (410) once it is paid, rejected, cancelled or removed. Rules and message in `app/Services/VoucherShareService.php`; the Share window is `VoucherResource::shareAction()` + `filament/vouchers/share.blade.php`. |
| `app/Http/Controllers/Admin/VoucherAttachmentDownloadController.php` | Securely streams uploaded voucher attachments to authorized accountants. |
| `app/Http/Controllers/Admin/ExpenseScanImageController.php` | Securely serves scanned receipt image files for the review screen. |
| `app/Http/Controllers/Admin/ReportExportController.php` | Exports accounting ledgers and summaries to CSV format. |
| `app/Http/Controllers/Admin/ReportPdfController.php` | Generates styled printable PDF financial statements. |
| `app/Http/Controllers/Admin/SupplierReportPdfController.php` | Generates supplier balance statements in PDF format. |

### Jobs
| Path | What it does |
| --- | --- |
| `app/Jobs/ProcessExpenseScanJob.php` | Background job executing vision OCR parsing against uploaded receipt images. |

### Views
| Path | What it does |
| --- | --- |
| `resources/views/vouchers/receipt.blade.php` | Printable voucher receipt layout with company branding and signature lines. |
| `resources/views/filament/pages/reports.blade.php` | The Reports page view. |
| `resources/views/filament/pages/supplier-report.blade.php` | Supplier statement generator view. |
| `resources/views/filament/pages/expense-scan-settings.blade.php` | Settings view for expense scan configuration. |
| `resources/views/reports/pdf.blade.php` | The report PDF (mPDF, tables only, no flex or grid). `print.blade.php` is the browser print version. |
| `resources/views/reports/supplier-pdf.blade.php` | Printable PDF layout for supplier accounts. |

### Migrations (name pattern only)
- Find a table's migrations by searching `database/migrations/` for the table name: several tables are created together in one migration, so the file name does not always match the table.
- `database/migrations/*create_accounts_table.php`
- `database/migrations/*create_transaction_ledgers_table.php`
- `database/migrations/*create_expenses_table.php`
- `database/migrations/*create_expense_categories_table.php`

### Tests
| Path | What it does |
| --- | --- |
| `tests/Feature/AccountingRulesTest.php` | Asserts non-expense transaction types never create Expense rows. |
| `tests/Feature/AccountsAndPaymentsTest.php` | Tests account balance adjustments upon invoice and payment vouchers. |
| `tests/Feature/PermanentSystemAccountsTest.php` | Verifies system accounts (inventory, customer due) cannot be deleted. |
| `tests/Feature/VoucherWorkflowTest.php` | Tests voucher verification, approval, rejection, and ledger debit/credit posting. |
| `tests/Feature/VoucherTrashTest.php` | Ensures approved vouchers cannot be trashed and verifies soft-delete restores. |
| `tests/Feature/VoucherIsolationTest.php` | Asserts financial vouchers and accounts remain isolated to active companies. |
| `app/Http/Controllers/Api/MobileApp/OfficeCostScanController.php` | App Accounts → Record a cost read from a receipt photo (ERP audit A4): stores the photo like the web upload, makes an `ExpenseScan` and runs `ProcessExpenseScanJob`, answers the lines; saving sets the account (and, for one line, the form's fields) and calls `ExpenseScanPublisher::publish()`. Own scans only; `canScan()` = `expenses.ai_scan` + create Expense + Smart Scan set up. |
| `tests/Feature/ExpenseScanTest.php` | Tests OCR receipt parsing, item line extraction, and expense publication. |
| `tests/Feature/ReportsTest.php` | Tests financial report date filtering and export calculations. |
| `app/Ims/Accounts/AccountsFigures.php` | The app's CEO Accounts Center figures for one company (2026-12-26): the days (`range()`), `overview()` (money, has and owes, profit, kinds, costs, accounts, attention), `attention()` (account below zero, vouchers pending/verified, supplier and customer dues), `account()` (one account's lines, opening and closing). |
| `app/Http/Controllers/Api/MobileApp/OfficeAccountsController.php` | `/api/v1/app/office/accounts*`: the Accounts Center page, one account, the forms' lists, move / pay supplier / cost through `TradeCashBookService`, and the ERP report files (`reports.export`). Needs `accounts.view` or `finance.dashboard` and an open company. |
| `app/Ims/Accounts/PurchaseSummary.php`, `OfficeAccountsImportsController::summary` | `/api/v1/app/office/accounts/purchase-summary?company_id=&month=`: "ক্রয় সামারি", one month's purchases (not cancelled, not draft) grouped by product category: goods = item subtotal, import cost = `allocated_cost` with its parts shared out from the purchase's China-to-BD cost fields; opened from Warehouse → Purchasing; `canSeeSummary()` = view purchases + `canSeeCostPrice()`. `homeCard()` + `PurchaseSummary::monthTotal()` give `office/home`'s `purchases` card (this month over every company). |
| `app/Http/Controllers/Api/MobileApp/OfficeAccountsVouchersController.php`, `routes/app/accounts-vouchers.php` | `/api/v1/app/office/accounts/{company}/vouchers*`: the waiting (pending / verified) vouchers and the web Voucher list's Verify / Approve / Reject through `VoucherService`, each with its `voucher.*` permission; opens for whoever the web Voucher page opens for; a reseller's withdrawal is approved under Resellers. Also "Money came in" (`money-in`, `money-in/customers`, `money-in/customers/{customer}/invoices`): the web's credit voucher (always a customer payment) through `VoucherService::submit()` with `User::canCreateVoucher()`; it waits for Verify and Approve like any credit voucher. |
| `tests/Feature/Api/MobileAppAccountsTest.php` | Tests the app's Accounts Center: permissions and company isolation, each action's permission, the actions and figures, Needs a look, calendar days and report files. |
| `tests/Feature/TradeCashBookServiceTest.php` | Tests the Trade Portal cash book day/month figures, the balance sheet, the ERP refusals and company isolation. |
| `tests/Feature/SupplierReportTest.php` | Tests supplier account statement aggregation and PDF downloads. |

## Routes and panels
- **Panels**:
  - `admin` panel:
    - Finance Cluster (`admin/finance/*`): Vouchers (`admin/finance/vouchers`), Accounts (`admin/finance/accounts`), Fund Sources (`admin/finance/fund-sources`), Fund Transfers (`admin/finance/fund-transfers`), Transaction Ledgers (`admin/finance/transaction-ledgers`), Expenses (`admin/finance/expenses`), Expense Categories (`admin/finance/expense-categories`), Expense Scans (`admin/finance/expense-scans`).
    - Reports Cluster (`admin/reports/*`): Financial Reports (`admin/reports/reports`), Supplier Reports (`admin/reports/supplier-report`).
- **Admin HTTP Routes**:
  - `GET|HEAD vouchers/{voucher:voucher_number}/receipt` (name `vouchers.receipt`) -> `App\Http\Controllers\Admin\VoucherReceiptController`
  - `GET|HEAD vouchers/{voucher}/share` (name `vouchers.share`, signed) -> `App\Http\Controllers\Admin\VoucherShareController`
  - `GET|HEAD admin/voucher-attachments/{attachment}/download` (name `voucher-attachments.download`) -> `App\Http\Controllers\Admin\VoucherAttachmentDownloadController`
  - `GET|HEAD admin/expense-scans/{scan}/images/{index}` (name `expense-scans.image`) -> `App\Http\Controllers\Admin\ExpenseScanImageController`
  - `GET|HEAD admin/reports/export/{type}` (name `reports.export`) -> `App\Http\Controllers\Admin\ReportExportController`
  - `GET|HEAD admin/reports/export/{type}/pdf` (name `reports.export.pdf`) -> `App\Http\Controllers\Admin\ReportPdfController`
  - `GET|HEAD admin/reports/supplier/{supplier}/pdf` (name `reports.supplier.pdf`) -> `App\Http\Controllers\Admin\SupplierReportPdfController`

## Data
- `accounts`: Financial accounts. Key columns: `id`, `company_id`, `name`, `type`, `opening_balance`, `current_balance`, `is_active`, `system_key`, `created_at`, `updated_at`.
- `vouchers`: Financial transactions. Key columns: `id`, `company_id`, `voucher_number`, `type` (`credit`, `debit`), `status` (`pending`, `verified`, `approved`, `rejected`, `cancelled`), `transaction_type` (`inventory_purchase`, `business_expense`, `capital_investment`, `owner_withdrawal`, `supplier_payment`, `customer_payment`, `loan`, `refund`, `asset_purchase`, `fund_transfer`, `other`), `amount`, `currency`, `customer_id`, `supplier_id`, `order_id`, `purchase_id`, `expense_category_id`, `fund_source_id`, `account_id`, `payment_method`, `transaction_id`, `confirmation_source`, `purpose`, `remarks`, `submitted_by`, `verified_by`, `approved_by`, `verified_at`, `approved_at`, `rejection_reason`, `resulting_model_type`, `resulting_model_id`, `deleted_at`, `deleted_by`, `created_at`, `updated_at`.
- `voucher_attachments`: Uploaded proof and receipt files. Key columns: `id`, `company_id`, `voucher_id`, `file_path`, `file_type`, `label`, `created_at`, `updated_at`.
- `fund_sources`: Configured funding sources. Key columns: `id`, `company_id`, `name`, `type`, `account_id`, `opening_balance`, `is_active`, `created_at`, `updated_at`.
- `fund_transfers`: Inter-account fund transfers. Key columns: `id`, `company_id`, `transfer_number`, `from_account_id`, `to_account_id`, `amount`, `status` (`pending`, `approved`, `rejected`), `remarks`, `requested_by`, `approved_by`, `approved_at`, `transaction_cost`, `created_at`, `updated_at`.
- `transaction_ledgers`: Double-entry transaction ledger. Key columns: `id`, `company_id`, `account_id`, `type`, `direction`, `amount`, `reference_type`, `reference_id`, `transaction_date`, `note`, `created_at`, `updated_at`.
- `expenses`: Operational expenses. Key columns: `id`, `company_id`, `expense_number`, `expense_category_id`, `account_id`, `amount`, `expense_date`, `reference`, `note`, `expense_scan_id`, `created_at`, `updated_at`.
- `expense_categories`: Expense taxonomy. Key columns: `id`, `company_id`, `name`, `slug`, `description`, `is_active`, `created_at`, `updated_at`.
- `expense_scans`: Scanned receipt documents. Key columns: `id`, `company_id`, `user_id`, `default_account_id`, `image_paths` (JSON), `status`, `error_message`, `api_format`, `model`, `ai_response` (JSON), `processed_at`, `published_at`, `published_by`, `source_text`, `created_at`, `updated_at`.
- `expense_scan_items`: OCR-extracted receipt items. Key columns: `id`, `company_id`, `expense_scan_id`, `expense_date`, `description`, `amount`, `expense_category_id`, `new_category_name`, `account_id`, `reference`, `note`, `confidence`, `sort_order`, `expense_id`, `created_at`, `updated_at`.

## Rules that matter
- **Non-Expense Invariant**: `inventory_purchase`, `capital_investment`, `owner_withdrawal`, `asset_purchase`, `loan`, `fund_transfer`, and `investor_payout` transaction types NEVER create an `Expense` record — they reallocate funds between asset/liability accounts, not business spend. Enforced by `app/Services/VoucherService.php`.
- **Dedicated Fund Transfer Flow**: Moving funds between internal accounts must go through `FundTransferService`, never a generic voucher. Submitting a voucher with `transaction_type = 'fund_transfer'` throws a validation exception. Enforced by `app/Services/VoucherService.php`.
- **Approved Voucher Trash Immutability**: A voucher is never deleted directly; it moves to Trash first, where only users with `voucher.delete` permission can permanently remove it. Once a voucher reaches `status = 'approved'`, it has moved real ledger balances and CANNOT be moved to Trash. Enforced by `app/Services/VoucherTrashService.php`.
- **Dynamic System Accounts**: Accounts with system keys (`inventory_value`, `customer_due`, `new_shipment`) cannot be deleted or manually adjusted; their balances are computed on-the-fly from live SQL aggregates by `AccountBalanceService`. Enforced by `app/Models/Account.php` and `app/Services/AccountBalanceService.php`.
- **Sequential Voucher Numbering**: Every voucher automatically generates a sequential reference number upon creation (`VOU-YYYYMMDD-XXXX`). Enforced by `app/Models/Voucher.php`.
- **Expense Scan Publication Gate**: OCR-scanned receipts create `ExpenseScan` records with line items in `pending_review` state; they do not alter accounts or create official `Expense` rows until staff explicitly reviews and publishes them via `ExpenseScanPublisher`. Enforced by `app/Services/ExpenseScan/ExpenseScanPublisher.php`.

## Links to other modules
- **core-platform.md**: All financial models use `BelongsToCompany` and are constrained by `CompanyScope`.
- **catalog-inventory.md**: Inventory valuations computed in `AccountBalanceService` read directly from `products` and `product_variants`.
- **sales-orders-couriers.md**: Customer order payments create credit vouchers, and courier COD remittances settle into financial accounts.
- **investments-ims.md**: Investor capital deposits and profit payout batches generate vouchers and link through `VoucherLinkedPayoutsService`.
- **reseller.md**: Reseller commission payout requests create vouchers and disburse funds through `ResellerPayoutService`.

## Related docs
- `05_VOUCHER_FUND_CONTROL_MODULE_PLAN.md` — Complete architecture plan for vouchers, fund sources, and ledger rules.
- `docs/roles-and-permissions.md` — Financial permissions (`voucher.create`, `voucher.verify`, `voucher.approve`, `fund_source.manage`).
- `docs/screenshots/reports-page.png` — Visual reference for financial reporting dashboards.


## Accounts pilot (2026-11-17)

- `app/Filament/Resources/Accounts/Tables/AccountsTable.php` — compact two-line rows, phone card, View primary and Edit under `⋯` for manual accounts.
- `app/Filament/Resources/Accounts/Schemas/AccountInfolist.php` and `resources/views/filament/accounts/{view-head,view-facts,ledger-card}.blade.php` — identity/facts view and phone ledger cards.
- `app/Filament/Resources/Accounts/Pages/TrashedAccounts.php` — shared list layer with Restore and permanent delete.
- Account types, balances, system-account protection and immutable ledger rules are unchanged.


## Expense Categories pilot (2026-11-17)

- `app/Filament/Resources/ExpenseCategories/Tables/ExpenseCategoriesTable.php` — compact two-line rows, phone card, View primary and Edit under `⋯`.
- `app/Filament/Resources/ExpenseCategories/Schemas/ExpenseCategoryInfolist.php` and `resources/views/filament/expense-categories/{view-head,view-facts,view-details}.blade.php` — identity/facts/description view.
- `app/Filament/Resources/ExpenseCategories/Pages/TrashedExpenseCategories.php` — shared list layer with Restore and permanent delete.
- Slug uniqueness, active state, expense guard rules and permissions are unchanged.


## Smart Scans pilot (2026-11-17)

- `app/Filament/Resources/ExpenseScans/Tables/ExpenseScansTable.php` — compact scan rows, phone card, conditional Review/Open primary action.
- `app/Filament/Resources/ExpenseScans/Schemas/ExpenseScanInfolist.php` and `resources/views/filament/expense-scans/{view-head,view-facts,view-source,view-lines}.blade.php` — identity/facts/source/lines view.
- `ExpenseScanForm` — open-card upload/review forms and responsive expense-line repeater; `ReviewExpenseScan` — pinned Publish, `⋯` for reread/delete.
- No Trash page. AI configuration, private image storage, publisher rules and `expenses.ai_scan` permissions are unchanged.


## Transaction Ledgers pilot (2026-11-17)

- `app/Filament/Resources/TransactionLedgers/Tables/TransactionLedgersTable.php` — flat two-line rows, phone card, View only, translated type/direction.
- `app/Filament/Resources/TransactionLedgers/Schemas/TransactionLedgerInfolist.php` and `resources/views/filament/transaction-ledgers/{view-head,view-facts,view-details}.blade.php` — identity/facts/details view.
- Read-only resource: no KPI strip, create, edit, delete or Trash page. Ledger amounts and records are unchanged.


## Reports module (redesigned 2026-12-24)

- One `App\Reports\ReportDefinition` per report (`app/Reports/Definitions/`, listed in `ReportRegistry`, grouped Overview, Sales, Purchasing, Inventory, Accounts, Suppliers) drives the screen, CSV, Excel, PDF and print. Optional parts: `metrics()` (cards; `ReportMetric::lead` is the big one), `charts()` (`ReportChart`; `overTime()` charts also go into the files), `breakdowns()` (grouped tables), `summary()` (profit and loss or account block), `views()` (tabs over the list), `subject()` (the product).
- Figures: `app/Reports/Figures/` — `SalesFigures` (accounted orders, cost = goods + order costs + reseller commission and team leader's share; a paid reseller withdrawal is not an expense again, `App\Support\ResellerPayoutExpenses`), `ProfitStatement`, `ProductFigures`, `PurchaseFigures` (stages draft / in China / on the way / received / cancelled), `StockFigures`, `PeriodBuckets`, `SalesCharts`. Shared helpers: `DatePresets`, `ReportLayout`, `ReportLinks`, `ReportFormatter`; divisions and districts from the delivery address in `app/Support/DivisionResolver.php`.
- Charts on screen: `app/Livewire/Reports/ReportChartWidget.php`. Product report entry points: `app/Filament/Resources/Products/Support/ProductReportAction.php` (Products list and product view).
- On the product page itself: `app/Filament/Resources/Products/Widgets/ProductReportPanel.php` draws the Product report (all time by default) with `app/Reports/ReportSections.php` (cards and grouped tables, shared with the Reports page); latest orders, purchases and pieces coming come from `app/Reports/Figures/ProductHistory.php`. Tests: `ProductPageReportTest`.
- Who sees what: cost and profit need `inventory.view_cost_price`; the product profit report needs it to open; purchasing and supplier reports need `purchasing.view`; export buttons need `reports.export`. The export routes use `SetAdminLocale`, so files follow the panel language.
- Tests: `ReportsTest`, `BusinessSummaryReportTest`, `ProductReportTest`, `PurchaseReportTest`, `StockMoneyReportsTest`, `ReportLabelsTest` (column and card names must be unique: the totals are keyed by name).

## Reports page pilot (2026-11-17)

- `app/Filament/Pages/Reports.php` adds the `zz-reports-page` page class; the existing `resources/views/filament/pages/reports.blade.php` KPI grid uses `reports-kpis` and keeps no page-local CSS.
- Phone KPI/table styling is in `resources/css/filament/admin/theme.css`; the report table scrolls horizontally instead of clipping.
- Report definitions, queries, date presets, totals, exports and permissions are unchanged.


## Customer Payments pilot (2026-11-18)

- `app/Filament/Resources/CustomerPayments/Tables/CustomerPaymentsTable.php` — compact customer payment rows, phone card, View/Edit actions.
- `app/Filament/Resources/CustomerPayments/Schemas/CustomerPaymentInfolist.php` and `resources/views/filament/customer-payments/*.blade.php` — identity/facts/details view.
- `CustomerPaymentForm` open cards; `ListCustomerPayments`/`TrashedCustomerPayments` shared list layer. Balance/ledger rules and test-payment deletion remain unchanged.


## Supplier Payments pilot (2026-11-18)

- `app/Filament/Resources/SupplierPayments/Tables/SupplierPaymentsTable.php` — compact supplier payment rows, phone card, View/Edit actions.
- `app/Filament/Resources/SupplierPayments/Schemas/SupplierPaymentInfolist.php` and `resources/views/filament/supplier-payments/*.blade.php` — identity/facts/details view.
- `SupplierPaymentForm` open cards; `ListSupplierPayments`/`TrashedSupplierPayments` shared list layer. Balance/ledger rules, supplier-account advances and test-payment deletion remain unchanged.
