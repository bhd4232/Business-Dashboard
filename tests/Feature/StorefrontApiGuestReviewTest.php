<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * POST /api/v1/storefront/reviews: a product review from a visitor with no account and no order. Off until
 * the owner allows it, always moderated, plain text only, limited per visitor.
 */
class StorefrontApiGuestReviewTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->apiToken] = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
        $this->product('Jinko 620W Panel', 'JKM620', ['slug' => 'jinko-620w']);
    }

    // ------------------------------------------------------------ the gates

    public function test_it_needs_the_company_key_and_the_next_js_site_switched_on(): void
    {
        $this->postJson('/api/v1/storefront/reviews', $this->payload())->assertStatus(401)->assertJsonPath('error', 'missing_api_key');

        [, $offToken] = $this->makeCompany('Retail Co', 'retail-co', enabled: false);
        $this->review($this->payload(), $offToken)->assertStatus(403)->assertJsonPath('error', 'nextjs_site_disabled');
    }

    public function test_it_is_off_until_the_owner_turns_it_on(): void
    {
        $this->settings()->update(['guest_reviews_enabled' => false]);

        $this->review($this->payload())->assertStatus(403)->assertJsonPath('error', 'guest_reviews_disabled');
        $this->assertSame(0, ProductReview::query()->count());

        $this->settings()->update(['guest_reviews_enabled' => true]);
        $this->review($this->payload())->assertCreated();
    }

    public function test_a_new_site_starts_with_guest_reviews_off(): void
    {
        $fresh = StorefrontSetting::query()->create([
            'company_id' => Company::query()->create(['name' => 'Fresh', 'slug' => 'fresh', 'domain' => 'fresh.example.test', 'invoice_prefix' => 'FRE', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true])->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
        ]);

        $this->assertFalse((bool) $fresh->fresh()->guest_reviews_enabled);
    }

    // ------------------------------------------------------------ a review

    public function test_a_review_waits_for_approval_and_shows_its_author_details_only_after_it(): void
    {
        $this->review($this->payload([
            'author_name' => '  Rahim Uddin ',
            'author_role' => 'Procurement Manager',
            'company' => 'Rahim Textile Ltd',
            'title' => 'Reliable supply',
            'rating' => 5,
            'comment' => 'Delivered on time and the panels tested well.',
        ]))->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.rating', 5);

        $review = ProductReview::query()->sole();
        $this->assertSame('Rahim Uddin', $review->customer_name);
        $this->assertSame('Procurement Manager', $review->author_role);
        $this->assertSame('Rahim Textile Ltd', $review->company_name);
        $this->assertSame('Reliable supply', $review->title);
        $this->assertNull($review->order_id);
        $this->assertNull($review->customer_id);
        $this->assertSame($this->company->getKey(), $review->company_id);
        $this->assertSame(ProductReview::STATUS_PENDING, $review->status);

        // Pending: not on the product page, not in the rating.
        $page = $this->getJson('/api/v1/storefront/products/jinko-620w', ['Authorization' => 'Bearer '.$this->apiToken])->assertOk();
        $this->assertSame([], $page->json('data.reviews'));
        $this->assertSame(0, $page->json('data.rating.count'));

        $review->update(['status' => ProductReview::STATUS_APPROVED]);
        app(CompanyContext::class)->set($this->company);

        $page = $this->getJson('/api/v1/storefront/products/jinko-620w', ['Authorization' => 'Bearer '.$this->apiToken])->assertOk();
        $page->assertJsonPath('data.reviews.0.customer_name', 'Rahim Uddin')
            ->assertJsonPath('data.reviews.0.title', 'Reliable supply')
            ->assertJsonPath('data.reviews.0.author_role', 'Procurement Manager')
            ->assertJsonPath('data.reviews.0.company', 'Rahim Textile Ltd')
            ->assertJsonPath('data.reviews.0.rating', 5)
            ->assertJsonPath('data.rating.count', 1);
    }

    public function test_the_optional_details_may_be_left_out(): void
    {
        $this->review($this->payload())->assertCreated();

        $review = ProductReview::query()->sole();
        $this->assertNull($review->author_role);
        $this->assertNull($review->company_name);
        $this->assertNull($review->title);
    }

    public function test_a_customers_own_review_still_shows_without_the_new_details(): void
    {
        ProductReview::query()->create([
            'product_id' => Product::query()->where('slug', 'jinko-620w')->value('id'),
            'customer_name' => 'An old customer', 'rating' => 4, 'comment' => 'Good', 'status' => ProductReview::STATUS_APPROVED,
        ]);

        $this->getJson('/api/v1/storefront/products/jinko-620w', ['Authorization' => 'Bearer '.$this->apiToken])
            ->assertJsonPath('data.reviews.0.customer_name', 'An old customer')
            ->assertJsonPath('data.reviews.0.title', null)
            ->assertJsonPath('data.reviews.0.company', null);
    }

    // ------------------------------------------------------------ bad input

    public function test_bad_input_is_refused_and_nothing_is_saved(): void
    {
        $this->review([])->assertStatus(422)->assertJsonValidationErrors(['product_slug', 'author_name', 'rating', 'comment']);
        $this->review($this->payload(['rating' => 0]))->assertStatus(422)->assertJsonValidationErrors(['rating']);
        $this->review($this->payload(['rating' => 6]))->assertStatus(422)->assertJsonValidationErrors(['rating']);
        $this->review($this->payload(['rating' => 'five']))->assertStatus(422)->assertJsonValidationErrors(['rating']);
        $this->review($this->payload(['author_name' => 'A']))->assertStatus(422)->assertJsonValidationErrors(['author_name']);
        $this->review($this->payload(['comment' => 'Too short']))->assertStatus(422)->assertJsonValidationErrors(['comment']);
        $this->review($this->payload(['comment' => str_repeat('a', 2001)]))->assertStatus(422)->assertJsonValidationErrors(['comment']);
        $this->review($this->payload(['title' => str_repeat('a', 151)]))->assertStatus(422)->assertJsonValidationErrors(['title']);

        $this->assertSame(0, ProductReview::query()->count());
    }

    public function test_html_in_a_name_or_a_review_is_refused(): void
    {
        $this->review($this->payload(['author_name' => '<b>Rahim</b>']))->assertStatus(422)->assertJsonValidationErrors(['author_name']);
        $this->review($this->payload(['comment' => 'Great <script>alert(1)</script> panels']))->assertStatus(422)->assertJsonValidationErrors(['comment']);

        $this->assertSame(0, ProductReview::query()->count());
    }

    // ------------------------------------------------------------ the product

    public function test_an_unknown_or_hidden_product_is_not_found(): void
    {
        $this->review($this->payload(['product_slug' => 'no-such-product']))->assertStatus(404)->assertJsonPath('error', 'product_not_found');

        $this->product('Hidden Panel', 'HID1', ['slug' => 'hidden-panel', 'is_active' => false]);
        $this->review($this->payload(['product_slug' => 'hidden-panel']))->assertStatus(404)->assertJsonPath('error', 'product_not_found');

        $this->assertSame(0, ProductReview::query()->count());
    }

    public function test_another_companys_product_is_never_reviewed(): void
    {
        [$other] = $this->makeCompany('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        $this->product('Other Panel', 'OTH1', ['slug' => 'other-panel']);
        app(CompanyContext::class)->set($this->company);

        $this->review($this->payload(['product_slug' => 'other-panel']))->assertStatus(404);

        $this->assertSame(0, ProductReview::query()->withoutGlobalScopes()->count());
    }

    // ------------------------------------------------------------ abuse

    public function test_one_visitor_is_limited_to_five_reviews_in_ten_minutes_but_others_are_not(): void
    {
        RateLimiter::clear('storefront-review:'.sha1($this->apiToken).':203.0.113.9');

        foreach (range(1, 5) as $i) {
            $this->review($this->payload(['client_ip' => '203.0.113.9']))->assertCreated();
        }

        $this->review($this->payload(['client_ip' => '203.0.113.9']))->assertStatus(429);
        $this->review($this->payload(['client_ip' => '198.51.100.4']))->assertCreated();
    }

    // ------------------------------------------------------------ helpers

    /** @param array<string, mixed> $overrides */
    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'product_slug' => 'jinko-620w',
            'author_name' => 'Rahim',
            'rating' => 4,
            'comment' => 'Solid panels, delivered as promised.',
        ], $overrides);
    }

    protected int $visitors = 0;

    protected function review(array $data, ?string $apiToken = null): TestResponse
    {
        // The limiter counts every call, wrong ones too, per visitor: each call is a new visitor unless a test says otherwise.
        $data += ['client_ip' => '10.0.0.'.++$this->visitors];

        $response = $this->postJson('/api/v1/storefront/reviews', $data, ['Authorization' => 'Bearer '.($apiToken ?? $this->apiToken)]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    protected function settings(): StorefrontSetting
    {
        return StorefrontSetting::query()->where('company_id', $this->company->getKey())->firstOrFail();
    }

    protected function product(string $name, string $sku, array $attributes = []): Product
    {
        return Product::query()->create($attributes + [
            'name' => $name,
            'sku' => $sku,
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => 300,
            'stock' => 20,
            'unit' => 'pcs',
            'weight_kg' => 1,
            'reorder_level' => 1,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
    }

    /** @return array{0: Company, 1: string} */
    protected function makeCompany(string $name, string $slug, bool $enabled = true): array
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'domain' => $slug.'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => $enabled,
            'guest_reviews_enabled' => true,
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $token];
    }
}
