<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Lead;
use App\Models\LeadItem;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * POST /api/v1/storefront/quote-requests: a quotation request from the Next.js site's quote form
 * lands on the CRM as a Lead (source "website") with the products the buyer listed.
 */
class StorefrontApiQuoteRequestTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->apiToken] = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    // ------------------------------------------------------------ the gates

    public function test_it_needs_the_company_key_and_the_next_js_site_switched_on(): void
    {
        $this->postJson('/api/v1/storefront/quote-requests', $this->payload())->assertStatus(401)->assertJsonPath('error', 'missing_api_key');

        [, $offToken] = $this->makeCompany('Retail Co', 'retail-co', enabled: false);
        $this->quote($this->payload(), $offToken)->assertStatus(403)->assertJsonPath('error', 'nextjs_site_disabled');

        $this->assertSame(0, Lead::query()->withoutGlobalScopes()->count());
    }

    // ------------------------------------------------------------ a request

    public function test_a_request_becomes_a_website_lead_with_its_details_and_items(): void
    {
        $panel = $this->product('Jinko 620W N-Type Panel', 'JKM620', ['slug' => 'jinko-620w']);

        $response = $this->quote($this->payload([
            'name' => '  Rahim Uddin ',
            'phone' => '+880 1712-345678',
            'email' => 'rahim@example.test',
            'company' => 'Rahim Textile Ltd',
            'location' => 'Gazipur',
            'quantity' => '2 containers',
            'message' => 'Need delivery before March.',
            'source_page' => '/en/products/jinko-620w',
            'utm_source' => 'facebook',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'winter-sale',
            'items' => [
                ['product_slug' => 'jinko-620w', 'name' => 'ignored when the product is ours', 'model' => 'JKM620N', 'quantity' => '500 pcs'],
                ['name' => '10kW Hybrid Inverter', 'quantity' => '4', 'unit_note' => 'pcs'],
            ],
        ]))->assertCreated();

        $year = now()->format('Y');
        $response->assertJsonPath('data.reference', "Q-{$year}-000001")
            ->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.items_count', 2);

        $lead = Lead::query()->firstOrFail();
        $this->assertSame('Rahim Uddin', $lead->name);
        $this->assertSame('01712345678', $lead->phone, 'phones are stored in the local 01XXXXXXXXX form');
        $this->assertSame('website', $lead->source);
        $this->assertSame('new', $lead->status);
        $this->assertSame('Rahim Textile Ltd', $lead->company_name);
        $this->assertSame('Gazipur', $lead->location);
        $this->assertSame('2 containers', $lead->quantity_note);
        $this->assertSame('Need delivery before March.', $lead->note);
        $this->assertSame('/en/products/jinko-620w', $lead->source_page);
        $this->assertSame(['facebook', 'cpc', 'winter-sale'], [$lead->utm_source, $lead->utm_medium, $lead->utm_campaign]);
        $this->assertSame('Jinko 620W N-Type Panel × 500 pcs, 10kW Hybrid Inverter × 4', $lead->interest);
        $this->assertSame($this->company->getKey(), $lead->company_id);

        $items = $lead->items;
        $this->assertCount(2, $items);
        $this->assertSame($panel->getKey(), $items[0]->product_id);
        $this->assertSame('Jinko 620W N-Type Panel', $items[0]->name, 'a product of ours is named by the product, not by the typed name');
        $this->assertSame('JKM620N', $items[0]->model);
        $this->assertSame('500 pcs', $items[0]->quantity);
        $this->assertNull($items[1]->product_id);
        $this->assertSame('10kW Hybrid Inverter', $items[1]->name);
        $this->assertSame('pcs', $items[1]->unit_note);
        $this->assertSame([0, 1], $items->pluck('sort_order')->all());
    }

    public function test_a_request_needs_only_a_name_and_a_phone(): void
    {
        $this->quote(['name' => 'Karim', 'phone' => '01812345678'])->assertCreated()->assertJsonPath('data.items_count', 0);

        $lead = Lead::query()->firstOrFail();
        $this->assertNull($lead->interest);
        $this->assertNull($lead->company_name);
        $this->assertCount(0, $lead->items);
    }

    public function test_bad_input_is_refused_and_nothing_is_saved(): void
    {
        $this->quote([])->assertStatus(422)->assertJsonValidationErrors(['name', 'phone']);
        $this->quote($this->payload(['email' => 'not-an-email']))->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->quote($this->payload(['items' => [['quantity' => '5']]]))->assertStatus(422)->assertJsonValidationErrors(['items.0.name']);
        $this->quote($this->payload(['items' => array_fill(0, 51, ['name' => 'Panel'])]))->assertStatus(422)->assertJsonValidationErrors(['items']);

        $this->assertSame(0, Lead::query()->count());
        $this->assertSame(0, LeadItem::query()->count());
    }

    public function test_a_line_whose_product_is_unknown_and_unnamed_is_left_out(): void
    {
        $this->quote($this->payload(['items' => [
            ['product_slug' => 'removed-product', 'quantity' => '3'],
            ['name' => 'Battery 5kWh', 'quantity' => '2'],
        ]]))->assertCreated()->assertJsonPath('data.items_count', 1);

        $this->assertSame(['Battery 5kWh'], LeadItem::query()->pluck('name')->all());
    }

    public function test_another_companys_product_is_never_matched(): void
    {
        [$other, $otherToken] = $this->makeCompany('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        $this->product('Other Co Panel', 'OTH1', ['slug' => 'shared-slug']);
        app(CompanyContext::class)->set($this->company);

        $this->quote($this->payload(['items' => [['product_slug' => 'shared-slug', 'name' => 'Typed name']]]))->assertCreated();

        $item = LeadItem::query()->firstOrFail();
        $this->assertNull($item->product_id);
        $this->assertSame('Typed name', $item->name);
        $this->assertSame($this->company->getKey(), $item->company_id);
    }

    // ----------------------------------------------- numbering and repeats

    public function test_references_count_up_per_company_and_year(): void
    {
        $year = now()->format('Y');

        $this->quote($this->payload())->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000001");
        $this->quote($this->payload())->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000002");

        [$other, $otherToken] = $this->makeCompany('Other Co', 'other-co');
        $this->quote($this->payload(), $otherToken)->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000001");
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(2, Lead::query()->count());
    }

    public function test_a_lead_in_trash_still_holds_its_number(): void
    {
        $year = now()->format('Y');
        $this->quote($this->payload())->assertCreated();
        Lead::query()->firstOrFail()->delete();

        $this->quote($this->payload())->assertCreated()->assertJsonPath('data.reference', "Q-{$year}-000002");
    }

    public function test_sending_the_same_external_reference_again_returns_the_request_already_received(): void
    {
        $first = $this->quote($this->payload(['external_reference' => 'form-abc-123']))->assertCreated();
        $again = $this->quote($this->payload(['external_reference' => 'form-abc-123', 'name' => 'Someone else']))->assertOk();

        $this->assertSame($first->json('data.reference'), $again->json('data.reference'));
        $this->assertSame(1, Lead::query()->count());
        $this->assertSame('Rahim', Lead::query()->firstOrFail()->name);
    }

    // ------------------------------------------------------------ abuse

    public function test_one_visitor_cannot_flood_the_requests_but_others_still_can(): void
    {
        RateLimiter::clear('storefront-lead:'.sha1($this->apiToken).':203.0.113.9');

        foreach (range(1, 10) as $i) {
            $this->quote($this->payload(['client_ip' => '203.0.113.9']))->assertCreated();
        }

        $this->quote($this->payload(['client_ip' => '203.0.113.9']))->assertStatus(429);
        $this->quote($this->payload(['client_ip' => '198.51.100.4']))->assertCreated();
    }

    // ------------------------------------------------------------ helpers

    /** @param array<string, mixed> $overrides */
    protected function payload(array $overrides = []): array
    {
        return array_merge(['name' => 'Rahim', 'phone' => '01712345678'], $overrides);
    }

    protected function quote(array $data, ?string $apiToken = null): TestResponse
    {
        $response = $this->postJson('/api/v1/storefront/quote-requests', $data, ['Authorization' => 'Bearer '.($apiToken ?? $this->apiToken)]);

        // The API clears its company when the call ends; the test goes on as that company's admin.
        app(CompanyContext::class)->set($this->company);

        return $response;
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
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $token];
    }
}
