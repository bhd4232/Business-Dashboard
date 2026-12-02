<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\ProductSpec;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\CompanyMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The product form's website sections (Noor Solar move, step 3): listing facts, specification table, downloads and
 * SEO text, each text with its own Bangla version.
 */
class ProductWebsiteFieldsFormTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Noor Solar Energy',
            'slug' => 'noor-solar',
            'domain' => 'noor.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'NSE',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ])->fresh();

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        app(CompanyContext::class)->set($this->company);
    }

    public function test_the_four_website_sections_are_on_the_product_form(): void
    {
        $product = $this->product();

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->assertSee(__('Website listing'))
            ->assertSee(__('Specifications'))
            ->assertSee(__('Downloads'))
            ->assertSee(__('Search engine text'))
            ->assertSee(__('Model number'))
            ->assertSee(__('Show the price on the website'))
            ->assertSet('data.availability_mode', Product::AVAILABILITY_AUTO)
            ->assertSet('data.show_price', true);
    }

    public function test_the_listing_facts_and_their_bangla_versions_are_saved_together(): void
    {
        $product = $this->product();

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm([
                'model_number' => 'SUN2000-50KTL',
                'availability_mode' => Product::AVAILABILITY_ON_REQUEST,
                'short_description' => 'Three-phase string inverter.',
                'lead_time' => '7-10 days',
                'moq_text' => '31 pcs (1 Pallet)',
                'show_price' => false,
                'meta_title' => 'Buy the 50kW inverter',
                'meta_description' => 'Best price for the 50kW inverter in Dhaka.',
                'translations' => [
                    'short_description' => ['bn' => 'থ্রি-ফেজ স্ট্রিং ইনভার্টার।'],
                    'lead_time' => ['bn' => '৭-১০ দিন'],
                    'moq_text' => ['bn' => '৩১ টি (১ প্যালেট)'],
                    'meta_title' => ['bn' => '৫০ কিলোওয়াট ইনভার্টার কিনুন'],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();

        $this->assertSame('SUN2000-50KTL', $product->model_number);
        $this->assertSame(Product::AVAILABILITY_ON_REQUEST, $product->availability_mode);
        $this->assertTrue($product->hasManualAvailability());
        $this->assertFalse($product->showsPriceOnWebsite());
        $this->assertSame('Three-phase string inverter.', $product->short_description);
        $this->assertSame('7-10 days', $product->lead_time);
        $this->assertSame('৭-১০ দিন', $product->translationFor('lead_time', 'bn'));
        $this->assertSame('31 pcs (1 Pallet)', $product->moq_text);
        $this->assertSame('৩১ টি (১ প্যালেট)', $product->translationFor('moq_text', 'bn'));
        $this->assertNull($product->moq, 'the text does not touch the number the cart enforces');
        $this->assertSame('থ্রি-ফেজ স্ট্রিং ইনভার্টার।', $product->translationFor('short_description', 'bn'));
        $this->assertSame('৫০ কিলোওয়াট ইনভার্টার কিনুন', $product->translationFor('meta_title', 'bn'));
        $this->assertNull($product->translationFor('meta_description', 'bn'), 'a Bangla version nobody wrote stays empty');
    }

    public function test_the_two_new_availability_modes_can_be_chosen(): void
    {
        $product = $this->product();

        foreach ([Product::AVAILABILITY_OUT_OF_STOCK, Product::AVAILABILITY_AUTO_ON_REQUEST] as $mode) {
            Livewire::test(EditProduct::class, ['record' => $product->getKey()])
                ->fillForm(['availability_mode' => $mode])
                ->call('save')
                ->assertHasNoFormErrors();

            $this->assertSame($mode, $product->fresh()->availability_mode);
        }
    }

    public function test_an_availability_that_is_not_one_of_the_six_is_refused(): void
    {
        $product = $this->product();

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm(['availability_mode' => 'sold_out'])
            ->call('save')
            ->assertHasFormErrors(['availability_mode']);

        $this->assertSame(Product::AVAILABILITY_AUTO, $product->fresh()->availability_mode);
    }

    public function test_specification_rows_are_added_ordered_edited_and_removed(): void
    {
        $product = $this->product();

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm(['specs' => [
                'a' => ['label' => 'Rated power', 'value' => '620 W', 'translations' => ['label' => ['bn' => 'রেটেড পাওয়ার'], 'value' => ['bn' => '৬২০ ওয়াট']]],
                'b' => ['label' => 'Warranty', 'value' => '25 years'],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $rows = $product->specs()->get();
        $this->assertSame(['Rated power', 'Warranty'], $rows->pluck('label')->all());
        $this->assertTrue($rows[0]->sort_order < $rows[1]->sort_order, 'the rows keep the order they were written in');
        $this->assertSame('৬২০ ওয়াট', $rows[0]->translationFor('value', 'bn'));
        $this->assertSame($this->company->getKey(), $rows[0]->company_id);

        // Editing one row and dropping the other.
        $first = $rows[0];
        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->set('data.specs', ['record-'.$first->getKey() => ['label' => 'Rated power', 'value' => '625 W']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['625 W'], $product->specs()->pluck('value')->all());
        $this->assertSame(1, ProductSpec::query()->count());
    }

    public function test_the_ai_icon_inside_a_specification_row_fills_that_rows_bangla_version_on_click(): void
    {
        Http::fake(fn () => Http::response(['data' => ['translations' => [['translatedText' => 'রেটেড পাওয়ার']]]]));
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'nextjs_site_domain' => 'noor.example.test',
            'translation_credentials' => ['api_key' => 'key-a'],
        ]);
        $product = $this->product();

        $page = Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->set('data.specs', ['a' => ['label' => 'Rated power', 'value' => '620 W']])
            ->assertSet('data.specs.a.translations.label.bn', null);

        Http::assertNothingSent();

        $page->callFormComponentAction('specs.a.translations.label.bn', 'translateToBanglaLabel')
            ->assertSet('data.specs.a.translations.label.bn', 'রেটেড পাওয়ার')
            ->call('save')
            ->assertHasNoFormErrors();

        $row = $product->specs()->firstOrFail();
        $this->assertSame('Rated power', $row->label);
        $this->assertSame('রেটেড পাওয়ার', $row->translationFor('label', 'bn'));
        $this->assertNull($row->translationFor('value', 'bn'), 'only the clicked field was translated');
    }

    public function test_a_specification_row_needs_a_label_and_a_value(): void
    {
        $product = $this->product();

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm(['specs' => ['a' => ['label' => '', 'value' => '']]])
            ->call('save')
            ->assertHasFormErrors(['specs.a.label' => 'required', 'specs.a.value' => 'required']);

        $this->assertSame(0, ProductSpec::query()->count());
    }

    public function test_a_downloadable_file_is_stored_on_the_public_disk_under_the_company(): void
    {
        Storage::fake('public');
        $product = $this->product();

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm(['documents' => ['a' => [
                'kind' => ProductDocument::KIND_DATASHEET,
                'path' => [UploadedFile::fake()->create('jkm620.pdf', 200, 'application/pdf')],
                'title' => 'Panel datasheet',
                'translations' => ['title' => ['bn' => 'প্যানেল ডেটাশিট']],
            ]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $document = $product->documents()->firstOrFail();

        $this->assertSame(ProductDocument::KIND_DATASHEET, $document->kind);
        $this->assertSame('প্যানেল ডেটাশিট', $document->translationFor('title', 'bn'));
        $this->assertStringContainsString('products/documents', $document->path);
        $this->assertTrue(Storage::disk('public')->exists($document->path), 'the file is on the public disk');
    }

    public function test_a_file_of_a_type_that_is_not_allowed_is_refused(): void
    {
        Storage::fake('public');
        $product = $this->product();

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm(['documents' => ['a' => [
                'kind' => ProductDocument::KIND_MANUAL,
                'path' => [UploadedFile::fake()->create('page.html', 5, 'text/html')],
            ]]])
            ->call('save')
            ->assertHasFormErrors();

        $this->assertSame(0, ProductDocument::query()->count());
    }

    public function test_removing_a_download_deletes_its_file(): void
    {
        Storage::fake('public');
        $product = $this->product();
        $directory = CompanyMedia::publicDirectory('products/documents', $product);
        Storage::disk('public')->put($directory.'/old.pdf', 'pdf bytes');
        $document = ProductDocument::query()->create(['product_id' => $product->getKey(), 'kind' => 'manual', 'path' => $directory.'/old.pdf']);

        $document->delete();

        $this->assertFalse(Storage::disk('public')->exists($directory.'/old.pdf'));
    }

    protected function product(): Product
    {
        $category = Category::query()->create(['name' => 'Inverters', 'slug' => 'inverters', 'is_active' => true]);

        return Product::query()->create([
            'name' => 'Inverter 50kW',
            'category_id' => $category->getKey(),
            'sku' => 'INV50',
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
}
