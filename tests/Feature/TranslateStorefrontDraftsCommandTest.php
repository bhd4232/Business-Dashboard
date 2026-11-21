<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TranslateStorefrontDraftsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fills_only_the_empty_bangla_versions_and_keeps_the_english_text(): void
    {
        $this->fakeTranslator();
        $company = $this->companyWithKey('key-a');
        $this->product($company, 'Rice', 'SKU-A1', ['description' => '<p>Good rice</p>']);

        $this->artisan('storefront:translate-drafts')->assertSuccessful();

        $product = $this->productOf($company, 'SKU-A1');
        $this->assertSame('চাল', $product->translationFor('name', 'bn'));
        $this->assertSame('<p>ভালো চাল</p>', $product->translationFor('description', 'bn'));
        $this->assertSame('<p>Good rice</p>', $product->description, 'the English description is never changed');
        $this->assertSame('Rice', $product->name, 'the English text is never changed');

        Http::assertSent(fn (Request $request): bool => $request['q'] === '<p>Good rice</p>' ? $request['format'] === 'html' : $request['format'] === 'text');
    }

    public function test_a_bangla_version_someone_has_written_is_never_overwritten(): void
    {
        $this->fakeTranslator();
        $company = $this->companyWithKey('key-a');
        $this->product($company, 'Rice', 'SKU-A2', ['translations' => ['name' => ['bn' => 'ম্যানুয়াল চাল']]]);

        $this->artisan('storefront:translate-drafts')->assertSuccessful();

        $this->assertSame('ম্যানুয়াল চাল', $this->productOf($company, 'SKU-A2')->translationFor('name', 'bn'));
        Http::assertNotSent(fn (Request $request): bool => $request['q'] === 'Rice');
    }

    public function test_a_dry_run_calls_nothing_and_writes_nothing(): void
    {
        $this->fakeTranslator();
        $company = $this->companyWithKey('key-a');
        $this->product($company, 'Rice', 'SKU-A3');

        $this->artisan('storefront:translate-drafts --dry-run')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertNull($this->productOf($company, 'SKU-A3')->translations);
    }

    public function test_without_a_key_english_text_is_left_and_bangla_main_text_is_only_copied(): void
    {
        $this->fakeTranslator();
        $company = $this->companyWithKey(null);
        $this->product($company, 'Rice', 'SKU-B1');
        $this->product($company, 'রাইস', 'SKU-B2');

        $this->artisan('storefront:translate-drafts')->assertSuccessful();

        $this->assertNull($this->productOf($company, 'SKU-B1')->translations);
        $this->assertSame('রাইস', $this->productOf($company, 'SKU-B2')->translationFor('name', 'bn'));
        Http::assertNothingSent();
    }

    public function test_each_company_is_processed_with_its_own_key_and_the_company_option_limits_the_run(): void
    {
        $this->fakeTranslator();
        $first = $this->companyWithKey('key-a');
        $second = $this->companyWithKey('key-b');
        $this->product($first, 'Rice', 'SKU-C1');
        $this->product($second, 'Sugar', 'SKU-C2');

        $this->artisan('storefront:translate-drafts --company='.$first->getKey())->assertSuccessful();

        $this->assertNotNull($this->productOf($first, 'SKU-C1')->translationFor('name', 'bn'));
        $this->assertNull($this->productOf($second, 'SKU-C2')->translations, 'the other company is not touched');

        $this->artisan('storefront:translate-drafts')->assertSuccessful();

        $this->assertNotNull($this->productOf($second, 'SKU-C2')->translationFor('name', 'bn'));
        Http::assertSent(fn (Request $request): bool => $request['q'] === 'Sugar' && $request->hasHeader('X-Goog-Api-Key', 'key-b'));
        Http::assertSent(fn (Request $request): bool => $request['q'] === 'Rice' && $request->hasHeader('X-Goog-Api-Key', 'key-a'));
    }

    protected function fakeTranslator(): void
    {
        Http::fake(fn (Request $request) => Http::response([
            'data' => ['translations' => [['translatedText' => match ($request['q']) {
                'Rice' => 'চাল',
                'Sugar' => 'চিনি',
                '<p>Good rice</p>' => '<p>ভালো চাল</p>',
                default => 'অনুবাদ',
            }]]],
        ]));
    }

    protected function companyWithKey(?string $key): Company
    {
        static $number = 0;
        $number++;

        $company = Company::query()->create([
            'name' => "Company {$number}",
            'slug' => "company-{$number}",
            'domain' => "company{$number}.example.test",
            'domain_verified' => true,
            'invoice_prefix' => 'CO'.$number,
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'translation_credentials' => $key === null ? null : ['api_key' => $key],
        ]);

        return $company;
    }

    protected function product(Company $company, string $name, string $sku, array $attributes = []): Product
    {
        app(CompanyContext::class)->set($company);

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

    protected function productOf(Company $company, string $sku): Product
    {
        app(CompanyContext::class)->set($company);

        return Product::query()->where('sku', $sku)->firstOrFail();
    }
}
