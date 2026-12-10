<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Container;
use App\Models\Shipment;
use App\Models\StorefrontCartRecord;
use App\Models\StorefrontCheckoutAttempt;
use App\Models\StorefrontPayment;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteShippingPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Site Shipping Co', 'slug' => 'site-shipping-co', 'invoice_prefix' => 'SSC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_incomplete_checkouts_use_the_ledger_list_tabs_and_record_sheet(): void
    {
        $cart = StorefrontCartRecord::query()->create([
            'company_id' => $this->company->getKey(),
            'session_id' => 'pilot-cart-1',
            'phone' => '01712345678',
            'customer_name' => 'Pilot Cart Buyer',
            'items' => [['quantity' => 1]],
            'subtotal' => 3700,
            'status' => StorefrontCartRecord::STATUS_CHECKOUT_STARTED,
            'last_activity_at' => now(),
        ]);

        $this->get('/admin/storefront/storefront-cart-records')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('Pilot Cart Buyer')
            ->assertSee('1 item', false)
            ->assertSee('zz-cl-card', false)
            ->assertSee('Checkout started');

        $this->get('/admin/storefront/storefront-cart-records/'.$cart->getKey())
            ->assertOk()
            ->assertSee('zz-cart-hero', false)
            ->assertSee('zz-cart-timeline', false)
            ->assertSee('Checkout contact')
            ->assertSee('Cart snapshot')
            ->assertSee('Pilot Cart Buyer');
    }

    public function test_checkout_attempts_show_readable_signals_and_the_phone_card(): void
    {
        StorefrontCheckoutAttempt::query()->create([
            'company_id' => $this->company->getKey(),
            'phone_hash' => hash('sha256', '01819876543'),
            'phone_mask' => '018****543',
            'policy_mode' => 'enforce',
            'outcome' => StorefrontCheckoutAttempt::OUTCOME_BLOCKED,
            'violations' => ['invalid_phone' => true],
            'cart_total' => 1850,
            'payment_method' => 'cod',
        ]);

        $this->get('/admin/storefront/storefront-checkout-attempts')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('018****543')
            ->assertSee('Invalid Phone')
            ->assertSee('Blocked')
            ->assertSee('zz-cl-card', false);
    }

    public function test_storefront_payments_use_status_tabs_and_row_actions(): void
    {
        StorefrontPayment::query()->create([
            'company_id' => $this->company->getKey(),
            'gateway' => 'manual',
            'purpose' => StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE,
            'invoice_id' => 'ADV-PILOT-0001',
            'amount' => 500,
            'status' => StorefrontPayment::STATUS_PENDING,
            'payment_method' => 'bKash sender 017',
        ]);

        $this->get('/admin/storefront/storefront-payments')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('ADV-PILOT-0001')
            ->assertSee('Checkout advance')
            ->assertSee('Verify')
            ->assertSee('Reject')
            ->assertSee('zz-cl-card', false);
    }

    public function test_containers_and_shipments_use_the_shipping_list_and_cards(): void
    {
        $container = Container::query()->create([
            'company_id' => $this->company->getKey(),
            'container_number' => 'PILOT-8842107',
            'shipping_line' => 'Maersk',
            'origin' => 'Shanghai, China',
            'destination' => 'Chattogram, Bangladesh',
            'status' => 'in_transit',
            'estimated_arrival' => '2026-12-18',
        ]);

        Shipment::query()->create([
            'company_id' => $this->company->getKey(),
            'container_id' => $container->getKey(),
            'tracking_number' => 'PILOT-SHP-001',
            'carrier' => 'Maersk',
            'transport_mode' => 'sea',
            'status' => 'in_transit',
            'estimated_arrival' => '2026-12-18',
        ]);

        $this->get('/admin/containers')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('PILOT-8842107')
            ->assertSee('Shanghai, China → Chattogram, Bangladesh')
            ->assertSee('1 shipment', false)
            ->assertSee('zz-cl-card', false);

        $this->get('/admin/shipments')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('PILOT-SHP-001')
            ->assertSee('Maersk · Sea')
            ->assertSee('PILOT-8842107')
            ->assertSee('zz-cl-card', false);
    }
}
