<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\Crm\LeadConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The customer's side of a website quotation request: the quotation staff priced for it is shown on
 * GET /account/quote-requests, the customer accepts it with POST /account/quote-requests/{reference}/accept,
 * and once staff made an order from it the request shows where that order is.
 */
class StorefrontApiQuoteAcceptTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected string $apiToken;

    protected string $customerToken;

    protected Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->company, $this->apiToken] = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);

        $this->customerToken = $this->customerToken('Rahim', '01711111111');
        $this->lead = $this->sendRequest($this->customerToken);
    }

    // ------------------------------------------------ what the customer sees

    public function test_a_request_with_no_quotation_shows_none_and_nothing_to_accept(): void
    {
        $row = $this->requests($this->customerToken)->assertOk()->json('data.0');

        $this->assertNull($row['quotation']);
        $this->assertNull($row['tracking']);

        $this->accept($this->lead->reference)->assertStatus(409)->assertJsonPath('error', 'no_quotation');
    }

    public function test_a_draft_quotation_is_not_shown_and_cannot_be_accepted(): void
    {
        $this->quotation('draft');

        $this->assertNull($this->requests($this->customerToken)->json('data.0.quotation'));
        $this->accept($this->lead->reference)->assertStatus(409)->assertJsonPath('error', 'no_quotation');
        $this->assertSame('draft', Quotation::query()->sole()->status);
    }

    public function test_a_sent_quotation_is_shown_with_its_lines_totals_and_validity(): void
    {
        $quotation = $this->quotation('sent', today()->addDays(5));

        $shown = $this->requests($this->customerToken)->assertOk()->json('data.0.quotation');

        $this->assertSame($quotation->quotation_number, $shown['number']);
        $this->assertSame('sent', $shown['status']);
        $this->assertSame(today()->addDays(5)->toDateString(), $shown['valid_until']);
        $this->assertFalse($shown['is_expired']);
        $this->assertTrue($shown['can_accept']);
        // JSON drops the ".0" of a whole amount, so compare the values, not the PHP types.
        $this->assertEquals(50, $shown['discount']);
        $this->assertEquals(9950, $shown['total']);
        $this->assertCount(2, $shown['items']);
        $this->assertSame(['Jinko 620W Panel', 'Growatt 10kW Inverter'], array_column($shown['items'], 'name'));
        $this->assertEquals(
            ['name' => 'Jinko 620W Panel', 'variant_label' => null, 'quantity' => 10, 'unit_price' => 500, 'subtotal' => 5000],
            $shown['items'][0],
        );
    }

    public function test_the_view_link_is_the_signed_page_staff_share_and_opens_for_a_sent_quotation(): void
    {
        $this->quotation('sent');

        $url = (string) $this->requests($this->customerToken)->json('data.0.quotation.view_url');

        $this->assertStringContainsString('signature=', $url);
        $this->get($url)->assertOk();
        // The same link without its signature is refused.
        $this->get(strtok($url, '?'))->assertForbidden();
    }

    public function test_a_closed_quotation_has_no_view_link_and_no_accept_button(): void
    {
        $this->quotation('rejected');

        $shown = $this->requests($this->customerToken)->json('data.0.quotation');

        $this->assertSame('rejected', $shown['status']);
        $this->assertNull($shown['view_url']);
        $this->assertFalse($shown['can_accept']);
    }

    public function test_the_newest_shared_quotation_is_the_one_shown(): void
    {
        $this->quotation('rejected');
        $newest = $this->quotation('sent');
        $this->quotation('draft');

        $this->assertSame($newest->quotation_number, $this->requests($this->customerToken)->json('data.0.quotation.number'));
    }

    public function test_a_sent_quotation_past_its_valid_until_day_shows_as_expired_even_before_the_nightly_command(): void
    {
        $this->quotation('sent', today()->subDay());

        $shown = $this->requests($this->customerToken)->json('data.0.quotation');

        $this->assertSame('sent', $shown['status']);
        $this->assertTrue($shown['is_expired']);
        $this->assertFalse($shown['can_accept']);
    }

    public function test_the_validity_day_itself_still_counts_as_valid(): void
    {
        $this->quotation('sent', today());

        $this->assertTrue($this->requests($this->customerToken)->json('data.0.quotation.can_accept'));
    }

    public function test_a_quotation_without_a_date_never_runs_out(): void
    {
        $this->quotation('sent', null);

        $shown = $this->requests($this->customerToken)->json('data.0.quotation');

        $this->assertNull($shown['valid_until']);
        $this->assertTrue($shown['can_accept']);
    }

    public function test_a_quotation_in_trash_is_not_shown(): void
    {
        $this->quotation('sent')->delete();

        $this->assertNull($this->requests($this->customerToken)->json('data.0.quotation'));
        $this->accept($this->lead->reference)->assertStatus(409)->assertJsonPath('error', 'no_quotation');
    }

    // ------------------------------------------------------------ accepting

    public function test_accepting_marks_the_quotation_accepted_and_writes_a_line_in_the_timeline(): void
    {
        $quotation = $this->quotation('sent', today()->addDays(3));

        $response = $this->accept($this->lead->reference)->assertOk();

        $this->assertSame('accepted', $quotation->fresh()->status);
        $response->assertJsonPath('data.reference', $this->lead->reference)
            ->assertJsonPath('data.quotation.status', 'accepted')
            ->assertJsonPath('data.quotation.can_accept', false);
        // An accepted quotation can still be opened by the customer.
        $this->assertNotNull($response->json('data.quotation.view_url'));

        $line = LeadActivity::query()->where('lead_id', $this->lead->getKey())->sole();
        $this->assertSame('note', $line->type);
        $this->assertNull($line->user_id, 'a customer is not a staff user');
        $this->assertStringContainsString($quotation->quotation_number, (string) $line->note);
        $this->assertStringContainsString('customer', (string) $line->note);
    }

    public function test_accepting_does_not_make_the_lead_won_by_itself(): void
    {
        $this->lead->update(['status' => 'quoted']);
        $this->quotation('sent');

        $this->accept($this->lead->reference)->assertOk();

        $this->assertSame('quoted', $this->lead->fresh()->status, 'staff turn the accepted quotation into an order, which wins the lead');
    }

    public function test_accepting_twice_answers_the_same_and_changes_nothing_more(): void
    {
        $this->quotation('sent');
        $manager = $this->staff('manager');

        $this->accept($this->lead->reference)->assertOk();
        $second = $this->accept($this->lead->reference)->assertOk();

        $second->assertJsonPath('data.quotation.status', 'accepted');
        $this->assertSame(1, LeadActivity::query()->where('lead_id', $this->lead->getKey())->count());
        $this->assertSame(1, $manager->fresh()->notifications()->count());
    }

    public function test_an_expired_quotation_cannot_be_accepted(): void
    {
        $quotation = $this->quotation('sent', today()->subDays(2));

        $this->accept($this->lead->reference)->assertStatus(409)->assertJsonPath('error', 'quotation_expired');

        $this->assertSame('sent', $quotation->fresh()->status);
        $this->assertSame(0, LeadActivity::query()->count());
    }

    public function test_a_quotation_staff_already_rejected_or_marked_expired_cannot_be_accepted(): void
    {
        foreach (['rejected', 'expired'] as $status) {
            Quotation::query()->delete();
            $quotation = $this->quotation($status);

            $this->accept($this->lead->reference)->assertStatus(409)->assertJsonPath('error', 'quotation_closed');
            $this->assertSame($status, $quotation->fresh()->status);
        }
    }

    public function test_only_the_newest_shared_quotation_is_accepted(): void
    {
        $old = $this->quotation('sent');
        $new = $this->quotation('sent');

        $this->accept($this->lead->reference)->assertOk();

        $this->assertSame('accepted', $new->fresh()->status);
        $this->assertSame('sent', $old->fresh()->status);
    }

    public function test_staff_with_crm_rights_hear_of_it_in_the_bell_and_others_do_not(): void
    {
        $quotation = $this->quotation('sent');
        $manager = $this->staff('manager');
        $storekeeper = $this->staff('inventory_staff');

        $this->accept($this->lead->reference)->assertOk();

        $this->assertTrue($manager->fresh()->hasPermission('crm.manage'));
        $this->assertFalse($storekeeper->fresh()->hasPermission('crm.manage'));

        $this->assertSame(1, $manager->fresh()->notifications()->count());
        $this->assertSame(0, $storekeeper->fresh()->notifications()->count());

        $alert = $manager->fresh()->notifications()->first()->data;
        $this->assertSame('quotation.accepted', $alert['alert_kind'] ?? $alert['data']['alert_kind'] ?? null);
        $this->assertStringContainsString($quotation->quotation_number, json_encode($alert, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString((string) $this->lead->reference, json_encode($alert, JSON_UNESCAPED_UNICODE));
    }

    public function test_a_staff_member_of_another_company_is_not_told(): void
    {
        $this->quotation('sent');
        [$other] = $this->makeCompany('Retail Co', 'retail-co');
        $outsider = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $outsider->companies()->attach($other->getKey(), ['role' => 'manager', 'is_default' => true]);

        $this->accept($this->lead->reference)->assertOk();

        $this->assertSame(0, $outsider->fresh()->notifications()->count());
    }

    public function test_a_failure_while_telling_staff_never_undoes_the_acceptance(): void
    {
        $quotation = $this->quotation('sent');

        $this->mock(BusinessNotificationService::class, function ($mock): void {
            $mock->shouldReceive('notifyCompany')->once()->andThrow(new \RuntimeException('push is down'));
        });

        $this->accept($this->lead->reference)->assertOk()->assertJsonPath('data.quotation.status', 'accepted');

        $this->assertSame('accepted', $quotation->fresh()->status);
    }

    // --------------------------------------------------------- who may accept

    public function test_it_needs_a_live_customer_login(): void
    {
        $this->quotation('sent');

        $this->accept($this->lead->reference, customerToken: null)->assertUnauthorized();
        $this->accept($this->lead->reference, customerToken: 'not-a-real-token')->assertUnauthorized();

        $this->assertSame('sent', Quotation::query()->sole()->status);
    }

    public function test_another_customer_cannot_accept_my_quotation(): void
    {
        $quotation = $this->quotation('sent');
        $other = $this->customerToken('Karim', '01822222222');

        $this->accept($this->lead->reference, customerToken: $other)->assertNotFound()->assertJsonPath('error', 'request_not_found');

        $this->assertSame('sent', $quotation->fresh()->status);
    }

    public function test_a_request_sent_as_a_guest_cannot_be_accepted_from_an_account(): void
    {
        $guest = $this->sendRequest(null, ['name' => 'A guest']);
        $this->quotation('sent', lead: $guest);

        $this->accept($guest->reference)->assertNotFound();

        $this->assertSame('sent', Quotation::query()->sole()->status);
    }

    public function test_an_unknown_reference_is_not_found(): void
    {
        $this->accept('Q-2000-999999')->assertNotFound()->assertJsonPath('error', 'request_not_found');
    }

    public function test_a_request_in_trash_cannot_be_accepted(): void
    {
        $this->quotation('sent');
        $this->lead->delete();

        $this->accept($this->lead->reference)->assertNotFound();
    }

    public function test_the_list_does_not_leak_another_customers_quotation(): void
    {
        $this->quotation('sent');
        $other = $this->customerToken('Karim', '01822222222');

        $this->assertSame([], $this->requests($other)->assertOk()->json('data'));
    }

    public function test_another_companys_customer_and_reference_do_not_match(): void
    {
        $this->quotation('sent');
        [$other, $otherToken] = $this->makeCompany('Retail Co', 'retail-co');
        $stranger = $this->customerToken('Salma', '01933333333', apiToken: $otherToken, company: $other);

        $this->accept($this->lead->reference, customerToken: $stranger, apiToken: $otherToken, company: $other)->assertNotFound();

        $this->assertSame('sent', Quotation::query()->withoutGlobalScopes()->sole()->status);
    }

    // ----------------------------------------------------------- order tracking

    public function test_the_request_shows_where_the_order_made_from_its_quotation_is(): void
    {
        $quotation = $this->quotation('sent');
        $this->accept($this->lead->reference)->assertOk();

        $this->assertNull($this->requests($this->customerToken)->json('data.0.tracking'), 'no order yet');

        $order = app(LeadConversionService::class)->convertQuotationToOrder($quotation->fresh());
        $order->update(['status' => 'confirmed', 'delivery_status' => CourierBooking::STATUS_IN_TRANSIT]);

        $provider = CourierProvider::query()->create(['name' => 'Manual Courier', 'driver' => CourierProvider::DRIVER_MANUAL, 'is_active' => true]);
        CourierBooking::query()->create([
            'courier_provider_id' => $provider->getKey(),
            'order_id' => $order->getKey(),
            'tracking_id' => 'TRK-778899',
            'recipient_name' => 'Rahim',
            'status' => CourierBooking::STATUS_IN_TRANSIT,
        ]);

        $tracking = $this->requests($this->customerToken)->assertOk()->json('data.0.tracking');

        $this->assertSame($order->order_number, $tracking['order_number']);
        $this->assertSame('shipping', $tracking['stage']);
        $this->assertSame('Shipping', $tracking['stage_label']);
        $this->assertSame(CourierBooking::STATUS_IN_TRANSIT, $tracking['delivery_status']);
        $this->assertSame('TRK-778899', $tracking['courier']['tracking_id']);
        $this->assertSame('won', $this->lead->fresh()->status, 'making the order is what wins the lead');
    }

    public function test_an_order_before_any_courier_booking_has_no_courier_and_its_own_stage(): void
    {
        $quotation = $this->quotation('sent');
        $this->accept($this->lead->reference)->assertOk();

        $order = app(LeadConversionService::class)->convertQuotationToOrder($quotation->fresh());
        $order->update(['status' => 'processing']);

        $tracking = $this->requests($this->customerToken)->json('data.0.tracking');

        $this->assertSame('processing', $tracking['stage']);
        $this->assertSame('Processing', $tracking['stage_label']);
        $this->assertSame(CourierBooking::STATUS_NOT_BOOKED, $tracking['delivery_status']);
        $this->assertNull($tracking['courier']);
    }

    public function test_the_tracking_view_keeps_the_orders_money_and_customer_details_to_itself(): void
    {
        $quotation = $this->quotation('sent');
        $this->accept($this->lead->reference)->assertOk();
        app(LeadConversionService::class)->convertQuotationToOrder($quotation->fresh());

        $tracking = $this->requests($this->customerToken)->json('data.0.tracking');

        foreach (['customer', 'items', 'total_amount', 'due_amount', 'paid_amount', 'token', 'note'] as $private) {
            $this->assertArrayNotHasKey($private, $tracking);
        }
    }

    // ---------------------------------------------------------------- helpers

    /**
     * A quotation for the request with two lines (10 × 500 and 1 × 5 000, less 50 of discount = 9 950).
     */
    protected function quotation(string $status, \DateTimeInterface|string|null|false $validUntil = false, ?Lead $lead = null): Quotation
    {
        $lead ??= $this->lead;

        $quotation = Quotation::query()->create([
            'lead_id' => $lead->getKey(),
            'status' => $status,
            'discount_amount' => 50,
            'valid_until' => $validUntil === false ? today()->addDays(7) : $validUntil,
        ]);

        $panel = Product::query()->where('name', 'Jinko 620W Panel')->first() ?? $this->product('Jinko 620W Panel', 'JKM620', 500);
        $inverter = Product::query()->where('name', 'Growatt 10kW Inverter')->first() ?? $this->product('Growatt 10kW Inverter', 'GRW10', 5000);

        QuotationItem::query()->create(['quotation_id' => $quotation->getKey(), 'product_id' => $panel->getKey(), 'quantity' => 10, 'unit_price' => 500]);
        QuotationItem::query()->create(['quotation_id' => $quotation->getKey(), 'product_id' => $inverter->getKey(), 'quantity' => 1, 'unit_price' => 5000]);

        return $quotation->fresh();
    }

    protected function accept(string $reference, ?string $customerToken = '', ?string $apiToken = null, ?Company $company = null): TestResponse
    {
        $customerToken = $customerToken === '' ? $this->customerToken : $customerToken;
        $headers = ['Authorization' => 'Bearer '.($apiToken ?? $this->apiToken)];

        if ($customerToken !== null) {
            $headers['X-Customer-Token'] = $customerToken;
        }

        $response = $this->postJson('/api/v1/storefront/account/quote-requests/'.$reference.'/accept', [], $headers);
        app(CompanyContext::class)->set($company ?? $this->company);

        return $response;
    }

    protected function requests(string $customerToken): TestResponse
    {
        $response = $this->getJson('/api/v1/storefront/account/quote-requests', [
            'Authorization' => 'Bearer '.$this->apiToken,
            'X-Customer-Token' => $customerToken,
        ]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    /** A quotation request through the public API (a guest when there is no token); the lead it made. */
    protected function sendRequest(?string $customerToken, array $overrides = []): Lead
    {
        $headers = ['Authorization' => 'Bearer '.$this->apiToken];

        if ($customerToken !== null) {
            $headers['X-Customer-Token'] = $customerToken;
        }

        $response = $this->postJson('/api/v1/storefront/quote-requests', array_merge(['name' => 'Rahim', 'phone' => '01712345678'], $overrides), $headers)->assertCreated();
        app(CompanyContext::class)->set($this->company);

        return Lead::query()->where('reference', $response->json('data.reference'))->sole();
    }

    protected function customerToken(string $name, string $phone, ?string $apiToken = null, ?Company $company = null): string
    {
        $response = $this->postJson('/api/v1/storefront/account/register', [
            'name' => $name, 'phone' => $phone, 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
        ], ['Authorization' => 'Bearer '.($apiToken ?? $this->apiToken)])->assertCreated();
        app(CompanyContext::class)->set($company ?? $this->company);

        return (string) $response->json('data.token');
    }

    protected function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->attach($this->company->getKey(), ['role' => $role, 'is_default' => true]);

        return $user;
    }

    protected function product(string $name, string $sku, float $price): Product
    {
        $product = Product::query()->create([
            'name' => $name,
            'sku' => $sku,
            'price' => $price,
            'sale_price' => $price,
            'cost_price' => $price * 0.6,
            'stock' => 20,
            'unit' => 'pcs',
            'weight_kg' => 1,
            'reorder_level' => 1,
            'vat_rate' => 0,
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);

        // Stock is what the movements add up to; an order made from the quotation needs it.
        StockMovement::query()->create([
            'product_id' => $product->getKey(),
            'type' => 'opening',
            'quantity' => 20,
            'reference_type' => Product::class,
            'reference_id' => $product->getKey(),
            'note' => 'Quote accept test stock',
        ]);

        return $product;
    }

    /** @return array{0: Company, 1: string} */
    protected function makeCompany(string $name, string $slug): array
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'domain' => $slug.'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'customer_accounts_enabled' => true,
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $token];
    }
}
