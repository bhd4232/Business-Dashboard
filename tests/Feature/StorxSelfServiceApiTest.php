<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\ResellerBalanceVoucher;
use App\Models\ResellerPayoutAccount;
use App\Models\StorefrontCustomerToken;
use App\Services\ResellerStaffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * The StorX panel's own-account endpoints (docs/api/reseller-api.md "Own account"): profile and password, saved
 * payout accounts, vouchers and the statement file. Each refuses another reseller's records.
 */
class StorxSelfServiceApiTest extends TestCase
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

    public function test_the_profile_is_shown_and_changed_but_never_the_phone(): void
    {
        $token = $this->token($this->leader);
        $this->send('GET', 'profile', [], $token)->assertOk()->assertJsonPath('data.phone', '01711000001')->assertJsonPath('data.sms', true);

        $this->send('PATCH', 'profile', ['name' => 'Lima Akter', 'business_name' => 'Lima Gadget', 'email' => 'lima@example.test', 'sms' => false, 'phone' => '01999999999'], $token)
            ->assertOk()->assertJsonPath('data.name', 'Lima Akter')->assertJsonPath('data.sms', false)->assertJsonPath('data.phone', '01711000001');
        $this->assertTrue((bool) $this->leader->fresh()->reseller_sms_off);

        // An address another login account has is refused, as on the portal's Profile page.
        $this->send('PATCH', 'profile', ['name' => 'Mitu', 'email' => 'lima@example.test', 'sms' => true], $this->token($this->member))
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->send('PATCH', 'profile', ['name' => 'Mitu', 'email' => 'not-an-address', 'sms' => true], $this->token($this->member))
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_staff_cannot_open_the_owners_profile_or_money_but_can_change_their_own_password(): void
    {
        $staff = app(ResellerStaffService::class)->add($this->leader, ['name' => 'Helper', 'phone' => '01755000001', 'email' => null, 'password' => 'helper-password']);
        $login = $staff->staff;
        $token = $this->token($login);

        foreach (['profile', 'payout-accounts', 'vouchers', 'statement/file?format=csv'] as $path) {
            $this->send('GET', $path, [], $token)->assertForbidden();
        }

        $this->send('POST', 'password', ['current_password' => 'helper-password', 'password' => 'a-new-helper-password'], $token)->assertOk();
        $this->assertTrue(Hash::check('a-new-helper-password', $login->fresh()->password));
        $this->assertTrue(Hash::check('secret-password', $this->leader->fresh()->password));
    }

    public function test_a_password_change_needs_the_current_one_and_keeps_only_this_device_signed_in(): void
    {
        $here = $this->token($this->leader);
        $elsewhere = $this->token($this->leader);

        $this->send('POST', 'password', ['current_password' => 'wrong', 'password' => 'a-new-password'], $here)->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->send('POST', 'password', ['current_password' => 'secret-password', 'password' => 'short'], $here)->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertTrue(Hash::check('secret-password', $this->leader->fresh()->password));

        $this->send('POST', 'password', ['current_password' => 'secret-password', 'password' => 'a-new-password'], $here)->assertOk();
        $this->assertTrue(Hash::check('a-new-password', $this->leader->fresh()->password));
        $this->send('GET', 'me', [], $here)->assertOk();
        $this->send('GET', 'me', [], $elsewhere)->assertUnauthorized();
    }

    public function test_wrong_current_passwords_are_locked_after_five(): void
    {
        $token = $this->token($this->leader);

        foreach (range(1, 5) as $try) {
            $this->send('POST', 'password', ['current_password' => 'wrong-'.$try, 'password' => 'a-new-password'], $token)->assertStatus(422);
        }

        $this->send('POST', 'password', ['current_password' => 'secret-password', 'password' => 'a-new-password'], $token)
            ->assertStatus(422)->assertJsonPath('errors.current_password.0', 'Too many attempts. Please try again later.');
        $this->assertTrue(Hash::check('secret-password', $this->leader->fresh()->password));
    }

    public function test_payout_accounts_are_saved_masked_and_only_the_owners_can_be_changed(): void
    {
        $token = $this->token($this->leader);
        $first = $this->send('POST', 'payout-accounts', ['method' => 'bkash', 'account_details' => '01711223344', 'label' => 'Personal'], $token)
            ->assertCreated()->assertJsonPath('data.is_default', true)->json('data.id');
        $this->assertStringNotContainsString('01711223344', $this->send('GET', 'payout-accounts', [], $token)->getContent());

        $second = $this->send('POST', 'payout-accounts', ['method' => 'nagad', 'account_details' => '01811223344', 'is_default' => true], $token)->json('data.id');
        $this->assertFalse((bool) ResellerPayoutAccount::query()->find($first)->is_default);

        $this->send('POST', 'payout-accounts/'.$first.'/default', [], $token)->assertOk()->assertJsonPath('data.is_default', true);
        $this->assertFalse((bool) ResellerPayoutAccount::query()->find($second)->is_default);
        $this->send('PATCH', 'payout-accounts/'.$second, ['method' => 'rocket', 'account_details' => '01911223344'], $token)->assertOk()->assertJsonPath('data.method', 'rocket');

        // Another reseller's account cannot be read, changed, made default or removed.
        $other = $this->token($this->member);
        $this->assertSame([], $this->send('GET', 'payout-accounts', [], $other)->json('data'));
        $this->send('PATCH', 'payout-accounts/'.$first, ['method' => 'bkash', 'account_details' => '01700000000'], $other)->assertNotFound();
        $this->send('POST', 'payout-accounts/'.$first.'/default', [], $other)->assertNotFound();
        $this->send('DELETE', 'payout-accounts/'.$first, [], $other)->assertNotFound();
        $this->assertSame('01711223344', ResellerPayoutAccount::query()->find($first)->account_details);

        $this->send('DELETE', 'payout-accounts/'.$first, [], $token)->assertOk();
        $this->assertNull(ResellerPayoutAccount::query()->find($first));
    }

    public function test_vouchers_and_their_pdf_are_the_resellers_own(): void
    {
        $voucher = $this->voucherFor($this->leader);
        $token = $this->token($this->leader);

        $this->send('GET', 'vouchers', [], $token)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', $voucher->voucher_number);
        $pdf = $this->send('GET', 'vouchers/'.$voucher->getKey().'/pdf', [], $token)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $other = $this->token($this->member);
        $this->send('GET', 'vouchers', [], $other)->assertOk()->assertJsonCount(0, 'data');
        $this->send('GET', 'vouchers/'.$voucher->getKey().'/pdf', [], $other)->assertNotFound();
    }

    public function test_the_statement_downloads_as_csv_or_pdf_with_the_resellers_lines_only(): void
    {
        $this->topUp($this->leader, 1500);
        $this->topUp($this->member, 777);
        $token = $this->token($this->leader);

        $csv = $this->send('GET', 'statement/file?format=csv', [], $token)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('1500.00', $csv);
        $this->assertStringNotContainsString('777.00', $csv);

        $this->assertStringStartsWith('%PDF', $this->send('GET', 'statement/file?format=pdf&part=deposit', [], $token)->assertOk()->getContent());
        $this->send('GET', 'statement/file?format=xls', [], $token)->assertStatus(422);
        $this->send('GET', 'statement/file?format=csv&from=yesterday', [], $token)->assertStatus(422);
    }

    protected function voucherFor(Customer $reseller): ResellerBalanceVoucher
    {
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        $this->topUp($reseller, 2000);
        $this->send('POST', 'orders', [
            'method' => 'zero', 'name' => 'Buyer', 'phone' => '01722000009', 'address' => 'House 1, Mirpur, Dhaka',
            'items' => [['product_id' => $fan->getKey(), 'quantity' => 1, 'price' => 900]], 'payment_method_id' => 'balance',
        ], $this->token($reseller), (string) Str::uuid())->assertCreated();

        return ResellerBalanceVoucher::query()->where('customer_id', $reseller->getKey())->sole();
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
