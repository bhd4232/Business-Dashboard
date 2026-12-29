<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\ResellerTeamApplication;
use App\Models\StorefrontCustomerToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * The portal's "Referral team" page in the StorX panel (docs/api/reseller-api.md "Referral team"): the leader sees
 * their own team only and never a member's phone or profit, everyone else sees their progress and applies by the
 * portal's rules, and while the program is off only a leader still sees it.
 */
class StorxReferralTeamApiTest extends TestCase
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

    public function test_a_leader_sees_their_code_members_and_share_and_nothing_private_of_a_member(): void
    {
        $fan = $this->product('Fan', wholesale: 500, price: 900);
        $order = $this->order($this->member, $fan, price: 900);

        $team = $this->send('GET', 'referral-team', $this->leader)->assertOk()
            ->assertJsonPath('data.stage', 'leader')->assertJsonPath('data.code', 'lima-shop')
            ->assertJsonPath('data.members.0.name', 'Member Mitu')->assertJsonPath('data.figures.members', 1)
            ->assertJsonPath('data.shares.data.0.order', $order->order_number)->json('data');
        $this->assertEqualsCanonicalizing(['name', 'store', 'status', 'joined_at', 'orders', 'purchases', 'share'], array_keys($team['members'][0]));
        $this->assertStringNotContainsString('01711000002', json_encode($team));
        $this->assertGreaterThan(0, $team['shares']['data'][0]['share']);

        // Another reseller: no team of anybody else's, only their own progress.
        $other = $this->makeReseller('Other Ovi', '01711000003');
        $this->send('GET', 'referral-team', $other)->assertOk()->assertJsonPath('data.stage', 'counting')
            ->assertJsonMissingPath('data.members')->assertJsonMissingPath('data.code')->assertJsonPath('data.member_of', null);
    }

    public function test_a_member_sees_their_progress_and_applies_by_the_portals_rules(): void
    {
        $this->send('GET', 'referral-team', $this->member)->assertOk()->assertJsonPath('data.stage', 'counting')
            ->assertJsonPath('data.member_of', 'Leader Lima Shop')->assertJsonPath('data.progress.required', 50)->assertJsonPath('data.rules', null);
        $this->send('POST', 'referral-team/apply', $this->member, ['accepted' => true, 'version' => 1])->assertStatus(422)->assertJsonValidationErrors('accepted');

        $this->settings(['reseller_team_min_delivered_orders' => 0]);
        $rules = $this->send('GET', 'referral-team', $this->member)->assertJsonPath('data.stage', 'ready')->json('data.rules');
        $this->assertNotEmpty($rules['text']);

        $this->send('POST', 'referral-team/apply', $this->member, ['accepted' => false, 'version' => $rules['version']])->assertStatus(422)->assertJsonValidationErrors('accepted');
        $this->send('POST', 'referral-team/apply', $this->member, ['accepted' => true, 'version' => $rules['version'] + 1])->assertStatus(422)->assertJsonValidationErrors('accepted');
        $this->send('POST', 'referral-team/apply', $this->member, ['accepted' => true, 'version' => $rules['version']])->assertCreated()->assertJsonPath('data.stage', 'pending');
        // A second tap: refused by the service, one application.
        $this->send('POST', 'referral-team/apply', $this->member, ['accepted' => true, 'version' => $rules['version']])->assertStatus(422);
        $this->assertSame(1, ResellerTeamApplication::query()->where('customer_id', $this->member->getKey())->count());
        $this->send('GET', 'referral-team', $this->member)->assertJsonPath('data.application.status', 'pending');
    }

    public function test_with_the_program_off_only_a_leader_still_sees_it_and_nobody_applies(): void
    {
        $this->settings(['reseller_team_enabled' => false, 'reseller_team_min_delivered_orders' => 0]);

        $this->send('GET', 'me', $this->member)->assertJsonPath('data.team', false);
        $this->send('GET', 'me', $this->leader)->assertJsonPath('data.team', true);
        $this->send('GET', 'referral-team', $this->member)->assertNotFound()->assertJsonPath('error', 'team_off');
        $this->send('POST', 'referral-team/apply', $this->member, ['accepted' => true, 'version' => 1])->assertNotFound();
        // The leader keeps their team and share, but no code to bring anyone in.
        $this->send('GET', 'referral-team', $this->leader)->assertOk()->assertJsonPath('data.code', null)->assertJsonPath('data.figures.members', 1);
    }

    protected function send(string $method, string $path, Customer $as, array $body = []): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, [
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => StorefrontCustomerToken::issue($as)[1], 'X-Locale' => 'en',
        ]);
    }
}
