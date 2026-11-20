<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\StorefrontPage;
use App\Models\StorefrontSetting;
use App\Models\StorefrontSlide;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * /api/v1/storefront/* returns admin-entered text in the language the Next.js site asked for (`?lang=` or the
 * `X-Locale` header). A text without a version in that language shows the entered text, never a blank.
 */
class StorefrontApiTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'ZamZam International',
            'slug' => 'zamzam-international',
            'domain' => 'zamzamint.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'ZZI',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
        ]);

        [, $this->token] = CompanyApiKey::generate($this->company);
        app(CompanyContext::class)->set($this->company);
    }

    public function test_products_come_back_in_the_language_the_site_asked_for(): void
    {
        $this->product('Rice', 'SKU-RICE', ['translations' => ['name' => ['bn' => 'চাল']]]);

        $this->assertSame('চাল', $this->api('products?lang=bn')->assertOk()->json('data.0.name'));
        $this->assertSame('Rice', $this->api('products?lang=en')->assertOk()->json('data.0.name'));
        $this->assertSame('Rice', $this->api('products')->assertOk()->json('data.0.name'));
    }

    public function test_the_language_can_also_come_in_the_x_locale_header(): void
    {
        $this->product('Rice', 'SKU-RICE', ['translations' => ['name' => ['bn' => 'চাল']]]);

        $this->withHeaders(['Authorization' => 'Bearer '.$this->token, 'X-Locale' => 'bn'])
            ->getJson('/api/v1/storefront/products')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'চাল');
    }

    public function test_a_product_without_a_bangla_version_shows_the_entered_text(): void
    {
        $this->product('Rice', 'SKU-RICE');

        $this->assertSame('Rice', $this->api('products?lang=bn')->assertOk()->json('data.0.name'));
    }

    public function test_the_product_page_translates_its_name_and_description(): void
    {
        $this->product('Rice', 'SKU-RICE', [
            'slug' => 'rice',
            'description' => '<p>Good rice</p>',
            'translations' => ['name' => ['bn' => 'চাল'], 'description' => ['bn' => '<p>ভালো চাল</p>']],
        ]);

        $bangla = $this->api('products/rice?lang=bn')->assertOk()->json('data');

        $this->assertSame('চাল', $bangla['seo']['title']);
        $this->assertStringContainsString('ভালো চাল', $bangla['description_html']);
        $this->assertStringNotContainsString('Good rice', $bangla['description_html']);

        $english = $this->api('products/rice?lang=en')->assertOk()->json('data');

        $this->assertStringContainsString('Good rice', $english['description_html']);
    }

    public function test_categories_and_collections_are_translated(): void
    {
        $category = Category::query()->create([
            'name' => 'Rice',
            'slug' => 'rice',
            'description' => 'Plain description',
            'tagline' => 'Fresh',
            'is_active' => true,
            'translations' => ['name' => ['bn' => 'চাল'], 'tagline' => ['bn' => 'তাজা']],
        ]);
        $product = $this->product('Rice 5 kg', 'SKU-5KG', [
            'category_id' => $category->getKey(),
            'translations' => ['name' => ['bn' => 'চাল ৫ কেজি']],
        ]);
        $this->collection('Flash Sale', Offer::KIND_FLASH_SALE, [$product], [
            'short_description' => 'Today only',
            'translations' => ['title' => ['bn' => 'ফ্ল্যাশ সেল'], 'short_description' => ['bn' => 'শুধু আজকের জন্য']],
        ]);

        $category = $this->api('categories?lang=bn')->assertOk()->json('data.0');

        $this->assertSame('চাল', $category['name']);
        $this->assertSame('তাজা', $category['tagline']);
        $this->assertSame('Plain description', $category['description'], 'no Bangla description: the entered text');

        $collection = $this->api('collections?lang=bn')->assertOk()->json('data.0');

        $this->assertSame('ফ্ল্যাশ সেল', $collection['title']);
        $this->assertSame('শুধু আজকের জন্য', $collection['short_description']);
        $this->assertSame('চাল ৫ কেজি', $collection['products'][0]['name']);

        $this->assertSame('Flash Sale', $this->api('collections?lang=en')->assertOk()->json('data.0.title'));
    }

    public function test_slides_pages_and_the_site_text_are_translated(): void
    {
        $product = $this->product('Rice', 'SKU-RICE', ['translations' => ['name' => ['bn' => 'চাল']]]);
        StorefrontSlide::query()->create([
            'image' => 'https://cdn.example.test/a.jpg',
            'heading' => 'Fresh stock',
            'subheading' => 'Daily delivery',
            'cta_label' => 'Shop',
            'cta_url' => '/products',
            'product_id' => $product->getKey(),
            'sort_order' => 1,
            'is_active' => true,
            'translations' => ['heading' => ['bn' => 'তাজা মজুত'], 'cta_label' => ['bn' => 'কিনুন']],
        ]);
        StorefrontPage::query()->create([
            'title' => 'About Us',
            'excerpt' => 'Who we are',
            'content' => '<p>Hello</p>',
            'meta_title' => 'About',
            'meta_description' => 'About us',
            'is_published' => true,
            'sort_order' => 1,
            'translations' => [
                'title' => ['bn' => 'আমাদের সম্পর্কে'],
                'content' => ['bn' => '<p>স্বাগতম</p>'],
                'meta_title' => ['bn' => 'আমাদের সম্পর্কে'],
            ],
        ]);

        $setting = StorefrontSetting::query()
            ->where('company_id', $this->company->getKey())
            ->where('site_type', StorefrontSetting::SITE_NEXTJS)
            ->firstOrFail();
        $setting->update([
            'hero_heading' => 'Wholesale gifts',
            'offer_title' => 'Eid sale',
            'offer_discount_percent' => 10,
            'offer_ends_at' => now()->addDay(),
            'translations' => [
                'hero_heading' => ['bn' => 'পাইকারি উপহার'],
                'offer_title' => ['bn' => 'ঈদের অফার'],
                'meta_description' => ['bn' => 'আমাদের দোকান'],
            ],
        ]);

        $slide = $this->api('slides?lang=bn')->assertOk()->json('data.0');

        $this->assertSame('তাজা মজুত', $slide['heading']);
        $this->assertSame('কিনুন', $slide['cta_label']);
        $this->assertSame('Daily delivery', $slide['subheading'], 'no Bangla subheading: the entered text');
        $this->assertSame('চাল', $slide['product']['name']);

        $page = $this->api('pages/about-us?lang=bn')->assertOk()->json('data');

        $this->assertSame('আমাদের সম্পর্কে', $page['title']);
        $this->assertSame('Who we are', $page['excerpt']);
        $this->assertStringContainsString('স্বাগতম', $page['content_html']);
        $this->assertSame('আমাদের সম্পর্কে', $page['meta_title']);

        $site = $this->api('site?lang=bn')->assertOk()->json('data');

        $this->assertSame('পাইকারি উপহার', $site['hero']['heading']);
        $this->assertSame('ঈদের অফার', $site['offer_countdown']['title']);
        $this->assertSame('আমাদের দোকান', $site['seo']['meta_description']);
        $this->assertSame('About', $this->api('pages/about-us?lang=en')->assertOk()->json('data.meta_title'));

        $englishSite = $this->api('site?lang=en')->assertOk()->json('data');

        $this->assertSame('Wholesale gifts', $englishSite['hero']['heading']);
        $this->assertSame('Eid sale', $englishSite['offer_countdown']['title']);
    }

    public function test_bangla_text_is_stored_as_readable_unicode_and_the_base_text_is_kept(): void
    {
        $product = $this->product('Rice', 'SKU-RICE', ['translations' => ['name' => ['bn' => 'চাল']]]);

        $this->assertStringContainsString('চাল', (string) DB::table('products')->where('id', $product->getKey())->value('translations'));
        $this->assertSame('Rice', $product->fresh()->name, 'the base text used by invoices and the ERP is untouched');
    }

    protected function api(string $path): TestResponse
    {
        $response = $this->getJson('/api/v1/storefront/'.$path, ['Authorization' => 'Bearer '.$this->token]);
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
            'reorder_level' => 1,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
    }

    /** @param  list<Product>  $products */
    protected function collection(string $title, string $kind, array $products, array $attributes = []): Offer
    {
        $offer = Offer::query()->create($attributes + [
            'company_id' => $this->company->getKey(),
            'type' => Offer::TYPE_COLLECTION,
            'collection_kind' => $kind,
            'title' => $title,
            'status' => Offer::STATUS_PUBLISHED,
        ]);

        foreach ($products as $index => $product) {
            OfferItem::query()->create([
                'company_id' => $this->company->getKey(),
                'offer_id' => $offer->getKey(),
                'product_id' => $product->getKey(),
                'quantity' => 1,
                'sort_order' => $index,
            ]);
        }

        return $offer;
    }
}
