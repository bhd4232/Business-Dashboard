# Reseller Program & Portal
> Last checked: 2026-12-23 ("Pay from reseller balance" on every reseller order: `ResellerOwnCourierService::amountFromBalance()` / `makeZeroCondition()`, shared `Filament/Resources/Orders/Actions/PayFromResellerBalanceAction`), 2026-12-17 (b) (iPhone / Safari install: `ResellerPwa::TOUCH_ICON` = `portal/pwa/icon-180.png` for the `apple-touch-icon`, install-script tips `ios` and `ios-app`; no route or table added besides the 180 variant)
> Last checked: 2026-12-17 (staff alerts for a new application / an approval: `ResellerStaffAlertService` + permission `notifications.resellers`; `Customer` is `Notifiable` and the portal shows Filament's notification bell, written by `ResellerNotificationService::sendInApp()`; the portal installs as a browser app: `ResellerPwaController`, `App\Support\ResellerPwa`, partials `reseller/partials/pwa-head|pwa-script`, `filament/reseller/pwa/*`, routes `filament.reseller.pwa.*`; tests `ResellerAppAlertsTest`, `ResellerPwaTest`)
> Last checked: 2026-12-16 (store colour: `customers.reseller_color_mode` theme/preset/custom/logo and `customers.reseller_logo_palette`, `Customer::RESELLER_COLOR_PRESETS`, My Store "Store colour" with `resources/views/filament/reseller/colour-swatches.blade.php`, logo colours from `App\Support\LogoPalette`; Theme colour counts as chosen in `ResellerStoreSetup::states()`; thank-you page `storefront.reseller_store.checkout.success` = `CheckoutController::resellerSuccess`; the store looks follow the company's Blade theme, now also Market Hub: `docs/storefront-redesign/`)
> Last checked: 2026-12-10 (store link warning: `Filament/Reseller/Concerns/WarnsWhenStoreNotSetUp.php` on Dashboard / MyStore / Products, minimum setup in `ResellerStoreSetup::mandatory()`); 2026-12-10 (later: reseller company details on My Store, `customers.reseller_company_*`, and the store's own About us / Privacy policy / Contact us pages: `Support/ResellerStorePages.php`, wording boxes on Reseller Settings `storefront_settings.reseller_page_about / _privacy`); 2026-12-10 (advance in a reseller's store is a switch: `storefront_settings.reseller_store_advance_enabled` on Reseller Settings, `customers.reseller_advance_enabled` on My Store, rule in `StorefrontCheckoutService::advanceApplies()`)
> Last checked: 2026-11-21 (Reseller Settings uses compact section cards, desktop header Save and phone Save bar; no setting or permission changed)
> Last checked: 2026-11-21 (Reseller Sales Report uses compact KPI cards and phone reseller cards; no sales, paid-out or period rule changed)
> Last checked: 2026-11-21 (Reseller variation selling prices use editable phone cards while the desktop quick table remains; no pricing rule changed)
> Last checked: 2026-11-21 (Reseller product selling prices use editable phone cards while the desktop quick table remains; no pricing rule changed)
> Last checked: 2026-11-21 (Reseller levels use compact list/phone cards and a card-styled create/edit modal; no level or money rule changed)
> Last checked: 2026-11-21 (Reseller withdrawal requests use the compact queue and card-styled Mark paid/Reject dialogs; no status, balance or voucher rule changed)
> Last checked: 2026-11-21 (Reseller deposits use the compact read-only ledger cards and card-styled Add/Deduct dialogs; no balance or adjustment rule changed)
> Last checked: 2026-11-21 (Reseller profits use the compact read-only ledger layer with phone cards; no commission or order rule changed)
> Last checked: 2026-11-21 (withdrawal voucher handled from the request list: `ResellerPayoutRequestResource` actions `verifyVoucher` / `approveVoucher` / `reject`, `ResellerPayoutService::verifyWithEvidence()` / `approveWithDetails()`), 2026-11-20 (command `reseller:open-payout-vouchers` for older waiting requests: `Console/Commands/OpenResellerPayoutVouchers.php`), 2026-11-20 (payout voucher at request time: `ResellerPayoutService::openVoucher()` / `payer()` / `payWithVoucher()`, `VoucherLinkedPayoutsService::voucherApproved()`, setting `reseller_payout_user_id`), 2026-11-18 (balance follow-ups: `ResellerOwnCourierService::heldCostShortfall()` / `notifyCancelRefund()`, `ResellerOrderAssignmentService::projectedStoreCost()`, `OrderPayment::METHOD_RESELLER_BALANCE`), 2026-11-18 (discount ceiling: `ResellerOrderAssignmentService::maxDiscount()` used by the `discount` field of `OrderForm`), 2026-11-18 (reseller order cost: `ResellerPricing::storeRateFor()`, `OrderItem::storeRate()`, `ResellerOrderAssignmentService::repairMissingCosts()`, command `reseller:repair-order-costs`), 2026-11-16 (`OrderItem::resellerSetRate()`: sale rate of a prepaid line that kept none), 2026-11-16 (edit while a cost is held: `ResellerOwnCourierService::resettleHeldCost()`, called from `ResellerOrderPlacementService::updateOrder()`), 2026-11-15 (balance SMS: `ResellerNotificationService` events `balance_taken` / `balance_returned`, sent from `ResellerOwnCourierService::notifyBalance()`), 2026-11-15 (balance statement: `ResellerBalanceStatementService`, portal `Pages/Statement.php`, `partials/balance-statement.blade.php`, button on `ViewReseller`), 2026-11-15 (voucher PDF by mPDF in Anek Bangla; phone card `columns/voucher-card.blade.php`), 2026-11-15 (invoice prices every reseller-order line at the reseller's sale rate: `Order::lineUnitPrice()` / `lineSubtotal()` / `resellerCostRate()`), 2026-11-14 (COD reseller order: `takeCostFromBalance()` / `returnCostToBalance()`), 2026-11-13 (pay a zero-condition order from the reseller's balance: `ResellerBalanceVoucher`, `ResellerOwnCourierService::payFromBalance()`, portal `Pages/Vouchers.php`), 2026-11-10 (Edit order can change the delivery method: `updateOrder(..., $method)`, `ResellerOwnCourierService::releaseAdvance()`), 2026-11-11 (explicit `reseller_wholesale_rate` on products and variations, set before Suggested selling price and used as the reseller's cost), 2026-11-11 (portal Create/Edit order can price a simple product without a wholesale rate: its normal price is the floor and the difference is the reseller's commission), 2026-11-12 (`ResellerProductPriceResource`: suggested price for products without variations, `products.reseller_suggested_price`, `Product::resellerSuggestedPrice()`), 2026-11-07 (staff "open portal as reseller"; reseller invoice is half-page without cut-slip), 2026-11-07 (store look: banner, welcome, colour, footer on My Store; `ResellerStoreSetup`; dashboard steps red/yellow/green), 2026-11-07 (guide screens are the portal's real pages in a phone-width iframe: `guide/scenes/*.blade.php`, `components/reseller-guide/shell.blade.php`, `GET portal/guide-scenes`), 2026-11-07 (later: Create order guide of 14 steps, steps only), 2026-11-07 (video guide: Products guide of 9 steps, `products-bulk` / `products-open` scenes, every step 3 s), 2026-11-06 (front page by visitor: signed in -> dashboard, returned -> sign-in, new -> landing, `Support/ResellerReturningVisitor.php`), 2026-11-09, video guide in the portal (welcome pop-up with a one-minute overview, Guide button in every page header: `Support/ResellerPortalGuide.php`, `filament/reseller/guide/*`, `Reseller\ResellerPortalGuideController`, `customers.reseller_guide_seen_at`); 2026-11-08 (later), order editing for every portal order (`ResellerOrderPlacementService::updateOrder()`, `ResellerOwnCourierService::canEdit()` / `isBookedWithCourier()` / `creditSurplus()` / `heldAmount()`, `Pages/EditOrder.php`); 2026-11-08, zero-condition orders (`orders.reseller_zero_condition`, `Order::isResellerPrepaid()`, `ResellerOwnCourierService::creditReturn()`, third delivery method on `CreateOrder`); 2026-11-06 (later), portal frame checked in a real browser and matched to the boards (sidebar brand `filament/reseller/shell-brand.blade.php`, top-bar title `shell-title.blade.php`, `Concerns/LoadsMoreRecords.php`, `Support/PayoutAccountMask.php`, columns `order-status` / `order-profit` / `order-card-parcel`, partials `chips`, `load-more`, `list-header`, `account-option`, `method-mark`, login link `login-register-link.blade.php`); 2026-11-06, every portal page redesigned (shared `portal-ui.css`, phone card columns, order sheet, create/edit order bar, earnings chips, withdrawal sheet, payout cards, My Store link card, profile card, reset stepper); 2026-11-06, portal font Anek Bangla + top-bar language toggle (`filament/reseller/language-toggle.blade.php`); 2026-11-05, dashboard laid out like the ERP's (`Widgets/ResellerOverview.php`); 2026-11-05, ERP order assigned to a reseller; 2026-11-05, Products rebuilt as design C (plain Livewire view); 2026-11-04, Create order sold-out products and stock warning; 2026-10-23, reseller landing page (portal host front page, website footer, header logo pair and dark-mode toggle, Bangla switch, Anek Bangla, own Tailwind stylesheet) and the website banner button; before it: 2026-11-07 (guide screens are the portal's real pages in a phone-width iframe: `guide/scenes/*.blade.php`, `components/reseller-guide/shell.blade.php`, `GET portal/guide-scenes`), 2026-11-07 (later: Create order guide of 14 steps, steps only), 2026-11-07 (video guide: Products guide of 9 steps, `products-bulk` / `products-open` scenes, every step 3 s), 2026-11-06 (front page by visitor: signed in -> dashboard, returned -> sign-in, new -> landing, `Support/ResellerReturningVisitor.php`), 2026-11-09, video guide in the portal (welcome pop-up with a one-minute overview, Guide button in every page header: `Support/ResellerPortalGuide.php`, `filament/reseller/guide/*`, `Reseller\ResellerPortalGuideController`, `customers.reseller_guide_seen_at`); 2026-11-08 (later), order editing for every portal order (`ResellerOrderPlacementService::updateOrder()`, `ResellerOwnCourierService::canEdit()` / `isBookedWithCourier()` / `creditSurplus()` / `heldAmount()`, `Pages/EditOrder.php`); 2026-11-08, zero-condition orders (`orders.reseller_zero_condition`, `Order::isResellerPrepaid()`, `ResellerOwnCourierService::creditReturn()`, third delivery method on `CreateOrder`); 2026-11-06 (later), portal frame checked in a real browser and matched to the boards (sidebar brand `filament/reseller/shell-brand.blade.php`, top-bar title `shell-title.blade.php`, `Concerns/LoadsMoreRecords.php`, `Support/PayoutAccountMask.php`, columns `order-status` / `order-profit` / `order-card-parcel`, partials `chips`, `load-more`, `list-header`, `account-option`, `method-mark`, login link `login-register-link.blade.php`); 2026-11-06, every portal page redesigned (shared `portal-ui.css`, phone card columns, order sheet, create/edit order bar, earnings chips, withdrawal sheet, payout cards, My Store link card, profile card, reset stepper); 2026-11-06, portal font Anek Bangla + top-bar language toggle (`filament/reseller/language-toggle.blade.php`); 2026-11-05, dashboard laid out like the ERP's (`Widgets/ResellerOverview.php`); 2026-11-05, ERP order assigned to a reseller; 2026-11-05, Products rebuilt as design C (plain Livewire view); 2026-11-04, Create order sold-out products and stock warning; 2026-10-23, reseller landing page (portal host front page, website footer, header logo pair and dark-mode toggle, Bangla switch, Anek Bangla, own Tailwind stylesheet) and the website banner button
> Last checked: 2026-11-16 (admin Resellers pilot: KPI/tabs/compact list and phone cards, identity/facts view, card edit form, same Trash layer; public portal unchanged)
> Last checked: 2026-11-02, branch `claude/upbeat-franklin-hy6fhr` (T4b: reseller levels are soft-deleted; a level in Trash stops applying); before it: 2026-11-01, branch `claude/upbeat-franklin-hy6fhr` (delete = Trash, phase T4a: customers, resellers and suppliers are soft-deleted); before it: 2026-10-23, reseller landing page (portal host front page, website footer, header logo pair and dark-mode toggle, Bangla switch, Anek Bangla, own Tailwind stylesheet) and the website banner button

## What it does
The Reseller Program & Portal module enables wholesale multi-vendor dropshipping, affiliate storefronts, commission earnings, and reseller account management. Approved resellers log into a dedicated Filament 5 portal (`/portal`) to browse wholesale catalogs, place customer dropship orders, track commission earnings, and request payout withdrawals to mobile banking or bank accounts. It allows resellers to launch their own branded affiliate stores on company subdomains (e.g. `shop.company.com`) or verified custom domains with automatic on-demand SSL issuance. The module supports customizable variation selling prices, security deposit ledgers, own-courier merchant account fulfillment, and self-service password recovery workflows.

## Where to start
- `app/Providers/Filament/ResellerPanelProvider.php` — Panel configuration for the `/portal` reseller portal (ID: `reseller`).
- `app/Models/Customer.php` — Customer model serving as the reseller authenticatable entity via `reseller_status`.
- `app/Services/ResellerOrderPlacementService.php` — Handles order placement from the portal, applying wholesale discounts and commission calculations.
- `app/Services/ResellerCommissionService.php` — Computes reseller profit margins and manages commission release upon order delivery.
- `app/Services/ResellerDepositService.php` — Manages reseller security deposits required for dropship fulfillment and courier risk.
- `app/Services/ResellerPayoutService.php` — Processes withdrawal payout requests to bank and mobile financial accounts.
- `app/Filament/Resources/Resellers/ResellerResource.php` — Administrative CRUD interface for reviewing, approving, and managing resellers.
- `app/Http/Controllers/TlsAskController.php` — On-demand TLS validation endpoint for Caddy SSL certificate issuance on custom reseller domains.

## Files

### Models
| Path | What it does |
| --- | --- |
| `app/Models/Customer.php` | Authenticatable reseller entity when `reseller_status = 'approved'`, storing balances and domains. Soft-deleted (T4a; the Resellers resource has its own Trash page): a reseller in Trash cannot sign in, serves no store and gets no certificate (`withoutTrashed()` in `TlsAskController`, `Company::forResellerCustomDomainHost`, `ResellerPricing::restoreFromSession`); its slug, subdomain and domain stay reserved and its money rows are kept. |
| `app/Models/ResellerProduct.php` | Pivot table tracking custom reseller retail prices and storefront visibility overrides. |
| `app/Models/ResellerCommission.php` | Ledger entry for earned dropship commission margins linked to orders. |
| `app/Models/ResellerDepositEntry.php` | Security deposit transaction record tracking credits, deductions, and balance after. |
| `app/Models/ResellerPayoutRequest.php` | Withdrawal requests submitted by resellers to withdraw earned profits. |
| `app/Models/ResellerPayoutAccount.php` | Saved withdrawal payment methods (bKash, Nagad, Rocket, Bank Account) per reseller. |
| `app/Models/ProductVariant.php` | Serves as the underlying model for `ResellerVariationPriceResource` to set suggested prices. |
| `app/Models/ResellerLevel.php` | Company-made reseller level (set by hand) with an optional own return charge and minimum withdrawal; `Customer::resellerReturnCharge()` / `resellerMinWithdrawal()` pick the level's amount or the company's. Soft-deleted (T4b): a level in Trash stops applying (`Customer::resellerLevel()` stays on the default scope) and applies again on Restore. |

### Services
| Path | What it does |
| --- | --- |
| `app/Services/ResellerCommissionService.php` | Calculates profits `(retail - wholesale - the order's discount)`, marks commissions earned, or voids on return. |
| `app/Services/ResellerDepositService.php` | Credits upfront deposits and deducts delivery charges for uncollected COD parcels. |
| `app/Services/ResellerPayoutService.php` | Makes the payout voucher when a reseller asks to withdraw (for the person named in Reseller Settings, else the first super admin), pays a request by approving that voucher, verifies it (transaction ID or screenshot) and approves it (choosing the account when missing) from the request list, and still creates the voucher for an older request on Mark paid. Approving the voucher marks the request paid (`VoucherLinkedPayoutsService`). |
| `app/Services/ResellerPricing.php` | Resolves effective wholesale and retail prices for simple products and variants. |
| `app/Services/ResellerOrderPlacementService.php` | Validates reseller margins, customer addresses, and creates dropship orders. |
| `app/Services/ResellerOrderAssignmentService.php` | Staff assigning an ERP order to an approved reseller: the pick list, and after the items are saved it freezes each line's base price and books the reseller's commission (profit = unit price - base price); on the Edit page `canChangeReseller()` / `applyEdit()` let staff set, move or clear the reseller while the order is open. |
| `app/Console/Commands/OpenResellerPayoutVouchers.php` | `reseller:open-payout-vouchers`: makes the payout voucher of every waiting withdrawal request that has none (dry run unless `--apply`). |
| `app/Console/Commands/RepairResellerOrderCosts.php` | `reseller:repair-order-costs`: prices reseller-order lines that kept no store rate and books the profit again (dry run unless `--apply`). |
| `app/Services/ResellerOwnCourierService.php` | Manages orders shipped under the reseller's own courier merchant account. |
| `app/Services/ResellerPasswordResetService.php` | Generates secure password reset links and SMS OTP tokens for resellers. |
| `app/Services/ResellerDomainDnsChecker.php` | Queries DNS records to verify CNAME/A records for custom reseller domains. |
| `app/Services/ResellerSubdomainProbe.php` | Validates subdomain availability and checks for reserved system prefixes. |
| `app/Services/ResellerSalesReportService.php` | Per-reseller sales, profit (payable / pending delivery) and payouts for a period, for the admin sales report. |
| `app/Services/ResellerNotificationService.php` | SMS to a reseller when approved, when a profit becomes payable, when a withdrawal is paid, and when the cost of an order is taken from / given back to their balance; texts come from Reseller Settings and an empty text is never sent. |
| `app/Services/ResellerStaffAlertService.php` | Alerts the company's staff (ERP bell + phone-app push, permission `notifications.resellers`) when a reseller application arrives (`pending`, also a rejected reseller applying again) and when one is approved; called from `Customer`'s created / updated hooks, never throws. |
| `app/Jobs/SendResellerNotificationJob.php` | Queued send of one reseller SMS (one try; restores the company context afterwards). |

### Filament Panel Provider & Portal Pages (`app/Filament/Reseller/`)
| Path | What it does |
| --- | --- |
| `app/Providers/Filament/ResellerPanelProvider.php` | Configures the `/portal` panel, authentication guard, and bottom navigation hooks. |
| `app/Filament/Reseller/Widgets/ResellerOverview.php` | Stats widget on the reseller dashboard (balances, waiting for delivery, this month's orders/sales/profit); figures are passed in by the Dashboard page. |
| `app/Filament/Reseller/Pages/Dashboard.php` | Reseller home screen laid out like the ERP dashboard: header buttons (`getHeaderActions()`), the `ResellerOverview` stats widget, profit chart, pipeline, best sellers, recent orders, store link. |
| `app/Filament/Reseller/Pages/Products.php` | Wholesale catalog as a phone-first "quick edit list" (own Livewire view `filament/reseller/pages/products.blade.php`, not a table): summary strip with search and count filters, rows that open in place with price stepper, % chips, live profit and share actions, Select mode with bulk actions. |
| `app/Filament/Reseller/Pages/CreateOrder.php` | Portal dropship order placement form with live profit calculation; sold-out products are greyed out and a quantity above stock shows a warning. |
| `app/Filament/Reseller/Pages/EditOrder.php` | Reseller changes a portal order (customer, add/remove products, quantity, price, own-courier parcel) until the courier is booked / the parcel is packed; summary and extra-payment / back-to-deposit sections. |
| `app/Filament/Reseller/Pages/Orders.php` | Reseller's order history table with live courier tracking links. |
| `app/Filament/Reseller/Pages/Earnings.php` | Detailed financial breakdown of pending, earned, and withdrawn commissions. |
| `app/Filament/Reseller/Pages/Withdrawals.php` | Reseller withdrawal request submission form and history. |
| `app/Filament/Reseller/Pages/PayoutAccounts.php` | Management interface for reseller bank and mobile wallet payout accounts. |
| `app/Filament/Reseller/Pages/MyStore.php` | Reseller affiliate store settings (subdomain, custom domain, store name, banner, store colour: Theme / Ready / Own / Match my logo, with "Detect again"). |
| `app/Support/LogoPalette.php` | Reads a logo's main colours (GD; SVG via Imagick or its hex values) and makes the chosen one readable under white text (4.5:1). Used by My Store and by the Storefront Settings "Use colours from logo" action. |
| `app/Filament/Reseller/Pages/Profile.php` | Reseller personal profile, contact information, and business details. |
| `app/Filament/Reseller/Pages/FraudChecker.php` | Embedded courier fraud checker allowing resellers to verify customer phone numbers. |
| `app/Filament/Reseller/Pages/Auth/Login.php` | Custom authentication page for resellers. |
| `app/Filament/Reseller/Pages/Auth/Apply.php` | Public application form for new resellers to register. |
| `app/Filament/Reseller/Pages/Auth/ForgotPassword.php` | Password recovery request form. |
| `app/Filament/Reseller/Pages/Auth/ResetPasswordByLink.php` | Secure password reset form reached via email/SMS link. |
| `app/Filament/Reseller/Widgets/CommissionTrend.php` | Visual chart widget illustrating monthly commission growth. |
| `app/Filament/Reseller/Concerns/ForApprovedResellers.php` | Trait restricting portal page access to approved accounts. |

### Filament Admin Resources & Pages (`app/Filament/`)
| Path | What it does |
| --- | --- |
| `app/Filament/Clusters/Resellers.php` | Navigation cluster grouping reseller management in the admin panel. |
| `app/Filament/Resources/Resellers/ResellerResource.php` | Admin resource for approving applications, managing deposits, and setting margins. |
| `app/Filament/Resources/Resellers/Pages/ListResellers.php` | Resellers list with four KPIs, real-status tabs, compact rows/phone cards and the shared list-page layer. |
| `app/Filament/Resources/Resellers/Tables/ResellersTable.php` | Two-line reseller rows, conditional Approve/Open primary action, reject icon, workflow `⋯` and phone card. |
| `app/Filament/Resources/Resellers/Support/ResellerListData.php` | Four Resellers KPI values inside ModuleGuard. |
| `app/Filament/Resources/Resellers/Support/ResellerViewData.php` | Deposit, commission, monthly sales and store-order facts for the view page. |
| `app/Filament/Resources/Resellers/Schemas/ResellerInfolist.php` | Identity/facts/details view built from `resources/views/filament/resellers/view-*.blade.php`. |
| `app/Filament/Resources/ResellerCommissions/ResellerCommissionResource.php` | Registry of all reseller commission transactions and settlement statuses. |
| `app/Filament/Resources/ResellerDeposits/ResellerDepositResource.php` | Admin viewer and manual adjustment ledger for security deposits. |
| `app/Filament/Resources/ResellerPayoutRequests/ResellerPayoutRequestResource.php` | Workflow queue for approving, processing, or rejecting withdrawal requests. |
| `app/Models/ResellerBalanceVoucher.php` | Receipt of a zero-condition order staff paid from the reseller's deposit + earnings (`reseller_balance_vouchers`); also the ledger of earnings spent. |
| `app/Services/ResellerBalanceStatementService.php`, `app/Filament/Reseller/Pages/Statement.php` | The balance statement: deposit and withdrawable-earnings movements in date order with a running balance (read-only; portal page and a button on the ERP reseller page; view `filament/reseller/partials/balance-statement.blade.php`). |
| `app/Filament/Reseller/Pages/Vouchers.php` | Portal list of those vouchers; PDF via `Reseller\ResellerBalanceVoucherPdfController` (route `reseller.portal.vouchers.pdf`). |
| `app/Filament/Resources/ResellerProductPrices/ResellerProductPriceResource.php` | Same batch tool for products without variations (`products.reseller_suggested_price`; empty = the sale price is suggested). |
| `app/Filament/Resources/ResellerVariationPrices/ResellerVariationPriceResource.php` | Batch tool for setting suggested reseller retail prices on variants. |
| `app/Filament/Pages/ResellerSettings.php` | Configures reseller program defaults, commission payout minimums, terms and the SMS-to-resellers texts. |
| `app/Filament/Pages/ResellerSalesReport.php` | Read-only report, one row per reseller for a chosen period (view `filament/pages/reseller-sales-report`). |
| `app/Filament/Resources/ResellerLevels/ResellerLevelResource.php` | Reseller levels list with pop-up forms; the level is set on the reseller's edit page or in bulk on the reseller list. Trash page `Pages/TrashedResellerLevels.php` (T4b). |

### Controllers & Middleware
| Path | What it does |
| --- | --- |
| `app/Http/Middleware/ResolveCompanyFromResellerPortalDomain.php` | Identifies tenant company from incoming `reseller.<domain>` hosts. |
| `app/Http/Middleware/ResolveResellerFromSlug.php` | Identifies reseller from subdomain or URL slug during storefront visits. |
| `app/Http/Middleware/RestrictPortalHosts.php` | Enforces domain isolation between portal, admin, and storefront routes; lets the reseller host's `/` through (the landing page) while `Company::resellerLandingEnabled()` and remembers the portal company on the request. |
| `app/Http/Middleware/SetResellerPortalLocale.php` | The English / Bangla switch of the portal's public pages: `?lang=` sets cookie `reseller_portal_locale`; runs on portal hosts only (web group, panel stack, Livewire persistent middleware). |
| `app/Http/Controllers/TlsAskController.php` | Authorizes on-demand TLS SSL certificate issuance for reseller domains. |
| `app/Http/Controllers/Reseller/ResellerGuideController.php` | The public reseller landing page (portal host front page via `HomeController`, and `/portal/guide`): program explanation, questions and answers, rules, apply / sign-in buttons, the Next.js site's header logo pair (`logos()`: light + dark, company logo as fallback) and footer. |
| `app/Http/Controllers/Reseller/ResellerPwaController.php` | The portal as an installable browser app: public panel routes `manifest.webmanifest`, `pwa/icon-{180|192|512|maskable}.png`, `sw.js` (`Service-Worker-Allowed: /`); 404 when the host has no company. |
| `app/Http/Controllers/Reseller/ResellerOnlinePaymentReturnController.php` | Handles gateway callbacks when resellers top up security deposits online. |
| `app/Http/Controllers/Reseller/ResellerProductPhotosController.php` | Generates zip archives of high-resolution product photos for resellers. |
| `app/Http/Controllers/Storefront/ResellerController.php` | Public reseller application processing on the Blade storefront. |
| `app/Http/Controllers/Storefront/ResellerStoreController.php` | Renders affiliate storefronts customized with the reseller's branding. |

### Views
| Path | What it does |
| --- | --- |
| `resources/views/filament/reseller/pages/dashboard.blade.php` | Reseller portal dashboard view with metrics and announcements. |
| `resources/views/filament/reseller/pages/products.blade.php` | Reseller wholesale product catalog view. |
| `resources/views/filament/reseller/pages/create-order.blade.php` | Reseller dropship order creation view. |
| `resources/views/filament/reseller/pages/my-store.blade.php` | Reseller custom store configuration view. |
| `resources/views/filament/reseller/pages/earnings.blade.php` | Reseller earnings and commission breakdown view. |
| `resources/views/filament/pages/reseller-settings.blade.php` | Admin reseller configuration view. |
| `resources/views/reseller/guide.blade.php` | The landing page, neo-brutalist (styles in `resources/css/reseller-landing.css`, which also holds the page's own Tailwind build - `@source` lines list the views it scans, and the page does not load `app.css`; font Anek Bangla in `resources/fonts/anek-bangla/`); its header has the Next.js logo pair (`nb-logo--light` / `nb-logo--dark`) and a dark / light toggle (`data-theme-toggle`, choice kept in `localStorage` key `resellerLandingTheme`). |
| `app/Support/ResellerPwa.php` | Builds the app's manifest (per-company name, short name, colour, start page `/portal/dashboard?source=app`, scope `/`), the service worker text (no caching, offline page only, Bangla / English) and the icons (company logo on white or a bag in the store colour, GD, cached as text). |
| `resources/views/reseller/partials/pwa-head.blade.php`, `pwa-script.blade.php` | Head tags and the install / service-worker script, shared by the panel (render hooks in `ResellerPanelProvider`) and the landing page. |
| `resources/views/filament/reseller/pwa/card.blade.php`, `tips.blade.php`, `login-install.blade.php` | The dashboard card "Use this portal as an app on your phone", the three ⓘ install steps (Android Chrome / iPhone Safari / other) and the offer under the sign-in card. |
| `resources/views/reseller/partials/footer.blade.php` | The Next.js website's Footer Builder footer on the landing page (data from `StorefrontSiteConfigService::footer()`). |
| `resources/views/reseller/partials/language-switch.blade.php`, `resources/views/filament/reseller/language-switch.blade.php` | The English / Bangla switch on the landing page and on the sign-in / application pages. |
| `resources/css/filament/reseller/portal-ui.css` | Shared portal look: phone bottom sheet for pop-ups, radio cards (`rp-radio-cards`), sticky save bar (`rp-action-bar`), chips, meter, and the phone card list (`rp-card-table` + a `card` ViewColumn `hiddenFrom('md')`). |
| `resources/views/filament/reseller/columns/*.blade.php` | Phone cards for the Orders, Earnings, Withdrawals and Payout accounts tables (`order-card`, `commission-card`, `payout-card`, `account-card`). |
| `resources/views/filament/reseller/partials/stat-grid.blade.php`, `partials/method-mark.blade.php`, `filament/reseller/auth-stepper.blade.php` | Four balance cards (Earnings, Withdrawals), the bKash / Nagad / Rocket / bank mark, and the password reset's step indicator. |
| `resources/views/filament/reseller/columns/order-parcel.blade.php`, `partials/copy-tracking-link.blade.php` | Desktop Parcel ID cell and the copy-tracking-link button (also used by the phone card and the order sheet). |
| `resources/views/filament/reseller/pages/partials/order-detail.blade.php` | The order sheet (timeline, courier, customer, items, accounts), opened by the Orders View button. |
| `resources/views/filament/reseller/language-toggle.blade.php` | BN \| EN switch in the portal's top bar on every signed-in page (`ResellerPanelProvider::languageToggle()`); keeps the current URL's query string. |
| `app/Support/ResellerReturningVisitor.php` | What the portal host's front page (`/`) does for a visitor: signed in -> dashboard, signed in before (cookie `reseller_portal_known`, set on every `customer` login by a listener in `AppServiceProvider`) -> sign-in page, new -> landing page; `/portal/guide` is always the landing page. |
| `app/Services/ResellerStaffEntryService.php`, `app/Support/ResellerStaffPreview.php`, `app/Http/Controllers/Admin/ResellerPortalOpenController.php`, `app/Http/Controllers/Reseller/ResellerStaffEntryController.php` | Staff "Open portal as reseller": one-time token from the dashboard, session marker + banner in the portal, audit attributed to the staff member. Button: `Resellers/Actions/ResellerPortalOpenAction.php`. |
| `app/Support/ResellerStoreSetup.php` | How far a reseller got with decorating their store (header, footer, look: none / partial / done), the 24-hour "remind me later", and the colour helpers. |
| `app/Support/ResellerPortalGuide.php` | The video guide's step list (scene, lit-up target, action, which pages it belongs to, overview or not, translated texts) and the page-key map; `OVERVIEW_STEP_MS` and `PAGE_STEP_MS` are both 3000 (owner 2026-11-07); the Products page has 9 steps and Create order 14. |
| `resources/views/filament/reseller/guide/overlay.blade.php`, `guide/scenes.blade.php`, `guide/scenes/*.blade.php`, `guide/button.blade.php`, `components/reseller-guide/shell.blade.php` | The player (phone with an iframe, spotlight, tap, subtitles, progress bar), the first-login welcome pop-up, the screens it plays on and the header Guide button. The screens are copies of the real portal pages' markup with example data (scenes dash, store, products, products-bulk, create, create-own, orders, fraud, payout, profile, earn, wd), wrapped by the shell (the portal's own top-bar partials and `bottom-nav`), fetched from `GET portal/guide-scenes` (`ResellerPortalGuideController::scenes`) and drawn by the portal's own stylesheets inside the iframe. When a portal page changes look, update its scene. Marks: `rg-*` ids, `data-rg-fill|show|hide|v1|v2`. Rendered by `ResellerPanelProvider::guideOverlay()` (BODY_END) and `guideButton()` (PAGE_HEADER_ACTIONS_AFTER per page; Products draws its own button in its summary strip). Approved resellers only. Styles: `rg-*` at the end of `portal-ui.css`. |
| `app/Http/Controllers/Reseller/ResellerPortalGuideController.php` | `POST portal/guide-seen` (name `filament.reseller.guide-seen`): stores `customers.reseller_guide_seen_at` once the reseller answers the welcome pop-up. |

### Migrations (name pattern only)
- Find a table's migrations by searching `database/migrations/` for the table name: several tables are created together in one migration, so the file name does not always match the table.
- `database/migrations/*create_reseller_commissions_table.php`
- `database/migrations/*create_reseller_deposit_entries_table.php`
- `database/migrations/*create_reseller_payout_requests_table.php`
- `database/migrations/*create_reseller_payout_accounts_table.php`
- `database/migrations/*create_reseller_products_table.php`
- `database/migrations/*add_reseller_*_to_customers_table.php`

### Tests
| Path | What it does |
| --- | --- |
| `tests/Feature/ResellerPortalPagesRedesignTest.php` | Tests the redesigned pages: stage and status chips, phone cards, order sheet content, create order sections and bar, withdrawal sheet with saved accounts, payout cards, My Store link card, profile card, reset stepper. |
| `tests/Feature/ResellerPortalTest.php` | Tests portal login, dashboard access, and status gates. |
| `tests/Feature/ResellerCommissionTest.php` | Tests commission margin math, pending states, and release upon delivery. |
| `tests/Feature/ResellerCustomDomainTest.php` | Tests domain mapping and `/tls-ask` endpoint verification. |
| `tests/Feature/ResellerDepositAdminTest.php` | Tests security deposit ledger adjustments and balance tracking. |
| `tests/Feature/ResellerOwnCourierOrderTest.php` | Tests order fulfillment using reseller-owned courier merchant accounts. |
| `tests/Feature/ResellerPortalCreateOrderTest.php` | Tests dropship order submission from the reseller portal. |
| `tests/Feature/ResellerPortalPasswordResetTest.php` | Tests password reset workflows and token verification. |
| `tests/Feature/ResellerStorefrontTest.php` | Tests branded affiliate store rendering on custom subdomains. |
| `tests/Feature/ResellerVariationPricingTest.php` | Tests variant price overrides and suggested price fallbacks. |
| `tests/Feature/ResellerLevelsTest.php` | Tests levels, the level's return charge and minimum withdrawal, and company isolation. |
| `tests/Feature/ResellerNotificationsTest.php` | Tests the three reseller SMS, empty texts, opt-outs and no repeats. |
| `tests/Feature/ResellerSalesReportTest.php` | Tests the sales report figures and access. |
| `tests/Feature/ResellerPortalFrontPageTest.php` | Tests the front page by visitor: new -> landing, signed in -> dashboard, returned -> sign-in, the cookie and who may set it. |
| `tests/Feature/ResellerLandingPageTest.php` | Tests the landing page at the portal host, its footer from the Next.js site, the questions and answers, the Bangla switch, the banner picture setting and the shipped font. |
| `tests/Feature/ResellerAppAlertsTest.php` | Tests the staff alerts for a new application / an approval (permission, company, no repeats), the reseller bell for the five moments, and the panel's notification bell. |
| `tests/Feature/ResellerPwaTest.php` | Tests the manifest, icons (sizes, logo / bag), service worker headers, the tags and install card on portal pages and the landing page, and the shop-host 404. |
| `tests/Feature/ResellerGuidePageTest.php` | Tests the guide content, money figures and the switch that turns the landing page off. |

## Routes and panels
- **Panels**:
  - `reseller` portal panel: URL prefix `portal`, provider: `App\Providers\Filament\ResellerPanelProvider`, panel ID `reseller`.
  - `admin` panel: Resellers Cluster (`admin/resellers/*`).
- **HTTP Routes**:
  - `GET|HEAD internal/tls-ask` (name `internal.tls-ask`) -> `App\Http\Controllers\TlsAskController`
  - `GET|HEAD /` on a reseller portal host (name `marketing.home`, `HomeController` hands over; `ResellerReturningVisitor` first redirects a signed-in or returning reseller) and `GET|HEAD portal/guide` (name `reseller.portal.guide`) -> `App\Http\Controllers\Reseller\ResellerGuideController`
  - `GET|HEAD portal/products/{product}/photos` (name `reseller.portal.products.photos`) -> `App\Http\Controllers\Reseller\ResellerProductPhotosController`
  - `GET|HEAD portal/orders/payment/{payment}/return` (name `reseller.portal.orders.payment-return`) -> `App\Http\Controllers\Reseller\ResellerOnlinePaymentReturnController`
  - `GET|HEAD portal/manifest.webmanifest` (name `filament.reseller.pwa.manifest`), `GET|HEAD portal/pwa/icon-{variant}.png` (`filament.reseller.pwa.icon`, variant `180|192|512|maskable`), `GET|HEAD portal/sw.js` (`filament.reseller.pwa.service-worker`) -> `App\Http\Controllers\Reseller\ResellerPwaController`
  - `POST portal/guide-seen` (name `filament.reseller.guide-seen`) -> `App\Http\Controllers\Reseller\ResellerPortalGuideController@seen`
  - `GET portal/guide-scenes` (name `filament.reseller.guide-scenes`) -> `ResellerPortalGuideController@scenes` (the guide's screens, approved resellers only)
  - `GET|HEAD portal/register` (name `filament.reseller.auth.register`) -> `App\Filament\Reseller\Pages\Auth\Apply`
  - `GET|HEAD portal/login` (name `filament.reseller.auth.login`) -> `App\Filament\Reseller\Pages\Auth\Login`
  - `GET|HEAD portal/password-reset/request` (name `filament.reseller.auth.password-reset.request`) -> `App\Filament\Reseller\Pages\Auth\ForgotPassword`
  - `GET|HEAD portal/password-reset/reset` (name `filament.reseller.auth.password-reset.reset`) -> `App\Filament\Reseller\Pages\Auth\ResetPasswordByLink`
  - `GET|HEAD reseller` (name `storefront.reseller.show`) -> `App\Http\Controllers\Storefront\ResellerController@show`
  - `POST reseller` (name `storefront.reseller.store`) -> `App\Http\Controllers\Storefront\ResellerController@store`

## Data
- `customers`: Serves as reseller entity. Key reseller columns: `id`, `company_id`, `name`, `phone`, `email`, `reseller_status`, `business_name`, `reseller_note`, `reseller_slug`, `reseller_store_name`, `reseller_subdomain`, `reseller_custom_domain`, `reseller_custom_domain_verified_at`, `reseller_logo`, `reseller_logo_dark`, `reseller_subdomain_changed_at`, `reseller_subdomain_live_at`, `created_at`, `updated_at`.
- `customers.reseller_guide_seen_at` (nullable timestamp): when the reseller answered the welcome pop-up; NULL = show it. Approved resellers that existed when the column was added were set to the migration time.
- `reseller_commissions`: Commission transactions. Key columns: `id`, `company_id`, `order_id`, `customer_id`, `sales_amount`, `base_amount`, `amount`, `status`, `payable_at`, `created_at`, `updated_at`.
- `reseller_deposit_entries`: Security deposit ledger. Key columns: `id`, `company_id`, `customer_id`, `order_id`, `storefront_payment_id`, `type`, `amount`, `note`, `created_by`, `created_at`, `updated_at`.
- `reseller_payout_requests`: Withdrawal requests. Key columns: `id`, `company_id`, `customer_id`, `amount`, `method`, `account_details` (JSON), `status`, `payment_reference`, `admin_note`, `processed_by`, `voucher_id`, `approved_at`, `paid_at`, `created_at`, `updated_at`.
- `reseller_payout_accounts`: Beneficiary payout details. Key columns: `id`, `company_id`, `customer_id`, `method`, `account_details` (JSON), `label`, `is_default`, `created_at`, `updated_at`.
- `reseller_levels`: Company-made levels. Key columns: `id`, `company_id`, `name` (unique per company), `sort_order`, `return_charge` and `min_withdrawal` (nullable = company amount), timestamps; `customers.reseller_level_id` (nullable, `nullOnDelete`).
- `storefront_settings.reseller_banner_image` (nullable path): the picture of the website footer's "Become a reseller" button; empty means the standard banner `public/images/reseller-program-banner.png`.
- `storefront_settings` reseller SMS texts: `reseller_message_approved`, `reseller_message_profit_payable`, `reseller_message_payout_paid`, `reseller_message_balance_taken`, `reseller_message_balance_returned` (nullable); `reseller_payout_user_id` (nullable user: who pays the withdrawals).
- `reseller_products`: Per-reseller pricing overrides. Key columns: `id`, `customer_id`, `product_id`, `is_active`, `price`, `variant_prices` (JSON), `created_at`, `updated_at`.

## Rules that matter
- **Approved Status Requirement**: A customer account must have `reseller_status = 'approved'` to log into the `/portal` panel or sell via an affiliate store. Pending or suspended accounts are redirected to informational holding screens. Enforced by `app/Filament/Reseller/Concerns/ForApprovedResellers.php` and `app/Models/Customer.php`.
- **Portal Domain Isolation**: The reseller portal is served on `reseller.<company-domain>` or a designated custom portal domain. `RestrictPortalHosts` middleware enforces that `/portal` paths return 404 on normal storefront/admin hosts, and non-portal requests return 404 on portal hosts. Enforced by `app/Http/Middleware/RestrictPortalHosts.php`.
- **Commission Settlement Lifecycle**: Commission margin equals `(order_sale_price - wholesale_price)`. It is created in `pending` state upon order placement, becomes `earned` only after the courier confirms parcel delivery, and is immediately voided if the parcel is returned or cancelled. Enforced by `app/Services/ResellerCommissionService.php`.
- **Products with no wholesale rate in the portal**: On Create order / Edit order a **simple** product without a wholesale tier uses its normal (suggested) price as the floor; the reseller may type a higher customer price and the difference is their commission (`ResellerOrderPlacementService::resolveLines()` / `planEdit()` and `CreateOrder`/`EditOrder` field state). A variation with no price of its own still cannot be sold.
- **Explicit reseller wholesale rate (owner request 2026-11-11)**: `products.reseller_wholesale_rate` / `product_variants.reseller_wholesale_rate` (nullable decimals) override the derived wholesale rate; the company's `reseller_cost_per_unit` is still added. `Product::resellerWholesaleRate()` and `ProductVariant::resellerCost()` read them, so `ResellerPricing`, the portal Products/Create order/Edit order pages, the storefront and `ResellerOrderAssignmentService` all agree. The admin fields are on the product form and variation repeater, and the Product/Variation selling price lists, placed **before** Suggested selling price. Empty keeps the old lowest-tier / variation-sale-price rule.
- **Variation Pricing Precedence**: Products with variants require selling prices. `ResellerVariationPriceResource` allows admins to set suggested selling prices on `product_variants`. If no suggested price is defined by admin, the variation is hidden from reseller storefronts until the reseller sets an explicit custom price. Enforced by `app/Filament/Resources/ResellerVariationPrices/ResellerVariationPriceResource.php` and `app/Services/ResellerPricing.php`.
- **Own-Courier Operations**: If a reseller enables `reseller_uses_own_courier = true`, dropship orders are booked under the reseller's carrier credentials; the company does not collect COD from the courier, and courier delivery fee risk is borne by the reseller. Enforced by `app/Services/ResellerOwnCourierService.php`.
- **Automated SSL Certificate Authorization**: When a reseller connects a custom domain or subdomain, Caddy's on-demand TLS queries `/internal/tls-ask`. The endpoint verifies the domain belongs to an approved reseller before returning HTTP 200, preventing unauthorized domain SSL issuance. Enforced by `app/Http/Controllers/TlsAskController.php`.

## Links to other modules
- **core-platform.md**: Panel configuration in `ResellerPanelProvider` hooks into `SetCurrentCompany` and tenant context services.
- **catalog-inventory.md**: Resellers view wholesale pricing and live stock levels from `Product` and `ProductVariant`.
- **sales-orders-couriers.md**: Reseller dropship orders create standard records in `Order`, with special reseller profit attributes and courier bookings.
- **accounts-finance.md**: Approved payout withdrawals generate accounting debit vouchers through `VoucherService` and `ResellerPayoutService`.
- **storefront-blade.md**: The Blade storefront renders reseller-branded shops when accessed via custom reseller subdomains.

## Related docs
- `docs/api/reseller-api.md` — the StorX reseller panel's API; `ResellerCatalogService` is the one place that puts a product in a reseller's store or saves their price.
- `ResellerApplicationService` saves an application from the portal's form and the StorX panel; changing a password anywhere through `CustomerAccountService` also ends website and StorX logins.
- `Api\V1\Reseller\OrderEditController` and `FraudCheckController` — changing and printing an order and the courier check in the StorX panel, with the portal's own services (`canEdit()`, `quoteEdit()`, `updateOrder()`, `ExternalCourierFraudService`).
- `ResellerShopReportService` (profit report, stock insight) and `ResellerTeamService` (adding staff) serve both the portal's pages and the StorX panel (`Api\V1\Reseller\{ReportController,TeamController}`); `CouponController` and `AlertController` are the panel's coupons and notifications.
- `docs/api/store-api.md` — StorX stores. `StorxStoreAddress` holds the rules for `customers.storx_label`; `ResellerStoreCatalog` what a store shows; `ResellerStoreCartResolver` the prices of a cart; `ResellerPricing::activate()` is on for the whole request (`ResolveStorxStore`).
- `13_RESELLER_PORTAL_PLAN.md` — Original architecture specification for the standalone reseller portal.
- `docs/reseller-subdomain-setup.md` — DNS configuration guide for subdomains and custom domains.

- **Extra shipments (2026-11-15):** a reseller records something sent to the customer afterwards (missing item, bag, gift) with photo/video proof on an own-courier / zero-condition order — `Orders` action `extraShipment` → `OrderExtraShipmentService::record()`; the order sheet lists them (`order-detail.blade.php`, `filament/orders/extra-shipment-proofs`). A delivery charge the store pays on a reseller's order is a `ResellerDepositEntry::TYPE_EXTRA_SHIPMENT` debit.
