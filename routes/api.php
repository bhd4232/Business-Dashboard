<?php

use App\Http\Controllers\Api\AndroidReleaseUploadController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ProductController;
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
use App\Http\Controllers\Api\V1\StorefrontQuoteRequestController;
use App\Http\Controllers\Api\V1\StorefrontReviewController;
use App\Http\Controllers\Api\V1\SupplierImportController;
use App\Http\Controllers\Api\V1\SupplierImportMediaController;
use App\Http\Controllers\Api\V1\SupplierImportPairController;
use App\Http\Controllers\SupportChatController;
use App\Http\Middleware\AuthenticateStorefrontCustomer;
use App\Http\Middleware\AuthenticateSupplierImportToken;
use App\Http\Middleware\EnsureNextjsSiteEnabled;
use App\Http\Middleware\EnsureStorefrontAccountsEnabled;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\ResolveCompanyFromApiKey;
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

        // The blog (Noor Solar move, step 5c).
        Route::get('blog', [StorefrontBlogController::class, 'index']);
        Route::get('blog/{slug}', [StorefrontBlogController::class, 'show']);

        // What visitors do with the blog: likes, views, comments and the newsletter (Noor Solar move).
        Route::post('blog/subscribe', [StorefrontBlogEngagementController::class, 'subscribe'])->middleware('throttle:storefront-blog-subscribe');
        Route::post('blog/comments/{comment}/like', [StorefrontBlogEngagementController::class, 'likeComment'])->whereNumber('comment')->middleware('throttle:storefront-blog-like');
        Route::get('blog/{slug}/engagement', [StorefrontBlogEngagementController::class, 'show']);
        Route::post('blog/{slug}/like', [StorefrontBlogEngagementController::class, 'like'])->middleware('throttle:storefront-blog-like');
        Route::post('blog/{slug}/view', [StorefrontBlogEngagementController::class, 'view'])->middleware('throttle:storefront-blog-view');
        Route::post('blog/{slug}/comments', [StorefrontBlogEngagementController::class, 'comment'])->middleware('throttle:storefront-blog-comment');

        // Support chat for the Next.js site (19_SUPPORT_CHAT_PLAN.md): the Next.js server sends its own visitor token.
        SupportChatController::routes(SupportSurface::WEBSITE, 'api.storefront.');

        // Checkout (Phase 2): the ERP prices everything; see StorefrontCheckoutController.
        Route::post('checkout/quote', [StorefrontCheckoutController::class, 'quote']);
        Route::post('checkout', [StorefrontCheckoutController::class, 'place']);
        Route::post('checkout/payments/{payment}/finalize', [StorefrontCheckoutController::class, 'finalizePayment']);
        Route::get('orders/{order_number}', [StorefrontCheckoutController::class, 'order']);

        // Quotation requests from the site's quote form: a CRM Lead with the products the buyer listed.
        Route::post('quote-requests', [StorefrontQuoteRequestController::class, 'store'])->middleware('throttle:storefront-lead');

        // What a visitor typed into a form and did not send (Noor Solar move: the website's form capture).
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
