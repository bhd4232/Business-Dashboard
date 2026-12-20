<?php

namespace Tests\Feature\Reseller;

use App\Filament\Reseller\Pages\MyStore;
use App\Models\Company;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\StorefrontThemeRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * My Store → Store banners (owner decision 2026-12-20, item 11): the store shows the company's banners, and the reseller
 * can put their own picture and text in any of the nine places. Only the places with something in them are saved.
 */
class MyStoreBannersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_the_reseller_saves_text_for_one_place_and_the_others_stay_empty(): void
    {
        [$company, $reseller] = $this->shop('banners.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->set('data.reseller_banners.2.heading', 'Winter sale')
            ->set('data.reseller_banners.2.text', 'Warm things for cold days')
            ->set('data.reseller_banners.2.cta', 'See the offer')
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $reseller->fresh();
        $this->assertSame(['2' => ['heading' => 'Winter sale', 'text' => 'Warm things for cold days', 'cta' => 'See the offer']], $fresh->reseller_banners);
        $this->assertSame([2 => ['image_url' => null, 'heading' => 'Winter sale', 'subheading' => 'Warm things for cold days', 'cta_label' => 'See the offer']], $fresh->resellerBannerSlots());

        // Emptying the place gives it back to the company's banner.
        Livewire::test(MyStore::class)
            ->assertSet('data.reseller_banners.2.heading', 'Winter sale')
            ->set('data.reseller_banners.2.heading', '')
            ->set('data.reseller_banners.2.text', '')
            ->set('data.reseller_banners.2.cta', '')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($reseller->fresh()->reseller_banners);
        $this->assertSame([], $reseller->fresh()->resellerBannerSlots());
    }

    public function test_the_banner_places_show_only_on_market_hub_and_other_themes_keep_what_was_saved(): void
    {
        [$company, $reseller] = $this->shop('banners-other.example.test', StorefrontThemeRegistry::BUILT_IN);
        $reseller->forceFill(['reseller_banners' => ['1' => ['heading' => 'Kept heading']]])->save();
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->assertFormFieldHidden('reseller_banners.1.heading')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['1' => ['heading' => 'Kept heading']], $reseller->fresh()->reseller_banners);
    }

    /** @return array{0: Company, 1: Customer} */
    protected function shop(string $domain, string $theme = StorefrontThemeRegistry::MARKET_HUB): array
    {
        $company = Company::query()->create([
            'name' => 'Banner '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
            'storefront_theme' => $theme, 'homepage_template' => $theme === StorefrontThemeRegistry::MARKET_HUB ? StorefrontThemeRegistry::MARKET_HUB_HOME : null,
        ]);
        app(CompanyContext::class)->set($company);

        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Banner Reseller', 'phone' => '01910003333',
            'reseller_status' => 'approved', 'reseller_slug' => 'banner-shop', 'business_name' => 'Banner Shop', 'is_active' => true,
        ]);

        return [$company, $reseller];
    }

    protected function asPortal(Company $company, Customer $reseller): void
    {
        app(CompanyContext::class)->set($company->fresh());
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($reseller, 'customer');
    }
}
