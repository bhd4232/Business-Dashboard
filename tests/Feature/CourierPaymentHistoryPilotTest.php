<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CourierProvider;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierPaymentHistoryPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Payment Pilot Co', 'slug' => 'payment-pilot-co', 'invoice_prefix' => 'PPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        CourierProvider::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Steadfast Pilot',
            'slug' => 'steadfast-pilot',
            'driver' => CourierProvider::DRIVER_STEADFAST,
            'credentials' => ['api_key' => 'key', 'secret_key' => 'secret'],
            'settings' => [],
            'is_active' => true,
        ]);

        Cache::flush();
    }

    public function test_payment_history_uses_compact_rows_and_phone_cards(): void
    {
        Http::fake([
            '*/payments' => Http::response([
                'status' => 200,
                'data' => [[
                    'payment_id' => 9001,
                    'amount' => 12000,
                    'total' => 13500,
                    'charges' => 1500,
                    'due_bills' => 4,
                    'paid_bills' => 9,
                    'method' => 'Bank',
                    'status_label' => 'Paid',
                    'created_at' => '2026-11-20 10:00:00',
                    'ready_at' => '2026-11-21 10:00:00',
                    'paid_at' => '2026-11-22 10:00:00',
                ]],
            ]),
        ]);

        $this->get('/admin/courier/courier-payment-history')
            ->assertOk()
            ->assertSee('#9001')
            ->assertSee('13,500')
            ->assertSee('Paid')
            ->assertSee('Bank')
            ->assertSee('zz-pay-page')
            ->assertSee('zz-cl-card')
            ->assertSee('fi-ta-cell-phone-card')
            ->assertSee('View');
    }
}
