<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\StorefrontSettings\Pages\EditStorefrontSetting;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The "Bangla version" fields in the admin. Leaving an English field fills in an empty Bangla field from the English
 * text with the company's Translation API key. A Bangla version someone has written is never replaced, and the
 * Bangla fields sit on the same tab as their English fields.
 */
class BanglaAdminFormsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_translation_key_is_on_the_next_js_tab_and_the_hero_bangla_field_is_on_the_homepage_tab(): void
    {
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company);
        $this->actingAsSuperAdmin($company);

        // The field itself (its input name), not its label: the Bangla hints also mention the key.
        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'nextjs_site')
            ->assertSee('translation_credentials.api_key')
            ->call('selectSection', 'homepage')
            ->assertSee(__('Bangla version'))
            ->assertDontSee('translation_credentials.api_key');
    }

    public function test_leaving_the_english_hero_heading_fills_an_empty_bangla_version_with_the_company_key(): void
    {
        $this->fakeTranslator('পাইকারি উপহার');
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company, ['translation_credentials' => ['api_key' => 'key-a']]);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->set('data.hero_heading', 'Wholesale gifts')
            ->assertSet('data.translations.hero_heading.bn', 'পাইকারি উপহার');

        Http::assertSent(fn (Request $request): bool => $request['q'] === 'Wholesale gifts'
            && $request->hasHeader('X-Goog-Api-Key', 'key-a'));
    }

    public function test_a_bangla_version_someone_has_written_is_never_replaced(): void
    {
        $this->fakeTranslator('পাইকারি উপহার');
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company, [
            'translation_credentials' => ['api_key' => 'key-a'],
            'translations' => ['hero_heading' => ['bn' => 'আমার নিজের লেখা']],
        ]);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->set('data.hero_heading', 'Wholesale gifts')
            ->assertSet('data.translations.hero_heading.bn', 'আমার নিজের লেখা');

        Http::assertNothingSent();
    }

    public function test_without_a_translation_key_nothing_is_filled_in_or_sent(): void
    {
        $this->fakeTranslator('পাইকারি উপহার');
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->set('data.hero_heading', 'Wholesale gifts')
            ->assertSet('data.translations.hero_heading.bn', null);

        Http::assertNothingSent();
    }

    public function test_leaving_the_english_product_name_fills_its_bangla_version_and_saving_keeps_it(): void
    {
        $this->fakeTranslator('চাল');
        $company = $this->company('wholesale', 'offer.example.test');
        $this->nextjsSite($company, ['translation_credentials' => ['api_key' => 'key-a']]);
        $this->actingAsSuperAdmin($company);
        $category = Category::query()->create(['name' => 'Grains', 'slug' => 'grains', 'is_active' => true]);
        $product = Product::query()->create([
            'name' => 'Old name',
            'category_id' => $category->getKey(),
            'sku' => 'SKU-FORM-1',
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

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->set('data.name', 'Rice')
            ->assertSet('data.translations.name.bn', 'চাল')
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('Rice', $product->name, 'the English name is what the admin typed');
        $this->assertSame('চাল', $product->translationFor('name', 'bn'), 'saving the form keeps the Bangla version');
    }

    /** The Translation API answers the same Bangla text for any request. */
    protected function fakeTranslator(string $bangla): void
    {
        Http::fake(fn () => Http::response(['data' => ['translations' => [['translatedText' => $bangla]]]]));
    }

    protected function company(string $slug, string $domain): Company
    {
        return Company::query()->create([
            'name' => 'Company '.$slug,
            'slug' => $slug,
            'domain' => $domain,
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ])->fresh();
    }

    /** @param  array<string, mixed>  $attributes */
    protected function nextjsSite(Company $company, array $attributes = []): StorefrontSetting
    {
        return StorefrontSetting::query()->create($attributes + [
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'nextjs_site_domain' => 'main.example.test',
        ]);
    }

    /** The edit pages only show records of the company currently selected in the panel. */
    protected function actingAsSuperAdmin(Company $company): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        app(CompanyContext::class)->set($company);
    }
}
