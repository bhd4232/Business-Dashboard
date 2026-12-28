<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Auth\Apply;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerReferralVisit;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerReferralService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LogicException;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/** A leader's link or code brings a new applicant into the leader's team, once and for all (plan §4). */
class ResellerTeamReferralTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected const PHONE_BROWSER = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36';

    protected Company $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->other = Company::query()->create([
            'name' => 'Other Co', 'slug' => 'other-co', 'domain' => 'other.example.test', 'domain_verified' => true, 'invoice_prefix' => 'OTHR',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true, 'reseller_subdomains_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create(['company_id' => $this->other->getKey(), 'theme_color' => '#0F766E', 'is_published' => true, 'reseller_team_enabled' => true, 'reseller_team_rate' => 10]);
        $this->buildTeam();
    }

    public function test_a_leaders_link_remembers_the_code_and_opens_the_application_form(): void
    {
        $this->openLink('lima-shop')
            ->assertRedirectContains('/portal/register')
            ->assertCookie(ResellerReferralService::COOKIE, 'lima-shop');

        $visit = ResellerReferralVisit::query()->sole();
        $this->assertSame($this->leader->getKey(), (int) $visit->leader_id);
        $this->assertSame('Chrome / Android', $visit->browser);
        $this->assertStringNotContainsString('127.0.0.1', json_encode($visit->getAttributes()));

        // The same visitor again on the same day is one click; a link preview is none.
        $this->openLink('LIMA-SHOP');
        $this->openLink('lima-shop', 'facebookexternalhit/1.1');
        $this->assertSame(1, ResellerReferralVisit::query()->count());
    }

    public function test_a_code_that_is_not_a_leaders_opens_the_plain_form_and_says_nothing(): void
    {
        foreach (['nobody', '%3Cscript%3E'] as $code) {
            $this->openLink($code)->assertRedirectContains('/portal/register')->assertCookieMissing(ResellerReferralService::COOKIE);
        }

        $this->leader->forceFill(['team_leader_status' => Customer::LEADER_BLOCKED])->save();
        $this->openLink('lima-shop')->assertCookieMissing(ResellerReferralService::COOKIE);

        $this->leader->forceFill(['team_leader_status' => Customer::LEADER_APPROVED])->save();
        $this->get('https://reseller.other.example.test/portal/join/lima-shop', ['User-Agent' => self::PHONE_BROWSER])->assertCookieMissing(ResellerReferralService::COOKIE);

        app(CompanyContext::class)->set($this->company);
        $this->settings(['reseller_team_enabled' => false]);
        $this->openLink('lima-shop')->assertRedirectContains('/portal/register')->assertCookieMissing(ResellerReferralService::COOKIE);
        $this->assertSame(0, ResellerReferralVisit::query()->withoutGlobalScopes()->count());
    }

    public function test_whoever_applies_by_a_leaders_link_joins_that_team_without_being_asked_and_stays_there(): void
    {
        $page = $this->form('lima-shop')
            ->assertFormSet(['referral_code' => 'lima-shop'])
            ->assertFormFieldDoesNotExist('joins_team')
            ->assertDontSee('Leader Lima Shop');
        // What a team means for the price is a term, never a percentage.
        $this->assertStringContainsString('may be higher than the company', (string) $this->list($page, 'reseller-team-terms'));
        $this->assertStringNotContainsString('10%', $page->html());
        $this->assertStringNotContainsString('type="radio"', $page->html());

        $this->submit($page, '01911112222')->assertHasNoFormErrors();
        $member = Customer::query()->where('phone', '01911112222')->sole();
        $this->assertSame($this->leader->getKey(), (int) $member->referred_by_customer_id);
        $this->assertSame('link', $member->referral_source);
        $this->assertNotNull($member->referred_at);
        $this->assertSame('pending', $member->reseller_status);

        $second = $this->makeReseller('Second Sumi', '01711000009', ['team_leader_status' => Customer::LEADER_APPROVED, 'referral_code' => 'sumi-shop']);
        $this->expectException(LogicException::class);
        $member->forceFill(['referred_by_customer_id' => $second->getKey()])->save();
    }

    public function test_emptying_the_code_after_a_link_does_not_leave_the_team(): void
    {
        $page = $this->form('lima-shop')->fillForm(['referral_code' => ''])
            ->assertFormSet(['referral_code' => 'lima-shop']);
        $this->submit($page, '01911112222')->assertHasNoFormErrors();

        $member = Customer::query()->where('phone', '01911112222')->sole();
        $this->assertSame($this->leader->getKey(), (int) $member->referred_by_customer_id);
        $this->assertSame('link', $member->referral_source);
    }

    public function test_without_a_link_or_a_code_there_is_no_leader_and_no_team_term(): void
    {
        $page = $this->form();
        $this->assertNull($this->list($page, 'reseller-team-terms'));
        $this->assertStringNotContainsString('may be higher than the company', $page->html());
        $this->assertStringNotContainsString('reseller-team-terms', $page->html());
        $this->submit($page, '01911112222')->assertHasNoFormErrors();

        $applicant = Customer::query()->where('phone', '01911112222')->sole();
        $this->assertNull($applicant->referred_by_customer_id);
        $this->assertNull($applicant->referral_source);
    }

    public function test_a_code_can_be_typed_or_pasted_as_a_link_and_the_last_one_counts(): void
    {
        $second = $this->makeReseller('Second Sumi', '01711000009', ['team_leader_status' => Customer::LEADER_APPROVED, 'referral_code' => 'sumi-shop']);

        $page = $this->form('lima-shop')
            ->fillForm(['referral_code' => 'https://reseller.team.example.test/portal/join/sumi-shop']);
        $this->submit($page, '01911112222')->assertHasNoFormErrors();

        $member = Customer::query()->where('phone', '01911112222')->sole();
        $this->assertSame($second->getKey(), (int) $member->referred_by_customer_id);
        $this->assertSame('code', $member->referral_source);
    }

    public function test_a_wrong_code_is_said_so_and_an_empty_one_is_fine(): void
    {
        $page = $this->form();
        $this->submit($page, '01911112222', ['referral_code' => 'nobody'])->assertHasFormErrors(['referral_code']);
        $this->assertFalse(Customer::query()->where('phone', '01911112222')->exists());

        $this->submit($page, '01911112222', ['referral_code' => ''])->assertHasNoFormErrors();
        $this->assertNull(Customer::query()->where('phone', '01911112222')->sole()->referred_by_customer_id);
    }

    public function test_the_remembered_code_is_dropped_when_its_leader_is_blocked_meanwhile(): void
    {
        $this->leader->forceFill(['team_leader_status' => Customer::LEADER_BLOCKED])->save();

        $page = $this->form('lima-shop')->assertFormSet(['referral_code' => null]);
        $this->submit($page, '01911112222')->assertHasNoFormErrors();
        $this->assertNull(Customer::query()->where('phone', '01911112222')->sole()->referred_by_customer_id);
    }

    public function test_with_the_program_off_the_form_has_no_code_field(): void
    {
        $this->settings(['reseller_team_enabled' => false]);

        $page = $this->form('lima-shop')->assertFormFieldHidden('referral_code')->assertDontSee('may be higher than the company');
        $this->assertStringContainsString('data-terms-link="reseller-terms"', $page->html());
        $this->assertNull($this->list($page, 'reseller-team-terms'));
    }

    public function test_the_terms_have_to_be_ticked_and_their_pop_up_shows_the_companys_own_rules(): void
    {
        // With no rules written, what the system itself enforces stands in.
        $page = $this->form();
        $this->assertStringContainsString('Only a delivered order earns profit', $this->terms($page));
        $this->assertStringNotContainsString('Returned parcels', $this->terms($page));

        $this->settings(['reseller_return_charge' => 80]);
        $this->assertStringContainsString('Returned parcels', $this->terms($this->form()));

        $this->settings(['reseller_guide_rules' => [['title' => 'No false promises', 'body' => 'Say only what is true.'], ['title' => '']]]);
        $page = $this->form();
        $terms = $this->terms($page);
        $this->assertStringContainsString('No false promises', $terms);
        $this->assertStringContainsString('Say only what is true.', $terms);
        $this->assertStringNotContainsString('Only a delivered order earns profit', $terms);
        $this->assertSame(1, substr_count($terms, '<li>'));

        $this->submit($page, '01911112222', ['terms' => false])->assertHasFormErrors(['terms']);
        $this->assertFalse(Customer::query()->where('phone', '01911112222')->exists());
        $this->submit($page, '01911112222')->assertHasNoFormErrors();
    }

    public function test_the_team_terms_come_only_with_a_leaders_link_or_code(): void
    {
        $alone = $this->form();
        $this->assertStringNotContainsString('data-terms-link="reseller-team-terms"', $alone->html());

        $joining = $this->form('lima-shop');
        $this->assertStringContainsString('data-terms-link="reseller-terms"', $joining->html());
        $this->assertStringContainsString('data-terms-link="reseller-team-terms"', $joining->html());
        $team = $this->list($joining, 'reseller-team-terms');
        $this->assertStringContainsString('may be higher than the company', $team);
        $this->assertStringContainsString('never sees your customers', $team);
        $this->assertStringNotContainsString('%', $team);
        // The reseller terms are the same as for anyone: what a team means is only in the team terms.
        $this->assertSame($this->terms($alone), $this->terms($joining));

        $this->settings(['reseller_team_member_rules' => [['title' => 'Sell in your own name', 'body' => 'Not in your leader\'s.']]]);
        $team = $this->list($this->form('lima-shop'), 'reseller-team-terms');
        $this->assertStringContainsString('Sell in your own name', $team);
        $this->assertSame(1, substr_count($team, '<li>'));
    }

    public function test_a_tick_does_not_carry_over_to_other_terms(): void
    {
        // Ticked for the reseller terms, then a leader's code is typed: the team terms have not been agreed to.
        $page = $this->form()->fillForm(['terms' => true])->fillForm(['referral_code' => 'lima-shop'])->assertFormSet(['terms' => false]);
        $this->assertStringContainsString('data-terms-link="reseller-team-terms"', $page->html());

        $page->fillForm(['terms' => true])->fillForm(['referral_code' => ''])->assertFormSet(['terms' => false]);

        // A code nobody has changes no terms, so the tick stays.
        $this->form()->fillForm(['terms' => true])->fillForm(['referral_code' => 'nobody'])->assertFormSet(['terms' => true]);
    }

    public function test_only_a_new_applicant_can_be_put_in_a_team(): void
    {
        $referrals = app(ResellerReferralService::class);
        $outsider = $this->makeReseller('Outsider Omar', '01711000003');
        $waiting = $this->makeReseller('Waiting Wasi', '01711000004', ['reseller_status' => 'pending']);
        $buyer = $this->makeReseller('Buyer Bithi', '01711000005', ['reseller_status' => 'none']);
        $rejected = $this->makeReseller('Rejected Rafi', '01711000006', ['reseller_status' => 'rejected']);

        $this->assertFalse($referrals->attach($outsider, $this->leader, 'code'));
        $this->assertFalse($referrals->attach($waiting, $this->leader, 'code'));
        $this->assertFalse($referrals->attach($this->member, $this->leader, 'code'));
        $this->assertFalse($referrals->attach($this->leader, $this->leader, 'code'));
        $this->assertFalse($referrals->attach($buyer, $outsider, 'code'));
        $this->assertTrue($referrals->attach($buyer, $this->leader, 'code'));
        $this->assertTrue($referrals->attach($rejected, $this->leader, 'code'));

        // A circle: the leader's own leader cannot come in under them.
        $top = $this->makeReseller('Top Tania', '01711000007', ['reseller_status' => 'none']);
        $under = $this->makeReseller('Under Urmi', '01711000008', ['referred_by_customer_id' => $top->getKey(), 'team_leader_status' => Customer::LEADER_APPROVED, 'referral_code' => 'urmi']);
        $this->assertFalse($referrals->attach($top, $under, 'code'));
    }

    /** The list inside the reseller terms pop-up. */
    protected function terms(Testable $page): string
    {
        $list = $this->list($page, 'reseller-terms');
        $this->assertNotNull($list, 'the terms pop-up is on the page');

        return $list;
    }

    /** The list inside a terms pop-up, null when the page has no such pop-up. */
    protected function list(Testable $page, string $popup): ?string
    {
        return preg_match('#<ol[^>]*data-terms="'.$popup.'"[^>]*>(.*?)</ol>#s', $page->html(), $found) ? $found[1] : null;
    }

    protected function openLink(string $code, string $agent = self::PHONE_BROWSER)
    {
        return $this->get('https://reseller.team.example.test/portal/join/'.$code, ['User-Agent' => $agent]);
    }

    protected function form(?string $remembered = null): Testable
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        Auth::guard('customer')->logout();

        return ($remembered ? Livewire::withCookies([ResellerReferralService::COOKIE => $remembered]) : Livewire::withCookies([]))->test(Apply::class);
    }

    protected function submit(Testable $page, string $phone, array $extra = []): Testable
    {
        return $page->fillForm($extra + [
            'name' => 'New Nila', 'business_name' => 'Nila Traders', 'phone' => $phone, 'email' => null, 'address' => 'Dhaka',
            'password' => 'a-strong-password', 'passwordConfirmation' => 'a-strong-password', 'terms' => true,
        ])->call('register');
    }
}
