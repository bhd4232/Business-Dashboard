<?php

namespace Tests\Feature;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Customers\Support\CustomerViewData;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerRiskProfile;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-06: the customer page is redesigned (identity header, money cards, contact / balance / risk cards).
 */
class CustomerViewRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'View Co', 'slug' => 'view-co', 'invoice_prefix' => 'VW', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->id]);
    }

    private function customer(array $attributes = []): Customer
    {
        return Customer::query()->create(array_merge([
            'name' => 'Karim Uddin', 'phone' => '01711111111', 'email' => 'karim@example.test', 'address' => 'House 4, Road 2, Dhaka',
            'customer_type' => 'wholesale', 'customer_source' => 'facebook', 'opening_balance' => 0, 'is_active' => true,
        ], $attributes));
    }

    public function test_the_page_shows_the_identity_the_money_cards_and_the_three_cards(): void
    {
        $customer = $this->customer();

        Livewire::test(ViewCustomer::class, ['record' => $customer->getKey()])
            ->assertSuccessful()
            ->assertSee('Karim Uddin')
            ->assertSee('KU')
            ->assertSee('Active')
            ->assertSee('Wholesale')
            ->assertSee('Facebook')
            ->assertSee('Call')
            ->assertSee('WhatsApp')
            ->assertSee('House 4, Road 2, Dhaka')
            ->assertSee('Total purchased')
            ->assertSee('Current due')
            ->assertSee('Customer Success & Risk Score')
            ->assertSee('Not evaluated');
    }

    public function test_the_risk_card_shows_the_score_level_and_ratios(): void
    {
        $customer = $this->customer();
        CustomerRiskProfile::query()->create([
            'customer_id' => $customer->id, 'phone' => $customer->phone, 'risk_score' => 82, 'risk_level' => CustomerRiskProfile::LEVEL_LOW,
            'success_ratio' => 90.5, 'return_ratio' => 5, 'cancel_ratio' => 4.5, 'evaluated_at' => now(),
        ]);

        Livewire::test(ViewCustomer::class, ['record' => $customer->getKey()])
            ->assertSee('82')
            ->assertSee('Low Risk')
            ->assertSee('90.5%')
            ->assertSee('Last Evaluated');
    }

    public function test_the_view_data_follows_the_customer(): void
    {
        $customer = $this->customer(['is_active' => false, 'customer_source' => null, 'email' => null]);
        $data = CustomerViewData::for($customer->refresh());

        $this->assertSame('KU', $data['initials']);
        $this->assertFalse($data['isActive']);
        $this->assertNull($data['source']);
        $this->assertNull($data['mailUrl']);
        $this->assertSame('tel:01711111111', $data['telUrl']);
        $this->assertStringStartsWith('https://wa.me/880', $data['whatsappUrl']);
        $this->assertFalse($data['risk']['evaluated']);
        $this->assertNull($data['paidPercent']);
    }

    public function test_initials_and_risk_tones(): void
    {
        $this->assertSame('R', CustomerViewData::initials('rahim'));
        $this->assertSame('AB', CustomerViewData::initials('  anika   begum  '));
        $this->assertSame('?', CustomerViewData::initials('   '));
        $this->assertSame('ok', CustomerViewData::riskTone(CustomerRiskProfile::LEVEL_LOW));
        $this->assertSame('warn', CustomerViewData::riskTone(CustomerRiskProfile::LEVEL_MEDIUM));
        $this->assertSame('bad', CustomerViewData::riskTone(CustomerRiskProfile::LEVEL_HIGH));
        $this->assertSame('bad', CustomerViewData::riskTone(CustomerRiskProfile::LEVEL_BLACKLISTED));
        $this->assertSame('none', CustomerViewData::riskTone(null));
    }

    public function test_the_order_history_is_still_on_the_page(): void
    {
        $this->assertContains(
            OrdersRelationManager::class,
            CustomerResource::getRelations(),
        );
    }
}
