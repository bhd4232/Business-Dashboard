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
use App\Services\Translation\GoogleTranslationProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The "Bangla version" fields in the admin. Nothing is translated on its own: the AI icon inside a Bangla field fills it
 * in from the English text when it is clicked, and "Translate all to Bangla" does the same for every Bangla field of the
 * page. The engine comes from the saved Storefront Settings (Next.js site). Nothing is saved before the page is saved.
 */
class BanglaAdminFormsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_engine_settings_and_the_api_key_are_on_the_next_js_tab(): void
    {
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company);
        $this->actingAsSuperAdmin($company);

        // The field itself (its input name), not its label: the Bangla hints also mention the key.
        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'nextjs_site')
            ->assertSee('translation_engine')
            ->assertSee('translation_credentials.api_key')
            ->call('selectSection', 'homepage')
            ->assertSee(__('Bangla version'))
            ->assertDontSee('translation_credentials.api_key');
    }

    public function test_changing_the_english_text_never_calls_the_translation_service(): void
    {
        $this->fakeTranslator('পাইকারি উপহার');
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company, ['translation_credentials' => ['api_key' => 'key-a']]);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->set('data.hero_heading', 'Wholesale gifts')
            ->assertSet('data.translations.hero_heading.bn', null);

        Http::assertNothingSent();
    }

    public function test_the_ai_icon_fills_the_bangla_version_from_the_english_text_when_clicked(): void
    {
        $this->fakeTranslator('পাইকারি উপহার');
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company, ['translation_credentials' => ['api_key' => 'key-a']]);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->set('data.hero_heading', 'Wholesale gifts')
            ->callFormComponentAction('translations.hero_heading.bn', 'translateToBanglaHero_heading')
            ->assertSet('data.translations.hero_heading.bn', 'পাইকারি উপহার');

        Http::assertSent(fn (Request $request): bool => $request['q'] === 'Wholesale gifts'
            && $request->hasHeader('X-Goog-Api-Key', 'key-a'));
    }

    public function test_the_ai_icon_replaces_a_bangla_version_only_when_it_is_clicked(): void
    {
        $this->fakeTranslator('পাইকারি উপহার');
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company, [
            'translation_credentials' => ['api_key' => 'key-a'],
            'translations' => ['hero_heading' => ['bn' => 'আমার নিজের লেখা']],
        ]);
        $this->actingAsSuperAdmin($company);

        $page = Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->set('data.hero_heading', 'Wholesale gifts')
            ->assertSet('data.translations.hero_heading.bn', 'আমার নিজের লেখা');

        Http::assertNothingSent();

        $page->callFormComponentAction('translations.hero_heading.bn', 'translateToBanglaHero_heading')
            ->assertSet('data.translations.hero_heading.bn', 'পাইকারি উপহার');
    }

    public function test_the_ai_icon_with_an_empty_english_text_sends_nothing_and_fills_nothing(): void
    {
        $this->fakeTranslator('পাইকারি উপহার');
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company, ['translation_credentials' => ['api_key' => 'key-a']]);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->callFormComponentAction('translations.hero_heading.bn', 'translateToBanglaHero_heading')
            ->assertSet('data.translations.hero_heading.bn', null)
            ->assertNotified(__('Write the English text first.'));

        Http::assertNothingSent();
    }

    public function test_without_a_translation_key_the_icon_says_what_is_missing_and_sends_nothing(): void
    {
        $this->fakeTranslator('পাইকারি উপহার');
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->set('data.hero_heading', 'Wholesale gifts')
            ->callFormComponentAction('translations.hero_heading.bn', 'translateToBanglaHero_heading')
            ->assertSet('data.translations.hero_heading.bn', null)
            ->assertNotified(__('Add the Translation API key in Storefront Settings (Next.js site) first.'));

        Http::assertNothingSent();
    }

    public function test_the_saved_ai_model_is_used_when_the_engine_is_switched_to_it(): void
    {
        Http::fake(fn () => Http::response(['choices' => [['message' => ['content' => 'পাইকারি উপহার']]]]));
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company, [
            'translation_engine' => 'openai',
            'translation_model' => 'deepseek-flash',
            'translation_base_url' => 'https://api.deepseek.com',
            'translation_credentials' => ['api_key' => 'ai-key'],
        ]);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'homepage')
            ->set('data.hero_heading', 'Wholesale gifts')
            ->callFormComponentAction('translations.hero_heading.bn', 'translateToBanglaHero_heading')
            ->assertSet('data.translations.hero_heading.bn', 'পাইকারি উপহার');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.deepseek.com/chat/completions'
            && $request['model'] === 'deepseek-flash'
            && $request->hasHeader('Authorization', 'Bearer ai-key'));
        Http::assertNotSent(fn (Request $request): bool => $request->url() === GoogleTranslationProvider::ENDPOINT);
    }

    public function test_translate_all_fills_every_bangla_field_with_english_text_on_the_page(): void
    {
        Http::fake(fn (Request $request) => Http::response(['data' => ['translations' => [[
            'translatedText' => $request['q'] === 'Rice' ? 'চাল' : '<p>ভালো চাল</p>',
        ]]]]));
        $company = $this->company('wholesale', 'offer.example.test');
        $this->nextjsSite($company, ['translation_credentials' => ['api_key' => 'key-a']]);
        $this->actingAsSuperAdmin($company);
        $product = $this->product('Old name');

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->set('data.name', 'Rice')
            ->set('data.description', '<p>Good rice</p>')
            ->callAction('translateAllToBangla')
            ->assertNotified()
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('চাল', $product->translationFor('name', 'bn'));
        $this->assertStringContainsString('ভালো চাল', (string) $product->translationFor('description', 'bn'));
    }

    public function test_translate_all_leaves_the_bangla_field_of_an_empty_english_field_alone(): void
    {
        $this->fakeTranslator('চাল');
        $company = $this->company('wholesale', 'offer.example.test');
        $this->nextjsSite($company, ['translation_credentials' => ['api_key' => 'key-a']]);
        $this->actingAsSuperAdmin($company);
        $product = $this->product('Old name');

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->set('data.name', 'Rice')
            ->set('data.description', '')
            ->callAction('translateAllToBangla')
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('চাল', $product->translationFor('name', 'bn'));
        $this->assertNull($product->translationFor('description', 'bn'), 'an empty English field keeps no Bangla version');
        Http::assertSentCount(1);
    }

    public function test_the_product_name_is_translated_only_on_click_and_saving_keeps_it(): void
    {
        $this->fakeTranslator('চাল');
        $company = $this->company('wholesale', 'offer.example.test');
        $this->nextjsSite($company, ['translation_credentials' => ['api_key' => 'key-a']]);
        $this->actingAsSuperAdmin($company);
        $product = $this->product('Old name');

        $page = Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->set('data.name', 'Rice')
            ->assertSet('data.translations.name.bn', null);

        Http::assertNothingSent();

        $page->callFormComponentAction('translations.name.bn', 'translateToBanglaName')
            ->assertSet('data.translations.name.bn', 'চাল')
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('Rice', $product->name, 'the English name is what the admin typed');
        $this->assertSame('চাল', $product->translationFor('name', 'bn'), 'saving the form keeps the Bangla version');
    }

    public function test_the_test_button_names_the_missing_key_and_sends_nothing(): void
    {
        $company = $this->company('wholesale', 'offer.example.test');
        $nextjs = $this->nextjsSite($company);
        $this->actingAsSuperAdmin($company);

        Livewire::test(EditStorefrontSetting::class, ['record' => $nextjs->getKey()])
            ->call('selectSection', 'nextjs_site')
            ->callFormComponentAction('translation_credentials.api_key', 'testTranslationEngine')
            ->assertNotified(__('The engine did not answer'));

        Http::assertNothingSent();
    }

    /** The translation service answers the same Bangla text for any request. */
    protected function fakeTranslator(string $bangla): void
    {
        Http::fake(fn () => Http::response(['data' => ['translations' => [['translatedText' => $bangla]]]]));
    }

    /** A product of the company in the panel, with the fields the product form needs. */
    protected function product(string $name): Product
    {
        $category = Category::query()->create(['name' => 'Grains', 'slug' => 'grains', 'is_active' => true]);

        return Product::query()->create([
            'name' => $name,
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
