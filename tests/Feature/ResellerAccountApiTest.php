<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\ResellerStaff;
use App\Models\StorefrontCustomerToken;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\CustomerAccountService;
use App\Services\ResellerPasswordResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Applying and "forgot password" on /api/v1/reseller/* (docs/api/reseller-api.md). */
class ResellerAccountApiTest extends TestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'a-strong-password';

    protected Company $company;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['sms.example.test/*' => Http::response('OK')]);
        $this->company = Company::query()->create([
            'name' => 'Join Co', 'slug' => 'join-co', 'domain' => 'join-co.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'JNC', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'notification_credentials' => [
                'sms_api_url' => 'http://sms.example.test/send?key={api_key}&to={phone}&msg={message}&from={sender_id}',
                'sms_api_key' => 'key', 'sms_sender_id' => 'JOIN',
            ],
        ]);
        app(CompanyContext::class)->set($this->company);
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
    }

    public function test_a_new_number_applies_without_a_code_and_a_repeat_makes_nothing_twice(): void
    {
        $key = (string) Str::uuid();
        $this->apply('+880 1911-112222', key: $key)->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->apply('01911112222', key: $key)->assertOk()->assertJsonPath('data.status', 'pending');

        $customer = Customer::query()->sole();
        $this->assertSame(['01911112222', 'pending', 'Karim Traders'], [$customer->phone, $customer->reseller_status, $customer->business_name]);
        $this->assertTrue(Hash::check(self::PASSWORD, $customer->password));
        Http::assertNothingSent();
        $this->send('login', ['identifier' => '01911112222', 'password' => self::PASSWORD])->assertForbidden()->assertJsonPath('error', 'application_pending');
    }

    public function test_the_form_is_checked_in_the_readers_language(): void
    {
        $this->send('apply', ['phone' => '123', 'password' => 'short'], (string) Str::uuid(), 'bn')
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'business_name', 'phone', 'password'])
            ->assertJsonPath('errors.phone.0', 'সঠিক ফোন নম্বর লিখুন।');
        $this->apply('01911112222', key: 'x')->assertStatus(422)->assertJsonPath('error', 'idempotency_key_required');
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_a_customers_number_is_not_touched_until_the_right_code_comes(): void
    {
        $approved = $this->customer('01822222222', 'approved');
        $token = StorefrontCustomerToken::issue($approved)[1];

        $this->apply('01822222222')->assertStatus(202)->assertJsonPath('data.status', 'code_sent')->assertJsonPath('data.expires_in_minutes', 3);
        $code = $this->lastCode();
        $this->apply('01822222222', $this->wrong($code))->assertStatus(422)->assertJsonPath('error', 'code_invalid');
        $this->assertTrue(Hash::check('old-password', $approved->fresh()->password));
        $this->assertSame('Old Shop', $approved->fresh()->business_name);

        // The number's owner stays an approved reseller, with the new password; earlier logins end.
        $this->apply('01822222222', $code)->assertCreated()->assertJsonPath('data.status', 'approved');
        $this->assertTrue(Hash::check(self::PASSWORD, $approved->fresh()->password));
        $this->assertNull(StorefrontCustomerToken::findLive($token));
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_applying_does_not_switch_a_switched_off_reseller_back_on(): void
    {
        $reseller = $this->customer('01811111111', 'approved');
        $reseller->forceFill(['is_active' => false])->save();
        $this->apply('01811111111')->assertStatus(202);

        $this->apply('01811111111', $this->lastCode())->assertStatus(422)->assertJsonValidationErrors('phone');

        $this->assertFalse((bool) $reseller->fresh()->is_active);
        $this->assertTrue(Hash::check('old-password', $reseller->fresh()->password));
    }

    public function test_a_customers_number_cannot_apply_without_an_sms_gateway(): void
    {
        $this->company->storefrontSetting->update(['notification_credentials' => []]);
        $this->customer('01822222222');

        $this->apply('01822222222')->assertStatus(422)->assertJsonPath('error', 'verification_unavailable');
        $this->send('password/forgot', ['phone' => '01822222222'])->assertStatus(422)->assertJsonPath('error', 'sms_unavailable');
        $this->apply('01911112222')->assertCreated();
    }

    public function test_a_forgotten_password_is_reset_with_a_code_and_ends_other_logins(): void
    {
        $reseller = $this->customer('01822222222', 'approved');
        $old = StorefrontCustomerToken::issue($reseller)[1];

        $this->send('password/forgot', ['phone' => '+8801822222222'])->assertStatus(202)->assertJsonPath('data.expires_in_minutes', 3);
        $code = $this->lastCode();
        // Asking again within a minute sends nothing, and the first code still works.
        $this->send('password/forgot', ['phone' => '01822222222'])->assertStatus(202);
        Http::assertSentCount(1);

        $this->reset('01822222222', $this->wrong($code))->assertStatus(422)->assertJsonPath('error', 'code_invalid');
        $token = $this->reset('01822222222', $code)->assertOk()->json('data.token');

        $this->assertNull(StorefrontCustomerToken::findLive($old));
        $this->assertNotNull(StorefrontCustomerToken::findLive($token));
        $this->assertTrue(Hash::check(self::PASSWORD, $reseller->fresh()->password));
        $this->reset('01822222222', $code)->assertStatus(422);
    }

    public function test_a_waiting_applicant_gets_a_new_password_but_no_login_and_staff_get_in(): void
    {
        $this->customer('01822222222', 'pending');
        $this->send('password/forgot', ['phone' => '01822222222']);
        $this->reset('01822222222', $this->lastCode())->assertOk()->assertExactJson(['data' => ['status' => 'pending']]);

        $staff = $this->customer('01833333333');
        (new ResellerStaff)->forceFill([
            'company_id' => $this->company->getKey(), 'reseller_customer_id' => $this->customer('01844444444', 'approved')->getKey(), 'customer_id' => $staff->getKey(), 'is_active' => true,
        ])->save();
        $this->send('password/forgot', ['phone' => '01833333333']);
        $this->assertNotEmpty($this->reset('01833333333', $this->lastCode())->assertOk()->json('data.token'));
    }

    public function test_an_unregistered_number_is_told_so_and_guessing_stops_after_five(): void
    {
        $this->customer('01822222222', 'approved');
        $this->customer('01833333333');              // an ordinary customer
        $this->customer('01844444444', 'rejected');

        foreach (['01833333333', '01844444444', '01899999999'] as $phone) {
            $this->send('password/forgot', ['phone' => $phone])->assertStatus(422)->assertJsonPath('error', 'not_registered');
        }

        Http::assertSentCount(0);
        $this->send('password/forgot', ['phone' => '01822222222'])->assertStatus(202);
        Http::assertSentCount(1);

        $code = $this->wrong($this->lastCode());
        $tries = array_map(fn (): string => $this->reset('01822222222', $code, '10.0.0.'.random_int(1, 250))->json('error'), range(1, 6));
        $this->assertSame([...array_fill(0, 5, 'code_invalid'), 'too_many_attempts'], $tries);
    }

    public function test_numbers_cannot_be_tried_one_after_another(): void
    {
        foreach (range(1, 10) as $i) {
            $this->send('password/forgot', ['phone' => '0189999990'.($i % 10), 'client_ip' => '203.0.113.9'])->assertStatus(422);
        }

        $this->send('password/forgot', ['phone' => '01899999911', 'client_ip' => '203.0.113.9'])->assertStatus(429)->assertJsonPath('error', 'too_many_attempts');
        $this->send('password/forgot', ['phone' => '01899999911', 'client_ip' => '203.0.113.10'])->assertStatus(422)->assertJsonPath('error', 'not_registered');
    }

    public function test_other_ways_to_change_a_password_also_end_storx_logins(): void
    {
        $reseller = $this->customer('01822222222', 'approved');
        [$mine, $kept] = StorefrontCustomerToken::issue($reseller);
        $other = StorefrontCustomerToken::issue($reseller)[1];

        app(CustomerAccountService::class)->updatePassword($reseller, self::PASSWORD, $mine->getKey());
        $this->assertNotNull(StorefrontCustomerToken::findLive($kept));
        $this->assertNull(StorefrontCustomerToken::findLive($other));

        app(ResellerPasswordResetService::class)->setPassword($reseller, 'staff-chose-this');
        $this->assertNull(StorefrontCustomerToken::findLive($kept));
    }

    public function test_nothing_answers_while_the_module_is_off_or_for_another_companys_customer(): void
    {
        $this->customer('01822222222', 'approved');
        $other = Company::query()->create([
            'name' => 'Else Co', 'slug' => 'else-co', 'domain' => 'else-co.example.test', 'domain_verified' => true, 'invoice_prefix' => 'ELS',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        [, $theirs] = CompanyApiKey::generate($other, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
        $mine = $this->key;
        $this->key = $theirs;
        // Their company has no such customer: a new application there, and ours is untouched.
        $this->apply('01822222222')->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->key = $mine;
        $this->assertSame(2, Customer::withoutGlobalScopes()->where('phone', '01822222222')->count());

        $this->company->update(['reseller_module_enabled' => false]);
        foreach (['login', 'apply', 'password/forgot', 'password/reset'] as $path) {
            $this->send($path, [])->assertForbidden()->assertJsonPath('error', 'reseller_module_disabled');
        }
    }

    protected function apply(string $phone, ?string $code = null, ?string $key = null): TestResponse
    {
        return $this->send('apply', [
            'name' => 'Karim Uddin', 'phone' => $phone, 'business_name' => 'Karim Traders', 'password' => self::PASSWORD, 'code' => $code, 'terms' => true,
        ], $key ?? (string) Str::uuid());
    }

    protected function reset(string $phone, string $code, string $ip = '10.0.1.1'): TestResponse
    {
        return $this->send('password/reset', ['phone' => $phone, 'code' => $code, 'password' => self::PASSWORD, 'client_ip' => $ip]);
    }

    protected function send(string $path, array $body, ?string $key = null, string $lang = 'en'): TestResponse
    {
        return $this->postJson('/api/v1/reseller/'.$path, $body, array_filter([
            'Authorization' => 'Bearer '.$this->key, 'Idempotency-Key' => $key, 'X-Locale' => $lang,
        ]));
    }

    protected function lastCode(): string
    {
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', urldecode((string) parse_url(Http::recorded()->last()[0]->url(), PHP_URL_QUERY)), $match));

        return $match[1];
    }

    protected function wrong(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    protected function customer(string $phone, ?string $status = null): Customer
    {
        $customer = new Customer(['name' => 'Person', 'phone' => $phone, 'is_active' => true, 'business_name' => 'Old Shop'] + ($status ? ['reseller_status' => $status] : []));
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('old-password')])->save();

        return $customer->fresh();
    }
}
