<?php

namespace Tests\Feature;

use App\Filament\Pages\ResellerSettings;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ResellerPayoutRequest;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ResellerCommissionService;
use App\Services\ResellerNotificationService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * SMS to a reseller when they are approved, when a profit becomes payable and
 * when a withdrawal is paid (owner request 2026-10-16). The wording is the
 * owner's: a message with no wording is never sent.
 */
class ResellerNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected StorefrontSetting $setting;

    protected Customer $reseller;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::fake([
            'sms.example.test/*' => Http::response('{"response_code":202}', 200),
            'bad.example.test/*' => Http::response('{"response_code":1007}', 200),
        ]);

        $this->company = $this->makeCompany('Notify Co', 'notify-co');
        $this->setting = $this->makeSetting($this->company, [
            'reseller_message_approved' => 'Hi :name, you are approved. Login: :portal Store: :store_link',
            'reseller_message_profit_payable' => 'Hi :name, order :order delivered, profit :profit, you can withdraw :balance',
            'reseller_message_payout_paid' => 'Hi :name, :amount sent, ref :reference',
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->reseller = $this->makeReseller($this->company, 'Anna Traders', 'pending');
        $this->product = $this->makeProduct($this->company);
    }

    public function test_approving_a_reseller_sends_the_approval_sms_with_their_details(): void
    {
        $this->reseller->ensureResellerSlug();
        $this->reseller->forceFill(['reseller_status' => 'approved'])->save();

        Http::assertSent(function (Request $request): bool {
            $url = urldecode($request->url());

            return str_contains($url, 'sms.example.test')
                && str_contains($url, 'Hi Anna Traders, you are approved.')
                && str_contains($url, 'https://reseller.notify-co.example.test/portal')
                && str_contains($url, '/store/'.$this->reseller->reseller_slug);
        });
        Http::assertSentCount(1);
    }

    public function test_a_message_with_no_wording_sends_the_built_in_text_and_nothing_is_sent_when_the_status_did_not_change(): void
    {
        // A numeric sender ID sends English; the masking one the other tests use would send the Bangla text.
        $this->setting->forceFill(['reseller_message_approved' => null, 'notification_credentials' => ['sms_sender_id' => '8809617643387'] + $this->gateway()])->save();

        $this->reseller->forceFill(['reseller_status' => 'approved'])->save();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'Hello Anna Traders, your reseller application is approved.'));

        // Saved again while already approved: no change of status, no message.
        $this->setting->forceFill(['reseller_message_approved' => 'Hi :name'])->save();
        $this->reseller->forceFill(['business_name' => 'Anna Shop'])->save();
        Http::assertSentCount(1);
    }

    public function test_the_built_in_text_is_bangla_for_a_masking_sender_id(): void
    {
        $this->setting->forceFill(['reseller_message_approved' => null])->save();

        $this->reseller->forceFill(['reseller_status' => 'approved'])->save();

        // BulkSMSBD sends a masking sender ID's SMS only in Bangla (error 1012), so the built-in text is the Bangla one.
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'প্রিয় Anna Traders, আপনার রিসেলার আবেদন অনুমোদন হয়েছে।'));
    }

    public function test_nothing_is_sent_without_an_sms_gateway_or_to_a_number_that_opted_out(): void
    {
        $this->setting->forceFill(['notification_credentials' => []])->save();
        $this->reseller->forceFill(['reseller_status' => 'approved'])->save();
        Http::assertNothingSent();

        $this->setting->forceFill(['notification_credentials' => $this->gateway()])->save();
        $optedOut = $this->makeReseller($this->company, 'Opted Out', 'pending');
        $optedOut->forceFill(['opted_out_at' => now()])->save();
        $optedOut->forceFill(['reseller_status' => 'approved'])->save();
        Http::assertNothingSent();
    }

    public function test_a_profit_that_becomes_payable_sends_one_sms_and_never_a_second_for_the_same_order(): void
    {
        $approved = $this->makeReseller($this->company, 'Approved Anna', 'approved');

        $order = $this->sell($approved, 'N-1', Order::STATUS_CONFIRMED, 3);
        // Confirmed but not delivered: the profit is still pending, so nothing is sent.
        Http::assertNothingSent();

        $order->forceFill(['delivery_status' => CourierBooking::STATUS_DELIVERED])->save();
        app(ResellerCommissionService::class)->sync($order->fresh());

        Http::assertSent(function (Request $request): bool {
            $url = urldecode($request->url());

            return str_contains($url, 'order N-1 delivered') && str_contains($url, 'profit') && str_contains($url, '300');
        });
        // Two messages: the reseller's own "order delivered" status message and this profit message.
        Http::assertSentCount(2);

        // The same order synced again (or saved again) does not message twice.
        app(ResellerCommissionService::class)->sync($order->fresh());
        $order->forceFill(['customer_name' => 'Renamed buyer'])->save();
        Http::assertSentCount(2);
    }

    public function test_a_cancelled_order_sends_nothing(): void
    {
        $approved = $this->makeReseller($this->company, 'Approved Anna', 'approved');

        $order = $this->sell($approved, 'N-2', Order::STATUS_CANCELLED, 2);
        app(ResellerCommissionService::class)->sync($order->fresh());

        Http::assertNothingSent();
    }

    public function test_a_turned_down_application_and_withdrawal_are_told_with_the_reason(): void
    {
        $this->reseller->forceFill(['reseller_status' => 'rejected', 'reseller_rejection_reason' => 'NID photo is blurred.'])->save();

        // The built-in text (Bangla for this masking sender ID); the reason's own full stop is not doubled.
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'কারণ: NID photo is blurred। আবার'));
        Http::assertSentCount(1);
        $this->assertSame(['application_rejected'], $this->bell($this->reseller));

        // Switching off someone who was already approved is not a turned-down application.
        $approved = $this->makeReseller($this->company, 'Approved Anna', 'approved');
        $approved->forceFill(['reseller_status' => 'rejected'])->save();
        Http::assertSentCount(1);

        // The company's own wording is used when it wrote one.
        $this->setting->update(['reseller_message_payout_rejected' => 'Hi :name, :amount refused: :reason']);
        $payout = ResellerPayoutRequest::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $approved->getKey(), 'amount' => 700, 'method' => 'bkash',
            'account_details' => '01711111111', 'status' => ResellerPayoutRequest::STATUS_REQUESTED,
        ]);
        $payout->update(['status' => ResellerPayoutRequest::STATUS_REJECTED, 'admin_note' => 'Wrong bKash number']);

        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'refused: Wrong bKash number'));
        Http::assertSentCount(2);
        $this->assertContains('payout_rejected', $this->bell($approved));
    }

    public function test_a_returned_or_cancelled_order_is_told_in_the_bell_only(): void
    {
        $this->setting->update(['reseller_return_charge' => 60]);
        $approved = $this->makeReseller($this->company, 'Approved Anna', 'approved');
        $returned = $this->sell($approved, 'N-7', Order::STATUS_CONFIRMED, 1);
        $cancelled = $this->sell($approved, 'N-8', Order::STATUS_CONFIRMED, 1);
        Http::assertNothingSent();

        $returned->update(['status' => Order::STATUS_RETURNED]);
        $returned->update(['note' => 'seen']);
        $cancelled->update(['status' => Order::STATUS_CANCELLED]);

        $bell = $approved->fresh()->notifications()->get()->pluck('data.body', 'data.viewData.event');
        $this->assertStringContainsString('N-7', (string) $bell['order_returned']);
        $this->assertStringContainsString('60', (string) $bell['order_returned']);
        $this->assertStringContainsString('N-8', (string) $bell['order_cancelled']);
        $this->assertCount(2, $bell);
        // The order status SMS covers these two; this service sends none of its own.
        $this->assertFalse(app(ResellerNotificationService::class)->send(
            (int) $this->company->getKey(), ResellerNotificationService::EVENT_ORDER_RETURNED, (int) $approved->getKey(), (int) $returned->getKey(), null,
        ));
        Http::assertNotSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'রিটার্ন চার্জ'));
    }

    public function test_a_changed_cost_tells_only_the_resellers_who_have_the_product_in_their_store(): void
    {
        $mine = $this->makeReseller($this->company, 'Approved Anna', 'approved');
        $other = $this->makeReseller($this->company, 'Other Reseller', 'approved');
        ResellerProduct::query()->create(['customer_id' => $mine->getKey(), 'product_id' => $this->product->getKey(), 'is_active' => true]);
        $mine->notifications()->delete();
        $other->notifications()->delete();

        $this->product->update(['name' => 'Renamed only']);
        $this->assertSame([], $this->bell($mine));

        $this->product->update(['reseller_wholesale_rate' => 120]);
        $this->product->update(['reseller_wholesale_rate' => 130]);

        // Once a day per product, in the bell only.
        $this->assertSame(['price_changed'], $this->bell($mine));
        $this->assertSame([], $this->bell($other));
        $this->assertFalse(app(ResellerNotificationService::class)->send(
            (int) $this->company->getKey(), ResellerNotificationService::EVENT_PRICE_CHANGED, (int) $mine->getKey(), (int) $this->product->getKey(), null,
        ));
    }

    public function test_a_wholesale_tier_or_a_variation_price_that_changes_the_cost_is_told_too(): void
    {
        $reseller = $this->makeReseller($this->company, 'Tier Tina', 'approved');
        $this->product->updateQuietly(['reseller_wholesale_rate' => null, 'tier_prices' => [['min_qty' => 1, 'max_qty' => 9, 'price' => 150], ['min_qty' => 10, 'max_qty' => null, 'price' => 100]]]);
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $this->product->getKey(), 'is_active' => true]);
        $reseller->notifications()->delete();

        // What the reseller pays is the lowest tier: another tier changing is no news.
        $this->product->fresh()->update(['tier_prices' => [['min_qty' => 1, 'max_qty' => 9, 'price' => 160], ['min_qty' => 10, 'max_qty' => null, 'price' => 100]]]);
        $this->assertSame([], $this->bell($reseller));
        $this->product->fresh()->update(['tier_prices' => [['min_qty' => 1, 'max_qty' => 9, 'price' => 160], ['min_qty' => 10, 'max_qty' => null, 'price' => 110]]]);
        $this->assertSame(['price_changed'], $this->bell($reseller));

        $product = $this->product->replicate(['slug', 'sku'])->fill(['name' => 'Varied', 'sku' => 'VAR-NOTICE', 'has_variants' => true]);
        $product->save();
        ResellerProduct::query()->create(['customer_id' => $reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);
        $variant = $product->variants()->create(['options' => ['Colour' => 'Red'], 'sku' => 'VAR-NOTICE-R', 'sale_price' => 200, 'reseller_wholesale_rate' => 90, 'stock' => 5, 'is_active' => true]);
        $reseller->notifications()->delete();

        // With its own reseller rate, the variation's selling price is not what the reseller pays.
        $variant->fresh()->update(['sale_price' => 210]);
        $this->assertSame([], $this->bell($reseller));
        $variant->fresh()->update(['reseller_wholesale_rate' => null]);
        $this->assertSame(['price_changed'], $this->bell($reseller));
    }

    /** @return list<string> what a reseller's portal bell was told about */
    protected function bell(Customer $reseller): array
    {
        return $reseller->fresh()->notifications()->get()->pluck('data.viewData.event')->all();
    }

    public function test_a_paid_withdrawal_sends_the_paid_sms_with_the_reference(): void
    {
        $approved = $this->makeReseller($this->company, 'Approved Anna', 'approved');

        $payout = ResellerPayoutRequest::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $approved->getKey(), 'amount' => 1500, 'method' => 'bkash',
            'account_details' => '01711111111', 'status' => ResellerPayoutRequest::STATUS_APPROVED,
        ]);
        Http::assertNothingSent();

        $payout->update(['status' => ResellerPayoutRequest::STATUS_PAID, 'payment_reference' => 'TX9988', 'paid_at' => now()]);

        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'ref TX9988')
            && str_contains(urldecode($request->url()), '1,500'));
        Http::assertSentCount(1);

        $payout->update(['admin_note' => 'checked']);
        Http::assertSentCount(1);
    }

    public function test_a_failing_gateway_never_breaks_the_save_and_a_later_try_is_still_allowed(): void
    {
        // This company's gateway refuses every SMS (no balance).
        $this->setting->forceFill(['notification_credentials' => ['sms_api_url' => 'http://bad.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}'] + $this->gateway()])->save();

        $this->reseller->forceFill(['reseller_status' => 'approved'])->save();

        $this->assertSame('approved', $this->reseller->fresh()->reseller_status);

        $payout = ResellerPayoutRequest::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $this->reseller->getKey(), 'amount' => 200, 'method' => 'bkash',
            'account_details' => '01711111111', 'status' => ResellerPayoutRequest::STATUS_APPROVED,
        ]);
        $payout->update(['status' => ResellerPayoutRequest::STATUS_PAID, 'payment_reference' => 'T1', 'paid_at' => now()]);
        $this->assertFalse(Cache::has('reseller-sms:payout_paid:payout-'.$payout->getKey()));

        // The gateway is topped up again: the same withdrawal can still be messaged.
        $this->setting->forceFill(['notification_credentials' => $this->gateway()])->save();
        $this->assertTrue(app(ResellerNotificationService::class)->send(
            (int) $this->company->getKey(), ResellerNotificationService::EVENT_PAYOUT_PAID, (int) $this->reseller->getKey(), $payout->getKey(), 'payout-'.$payout->getKey(),
        ));
    }

    public function test_one_companys_wording_is_never_used_for_another_companys_reseller(): void
    {
        $quiet = $this->makeCompany('Quiet Co', 'quiet-co');
        $this->makeSetting($quiet, []);
        app(CompanyContext::class)->set($quiet);
        $theirs = $this->makeReseller($quiet, 'Quiet Reseller', 'pending');

        $theirs->forceFill(['reseller_status' => 'approved'])->save();

        // Quiet Co wrote nothing, so its reseller gets the built-in text (Bangla: its sender ID is a masking name), never Notify Co's wording.
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $url = urldecode($request->url());

            return str_contains($url, 'প্রিয় Quiet Reseller, আপনার রিসেলার আবেদন অনুমোদন হয়েছে।') && ! str_contains($url, 'you are approved.');
        });
    }

    public function test_the_company_context_of_the_request_is_kept_after_a_message_is_sent(): void
    {
        $this->reseller->forceFill(['reseller_status' => 'approved'])->save();

        $this->assertSame($this->company->getKey(), app(CompanyContext::class)->id());
    }

    public function test_the_three_messages_are_saved_from_reseller_settings_and_can_be_loaded_with_suggested_wording(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $this->company->getKey()]);
        app(CompanyContext::class)->set($this->company);

        Livewire::test(ResellerSettings::class)
            ->fillForm([
                'reseller_message_approved' => '  Welcome :name  ',
                'reseller_message_profit_payable' => '',
                'reseller_message_payout_paid' => 'Paid :amount',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $setting = $this->company->fresh()->storefrontSetting;
        $this->assertSame('Welcome :name', $setting->reseller_message_approved);
        $this->assertNull($setting->reseller_message_profit_payable);
        $this->assertSame('Paid :amount', $setting->reseller_message_payout_paid);

        // The suggested wording is only a draft in the form: nothing is saved until Save is pressed.
        Livewire::test(ResellerSettings::class)
            ->callAction('useSuggestedMessages')
            ->assertSet('data.reseller_message_profit_payable', ResellerNotificationService::suggestedWording(ResellerNotificationService::EVENT_PROFIT_PAYABLE));
        $this->assertNull($this->company->fresh()->storefrontSetting->reseller_message_profit_payable);
    }

    public function test_a_message_longer_than_the_limit_is_refused(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $this->company->getKey()]);
        app(CompanyContext::class)->set($this->company);

        Livewire::test(ResellerSettings::class)
            ->fillForm(['reseller_message_approved' => Str::repeat('a', 301)])
            ->call('save')
            ->assertHasFormErrors(['reseller_message_approved' => 'max']);
    }

    protected function gateway(): array
    {
        return [
            'sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}',
            'sms_api_key' => 'key',
            'sms_sender_id' => 'RM',
        ];
    }

    protected function makeCompany(string $name, string $slug): Company
    {
        return Company::query()->create([
            'name' => $name, 'slug' => $slug, 'domain' => $slug.'.example.test', 'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
    }

    protected function makeSetting(Company $company, array $messages): StorefrontSetting
    {
        return StorefrontSetting::query()->create([
            'company_id' => $company->getKey(), 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
            'notification_credentials' => $this->gateway(),
        ] + $messages);
    }

    protected function makeReseller(Company $company, string $name, string $status): Customer
    {
        app(CompanyContext::class)->set($company);

        return Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => $name, 'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => $status, 'password' => Hash::make('secret-password'), 'is_active' => true,
        ]);
    }

    protected function makeProduct(Company $company): Product
    {
        app(CompanyContext::class)->set($company);

        $product = Product::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Widget', 'sku' => Str::upper(Str::random(8)), 'price' => 200, 'sale_price' => 200,
            'cost_price' => 100, 'stock' => 0, 'reorder_level' => 1, 'unit' => 'pcs', 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 1000]);

        return $product;
    }

    /** An order credited to the reseller: sold at 200, the reseller's cost 100 a piece, so 100 profit a piece. */
    protected function sell(Customer $reseller, string $number, string $status, int $quantity): Order
    {
        app(CompanyContext::class)->set($this->company);
        $buyer = Customer::query()->firstOrCreate(
            ['company_id' => $this->company->getKey(), 'phone' => '01800000000'],
            ['name' => 'Buyer', 'address' => 'Some address', 'is_active' => true],
        );

        $order = Order::withoutEvents(fn () => Order::query()->create([
            'company_id' => $this->company->getKey(), 'order_number' => $number, 'customer_id' => $buyer->getKey(),
            'reseller_customer_id' => $reseller->getKey(), 'customer_name' => $buyer->name, 'order_date' => now()->toDateString(),
            'subtotal' => 200 * $quantity, 'discount' => 0, 'vat' => 0, 'shipping_fee' => 0, 'total_amount' => 200 * $quantity,
            'paid_amount' => 0, 'due_amount' => 200 * $quantity, 'status' => $status, 'source' => Order::SOURCE_STOREFRONT,
        ]));

        OrderItem::withoutEvents(fn () => OrderItem::query()->create([
            'company_id' => $this->company->getKey(), 'order_id' => $order->getKey(), 'product_id' => $this->product->getKey(),
            'quantity' => $quantity, 'unit_price' => 200, 'unit_cost' => 100, 'reseller_base_price' => 100, 'subtotal' => 200 * $quantity,
        ]));

        app(ResellerCommissionService::class)->sync($order->fresh());

        return $order->fresh();
    }
}
