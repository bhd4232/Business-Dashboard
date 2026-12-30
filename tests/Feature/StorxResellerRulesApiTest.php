<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerBalanceVoucher;
use App\Models\StorefrontCustomerToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * The reseller rules of ERP main that the StorX panel API follows (docs/api/reseller-api.md): the terms tick, a team
 * leader's code (only while the program is on), a turned-down applicant who sees the reason and applies again, a team
 * member's price, and a zero-condition order paid from the balance.
 */
class StorxResellerRulesApiTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildTeam();
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
    }

    public function test_applying_needs_the_terms_tick(): void
    {
        $this->apply('01911112222', ['terms' => false])->assertStatus(422)->assertJsonValidationErrors('terms');
        $this->assertNull(Customer::query()->where('phone', '01911112222')->first());

        $this->apply('01911112222')->assertCreated()->assertJsonPath('data.status', 'pending');
    }

    public function test_the_terms_come_from_the_erp_and_the_team_part_only_with_a_leaders_code(): void
    {
        $plain = $this->send('GET', 'apply/terms')->assertOk()->assertJsonPath('data.team_program', true)->assertJsonPath('data.team', null);
        $this->assertNotEmpty($plain->json('data.reseller.0.title'));

        $this->send('GET', 'apply/terms?code=nobody')->assertJsonPath('data.code_found', false)->assertJsonPath('data.team', null);
        $withCode = $this->send('GET', 'apply/terms?code=lima-shop')->assertJsonPath('data.code_found', true);
        $this->assertNotEmpty($withCode->json('data.team'));
        // The leader is never named to the applicant, and nothing about money is said beyond the terms.
        $this->assertStringNotContainsString('Leader Lima', $withCode->getContent());
    }

    public function test_a_leaders_code_joins_that_team_and_a_wrong_one_is_said_at_once(): void
    {
        $this->apply('01911112222', ['referral_code' => 'not-a-code'])->assertStatus(422)->assertJsonValidationErrors('referral_code');
        $this->apply('01911112222', ['referral_code' => 'lima-shop'])->assertCreated();

        $this->assertSame($this->leader->getKey(), Customer::query()->where('phone', '01911112222')->value('referred_by_customer_id'));
    }

    public function test_with_the_program_off_a_code_is_ignored_and_no_team_is_offered(): void
    {
        $this->settings(['reseller_team_enabled' => false]);

        $this->send('GET', 'apply/terms?code=lima-shop')->assertJsonPath('data.team_program', false)->assertJsonPath('data.team', null);
        $this->apply('01911112222', ['referral_code' => 'lima-shop'])->assertCreated();
        $this->assertNull(Customer::query()->where('phone', '01911112222')->value('referred_by_customer_id'));
    }

    public function test_a_turned_down_applicant_sees_why_and_applies_again(): void
    {
        $rejected = $this->makeReseller('Turned Down', '01733000001', ['reseller_status' => 'rejected', 'reseller_rejection_reason' => 'No Facebook page yet']);

        $this->send('POST', 'login', ['identifier' => '01733000001', 'password' => 'wrong'])->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');
        $this->send('POST', 'login', ['identifier' => '01733000001', 'password' => 'secret-password'])
            ->assertForbidden()->assertJsonPath('error', 'application_rejected')->assertJsonPath('reason', 'No Facebook page yet');

        $again = ['identifier' => '01733000001', 'business_name' => 'New Shop', 'note' => 'Page made'];
        $this->send('POST', 'apply/again', $again + ['password' => 'wrong'])->assertStatus(422)->assertJsonPath('error', 'invalid_credentials');
        $this->assertSame('rejected', $rejected->fresh()->reseller_status);

        $this->send('POST', 'apply/again', $again + ['password' => 'secret-password'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame(['pending', 'New Shop', null], [$rejected->fresh()->reseller_status, $rejected->fresh()->business_name, $rejected->fresh()->reseller_rejection_reason]);

        // Only a turned-down applicant applies again here: an approved reseller or a pending one is not moved.
        $this->send('POST', 'apply/again', $again + ['password' => 'secret-password'])->assertStatus(422);
        $this->send('POST', 'apply/again', ['identifier' => '01711000001', 'password' => 'secret-password', 'business_name' => 'X'])->assertStatus(422);
        $this->assertSame('approved', $this->leader->fresh()->reseller_status);
    }

    public function test_a_switched_off_reseller_does_not_switch_back_on_by_applying(): void
    {
        $this->makeReseller('Off Person', '01733000002', ['is_active' => false]);
        $this->apply('01733000002')->assertStatus(422)->assertJsonPath('error', 'verification_unavailable');
        $this->assertFalse((bool) Customer::query()->where('phone', '01733000002')->value('is_active'));
    }

    public function test_a_team_member_sees_the_team_price_and_never_the_leaders(): void
    {
        $this->product('Fan', wholesale: 500, price: 900);

        $member = $this->send('GET', 'products', [], $this->token($this->member))->assertOk();
        $leader = $this->send('GET', 'products', [], $this->token($this->leader))->assertOk();

        // 10% on top for the member: 550. The leader buys at the company's 500, which the member never sees.
        $this->assertEquals(550, $member->json('data.0.cost'));
        $this->assertEquals(500, $leader->json('data.0.cost'));
        $this->assertStringNotContainsString('"cost":500', $member->getContent());
        $this->assertEquals(550, $this->send('GET', 'order-options', [], $this->token($this->member))->json('data.products.0.cost'));
    }

    public function test_a_zero_condition_order_is_paid_from_the_balance_once(): void
    {
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        $this->topUp($this->leader, 2000);
        $token = $this->token($this->leader);
        $body = ['method' => 'zero', 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'House 1, Mirpur, Dhaka',
            'items' => [['product_id' => $fan->getKey(), 'quantity' => 1, 'price' => 900]], 'payment_method_id' => 'balance'];

        $this->assertTrue($this->send('POST', 'orders/quote', $body, $token)->json('data.balance_covers'));
        $key = (string) Str::uuid();
        $number = $this->send('POST', 'orders', $body, $token, $key)->assertCreated()->json('data.number');
        $this->send('POST', 'orders', $body, $token, $key)->assertOk()->assertJsonPath('data.number', $number);

        $this->assertSame(1, Order::query()->where('reseller_customer_id', $this->leader->getKey())->count());
        $this->assertSame(1, ResellerBalanceVoucher::query()->where('customer_id', $this->leader->getKey())->count());
    }

    /** @param  array<string, mixed>  $extra */
    protected function apply(string $phone, array $extra = []): TestResponse
    {
        return $this->send('POST', 'apply', $extra + ['name' => 'Karim Uddin', 'phone' => $phone, 'business_name' => 'Karim Traders', 'password' => 'a-strong-password', 'terms' => true], null, (string) Str::uuid());
    }

    protected function token(Customer $customer): string
    {
        return StorefrontCustomerToken::issue($customer)[1];
    }

    protected function send(string $method, string $path, array $body = [], ?string $token = null, ?string $key = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter([
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'Idempotency-Key' => $key, 'X-Locale' => 'en',
        ]));
    }
}
