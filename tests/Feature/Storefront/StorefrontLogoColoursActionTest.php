<?php

namespace Tests\Feature\Storefront;

use App\Filament\Resources\StorefrontSettings\Pages\EditStorefrontSetting;
use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Support\LogoPalette;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Storefront redesign, DESIGN.md §5.2: "Use colours from logo" on the palette section fills primary, secondary
 * and accent from the uploaded logo. It only fills the form: the admin presses Save to keep them.
 */
class StorefrontLogoColoursActionTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected StorefrontSetting $setting;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->company = Company::query()->create([
            'name' => 'Logo Colours Ltd', 'slug' => 'logo-colours', 'domain' => 'logo-colours.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'LGC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();
        app(CompanyContext::class)->set($this->company);

        $this->setting = StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'site_type' => StorefrontSetting::SITE_BLADE,
            'is_published' => true,
            'theme_color' => '#0F766E',
            'theme_secondary_color' => '#0F172A',
            'theme_accent_color' => '#F59E0B',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_the_logo_colours_fill_the_palette_fields_without_saving(): void
    {
        $this->setting->update(['logo' => $this->storeLogo(['#E53935' => 3, '#1E88E5' => 2, '#43A047' => 1])]);

        Livewire::test(EditStorefrontSetting::class, ['record' => $this->setting->getKey()])
            ->call('selectSection', 'design')
            ->assertSee(__('Use colours from logo'))
            ->callAction(TestAction::make('useLogoColours')->schemaComponent('brand_colours'))
            ->assertNotified(__('Colours taken from the logo — press Save to keep them.'))
            ->assertSet('data.theme_color', LogoPalette::readable('#E53935'))
            ->assertSet('data.theme_secondary_color', LogoPalette::readable('#1E88E5'))
            ->assertSet('data.theme_accent_color', '#43A047')
            ->assertSet('data.theme_palette_preset', 'custom');

        $this->setting->refresh();
        $this->assertSame('#0F766E', $this->setting->theme_color, 'nothing is saved by the action itself');
        $this->assertSame('#F59E0B', $this->setting->theme_accent_color);
    }

    public function test_pressing_save_keeps_the_logo_colours(): void
    {
        $this->setting->update(['logo' => $this->storeLogo(['#6A1B9A' => 1])]);

        Livewire::test(EditStorefrontSetting::class, ['record' => $this->setting->getKey()])
            ->call('selectSection', 'design')
            ->callAction(TestAction::make('useLogoColours')->schemaComponent('brand_colours'))
            ->call('save')
            ->assertHasNoFormErrors();

        $this->setting->refresh();
        $this->assertSame(LogoPalette::readable('#6A1B9A'), strtoupper($this->setting->theme_color));
        // One logo colour: the secondary is a deep shade of it, the accent stays.
        $this->assertNotSame('#0F172A', strtoupper($this->setting->theme_secondary_color));
        $this->assertSame('#F59E0B', strtoupper($this->setting->theme_accent_color));
    }

    public function test_the_dark_logo_is_used_when_there_is_no_light_logo(): void
    {
        $this->setting->update(['logo_dark' => $this->storeLogo(['#FB8C00' => 1])]);

        Livewire::test(EditStorefrontSetting::class, ['record' => $this->setting->getKey()])
            ->call('selectSection', 'design')
            ->callAction(TestAction::make('useLogoColours')->schemaComponent('brand_colours'))
            ->assertSet('data.theme_color', LogoPalette::readable('#FB8C00'));
    }

    public function test_without_a_logo_it_warns_and_changes_nothing(): void
    {
        Livewire::test(EditStorefrontSetting::class, ['record' => $this->setting->getKey()])
            ->call('selectSection', 'design')
            ->callAction(TestAction::make('useLogoColours')->schemaComponent('brand_colours'))
            ->assertNotified(__('Upload a logo in Branding first.'))
            ->assertSet('data.theme_color', '#0F766E');
    }

    public function test_a_logo_without_clear_colours_warns_and_changes_nothing(): void
    {
        $this->setting->update(['logo' => $this->storeLogo(['#FFFFFF' => 1])]);

        Livewire::test(EditStorefrontSetting::class, ['record' => $this->setting->getKey()])
            ->call('selectSection', 'design')
            ->callAction(TestAction::make('useLogoColours')->schemaComponent('brand_colours'))
            ->assertNotified(__('No clear colours were found in the logo.'))
            ->assertSet('data.theme_color', '#0F766E');
    }

    public function test_another_companys_logo_path_gives_no_colours(): void
    {
        $other = Company::query()->create([
            'name' => 'Other Ltd', 'slug' => 'other-ltd', 'domain' => 'other-ltd.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();
        $path = app(CompanyStorageService::class)->publicDirectory($other, 'storefront/logos').'/theirs.png';
        Storage::disk('public')->put($path, $this->png(['#E53935' => 1]));

        $this->assertSame([], LogoPalette::forPublicFile($path, $this->company));
        $this->assertSame(['#E53935'], LogoPalette::forPublicFile($path, $other));
    }

    // ------------------------------------------------------------------ helpers

    /** @param  array<string, int>  $bands */
    protected function storeLogo(array $bands): string
    {
        $path = app(CompanyStorageService::class)->publicDirectory($this->company, 'storefront/logos').'/logo-'.count($bands).'.png';
        Storage::disk('public')->put($path, $this->png($bands));

        return $path;
    }

    /** @param  array<string, int>  $bands */
    protected function png(array $bands): string
    {
        $image = imagecreatetruecolor(90, 30);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));

        $total = array_sum($bands);
        $x = 0;

        foreach ($bands as $hex => $share) {
            [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
            $width = (int) round(90 * $share / $total);
            imagefilledrectangle($image, $x, 0, min(89, $x + $width - 1), 29, imagecolorallocate($image, $r, $g, $b));
            $x += $width;
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
