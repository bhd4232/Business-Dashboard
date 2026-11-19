<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Models\Company;
use App\Models\Lead;
use App\Models\LeadItem;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The lead screen shows what a buyer sent through a website's quote form (company, place,
 * quantity, page, campaign and the products they listed), and only for leads that carry it.
 */
class LeadWebsiteRequestViewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($this->company->fresh());
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    public function test_a_website_request_shows_its_details_and_items(): void
    {
        $lead = Lead::query()->create([
            'name' => 'Rahim Uddin', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new',
            'company_name' => 'Rahim Textile Ltd', 'location' => 'Gazipur', 'quantity_note' => '2 containers',
            'source_page' => '/en/products/jinko-620w', 'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'winter-sale',
        ]);
        $lead->items()->create(['name' => 'Jinko 620W Panel', 'model' => 'JKM620N', 'quantity' => '500 pcs', 'sort_order' => 0]);
        $lead->items()->create(['name' => 'Hybrid Inverter 10kW', 'quantity' => '4', 'unit_note' => 'pcs', 'sort_order' => 1]);

        $this->assertStringStartsWith('Q-'.now()->format('Y').'-', (string) $lead->reference);

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee(__('Website request'))
            ->assertSee($lead->reference)
            ->assertSee('Rahim Textile Ltd')
            ->assertSee('Gazipur')
            ->assertSee('2 containers')
            ->assertSee('/en/products/jinko-620w')
            ->assertSee('winter-sale')
            ->assertSee(__('Requested items'))
            ->assertSee('Jinko 620W Panel')
            ->assertSee('JKM620N')
            ->assertSee('500 pcs')
            ->assertSee('Hybrid Inverter 10kW');
    }

    public function test_a_lead_from_anywhere_else_has_no_website_request_section(): void
    {
        $lead = Lead::query()->create(['name' => 'Walk-in Buyer', 'phone' => '01812345678', 'source' => 'walk_in', 'status' => 'new']);

        $this->assertNull($lead->reference);

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee('Walk-in Buyer')
            ->assertDontSee(__('Website request'));
    }

    public function test_the_section_reads_in_bangla_with_the_panel_language(): void
    {
        $lead = Lead::query()->create(['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
        LeadItem::query()->create(['lead_id' => $lead->getKey(), 'name' => 'Panel', 'sort_order' => 0]);

        app()->setLocale('bn');

        $this->assertSame('ওয়েবসাইট থেকে অনুরোধ', __('Website request'));

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee('ওয়েবসাইট থেকে অনুরোধ')
            ->assertSee('চাওয়া পণ্য');
    }
}
