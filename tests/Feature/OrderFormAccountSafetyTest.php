<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\StorefrontPaymentMethod;
use App\Services\CompanyContext;
use App\Services\CustomerAccountService;
use App\Services\OrderBuyerService;
use App\Services\StorefrontCart;
use App\Services\StorefrontNotificationService;
use App\Services\WooCommerceOrderSyncService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use ReflectionMethod;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * Audit 2026-12-24: typing somebody's phone number into an order form changed the e-mail of that person's account,
 * and a sign-in code goes to that e-mail, so anybody could sign in as any reseller or customer. An order form never
 * changes an account now; what was typed stays on the order (OrderBuyerService).
 */
class OrderFormAccountSafetyTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->withoutVite();
        $this->withoutMiddleware([ValidateCsrfToken::class, PreventRequestForgery::class]);
        $this->buildTeam('safe.example.test');
        $this->settings(['customer_accounts_enabled' => true, 'reseller_team_enabled' => false]);
        $this->leader->forceFill(['email' => 'real@example.test', 'address' => 'Uttara, Dhaka'])->save();
    }

    public function test_a_checkout_with_a_resellers_phone_leaves_the_account_alone_and_no_code_goes_to_the_typed_email(): void
    {
        $codes = [];
        $this->partialMock(StorefrontNotificationService::class, function (MockInterface $mock) use (&$codes): void {
            $mock->shouldReceive('sendLoginOtpEmail')->andReturnUsing(function ($setting, string $to) use (&$codes): bool {
                $codes[] = $to;

                return true;
            });
        });

        $success = $this->checkout(['name' => 'Attacker', 'phone' => $this->leader->phone, 'email' => 'attacker@example.test', 'address' => 'Banani, Dhaka']);

        $this->assertSame(['Leader Lima', 'real@example.test', 'Uttara, Dhaka'], array_values($this->leader->fresh()->only(['name', 'email', 'address'])));
        $order = Order::query()->sole();
        $this->assertSame([(int) $this->leader->getKey(), 'Attacker', 'Banani, Dhaka'], [(int) $order->customer_id, $order->customer_name, $order->delivery_address]);

        // The success page shows what was typed, never the account's own details.
        $this->get($success)->assertOk()->assertSee('Attacker')->assertSee('Banani, Dhaka')
            ->assertDontSee('real@example.test')->assertDontSee('Uttara, Dhaka')->assertDontSee('Leader Lima');

        $this->post('http://safe.example.test/account/otp', ['identifier' => 'attacker@example.test']);
        $this->assertSame([], $codes);
    }

    public function test_a_registered_customer_is_protected_the_same_way_but_keeps_their_own_changes(): void
    {
        $customer = $this->registeredCustomer();
        $this->checkout(['name' => 'Attacker', 'phone' => $customer->phone, 'email' => 'attacker@example.test', 'address' => 'Banani, Dhaka']);
        $this->assertSame(['Karim', 'karim@example.test', 'Mirpur, Dhaka'], array_values($customer->fresh()->only(['name', 'email', 'address'])));

        // Signed in, the same form is theirs: the new address is kept, a second e-mail is not taken over from a form.
        $this->actingAs($customer->fresh(), 'customer');
        $this->checkout(['name' => 'Karim Uddin', 'phone' => $customer->phone, 'email' => 'other@example.test', 'address' => 'Dhanmondi, Dhaka']);
        $this->assertSame(['Karim Uddin', 'karim@example.test', 'Dhanmondi, Dhaka'], array_values($customer->fresh()->only(['name', 'email', 'address'])));
        $this->assertNull(Order::query()->latest('id')->first()->delivery_address);
    }

    public function test_somebody_else_who_is_signed_in_does_not_change_the_account_either(): void
    {
        $customer = $this->registeredCustomer();
        $this->actingAs($this->member, 'customer');

        $this->checkout(['name' => 'Attacker', 'phone' => $customer->phone, 'email' => 'attacker@example.test', 'address' => 'Banani, Dhaka']);

        $this->assertSame(['Karim', 'karim@example.test', 'Mirpur, Dhaka'], array_values($customer->fresh()->only(['name', 'email', 'address'])));
    }

    public function test_the_order_api_a_reseller_and_woocommerce_leave_the_account_alone(): void
    {
        $lamp = $this->product('Lamp', 200);
        [, $token] = CompanyApiKey::generate($this->company);
        $before = $this->leader->fresh()->only(['name', 'email', 'address', 'is_active']);

        $this->postJson('/api/v1/orders', [
            'external_reference' => 'W-1', 'customer' => ['name' => 'Attacker', 'phone' => $this->leader->phone, 'email' => 'attacker@example.test', 'address' => 'Banani, Dhaka'],
            'items' => [['sku' => $lamp->sku, 'quantity' => 1]],
        ], ['Authorization' => 'Bearer '.$token])->assertCreated();
        app(CompanyContext::class)->set($this->company);
        $this->assertSame('Banani, Dhaka', Order::query()->sole()->deliveryAddress());

        $this->order($this->member, $lamp, phone: $this->leader->phone);
        [, $typed] = (new ReflectionMethod(WooCommerceOrderSyncService::class, 'resolveCustomer'))->invoke(app(WooCommerceOrderSyncService::class), $this->company, [
            'billing' => ['first_name' => 'Attacker', 'phone' => $this->leader->phone, 'email' => 'attacker@example.test', 'address_1' => 'Banani', 'city' => 'Dhaka'],
        ]);

        $this->assertSame('Attacker', $typed['customer_name']);
        $this->assertSame($before, $this->leader->fresh()->only(['name', 'email', 'address', 'is_active']));
    }

    public function test_the_parcel_goes_to_the_address_typed_on_the_order(): void
    {
        $order = $this->order($this->member, $this->product('Lamp', 200), phone: $this->leader->phone);

        $this->assertSame(['Dhaka, Mirpur 10, Road 5', 'Buyer', null], [$order->deliveryAddress(), $order->deliveryName(), $order->buyerEmail()]);
        $this->assertSame('Buyer', $order->customer_name);
        // Saving the order again keeps the typed name; choosing another customer drops the typed address.
        $order->update(['note' => 'Call first']);
        $this->assertSame('Buyer', $order->fresh()->customer_name);
        $order->fresh()->update(['customer_id' => $this->member->getKey()]);
        $this->assertNull($order->fresh()->delivery_address);
    }

    public function test_a_plain_customer_record_still_takes_the_details_typed_last(): void
    {
        $this->checkout(['name' => 'Rahim', 'phone' => '01755000111', 'email' => 'rahim@example.test', 'address' => 'Khilgaon, Dhaka']);
        $this->checkout(['name' => 'Rahim Mia', 'phone' => '+8801755000111', 'address' => 'Badda, Dhaka']);

        $customer = Customer::query()->where('name', 'Rahim Mia')->sole();
        $this->assertSame(['rahim@example.test', 'Badda, Dhaka'], [$customer->email, $customer->address]);
        $this->assertSame([2, 0], [Order::query()->count(), Order::query()->whereNotNull('delivery_address')->count()]);
    }

    public function test_registering_never_adopts_an_email_somebody_typed_into_an_order_before(): void
    {
        $this->checkout(['name' => 'X', 'phone' => '01755000222', 'email' => 'attacker@example.test', 'address' => 'Banani, Dhaka']);

        $customer = app(CustomerAccountService::class)->register(['name' => 'Salma', 'phone' => '01755000222', 'password' => 'secret-password']);

        $this->assertNull($customer->fresh()->email);
        $this->assertNull(app(CustomerAccountService::class)->findRegisteredByIdentifier('attacker@example.test'));
    }

    public function test_a_piece_of_a_number_finds_nobody_and_every_spelling_finds_its_owner(): void
    {
        $accounts = app(CustomerAccountService::class);

        foreach (['0171', '1711000001', '01711000001', '+88 01711-000001', '8801711000001'] as $typed) {
            $found = $accounts->findByPhone($typed);
            $typed === '0171' ? $this->assertNull($found) : $this->assertTrue($this->leader->is($found), $typed);
        }
    }

    public function test_an_order_brings_a_trashed_reseller_back_switched_off(): void
    {
        $this->member->delete();

        [$buyer, $typed] = app(OrderBuyerService::class)->resolve(['name' => 'Buyer', 'phone' => $this->member->phone, 'address' => 'Banani, Dhaka']);

        $this->assertTrue($this->member->is($buyer));
        $this->assertFalse($buyer->fresh()->is_active);
        $this->assertSame('Banani, Dhaka', $typed['delivery_address']);
    }

    protected function registeredCustomer(): Customer
    {
        $customer = (new Customer)->forceFill([
            'company_id' => $this->company->getKey(), 'name' => 'Karim', 'phone' => '01755000333', 'email' => 'karim@example.test',
            'address' => 'Mirpur, Dhaka', 'is_active' => true, 'password' => Hash::make('secret-password'),
        ]);
        $customer->save();

        return $customer;
    }

    /** One storefront checkout; answers the address of the success page. */
    protected function checkout(array $data): string
    {
        $product = Product::query()->where('name', 'Mug')->first() ?? $this->product('Mug', 200);
        $cash = StorefrontPaymentMethod::query()->firstOrCreate(
            ['company_id' => $this->company->getKey(), 'type' => 'cod'],
            ['name' => 'Cash on delivery', 'is_active' => true, 'sort_order' => 1],
        );
        app(StorefrontCart::class)->add($this->company, $product, 1);

        $response = $this->post('http://safe.example.test/checkout', $data + ['payment_method' => $cash->paymentValue()]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        app(CompanyContext::class)->set($this->company);

        return (string) $response->headers->get('Location');
    }
}
