<?php

namespace Tests\Feature\Api;

use App\Ims\Onboarding\InviteService;
use App\Ims\Onboarding\OtpService;
use App\Ims\Settings\ImsSettings;
use App\Models\InvestorInvite;
use App\Models\InvestorPortalAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\Feature\Ims\ImsTestHelpers;
use Tests\TestCase;

/** Joining with an office invite link from the IMS app (docs/mobile-app/ARCHITECTURE.md C6). */
class MobileAppJoinInviteTest extends TestCase
{
    use ImsTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->imsCompany();
        ImsSettings::save($this->company, ['invite_registration_enabled' => true]);
    }

    private function token(string $contact = '01755666777'): string
    {
        $link = app(InviteService::class)->invite($this->company, $contact, 'Karim', $this->staff())['link'];

        return substr($link, strrpos($link, '/') + 1);
    }

    private function details(array $extra = []): array
    {
        return $extra + [
            'name' => 'Karim Uddin',
            'phone' => '01700000000',
            'date_of_birth' => '1985-01-01',
            'nid_number' => '9876543210',
            'password' => 'a-strong-password-1',
            'password_confirmation' => 'a-strong-password-1',
            'nominees' => [['name' => 'Brother', 'share_percent' => 100]],
        ];
    }

    public function test_the_link_shows_who_it_is_for_without_the_full_contact(): void
    {
        $token = $this->token();

        $this->postJson('/api/v1/app/join/info', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('company', $this->company->name)
            ->assertJsonPath('name', 'Karim')
            ->assertJsonPath('phone', '01755666777')
            ->assertJsonPath('contact_masked', '017•••••777');
    }

    public function test_a_wrong_used_or_switched_off_link_all_get_the_same_answer(): void
    {
        $token = $this->token();

        $this->postJson('/api/v1/app/join/info', ['token' => 'not-a-real-token'])->assertStatus(404)->assertJsonPath('error', 'invite_invalid');
        $this->postJson('/api/v1/app/join/info', [])->assertStatus(404)->assertJsonPath('error', 'invite_invalid');

        ImsSettings::save($this->company, ['invite_registration_enabled' => false]);
        $this->postJson('/api/v1/app/join/info', ['token' => $token])->assertStatus(404)->assertJsonPath('error', 'invite_invalid');

        ImsSettings::save($this->company, ['invite_registration_enabled' => true]);
        InvestorInvite::query()->withoutGlobalScopes()->update(['revoked_at' => now()]);
        $this->postJson('/api/v1/app/join/info', ['token' => $token])->assertStatus(404)->assertJsonPath('error', 'invite_invalid');
    }

    public function test_code_then_details_opens_the_account_and_signs_the_phone_in(): void
    {
        $token = $this->token();

        $this->mock(OtpService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('send')->once()->andReturnTrue();
            $mock->shouldReceive('verify')->once()->andReturnTrue();
        });

        $this->postJson('/api/v1/app/join/code/send', ['token' => $token])->assertOk();
        $proof = $this->postJson('/api/v1/app/join/code/verify', ['token' => $token, 'code' => '111111'])->assertOk()->json('proof');

        $response = $this->postJson('/api/v1/app/join/complete', ['token' => $token, 'proof' => $proof] + $this->details())->assertOk();

        $account = InvestorPortalAccount::query()->withoutGlobalScopes()->where('phone', '01755666777')->sole();
        $this->assertSame('Karim Uddin', $account->investor->name, 'the invited phone wins over the typed one');
        $this->assertSame('investor', $response->json('user.role'));
        $this->getJson('/api/v1/app/investor/home', ['Authorization' => 'Bearer '.$response->json('token')])->assertOk();

        // The link is used up.
        $this->postJson('/api/v1/app/join/info', ['token' => $token])->assertStatus(404);
    }

    public function test_details_are_refused_without_a_passed_code(): void
    {
        $token = $this->token();

        $this->postJson('/api/v1/app/join/complete', ['token' => $token, 'proof' => 'made-up'] + $this->details())
            ->assertStatus(422)->assertJsonPath('error', 'code_required');

        $this->assertSame(0, InvestorPortalAccount::query()->withoutGlobalScopes()->where('phone', '01755666777')->count());
    }

    public function test_a_wrong_code_gives_no_proof(): void
    {
        $token = $this->token();

        $this->mock(OtpService::class, fn (MockInterface $mock) => $mock->shouldReceive('verify')->andReturnFalse());

        $this->postJson('/api/v1/app/join/code/verify', ['token' => $token, 'code' => '000000'])
            ->assertStatus(422)->assertJsonPath('error', 'code_invalid');
    }

    public function test_a_proof_of_one_invite_does_not_open_another(): void
    {
        $first = $this->token('01755666777');
        $second = $this->token('01755666888');

        $this->mock(OtpService::class, fn (MockInterface $mock) => $mock->shouldReceive('verify')->andReturnTrue());
        $proof = $this->postJson('/api/v1/app/join/code/verify', ['token' => $first, 'code' => '111111'])->json('proof');

        $this->postJson('/api/v1/app/join/complete', ['token' => $second, 'proof' => $proof] + $this->details())
            ->assertStatus(422)->assertJsonPath('error', 'code_required');
    }

    public function test_a_weak_password_or_an_under_age_birth_date_is_refused(): void
    {
        $token = $this->token();

        $this->mock(OtpService::class, fn (MockInterface $mock) => $mock->shouldReceive('verify')->andReturnTrue());
        $proof = $this->postJson('/api/v1/app/join/code/verify', ['token' => $token, 'code' => '111111'])->json('proof');

        $this->postJson('/api/v1/app/join/complete', ['token' => $token, 'proof' => $proof] + $this->details(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/app/join/complete', ['token' => $token, 'proof' => $proof] + $this->details(['date_of_birth' => now()->subYears(10)->toDateString()]))
            ->assertStatus(422)->assertJsonValidationErrors('date_of_birth');
    }
}
