<?php

namespace Tests\Feature;

use App\Filament\Resources\StorefrontPaymentMethods\StorefrontPaymentMethodResource;
use App\Models\Company;
use App\Models\StorefrontPaymentMethod;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontPaymentMethodsPilotTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->company = Company::query()->create([
            'name' => 'Payment Method Co',
            'slug' => 'payment-method-co',
            'invoice_prefix' => 'PMC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_payment_methods_list_form_and_trash_use_the_compact_cards(): void
    {
        $method = StorefrontPaymentMethod::query()->create([
            'company_id' => $this->company->getKey(),
            'type' => StorefrontPaymentMethod::TYPE_MANUAL,
            'name' => 'bKash',
            'account_number' => '01700000000',
            'instructions' => 'Send Money, then enter the Transaction ID.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->get(StorefrontPaymentMethodResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Payment Methods'))
            ->assertSee('bKash')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-payment-method-card', false)
            ->assertSee(__('New payment method'));

        $this->get(StorefrontPaymentMethodResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('New payment method'))
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee(__('Manual transfer details'));

        $this->get(StorefrontPaymentMethodResource::getUrl('edit', ['record' => $method]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);

        $method->delete();

        $this->get(StorefrontPaymentMethodResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-payment-method-card', false)
            ->assertSee(__('Restore'));
    }
}
