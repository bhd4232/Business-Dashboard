<?php

use App\Http\Controllers\Api\AndroidReleaseUploadController;
use App\Http\Controllers\Api\ImsWebReleaseUploadController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\Reseller\AccountController as ResellerAccountController;
use App\Http\Controllers\Api\V1\Reseller\AlertController as ResellerAlertController;
use App\Http\Controllers\Api\V1\Reseller\AuthController as ResellerAuthController;
use App\Http\Controllers\Api\V1\Reseller\CouponController as ResellerCouponController;
use App\Http\Controllers\Api\V1\Reseller\CustomerController as ResellerCustomerController;
use App\Http\Controllers\Api\V1\Reseller\FraudCheckController as ResellerFraudCheckController;
use App\Http\Controllers\Api\V1\Reseller\MoneyController as ResellerMoneyController;
use App\Http\Controllers\Api\V1\Reseller\OrderController as ResellerOrderController;
use App\Http\Controllers\Api\V1\Reseller\OrderEditController as ResellerOrderEditController;
use App\Http\Controllers\Api\V1\Reseller\OrderImportController as ResellerOrderImportController;
use App\Http\Controllers\Api\V1\Reseller\ProductController as ResellerProductController;
use App\Http\Controllers\Api\V1\Reseller\ReportController as ResellerReportController;
use App\Http\Controllers\Api\V1\Reseller\SelfServiceController as ResellerSelfServiceController;
use App\Http\Controllers\Api\V1\Reseller\StoreController as ResellerStoreSetupController;
use App\Http\Controllers\Api\V1\Reseller\ReferralTeamController as ResellerReferralTeamController;
use App\Http\Controllers\Api\V1\Reseller\TeamController as ResellerTeamController;
use App\Http\Controllers\Api\V1\Store\StoreCheckoutController;
use App\Http\Controllers\Api\V1\Store\StoreController;
use App\Http\Controllers\Api\V1\StorefrontAccountAuthController;
use App\Http\Controllers\Api\V1\StorefrontAccountController;
use App\Http\Controllers\Api\V1\StorefrontBlogArticleController;
use App\Http\Controllers\Api\V1\StorefrontBlogController;
use App\Http\Controllers\Api\V1\StorefrontBlogEngagementController;
use App\Http\Controllers\Api\V1\StorefrontCheckoutController;
use App\Http\Controllers\Api\V1\StorefrontContentController;
use App\Http\Controllers\Api\V1\StorefrontController;
use App\Http\Controllers\Api\V1\StorefrontFormCaptureController;
use App\Http\Controllers\Api\V1\StorefrontOrderTrackingController;
use App\Http\Controllers\Api\V1\StorefrontPortalController;
use App\Http\Controllers\Api\V1\StorefrontQuoteRequestController;
use App\Http\Controllers\Api\V1\StorefrontReviewController;
use App\Http\Controllers\Api\V1\SupplierImportController;
use App\Http\Controllers\Api\V1\SupplierImportMediaController;
use App\Http\Controllers\Api\V1\SupplierImportPairController;
use App\Http\Controllers\Api\MobileApp\AuthController as MobileAppAuthController;
use App\Http\Controllers\Api\MobileApp\CodeController as MobileAppCodeController;
use App\Http\Controllers\Api\MobileApp\JoinController as MobileAppJoinController;
use App\Http\Controllers\Api\MobileApp\InvestorController as MobileAppInvestorController;
use App\Http\Controllers\Api\MobileApp\InvestorRequestsController as MobileAppInvestorRequestsController;
use App\Http\Controllers\Api\MobileApp\InvestorAccountController as MobileAppInvestorAccountController;
use App\Http\Controllers\Api\MobileApp\InvestorFeedController as MobileAppInvestorFeedController;
use App\Http\Controllers\Api\MobileApp\InvestorKycController as MobileAppInvestorKycController;
use App\Http\Controllers\Api\MobileApp\OfficeController as MobileAppOfficeController;
use App\Http\Controllers\Api\MobileApp\OfficeCourierController as MobileAppOfficeCourierController;
use App\Http\Controllers\Api\MobileApp\OfficeEmailSmsController as MobileAppOfficeEmailSmsController;
use App\Http\Controllers\Api\MobileApp\OfficeInventoryController as MobileAppOfficeInventoryController;
use App\Http\Controllers\Api\MobileApp\OfficeWarehouseController as MobileAppOfficeWarehouseController;
use App\Http\Controllers\Api\MobileApp\OfficeCeoQuotationsController as MobileAppOfficeCeoQuotationsController;
use App\Http\Controllers\Api\MobileApp\OfficeQuotationPortalController as MobileAppOfficeQuotationPortalController;
use App\Http\Controllers\Api\MobileApp\OfficeTradeController as MobileAppOfficeTradeController;
use App\Http\Controllers\Api\MobileApp\OfficeTradeImportController as MobileAppOfficeTradeImportController;
use App\Http\Controllers\Api\MobileApp\OfficeTradeMoneyController as MobileAppOfficeTradeMoneyController;
use App\Http\Controllers\Api\MobileApp\OfficeTradeSetupController as MobileAppOfficeTradeSetupController;
use App\Http\Controllers\Api\MobileApp\OfficeTradeSalesController as MobileAppOfficeTradeSalesController;
use App\Http\Controllers\Api\MobileApp\OfficeOrdersController as MobileAppOfficeOrdersController;
use App\Http\Controllers\Api\MobileApp\OfficeQuotationsController as MobileAppOfficeQuotationsController;
use App\Http\Controllers\Api\MobileApp\OfficeProductsController as MobileAppOfficeProductsController;
use App\Http\Controllers\Api\MobileApp\OfficeReportsController as MobileAppOfficeReportsController;
use App\Http\Controllers\Api\MobileApp\OfficeWebsiteController as MobileAppOfficeWebsiteController;
use App\Http\Controllers\Api\MobileApp\OfficeWebsiteStaffController as MobileAppOfficeWebsiteStaffController;
use App\Http\Controllers\Api\MobileApp\OfficeWebsiteContentController as MobileAppOfficeWebsiteContentController;
use App\Http\Controllers\Api\MobileApp\OfficeWebsiteProductController as MobileAppOfficeWebsiteProductController;
use App\Http\Controllers\Api\MobileApp\OfficeStaffSheetController as MobileAppOfficeStaffSheetController;
use App\Http\Controllers\Api\MobileApp\OfficeInvestorManageController as MobileAppOfficeInvestorManageController;
use App\Http\Controllers\Api\MobileApp\OfficeResellersController as MobileAppOfficeResellersController;
use App\Http\Controllers\Api\MobileApp\OfficeAccountsController as MobileAppOfficeAccountsController;
use App\Http\Controllers\Api\MobileApp\OfficeAccountsImportsController as MobileAppOfficeAccountsImportsController;
use App\Http\Controllers\Api\MobileApp\OfficeSupplierAccountController as MobileAppOfficeSupplierAccountController;
use App\Http\Controllers\Api\MobileApp\OfficeScanParcelsController as MobileAppOfficeScanParcelsController;
use App\Http\Controllers\Api\MobileApp\OfficeScanReturnsController as MobileAppOfficeScanReturnsController;
use App\Http\Controllers\Api\MobileApp\OfficeRecordsController as MobileAppOfficeRecordsController;
use App\Http\Controllers\Api\MobileApp\OfficeGroupsController as MobileAppOfficeGroupsController;
use App\Http\Controllers\Api\MobileApp\OfficeReviewController as MobileAppOfficeReviewController;
use App\Http\Controllers\Api\MobileApp\OfficeMoneyOutController as MobileAppOfficeMoneyOutController;
use App\Http\Controllers\Api\MobileApp\OfficeProposalSupportController as MobileAppOfficeProposalSupportController;
use App\Http\Controllers\Api\MobileApp\OfficeSettleController as MobileAppOfficeSettleController;
use App\Http\Controllers\Api\MobileApp\OfficeOutreachController as MobileAppOfficeOutreachController;
use App\Http\Controllers\Api\MobileApp\ProfileController as MobileAppProfileController;
use App\Http\Controllers\Api\MobileApp\PushController as MobileAppPushController;
use App\Http\Controllers\SupportChatController;
use App\Http\Middleware\AuthenticateResellerPortal;
use App\Http\Middleware\AuthenticateMobileApp;
use App\Http\Middleware\EnsureMobileImsOfficeAccess;
use App\Http\Middleware\AuthenticateStorefrontCustomer;
use App\Http\Middleware\AuthenticateSupplierImportToken;
use App\Http\Middleware\EnsureNextjsSiteEnabled;
use App\Http\Middleware\EnsureStorefrontAccountsEnabled;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RequireResellerModule;
use App\Http\Middleware\ResolveCompanyFromApiKey;
use App\Http\Middleware\ResolveStorxStore;
use App\Http\Controllers\Api\V1\Store\StorxDomainController;
use App\Http\Middleware\SetStorefrontApiLocale;
use App\Models\CompanyApiKey;
use App\Services\SupportChat\SupportSurface;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| External Website Integration API (v1)
|--------------------------------------------------------------------------
|
| Server-to-server routes for an external company website (e.g. Tasneem
| Knitting Industry's) to sync products/stock, submit orders and inquiries,
| and read order status. Auth is a per-company Bearer API key (see
| CompanyApiKey + ResolveCompanyFromApiKey), which also sets CompanyContext
| for the rest of the request — every route below relies on that.
|
| See docs/api/website-integration.md and
| docs/api/website-integration.openapi.yaml for the external-facing contract.
*/

Route::prefix('v1')
    ->middleware(['throttle:120,1', ResolveCompanyFromApiKey::class])
    ->group(function (): void {
        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/{sku}', [ProductController::class, 'show']);
        Route::patch('products/{sku}', [ProductController::class, 'update']);

        Route::post('orders', [OrderController::class, 'store']);
        Route::get('orders/{order_number}', [OrderController::class, 'show']);

        Route::post('leads', [LeadController::class, 'store']);
    });

/*
|--------------------------------------------------------------------------
| Android app build upload (CI) — owner request 2026-11-16
|--------------------------------------------------------------------------
|
| The CI job posts every APK it builds here with the Bearer token a super admin
| generated on Settings → App releases. The build is kept as a draft until a super
| admin publishes it. See docs/android-app-update.md.
*/

Route::post('android-releases', AndroidReleaseUploadController::class)
    ->middleware(['throttle:20,1', ForceJsonResponse::class])
    ->name('api.android-releases.store');

/*
|--------------------------------------------------------------------------
| IMS app web build upload (CI) — owner 2026-12-16
|--------------------------------------------------------------------------
|
| The CI job posts every web build of the IMS app (ZamZam One for iPhone) here,
| with the same Bearer token as the APK. It goes live at /zamzam-one/ at once.
| See docs/mobile-app/WEB-IPHONE-PLAN.md §5b.
*/

Route::post('ims-web-releases', ImsWebReleaseUploadController::class)
    ->middleware(['throttle:20,1', ForceJsonResponse::class])
    ->name('api.ims-web-releases.store');

/*
|--------------------------------------------------------------------------
| Supplier purchase import API (v1) — Alibaba / 1688 browser extension
|--------------------------------------------------------------------------
|
| The extension pairs once with a 6-digit code from Purchasing → Supplier
| import, then posts product pages with its Bearer token. No scraping runs
| on the server; the extension reads the page the owner is already looking
| at. See browser-extension/README.md.
*/

Route::prefix('v1/purchase-import')
    ->middleware(['throttle:60,1', ForceJsonResponse::class])
    ->group(function (): void {
        Route::post('pair', SupplierImportPairController::class)->middleware('throttle:10,1');

        Route::middleware(AuthenticateSupplierImportToken::class)->group(function (): void {
            Route::post('items', [SupplierImportController::class, 'store']);
            Route::post('media', [SupplierImportMediaController::class, 'store']);
        });
    });

/*
|--------------------------------------------------------------------------
| IMS Android app API (v1) — owner request 2026-12-06
|--------------------------------------------------------------------------
|
| The native IMS app (ims-app/) talks to the ERP only here. One sign-in for
| everyone: e-mail = staff (office side), phone = investor (investor side).
| Bearer token from MobileAppToken; AuthenticateMobileApp re-checks on every
| request that the person may still sign in. Figures come from the same
| services as the web /office and /investor panels.
| See docs/mobile-app/TRD.md §2.
*/

Route::prefix('v1/app')
    ->middleware(['throttle:120,1', ForceJsonResponse::class])
    ->group(function (): void {
        Route::post('auth/login', [MobileAppAuthController::class, 'login'])->middleware('throttle:app-sign-in');
        // Investor one-time codes: sign in by SMS code, forgot password (docs/mobile-app/TRD.md §2).
        // The group's throttle counts on the same key, so 6 here is about 3 sends a minute;
        // a repeat within a minute re-uses the code already sent anyway.
        Route::get('auth/code-options', [MobileAppCodeController::class, 'options']);
        Route::post('auth/code/send', [MobileAppCodeController::class, 'sendSignInCode'])->middleware('throttle:6,1');
        Route::post('auth/code/verify', [MobileAppCodeController::class, 'signInWithCode'])->middleware('throttle:app-sign-in');
        Route::post('auth/password/send', [MobileAppCodeController::class, 'sendResetCode'])->middleware('throttle:6,1');
        Route::post('auth/password/reset', [MobileAppCodeController::class, 'resetPassword'])->middleware('throttle:10,1');

        // Joining with an office invite link (C6): link info, code, details. The token travels in the body, never in a URL.
        Route::post('join/info', [MobileAppJoinController::class, 'info'])->middleware('throttle:20,1');
        Route::post('join/code/send', [MobileAppJoinController::class, 'sendCode'])->middleware('throttle:6,1');
        Route::post('join/code/verify', [MobileAppJoinController::class, 'verifyCode'])->middleware('throttle:10,1');
        Route::post('join/complete', [MobileAppJoinController::class, 'complete'])->middleware('throttle:6,1');

        Route::middleware(AuthenticateMobileApp::class)->group(function (): void {
            Route::post('auth/logout', [MobileAppAuthController::class, 'logout']);
            Route::get('me', [MobileAppAuthController::class, 'me']);
            // Profile and password change, both sides (C10). Guessing is stopped by the
            // web's own per-account limiter in the controller; no extra route throttle,
            // which would share the IP key with sign-in and lock sign-in out.
            Route::get('profile', [MobileAppProfileController::class, 'show']);
            Route::post('profile/password', [MobileAppProfileController::class, 'changePassword']);
            Route::post('profile/username', [MobileAppProfileController::class, 'setUsername']);
            Route::get('profile/photo', [MobileAppProfileController::class, 'photo']);
            Route::post('profile/photo', [MobileAppProfileController::class, 'setPhoto']);
            Route::delete('profile/photo', [MobileAppProfileController::class, 'removePhoto']);
            // The phone's Firebase token, so the ERP can push news (sign-out and expiry end it with the sign-in).
            Route::post('push/token', [MobileAppPushController::class, 'store'])->middleware('throttle:30,1');
            Route::delete('push/token', [MobileAppPushController::class, 'destroy']);
        });

        Route::prefix('office')->middleware(AuthenticateMobileApp::class.':office')->group(function (): void {
            // Bell notifications belong to every signed-in staff member (ERP + IMS).
            Route::get('notifications', [MobileAppOfficeController::class, 'notifications']);
            Route::post('notifications/read-all', [MobileAppOfficeController::class, 'readAllNotifications'])->middleware('throttle:30,1');
            Route::post('notifications/{notification}/read', [MobileAppOfficeController::class, 'readNotification'])->middleware('throttle:120,1');

            // ERP Orders & Customers (sales.view / sales.create / sales.update; independent of ims.office.access).
            Route::get('orders', [MobileAppOfficeOrdersController::class, 'orders']);
            Route::get('orders/create-options', [MobileAppOfficeOrdersController::class, 'createOptions']);
            Route::post('orders/{company}', [MobileAppOfficeOrdersController::class, 'store'])->whereNumber('company')->middleware('throttle:20,1');
            // Scan parcels (ERP audit A5): the website's batch move, in the app.
            Route::get('orders/{company}/scan', [MobileAppOfficeScanParcelsController::class, 'find'])->whereNumber('company')->middleware('throttle:120,1');
            Route::post('orders/{company}/scan/move', [MobileAppOfficeScanParcelsController::class, 'move'])->whereNumber('company')->middleware('throttle:20,1');
            // Scan returns (ERP audit A5, part 2): the website's count of what came back.
            Route::get('orders/{company}/returns-scan', [MobileAppOfficeScanReturnsController::class, 'find'])->whereNumber('company')->middleware('throttle:120,1');
            Route::post('orders/{company}/returns-scan/{order}/mark', [MobileAppOfficeScanReturnsController::class, 'mark'])->whereNumber(['company', 'order'])->middleware('throttle:30,1');
            Route::post('orders/{company}/returns-scan/{order}/count', [MobileAppOfficeScanReturnsController::class, 'count'])->whereNumber(['company', 'order'])->middleware('throttle:30,1');
            Route::post('orders/{company}/returns-scan/{order}/parcel', [MobileAppOfficeScanReturnsController::class, 'parcel'])->whereNumber(['company', 'order'])->middleware('throttle:30,1');
            Route::get('orders/{company}/{order}', [MobileAppOfficeOrdersController::class, 'show'])->whereNumber(['company', 'order']);
            Route::get('orders/{company}/{order}/summary-pdf', [MobileAppOfficeOrdersController::class, 'summaryPdf'])->whereNumber(['company', 'order']);
            Route::post('orders/{company}/{order}/stage', [MobileAppOfficeOrdersController::class, 'transitionStage'])->whereNumber(['company', 'order'])->middleware('throttle:30,1');
            Route::post('orders/{company}/{order}/payment', [MobileAppOfficeOrdersController::class, 'recordPayment'])->whereNumber(['company', 'order'])->middleware('throttle:30,1');
            Route::post('orders/{company}/{order}/book-courier', [MobileAppOfficeOrdersController::class, 'bookCourier'])->whereNumber(['company', 'order'])->middleware('throttle:20,1');
            Route::post('orders/{company}/{order}/handover', [MobileAppOfficeOrdersController::class, 'handover'])->whereNumber(['company', 'order'])->middleware('throttle:30,1');
            // Quick sale & quotation from the Staff home's "+" (owner 2026-12-27): crm.view / crm.manage, + sales.create to sell.
            Route::get('quotations', [MobileAppOfficeQuotationsController::class, 'index']);
            Route::get('quotations/create-options', [MobileAppOfficeQuotationsController::class, 'createOptions']);
            Route::post('quotations/{company}', [MobileAppOfficeQuotationsController::class, 'store'])->whereNumber('company')->middleware('throttle:20,1');
            Route::get('quotations/{company}/{quotation}', [MobileAppOfficeQuotationsController::class, 'show'])->whereNumber(['company', 'quotation']);
            Route::get('quotations/{company}/{quotation}/pdf', [MobileAppOfficeQuotationsController::class, 'pdf'])->whereNumber(['company', 'quotation'])->middleware('throttle:30,1');
            Route::post('quotations/{company}/{quotation}/convert', [MobileAppOfficeQuotationsController::class, 'convert'])->whereNumber(['company', 'quotation'])->middleware('throttle:20,1');
            Route::get('customers', [MobileAppOfficeOrdersController::class, 'customers']);
            Route::get('customers/{company}/{customer}', [MobileAppOfficeOrdersController::class, 'customerShow'])->whereNumber(['company', 'customer']);
            Route::post('customers/{company}/{customer}/payments', [MobileAppOfficeOrdersController::class, 'recordCustomerPayment'])->whereNumber(['company', 'customer'])->middleware('throttle:20,1');

            // ERP Inventory, Purchases & Suppliers (inventory.* / purchasing.*; independent of ims.office.access).
            Route::get('inventory/stock', [MobileAppOfficeInventoryController::class, 'stock']);
            Route::get('inventory/{company}/products/{product}/card', [MobileAppOfficeInventoryController::class, 'stockCard'])->whereNumber(['company', 'product']);
            Route::post('inventory/{company}/adjust', [MobileAppOfficeInventoryController::class, 'adjust'])->whereNumber('company')->middleware('throttle:30,1');
            Route::post('inventory/{company}/transfer', [MobileAppOfficeInventoryController::class, 'transfer'])->whereNumber('company')->middleware('throttle:30,1');
            Route::get('purchases', [MobileAppOfficeInventoryController::class, 'purchases']);
            Route::get('purchases/{company}/{purchase}', [MobileAppOfficeInventoryController::class, 'purchaseShow'])->whereNumber(['company', 'purchase']);
            Route::post('purchases/{company}/{purchase}/advance', [MobileAppOfficeInventoryController::class, 'purchaseAdvance'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::post('purchases/{company}/{purchase}/step-date', [MobileAppOfficeInventoryController::class, 'purchaseStepDate'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::get('suppliers', [MobileAppOfficeInventoryController::class, 'suppliers']);

            // ERP Products (inventory.view / inventory.create / inventory.update; independent of ims.office.access).
            Route::get('products', [MobileAppOfficeProductsController::class, 'index']);
            Route::get('products/categories', [MobileAppOfficeProductsController::class, 'categories']);
            Route::get('products/{company}/{product}', [MobileAppOfficeProductsController::class, 'show'])->whereNumber(['company', 'product']);
            Route::post('products/{company}', [MobileAppOfficeProductsController::class, 'store'])->whereNumber('company')->middleware('throttle:20,1');
            Route::patch('products/{company}/{product}', [MobileAppOfficeProductsController::class, 'update'])->whereNumber(['company', 'product'])->middleware('throttle:30,1');
            Route::post('products/{company}/{product}/image', [MobileAppOfficeProductsController::class, 'uploadImage'])->whereNumber(['company', 'product'])->middleware('throttle:20,1');

            // ERP Sales Reports & Courier / Fraud Check (independent of ims.office.access).
            Route::get('reports/sales', [MobileAppOfficeReportsController::class, 'sales']);
            // O21 Website (read only; settings.manage, like Storefront Settings on the web).
            Route::get('website', [MobileAppOfficeWebsiteController::class, 'index']);

            // Website staff work (website-admin move, step 3 part 1): leads, unfinished forms, stock desk, blog comments.
            Route::prefix('websites')->group(function (): void {
                Route::get('leads', [MobileAppOfficeWebsiteStaffController::class, 'leads']);
                Route::get('leads/{company}/{lead}', [MobileAppOfficeWebsiteStaffController::class, 'lead'])->whereNumber(['company', 'lead']);
                Route::post('leads/{company}/{lead}/contact', [MobileAppOfficeWebsiteStaffController::class, 'logContact'])->whereNumber(['company', 'lead'])->middleware('throttle:30,1');
                Route::post('leads/{company}/{lead}/follow-up', [MobileAppOfficeWebsiteStaffController::class, 'followUp'])->whereNumber(['company', 'lead'])->middleware('throttle:30,1');
                Route::post('leads/{company}/{lead}/status', [MobileAppOfficeWebsiteStaffController::class, 'leadStatus'])->whereNumber(['company', 'lead'])->middleware('throttle:30,1');
                Route::get('forms', [MobileAppOfficeWebsiteStaffController::class, 'forms']);
                Route::post('forms/{company}/{form}/status', [MobileAppOfficeWebsiteStaffController::class, 'formStatus'])->whereNumber(['company', 'form'])->middleware('throttle:30,1');
                Route::post('forms/{company}/{form}/convert', [MobileAppOfficeWebsiteStaffController::class, 'formConvert'])->whereNumber(['company', 'form'])->middleware('throttle:20,1');
                Route::get('stock', [MobileAppOfficeWebsiteStaffController::class, 'stock']);
                Route::post('stock/{company}', [MobileAppOfficeWebsiteStaffController::class, 'stockRecord'])->whereNumber('company')->middleware('throttle:30,1');
                Route::get('comments', [MobileAppOfficeWebsiteStaffController::class, 'comments']);
                Route::post('comments/{company}/{comment}/status', [MobileAppOfficeWebsiteStaffController::class, 'commentStatus'])->whereNumber(['company', 'comment'])->middleware('throttle:30,1');
                // Step 3 part 2: website content, the Next.js site's plain settings, staff sheets.
                Route::get('content', [MobileAppOfficeWebsiteContentController::class, 'types']);
                Route::get('content/{type}', [MobileAppOfficeWebsiteContentController::class, 'index'])->where('type', '[a-z_]+');
                Route::get('content/{type}/{company}/{id}', [MobileAppOfficeWebsiteContentController::class, 'show'])->where('type', '[a-z_]+')->whereNumber(['company', 'id']);
                Route::post('content/{type}/{company}', [MobileAppOfficeWebsiteContentController::class, 'store'])->where('type', '[a-z_]+')->whereNumber('company')->middleware('throttle:30,1');
                Route::patch('content/{type}/{company}/{id}', [MobileAppOfficeWebsiteContentController::class, 'update'])->where('type', '[a-z_]+')->whereNumber(['company', 'id'])->middleware('throttle:30,1');
                Route::post('content/{type}/{company}/{id}/picture', [MobileAppOfficeWebsiteContentController::class, 'picture'])->where('type', '[a-z_]+')->whereNumber(['company', 'id'])->middleware('throttle:20,1');
                Route::post('content/{type}/{company}/{id}/inline-picture', [MobileAppOfficeWebsiteContentController::class, 'inlinePicture'])->where('type', '[a-z_]+')->whereNumber(['company', 'id'])->middleware('throttle:20,1');
                Route::get('products/{company}/{product}', [MobileAppOfficeWebsiteProductController::class, 'show'])->whereNumber(['company', 'product']);
                Route::patch('products/{company}/{product}', [MobileAppOfficeWebsiteProductController::class, 'update'])->whereNumber(['company', 'product'])->middleware('throttle:30,1');
                Route::post('products/{company}/{product}/gallery', [MobileAppOfficeWebsiteProductController::class, 'gallery'])->whereNumber(['company', 'product'])->middleware('throttle:20,1');
                Route::delete('content/{type}/{company}/{id}', [MobileAppOfficeWebsiteContentController::class, 'destroy'])->where('type', '[a-z_]+')->whereNumber(['company', 'id'])->middleware('throttle:20,1');
                Route::get('settings/{company}', [MobileAppOfficeWebsiteContentController::class, 'settings'])->whereNumber('company');
                Route::patch('settings/{company}', [MobileAppOfficeWebsiteContentController::class, 'updateSettings'])->whereNumber('company')->middleware('throttle:20,1');
                Route::get('sheets', [MobileAppOfficeStaffSheetController::class, 'index']);
                Route::get('sheets/{company}/{sheet}', [MobileAppOfficeStaffSheetController::class, 'show'])->whereNumber(['company', 'sheet']);
                Route::post('sheets/{company}', [MobileAppOfficeStaffSheetController::class, 'store'])->whereNumber('company')->middleware('throttle:20,1');
                Route::patch('sheets/{company}/{sheet}', [MobileAppOfficeStaffSheetController::class, 'update'])->whereNumber(['company', 'sheet'])->middleware('throttle:60,1');
                Route::delete('sheets/{company}/{sheet}', [MobileAppOfficeStaffSheetController::class, 'destroy'])->whereNumber(['company', 'sheet'])->middleware('throttle:20,1');
            });
            Route::get('courier/bookings', [MobileAppOfficeCourierController::class, 'bookings']);
            Route::post('courier/{company}/bookings/{booking}/sync', [MobileAppOfficeCourierController::class, 'syncBooking'])->whereNumber(['company', 'booking'])->middleware('throttle:30,1');
            Route::get('courier/fraud-check', [MobileAppOfficeCourierController::class, 'fraudCheck']);
            Route::get('courier/returns', [MobileAppOfficeCourierController::class, 'returns']);
            Route::post('courier/{company}/returns/{courierReturn}/complete', [MobileAppOfficeCourierController::class, 'completeReturn'])->whereNumber(['company', 'courierReturn'])->middleware('throttle:30,1');

            // ERP Email & SMS (crm.* / marketing.* + EmailMailboxAccess; independent of ims.office.access).
            Route::get('email/threads', [MobileAppOfficeEmailSmsController::class, 'threads']);
            Route::get('email/threads/{company}/{thread}', [MobileAppOfficeEmailSmsController::class, 'showThread'])->whereNumber(['company', 'thread']);
            Route::post('email/threads/{company}/{thread}/reply', [MobileAppOfficeEmailSmsController::class, 'reply'])->whereNumber(['company', 'thread'])->middleware('throttle:20,1');
            Route::post('email/{company}/compose', [MobileAppOfficeEmailSmsController::class, 'compose'])->whereNumber('company')->middleware('throttle:20,1');
            Route::get('email/attachments/{company}/{attachment}', [MobileAppOfficeEmailSmsController::class, 'attachment'])->whereNumber(['company', 'attachment']);
            Route::post('email/mailboxes/{company}/{mailbox}/notify', [MobileAppOfficeEmailSmsController::class, 'setNotify'])->whereNumber(['company', 'mailbox'])->middleware('throttle:30,1');
            Route::get('sms/summary', [MobileAppOfficeEmailSmsController::class, 'smsSummary']);

            // ERP Resellers & Withdrawal Requests (sales.* / voucher.approve; independent of ims.office.access).
            Route::get('resellers', [MobileAppOfficeResellersController::class, 'index']);
            Route::post('resellers/{company}/{customer}/approve', [MobileAppOfficeResellersController::class, 'approve'])->whereNumber(['company', 'customer'])->middleware('throttle:30,1');
            Route::post('resellers/{company}/{customer}/reject', [MobileAppOfficeResellersController::class, 'reject'])->whereNumber(['company', 'customer'])->middleware('throttle:30,1');
            Route::get('resellers/payout-requests', [MobileAppOfficeResellersController::class, 'payoutRequests']);
            Route::post('resellers/payout-requests/{company}/{payoutRequest}/approve', [MobileAppOfficeResellersController::class, 'approvePayout'])->whereNumber(['company', 'payoutRequest'])->middleware('throttle:30,1');
            Route::post('resellers/payout-requests/{company}/{payoutRequest}/reject', [MobileAppOfficeResellersController::class, 'rejectPayout'])->whereNumber(['company', 'payoutRequest'])->middleware('throttle:30,1');

            // CEO Quotations (docs/mobile-app/CEO-QUOTATIONS-PLAN.md): read-only summary for the Executive Command Center (crm.view).
            Route::get('ceo-quotations', [MobileAppOfficeCeoQuotationsController::class, 'index']);
            Route::get('ceo-quotations/{company}/{quotation}', [MobileAppOfficeCeoQuotationsController::class, 'show'])->whereNumber(['company', 'quotation']);
            // Quotations (Noor Solar, owner 2026-12-26, docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md §4): quotations.access /
            // quotations.manage (or crm.view / crm.manage), in the person's own companies (QuotationPortalCompanies).
            // Own path: office/quotations is the Staff "+" quick quotation / sale (OfficeQuotationsController).
            Route::get('quotation-portal', [MobileAppOfficeQuotationPortalController::class, 'index']);
            Route::get('quotation-portal/options', [MobileAppOfficeQuotationPortalController::class, 'options']);
            Route::get('quotation-portal/customers', [MobileAppOfficeQuotationPortalController::class, 'customers']);
            Route::get('quotation-portal/price', [MobileAppOfficeQuotationPortalController::class, 'price']);
            Route::post('quotation-portal/{company}', [MobileAppOfficeQuotationPortalController::class, 'store'])->whereNumber('company')->middleware('throttle:30,1');
            Route::get('quotation-portal/{company}/{quotation}', [MobileAppOfficeQuotationPortalController::class, 'show'])->whereNumber(['company', 'quotation']);
            Route::put('quotation-portal/{company}/{quotation}', [MobileAppOfficeQuotationPortalController::class, 'update'])->whereNumber(['company', 'quotation'])->middleware('throttle:30,1');
            Route::post('quotation-portal/{company}/{quotation}/status', [MobileAppOfficeQuotationPortalController::class, 'status'])->whereNumber(['company', 'quotation'])->middleware('throttle:30,1');
            Route::get('quotation-portal/{company}/{quotation}/pdf', [MobileAppOfficeQuotationPortalController::class, 'pdf'])->whereNumber(['company', 'quotation']);

            // Warehouse (W1–W6): China imports, LC files, Shipments/Containers, Landed Cost, Suppliers.
            Route::get('warehouse/home', [MobileAppOfficeWarehouseController::class, 'home']);
            // Warehouse → Selling (owner 2026-12-24, docs/mobile-app/SELLING-PLAN.md).
            Route::get('warehouse/selling', [MobileAppOfficeWarehouseController::class, 'selling']);
            Route::get('warehouse/selling/products', [MobileAppOfficeWarehouseController::class, 'sellingProducts']);
            Route::get('warehouse/selling/products/{product}', [MobileAppOfficeWarehouseController::class, 'sellingProduct'])->whereNumber('product');
            Route::get('warehouse/selling/dues', [MobileAppOfficeWarehouseController::class, 'sellingDues']);
            Route::get('warehouse/selling/report/{type}', [MobileAppOfficeWarehouseController::class, 'sellingReport'])->where('type', 'sales|profit|customer-dues');
            Route::get('warehouse/imports', [MobileAppOfficeWarehouseController::class, 'imports']);
            Route::get('warehouse/imports/create-options', [MobileAppOfficeWarehouseController::class, 'importCreateOptions']);
            Route::post('warehouse/imports/{company}', [MobileAppOfficeWarehouseController::class, 'importStore'])->whereNumber('company')->middleware('throttle:20,1');
            Route::get('warehouse/imports/{company}/{purchase}', [MobileAppOfficeWarehouseController::class, 'importShow'])->whereNumber(['company', 'purchase']);
            Route::post('warehouse/imports/{company}/{purchase}/advance', [MobileAppOfficeWarehouseController::class, 'importAdvance'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::post('warehouse/imports/{company}/{purchase}/step-date', [MobileAppOfficeWarehouseController::class, 'importStepDate'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::post('warehouse/imports/{company}/{purchase}/logistics', [MobileAppOfficeWarehouseController::class, 'importLogistics'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::get('warehouse/imports/{company}/{purchase}/documents/{type}', [MobileAppOfficeWarehouseController::class, 'importDocument'])->whereNumber(['company', 'purchase'])->whereIn('type', ['pi', 'ci', 'pl']);
            Route::post('warehouse/imports/{company}/{purchase}/transport-mode', [MobileAppOfficeWarehouseController::class, 'importTransportMode'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::post('warehouse/imports/{company}/{purchase}/pi-details', [MobileAppOfficeWarehouseController::class, 'importPiDetails'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::post('warehouse/imports/{company}/{purchase}/bank-letter', [MobileAppOfficeWarehouseController::class, 'importBankLetter'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::post('warehouse/imports/{company}/{purchase}/payment-terms', [MobileAppOfficeWarehouseController::class, 'importPaymentTerms'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
            Route::post('warehouse/imports/{company}/{purchase}/attachments', [MobileAppOfficeWarehouseController::class, 'importAttachmentUpload'])->whereNumber(['company', 'purchase'])->middleware('throttle:20,1');
            Route::post('warehouse/imports/{company}/{purchase}/attachments/from-email', [MobileAppOfficeWarehouseController::class, 'importAttachmentFromEmail'])->whereNumber(['company', 'purchase'])->middleware('throttle:20,1');
            Route::get('warehouse/imports/{company}/{purchase}/attachments/{attachment}', [MobileAppOfficeWarehouseController::class, 'importAttachmentDownload'])->whereNumber(['company', 'purchase', 'attachment']);
            Route::post('warehouse/suppliers/{company}', [MobileAppOfficeWarehouseController::class, 'supplierStore'])->whereNumber('company')->middleware('throttle:20,1');
            Route::post('warehouse/products/{company}', [MobileAppOfficeWarehouseController::class, 'productStore'])->whereNumber('company')->middleware('throttle:20,1');
            Route::get('warehouse/lc-files', [MobileAppOfficeWarehouseController::class, 'lcFiles']);
            Route::get('warehouse/lc-files/create-options', [MobileAppOfficeWarehouseController::class, 'lcCreateOptions']);
            Route::post('warehouse/lc-files/{company}', [MobileAppOfficeWarehouseController::class, 'lcStore'])->whereNumber('company')->middleware('throttle:20,1');
            Route::get('warehouse/lc-files/{company}/{lcFile}', [MobileAppOfficeWarehouseController::class, 'lcShow'])->whereNumber(['company', 'lcFile']);
            Route::post('warehouse/lc-files/{company}/{lcFile}/update', [MobileAppOfficeWarehouseController::class, 'lcUpdate'])->whereNumber(['company', 'lcFile'])->middleware('throttle:30,1');
            Route::post('warehouse/lc-files/{company}/{lcFile}/next-stage', [MobileAppOfficeWarehouseController::class, 'lcNextStage'])->whereNumber(['company', 'lcFile'])->middleware('throttle:30,1');
            Route::post('warehouse/lc-files/{company}/{lcFile}/attachments', [MobileAppOfficeWarehouseController::class, 'lcAttachmentUpload'])->whereNumber(['company', 'lcFile'])->middleware('throttle:20,1');
            Route::get('warehouse/lc-files/{company}/{lcFile}/attachments/{attachment}', [MobileAppOfficeWarehouseController::class, 'lcAttachmentDownload'])->whereNumber(['company', 'lcFile', 'attachment']);
            Route::get('warehouse/lc-files/{company}/{lcFile}/papers/{document}', [MobileAppOfficeWarehouseController::class, 'lcPaper'])->whereNumber(['company', 'lcFile']);
            Route::get('warehouse/lc-files/{company}/{lcFile}/landed-cost', [MobileAppOfficeWarehouseController::class, 'landedCostShow'])->whereNumber(['company', 'lcFile']);
            Route::post('warehouse/lc-files/{company}/{lcFile}/landed-cost/lines', [MobileAppOfficeWarehouseController::class, 'landedCostAddLine'])->whereNumber(['company', 'lcFile'])->middleware('throttle:30,1');
            Route::delete('warehouse/lc-files/{company}/{lcFile}/landed-cost/lines/{line}', [MobileAppOfficeWarehouseController::class, 'landedCostDeleteLine'])->whereNumber(['company', 'lcFile', 'line'])->middleware('throttle:30,1');
            Route::post('warehouse/lc-files/{company}/{lcFile}/landed-cost/apply', [MobileAppOfficeWarehouseController::class, 'landedCostApply'])->whereNumber(['company', 'lcFile'])->middleware('throttle:20,1');
            Route::get('warehouse/shipments', [MobileAppOfficeWarehouseController::class, 'shipments']);
            Route::post('warehouse/shipments/{company}/{shipment}/status', [MobileAppOfficeWarehouseController::class, 'shipmentStatus'])->whereNumber(['company', 'shipment'])->middleware('throttle:30,1');
            Route::post('warehouse/containers/{company}/{container}/status', [MobileAppOfficeWarehouseController::class, 'containerStatus'])->whereNumber(['company', 'container'])->middleware('throttle:30,1');
            Route::get('warehouse/suppliers', [MobileAppOfficeWarehouseController::class, 'suppliers']);
            // One supplier: the web's Supplier Account, the goods receipts (GRN) and the payments (ERP audit A6 + A9).
            Route::get('warehouse/suppliers/{company}/{supplier}', [MobileAppOfficeSupplierAccountController::class, 'show'])->whereNumber(['company', 'supplier']);

            // Manager portal (owner 2026-12-11, docs/mobile-app/MANAGER-PORTAL-PLAN.md): the web Trade Portal
            // in the app. Same trade.* permission as each web page, a Trade Portal company only. A Trade-only
            // user reaches nothing else under office/* (AuthenticateMobileApp).
            Route::prefix('trade')->group(function (): void {
                Route::get('home', [MobileAppOfficeTradeController::class, 'home']);
                // M2: Sales (challans), Dues, Stock — the web Trade pages' actions, through the same services.
                // The group's throttle counts on the same key, so the limits here are loose; the live total
                // (preview) has only the group's.
                Route::get('challans', [MobileAppOfficeTradeSalesController::class, 'challans']);
                Route::get('challans/new', [MobileAppOfficeTradeSalesController::class, 'challanForm']);
                Route::post('challans/preview', [MobileAppOfficeTradeSalesController::class, 'challanPreview']);
                Route::post('challans/{company}', [MobileAppOfficeTradeSalesController::class, 'challanStore'])->whereNumber('company')->middleware('throttle:60,1');
                Route::get('challans/{company}/{challan}', [MobileAppOfficeTradeSalesController::class, 'challan'])->whereNumber(['company', 'challan']);
                Route::post('challans/{company}/{challan}/receive', [MobileAppOfficeTradeSalesController::class, 'challanReceive'])->whereNumber(['company', 'challan'])->middleware('throttle:60,1');
                Route::post('challans/{company}/{challan}/serials', [MobileAppOfficeTradeSalesController::class, 'challanSerials'])->whereNumber(['company', 'challan'])->middleware('throttle:60,1');
                Route::post('challans/{company}/{challan}/cancel', [MobileAppOfficeTradeSalesController::class, 'challanCancel'])->whereNumber(['company', 'challan'])->middleware('throttle:60,1');
                Route::get('challans/{company}/{challan}/pdf', [MobileAppOfficeTradeSalesController::class, 'challanPdf'])->whereNumber(['company', 'challan'])->middleware('throttle:60,1');
                Route::get('dues', [MobileAppOfficeTradeSalesController::class, 'dues']);
                Route::get('dues/{company}/{customer}', [MobileAppOfficeTradeSalesController::class, 'dueOptions'])->whereNumber(['company', 'customer']);
                Route::post('dues/{company}/{customer}/receive', [MobileAppOfficeTradeSalesController::class, 'dueReceive'])->whereNumber(['company', 'customer'])->middleware('throttle:60,1');
                Route::get('stock', [MobileAppOfficeTradeSalesController::class, 'stock']);
                Route::post('stock/{company}', [MobileAppOfficeTradeSalesController::class, 'stockStore'])->whereNumber('company')->middleware('throttle:60,1');
                Route::post('stock/{company}/{product}/update', [MobileAppOfficeTradeSalesController::class, 'stockUpdate'])->whereNumber(['company', 'product'])->middleware('throttle:60,1');
                Route::post('stock/{company}/{product}/correct', [MobileAppOfficeTradeSalesController::class, 'stockCorrect'])->whereNumber(['company', 'product'])->middleware('throttle:60,1');
                // M3: Imports (Goods in + the journey), LC files, Landed cost, Serial numbers — the web Trade pages'
                // actions through the shared ImportJourneyActions / LcFileActions and the web's services.
                Route::get('imports', [MobileAppOfficeTradeImportController::class, 'imports']);
                Route::get('imports/new', [MobileAppOfficeTradeImportController::class, 'importForm']);
                Route::post('imports/{company}', [MobileAppOfficeTradeImportController::class, 'importStore'])->whereNumber('company')->middleware('throttle:60,1');
                Route::post('imports/{company}/suppliers', [MobileAppOfficeTradeImportController::class, 'supplierStore'])->whereNumber('company')->middleware('throttle:60,1');
                Route::get('imports/{company}/{purchase}', [MobileAppOfficeTradeImportController::class, 'import'])->whereNumber(['company', 'purchase']);
                Route::post('imports/{company}/{purchase}/advance', [MobileAppOfficeTradeImportController::class, 'importAdvance'])->whereNumber(['company', 'purchase'])->middleware('throttle:60,1');
                Route::post('imports/{company}/{purchase}/step-date', [MobileAppOfficeTradeImportController::class, 'importStepDate'])->whereNumber(['company', 'purchase'])->middleware('throttle:60,1');
                Route::post('imports/{company}/{purchase}/arrived', [MobileAppOfficeTradeImportController::class, 'importArrived'])->whereNumber(['company', 'purchase'])->middleware('throttle:60,1');
                Route::post('imports/{company}/{purchase}/logistics', [MobileAppOfficeTradeImportController::class, 'importLogistics'])->whereNumber(['company', 'purchase'])->middleware('throttle:60,1');
                Route::post('imports/{company}/{purchase}/transport-mode', [MobileAppOfficeTradeImportController::class, 'importTransportMode'])->whereNumber(['company', 'purchase'])->middleware('throttle:60,1');
                Route::post('imports/{company}/{purchase}/payment-terms', [MobileAppOfficeTradeImportController::class, 'importPaymentTerms'])->whereNumber(['company', 'purchase'])->middleware('throttle:60,1');
                Route::post('imports/{company}/{purchase}/pi-details', [MobileAppOfficeTradeImportController::class, 'importPiDetails'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
                Route::post('imports/{company}/{purchase}/bank-letter', [MobileAppOfficeTradeImportController::class, 'importBankLetter'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
                Route::post('imports/{company}/{purchase}/attachments', [MobileAppOfficeTradeImportController::class, 'importPaperUpload'])->whereNumber(['company', 'purchase'])->middleware('throttle:30,1');
                Route::get('imports/{company}/{purchase}/attachments/{attachment}', [MobileAppOfficeTradeImportController::class, 'importPaper'])->whereNumber(['company', 'purchase', 'attachment']);
                Route::get('imports/{company}/{purchase}/documents/{type}', [MobileAppOfficeTradeImportController::class, 'importDocument'])->whereNumber(['company', 'purchase'])->whereIn('type', ['pi', 'ci', 'pl'])->middleware('throttle:60,1');
                Route::get('lc-files', [MobileAppOfficeTradeImportController::class, 'lcFiles']);
                Route::get('lc-files/new', [MobileAppOfficeTradeImportController::class, 'lcForm']);
                Route::post('lc-files/{company}', [MobileAppOfficeTradeImportController::class, 'lcStore'])->whereNumber('company')->middleware('throttle:60,1');
                Route::get('lc-files/{company}/{lcFile}', [MobileAppOfficeTradeImportController::class, 'lcFile'])->whereNumber(['company', 'lcFile']);
                Route::post('lc-files/{company}/{lcFile}/update', [MobileAppOfficeTradeImportController::class, 'lcUpdate'])->whereNumber(['company', 'lcFile'])->middleware('throttle:60,1');
                Route::post('lc-files/{company}/{lcFile}/next-stage', [MobileAppOfficeTradeImportController::class, 'lcNextStage'])->whereNumber(['company', 'lcFile'])->middleware('throttle:60,1');
                Route::post('lc-files/{company}/{lcFile}/serials', [MobileAppOfficeTradeImportController::class, 'lcSerials'])->whereNumber(['company', 'lcFile'])->middleware('throttle:60,1');
                Route::post('lc-files/{company}/{lcFile}/scans', [MobileAppOfficeTradeImportController::class, 'lcScanUpload'])->whereNumber(['company', 'lcFile'])->middleware('throttle:30,1');
                Route::get('lc-files/{company}/{lcFile}/scans/{attachment}', [MobileAppOfficeTradeImportController::class, 'lcScan'])->whereNumber(['company', 'lcFile', 'attachment']);
                Route::get('lc-files/{company}/{lcFile}/purchase-papers/{attachment}', [MobileAppOfficeTradeImportController::class, 'lcPurchasePaper'])->whereNumber(['company', 'lcFile', 'attachment']);
                Route::get('lc-files/{company}/{lcFile}/papers/{document}', [MobileAppOfficeTradeImportController::class, 'lcPaper'])->whereNumber(['company', 'lcFile'])->middleware('throttle:60,1');
                Route::get('lc-files/{company}/{lcFile}/landed-cost', [MobileAppOfficeTradeImportController::class, 'landedCost'])->whereNumber(['company', 'lcFile']);
                Route::post('lc-files/{company}/{lcFile}/landed-cost/lines', [MobileAppOfficeTradeImportController::class, 'landedCostAdd'])->whereNumber(['company', 'lcFile'])->middleware('throttle:60,1');
                Route::delete('lc-files/{company}/{lcFile}/landed-cost/lines/{line}', [MobileAppOfficeTradeImportController::class, 'landedCostRemove'])->whereNumber(['company', 'lcFile', 'line'])->middleware('throttle:60,1');
                Route::post('lc-files/{company}/{lcFile}/landed-cost/rate', [MobileAppOfficeTradeImportController::class, 'landedCostRate'])->whereNumber(['company', 'lcFile'])->middleware('throttle:60,1');
                Route::post('lc-files/{company}/{lcFile}/landed-cost/apply', [MobileAppOfficeTradeImportController::class, 'landedCostApply'])->whereNumber(['company', 'lcFile'])->middleware('throttle:60,1');
                Route::get('serials', [MobileAppOfficeTradeImportController::class, 'serialList']);
                // M4: Cash and bank accounts, Cash book (+ its windows), Balance sheet, Reports (screen, PDF, Excel) —
                // through the web's TradeMoneyAccountService / TradeCashBookService / TradeReportService / TradeReportFileService.
                Route::get('accounts', [MobileAppOfficeTradeMoneyController::class, 'accounts']);
                Route::post('accounts/{company}', [MobileAppOfficeTradeMoneyController::class, 'accountStore'])->whereNumber('company')->middleware('throttle:60,1');
                Route::post('accounts/{company}/{account}/update', [MobileAppOfficeTradeMoneyController::class, 'accountUpdate'])->whereNumber(['company', 'account'])->middleware('throttle:60,1');
                Route::get('cash-book', [MobileAppOfficeTradeMoneyController::class, 'cashBook']);
                Route::post('cash-book/{company}/move-money', [MobileAppOfficeTradeMoneyController::class, 'moveMoney'])->whereNumber('company')->middleware('throttle:60,1');
                Route::post('cash-book/{company}/pay-supplier', [MobileAppOfficeTradeMoneyController::class, 'paySupplier'])->whereNumber('company')->middleware('throttle:60,1');
                Route::post('cash-book/{company}/cost', [MobileAppOfficeTradeMoneyController::class, 'recordCost'])->whereNumber('company')->middleware('throttle:60,1');
                Route::get('balance-sheet', [MobileAppOfficeTradeMoneyController::class, 'balanceSheet']);
                Route::get('reports', [MobileAppOfficeTradeMoneyController::class, 'reportList']);
                Route::get('reports/{report}', [MobileAppOfficeTradeMoneyController::class, 'report'])->where('report', '[a-z_]+');
                Route::get('reports/{company}/{report}/{format}', [MobileAppOfficeTradeMoneyController::class, 'reportFile'])->whereNumber('company')->where('report', '[a-z_]+')->whereIn('format', ['pdf', 'xlsx'])->middleware('throttle:60,1');
                // M5: Setup — Bring in old data (CSV / Excel, sample files) and the Business profile (letterhead included),
                // through the web's TradeImportService::bringIn() and TradeBusinessProfileService.
                Route::get('import', [MobileAppOfficeTradeSetupController::class, 'import']);
                Route::get('import/{company}/sample/{kind}', [MobileAppOfficeTradeSetupController::class, 'importSample'])->whereNumber('company')->whereIn('kind', ['buyers', 'items'])->middleware('throttle:60,1');
                Route::post('import/{company}/{kind}', [MobileAppOfficeTradeSetupController::class, 'importUpload'])->whereNumber('company')->whereIn('kind', ['buyers', 'items'])->middleware('throttle:30,1');
                Route::get('profile', [MobileAppOfficeTradeSetupController::class, 'profile']);
                Route::post('profile/{company}', [MobileAppOfficeTradeSetupController::class, 'profileSave'])->whereNumber('company')->middleware('throttle:60,1');
                Route::get('profile/{company}/letterhead', [MobileAppOfficeTradeSetupController::class, 'letterhead'])->whereNumber('company');
                Route::post('profile/{company}/letterhead', [MobileAppOfficeTradeSetupController::class, 'letterheadUpload'])->whereNumber('company')->middleware('throttle:30,1');
                Route::delete('profile/{company}/letterhead', [MobileAppOfficeTradeSetupController::class, 'letterheadRemove'])->whereNumber('company')->middleware('throttle:30,1');
            });

            Route::middleware(EnsureMobileImsOfficeAccess::class)->group(function (): void {
                Route::get('home', [MobileAppOfficeController::class, 'home']);
                Route::get('investment', [MobileAppOfficeController::class, 'investment']);
                Route::get('todo', [MobileAppOfficeController::class, 'todoList']);
                Route::get('investors', [MobileAppOfficeRecordsController::class, 'investors']);
            Route::get('investors/{company}/{investor}', [MobileAppOfficeRecordsController::class, 'investor'])->whereNumber(['company', 'investor']);
            // Add an investor by the office, and the investment papers (investments.manage, as on the web).
            Route::get('investors/new-options', [MobileAppOfficeInvestorManageController::class, 'options']);
            Route::post('investors/{company}', [MobileAppOfficeInvestorManageController::class, 'store'])->whereNumber('company')->middleware('throttle:20,1');
            Route::post('investors/{company}/{investor}/place', [MobileAppOfficeInvestorManageController::class, 'place'])->whereNumber(['company', 'investor'])->middleware('throttle:20,1');
            Route::post('investors/{company}/{investor}/nominees', [MobileAppOfficeInvestorManageController::class, 'nominees'])->whereNumber(['company', 'investor'])->middleware('throttle:30,1');
            Route::post('projects/{company}', [MobileAppOfficeInvestorManageController::class, 'storeProject'])->whereNumber('company')->middleware('throttle:20,1');
            Route::post('projects/{company}/{project}/trash', [MobileAppOfficeInvestorManageController::class, 'trashProject'])->whereNumber(['company', 'project'])->middleware('throttle:20,1');
            Route::get('documents', [MobileAppOfficeInvestorManageController::class, 'documents']);
            Route::get('documents/{company}/{document}/download', [MobileAppOfficeInvestorManageController::class, 'download'])->whereNumber(['company', 'document']);
            // O22 Investor groups (read only).
            Route::get('groups', [MobileAppOfficeGroupsController::class, 'groups']);
            Route::get('groups/{company}/{group}', [MobileAppOfficeGroupsController::class, 'group'])->whereNumber(['company', 'group']);
            Route::get('projects', [MobileAppOfficeRecordsController::class, 'projects']);
            Route::get('projects/{company}/{project}', [MobileAppOfficeRecordsController::class, 'project'])->whereNumber(['company', 'project']);
            // CEO Accounts Center (owner 2026-12-26, docs/mobile-app/ACCOUNTS-PLAN.md): no bank integration, the account is picked from a list.
            Route::get('accounts', [MobileAppOfficeAccountsController::class, 'index']);
            Route::get('accounts/{company}/accounts/{account}', [MobileAppOfficeAccountsController::class, 'account'])->whereNumber(['company', 'account']);
            Route::get('accounts/{company}/options', [MobileAppOfficeAccountsController::class, 'options'])->whereNumber('company');
            Route::post('accounts/{company}/move', [MobileAppOfficeAccountsController::class, 'move'])->whereNumber('company')->middleware('throttle:30,1');
            Route::post('accounts/{company}/pay-supplier', [MobileAppOfficeAccountsController::class, 'paySupplier'])->whereNumber('company')->middleware('throttle:30,1');
            Route::post('accounts/{company}/cost', [MobileAppOfficeAccountsController::class, 'cost'])->whereNumber('company')->middleware('throttle:30,1');
            Route::get('accounts/{company}/report/{type}', [MobileAppOfficeAccountsController::class, 'report'])->whereNumber('company')->where('type', 'expenses|ledger|customer-dues|supplier-dues|profit');
            // Accounts → Import money (phase 2, read only): each import's invoice, paid, due and costs.
            Route::get('accounts/imports', [MobileAppOfficeAccountsImportsController::class, 'index']);
            // "ক্রয় সামারি" (owner 2027-01-02): one month's buying in the owner's report style; opened from Warehouse → Purchasing.
            Route::get('accounts/purchase-summary', [MobileAppOfficeAccountsImportsController::class, 'summary']);
            Route::get('accounts/imports/{company}/{purchase}', [MobileAppOfficeAccountsImportsController::class, 'show'])->whereNumber(['company', 'purchase']);
            // Accounts → waiting vouchers (phase 3): the web's Verify / Approve / Reject.
            require __DIR__.'/app/accounts-vouchers.php';
            Route::get('money', [MobileAppOfficeRecordsController::class, 'money']);
            Route::post('money/{company}/{kind}/{id}/confirm', [MobileAppOfficeRecordsController::class, 'confirmMoney'])->whereNumber(['company', 'id'])->whereIn('kind', ['deposit', 'investment'])->middleware('throttle:30,1');
            Route::post('money/{company}/{kind}/{id}/remove', [MobileAppOfficeRecordsController::class, 'removeMoney'])->whereNumber(['company', 'id'])->whereIn('kind', ['deposit', 'investment'])->middleware('throttle:30,1');
            // Phase 2 (O9 KYC review, O14 investor requests, O15 new applications) — docs/mobile-app/TRD.md §2.
            Route::get('kyc', [MobileAppOfficeReviewController::class, 'kycList']);
            Route::get('kyc/{company}/{investor}', [MobileAppOfficeReviewController::class, 'kycShow'])->whereNumber(['company', 'investor']);
            Route::get('kyc/{company}/pictures/{document}', [MobileAppOfficeReviewController::class, 'kycPicture'])->whereNumber(['company', 'document']);
            Route::post('kyc/{company}/{investor}/approve', [MobileAppOfficeReviewController::class, 'kycApprove'])->whereNumber(['company', 'investor'])->middleware('throttle:30,1');
            Route::post('kyc/{company}/{investor}/reject', [MobileAppOfficeReviewController::class, 'kycReject'])->whereNumber(['company', 'investor'])->middleware('throttle:30,1');
            Route::get('requests', [MobileAppOfficeReviewController::class, 'requests']);
            Route::post('requests/{company}/{id}/approve', [MobileAppOfficeReviewController::class, 'requestApprove'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('requests/{company}/{id}/reject', [MobileAppOfficeReviewController::class, 'requestReject'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::get('drafts', [MobileAppOfficeReviewController::class, 'drafts']);
            Route::post('drafts/{company}/{id}/confirm', [MobileAppOfficeReviewController::class, 'draftConfirm'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('drafts/{company}/{id}/reject', [MobileAppOfficeReviewController::class, 'draftReject'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::get('proposals', [MobileAppOfficeProposalSupportController::class, 'proposals']);
            Route::post('proposals/{company}/{id}/accept', [MobileAppOfficeProposalSupportController::class, 'proposalAccept'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('proposals/{company}/{id}/by-hand', [MobileAppOfficeProposalSupportController::class, 'proposalByHand'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('proposals/{company}/{id}/dismiss', [MobileAppOfficeProposalSupportController::class, 'proposalDismiss'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::get('support', [MobileAppOfficeProposalSupportController::class, 'support']);
            Route::get('support/{company}/{id}', [MobileAppOfficeProposalSupportController::class, 'supportShow'])->whereNumber(['company', 'id']);
            Route::post('support/{company}/{id}/reply', [MobileAppOfficeProposalSupportController::class, 'supportReply'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('support/{company}/{id}/close', [MobileAppOfficeProposalSupportController::class, 'supportClose'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::get('settlements', [MobileAppOfficeMoneyOutController::class, 'settlements']);
            Route::get('settlements/{company}/{id}', [MobileAppOfficeMoneyOutController::class, 'settlementShow'])->whereNumber(['company', 'id']);
            Route::post('settlements/{company}/{id}/confirm', [MobileAppOfficeMoneyOutController::class, 'settlementConfirm'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('settlements/{company}/{id}/payouts/{payout}/paid', [MobileAppOfficeMoneyOutController::class, 'payoutPaid'])->whereNumber(['company', 'id', 'payout'])->middleware('throttle:30,1');
            Route::post('settlements/{company}/{id}/payouts/{payout}/keep', [MobileAppOfficeMoneyOutController::class, 'payoutKeep'])->whereNumber(['company', 'id', 'payout'])->middleware('throttle:30,1');
            // Settling a finished project from the phone (owner 2026-12-11): report, share profit, settle many.
            Route::get('settle', [MobileAppOfficeSettleController::class, 'finished']);
            Route::get('settle/{company}/{id}/report', [MobileAppOfficeSettleController::class, 'report'])->whereNumber(['company', 'id']);
            Route::post('settle/{company}/{id}/report/preview', [MobileAppOfficeSettleController::class, 'preview'])->whereNumber(['company', 'id'])->middleware('throttle:120,1');
            Route::post('settle/{company}/{id}/report', [MobileAppOfficeSettleController::class, 'saveReport'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('settle/{company}/{id}/account', [MobileAppOfficeSettleController::class, 'account'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('settle/{company}/{id}/share', [MobileAppOfficeSettleController::class, 'share'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('settle/{company}/settlements/{id}/confirm', [MobileAppOfficeSettleController::class, 'confirmDraft'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('settle/{company}/many', [MobileAppOfficeSettleController::class, 'settleMany'])->whereNumber('company')->middleware('throttle:30,1');
            Route::get('capital-returns', [MobileAppOfficeMoneyOutController::class, 'capitalReturns']);
            Route::post('capital-returns/{company}/pay', [MobileAppOfficeMoneyOutController::class, 'capitalPay'])->whereNumber('company')->middleware('throttle:20,1');
            Route::post('capital-returns/{company}/{id}/void', [MobileAppOfficeMoneyOutController::class, 'capitalVoid'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::get('payout-batches', [MobileAppOfficeMoneyOutController::class, 'batches']);
            Route::get('payout-batches/{company}/{id}', [MobileAppOfficeMoneyOutController::class, 'batchShow'])->whereNumber(['company', 'id']);
            Route::post('payout-batches/{company}/{id}/approve', [MobileAppOfficeMoneyOutController::class, 'batchApprove'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('payout-batches/{company}/{id}/complete', [MobileAppOfficeMoneyOutController::class, 'batchComplete'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('payout-batches/{company}/{id}/cancel', [MobileAppOfficeMoneyOutController::class, 'batchCancel'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::post('payout-batches/{company}/{id}/items/{item}/failed', [MobileAppOfficeMoneyOutController::class, 'batchItemFailed'])->whereNumber(['company', 'id', 'item'])->middleware('throttle:30,1');
            Route::get('project-updates', [MobileAppOfficeOutreachController::class, 'updates']);
            Route::post('project-updates/{company}', [MobileAppOfficeOutreachController::class, 'updateCreate'])->whereNumber('company')->middleware('throttle:20,1');
            Route::post('project-updates/{company}/{id}/show', [MobileAppOfficeOutreachController::class, 'updateShow'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::get('project-updates/{company}/{id}', [MobileAppOfficeOutreachController::class, 'updateOne'])->whereNumber(['company', 'id']);
            Route::get('project-updates/{company}/photos/{photo}', [MobileAppOfficeOutreachController::class, 'updatePhoto'])->whereNumber(['company', 'photo'])->name('api.mobile.office.update.photo');
            Route::post('project-updates/{company}/{id}/trash', [MobileAppOfficeOutreachController::class, 'updateTrash'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
            Route::get('feed', [MobileAppOfficeOutreachController::class, 'feed']);
            Route::post('feed/{company}', [MobileAppOfficeOutreachController::class, 'feedCreate'])->whereNumber('company')->middleware('throttle:20,1');
            Route::get('feed/{company}/{id}', [MobileAppOfficeOutreachController::class, 'feedPost'])->whereNumber(['company', 'id']);
            Route::get('feed/{company}/images/{image}', [MobileAppOfficeOutreachController::class, 'feedImage'])->whereNumber(['company', 'image'])->name('api.mobile.office.feed.image');
            Route::post('feed/{company}/comments/{comment}/hide', [MobileAppOfficeOutreachController::class, 'feedCommentHide'])->whereNumber(['company', 'comment'])->middleware('throttle:30,1');
            Route::get('invites', [MobileAppOfficeOutreachController::class, 'invites']);
            Route::post('invites/{company}', [MobileAppOfficeOutreachController::class, 'inviteCreate'])->whereNumber('company')->middleware('throttle:20,1');
            Route::post('invites/{company}/{id}/cancel', [MobileAppOfficeOutreachController::class, 'inviteRevoke'])->whereNumber(['company', 'id'])->middleware('throttle:30,1');
                Route::get('companies', [MobileAppOfficeOutreachController::class, 'companies']);
            });
        });

        Route::prefix('investor')->middleware(AuthenticateMobileApp::class.':investor')->group(function (): void {
            Route::get('home', [MobileAppInvestorController::class, 'home']);
            Route::get('projects', [MobileAppInvestorController::class, 'projects']);
            Route::get('projects/{company}/{project}', [MobileAppInvestorController::class, 'project'])->whereNumber(['company', 'project']);
            Route::get('payouts', [MobileAppInvestorController::class, 'payouts']);
            Route::get('statement', [MobileAppInvestorController::class, 'statement']);
            Route::get('documents', [MobileAppInvestorController::class, 'documents']);
            Route::get('documents/{company}/{document}/download', [MobileAppInvestorController::class, 'downloadDocument'])->whereNumber(['company', 'document']);
            Route::get('notifications', [MobileAppInvestorController::class, 'notifications']);

            // Investor Portal phase 2 (I12 My businesses, I7 Requests) — docs/mobile-app/ARCHITECTURE.md §3.3.
            Route::get('businesses', [MobileAppInvestorRequestsController::class, 'businesses']);
            Route::get('requests', [MobileAppInvestorRequestsController::class, 'requests']);
            Route::get('requests/options', [MobileAppInvestorRequestsController::class, 'options']);
            Route::post('requests', [MobileAppInvestorRequestsController::class, 'store'])->middleware('throttle:20,1');
            Route::post('requests/{company}/{investorRequest}/cancel', [MobileAppInvestorRequestsController::class, 'cancel'])->whereNumber(['company', 'investorRequest'])->middleware('throttle:20,1');

            // I9 Support, I10 Profile / payment accounts / nominees.
            // I11 KYC and I6 Agreements
            Route::get('kyc', [MobileAppInvestorKycController::class, 'kyc']);
            Route::post('kyc', [MobileAppInvestorKycController::class, 'kycSubmit'])->middleware('throttle:10,1');
            Route::get('agreements', [MobileAppInvestorKycController::class, 'agreements']);
            Route::post('agreements/{company}/{template}/accept', [MobileAppInvestorKycController::class, 'acceptAgreement'])->whereNumber(['company', 'template'])->middleware('throttle:20,1');
            Route::get('support', [MobileAppInvestorAccountController::class, 'support']);
            Route::get('support/{company}/{thread}', [MobileAppInvestorAccountController::class, 'supportThread'])->whereNumber(['company', 'thread']);
            Route::post('support', [MobileAppInvestorAccountController::class, 'supportOpen'])->middleware('throttle:20,1');
            Route::post('support/{company}/{thread}/reply', [MobileAppInvestorAccountController::class, 'supportReply'])->whereNumber(['company', 'thread'])->middleware('throttle:30,1');
            Route::get('account', [MobileAppInvestorAccountController::class, 'details']);
            Route::post('account/payment-accounts', [MobileAppInvestorAccountController::class, 'addBankAccount'])->middleware('throttle:10,1');

            // I8 Feed
            Route::get('feed', [MobileAppInvestorFeedController::class, 'index']);
            Route::post('feed/{company}/{post}/like', [MobileAppInvestorFeedController::class, 'toggleLike'])->whereNumber(['company', 'post']);
            Route::post('feed/{company}/{post}/comments', [MobileAppInvestorFeedController::class, 'comment'])->whereNumber(['company', 'post']);
            Route::post('feed/{company}/comments/{comment}/delete', [MobileAppInvestorFeedController::class, 'deleteComment'])->whereNumber(['company', 'comment']);
            Route::get('feed/{company}/images/{image}', [MobileAppInvestorFeedController::class, 'image'])->whereNumber(['company', 'image'])->name('api.mobile.investor.feed.image');
        });
    });

/*
| The old IMS data-sync API (/api/v1/sync/* and /api/v1/sync/investor/*) was
| turned off on 2026-10-19 (IMS-V2/PLAN.md phase 7): the old IMS is gone and
| IMS v2 lives in this app on the same database, so nothing reads it any more,
| and the investor feed carried NID, phone and bank details. Its paths now
| answer 404; docs/api/ims-sync-api.md keeps the old contract for reference.
*/

/*
|--------------------------------------------------------------------------
| Storefront API (v1) — catalog and checkout, for the headless Next.js site
|--------------------------------------------------------------------------
|
| Same per-company Bearer key as above, but only usable while the owner has
| switched on Site → Storefront Settings → Next.js Site (EnsureNextjsSiteEnabled).
| Called by the Next.js *server*, never by browsers — the key must stay in the
| server environment. Rate limited per key ("storefront-api", see
| AppServiceProvider), not per IP, because every call comes from one server.
| See docs/api/storefront-api.md.
*/

Route::prefix('v1/storefront')
    ->middleware(['throttle:storefront-api', ForceJsonResponse::class, ResolveCompanyFromApiKey::class, EnsureNextjsSiteEnabled::class, SetStorefrontApiLocale::class])
    ->group(function (): void {
        Route::get('site', [StorefrontController::class, 'site']);
        Route::get('categories', [StorefrontController::class, 'categories']);
        Route::get('brands', [StorefrontController::class, 'brands']);
        Route::get('products', [StorefrontController::class, 'products']);
        Route::get('products/{slug}', [StorefrontController::class, 'product']);
        Route::get('slides', [StorefrontController::class, 'slides']);
        Route::get('collections', [StorefrontController::class, 'collections']);
        Route::get('pages', [StorefrontController::class, 'pages']);
        Route::get('pages/{slug}', [StorefrontController::class, 'page']);

        // The website's content lists (Noor Solar move, steps 5a and 5b).
        Route::get('testimonials', [StorefrontContentController::class, 'testimonials']);
        Route::get('faqs', [StorefrontContentController::class, 'faqs']);
        Route::get('stats', [StorefrontContentController::class, 'stats']);
        Route::get('certifications', [StorefrontContentController::class, 'certifications']);
        Route::get('partners', [StorefrontContentController::class, 'partners']);
        Route::get('projects', [StorefrontContentController::class, 'projects']);
        Route::get('projects/{slug}', [StorefrontContentController::class, 'project']);

        // Tasneem Knit move (step 2a): management team, address redirects, verified reviews (case studies), the
        // guest-post portal and a visitor's review of the company.
        Route::get('team', [StorefrontContentController::class, 'team']);
        Route::get('redirects', [StorefrontContentController::class, 'redirects']);
        Route::get('case-studies', [StorefrontContentController::class, 'caseStudies']);
        Route::get('case-studies/{slug}', [StorefrontContentController::class, 'caseStudy']);
        Route::get('portal', [StorefrontPortalController::class, 'show']);
        Route::post('portal/requests', [StorefrontPortalController::class, 'store'])->middleware('throttle:storefront-portal');
        Route::post('testimonials', [StorefrontReviewController::class, 'storeTestimonial'])->middleware('throttle:storefront-review');

        // The blog (Noor Solar move, step 5c).
        Route::get('blog', [StorefrontBlogController::class, 'index']);
        Route::get('blog/{slug}', [StorefrontBlogController::class, 'show']);

        // Blog engagement (Noor Solar move, step 1b): comments, likes, views, comment likes, the newsletter.
        Route::get('blog/{slug}/engagement', [StorefrontBlogEngagementController::class, 'engagement']);
        Route::get('blog/{slug}/comments', [StorefrontBlogEngagementController::class, 'listComments']);
        Route::post('blog/{slug}/comments', [StorefrontBlogEngagementController::class, 'storeComment'])->middleware('throttle:storefront-blog-comment');
        Route::post('blog/{slug}/like', [StorefrontBlogEngagementController::class, 'like'])->middleware('throttle:storefront-blog-like');
        Route::post('blog/{slug}/view', [StorefrontBlogEngagementController::class, 'view'])->middleware('throttle:storefront-blog-view');
        Route::post('blog/comments/{comment}/like', [StorefrontBlogEngagementController::class, 'likeComment'])->whereNumber('comment')->middleware('throttle:storefront-blog-comment-like');
        Route::post('blog/subscribe', [StorefrontBlogEngagementController::class, 'subscribe'])->middleware('throttle:storefront-blog-subscribe');

        // Support chat for the Next.js site (19_SUPPORT_CHAT_PLAN.md): the Next.js server sends its own visitor token.
        SupportChatController::routes(SupportSurface::WEBSITE, 'api.storefront.');

        // Checkout (Phase 2): the ERP prices everything; see StorefrontCheckoutController.
        Route::post('checkout/quote', [StorefrontCheckoutController::class, 'quote']);
        Route::post('checkout', [StorefrontCheckoutController::class, 'place']);
        Route::post('checkout/payments/{payment}/finalize', [StorefrontCheckoutController::class, 'finalizePayment']);
        Route::get('orders/{order_number}', [StorefrontCheckoutController::class, 'order']);

        // Quotation requests from the site's quote form: a CRM Lead with the products the buyer listed.
        Route::post('quote-requests', [StorefrontQuoteRequestController::class, 'store'])->middleware('throttle:storefront-lead');
        // Where a request stands, for a visitor who is not signed in (reference + phone; Tasneem move, step 2a).
        Route::post('quote-requests/track', [StorefrontQuoteRequestController::class, 'track'])->middleware('throttle:storefront-quote-track');

        // Unfinished website forms (Noor Solar move, step 1b): what a visitor typed before sending a form. Always 204.
        Route::post('form-captures', [StorefrontFormCaptureController::class, 'store'])->middleware('throttle:storefront-capture');

        // A product review from a visitor with no account (off until the owner allows it; always moderated).
        Route::post('reviews', [StorefrontReviewController::class, 'store'])->middleware('throttle:storefront-review');

        // Order tracking for visitors who are not signed in (Phase 3).
        Route::post('orders/track', [StorefrontOrderTrackingController::class, 'track']);
        Route::get('orders/{order_number}/tracking', [StorefrontOrderTrackingController::class, 'byToken']);

        // Customer accounts (Phase 3): sign-in, then the account area behind the customer token.
        Route::prefix('account')->middleware(EnsureStorefrontAccountsEnabled::class)->group(function (): void {
            Route::middleware('throttle:storefront-auth')->group(function (): void {
                Route::post('register', [StorefrontAccountAuthController::class, 'register']);
                Route::post('login', [StorefrontAccountAuthController::class, 'login']);
                Route::post('otp', [StorefrontAccountAuthController::class, 'sendOtp']);
                Route::post('otp/verify', [StorefrontAccountAuthController::class, 'verifyOtp']);
                Route::post('password/forgot', [StorefrontAccountAuthController::class, 'forgotPassword']);
                Route::post('password/reset', [StorefrontAccountAuthController::class, 'resetPassword']);
            });

            Route::middleware(AuthenticateStorefrontCustomer::class)->group(function (): void {
                Route::post('logout', [StorefrontAccountAuthController::class, 'logout']);
                Route::get('/', [StorefrontAccountController::class, 'show']);
                Route::patch('profile', [StorefrontAccountController::class, 'updateProfile']);
                Route::put('password', [StorefrontAccountController::class, 'updatePassword']);
                Route::get('activity', [StorefrontAccountController::class, 'activity']);
                Route::get('quote-requests', [StorefrontQuoteRequestController::class, 'index']);
                Route::post('quote-requests/{reference}/accept', [StorefrontQuoteRequestController::class, 'accept'])->middleware('throttle:storefront-auth');
                Route::get('orders', [StorefrontAccountController::class, 'orders']);
                Route::get('orders/{order_number}', [StorefrontAccountController::class, 'order']);
                Route::post('orders/{order_number}/reorder', [StorefrontAccountController::class, 'reorder']);
                Route::post('orders/{order_number}/reviews', [StorefrontAccountController::class, 'storeReview']);
            });
        });
    });

/*
|--------------------------------------------------------------------------
| Blog publishing (Noor Solar move, step 5c)
|--------------------------------------------------------------------------
|
| The daily article automation (a GitHub workflow) posts finished articles here. It needs a key of its own, made under
| Settings → Integrations → Website API with the type "Blog publishing": that key opens this one route and nothing else,
| and a Website key cannot publish. See docs/api/storefront-api.md.
*/

Route::prefix('v1/blog')
    ->middleware(['throttle:30,1', ForceJsonResponse::class, ResolveCompanyFromApiKey::class.':'.CompanyApiKey::SCOPE_BLOG_PUBLISH])
    ->group(function (): void {
        Route::post('articles', [StorefrontBlogArticleController::class, 'store']);
    });

/*
|--------------------------------------------------------------------------
| Reseller panel API (v1) — StorX (storx.cc)
|--------------------------------------------------------------------------
|
| The StorX reseller panel's server calls these with a company API key of the type "Reseller panel (StorX)" and the
| signed-in reseller's token in X-Customer-Token. The key is the switch: without one nothing here answers. Prices,
| totals and balances come from the same services as the reseller portal. See docs/api/reseller-api.md.
*/

Route::prefix('v1/reseller')
    ->middleware(['throttle:reseller-api', ForceJsonResponse::class, ResolveCompanyFromApiKey::class.':'.CompanyApiKey::SCOPE_RESELLER_PORTAL, SetStorefrontApiLocale::class])
    ->group(function (): void {
        // Signed out: sign-in, applying, and a forgotten password.
        Route::middleware(['throttle:storefront-auth', RequireResellerModule::class])->group(function (): void {
            Route::post('login', [ResellerAuthController::class, 'login']);
            Route::get('apply/terms', [ResellerAccountController::class, 'terms']);
            Route::post('apply', [ResellerAccountController::class, 'apply']);
            Route::post('apply/again', [ResellerAccountController::class, 'applyAgain']);
            Route::post('password/forgot', [ResellerAccountController::class, 'forgotPassword']);
            Route::post('password/reset', [ResellerAccountController::class, 'resetPassword']);
        });

        // The owner and their staff.
        Route::middleware(AuthenticateResellerPortal::class)->group(function (): void {
            Route::get('me', [ResellerAuthController::class, 'me']);
            Route::post('logout', [ResellerAuthController::class, 'logout']);
            Route::get('orders', [ResellerOrderController::class, 'index']);
            Route::post('orders', [ResellerOrderController::class, 'store']);
            Route::post('orders/quote', [ResellerOrderController::class, 'quote']);
            Route::get('orders/import/template', [ResellerOrderImportController::class, 'template']);
            Route::post('orders/import', [ResellerOrderImportController::class, 'import'])->middleware('throttle:10,1');
            Route::get('orders/{number}', [ResellerOrderController::class, 'show']);
            Route::get('orders/{number}/edit', [ResellerOrderEditController::class, 'edit']);
            Route::patch('orders/{number}', [ResellerOrderEditController::class, 'update']);
            Route::post('orders/{number}/quote', [ResellerOrderEditController::class, 'quoteEdit']);
            Route::post('orders/{number}/payment', [ResellerOrderController::class, 'pay'])->middleware('throttle:20,1');
            Route::post('orders/{number}/payment/finish', [ResellerOrderController::class, 'finishPayment'])->middleware('throttle:30,1');
            Route::get('orders/{number}/invoice', [ResellerOrderEditController::class, 'invoice']);
            Route::get('order-options', [ResellerOrderController::class, 'options']);
            Route::post('fraud-check', ResellerFraudCheckController::class);
            Route::get('alerts', [ResellerAlertController::class, 'index']);
            Route::post('alerts/read', [ResellerAlertController::class, 'read']);
            Route::post('password', [ResellerSelfServiceController::class, 'password'])->middleware('throttle:10,1');
            Route::get('customers', [ResellerCustomerController::class, 'customers']);
            Route::get('incomplete-orders', [ResellerCustomerController::class, 'incomplete']);
            Route::post('incomplete-orders/{record}/contacted', [ResellerCustomerController::class, 'contacted'])->whereNumber('record');
            Route::post('incomplete-orders/{record}/order', [ResellerCustomerController::class, 'order'])->whereNumber('record');
            Route::get('help', [ResellerCustomerController::class, 'help']);
            // The reseller portal's support chat (19_SUPPORT_CHAT_PLAN.md), same surface and thread as the portal.
            Route::middleware('throttle:60,1')->group(fn () => SupportChatController::routes(SupportSurface::RESELLER, 'api.reseller.chat.'));
        });

        // Prices and money: the owner only.
        Route::middleware(AuthenticateResellerPortal::class.':owner')->group(function (): void {
            Route::get('dashboard', [ResellerMoneyController::class, 'dashboard']);
            Route::get('money', [ResellerMoneyController::class, 'show']);
            Route::post('withdrawals', [ResellerMoneyController::class, 'withdraw']);
            Route::get('products', [ResellerProductController::class, 'index']);
            Route::patch('products/{product}', [ResellerProductController::class, 'update'])->whereNumber('product');
            Route::post('products/prices', [ResellerProductController::class, 'prices']);
            Route::get('products/{product}/photos', [ResellerProductController::class, 'photos'])->whereNumber('product');
            Route::get('store', [ResellerStoreSetupController::class, 'show']);
            Route::patch('store', [ResellerStoreSetupController::class, 'update']);
            Route::get('store/label', [ResellerStoreSetupController::class, 'checkLabel']);
            Route::post('store/name', [ResellerStoreSetupController::class, 'name']);
            Route::post('store/logo', [ResellerStoreSetupController::class, 'logo']);
            Route::delete('store/logo', [ResellerStoreSetupController::class, 'removeLogo']);
            Route::post('store/banner', [ResellerStoreSetupController::class, 'banner']);
            Route::delete('store/banner', [ResellerStoreSetupController::class, 'removeBanner']);
            Route::post('store/slides', [ResellerStoreSetupController::class, 'addSlide'])->middleware('throttle:30,1');
            Route::post('store/slides/order', [ResellerStoreSetupController::class, 'orderSlides']);
            Route::patch('store/slides/{slide}', [ResellerStoreSetupController::class, 'linkSlide'])->where('slide', '[A-Za-z0-9]{1,20}');
            Route::delete('store/slides/{slide}', [ResellerStoreSetupController::class, 'removeSlide'])->where('slide', '[A-Za-z0-9]{1,20}');
            Route::get('store/domain', [ResellerStoreSetupController::class, 'domain']);
            Route::patch('store/domain', [ResellerStoreSetupController::class, 'saveDomain'])->middleware('throttle:20,1');
            Route::post('store/domain/check', [ResellerStoreSetupController::class, 'checkDomain'])->middleware('throttle:10,1');
            Route::get('store/pages', [ResellerStoreSetupController::class, 'pages']);
            Route::post('store/pages', [ResellerStoreSetupController::class, 'savePage'])->middleware('throttle:30,1');
            Route::patch('store/pages/{page}', [ResellerStoreSetupController::class, 'savePage'])->whereNumber('page');
            Route::delete('store/pages/{page}', [ResellerStoreSetupController::class, 'deletePage'])->whereNumber('page');
            Route::get('reports', [ResellerReportController::class, 'show']);
            Route::get('stock', [ResellerReportController::class, 'stock']);
            Route::get('expenses', [ResellerReportController::class, 'expenses']);
            Route::post('expenses', [ResellerReportController::class, 'addExpense']);
            Route::delete('expenses/{expense}', [ResellerReportController::class, 'deleteExpense'])->whereNumber('expense');
            Route::get('referral-team', [ResellerReferralTeamController::class, 'show']);
            Route::post('referral-team/apply', [ResellerReferralTeamController::class, 'apply'])->middleware('throttle:10,1');
            Route::get('team', [ResellerTeamController::class, 'index']);
            Route::post('team', [ResellerTeamController::class, 'store']);
            Route::patch('team/{member}', [ResellerTeamController::class, 'update'])->whereNumber('member');
            Route::post('team/{member}/password', [ResellerTeamController::class, 'password'])->whereNumber('member');
            Route::get('coupons', [ResellerCouponController::class, 'index']);
            Route::post('coupons', [ResellerCouponController::class, 'store']);
            Route::patch('coupons/{coupon}', [ResellerCouponController::class, 'update'])->whereNumber('coupon');
            Route::delete('coupons/{coupon}', [ResellerCouponController::class, 'destroy'])->whereNumber('coupon');
            Route::get('profile', [ResellerSelfServiceController::class, 'profile']);
            Route::patch('profile', [ResellerSelfServiceController::class, 'updateProfile']);
            Route::get('payout-accounts', [ResellerSelfServiceController::class, 'payoutAccounts']);
            Route::post('payout-accounts', [ResellerSelfServiceController::class, 'addPayoutAccount']);
            Route::patch('payout-accounts/{account}', [ResellerSelfServiceController::class, 'changePayoutAccount'])->whereNumber('account');
            Route::post('payout-accounts/{account}/default', [ResellerSelfServiceController::class, 'defaultPayoutAccount'])->whereNumber('account');
            Route::delete('payout-accounts/{account}', [ResellerSelfServiceController::class, 'removePayoutAccount'])->whereNumber('account');
            Route::get('vouchers', [ResellerSelfServiceController::class, 'vouchers']);
            Route::get('vouchers/{voucher}/pdf', [ResellerSelfServiceController::class, 'voucherPdf'])->whereNumber('voucher');
            Route::get('statement/file', [ResellerSelfServiceController::class, 'statement']);
            Route::get('reviews', [ResellerCustomerController::class, 'reviews']);
        });
    });

/*
|--------------------------------------------------------------------------
| Resellers' stores on StorX — the public store pages and their checkout
|--------------------------------------------------------------------------
| Called by the StorX server with the reseller panel's key, never by a
| browser. See docs/api/store-api.md.
*/
// StorX own domains (docs/api/store-api.md "Own domains"): which store a host is (StorX key), and the server's
// certificate question (no key: it only says yes or no about one name).
Route::prefix('v1/storx')->middleware(['throttle:store-api', ForceJsonResponse::class])->group(function (): void {
    Route::get('by-domain/{host}', [StorxDomainController::class, 'byDomain'])
        ->middleware([ResolveCompanyFromApiKey::class.':'.CompanyApiKey::SCOPE_RESELLER_PORTAL])
        ->where('host', '[A-Za-z0-9.-]{1,255}');
    Route::get('tls-ask', [StorxDomainController::class, 'tlsAsk'])->middleware('throttle:120,1');
});

Route::prefix('v1/stores/{label}')
    ->middleware(['throttle:store-api', ForceJsonResponse::class, ResolveCompanyFromApiKey::class.':'.CompanyApiKey::SCOPE_RESELLER_PORTAL, SetStorefrontApiLocale::class, ResolveStorxStore::class])
    ->group(function (): void {
        Route::get('/', [StoreController::class, 'show']);
        Route::get('products', [StoreController::class, 'products']);
        Route::get('products/{slug}', [StoreController::class, 'product']);
        Route::get('pages/{page}', [StoreController::class, 'page']);
        Route::get('sitemap', [StoreController::class, 'sitemap']);
        Route::post('quote', [StoreCheckoutController::class, 'quote']);
        Route::post('checkout', [StoreCheckoutController::class, 'place']);
        Route::post('payments/{payment}/finalize', [StoreCheckoutController::class, 'finalizePayment']);
        Route::get('orders/{number}', [StoreCheckoutController::class, 'order']);
    });
