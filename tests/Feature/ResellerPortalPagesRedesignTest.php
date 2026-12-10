<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Auth\ForgotPassword;
use App\Filament\Reseller\Pages\Earnings;
use App\Filament\Reseller\Pages\MyStore;
use App\Filament\Reseller\Pages\Orders;
use App\Filament\Reseller\Pages\PayoutAccounts;
use App\Filament\Reseller\Pages\Profile;
use App\Filament\Reseller\Pages\Withdrawals;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutAccount;
use App\Models\ResellerPayoutRequest;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The owner-approved redesign of the rest of the reseller portal (2026-11-06): stage chips and phone cards on
 * Orders, the order sheet, numbered create-order sections with a sticky bar, Earnings figures and chips, the
 * withdrawal sheet with saved accounts as cards, payout account cards, My Store's link card, the profile card and
 * the password reset's step indicator.
 */
class ResellerPortalPagesRedesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_orders_show_stage_chips_with_counts_and_filter_the_list(): void
    {
        [$company, $reseller] = $this->setUpCompany('orders-chips.example.test');
        $shipping = $this->makeOrder($company, $reseller, 'RS-100', Order::STATUS_CONFIRMED, CourierBooking::STATUS_IN_TRANSIT, '2026-11-05', 1500, 250);
        $done = $this->makeOrder($company, $reseller, 'RS-101', Order::STATUS_COMPLETED, CourierBooking::STATUS_DELIVERED, '2026-11-03', 2300, 420);
        $this->makeOrder($company, $reseller, 'RS-102', Order::STATUS_CANCELLED, null, '2026-11-01', 850, 0);
        $this->asPortal($company, $reseller);

        $page = Livewire::test(Orders::class);
        $counts = $page->instance()->stageCounts();

        $this->assertSame(3, $counts['all']);
        $this->assertSame(1, $counts[Order::STAGE_SHIPPING]);
        $this->assertSame(1, $counts[Order::STAGE_COMPLETED]);
        $this->assertSame(1, $counts[Order::STAGE_CANCELLED]);
        $page->assertSeeHtml('data-order-stage-chips')->assertSeeHtml('data-stage-chip="shipping"');

        $page->call('setStage', Order::STAGE_SHIPPING)
            ->assertCanSeeTableRecords([$shipping])
            ->assertCanNotSeeTableRecords([$done])
            ->call('setStage', null)
            ->assertCanSeeTableRecords([$shipping, $done]);
    }

    public function test_orders_have_a_phone_card_per_order_and_the_create_button_stays_pinned(): void
    {
        [$company, $reseller] = $this->setUpCompany('orders-cards.example.test');
        $this->makeOrder($company, $reseller, 'RS-200', Order::STATUS_CONFIRMED, CourierBooking::STATUS_IN_TRANSIT, '2026-11-05', 1550, 250);
        $this->asPortal($company, $reseller);

        Livewire::test(Orders::class)
            ->assertSeeHtml('data-order-card="RS-200"')
            ->assertSeeHtml('data-orders-figures')
            ->assertSeeHtml('data-header-pinned');
    }

    public function test_the_order_sheet_shows_timeline_customer_items_and_accounts(): void
    {
        [$company, $reseller] = $this->setUpCompany('orders-sheet.example.test');
        $order = $this->makeOrder($company, $reseller, 'RS-300', Order::STATUS_CONFIRMED, CourierBooking::STATUS_IN_TRANSIT, '2026-11-05', 1550, 250, productName: 'Sheet Earbuds');
        $this->asPortal($company, $reseller);

        $html = view('filament.reseller.pages.partials.order-detail', [
            'order' => $order->load(['items.product', 'customer', 'latestCourierBooking.provider', 'statusTransitions', 'resellerCommission', 'resellerAdvancePayments.paymentMethod']),
            'currency' => 'BDT',
        ])->render();

        foreach (['data-order-detail', 'Timeline', 'Order placed', 'Customer', 'Sheet Earbuds', 'Accounts', 'My profit'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        // The view action itself opens it as a button on the card.
        Livewire::test(Orders::class)->assertTableActionVisible('view', $order);
    }

    public function test_the_own_courier_card_names_the_courier_and_the_parcel(): void
    {
        [$company, $reseller] = $this->setUpCompany('orders-own.example.test');
        $order = $this->makeOrder($company, $reseller, 'RS-310', Order::STATUS_CONFIRMED, null, '2026-11-05', 950, 0);
        $order->forceFill(['reseller_own_courier' => true, 'reseller_courier_name' => 'Pathao', 'reseller_parcel_id' => 'PT-88217'])->save();

        $courier = Orders::courierFor($order->fresh());

        $this->assertSame(['name' => 'Pathao', 'parcel' => 'PT-88217', 'url' => null], $courier);
        $this->assertNull(Orders::courierFor($this->makeOrder($company, $reseller, 'RS-311', Order::STATUS_CONFIRMED, null, '2026-11-05', 100, 0)));
    }

    public function test_a_reseller_records_an_extra_shipment_with_proof_and_sees_it_in_the_order_sheet(): void
    {
        [$company, $reseller] = $this->setUpCompany('orders-extra.example.test');
        $own = $this->makeOrder($company, $reseller, 'RS-330', Order::STATUS_CONFIRMED, null, '2026-11-05', 950, 0);
        $own->forceFill(['reseller_own_courier' => true])->save();
        $store = $this->makeOrder($company, $reseller, 'RS-331', Order::STATUS_CONFIRMED, null, '2026-11-05', 950, 0);
        $this->asPortal($company, $reseller);

        $page = Livewire::test(Orders::class)
            ->assertTableActionVisible('extraShipment', $own)
            ->assertTableActionHidden('extraShipment', $store);

        $page->callTableAction('extraShipment', $own, data: [
            'reason' => 'accessory',
            'items' => [['name' => 'Gift bag', 'quantity' => 1]],
            'charge_paid_by' => 'reseller',
            'delivery_charge' => 60,
            'sent_on' => '2026-11-15',
            'proofs' => [$company->storageRoot().'/public/extra-shipment-proofs/pack.mp4'],
        ])->assertHasNoTableActionErrors();

        $shipment = $own->extraShipments()->first();
        $this->assertSame('1 × Gift bag', $shipment->itemsText());
        $this->assertSame($reseller->id, (int) $shipment->recorded_by_customer_id);
        $this->assertEquals(0, $shipment->reseller_charged);

        $page->assertTableActionVisible('editExtraShipment', $own)
            ->callTableAction('editExtraShipment', $own, data: [
                'shipment_id' => $shipment->id,
                'reason' => 'gift',
                'items' => [['name' => 'Gift box', 'quantity' => 2]],
                'charge_paid_by' => 'none',
                'sent_on' => '2026-11-15',
                'proofs' => [$company->storageRoot().'/public/extra-shipment-proofs/pack.mp4'],
            ])->assertHasNoTableActionErrors();
        $this->assertSame('2 × Gift box', $shipment->fresh('items')->itemsText());

        $sheet = view('filament.reseller.pages.partials.order-detail', ['order' => $own->fresh(['items.product', 'customer', 'latestCourierBooking.provider', 'statusTransitions', 'resellerCommission', 'resellerAdvancePayments.paymentMethod', 'extraShipments.items']), 'currency' => 'BDT'])->render();
        $this->assertStringContainsString('2 × Gift box', $sheet);
        $this->assertStringContainsString('<video', $sheet);
    }

    public function test_the_tracking_link_can_be_copied_in_the_order_list_and_the_order_sheet(): void
    {
        [$company, $reseller] = $this->setUpCompany('orders-copy-link.example.test');
        $order = $this->makeOrder($company, $reseller, 'RS-320', Order::STATUS_CONFIRMED, CourierBooking::STATUS_IN_TRANSIT, '2026-11-05', 1550, 250);
        $provider = \App\Models\CourierProvider::query()->create([
            'company_id' => $company->id, 'name' => 'Steadfast', 'slug' => 'steadfast-'.uniqid(), 'driver' => 'steadfast',
            'credentials' => [], 'settings' => [], 'is_active' => true,
        ]);
        CourierBooking::query()->create([
            'company_id' => $company->id, 'courier_provider_id' => $provider->id, 'order_id' => $order->id,
            'tracking_id' => 'SFR261105ST5026EEBBD', 'tracking_link' => 'https://steadfast.com.bd/tl/a1b2c3d4', 'provider_reference' => '317159862',
            'recipient_name' => 'Rahim', 'recipient_phone' => '01800000000', 'recipient_address' => 'Dhaka',
            'cod_amount' => 500, 'status' => CourierBooking::STATUS_BOOKED, 'booked_at' => now(),
        ]);
        $order = $order->fresh(['items.product', 'customer', 'latestCourierBooking.provider', 'statusTransitions', 'resellerCommission', 'resellerAdvancePayments.paymentMethod']);
        $this->asPortal($company, $reseller);

        $sheet = view('filament.reseller.pages.partials.order-detail', ['order' => $order, 'currency' => 'BDT'])->render();
        $this->assertStringContainsString('https://steadfast.com.bd/tl/a1b2c3d4', $sheet);
        $this->assertStringContainsString('Copy tracking link', $sheet);

        foreach (['filament.reseller.columns.order-parcel', 'filament.reseller.columns.order-card-parcel'] as $view) {
            $html = view($view, ['getRecord' => fn () => $order])->render();
            $this->assertStringContainsString('steadfast.com.bd', $html, $view);
            $this->assertStringContainsString('Copy tracking link', $html, $view);
        }

        // No stored link (an older booking): no copy button, nothing broken.
        CourierBooking::query()->where('order_id', $order->id)->update(['tracking_link' => null]);
        $html = view('filament.reseller.columns.order-parcel', ['getRecord' => fn () => $order->fresh('latestCourierBooking.provider')])->render();
        $this->assertStringNotContainsString('Copy tracking link', $html);
    }

    public function test_create_order_has_numbered_sections_radio_cards_and_a_sticky_bar(): void
    {
        [$company, $reseller] = $this->setUpCompany('create-bar.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(\App\Filament\Reseller\Pages\CreateOrder::class)
            ->assertSee('1 · Delivery method')
            ->assertSee('2 · Customer')
            ->assertSee('3 · Products')
            ->assertSee('The store delivers')
            ->assertSeeHtml('rp-radio-cards')
            ->assertSeeHtml('data-order-bar');
    }

    public function test_earnings_show_four_figures_and_chips_that_filter_the_list(): void
    {
        [$company, $reseller] = $this->setUpCompany('earn-chips.example.test');
        $pending = $this->makeOrder($company, $reseller, 'RS-400', Order::STATUS_CONFIRMED, null, '2026-11-05', 1000, 100);
        $payable = $this->makeOrder($company, $reseller, 'RS-401', Order::STATUS_COMPLETED, CourierBooking::STATUS_DELIVERED, '2026-11-03', 2000, 300);
        $this->asPortal($company, $reseller);

        $page = Livewire::test(Earnings::class);
        $figures = $page->instance()->figures();

        $this->assertSame(300.0, $figures['available']);
        $this->assertSame(100.0, $figures['pending']);
        $this->assertSame(1, $figures['pending_orders']);
        $page->assertSeeHtml('data-reseller-stats')->assertSeeHtml('data-earning-status-chips')->assertSeeHtml('data-header-pinned');

        $pendingRow = ResellerCommission::query()->where('order_id', $pending->getKey())->first();
        $payableRow = ResellerCommission::query()->where('order_id', $payable->getKey())->first();

        $page->call('setStatus', ResellerCommission::STATUS_PAYABLE)
            ->assertCanSeeTableRecords([$payableRow])
            ->assertCanNotSeeTableRecords([$pendingRow])
            ->call('setStatus', 'all')
            ->assertCanSeeTableRecords([$payableRow, $pendingRow]);
    }

    public function test_the_withdrawal_sheet_can_use_a_saved_account_without_typing_it_again(): void
    {
        [$company, $reseller] = $this->setUpCompany('wd-saved.example.test');
        $this->makeOrder($company, $reseller, 'RS-500', Order::STATUS_COMPLETED, CourierBooking::STATUS_DELIVERED, '2026-11-03', 2000, 500);
        $account = PayoutAccounts::store($reseller, 'nagad', '01899998888');
        $this->asPortal($company, $reseller);

        Livewire::test(Withdrawals::class)
            ->mountAction('requestWithdrawal')
            ->assertActionDataSet(['saved_account_id' => (string) $account->getKey(), 'method' => 'nagad'])
            ->callMountedAction()
            ->assertHasActionErrors(['amount']);

        Livewire::test(Withdrawals::class)
            ->callAction('requestWithdrawal', data: ['amount' => 200, 'saved_account_id' => (string) $account->getKey()])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('reseller_payout_requests', [
            'customer_id' => $reseller->getKey(),
            'amount' => 200,
            'method' => 'nagad',
            'account_details' => '01899998888',
        ]);
    }

    public function test_the_withdrawal_sheet_still_takes_another_account(): void
    {
        [$company, $reseller] = $this->setUpCompany('wd-new.example.test');
        $this->makeOrder($company, $reseller, 'RS-510', Order::STATUS_COMPLETED, CourierBooking::STATUS_DELIVERED, '2026-11-03', 2000, 500);
        PayoutAccounts::store($reseller, 'nagad', '01899998888');
        $this->asPortal($company, $reseller);

        Livewire::test(Withdrawals::class)
            ->callAction('requestWithdrawal', data: ['amount' => 150, 'saved_account_id' => 'new', 'method' => 'bkash', 'account_details' => '01711112222'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('reseller_payout_requests', ['customer_id' => $reseller->getKey(), 'amount' => 150, 'method' => 'bkash', 'account_details' => '01711112222']);
    }

    public function test_the_withdrawal_history_shows_a_card_per_request_without_the_internal_note(): void
    {
        [$company, $reseller] = $this->setUpCompany('wd-cards.example.test');
        ResellerPayoutRequest::query()->create([
            'company_id' => $company->getKey(), 'customer_id' => $reseller->getKey(), 'amount' => 500, 'method' => 'bkash',
            'account_details' => '01912345678', 'status' => ResellerPayoutRequest::STATUS_REQUESTED, 'admin_note' => 'internal only',
        ]);
        $this->asPortal($company, $reseller);

        Livewire::test(Withdrawals::class)
            ->assertSeeHtml('data-payout-card')
            // The number is masked on the card (owner-approved boards).
            ->assertSee('019XX-XXX678')
            ->assertDontSee('01912345678')
            ->assertDontSee('internal only');
    }

    public function test_payout_accounts_are_cards_and_the_add_button_stays_pinned(): void
    {
        [$company, $reseller] = $this->setUpCompany('acct-cards.example.test');
        PayoutAccounts::store($reseller, 'bkash', '01912345678', 'Personal');
        $this->asPortal($company, $reseller);

        Livewire::test(PayoutAccounts::class)
            ->assertSeeHtml('data-account-card')
            ->assertSee('Personal')
            ->assertSeeHtml('data-header-pinned');
    }

    public function test_my_store_has_visit_share_copy_and_a_qr_code(): void
    {
        [$company, $reseller] = $this->setUpCompany('store-card.example.test');
        // The store link only opens and shares once the minimum store setup is done (owner request 2026-12-10).
        $reseller->update(['reseller_store_name' => 'Test Store', 'reseller_about' => 'About my store.', 'reseller_phone' => '01711111111', 'reseller_company_address' => '12 Road, Dhaka']);
        $this->asPortal($company, $reseller);

        Livewire::test(MyStore::class)
            ->assertSee('Visit store')
            ->assertSee('Share')
            ->assertSee('Copy')
            ->assertSeeHtml('data-store-link')
            ->assertSeeHtml('data:image/svg+xml')
            ->assertSee('Store details')
            ->assertSee('Logo');
    }

    public function test_the_profile_has_a_card_with_the_level_and_a_log_out_button(): void
    {
        [$company, $reseller] = $this->setUpCompany('profile-card.example.test');
        $this->asPortal($company, $reseller);

        Livewire::test(Profile::class)
            ->assertSeeHtml('data-profile-card')
            ->assertSeeHtml('data-profile-logout')
            ->assertSee('Personal details')
            ->assertSee('Log out');
    }

    public function test_the_password_reset_shows_a_step_indicator_and_the_language_switch(): void
    {
        [$company] = $this->setUpCompany('reset-steps.example.test');
        Filament::setCurrentPanel(Filament::getPanel('reseller'));

        Livewire::test(ForgotPassword::class)
            ->assertSeeHtml('data-auth-stepper')
            ->assertSee('Code and password');

        $this->get('http://reseller.reset-steps.example.test/portal/password-reset/request')
            ->assertOk()
            ->assertSee('data-reseller-language-switch', false);
    }

    public function test_the_shared_style_file_has_the_phone_sheet_and_card_rules_and_both_themes_use_it(): void
    {
        $css = file_get_contents(resource_path('css/filament/reseller/portal-ui.css'));

        $this->assertStringContainsString('border-radius: 1.25rem 1.25rem 0 0', $css);
        $this->assertStringContainsString('.rp-card-table', $css);
        $this->assertStringContainsString('.rp-action-bar', $css);
        $this->assertStringContainsString("@import './portal-ui.css';", file_get_contents(resource_path('css/filament/reseller/theme.css')));
    }

    protected function setUpCompany(string $domain, ?string $themeColor = '#0F766E'): array
    {
        $company = Company::query()->create([
            'name' => 'Portal '.$domain,
            'slug' => Str::slug($domain),
            'domain' => $domain,
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
            'reseller_subdomains_enabled' => true,
        ])->fresh();

        if ($themeColor !== null) {
            StorefrontSetting::query()->create([
                'company_id' => $company->getKey(),
                'theme_color' => $themeColor,
                'is_published' => true,
                'new_customer_delivery_advance_enabled' => false,
            ]);
        }

        return [$company, $this->makeReseller($company, 'Test Reseller')];
    }

    protected function makeReseller(Company $company, string $name): Customer
    {
        app(CompanyContext::class)->set($company);

        return Customer::query()->create([
            'company_id' => $company->getKey(),
            'name' => $name,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => 'shop-'.Str::lower(Str::random(6)),
            'business_name' => 'Test Shop',
            'password' => Hash::make('secret-password'),
            'is_active' => true,
        ]);
    }

    protected function asPortal(Company $company, Customer $reseller): void
    {
        app(CompanyContext::class)->set($company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($reseller, 'customer');
    }

    /**
     * An order credited to the reseller with a line of retail price $total.
     * The commission row is created by the order itself; $commission forces
     * its amount and, for a delivered order, its payable date, so the numbers
     * on the page are known in advance.
     */
    protected function makeOrder(
        Company $company,
        Customer $reseller,
        string $orderNumber,
        string $status,
        ?string $delivery,
        string $date,
        float $total,
        float $commission,
        string $productName = 'Ordered Product',
        int $extraLines = 0,
    ): Order {
        app(CompanyContext::class)->set($company);

        $buyer = Customer::query()->firstOrCreate(
            ['company_id' => $company->getKey(), 'phone' => '01800000000'],
            ['name' => 'Buyer', 'address' => 'Some address', 'is_active' => true],
        );

        $product = Product::query()->create([
            'company_id' => $company->getKey(),
            'name' => $productName,
            'sku' => Str::upper(Str::random(8)),
            'price' => 200,
            'sale_price' => 200,
            'cost_price' => 100,
            'stock' => 0,
            'reorder_level' => 1,
            'unit' => 'pcs',
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
            'tier_prices' => [['min_qty' => 1, 'price' => 100]],
        ]);

        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 50]);

        $order = Order::query()->create([
            'company_id' => $company->getKey(),
            'order_number' => $orderNumber,
            'customer_id' => $buyer->getKey(),
            'reseller_customer_id' => $reseller->getKey(),
            'customer_name' => $buyer->name,
            'order_date' => $date,
            'subtotal' => $total,
            'discount' => 0,
            'vat' => 0,
            'shipping_fee' => 0,
            'total_amount' => $total,
            'paid_amount' => 0,
            'due_amount' => $total,
            'status' => $status,
            'delivery_status' => $delivery,
            'source' => Order::SOURCE_STOREFRONT,
        ]);

        OrderItem::query()->create([
            'company_id' => $company->getKey(),
            'order_id' => $order->getKey(),
            'product_id' => $product->getKey(),
            'quantity' => 1,
            'unit_price' => $total,
            'unit_cost' => 100,
            'reseller_base_price' => 100,
            'subtotal' => $total,
        ]);

        for ($i = 0; $i < $extraLines; $i++) {
            OrderItem::query()->create([
                'company_id' => $company->getKey(),
                'order_id' => $order->getKey(),
                'product_id' => $product->getKey(),
                'quantity' => 1,
                'unit_price' => 0,
                'unit_cost' => 100,
                'reseller_base_price' => 100,
                'subtotal' => 0,
            ]);
        }

        $order->save();

        $row = ResellerCommission::query()->where('order_id', $order->getKey())->first();

        if ($row) {
            $row->forceFill([
                'amount' => $commission,
                'payable_at' => $row->status === ResellerCommission::STATUS_PAYABLE ? $date : null,
            ])->save();
        }

        return $order->fresh();
    }
}
