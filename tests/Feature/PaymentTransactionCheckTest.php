<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\StorefrontPayments\Pages\ListStorefrontPayments;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\StorefrontPayment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\PaymentTransactionCheckService;
use App\Services\ResellerOrderPlacementService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** One transaction ID on more than one payment is a warning to the person who checks the money (owner request 2026-12-25). */
class PaymentTransactionCheckTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected Product $lamp;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->withoutVite();
        $this->buildTeam('trx.example.test');
        $this->lamp = $this->product('Lamp', 200);
    }

    public function test_what_counts_as_the_same_transaction_id(): void
    {
        $this->assertSame('AB12CD34', PaymentTransactionCheckService::normalize(' ab12 cd34 '));

        foreach (['', null, '-', 'cash', 'bkash pay', '123'] as $notAnId) {
            $this->assertNull(PaymentTransactionCheckService::normalize($notAnId), (string) $notAnId);
        }

        $first = $this->paid('AB12CD34');
        $second = $this->paid('ab12cd34 ', '01877886244');
        $this->paid('OTHER999', '01877886255');
        $check = app(PaymentTransactionCheckService::class);

        $this->assertStringContainsString($second->order_number, (string) $check->warning($this->payment($first)));
        $this->assertStringContainsString($first->order_number, (string) $check->warning($this->payment($second)));

        // A cancelled order is named as cancelled: its money may rightly pay the new one.
        $first->update(['status' => Order::STATUS_CANCELLED]);
        $this->assertStringContainsString($first->order_number.' (cancelled)', (string) $check->warning($this->payment($second)));

        // A rejected payment does not count.
        $this->payment($first)->update(['status' => StorefrontPayment::STATUS_FAILED]);
        $this->assertNull($check->warning($this->payment($second)));
    }

    public function test_another_companys_payment_is_never_named(): void
    {
        $mine = $this->paid('AB12CD34');
        $other = Company::query()->create(['name' => 'Other', 'slug' => 'other', 'domain' => 'other.example.test', 'domain_verified' => true, 'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($other);
        StorefrontPayment::query()->create(['company_id' => $other->getKey(), 'gateway' => 'manual', 'purpose' => StorefrontPayment::PURPOSE_RESELLER_ADVANCE, 'amount' => 10, 'transaction_id' => 'AB12CD34', 'status' => StorefrontPayment::STATUS_PENDING]);
        app(CompanyContext::class)->set($this->company);

        $this->assertNull(app(PaymentTransactionCheckService::class)->warning($this->payment($mine)));
    }

    public function test_the_payments_list_the_verify_window_and_the_order_page_warn(): void
    {
        $first = $this->paid('AB12CD34');
        $second = $this->paid('AB12CD34', '01877886244');
        $plain = $this->paid('OTHER999', '01877886255');
        $this->asAdmin();
        $text = 'The transaction ID AB12CD34 is also on: ';

        Livewire::test(ListStorefrontPayments::class)
            ->assertSee('Also on: '.$second->order_number)
            ->assertSee('Also on: '.$first->order_number)
            ->filterTable('repeated_transaction')
            ->assertCanSeeTableRecords([$this->payment($first), $this->payment($second)])
            ->assertCanNotSeeTableRecords([$this->payment($plain)]);

        Livewire::test(ViewOrder::class, ['record' => $first->getKey()])
            ->assertSee('Transaction ID used more than once')
            ->assertSee($text.$second->order_number)
            ->mountAction('verifyResellerPayment')
            ->assertMountedActionModalSee($text.$second->order_number);
        Livewire::test(ViewOrder::class, ['record' => $plain->getKey()])->assertDontSee('Transaction ID used more than once');
    }

    public function test_the_verify_window_of_the_payments_list_warns(): void
    {
        $first = $this->paid('AB12CD34');
        $this->paid('AB12CD34', '01877886244');
        $this->payment($first)->update(['purpose' => StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE]);
        $this->asAdmin();
        $list = Livewire::test(ListStorefrontPayments::class);
        $name = collect(['verify', 'verifyPayment', 'verifyManual', 'verify_payment'])->first(fn (string $name): bool => $list->instance()->getTable()->getAction($name) !== null);
        $this->assertNotNull($name, 'the verify action of the payments list was renamed');

        $list->mountAction(TestAction::make($name)->table($this->payment($first)))->assertMountedActionModalSee('Transaction ID used more than once');
    }

    public function test_the_reseller_is_told_while_typing_and_only_about_their_own_orders(): void
    {
        $mine = $this->paid('AB12CD34');
        $this->paidBy($this->member, 'CD56EF78', '01877886244');
        $this->asPortal($this->leader);
        $page = fn (string $trx) => Livewire::test(CreateOrder::class)->fillForm([
            'delivery_method' => 'zero', 'name' => 'Buyer', 'phone' => '01877886299', 'address' => 'Dhaka, Mirpur 10, Road 5',
            'items' => [['product_id' => $this->lamp->getKey(), 'variant_id' => null, 'quantity' => 1, 'price' => 1000]],
            'payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => $trx,
        ]);

        $page('ab12cd34')->assertSee('You already used this transaction ID on order '.$mine->order_number);
        $page('CD56EF78')->assertDontSee('You already used this transaction ID');

        // Only a warning: one payment may really cover two orders.
        $page('AB12CD34')->call('create')->assertHasNoErrors();
        $this->assertSame(3, Order::query()->count());
    }

    protected function paid(string $trx, string $phone = '01877886233'): Order
    {
        return $this->paidBy($this->leader, $trx, $phone);
    }

    protected function paidBy($reseller, string $trx, string $phone): Order
    {
        return app(ResellerOrderPlacementService::class)->place(
            $reseller,
            ['name' => 'Buyer', 'phone' => $phone, 'address' => 'Dhaka, Mirpur 10, Road 5', 'note' => null],
            [['product_id' => $this->lamp->getKey(), 'quantity' => 1, 'price' => 1000]],
            null,
            ['payment_method_id' => $this->bkash->getKey(), 'sender' => '01999999999', 'transaction_id' => $trx],
        )->fresh();
    }

    protected function payment(Order $order): StorefrontPayment
    {
        return StorefrontPayment::query()->where('order_id', $order->getKey())->latest('id')->firstOrFail();
    }

    protected function asAdmin(): void
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
    }
}
