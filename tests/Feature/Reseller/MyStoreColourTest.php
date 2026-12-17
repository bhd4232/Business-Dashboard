<?php

namespace Tests\Feature\Reseller;

use App\Filament\Reseller\Pages\MyStore;
use App\Models\Company;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Support\LogoPalette;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Storefront redesign, DESIGN.md §5.3: My Store → Store colour has four modes (theme colour, a ready colour, an own
 * colour, match my logo). Whatever the mode, the colour the store uses ends up in reseller_brand_color.
 */
class MyStoreColourTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_a_new_reseller_starts_on_the_theme_colour(): void
    {
        [$company, $reseller] = $this->shop('colour-new.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->assertSet('data.reseller_color_mode', Customer::RESELLER_COLOR_THEME)
            ->assertFormFieldHidden('reseller_brand_color')
            ->assertFormFieldHidden('reseller_color_preset')
            ->assertFormFieldHidden('reseller_logo_swatch')
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $reseller->fresh();
        $this->assertSame(Customer::RESELLER_COLOR_THEME, $fresh->reseller_color_mode);
        $this->assertNull($fresh->reseller_brand_color);
    }

    public function test_choosing_the_theme_colour_clears_the_own_colour(): void
    {
        [$company, $reseller] = $this->shop('colour-theme.example.test');
        $reseller->forceFill(['reseller_color_mode' => Customer::RESELLER_COLOR_CUSTOM, 'reseller_brand_color' => '#112233'])->save();
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->assertSet('data.reseller_color_mode', Customer::RESELLER_COLOR_CUSTOM)
            ->assertFormFieldVisible('reseller_brand_color')
            ->set('data.reseller_color_mode', Customer::RESELLER_COLOR_THEME)
            ->assertSet('data.reseller_brand_color', null)
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $reseller->fresh();
        $this->assertSame(Customer::RESELLER_COLOR_THEME, $fresh->reseller_color_mode);
        $this->assertNull($fresh->reseller_brand_color);
    }

    public function test_a_ready_colour_saves_its_checked_hex(): void
    {
        [$company, $reseller] = $this->shop('colour-preset.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->set('data.reseller_color_mode', Customer::RESELLER_COLOR_PRESET)
            ->assertFormFieldVisible('reseller_color_preset')
            ->assertSeeHtml('data-colour-swatch="emerald"')
            ->assertSee(__('Sunset orange'))
            ->set('data.reseller_color_preset', 'emerald')
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $reseller->fresh();
        $this->assertSame(Customer::RESELLER_COLOR_PRESET, $fresh->reseller_color_mode);
        $this->assertSame(Customer::RESELLER_COLOR_PRESETS['emerald']['hex'], $fresh->reseller_brand_color);

        // The page opens again with that swatch chosen.
        Livewire::test(MyStore::class)
            ->assertSet('data.reseller_color_mode', Customer::RESELLER_COLOR_PRESET)
            ->assertSet('data.reseller_color_preset', 'emerald');
    }

    public function test_a_ready_colour_must_be_tapped_and_must_be_one_of_ours(): void
    {
        [$company, $reseller] = $this->shop('colour-preset-required.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->fillForm(['reseller_color_mode' => Customer::RESELLER_COLOR_PRESET, 'reseller_color_preset' => null])
            ->call('save')
            ->assertHasFormErrors(['reseller_color_preset' => 'required']);

        Livewire::test(MyStore::class)
            ->fillForm(['reseller_color_mode' => Customer::RESELLER_COLOR_PRESET, 'reseller_color_preset' => 'neon'])
            ->call('save')
            ->assertHasFormErrors(['reseller_color_preset']);

        $this->assertNull($reseller->fresh()->reseller_brand_color);
    }

    public function test_an_own_colour_is_saved_as_picked(): void
    {
        [$company, $reseller] = $this->shop('colour-custom.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->set('data.reseller_color_mode', Customer::RESELLER_COLOR_CUSTOM)
            ->assertFormFieldVisible('reseller_brand_color')
            ->set('data.reseller_brand_color', '#aa2200')
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $reseller->fresh();
        $this->assertSame(Customer::RESELLER_COLOR_CUSTOM, $fresh->reseller_color_mode);
        $this->assertSame('#AA2200', $fresh->reseller_brand_color);
    }

    public function test_a_store_saved_before_modes_existed_opens_on_its_own_colour(): void
    {
        [$company, $reseller] = $this->shop('colour-older.example.test');
        $reseller->forceFill(['reseller_brand_color' => '#123ABC', 'reseller_color_mode' => null])->save();
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->assertSet('data.reseller_color_mode', Customer::RESELLER_COLOR_CUSTOM)
            ->assertSet('data.reseller_brand_color', '#123ABC')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('#123ABC', $reseller->fresh()->reseller_brand_color);
        $this->assertSame(Customer::RESELLER_COLOR_CUSTOM, $reseller->fresh()->reseller_color_mode);
    }

    public function test_match_my_logo_takes_the_strongest_logo_colour_on_save(): void
    {
        [$company, $reseller] = $this->shop('colour-logo.example.test');
        $reseller->forceFill(['reseller_logo' => $this->storeLogo($company, ['#E53935' => 2, '#1E88E5' => 1])])->save();
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->fillForm(['reseller_color_mode' => Customer::RESELLER_COLOR_LOGO])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('logoPalette', ['#E53935', '#1E88E5'])
            ->assertSet('data.reseller_logo_swatch', '#E53935');

        $fresh = $reseller->fresh();
        $this->assertSame(Customer::RESELLER_COLOR_LOGO, $fresh->reseller_color_mode);
        $this->assertSame(['#E53935', '#1E88E5'], $fresh->reseller_logo_palette);
        $this->assertSame(LogoPalette::readable('#E53935'), $fresh->reseller_brand_color);
    }

    public function test_the_reseller_can_tap_another_logo_swatch(): void
    {
        [$company, $reseller] = $this->shop('colour-logo-swatch.example.test');
        $reseller->forceFill([
            'reseller_logo' => $this->storeLogo($company, ['#E53935' => 2, '#1E88E5' => 1]),
            'reseller_color_mode' => Customer::RESELLER_COLOR_LOGO,
            'reseller_logo_palette' => ['#E53935', '#1E88E5'],
            'reseller_brand_color' => LogoPalette::readable('#E53935'),
        ])->save();
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->assertSet('data.reseller_logo_swatch', '#E53935')
            ->assertSeeHtml('data-colour-swatch="#1E88E5"')
            ->set('data.reseller_logo_swatch', '#1E88E5')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(LogoPalette::readable('#1E88E5'), $reseller->fresh()->reseller_brand_color);

        // A swatch that is not in the logo falls back to the strongest logo colour.
        Livewire::test(MyStore::class)
            ->set('data.reseller_logo_swatch', '#123456')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(LogoPalette::readable('#E53935'), $reseller->fresh()->reseller_brand_color);
    }

    public function test_match_my_logo_without_a_logo_keeps_the_theme_colour_and_warns(): void
    {
        [$company, $reseller] = $this->shop('colour-logo-none.example.test');
        $reseller->forceFill(['reseller_brand_color' => '#112233', 'reseller_color_mode' => Customer::RESELLER_COLOR_CUSTOM])->save();
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->fillForm(['reseller_color_mode' => Customer::RESELLER_COLOR_LOGO])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('Upload your logo in the Logo section first, then press Save. Until then your store keeps the theme colour.'));

        $fresh = $reseller->fresh();
        $this->assertSame(Customer::RESELLER_COLOR_LOGO, $fresh->reseller_color_mode);
        $this->assertNull($fresh->reseller_brand_color);
        $this->assertNull($fresh->reseller_logo_palette);
    }

    public function test_a_logo_with_no_clear_colours_keeps_the_theme_colour_and_warns(): void
    {
        [$company, $reseller] = $this->shop('colour-logo-white.example.test');
        $reseller->forceFill(['reseller_logo' => $this->storeLogo($company, ['#FFFFFF' => 1])])->save();
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->fillForm(['reseller_color_mode' => Customer::RESELLER_COLOR_LOGO])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('We could not find clear colours in your logo, so your store keeps the theme colour for now.'));

        $this->assertSame(Customer::RESELLER_COLOR_LOGO, $reseller->fresh()->reseller_color_mode);
        $this->assertNull($reseller->fresh()->reseller_brand_color);
    }

    public function test_detect_again_reads_the_saved_logo_without_changing_the_store_colour(): void
    {
        [$company, $reseller] = $this->shop('colour-detect.example.test');
        $reseller->forceFill([
            'reseller_logo' => $this->storeLogo($company, ['#2E7D32' => 3, '#FB8C00' => 1]),
            'reseller_color_mode' => Customer::RESELLER_COLOR_CUSTOM,
            'reseller_brand_color' => '#112233',
        ])->save();
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            // Choosing "Match my logo" looks at the logo straight away.
            ->set('data.reseller_color_mode', Customer::RESELLER_COLOR_LOGO)
            ->assertSet('logoPalette', ['#2E7D32', '#FB8C00'])
            ->assertSet('data.reseller_logo_swatch', '#2E7D32')
            ->assertFormFieldVisible('reseller_logo_swatch')
            ->call('detectLogoColours', true)
            ->assertNotified(__('We found :count colours in your logo. Tap one, then press Save.', ['count' => 2]));

        $fresh = $reseller->fresh();
        $this->assertSame(['#2E7D32', '#FB8C00'], $fresh->reseller_logo_palette, 'the palette of the saved logo is kept');
        $this->assertSame('#112233', $fresh->reseller_brand_color, 'the store colour only changes on Save');
        $this->assertSame(Customer::RESELLER_COLOR_CUSTOM, $fresh->reseller_color_mode);
    }

    public function test_detect_again_reads_a_logo_that_is_only_uploaded(): void
    {
        Storage::fake('local');
        [$company, $reseller] = $this->shop('colour-detect-upload.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->fillForm([
                'reseller_color_mode' => Customer::RESELLER_COLOR_LOGO,
                'reseller_logo' => UploadedFile::fake()->createWithContent('logo.png', $this->png(['#6A1B9A' => 1])),
            ])
            ->call('detectLogoColours', true)
            ->assertSet('logoPalette', ['#6A1B9A'])
            ->assertNotified(__('We found one colour in your logo. Press Save to use it.'));

        $this->assertNull($reseller->fresh()->reseller_logo_palette, 'nothing is kept for a logo that is not saved yet');
    }

    public function test_the_palette_cannot_be_set_from_the_browser(): void
    {
        [$company, $reseller] = $this->shop('colour-locked.example.test');
        $this->asPortal($company, $reseller);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(MyStore::class)->set('logoPalette', ['#000000']);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{0: Company, 1: Customer} */
    protected function shop(string $domain): array
    {
        $company = Company::query()->create([
            'name' => 'Colour '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create(['company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false]);
        app(CompanyContext::class)->set($company);

        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Colour Reseller', 'phone' => '01910002222',
            'reseller_status' => 'approved', 'reseller_slug' => 'colour-shop', 'business_name' => 'Colour Shop', 'is_active' => true,
        ]);

        return [$company, $reseller];
    }

    protected function asPortal(Company $company, Customer $reseller): void
    {
        app(CompanyContext::class)->set($company->fresh());
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($reseller, 'customer');
    }

    /**
     * A logo on the company's public disk, made of vertical bands (colour => width share).
     *
     * @param  array<string, int>  $bands
     */
    protected function storeLogo(Company $company, array $bands): string
    {
        $path = app(CompanyStorageService::class)->publicDirectory($company, 'reseller-logos').'/logo-'.Str::random(6).'.png';
        Storage::disk('public')->put($path, $this->png($bands));

        return $path;
    }

    /** @param  array<string, int>  $bands */
    protected function png(array $bands): string
    {
        $image = imagecreatetruecolor(80, 40);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));

        $total = array_sum($bands);
        $x = 0;

        foreach ($bands as $hex => $share) {
            [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
            $width = (int) round(80 * $share / $total);
            imagefilledrectangle($image, $x, 0, min(79, $x + $width - 1), 39, imagecolorallocate($image, $r, $g, $b));
            $x += $width;
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
