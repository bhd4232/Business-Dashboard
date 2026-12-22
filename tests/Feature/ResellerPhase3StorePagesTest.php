<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\StorePages;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerStorePage;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 3 CMS: a reseller's own store pages. Only their own pages are
 * listed, only their own published page is served on their store, and
 * another reseller may use the same slug for a different page.
 */
class ResellerPhase3StorePagesTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    public function test_store_pages_are_own_only(): void
    {
        $this->company = $this->makeCompany();
        app(CompanyContext::class)->set($this->company);
        $a = $this->makeReseller('a');
        $b = $this->makeReseller('b');

        $pageA = $this->makePage($a, 'Delivery info A', 'delivery', true);
        $draftA = $this->makePage($a, 'Draft A', 'draft-page', false);
        $pageB = $this->makePage($b, 'Delivery info B', 'delivery', true);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($a, 'customer');

        Livewire::test(StorePages::class)
            ->assertOk()
            ->assertSee('Delivery info A')
            ->assertSee('Draft A')
            ->assertDontSee('Delivery info B');

        // Served on the owner's store only, and only when published.
        $this->assertSame($pageA->getKey(), ResellerStorePage::publishedFor($a, 'delivery')?->getKey());
        $this->assertSame($pageB->getKey(), ResellerStorePage::publishedFor($b, 'delivery')?->getKey());
        $this->assertNull(ResellerStorePage::publishedFor($a, 'draft-page'));
        $this->assertNull(ResellerStorePage::publishedFor($b, 'draft-page'));
        $this->assertNull(ResellerStorePage::publishedFor($a, 'no-such-page'));

        // Plain-text paragraphs, no stored HTML needed.
        $this->assertSame(['First paragraph.', 'Second paragraph.'], $pageA->paragraphs());
        $this->assertDatabaseHas('reseller_store_pages', ['id' => $draftA->getKey(), 'is_published' => false]);
    }

    protected function makePage(Customer $reseller, string $title, string $slug, bool $published): ResellerStorePage
    {
        return ResellerStorePage::query()->create([
            'company_id' => $this->company->getKey(),
            'reseller_customer_id' => $reseller->getKey(),
            'title' => $title,
            'slug' => $slug,
            'content' => "First paragraph.\n\nSecond paragraph.",
            'is_published' => $published,
        ]);
    }

    protected function makeCompany(): Company
    {
        return Company::query()->create([
            'name' => 'Phase3 Co',
            'slug' => 'phase3-'.Str::random(6),
            'domain' => 'phase3-'.Str::random(6).'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'P3',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ])->fresh();
    }

    protected function makeReseller(string $tag): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$tag,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => 'reseller-'.$tag.'-'.Str::random(6),
            'business_name' => 'Shop '.$tag,
            'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }
}
