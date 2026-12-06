<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CourierProvider;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierProvidersPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Provider Pilot Co', 'slug' => 'provider-pilot-co', 'invoice_prefix' => 'PPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function provider(string $name = 'Pilot Courier', string $driver = CourierProvider::DRIVER_MANUAL): CourierProvider
    {
        return CourierProvider::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => $name,
            'slug' => str($name)->slug(),
            'driver' => $driver,
            'is_active' => true,
            'is_default' => false,
            'settings' => [
                'contact_person' => 'Pilot Contact',
                'phone' => '01711110000',
                'warehouse' => 'Main Warehouse',
            ],
        ]);
    }

    public function test_providers_list_has_compact_rows_and_phone_cards(): void
    {
        $provider = $this->provider();

        $this->get('/admin/courier/courier-providers')
            ->assertOk()
            ->assertSee($provider->name)
            ->assertSee('Pilot Contact')
            ->assertSee('Main Warehouse')
            ->assertSee('zz-list-page')
            ->assertSee('zz-provider-card', false);
    }

    public function test_provider_create_and_edit_pages_use_the_shared_cards(): void
    {
        $provider = $this->provider();

        $this->get('/admin/courier/courier-providers/create')
            ->assertOk()
            ->assertSee('Delivery Partner')
            ->assertSee('Set Delivery Fees')
            ->assertSee('Courier Return Cost')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/courier/courier-providers/'.$provider->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('Courier Return Cost')
            ->assertSee('zz-pv zz-pf-card', false);
    }
}
