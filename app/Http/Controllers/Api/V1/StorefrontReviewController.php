<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProductReview;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\StorefrontCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A product review from a visitor who is not a customer (POST /api/v1/storefront/reviews): no account,
 * no order. It is the "review us" form of a business-to-business website.
 *
 * Off until the owner turns on "Visitors can review products without an account" on the Next.js site
 * (`guest_reviews_enabled`, answer `403 guest_reviews_disabled` while off). A review always starts as
 * pending and is shown on the website only after the owner approves it under Reviews, exactly like a
 * customer's review. The limiter (`storefront-review`) counts per visitor (`client_ip`), not per website
 * server. A spam trap field is the website's job, before it calls the ERP.
 *
 * Reviews from customers with an order stay on `POST /account/orders/{order_number}/reviews`.
 */
class StorefrontReviewController extends Controller
{
    public function __construct(protected CompanyContext $context) {}

    public function store(Request $request): JsonResponse
    {
        /** @var StorefrontSetting $setting */
        $setting = $request->attributes->get('storefront_setting');

        if (! $setting->guest_reviews_enabled) {
            return response()->json(['ok' => false, 'error' => 'guest_reviews_disabled'], 403);
        }

        $data = $request->validate([
            'product_slug' => ['required', 'string', 'max:255'],
            'author_name' => ['required', 'string', 'min:2', 'max:100', 'not_regex:/[<>]/'],
            'author_role' => ['nullable', 'string', 'max:100'],
            'company' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:150'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            // Plain text only: the website draws it as text, and an HTML tag in a review is never wanted.
            'comment' => ['required', 'string', 'min:10', 'max:2000', 'not_regex:/[<>]/'],
        ]);

        $product = (new StorefrontCatalogService($this->context->company()))
            ->visibleProducts()
            ->where('slug', $data['product_slug'])
            ->first();

        if (! $product) {
            return response()->json(['ok' => false, 'error' => 'product_not_found'], 404);
        }

        $review = ProductReview::query()->create([
            'product_id' => $product->getKey(),
            'customer_name' => trim($data['author_name']),
            'author_role' => $this->clean($data['author_role'] ?? null),
            'company_name' => $this->clean($data['company'] ?? null),
            'title' => $this->clean($data['title'] ?? null),
            'rating' => $data['rating'],
            'comment' => trim($data['comment']),
            'status' => ProductReview::STATUS_PENDING,
        ]);

        return response()->json(['data' => ['status' => $review->status, 'rating' => (int) $review->rating]], 201);
    }

    protected function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
