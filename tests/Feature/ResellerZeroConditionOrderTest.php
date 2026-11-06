<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\CreateOrder;
use App\Filament\Reseller\Pages\EditOrder as EditOrderPage;
use App\Filament\Reseller\Pages\Orders;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Jobs\CheckExternalCourierFraudJob;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\CourierService;
use App\Services\OrderStatusWorkflowService;
use App\Services\OrderSummaryCardService;
use App\Services\OrderWorkflowService;
use App\Services\ResellerOrderPlacementService;
use App\Services\ResellerOwnCourierService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner rule (2026-11-08): the reseller's customer already paid, so the
 * reseller pays the store price plus the delivery charge in advance and the
 * store's courier delivers with nothing to collect. A return gives the
 * products' money back as deposit credit, keeping the delivery charge.
 */
class ResellerZeroConditionOrderTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected StorefrontPaymentMethod $bkash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Parcel Co', 'slug' => 'parcel-co', 'domain' => 'parcel-co.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'PCL', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => false, 'reseller_cost_per_unit' => 10,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->bkash = StorefrontPaymentMethod::query()->create([
            'company_id' => $this->company->getKey(), 'type' => StorefrontPaymentMethod::TYPE_MANUAL,
            'name' => 'bKash', 'account_number' => '01800000000', 'instructions' => 'Send money', 'is_active' => true,
        ]);
        $this->reseller = $this->makeReseller('01711000001');
        Queue::fake();
    }

    public function test_a_zero_condition_order_charges_the_store_price_plus_delivery_and_waits_for_the_payment(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);

        $order = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 2, 'price' => 900]]);

        $this->assertTrue($order->reseller_zero_condition);
        $this->assertFalse($order->reseller_own_courier);
        $this->assertGreaterThan(0, (float) $order->shipping_fee);
        // Base 310 (tier 300 + cost 10) x 2 plus the delivery charge; the reseller's 900 is only for their customer's invoice.
        $this->assertSame(620.0 + (float) $order->shipping_fee, (float) $order->total_amount);
        $this->assertFalse(ResellerCommission::query()->where('order_id', $order->getKey())->exists());
        $payment = $order->resellerAdvancePayment;
        $this->assertSame(StorefrontPayment::STATUS_PENDING, $payment->status);
        $this->assertEqualsWithDelta((float) $order->total_amount, (float) $payment->amount, 0.001);
        $this->assertSame(1800.0, $order->buyerTotal());
        // Not bookable with the courier until the payment is verified.
        $this->assertNotNull($order->courierBookingBlocker());

        app(ResellerOwnCourierService::class)->verifyPayment($payment);

        $this->assertNull($order->fresh()->load('resellerAdvancePayments')->courierBookingBlocker());
        $this->assertSame(0.0, (float) $order->fresh()->due_amount);
    }

    public function test_the_deposit_pays_a_zero_condition_order_first(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        ResellerDepositEntry::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->reseller->getKey(),
            'type' => ResellerDepositEntry::TYPE_ADJUSTMENT, 'amount' => 5000, 'note' => 'Top up',
        ]);

        $order = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]], []);

        $service = app(ResellerOwnCourierService::class);
        $this->assertSame(5000 - (float) $order->total_amount, $service->depositBalance($this->reseller));
        $this->assertSame('verified', $service->paymentState($order->load('resellerAdvancePayments')));
    }

    public function test_a_returned_zero_condition_order_credits_the_products_money_and_keeps_the_delivery_charge(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $service = app(ResellerOwnCourierService::class);
        $order = $this->placeZero([['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]]);
        $service->verifyPayment($order->resellerAdvancePayment);

        $order->fresh()->update(['status' => Order::STATUS_RETURNED]);
        $order->fresh()->touch();

        $this->assertSame(310.0, $service->depositBalance($this->reseller));
        $this->assertSame(310.0, $service->returnCreditOf($order->fresh()));
        $this->assertSame(1, ResellerDepositEntry::query()->where('type', ResellerDepositEntry::TYPE_RETURN_CREDIT)->count());
        $this->assertSame(0, ResellerDepositEntry::query()->where('type', ResellerDepositEntry::TYPE_RETURN_CHARGE)->count());
    }

    public function test_the_form_offers_zero_condition_and_places_the_order(): void
    {
        $ring = $this->pickProduct('Ring', tier: 300, stock: 20, price: 450);
        $this->asPortal();

        Livewire::test(CreateOrder::class)
            ->assertFormFieldExists('delivery_method')
            ->fillForm([
                'delivery_method' => 'zero', 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur',
                'items' => [['product_id' => $ring->getKey(), 'quantity' => 1, 'price' => 500]],
                'payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => 'TRX9',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $order = Order::query()->where('reseller_zero_condition', true)->firstOrFail();
        $this->assertSame('TRX9', $order->resellerAdvancePayment->transaction_id);
    }

    protected function placeZero(array $lines, ?array $payment = null): Order
    {
        return app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'Dhaka, Mirpur', 'note' => null,
        ], $lines, null, $payment ?? [
            'payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => 'TRX1',
        ]);
    }

    protected function errorsFor(callable $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        $this->fail('Expected a validation error.');
    }

    protected function expectsValidation(callable $callback): void
    {
        $this->assertNotSame([], $this->errorsFor($callback));
    }

    protected function asPortal(): void
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');
    }

    protected function asStaff(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    protected function creditDeposit(float $amount): void
    {
        ResellerDepositEntry::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->reseller->getKey(),
            'type' => ResellerDepositEntry::TYPE_OVERPAYMENT, 'amount' => $amount,
        ]);
    }

    protected function makeReseller(string $phone): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$phone, 'phone' => $phone, 'reseller_status' => 'approved',
            'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Shop', 'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }

    protected function pickProduct(string $name, ?float $tier, int $stock, float $price): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'OC-'.Str::random(6),
            'price' => $price, 'sale_price' => $price, 'cost_price' => 200, 'stock' => 0, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0,
            'tier_prices' => $tier === null ? [] : [['min_qty' => 1, 'price' => $tier]],
            'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => $stock]);
        ResellerProduct::query()->create([
            'customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true,
        ]);

        return $product->fresh();
    }
}
