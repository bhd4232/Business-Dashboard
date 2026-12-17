# Investments & IMS v2
> Last checked: 2026-12-17, branch `claude/gifted-galileo-ml8kz8` (investor WhatsApp number: migration `2026_12_17_100000_add_whatsapp_number_to_investors`, `Investor::$fillable`, InvestorResource form + view page, `OfficeRecordsController` investor detail and `OfficeInvestorManageController` add-investor take `whatsapp_number`)
> Last checked: 2026-12-17, branch `feature/investor-lifetime-invested-fix` (`Investor::totalInvestedLifetime()` counts group money once + scope `withLifetimeInvested()`; `InvestorPortalService::capitalAtWorkOf()`)
> Last checked: 2026-12-17, branch `claude/gifted-galileo-ml8kz8` (office Feed post page: `OfficeOutreachController::feedPost` / `feedImage` / `feedCommentHide`, routes `office/feed/{company}/{id}`, `office/feed/{company}/images/{image}` (`api.mobile.office.feed.image`), `office/feed/{company}/comments/{comment}/hide`; app `ui/pages/FeedPostScreen.kt`, route `feed/{company}/{id}`; app pages drawn through `ui/StableScreen.kt` so `Loadable` finds its cache again; sample sign-in hidden behind `data/AgentSample.kt`)
> Last checked: 2026-12-15, branch `claude/epic-ride-jtp6jm` (IMS app made multiplatform: code moved from `ims-app/app/src/main/java` to `ims-app/shared/src/commonMain`, Android-only parts in `shared/src/androidMain`, the web (iPhone) app in `shared/src/wasmJsMain`; no server change)
> Last checked: 2026-12-14, branch `claude/determined-mendel-5pelci` (app sign-in: named limiter `app-sign-in`, `device_token` in the login reply, `X-App-Install`; test `InvestorAppSignInTest`)
> Last checked: 2026-12-13, branch `feature/ims-app-ceo-028-034` (live test fixes: `OfficeController` `POST office/notifications/{notification}/read` and `POST office/notifications/read-all`, plain title for `deployment-error` alerts (`notificationText()`); `OfficeGroupsController` timeline bars carry `code` / `invested` / `company_contribution` / `target` (`projectMoney()`, invested sum eager-loaded); `OfficeWarehouseController` home adds `out_of_stock_count` / `running_low_count`; tests `MobileAppApiTest`, `MobileAppOfficeGroupsTest`, `MobileAppWarehouseTest`)
> Last checked: 2026-12-13, branch `claude/blissful-wright-4c4jy0` (portal sign-in follows a phone edited on the investor / partner record: `InvestorPortalAccountService::followPhoneChange()`)
> Last checked: 2026-12-13, branch `claude/blissful-wright-4c4jy0` (app confirm page: `OfficeSettleController::confirmDraft`, share with report, preview lines; `ProfitShareReportService::save()`; settlement confirm opens the profit share report: `Filament\Resources\InvestmentProjects\ProfitReportForm`, `ProjectProfitShareService::confirmDraftFromReport()`; portal sign-in follows a phone edited on the investor / partner record: `InvestorPortalAccountService::followPhoneChange()`)
> Last checked: 2026-12-12, branch `feature/ims-app-manager-portal` (app Manager portal M5: `Api\MobileApp\OfficeTradeSetupController` — Bring in old data and Business profile (letterhead included) under `office/trade/*`; app `ui/manager/ManagerSetupScreens.kt`; every Menu tile live. M4: `Api\MobileApp\OfficeTradeMoneyController` — accounts, cash book, balance sheet, reports under `office/trade/*`; `TradeMoneyAccountService`, `TradeReportFileService`; app `ui/manager/ManagerMoneyScreens.kt`, `ManagerReportScreens.kt`. M3: `Api\MobileApp\OfficeTradeImportController` — imports (Goods in + journey), LC files, landed cost, serials under `office/trade/*`; `OfficeWarehouseController` now calls `ImportJourneyActions` / `LcFileActions`; app `ui/manager/ManagerImportScreens.kt`, `ManagerLcScreens.kt`)
> Last checked: 2026-12-11, branch `feature/ims-app-manager-portal` (app Manager portal M2: `Api\MobileApp\OfficeTradeSalesController` — challans, dues, stock under `office/trade/*`; app `ui/manager/ManagerKit.kt`, `ManagerSalesScreens.kt`, `ManagerDuesStockScreens.kt`)
> Last checked: 2026-12-11, branch `feature/ims-app-manager-portal` (app Manager portal M1: `MobileAppStaffAccess::isManager()/portalFor()/signInCompaniesFor()`, `portal` in the sign-in payload, `AuthenticateMobileApp` keeps a manager inside `office/trade/*`, `Api\MobileApp\OfficeTradeController::home` + `Concerns\OpensTradeCompany`, route `office/trade/home`; app `ui/manager/ManagerScreens.kt`)
> Last checked: 2026-12-11, branch `feature/ims-app-settle-from-phone` (app settles finished projects: `Api\MobileApp\OfficeSettleController` — routes `office/settle`, `office/settle/{company}/{id}/report` (+ `/preview`), `/share`, `office/settle/{company}/many`; `ProposalService::tellStaff()` also pushes through `MobileAppPushService`, route `proposals`), before it 2026-12-10 (c), branch `feature/ims-mobile-app` (investor app API: home `next_settlement`; projects `key` / `my_capital` / `my_profit` (`InvestorPortfolio::projects()` adds `my_capital`); statement and payouts `project_key`; project figures `investor_pool` / `my_capital_percent` (`InvestorProjectSummary` adds `capital_base`); request payout labels formatted with `ImsNumbers::money`)
> Last checked: 2026-12-10 (b), branch `feature/ims-mobile-app` (`OwnerTodo::items()` lines carry `oldest_at`; app office home returns `health` (traffic light per area + alerts) and `sales_today`; office notifications return `target` from `viewData.app_target` set by the digest, late-shipment, proposal and courier senders; investor detail returns masked `payout_accounts`)
> Last checked: 2026-12-10 (app Warehouse Command Center completion on `feature/ims-app-warehouse`: `OfficeWarehouseController` company row & `?company_id=` filtering, purchase create, step logistics update, LC create/update/scan upload via `LcFileAttachment` + `LcFileService::save()`; `WarehouseScreens.kt`), also 2026-12-10 (app investor look rebuilt to the owner's image: `ui/investor/FinCharts.kt` new, route `investor-analytics`), before it 2026-12-10 (app mailbox: `ui/pages/MailRich.kt` rich text + files; `OfficeEmailSmsController::attachment/setNotify`, routes `office/email/attachments/...` and `office/email/mailboxes/.../notify`), before it 2026-12-09 (app investor look merged with the Staff look: `ims-app/.../ui/investor/` — `FinLook.kt` switch read by the shared pieces via `LocalFinLook`, like `LocalStaffLook`), before it 2026-12-09 (IMS Android app: investor screens moved to `ims-app/.../ui/investor/`; API `/api/v1/app/*`: `MobileAppToken` / table `mobile_app_tokens`, `AuthenticateMobileApp`, `Api\MobileApp\{Auth,Code,Office,OfficeRecords,Investor,Profile}Controller`, `InvestorBusinessSwitchService::usableCompanyFor(), before it 2026-12-09 (app Staff look: `ims-app/.../ui/staff/` — `StaffKit`, `StaffLook` switch read by the shared pieces via `LocalStaffLook`, Staff-only pages), before it 2026-12-08 (app has a CEO e-mail inbox: `ims-app/.../ui/pages/EmailInboxScreens.kt` on `OfficeEmailSmsController`, thread rows carry `mailbox_id`), before it 2026-12-08 (app reads investor groups: `Api\MobileApp\OfficeGroupsController::groups/group`), before it 2026-12-08 (app adds company investors, nominees and projects: `OfficeInvestorManageController::store/nominees/storeProject`), before it 2026-12-08 (IMS Android app API `/api/v1/app/*`: `MobileAppToken` / table `mobile_app_tokens`, `AuthenticateMobileApp`, `Api\MobileApp\{Auth,Code,Office,OfficeRecords,OfficeReview,OfficeProposalSupport,OfficeMoneyOut,Investor,Profile}Controller`, `InvestorBusinessSwitchService::usableCompanyFor()`; app code in `ims-app/`, docs in `docs/mobile-app/` — see "IMS Android app" below)
> Last checked: 2026-11-28 (investor import reads bank columns: `investor_drafts.bank_*`, `InvestorDraft::bankIssues()`, `InvestorImportService` makes an approved account on confirm through `InvestorBankAccountService::addImported()`; company investors: `investors.investor_type`, `trade_licence_number`, `tin_number`, `representative_*`, `Investor::checkCompanyDetails()`, `nomineeList()`; joint investors: `investments.co_investor_id` / `investor_group_members.co_investor_id`, `Investment::coInvestor()`/`checkJointInvestor()`; several nominees on the investor form via `NomineeService`), before it 2026-11-21 (Investment record View, Security Instruments and Deed Witnesses use compact cards; no model, workflow, permission or money rule changed)
> Last checked: 2026-12-17, branch `claude/beautiful-wright-8nw87u` merged with main (settlement: `ProjectProfitShareService::calculate()` / `canCalculate()` next to `confirmDraftFromReport()`, `SettlementService::discardUnpaid()` / `lastVoided()` / `restoreVoided()`, project actions `calculateAccount` / `publishAccount` / `restoreSettlement`; payout elections `keep` / `partial_keep` elections `keep` / `partial_keep`: `CycleElectionService::recordKeep()`, `InvestorGroupMember::keptProfit()`, `SettlementPayout::payableAmount()`), before it 2026-11-28 (investor import reads bank columns: `investor_drafts.bank_*`, `InvestorDraft::bankIssues()`, `InvestorImportService` makes an approved account on confirm through `InvestorBankAccountService::addImported()`; company investors: `investors.investor_type`, `trade_licence_number`, `tin_number`, `representative_*`, `Investor::checkCompanyDetails()`, `nomineeList()`; joint investors: `investments.co_investor_id` / `investor_group_members.co_investor_id`, `Investment::coInvestor()`/`checkJointInvestor()`; several nominees on the investor form via `NomineeService`), before it 2026-11-21 (Investment record View, Security Instruments and Deed Witnesses use compact cards; no model, workflow, permission or money rule changed)
> Last checked: 2026-11-21, branch `feature/erp-pages-pilot` (Portal Agreements and Exchange Rates list/forms/Trash now use compact cards; before it 2026-11-20 Investor Portal Settings, Payout Batches, Investor Requests, Investor Drafts and Channel Partners use compact cards; no model, service, route or permission changes). Before it 2026-11-07, branch `claude/upbeat-franklin-hy6fhr` (T8: exchange rates are soft-deleted — migration `2026_11_07_110000_add_soft_deletes_to_exchange_rates_table`, Trash page `TrashedExchangeRates`; `ExchangeRate::rateOn()` ignores rows in Trash); before it (T6d: investment projects, investments, milestones, cost items, documents, security instruments, witnesses, group members, drafts and reports are soft-deleted — migration `2026_11_07_100000_add_soft_deletes_to_ims_tables`; Trash pages `TrashedInvestmentProjects`, `TrashedInvestorDrafts`, `TrashedProjectReports`; the seven relation managers use `HasTrashView`); before it 2026-11-06 (T6: `LinkedRecordsGuard` refuses to delete an investment project that has money, costs, a settlement, a report, an update or a request, and an investment booked by a voucher or in a settled project; see `accounts-finance.md`); before it: 2026-11-06 (T7a: draft agreement templates are soft-deleted); before it: 2026-11-01, branch `claude/upbeat-franklin-hy6fhr` (Office Feed got a Trash page); before it 2026-10-25, claude/focused-davinci-ltfifx (group backfill renames the project to its group code; `investments:undo-backfill-groups` takes a backfilled group out again); before it 2026-10-24, feature/ims-fund-source-accounts (fund-source pickers list Finance money accounts via `FundSourceSelect`)

> Last checked: 2026-11-25 (`ProjectProfitReport` + `ProfitShareReportService`: hand-typed profit share report, per-investor report, settle from report; `project_profit_reports` table), before it 2026-11-24 (`EmergencyWithdrawalService`, `investors.emergency_withdrawal_allowed`; `GroupPendingSettlementService`: pending drafts for old cycles; `GroupDepositCorrectionService`; Investors list group filter), before it 2026-11-23 (`ProjectProfitShareService`: one-click profit share), before it 2026-11-07, branch `claude/upbeat-franklin-hy6fhr` (T8: exchange rates are soft-deleted — migration `2026_11_07_110000_add_soft_deletes_to_exchange_rates_table`, Trash page `TrashedExchangeRates`; `ExchangeRate::rateOn()` ignores rows in Trash); before it (T6d: investment projects, investments, milestones, cost items, documents, security instruments, witnesses, group members, drafts and reports are soft-deleted — migration `2026_11_07_100000_add_soft_deletes_to_ims_tables`; Trash pages `TrashedInvestmentProjects`, `TrashedInvestorDrafts`, `TrashedProjectReports`; the seven relation managers use `HasTrashView`); before it 2026-11-06 (T6: `LinkedRecordsGuard` refuses to delete an investment project that has money, costs, a settlement, a report, an update or a request, and an investment booked by a voucher or in a settled project; see `accounts-finance.md`); before it: 2026-11-06 (T7a: draft agreement templates are soft-deleted); before it: 2026-11-01, branch `claude/upbeat-franklin-hy6fhr` (Office Feed got a Trash page); before it 2026-10-25, claude/focused-davinci-ltfifx (group backfill renames the project to its group code; `investments:undo-backfill-groups` takes a backfilled group out again); before it 2026-10-24, feature/ims-fund-source-accounts (fund-source pickers list Finance money accounts via `FundSourceSelect`)

## What it does
The Investments & IMS v2 module manages Islamic Mudarabah investment partnerships, syndicated investor pools, commercial project funding, and comprehensive investor relations. Built natively into the application following the retirement of the legacy external IMS, it provides two dedicated Filament 5 panels: the IMS Office back-office panel (`/office`) for investment managers, and the Investor Portal (`/investor`) for self-service investor access. It automates investor onboarding with NID OCR verification, digital agreement acceptance, syndicated investor group lifecycles, and automated daily profit proposals. Additionally, it features an investor transparency feed, scheduled monthly statement generation, capital return queues, bank statement reconciliation, and channel partner commission settlements.

## Where to start
- `app/Providers/Filament/ImsOfficePanelProvider.php` — Panel configuration for the `/office` IMS back-office (ID: `office`).
- `app/Providers/Filament/InvestorPanelProvider.php` — Panel configuration for the `/investor` investor self-service portal (ID: `investor`).
- `app/Ims/Capital/CapitalCalculator.php` — Core financial engine calculating invested capital, group shares, and return balances.
- `app/Ims/Profit/ProposalService.php` — Generates automated daily profit allocation proposals from completed project sales.
- `app/Services/Investment/SettlementService.php` — Calculates project settlement figures according to Mudarabah profit-sharing ratios (PSR).
- `app/Filament/Ims/Office/Pages/Home.php` — IMS Office dashboard displaying daily money cards, maturing pools, and owner to-do tasks.
- `app/Filament/Investor/Pages/Dashboard.php` — Investor portal home screen detailing total active capital, earned returns, and project updates.
- `app/Ims/Kyc/NidOcr.php` — OCR parser extracting national ID numbers and biographical data from uploaded identity cards.

## Files

### Models
| Path | What it does |
| --- | --- |
| `app/Models/Investor.php` | Investor profile storing identity details, tax IDs, KYC status, and cumulative balances. A person or a company (`investor_type`; a company is identified by trade licence + TIN and acts through an authorised representative, validated in `checkCompanyDetails()`). |
| `app/Models/InvestmentProject.php` | Commercial import/trading project funded by investor capital. Soft-deleted (T6d): the project, its investments, milestones, cost items, documents, security instruments, witnesses, group members, drafts and reports all go to Trash first; Restore is guarded for costs (frozen), investments (settled) and group members (closed group). |
| `app/Models/Investment.php` | Individual capital placement record linking an investor to a project or syndicated group. Optional `co_investor_id`: a second (joint) investor, one amount and one payout to the main investor. |
| `app/Models/InvestorGroup.php` | Syndicated investment pool with predefined cycle duration, target capital, and status. |
| `app/Models/InvestorGroupMember.php` | Membership record tracking an investor's fractional ownership units in a group. |
| `app/Models/ProjectSettlement.php` | Financial settlement closing a project, calculating net profit and manager shares. |
| `app/Models/SettlementPayout.php` | Individual profit disbursement line allocated to an investor upon project settlement. |
| `app/Models/PayoutBatch.php` | Batch grouping of approved payouts for bulk bank transfer execution. |
| `app/Models/PayoutBatchItem.php` | Individual payout line item inside an approved payout batch. |
| `app/Models/ChannelPartner.php` | Marketing affiliate or partner referring investors in exchange for commission. |
| `app/Models/ChannelPartnerPayout.php` | Commission payment record disbursed to a channel partner. |
| `app/Models/AgreementTemplate.php` | Legal agreement contract template with dynamic placeholder tokens. A draft is soft-deleted (T7a, Trash page `TrashedAgreementTemplates`; its version number stays reserved); a published version can never be deleted. |
| `app/Models/AgreementAcceptance.php` | Audit record of an investor signing a digital agreement with timestamp and IP. |
| `app/Models/InvestorRequest.php` | Inquiries submitted by investors (capital withdrawal notices, reinvestment requests). |
| `app/Models/InvestorDraft.php` | Staged investor registration awaiting administrative review and KYC approval. |
| `app/Models/InvestorPortalAccount.php` | Authentication credentials for investors logging into `/investor`. |
| `app/Models/InvestorInvite.php` | Unique invitation tokens generated to invite new investors to the portal. |
| `app/Models/InvestorKycDocument.php` | Scanned NID cards, passports, and utility bills uploaded for identity verification. |
| `app/Models/InvestorNominee.php` | Registered beneficiary/nominee contact details and percentage allocations per investor (one to five; `Investor::nomineeList()` returns all, or the old single nominee). |
| `app/Models/InvestmentDocument.php` | Legal instruments, trade licenses, and certificates attached to projects. |
| `app/Models/InvestmentWithdrawalNotice.php` | Formal 30/60-day notice submitted by an investor to withdraw matured capital. |
| `app/Models/InvestmentWitness.php` | Witness records signed on physical or digital investment contracts. |

### Services & Domain Classes (`app/Ims/` & `app/Services/`)
| Path | What it does |
| --- | --- |
| `app/Ims/Capital/CapitalCalculator.php` | Calculates live investor capital balances, accrued profits, and deduction totals. |
| `app/Ims/Capital/CapitalReturnService.php` | Processes matured capital repayments and transfers back to investor bank accounts. |
| `app/Ims/Capital/GroupCapitalSync.php` | Keeps total pool balances synchronized as members join or withdraw capital. |
| `app/Ims/Capital/MaturityQueue.php` | Identifies investment groups reaching maturity dates and alerts management. |
| `app/Ims/Feed/FeedService.php` | Manages transparency newsfeed posts, photos, comments, and project progress updates. |
| `app/Ims/Files/ImsFiles.php` | Manages secure storage and access policies for private KYC and investment documents. |
| `app/Ims/Investments/MoneyConfirmationService.php` | Validates bank deposit proofs and confirms capital receipt into company accounts. |
| `app/Ims/Kyc/KycService.php` | Coordinates identity verification workflow and status transitions. |
| `app/Ims/Kyc/NidOcr.php` | OCR extraction engine parsing text from scanned Bangladeshi NID cards. |
| `app/Ims/Notifications/ImsNotifier.php` | Dispatches SMS, email, and portal alerts for profit credits and statements. |
| `app/Ims/Office/AllCompaniesFigures.php` | Plan 18 §3.3: the All companies page's figures, read company by company under its own context and added up per currency. |
| `app/Ims/Office/OfficeFigures.php` | Aggregates portfolio KPIs (total assets under management, payout obligations) for the office. |
| `app/Ims/Onboarding/InviteService.php` | Generates secure registration tokens and handles onboarding link acceptance. |
| `app/Ims/Profit/ProposalService.php` | Compiles daily profit distribution proposals from completed project sales. |
| `app/Ims/Profit/ProjectFinancials.php` | Analyzes project revenues against landed costs to determine gross profit margins. |
| `app/Ims/Reports/ImsPdf.php` | PDF generation wrapper for monthly investor account statements. |
| `app/Ims/Reports/ProjectReportService.php` | Generates comprehensive project performance and settlement PDF reports. |
| `app/Ims/Reports/StatementService.php` | Compiles monthly financial statements detailing capital, returns, and withdrawals. |
| `app/Ims/Settings/ImsSettings.php` | Value object containing company IMS preferences, domains, and notification toggles. |
| `app/Ims/Support/SupportService.php` | Handles customer support tickets and live chat between investors and managers. |
| `app/Ims/Transparency/ProjectUpdateService.php` | Publishes photographic updates and milestones for ongoing projects. |
| `app/Services/Investment/GroupDepositCorrectionService.php` | Removes a wrong deposit from a running group: Trash, and the money reversed by an opposite voucher. |
| `app/Services/Investment/ProjectProfitShareService.php` | One-click profit share: closes an ended project, settles by entered profit and confirms; `confirmDraftFromReport()` replaces a draft with one worked out from the (corrected) report and confirms it. |
| `app/Filament/Resources/InvestmentProjects/ProfitReportForm.php` | The profit share report form with live figures (gross, net, investors' share, rate per lakh, each investor's profit); used by Profit share report, Share profit with investors and Confirm Settlement. |
| `app/Services/Investment/SettlementService.php` | Calculates Mudarabah profit shares and executes project settlement disbursements. |
| `app/Services/Investment/InvestorGroupBackfillService.php` | Moves ungrouped projects into groups (one group per project, project renamed to its group code, old code kept in the audit log). |
| `app/Services/Investment/InvestorGroupBackfillUndoService.php` | The way back from the backfill: ungroups the project, keeps its investments, deletes the group and member copies, restores the old code; only for a group still in the backfill's state. |
| `app/Services/Investment/PayoutProofService.php` | Attaches banking transaction receipts to completed payout batches. |
| `app/Services/Investment/InvestmentWithdrawalService.php` | Coordinates formal capital withdrawal requests and ledger deductions. |
| `app/Services/Investment/InvestorImportService.php` | Reads investors (and, from the INV sheets, their investment and bank account) from Excel/CSV/pasted text into `InvestorDraft` rows; `confirm()` makes the investor, the investment and an approved payment account. |
| `app/Services/InvestorBankAccountService.php` | Investor / channel partner payment accounts: add, approve (default), reject, and `addImported()` for the import (approved, no duplicates, keeps an existing default). |
| `app/Services/InvestorPortalService.php` | General portal business service resolving company contexts and dashboards. |
| `app/Services/InvestorPortalAccountService.php` | Manages investor portal credentials, password updates, and phone changes (`followPhoneChange()`: a phone edited on the investor / partner record moves the sign-in to it; setting a password or inviting does the same). |
| `app/Services/ImsOfficeCompanies.php` | Plan 18 §3.1–3.2: which companies a staff member may open in the office (Super Admin / `ims.all_companies` = every company, else their own), the chosen company (session `ims_office_company_id`, link `?office_company=`), `mayEnter()` for `User::canAccessPanel('office')`. |
| `app/Services/InvestorPortfolio.php` | Plan 18 §4: one person's companies (same phone); projects, raising-money lists, statement, payouts, documents, requests and request choices from every company; home totals per currency; each read under its own company. |
| `app/Services/InvestorBusinessSwitchService.php` | One login, many businesses (plan 17 §5): the person's businesses by phone, central-host sign-in, switching (same session on the central host and on an IMS domain, one-time token between other business hosts). |
| `app/Services/AgreementService.php` | Injects investor and project variables into contract templates and generates PDFs. |

### Filament Panel Providers, Resources & Pages
| Path | What it does |
| --- | --- |
| `app/Providers/Filament/ImsOfficePanelProvider.php` | Panel configuration for the `/office` IMS back-office interface. |
| `app/Providers/Filament/InvestorPanelProvider.php` | Panel configuration for the `/investor` self-service portal. |
| `app/Filament/Clusters/Investments.php` | Admin panel cluster grouping core investment records. |
| `app/Filament/Resources/Investors/InvestorResource.php` | Admin resource for investor directory, capital balances, and KYC reviews. |
| `app/Filament/Resources/ChannelPartners/ChannelPartnerResource.php` | Admin resource for channel partners, their payment account, referral capital and commission records. |
| `app/Filament/Resources/InvestmentProjects/InvestmentProjectResource.php` | Admin resource for projects, cost sheets, linked purchases, and settlements. |
| `app/Filament/Resources/InvestmentRecords/InvestmentRecordResource.php` | Admin resource for individual capital placement contracts. |
| `app/Filament/Resources/InvestorGroups/InvestorGroupResource.php` | Admin resource for managing syndicated pools, cycles, and member lists. |
| `app/Filament/Forms/Components/FundSourceSelect.php` | Shared "fund source" picker for IMS forms and actions: lists the company's active Cash / Bank / Mobile Banking accounts and saves the picked account as its fund source (`FundSource::forAccount()`, made on first use). |
| `app/Filament/Resources/InvestorDrafts/InvestorDraftResource.php` | Admin queue for reviewing new investor applications. |
| `app/Filament/Resources/InvestorRequests/InvestorRequestResource.php` | Admin queue for capital withdrawal and reinvestment requests. |
| `app/Filament/Resources/ExchangeRates/ExchangeRateResource.php` | Admin daily USD/CNY rates, their create/edit forms and Trash. |
| `app/Filament/Resources/AgreementTemplates/AgreementTemplateResource.php` | Admin drafts and published portal agreements; publish, new version and draft-only Trash. |
| `app/Filament/Resources/PayoutBatches/PayoutBatchResource.php` | Admin queue for investor and channel-partner payout batches; create, approve, export and record paid. |
| `app/Filament/Ims/Office/Pages/Home.php` | IMS Office dashboard with daily KPIs, pending actions, and financial charts. |
| `app/Filament/Ims/Office/Pages/AllCompanies.php` | `/office/all-companies`: money, waiting items, companies, projects and new investors of every company the person may open; each line opens that company's own page. |
| `app/Filament/Ims/Office/Pages/ImsSettings.php` | Office configuration for automated schedules, notification rules, and statements. |
| `app/Filament/Pages/InvestorPortalSettings.php` | Admin settings for the investor portal, custom portal domain, IMS/central domains, SMS message pointer and portal account counts. |
| `app/Filament/Ims/Office/Pages/PendingMoney.php` | Reconciliation queue for incoming bank transfers awaiting verification. |
| `app/Filament/Ims/Office/Resources/CapitalReturns/CapitalReturnResource.php` | Queue for approving and disbursing matured capital repayments. |
| `app/Filament/Ims/Office/Resources/FeedPosts/FeedPostResource.php` | Content editor for publishing project updates to the investor feed. |
| `app/Filament/Ims/Office/Resources/FeedPosts/Pages/TrashedFeedPosts.php` | Trash page for deleted feed posts (restore or delete permanently; needs `ims.feed.write`). |
| `app/Filament/Ims/Office/Resources/ProjectReports/Pages/TrashedProjectReports.php` | Trash page for deleted draft project reports (needs `ims.updates.manage`; a published report is never deleted). |
| `app/Filament/Resources/InvestmentProjects/Pages/TrashedInvestmentProjects.php` | Trash page for deleted investment projects (needs `investments.manage`). |
| `app/Filament/Resources/InvestorDrafts/Pages/TrashedInvestorDrafts.php` | Trash page for discarded investor drafts (a confirmed draft or a rejected application is removed for good, not trashed). |
| `app/Filament/Ims/Office/Resources/InvestorInvites/InvestorInviteResource.php` | Manages generated invitation links and registration tracking. |
| `app/Filament/Ims/Office/Resources/KycReviews/KycReviewResource.php` | Identity verification review screen comparing OCR data with uploaded NID cards. |
| `app/Filament/Ims/Office/Resources/ProfitProposals/ProfitProposalResource.php` | Interface for reviewing and approving daily automated profit distribution proposals. |
| `app/Filament/Ims/Office/Resources/ProjectReports/ProjectReportResource.php` | Registry of compiled project financial reports and audit summaries. |
| `app/Filament/Ims/Office/Resources/ProjectUpdates/ProjectUpdateResource.php` | Manages project milestone notices and photos. |
| `app/Filament/Ims/Office/Resources/SupportThreads/SupportThreadResource.php` | Support ticket helpdesk for investor inquiries. |
| `app/Filament/Investor/Pages/Dashboard.php` | Investor portal homepage displaying portfolio overview and recent earnings. |
| `app/Filament/Investor/Pages/MyBusinesses.php` | "My businesses": one card per business where the person's phone has an active account, with totals (shown only with more than one). |
| `app/Filament/Investor/Pages/MyInvestments.php` | Detailed listing of active and completed investments and fractional group units. |
| `app/Filament/Investor/Pages/Payouts.php` | Payouts from every company the person invests in, with a Project filter (array table). |
| `app/Filament/Investor/Pages/Statement.php` | Statement lines from every company with a Project filter; monthly PDF downloads (open company). |
| `app/Filament/Investor/Pages/Agreements.php` | Digital archive of accepted investment agreements and legal contracts. |
| `app/Filament/Investor/Pages/Requests.php` | Requests from every company; a new request goes to the company of the chosen group / project / payout. |
| `app/Filament/Investor/Concerns/CombinedPortalTable.php` | Shared Project filter and paging for the portal's combined (array) tables. |
| `app/Filament/Investor/Pages/Profile.php` | Investor profile, bank account details, and nominee management. |

### Controllers & Middleware
| Path | What it does |
| --- | --- |
| `app/Http/Middleware/ResolveCompanyFromImsDomain.php` | Binds tenant company context from custom IMS office hostnames. |
| `app/Http/Middleware/ResolveCompanyFromInvestorPortalDomain.php` | Binds tenant company context from custom investor portal hostnames; on the central sign-in host it closes the context (`none()`). |
| `app/Http/Middleware/ResolveCompanyFromCentralInvestorSession.php` | On the central sign-in host, sets the company the person chose (kept in the session); sends business-only pages to sign-in. On an IMS domain, opens the chosen business only while the signed-in account belongs to it. |
| `app/Http/Middleware/ResolveImsOfficeCompany.php` | After the session starts on `/office`: opens the signed-in staff member's chosen company (`ImsOfficeCompanies::choose()`), or closes the context when they may open none. |
| `app/Http/Middleware/OpenLinkedInvestorBusiness.php` | Investor portal, after sign-in: `?business=<id>` switches to the person's own account in that company (`switchTo()`), then reopens the page without it. |
| `app/Http/Middleware/RedirectInvestmentsToImsOffice.php` | Redirects staff visiting legacy investment URLs to the modern `/office` panel. |
| `app/Http/Middleware/SetImsOfficeLocale.php` | Sets session locale (Bangla/English) for the IMS Office panel. |
| `app/Http/Middleware/SetInvestorPortalLocale.php` | Sets session locale (Bangla/English) for the Investor Portal. |
| `app/Http/Controllers/Ims/ImsOfficeFileController.php` | Securely serves bank statement imports and proof documents to office staff. |
| `app/Http/Controllers/Ims/ImsOfficeLocaleController.php` | Switches interface language between English and Bangla in the office panel. |
| `app/Http/Controllers/Ims/ImsPortalFileController.php` | Securely streams contract documents and project attachments to investors. |
| `app/Http/Controllers/Ims/ImsPortalStatementController.php` | Downloads official monthly investment account statement PDFs. |
| `app/Http/Controllers/InvestorPortal/InvestorPortalDocumentController.php` | Serves agreement PDFs and project prospectus files. |
| `app/Http/Controllers/InvestorPortal/InvestorPortalLocaleController.php` | Switches language preference in the investor portal. |
| `app/Http/Controllers/InvestorPortal/InvestorPortalReportController.php` | Generates on-demand portfolio summary reports for logged-in investors. |
| `app/Http/Controllers/InvestorPortal/InvestorPortalStaffEntryController.php` | Allows authorized staff to preview the portal as an investor. |
| `app/Http/Controllers/InvestorPortal/InvestorBusinessSwitchController.php` | Both ends of the portal's "Switch business" button: issues the token, then signs the person in on the other business's portal. |

### Console Commands & Schedule
| Path | What it does |
| --- | --- |
| `app/Console/Commands/AdvanceInvestorGroups.php` | Scheduled hourly job rolling over investment group cycle states. |
| `app/Console/Commands/BackfillInvestorGroups.php` | One-off CLI command to backfill legacy individual investments into groups (each project becomes P1 of its group and takes its code, e.g. `G2-P01`). |
| `app/Console/Commands/UndoBackfillInvestorGroups.php` | One-off CLI command (`investments:undo-backfill-groups`, dry-run first) that takes groups made by the backfill out again; refuses a group that has moved on. |
| `app/Console/Commands/Ims/MakeProfitProposals.php` | Scheduled daily job (07:00) drafting profit distribution proposals from sales. |
| `app/Console/Commands/Ims/SendMaturityReminders.php` | Scheduled daily job (08:00) sending capital maturity notices to investors. |
| `app/Console/Commands/Ims/SendMonthlyStatements.php` | Scheduled monthly job (1st of month at 09:00) dispatching account statements. |
| `app/Console/Commands/Ims/SendOwnerDigest.php` | Scheduled daily job (08:05) sending portfolio performance digest to owners. |
| `app/Console/Commands/Ims/WarnLateShipments.php` | Scheduled hourly job detecting delayed project cargo and alerting managers. |

### Views
| Path | What it does |
| --- | --- |
| `resources/views/ims/pdf/layout.blade.php` | Master print layout for IMS PDF documents with bilingual headers and footers. |
| `resources/views/ims/pdf/project-report.blade.php` | Printable PDF view for project settlement and financial audit reports. |
| `resources/views/ims/pdf/statement.blade.php` | Printable monthly investor statement layout. |
| `resources/css/filament/ims/theme.css` | The shared IMS theme of both panels; colours are tokens, `:root.dark` holds the dark values (light is the default). |
| `resources/views/filament/ims/office/mobile-nav.blade.php` | Office on phones/tablets: bottom tab bar (Home · Investors · + · To do · Menu) and its slide-up sheets, from `OfficeNavigation::mobile()`, guarded by `ModuleGuard`. |
| `resources/views/filament/ims/office/company-picker.blade.php` | The office's company picker: a dropdown in the top bar, a list at the top of the menu drawer on small phones. |
| `resources/views/filament/ims/auth-hero.blade.php` | Green welcome panel with three steps beside the IMS sign-in forms. |
| `resources/views/filament/ims/theme-toggle.blade.php` | Light / dark button (top bar and sign-in page), via Filament's theme store. |
| `resources/views/filament/ims/auth-tools.blade.php` | Theme + language switches above the sign-in forms. |
| `resources/views/investments/reports/investor-payout.blade.php` | Printable disbursement slip for investor profit payouts. |
| `resources/views/investments/reports/project-register.blade.php` | Formal project capital register and legal participant schedule. |

### Migrations (name pattern only)
- Find a table's migrations by searching `database/migrations/` for the table name: several tables are created together in one migration, so the file name does not always match the table.
- `database/migrations/*create_channel_partners_table.php`
- `database/migrations/*create_investor_requests_table.php`
- `database/migrations/*create_investor_drafts_table.php`

### Tests
| Path | What it does |
| --- | --- |
| `tests/Feature/Ims/CapitalTest.php` | Tests capital calculation, group sync, and return queue workflows. |
| `tests/Feature/Ims/DomainRoutingTest.php` | Tests host detection, `Company::forImsHost`, and portal host restrictions. |
| `tests/Feature/Ims/KycTest.php` | Tests NID OCR extraction, document upload, and staff review decisions. |
| `tests/Feature/Ims/OfficeHomeTest.php` | Tests IMS Office dashboard KPI calculations and todo list items. |
| `tests/Feature/Ims/OnboardingTest.php` | Tests invite token generation, OTP verification, and registration. |
| `tests/Feature/Ims/ProposalsAndJobsTest.php` | Tests daily automated profit proposal creation and scheduled jobs. |
| `tests/Feature/Ims/TransparencyTest.php` | Tests project update feed posts, comments, and investor notifications. |
| `tests/Feature/Ims/AllCompaniesImsTest.php` | Plan 18 A + B: every company on the group IMS domain, links carrying their company, the office picker and who may open which company. |
| `tests/Feature/InvestorGroupBackfillUndoTest.php` | Tests the backfill's project-code rename and the undo (clean undo, real group left alone, moved-on groups refused, empty group only on request, command, company isolation). |
| `tests/Feature/InvestorGroupCycleTest.php` | Tests group lifecycle progression (collecting, running, maturing, settled). |
| `tests/Feature/InvestorBusinessSwitchTest.php` | Tests the business switcher: who is offered, the one-time token, staff preview and disabled accounts. |
| `tests/Feature/InvestorPortalTest.php` | Tests investor portal authentication, dashboard metrics, and statement downloads. |

## Routes and panels
- **Panels**:
  - `office` panel: URL prefix `office`, provider: `App\Providers\Filament\ImsOfficePanelProvider`, panel ID `office`. Dedicated investment back-office.
  - `investor` portal panel: URL prefix `investor`, provider: `App\Providers\Filament\InvestorPanelProvider`, panel ID `investor`. Investor self-service portal.
  - `admin` panel: Investments Cluster (`admin/investments/*`).
- **HTTP Routes**:
  - `GET|HEAD office/files/kyc/{document}` (name `filament.office.files.kyc`) -> `App\Http\Controllers\Ims\ImsOfficeFileController@kyc`
  - `GET|HEAD office/files/feed-images/{image}` (name `filament.office.files.feed-image`) -> `App\Http\Controllers\Ims\ImsOfficeFileController@feedImage`
  - `GET|HEAD office/files/update-photos/{photo}` (name `filament.office.files.update-photo`) -> `App\Http\Controllers\Ims\ImsOfficeFileController@updatePhoto`
  - `GET|HEAD office/files/capital-returns/{return}/proof` (name `filament.office.files.capital-return-proof`) -> `App\Http\Controllers\Ims\ImsOfficeFileController@capitalReturnProof`
  - `GET|HEAD office/files/project-reports/{report}/pdf` (name `filament.office.files.project-report`) -> `App\Http\Controllers\Ims\ImsOfficeFileController@projectReport`
  - `GET|HEAD office/files/projects/{project}/register` (name `filament.office.files.investments.reports.project-register`) -> `App\Http\Controllers\Admin\InvestmentReportController@projectRegister`
  - `GET|HEAD office/files/settlement-payouts/{payout}/report` (name `filament.office.files.investments.reports.investor-payout`) -> `App\Http\Controllers\Admin\InvestmentReportController@investorPayout`
  - `GET|HEAD office/language/{locale}` (name `filament.office.language`) -> `App\Http\Controllers\Ims\ImsOfficeLocaleController`
  - `GET|HEAD investor/ims/kyc/{document}` (name `filament.investor.ims.kyc`) -> `App\Http\Controllers\Ims\ImsPortalFileController@kyc`
  - `GET|HEAD investor/ims/feed-images/{image}` (name `filament.investor.ims.feed-image`) -> `App\Http\Controllers\Ims\ImsPortalFileController@feedImage`
  - `GET|HEAD investor/ims/update-photos/{photo}` (name `filament.investor.ims.update-photo`) -> `App\Http\Controllers\Ims\ImsPortalFileController@updatePhoto`
  - `GET|HEAD investor/ims/project-reports/{report}/pdf` (name `filament.investor.ims.project-report`) -> `App\Http\Controllers\Ims\ImsPortalFileController@projectReport`
  - `GET|HEAD investor/ims/statements/{period}/pdf` (name `filament.investor.ims.statement-pdf`) -> `App\Http\Controllers\Ims\ImsPortalStatementController@pdf`
  - `GET|HEAD investor/documents/{document}/download` (name `filament.investor.documents.download`) -> `App\Http\Controllers\InvestorPortal\InvestorPortalDocumentController`
  - `POST investor/switch-business/{company}` (name `filament.investor.switch-business`) -> `App\Http\Controllers\InvestorPortal\InvestorBusinessSwitchController@switch`
  - `GET|HEAD investor/business-entry/{token}` (name `filament.investor.business-entry`) -> `App\Http\Controllers\InvestorPortal\InvestorBusinessSwitchController@enter`
  - `GET|HEAD investor/payouts/{payout}/report` (name `filament.investor.reports.payout`) -> `App\Http\Controllers\InvestorPortal\InvestorPortalReportController@payout`
  - `GET|HEAD admin/investor-portal/investors/{investor}/open` (name `investor-portal.open-investor`) -> `App\Http\Controllers\Admin\InvestorPortalOpenController@investor`
  - `GET|HEAD admin/investor-portal/channel-partners/{partner}/open` (name `investor-portal.open-partner`) -> `App\Http\Controllers\Admin\InvestorPortalOpenController@partner`

## Data
- `investors`: Primary investor records. Key columns: `id`, `company_id`, `name`, `display_name`, `guardian_name`, `phone`, `whatsapp_number` (2026-12-17, optional), `email`, `address`, `nid_number`, `date_of_birth`, `channel_partner_id`, `is_channel_partner`, `nominee_name`, `nominee_nid_or_passport`, `nominee_phone`, `nominee_relation`, `nominee_address`, `investor_type` (`individual`/`company`), `trade_licence_number`, `tin_number`, `representative_name`, `representative_designation`, `representative_nid` (encrypted), `representative_phone`, `stamp_number`, `cheque_number`, `kyc_status`, `kyc_submitted_at`, `kyc_reviewed_at`, `kyc_reviewed_by`, `kyc_note`, `created_at`, `updated_at`.
- `investment_projects`: Commercial investment projects. Key columns: `id`, `company_id`, `project_code`, `name`, `description`, `deal_reference`, `purchase_id`, `group_id`, `duration_type` (`2_month`, `6_month`, `12_month`, `custom_days`), `trade_cycle_days`, `start_date`, `end_date`, `target_amount`, `investor_share_percent`, `channel_partner_share_percent`, `company_share_percent`, `status` (`open`, `running`, `closed`, `settled`), `receiving_fund_source_id`, `payout_fund_source_id`, `company_contribution_amount`, `company_contribution_note`, `investment_opens_at`, `investment_closes_at`, `created_at`, `updated_at`.
- `investor_groups`: Syndicated investor pools. Key columns: `id`, `company_id`, `group_code`, `name`, `status`, `opened_on`, `running_since`, `closed_on`, `close_reason`, `cycle_months`, `auto_cycle`, `investor_share_percent`, `channel_partner_share_percent`, `company_share_percent`, `receiving_fund_source_id`, `payout_fund_source_id`, `notes`, `created_by`, `created_at`, `updated_at`.
- `investor_group_members`: Pool units. Key columns: `id`, `company_id`, `group_id`, `investor_id`, `amount`, `invested_at`, `payment_method`, `payment_reference`, `received_by`, `voucher_id`, `status`, `withdrawn_at`, `withdrawal_voucher_id`, `withdrawal_note`, `notes`, `paperwork`, `created_at`, `updated_at`.
- `investments`: Direct investment contracts. Key columns: `id`, `company_id`, `project_id`, `investor_id`, `amount`, `payment_method` (`cash`, `bkash`, `bank`, `other`), `payment_reference`, `invested_at`, `received_by`, `override_reason`, `voucher_id`, `status`, `withdrawn_at`, `withdrawal_voucher_id`, `withdrawal_note`, `group_member_id`, `created_at`, `updated_at`.
- `project_settlements`: Settlement calculations. Key columns: `id`, `company_id`, `project_id`, `total_revenue`, `total_cost`, `net_profit`, `investor_pool_amount`, `channel_partner_amount`, `company_net_amount`, `annualized_return_percent`, `status` (`confirmed`, `paid_out`), `settled_by`, `settled_at`, `rate_per_lac`, `outcome`, `loss_reason`, `basis`, `investor_loss_percent`, `locked_at`, `created_at`, `updated_at`.
- `payout_batches`: Grouped disbursements. Key columns: `id`, `company_id`, `batch_number`, `kind`, `status`, `payout_date`, `fund_source_id`, `file_format`, `total_amount`, `item_count`, `created_by`, `approved_by`, `approved_at`, `exported_at`, `export_path`, `export_sha256`, `bank_reference`, `completed_by`, `completed_at`, `cancelled_by`, `cancelled_at`, `cancel_reason`, `voucher_id`, `notes`, `created_at`, `updated_at`.

## Rules that matter
- **Native IMS Architecture & Legacy API Decommission**: The legacy external IMS data-sync API (`/api/v1/sync/*`) was permanently retired on 2026-10-19. IMS v2 is fully implemented within this monolithic repository on the shared PostgreSQL/MySQL database across the `/office` and `/investor` panels. Legacy sync routes return 404. Documented in `IMS-V2/PLAN.md` and `routes/api.php`.
- **Domain-Based Multi-Company Routing**: IMS domains are configured per tenant on `companies.ims_domain`. `ResolveCompanyFromImsDomain` resolves tenant context using `Company::forImsHost`. `RestrictPortalHosts` prevents access to storefront/admin URLs from IMS domains and vice versa. Enforced by `app/Http/Middleware/ResolveCompanyFromImsDomain.php` and `app/Http/Middleware/RestrictPortalHosts.php`.
- **Central investor sign-in host (one login, many businesses)**: `app_settings.ims_central_domain` (`Company::imsCentralHost()`, set in Investor Portal Settings) serves only `/investor`, for every company. The company comes from the session (`InvestorBusinessSwitchService::SESSION_KEY`), never from the host; with none chosen, `CompanyContext` is `none()`. The same phone with an active account in several businesses is one person. Enforced by `ResolveCompanyFromCentralInvestorSession`, `RestrictPortalHosts` and `InvestorPortalAccount::canAccessPanel()`.
- **Every company on the one IMS domain (plan 18)**: `Company::imsHost()` is the company's own IMS domain, else the group's (`Company::groupImsCompany()`: active, IMS on, domain set, lowest id), so `imsIsLive()` is true for every active company once one company runs IMS. Links to a company's own investor pages carry `?business=<id>` (`investorLinkUrl()`), office links `?office_company=<id>` (`imsOfficeUrl()`). Enforced by `app/Models/Company.php`, `InvestorBusinessSwitchService::linkCompany()` and `ResolveCompanyFromCentralInvestorSession`.
- **Office Panel Permission Gate**: Staff need `ims.office.access`; the office opens the company they chose, re-checked on every request: Super Admins and roles with `ims.all_companies` ("office admin") open every active company, others only the companies they work for. Enforced by `ImsOfficeCompanies`, `ResolveImsOfficeCompany` and `User::canAccessPanel()`.
- **Automated Profit Proposal Rules**: Scheduled job `ims:profit-proposals` runs daily at 07:00, evaluating completed order revenues against purchase landed costs to generate draft profit allocations. It uses idempotent database locks to guarantee proposals are never generated twice for the same sales period. Enforced by `bootstrap/app.php` and `app/Console/Commands/Ims/MakeProfitProposals.php`.
- **Mudarabah Shariah Principles & Ledger Invariant**: Capital placement and profit sharing strictly follow Islamic Mudarabah contracts based on the defined PSR (Profit Sharing Ratio). Capital investments and profit payouts represent balance sheet fund reallocations; per accounting rules, they NEVER generate `Expense` records. Enforced by `app/Services/Investment/SettlementService.php` and `app/Services/VoucherService.php`.
- **Identity OCR Verification Before Active Status**: Uploaded NID cards are parsed via `NidOcr` for national ID and date-of-birth extraction. An investor cannot place capital or enter investment pools until an authorized manager manually reviews and approves their KYC status via `KycReviewResource`. Enforced by `app/Ims/Kyc/NidOcr.php` and `app/Filament/Ims/Office/Resources/KycReviews/KycReviewResource.php`.

## Links to other modules
- **core-platform.md**: Multi-tenant isolation is enforced via `BelongsToCompany`, and panel permissions are defined in `User::canAccessPanel`.
- **catalog-inventory.md**: Investment projects link to import purchase consignments in `Purchase` via `LinkedPurchasesRelationManager`.
- **sales-orders-couriers.md**: Daily profit proposals generated by `ProposalService` calculate returns from completed sales orders.
- **accounts-finance.md**: Capital contributions and approved payout batches generate vouchers and update account balances via `VoucherLinkedPayoutsService`.
- **crm-messaging.md**: Investor SMS reminders and monthly statement alerts dispatch through `SmsTemplateService` and `ImsNotifier`.

## Related docs
- `IMS-V2/PLAN.md` — Strategic roadmap for IMS v2 architecture, panels, and migrations.
- `IMS-V2/TRD.md` — Technical Requirements Document detailing database schemas and scheduled jobs.
- `IMS-V2/ROLES.md` — Role and permission hierarchy for the IMS Office panel.
- `01_INVESTOR_MUDARABAH_MODULE_PLAN.md` — Islamic Mudarabah investment structure, PSR rules, and settlement logic.
- `15_INVESTOR_PORTAL_IMPLEMENTATION_PLAN.md` — Implementation specifications for the investor portal.
- `16_INVESTOR_GROUPS_PLAN.md` — Syndicated investor group cycles and group rollover mechanics.
- `docs/IMS-MAJOR-SYSTEMS-VERIFIED.md` — Verification test report of all core IMS systems.
- `docs/api/ims-sync-api.md` — Historical documentation of the retired v1 sync API.


## Investment Projects pilot (2026-11-17)

- `app/Filament/Resources/InvestmentProjects/InvestmentProjectResource.php` — compact project list and translated record labels; View/Edit actions.
- `app/Filament/Resources/InvestmentProjects/Schemas/InvestmentProjectInfolist.php` and `resources/views/filament/investment-projects/{view-head,view-facts,view-warning,view-details}.blade.php` — project identity/facts, capital-gap warning and details.
- `resources/views/filament/investment-projects/relation-*.blade.php` and ViewColumns in the five relation managers — compact phone cards while keeping the existing relation workflows.
- Create/edit sticky form and `TrashedInvestmentProjects` shared list layer. No migration; settlement, permissions and project calculations unchanged.


## Investors pilot (2026-11-17)

- `app/Filament/Resources/Investors/InvestorResource.php` — compact investor list, project picker retained, View/Edit actions.
- `app/Filament/Resources/Investors/Schemas/InvestorInfolist.php` and `resources/views/filament/investors/{view-head,view-facts,view-details}.blade.php` — identity/facts/details view with paper-copy checklist.
- `resources/views/filament/investors/relation-*.blade.php` and ViewColumns in the investor relation managers — compact phone cards; shared Documents cards.
- Create/edit sticky forms; no Trash page. Portal actions, filters, paper-copy storage and permissions unchanged.


## Investor Groups pilot (2026-11-17)

- `app/Filament/Resources/InvestorGroups/InvestorGroupResource.php` — compact group list, status/amount/member facts, View/Edit actions.
- `app/Filament/Resources/InvestorGroups/Schemas/InvestorGroupInfolist.php` and `resources/views/filament/investor-groups/{view-head,view-facts,view-warning,view-details}.blade.php` — identity/facts/cycle-warning/details view.
- `resources/views/filament/investor-groups/relation-*.blade.php` and ViewColumns for Members/Projects — compact phone cards while keeping the existing cycle and deposit workflows.
- Create/edit sticky forms. No Trash page; start/close/cycle actions, calculations and permissions unchanged.


## Project Settlements pilot (2026-11-17)

- `app/Filament/Resources/ProjectSettlements/ProjectSettlementResource.php` — compact settlement list, translated record title and View action.
- `app/Filament/Resources/ProjectSettlements/Schemas/ProjectSettlementInfolist.php` and `resources/views/filament/project-settlements/{view-head,view-facts,view-details}.blade.php` — settlement summary and distribution cards.
- Payout relation ViewColumns and `relation-payout-card`/`relation-channel-payout-card`; confirmation/void and payout workflows unchanged. No Trash page.

## Investment record / Security Instruments pilot (2026-11-21)

- `app/Filament/Resources/InvestmentRecords/Schemas/InvestmentRecordInfolist.php` and `resources/views/filament/investment-records/view-{head,facts,details}.blade.php` — compact identity, amount/payment/date/security facts, two-column details and the withdrawn-principal voucher card.
- `app/Filament/Resources/InvestmentRecords/Pages/ViewInvestmentRecord.php` — page title "Investment record" and page class for the compact relation area; the page still opens from a project or investor investment row and is not in the sidebar.
- `SecurityInstrumentsRelationManager` — translated title/columns/form/modal headings, compact rows, phone cheque cards and card-styled create/edit sections. Create/edit/delete/Trash, private contract upload/download and permissions are unchanged.
- `WitnessesRelationManager` — translated title/columns/form/modal headings, compact rows, phone witness cards and a card-styled form. Create/edit/delete/Trash and permissions are unchanged.
- `resources/views/filament/investment-records/{security-card,witness-card}.blade.php` and scoped `zz-ir-*` CSS — phone cards and page layout.

## IMS Android app (2026-12-06)

- `ims-app/` — native Kotlin + Jetpack Compose app (one sign-in; CEO/office side and investor side). Not part of the server deploy (`.dockerignore`). Docs: `docs/mobile-app/CONTEXT.md` (start here), `ARCHITECTURE.md` (every page), `TRD.md` (API).
- `ims-app/shared/` (2026-12-15) — the whole app (every screen, API, data, theme) as one Kotlin Multiplatform library for Android **and the web** (iPhone "Add to Home Screen"; plan `docs/mobile-app/WEB-IPHONE-PLAN.md`). `src/commonMain/kotlin/com/zamzamint/ims/` = the code that used to be in `app/src/main/java` (the paths `ims-app/.../ui/…` below now mean this folder), `AppRoot.kt` (theme + texts + app), `platform/` (`expect` pieces: `Platform.kt` prefs / share / open / dial, `Files.kt` pick / camera / scanner / save-as, `Ui.kt`, `Fonts.kt`, `Strings.kt` app texts, `Decimal.kt` exact money numbers, `time/Time.kt` dates, `DatePicker.kt`, `JpegPdf.kt`); `composeResources/` = strings (en + bn), illustrations, fonts. `src/androidMain/` = the Android side of each `expect` (and the old PDF statement / rich mail editor code). `src/wasmJsMain/` = the web side, `main.kt` and `resources/` (`index.html`, manifest, icons, Noto Sans Bengali, vendored `@js-joda/core`). `./gradlew :shared:webAppDevelopment|webAppProduction` → `shared/build/webApp/…`. `ims-app/app/` keeps only `MainActivity`, `ImsPushService`, the manifest and launcher icons. Tests: `shared/src/androidHostTest` (`:shared:testAndroidHostTest`).
- `ims-app/.../ui/staff/` (2026-12-09) — the Staff office look. `StaffKit.kt` (pieces), `StaffPages.kt` / `StaffModules.kt` / `StaffAccount.kt` (Staff-only Home-linked list pages, navbar pages, Profile), `StaffLook.kt` (Staff drawing of the shared pieces). `MainActivity` sets `LocalStaffLook` (in `ui/components/SoftBento.kt`) only when the office mode is Staff; `PageFrame`, `BentoCard`, `SoftListRow`, `StatusPill`, `illustrationId` … check it first. CEO and Investor never see it.
- `ims-app/.../ui/investor/` (2026-12-10) — the investor side's screens in the owner's glass look (`InvestorScreens.kt`: dashboard, analytics, projects, project detail, profit history, transactions, documents, notifications, more, profile; `FinComponents.kt`: frame, glass/petal cards, sheet, chips, `FinBottomBar`; `FinCharts.kt`: line-bar and wave charts); tokens in `ui/theme/FinTheme.kt`. The office side stays in `ui/home/` + `ui/pages/`. `MainActivity` picks by role.
- `routes/api.php` — prefix `v1/app`: `POST auth/login`, `POST auth/logout`, `GET me`, `GET profile`, `POST profile/password`; office `GET {home,investment,todo,notifications,investors,investors/{company}/{id},projects,projects/{company}/{id},money}`, `POST money/{company}/{deposit|investment}/{id}/{confirm|remove}`; investor `GET {home,projects,projects/{company}/{id},payouts,statement,documents,documents/{company}/{id}/download,notifications}`.
- `app/Models/MobileAppToken.php` — hashed app tokens (table `mobile_app_tokens`, side `office`/`investor`, 30-day idle expiry); not company-owned (staff and investors span companies). Revoked by `User` / `InvestorPortalAccount` `updated` hooks on a new password or a disabled account.
- `app/Http/Middleware/AuthenticateMobileApp.php` — Bearer token; re-checks `ImsOfficeCompanies::for()` (office) or `InvestorBusinessSwitchService::usableCompanyFor()` (investor) on every request; `:office` / `:investor` side parameter. A Manager-portal user (Trade-only role) gets 403 `manager_portal_only` on every office route outside `office/trade/*` (2026-12-11).
- `app/Services/MobileAppStaffAccess.php` — who may sign in to the app and which side opens: `companiesFor()` (office companies; empty for Trade-only roles), `isManager()` (Trade-only role with a Trade Portal company, `TradePortalCompanies`), `portalFor()` (`manager` / `owner` / `staff`), `signInCompaniesFor()`.
- `app/Http/Controllers/Api/MobileApp/OfficeTradeSalesController.php` (2026-12-11, Manager portal M2) — the web Trade pages Delivery Challans (`trade.challans`), Dues (`trade.dues`) and Stock (`trade.stock`) for the app: list / new / preview / view / receive / serials / cancel / PDF, dues list / options / receive, stock list / new / edit / correct; all through `DeliveryChallanService` and `TradeStockService` like the web, guard `OpensTradeCompany`. Test `tests/Feature/Api/MobileAppManagerSalesTest.php`.
- `app/Http/Controllers/Api/MobileApp/OfficeTradeImportController.php` (2026-12-11, Manager portal M3) — the web Trade Goods in (`trade.purchases`) with the CEO Warehouse's import journey, LC files (`trade.lc`: list, full web form, next stage, five papers, scans, purchase papers, serials), Landed cost (`trade.landed_cost`: lines, bank rate, apply) and Serial numbers (`trade.lc` or `trade.sales`); through `ImportJourneyActions`, `LcFileActions`, `TradeGoodsInService`, `PurchaseWorkflowService`, `LcFileService`, `LandedCostService`, `MachineSerialService`; guard `OpensTradeCompany`. Test `tests/Feature/Api/MobileAppManagerImportsTest.php`.
- `app/Http/Controllers/Api/MobileApp/OfficeTradeSetupController.php` (2026-12-12, Manager portal M5) — Bring in old data (`trade.import`: the two cards, sample CSVs, CSV / Excel upload through `TradeImportService::bringIn()`, the web's 12 MB and type checks) and Business profile (`trade.profile.manage`: read, save with the web form's rules, letterhead upload / show / remove through `TradeBusinessProfileService`). Test `tests/Feature/Api/MobileAppManagerSetupTest.php` (also tries every office route outside `office/trade/*` and expects `manager_portal_only`).
- `app/Http/Controllers/Api/MobileApp/OfficeTradeMoneyController.php` (2026-12-11, Manager portal M4) — Cash and bank accounts (`trade.money_accounts`), Cash book + move money / pay a supplier / other cost and Balance sheet (`trade.cashbook`), the 9 Reports with PDF / Excel (`trade.reports`); through `TradeMoneyAccountService`, `TradeCashBookService`, `TradeReportService`, `TradeReportFileService` (the last also used by the web `TradeReportDownloadController`). Test `tests/Feature/Api/MobileAppManagerMoneyTest.php`.
- `app/Http/Controllers/Api/MobileApp/OfficeTradeController.php` (2026-12-11, Manager portal, `docs/mobile-app/MANAGER-PORTAL-PLAN.md`) — the web Trade Portal for the app under `office/trade/*`; M1 `home` from `TradePortalHome` (as `Filament/Trade/Pages/Home.php`). Guard trait `Concerns/OpensTradeCompany.php`: the web page's `trade.*` permission, a company from `TradePortalCompanies::for()`, `CompanyContext::within()`. Test `tests/Feature/Api/MobileAppManagerPortalTest.php`.
- `ims-app/.../ui/manager/` (2026-12-11) — the Manager portal screens in the Staff look: `ManagerScreens.kt` (Home, Menu, "being built" page; `ManagerPages.built` lists the pages that exist, `ManagerPages.permitted()` mirrors each web page's `canAccess()`); M2: `ManagerKit.kt` (shared company choice `ManagerCompany`, paged lists, form fields, date / account pickers, dialogs, PDF open / share), `ManagerSalesScreens.kt` (challan list, new challan, challan page with print / share / receive / serials / cancel), `ManagerDuesStockScreens.kt` (Dues with receive money, Stock with new item / edit / correct count). M3: `ManagerImportScreens.kt`, `ManagerLcScreens.kt`; M4: `ManagerMoneyScreens.kt`, `ManagerReportScreens.kt`; M5 (2026-12-12): `ManagerSetupScreens.kt` (Bring in old data: two cards, sample file share, CSV / Excel pick and upload; Business profile: every web field, bank accounts, letterhead choose / change / remove). Since M5 every Menu tile is in `ManagerPages.built`.
- `app/Http/Controllers/Api/MobileApp/AuthController.php` — LoginGate on both sides (route limiter `app-sign-in`, own counter; returns `device_token`, the app sends it back as `X-Device-Token` and a per-install `X-App-Install`); staff by e-mail (+ Google2FA code when set up), investors by phone through `attemptCentralLogin()`. `CodeController.php` — investor sign-in by SMS code and forgot password (SMS or e-mail) with `InvestorPortalAccountService`'s code rules; finds the account in every portal-on company, lowest id first.
- `app/Http/Controllers/Api/MobileApp/OfficeInvestorManageController.php` — the office adds a person or company investor (InvestorResource rules, papers by category, nominees via `NomineeService`), replaces a person's nominees, starts a project (InvestmentProjectResource fields, split = 100), lists and downloads investment papers; all `investments.manage`. `OfficeController.php` — figures from `AllCompaniesFigures` over the companies the person may open, plus the staff member's notifications; `OfficeRecordsController.php` — investors, projects and money to confirm, each company under its own `CompanyContext`, permissions `investments.view` / `ims.investments.confirm` (confirm and remove go through `MoneyConfirmationService`); `InvestorController.php` — from `InvestorPortfolio` and `InvestorProjectSummary`, document download only from `InvestorPortalService::documents()` (same rule as `InvestorPortalDocumentController`).
- `app/Http/Controllers/Api/MobileApp/ProfileController.php` (2026-12-07) — `GET profile` (read-only details) and `POST profile/password` on both sides: investor rules from the portal's `Profile` page (`ImsPassword`, 5 wrong guesses → 15-minute lock on the same limiter key, audit `investor_portal.password_changed`), staff rules from Filament's `EditProfile` (`Password::default()`, 5 tries a minute); the hooks sign every phone out and this phone gets a new token in the answer.
- `app/Http/Controllers/Api/MobileApp/OfficeGroupsController.php` (2026-12-08, O22) — extends `OfficeRecordsController`. Investor groups, read only with `investments.view`: list (active members / deposits as `InvestorGroupResource::table`, current project, timeline) and one group (projects with settlement status, members, notes, `InvestorGroupResource::cycleNote()`). App side: `ims-app/.../ui/pages/GroupScreens.kt`.
- `ims-app/.../ui/pages/EmailInboxScreens.kt` (2026-12-08, O23) — the CEO "Email inbox" (first row of "More work"): inbox with mailbox chips and search, one conversation with reply, compose with the "From" mailbox. Uses the existing `Api\MobileApp\OfficeEmailSmsController` (`crm.view` / `crm.manage`); thread rows carry `mailbox_id`.
- `ims-app/.../ui/pages/MailRich.kt` (2026-12-10) — the mailbox's rich text box (bold / italic / underline / list / link, written as HTML), received mail drawn as styled text (no scripts, no pictures), file pick (12 MB per email). The inbox starts with a company button and has the 5 web folders and the per-mailbox alert switch; files come from `OfficeEmailSmsController::attachment`, the switch is `setNotify` (web's Email inbox settings rule).
- `app/Http/Controllers/Api/MobileApp/OfficeReviewController.php` (2026-12-08, phase 2) — extends `OfficeRecordsController`. O9 KYC: list / detail / picture (logged `ims.kyc_picture_viewed`, no-store) / approve / reject through `KycService`, opened with `ims.kyc.review` or `investments.manage`, decided with `ims.kyc.review`. O14 requests: `investments.view` to list, `InvestorRequestService::permissionFor()` to decide; the app approves only withdrawal / reinvest / support (`APP_DECIDES`), the rest answers `website_only`. O15 drafts: `investments.manage`; confirm through `InvestorImportService::confirm()`, reject only portal applications through `InvestorOnboardingService::reject()` + force delete (as the web's "Reject application").
- `app/Http/Controllers/Api/MobileApp/OfficeProposalSupportController.php` (2026-12-08, phase 2) — extends `OfficeRecordsController`. O10 profit proposals: pending list opened with `ims.proposals.approve` or `investments.view`; accept / by-hand / dismiss through `ProposalService` with `ims.proposals.approve` (a loss needs `outcome` ∈ `LOSS_OUTCOMES` and `loss_reason`, as the web form); a `RuntimeException` from `SettlementService` comes back as 422 `refused`. O16 support: open threads (unread first), detail marks read via `SupportService::markReadByStaff()`, reply / close through `SupportService` with `ims.support.reply`.
- `app/Http/Controllers/Api/MobileApp/OfficeSettleController.php` (2026-12-11) — extends `OfficeMoneyOutController`. Finished projects to settle (`investments.view`: running past `end_date` or closed, no settlement; `can_share` from `ProjectProfitShareService::canShare()`, `can_settle_many` from `GroupPendingSettlementService::candidates()`); the profit share report read / save / live preview (`ProfitShareReportService::figures()` and `lines()`, nothing saved by preview; save refused once settled); share (`ProjectProfitShareService::share()`, net from the report; since 2026-12-13 it may carry the report as corrected on the app's confirm page, saved and shared in one transaction; preview also returns each investor's line), confirm a draft from the corrected report (`confirmDraft`, route `office/settle/{company}/settlements/{id}/confirm`, `ProjectProfitShareService::confirmDraftFromReport()`) and settle many (`GroupPendingSettlementService::prepare()`, one company per call). Writes need `investments.settle`.
- `app/Http/Controllers/Api/MobileApp/OfficeMoneyOutController.php` (2026-12-08, phase 2) — extends `OfficeRecordsController`. O11 settlements (`investments.view`; confirm via `SettlementService::confirmSettlement()` and one payout paid via `PayoutCompletionService::markPaid()` with `investments.settle`, refused while the payout is in a live batch). O12 capital returns (`ims.capital_returns.manage` or `investments.view`; due = `MaturityQueue::dueWithin(30)`, target `i:ID` / `m:ID`; multipart pay via `CapitalReturnService::record()`, `void()`). O13 payout batches (`investments.payout_batch_create` / `…_approve`; approve, complete, cancel, item failed via `PayoutBatchService`; accounts masked by `accountDisplay()`).
- `app/Http/Controllers/Api/MobileApp/OfficeOutreachController.php` (2026-12-08, phase 2) — extends `OfficeRecordsController`. O17 project updates (`ims.updates.manage`; multipart `photos[]` via `ProjectUpdateService::create()`, `show()`) and feed posts (`ims.feed.write` / `ims.feed.moderate` to open; multipart `images[]` via `FeedService::post()`). O18 invites (`investments.portal_manage`; `InviteService::invite()` returns the join link, `revoke()`). O19 `companies` from `AllCompaniesFigures::perCompany()`. App side: `ims-app/.../ui/pages/OutreachScreens.kt` (photos shrunk to 1600 px JPEG; camera via `FileProvider` cache `photos/`).
- Test: `tests/Feature/Api/MobileAppApiTest.php`, `tests/Feature/Api/MobileAppReviewApiTest.php`, `tests/Feature/Api/MobileAppProposalSupportApiTest.php`, `tests/Feature/Api/MobileAppOutreachApiTest.php`.
