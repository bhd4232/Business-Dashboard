<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\ProductSpec;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\WebsiteWebhookDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * What the Next.js website gets about a product beyond name, price and photos (Noor Solar move, step 3): model
 * number, the owner's availability label, lead time, the show-price switch, the specification table, the
 * downloadable files and the SEO text, each in the visitor's language.
 */
class StorefrontApiProductWebsiteFieldsTest extends TestCase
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

    // ------------------------------------------------------------ listing facts

    public function test_a_product_that_was_not_touched_looks_as_before(): void
    {
        $this->product('Jinko 620W Panel', 'JKM620', ['slug' => 'jinko-620w']);

        $data = $this->api('/api/v1/storefront/products/jinko-620w')->assertOk()->json('data');

        $this->assertNull($data['model']);
        $this->assertNull($data['availability']);
        $this->assertNull($data['lead_time']);
        $this->assertTrue($data['price_visible']);
        $this->assertEquals(500, $data['price']);
        $this->assertSame('in_stock', $data['stock_status']);
        $this->assertTrue($data['orderable']);
        $this->assertSame([], $data['specs']);
        $this->assertSame([], $data['documents']);
        $this->assertSame('Jinko 620W Panel', $data['seo']['title']);
    }

    public function test_the_listing_facts_are_sent_in_the_visitors_language(): void
    {
        $this->product('Inverter 50kW', 'INV50', [
            'slug' => 'inverter-50kw',
            'model_number' => 'SUN2000-50KTL',
            'short_description' => 'Three-phase string inverter.',
            'lead_time' => '7-10 days',
            'translations' => [
                'short_description' => ['bn' => 'থ্রি-ফেজ স্ট্রিং ইনভার্টার।'],
                'lead_time' => ['bn' => '৭-১০ দিন'],
            ],
        ]);

        $english = $this->api('/api/v1/storefront/products/inverter-50kw')->assertOk()->json('data');
        $this->assertSame('SUN2000-50KTL', $english['model']);
        $this->assertSame('Three-phase string inverter.', $english['short_description']);
        $this->assertSame('7-10 days', $english['lead_time']);

        $bangla = $this->api('/api/v1/storefront/products/inverter-50kw?lang=bn')->assertOk()->json('data');
        $this->assertSame('SUN2000-50KTL', $bangla['model']);
        $this->assertSame('থ্রি-ফেজ স্ট্রিং ইনভার্টার।', $bangla['short_description']);
        $this->assertSame('৭-১০ দিন', $bangla['lead_time']);

        // The card in a list carries the same facts.
        $card = $this->api('/api/v1/storefront/products?lang=bn')->assertOk()->json('data.0');
        $this->assertSame('৭-১০ দিন', $card['lead_time']);
    }

    public function test_the_minimum_order_text_is_sent_in_the_visitors_language_beside_the_number(): void
    {
        $this->product('Jinko 620W Panel', 'JKM620', [
            'slug' => 'jinko-620w',
            'moq' => 31,
            'moq_text' => '31 pcs (1 Pallet)',
            'translations' => ['moq_text' => ['bn' => '৩১ টি (১ প্যালেট)']],
        ]);
        $this->product('Plain Panel', 'PLAIN', ['slug' => 'plain-panel']);

        $english = $this->api('/api/v1/storefront/products/jinko-620w')->assertOk()->json('data');
        $this->assertSame('31 pcs (1 Pallet)', $english['moq_text']);
        $this->assertSame(31, $english['moq']);

        $this->assertSame('৩১ টি (১ প্যালেট)', $this->api('/api/v1/storefront/products/jinko-620w?lang=bn')->json('data.moq_text'));

        $cards = collect($this->api('/api/v1/storefront/products?lang=en')->assertOk()->json('data'))->keyBy('slug');
        $this->assertSame('31 pcs (1 Pallet)', $cards['jinko-620w']['moq_text']);
        $this->assertNull($cards['plain-panel']['moq_text'], 'a product without text sends null, not an empty string');
    }

    public function test_a_product_can_be_found_by_its_model_number(): void
    {
        $this->product('Inverter 50kW', 'INV50', ['model_number' => 'SUN2000-50KTL']);
        $this->product('Jinko 620W Panel', 'JKM620');

        $found = $this->api('/api/v1/storefront/products?q=SUN2000')->assertOk()->json('data');

        $this->assertCount(1, $found);
        $this->assertSame('INV50', $found[0]['sku']);
    }

    // ------------------------------------------------------------ availability label

    public function test_a_product_with_no_stock_is_hidden_unless_the_owner_labelled_it(): void
    {
        $this->product('Followed', 'AUTO1', ['stock' => 0]);
        $this->product('Labelled on request', 'REQ1', ['stock' => 0, 'availability_mode' => Product::AVAILABILITY_ON_REQUEST]);
        $this->product('Labelled incoming', 'INC1', ['stock' => 0, 'availability_mode' => Product::AVAILABILITY_INCOMING]);
        $this->product('Labelled in stock', 'IN1', ['stock' => 0, 'availability_mode' => Product::AVAILABILITY_IN_STOCK]);

        $listed = collect($this->api('/api/v1/storefront/products')->assertOk()->json('data'))->keyBy('sku');

        $this->assertEqualsCanonicalizing(['REQ1', 'INC1', 'IN1'], $listed->keys()->all());
        $this->assertSame('on_request', $listed['REQ1']['availability']);
        $this->assertSame('incoming', $listed['INC1']['availability']);
        $this->assertSame('in_stock', $listed['IN1']['availability']);

        // A label never makes a product with no stock buyable.
        $this->assertFalse($listed['REQ1']['orderable']);
        $this->assertFalse($listed['IN1']['orderable']);
        $this->api('/api/v1/storefront/products/'.$listed['REQ1']['slug'])->assertOk();
        $this->api('/api/v1/storefront/products/'.Product::query()->where('sku', 'AUTO1')->value('slug'))->assertNotFound();
    }

    public function test_out_of_stock_is_a_label_that_keeps_the_product_listed(): void
    {
        $this->product('Sold out but shown', 'OOS1', ['stock' => 0, 'availability_mode' => Product::AVAILABILITY_OUT_OF_STOCK]);

        $card = collect($this->api('/api/v1/storefront/products')->assertOk()->json('data'))->keyBy('sku')['OOS1'];

        $this->assertSame('out_of_stock', $card['availability']);
        $this->assertSame('out_of_stock', $card['stock_status']);
        $this->assertFalse($card['orderable'], 'the label never makes it buyable');
    }

    public function test_follow_the_stock_with_on_request_when_empty_shows_the_stock_while_there_is_some(): void
    {
        $this->product('Has stock', 'AUTOREQ-IN', ['stock' => 8, 'availability_mode' => Product::AVAILABILITY_AUTO_ON_REQUEST]);
        $this->product('Has no stock', 'AUTOREQ-OUT', ['stock' => 0, 'availability_mode' => Product::AVAILABILITY_AUTO_ON_REQUEST]);
        $this->product('Pre-order', 'AUTOREQ-PRE', ['stock' => 0, 'is_preorder' => true, 'availability_mode' => Product::AVAILABILITY_AUTO_ON_REQUEST]);
        $this->product('Plain follow', 'FOLLOW', ['stock' => 0]);

        $listed = collect($this->api('/api/v1/storefront/products')->assertOk()->json('data'))->keyBy('sku');

        // Listed even when empty, unlike the plain "follow the stock" product.
        $this->assertEqualsCanonicalizing(['AUTOREQ-IN', 'AUTOREQ-OUT', 'AUTOREQ-PRE'], $listed->keys()->all());
        $this->assertNull($listed['AUTOREQ-IN']['availability'], 'with stock the stock speaks');
        $this->assertSame('in_stock', $listed['AUTOREQ-IN']['stock_status']);
        $this->assertTrue($listed['AUTOREQ-IN']['orderable']);
        $this->assertSame('on_request', $listed['AUTOREQ-OUT']['availability']);
        $this->assertFalse($listed['AUTOREQ-OUT']['orderable']);
        $this->assertNull($listed['AUTOREQ-PRE']['availability'], 'a pre-order is open, so it is not "on request"');
    }

    public function test_the_category_count_includes_labelled_products(): void
    {
        $category = Category::query()->create(['name' => 'Inverters', 'slug' => 'inverters', 'is_active' => true]);
        $this->product('Labelled', 'REQ1', ['stock' => 0, 'availability_mode' => Product::AVAILABILITY_ON_REQUEST, 'category_id' => $category->getKey()]);
        $this->product('Followed', 'AUTO1', ['stock' => 0, 'category_id' => $category->getKey()]);

        $this->assertSame(1, $this->api('/api/v1/storefront/categories')->assertOk()->json('data.0.products_count'));
    }

    // ------------------------------------------------------------ show price

    public function test_a_hidden_price_never_leaves_the_erp(): void
    {
        $this->product('Quote only', 'Q1', [
            'slug' => 'quote-only',
            'price' => 900,
            'sale_price' => 750,
            'show_price' => false,
            'tier_prices' => [['min_qty' => 10, 'price' => 700]],
        ]);

        $card = $this->api('/api/v1/storefront/products')->assertOk()->json('data.0');
        $this->assertFalse($card['price_visible']);
        $this->assertNull($card['price']);
        $this->assertNull($card['sale_price']);
        $this->assertNull($card['selling_price']);
        $this->assertFalse($card['has_discount']);
        $this->assertSame(0, $card['discount_percent']);
        $this->assertSame([], $card['tier_prices']);
        $this->assertFalse($card['orderable']);

        $json = $this->api('/api/v1/storefront/products/quote-only')->assertOk()->getContent();
        $this->assertStringNotContainsString('900', $json);
        $this->assertStringNotContainsString('750', $json);
        $this->assertStringNotContainsString('700', $json);
    }

    public function test_a_hidden_price_does_not_show_in_the_order_of_a_list(): void
    {
        $this->product('Cheap', 'CHEAP', ['price' => 100, 'sale_price' => 100]);
        $this->product('Dear', 'DEAR', ['price' => 900, 'sale_price' => 900]);
        $this->product('Hidden', 'HID', ['price' => 500, 'sale_price' => 400, 'show_price' => false]);

        $ascending = collect($this->api('/api/v1/storefront/products?sort=price_asc')->json('data'))->pluck('sku')->all();
        $descending = collect($this->api('/api/v1/storefront/products?sort=price_desc')->json('data'))->pluck('sku')->all();

        $this->assertSame(['CHEAP', 'DEAR', 'HID'], $ascending);
        $this->assertSame(['DEAR', 'CHEAP', 'HID'], $descending);
        $this->assertSame([], collect($this->api('/api/v1/storefront/products?on_sale=1')->json('data'))->pluck('sku')->all());
    }

    public function test_a_quotation_only_product_is_refused_by_the_cart(): void
    {
        $this->product('Quote only', 'Q1', ['slug' => 'quote-only', 'show_price' => false]);
        $this->product('For sale', 'S1', ['slug' => 'for-sale']);

        $response = $this->postJson('/api/v1/storefront/checkout/quote', [
            'items' => [['slug' => 'quote-only', 'quantity' => 1], ['slug' => 'for-sale', 'quantity' => 1]],
        ], ['Authorization' => 'Bearer '.$this->apiToken]);

        $issues = collect($response->json('data.issues'));
        $this->assertTrue($issues->contains(fn (array $issue): bool => $issue['slug'] === 'quote-only' && $issue['code'] === 'quote_only'));
        $this->assertFalse($issues->contains(fn (array $issue): bool => $issue['slug'] === 'for-sale'));
        $this->assertCount(1, $response->json('data.lines'));
    }

    // ------------------------------------------------------------ specs, downloads, SEO

    public function test_the_specification_table_is_sent_in_order_and_in_the_visitors_language(): void
    {
        $product = $this->product('Jinko 620W Panel', 'JKM620', ['slug' => 'jinko-620w']);
        ProductSpec::query()->create(['product_id' => $product->getKey(), 'label' => 'Warranty', 'value' => '25 years', 'sort_order' => 2]);
        ProductSpec::query()->create([
            'product_id' => $product->getKey(),
            'label' => 'Rated power',
            'value' => '620 W',
            'sort_order' => 1,
            'translations' => ['label' => ['bn' => 'রেটেড পাওয়ার'], 'value' => ['bn' => '৬২০ ওয়াট']],
        ]);

        $this->assertSame(
            [['label' => 'Rated power', 'value' => '620 W'], ['label' => 'Warranty', 'value' => '25 years']],
            $this->api('/api/v1/storefront/products/jinko-620w')->json('data.specs'),
        );
        $this->assertSame(
            ['label' => 'রেটেড পাওয়ার', 'value' => '৬২০ ওয়াট'],
            $this->api('/api/v1/storefront/products/jinko-620w?lang=bn')->json('data.specs.0'),
        );
    }

    public function test_a_listing_card_carries_the_first_two_specs_in_order_and_in_the_visitors_language(): void
    {
        $product = $this->product('Jinko 620W Panel', 'JKM620', ['slug' => 'jinko-620w']);
        ProductSpec::query()->create(['product_id' => $product->getKey(), 'label' => 'Warranty', 'value' => '25 years', 'sort_order' => 3]);
        ProductSpec::query()->create([
            'product_id' => $product->getKey(),
            'label' => 'Rated power',
            'value' => '620 W',
            'sort_order' => 1,
            'translations' => ['label' => ['bn' => 'রেটেড পাওয়ার'], 'value' => ['bn' => '৬২০ ওয়াট']],
        ]);
        ProductSpec::query()->create(['product_id' => $product->getKey(), 'label' => 'Efficiency', 'value' => '22.6%', 'sort_order' => 2]);
        $this->product('Plain Panel', 'PLAIN', ['slug' => 'plain-panel']);

        $cards = collect($this->api('/api/v1/storefront/products')->assertOk()->json('data'))->keyBy('slug');

        $this->assertSame(
            [['label' => 'Rated power', 'value' => '620 W'], ['label' => 'Efficiency', 'value' => '22.6%']],
            $cards['jinko-620w']['key_specs'],
        );
        $this->assertSame([], $cards['plain-panel']['key_specs']);
        $bangla = collect($this->api('/api/v1/storefront/products?lang=bn')->json('data'))->keyBy('slug');
        $this->assertSame(['label' => 'রেটেড পাওয়ার', 'value' => '৬২০ ওয়াট'], $bangla['jinko-620w']['key_specs'][0]);
        // the detail answer carries them too, and still the whole table under `specs`
        $detail = $this->api('/api/v1/storefront/products/jinko-620w')->json('data');
        $this->assertCount(2, $detail['key_specs']);
        $this->assertCount(3, $detail['specs']);
    }

    public function test_listing_cards_load_their_specs_in_one_query_not_one_per_product(): void
    {
        foreach (range(1, 6) as $i) {
            $product = $this->product("Panel {$i}", "P{$i}", ['slug' => "panel-{$i}"]);
            ProductSpec::query()->create(['product_id' => $product->getKey(), 'label' => 'Power', 'value' => "{$i}00 W", 'sort_order' => 1]);
        }

        $queries = 0;
        \DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'product_specs')) {
                $queries++;
            }
        });

        $this->api('/api/v1/storefront/products')->assertOk();

        $this->assertSame(1, $queries);
    }

    public function test_the_downloads_have_a_public_link_and_a_title_in_the_visitors_language(): void
    {
        $product = $this->product('Jinko 620W Panel', 'JKM620', ['slug' => 'jinko-620w']);
        ProductDocument::query()->create([
            'product_id' => $product->getKey(),
            'kind' => ProductDocument::KIND_DATASHEET,
            'path' => 'products/documents/jkm620.pdf',
            'sort_order' => 1,
        ]);
        ProductDocument::query()->create([
            'product_id' => $product->getKey(),
            'kind' => ProductDocument::KIND_MANUAL,
            'title' => 'Installation manual',
            'translations' => ['title' => ['bn' => 'ইনস্টলেশন ম্যানুয়াল']],
            'path' => 'products/documents/install.pdf',
            'sort_order' => 2,
        ]);

        $english = $this->api('/api/v1/storefront/products/jinko-620w')->json('data.documents');
        $this->assertSame(['datasheet', 'manual'], array_column($english, 'kind'));
        $this->assertSame('Datasheet', $english[0]['title']);
        $this->assertSame('Installation manual', $english[1]['title']);
        $this->assertStringContainsString('jkm620.pdf', $english[0]['url']);
        $this->assertStringStartsWith('http', $english[0]['url']);

        $bangla = $this->api('/api/v1/storefront/products/jinko-620w?lang=bn')->json('data.documents');
        $this->assertSame('ইনস্টলেশন ম্যানুয়াল', $bangla[1]['title']);
        // The kind's own name, in Bangla, when the admin wrote no title.
        $this->assertSame(__('Datasheet', [], 'bn'), $bangla[0]['title']);
    }

    public function test_every_kind_of_file_the_old_site_had_is_a_kind_here_with_a_bangla_name(): void
    {
        foreach (['datasheet', 'warranty', 'certificate', 'manual', 'test_report', 'packing_sheet'] as $kind) {
            $this->assertArrayHasKey($kind, ProductDocument::KINDS);
            $this->assertNotSame(ProductDocument::KINDS[$kind], __(ProductDocument::KINDS[$kind], [], 'bn'), $kind.' has no Bangla name');
        }

        $product = $this->product('Jinko 620W Panel', 'JKM620', ['slug' => 'jinko-620w']);
        ProductDocument::query()->create(['product_id' => $product->getKey(), 'kind' => 'test_report', 'path' => 'products/documents/report.pdf']);

        $this->assertSame('test_report', $this->api('/api/v1/storefront/products/jinko-620w')->json('data.documents.0.kind'));
        $this->assertSame('টেস্ট রিপোর্ট', $this->api('/api/v1/storefront/products/jinko-620w?lang=bn')->json('data.documents.0.title'));
    }

    public function test_the_seo_text_is_the_admins_own_when_there_is_one(): void
    {
        $this->product('Plain', 'P1', ['slug' => 'plain', 'description' => '<p>A plain panel.</p>']);
        $this->product('Tuned', 'T1', [
            'slug' => 'tuned',
            'description' => '<p>Long description.</p>',
            'meta_title' => 'Buy Tuned panels in Dhaka',
            'meta_description' => 'Best price for tuned panels.',
            'translations' => ['meta_title' => ['bn' => 'ঢাকায় টিউনড প্যানেল কিনুন']],
        ]);

        $plain = $this->api('/api/v1/storefront/products/plain')->json('data.seo');
        $this->assertSame('Plain', $plain['title']);
        $this->assertSame('A plain panel.', $plain['description']);

        $this->assertSame(
            ['title' => 'Buy Tuned panels in Dhaka', 'description' => 'Best price for tuned panels.'],
            $this->api('/api/v1/storefront/products/tuned')->json('data.seo'),
        );
        $bangla = $this->api('/api/v1/storefront/products/tuned?lang=bn')->json('data.seo');
        $this->assertSame('ঢাকায় টিউনড প্যানেল কিনুন', $bangla['title']);
        // No Bangla description was written: the English one shows rather than a blank.
        $this->assertSame('Best price for tuned panels.', $bangla['description']);
    }

    // ------------------------------------------------------------ isolation

    public function test_another_companys_specs_and_files_never_show(): void
    {
        $mine = $this->product('Mine', 'MINE1', ['slug' => 'mine']);
        ProductSpec::query()->create(['product_id' => $mine->getKey(), 'label' => 'Mine', 'value' => '1']);

        [$other] = $this->makeCompany('Other Co', 'other-co');
        app(CompanyContext::class)->set($other);
        $theirs = $this->product('Theirs', 'THEIRS1', ['slug' => 'theirs']);
        ProductSpec::query()->create(['product_id' => $theirs->getKey(), 'label' => 'Theirs', 'value' => '2']);
        ProductDocument::query()->create(['product_id' => $theirs->getKey(), 'kind' => 'manual', 'path' => 'products/documents/theirs.pdf']);
        app(CompanyContext::class)->set($this->company);

        $data = $this->api('/api/v1/storefront/products/mine')->assertOk()->json('data');

        $this->assertSame([['label' => 'Mine', 'value' => '1']], $data['specs']);
        $this->assertSame([], $data['documents']);
        $this->api('/api/v1/storefront/products/theirs')->assertNotFound();
    }

    public function test_saving_a_spec_row_tells_the_website_to_refresh_the_product(): void
    {
        $product = $this->product('Jinko 620W Panel', 'JKM620');

        $this->mock(WebsiteWebhookDispatcher::class, function ($mock) use ($product): void {
            $mock->shouldReceive('dispatchProductUpdated')
                ->once()
                ->withArgs(fn (Product $sent): bool => $sent->is($product));
        });

        ProductSpec::query()->create(['product_id' => $product->getKey(), 'label' => 'Power', 'value' => '620 W']);
    }

    // ------------------------------------------------------------ helpers

    protected function api(string $uri): TestResponse
    {
        $response = $this->getJson($uri, ['Authorization' => 'Bearer '.$this->apiToken]);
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
    protected function makeCompany(string $name, string $slug): array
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
            'nextjs_site_enabled' => true,
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $token];
    }
}
