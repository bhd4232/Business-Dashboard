<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Investor;
use App\Models\InvestorDraft;
use App\Models\InvestorKycDocument;
use App\Models\InvestorPortalAccount;
use App\Models\InvestorRequest;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The IMS app's phase 2 office pages (docs/mobile-app/ARCHITECTURE.md O9 KYC
 * review, O14 investor requests, O15 new applications): the web's own
 * permissions and services, no other company's records, and what needs the
 * web's money form refused with "website_only".
 */
class MobileAppReviewApiTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 7000;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    // ---- O9 KYC review -------------------------------------------------

    public function test_kyc_waiting_for_review_is_listed_and_approved_with_the_web_rules(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $ready = $this->kycInvestor($alpha, '01711000401', 'Karim');
        $this->kycInvestor($gamma, '01711000402', 'Hidden');
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $list = $this->getJson('/api/v1/app/office/kyc', $this->bearer($token))->assertOk();
        $this->assertSame(['Karim'], array_column($list->json('items'), 'name'));

        $detail = $this->getJson("/api/v1/app/office/kyc/{$alpha->id}/{$ready->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('can_review', true)
            ->assertJsonPath('pictures.0.type', 'nid_front');
        $this->assertSame(true, collect($detail->json('checks'))->firstWhere('key', 'pictures')['ok']);

        $this->postJson("/api/v1/app/office/kyc/{$alpha->id}/{$ready->id}/approve", [], $this->bearer($token))->assertOk();
        $this->assertSame(Investor::KYC_VERIFIED, $ready->fresh()->kyc_status);

        // Decided once; a second approve is the service's own refusal.
        $this->postJson("/api/v1/app/office/kyc/{$alpha->id}/{$ready->id}/approve", [], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
    }

    public function test_turning_kyc_down_needs_a_reason(): void
    {
        $company = $this->company('Alpha');
        $investor = $this->kycInvestor($company, '01711000411');
        $token = $this->tokenFor($this->staffOf($company, 'manager'));
        $url = "/api/v1/app/office/kyc/{$company->id}/{$investor->id}/reject";

        $this->postJson($url, ['reason' => 'no'], $this->bearer($token))->assertStatus(422);
        $this->assertSame(Investor::KYC_PENDING, $investor->fresh()->kyc_status);

        $this->postJson($url, ['reason' => 'The picture is blurred'], $this->bearer($token))->assertOk();
        $this->assertSame(Investor::KYC_REJECTED, $investor->fresh()->kyc_status);
        $this->assertSame('The picture is blurred', $investor->fresh()->kyc_note);
    }

    public function test_kyc_is_closed_to_staff_without_the_review_rights_and_to_other_companies(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $mine = $this->kycInvestor($alpha, '01711000421');
        $other = $this->kycInvestor($gamma, '01711000422');
        $picture = InvestorKycDocument::query()->withoutGlobalScopes()->where('investor_id', $mine->id)->firstOrFail();
        $accountant = $this->tokenFor($this->staffOf($alpha, 'accountant'));
        $manager = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->getJson('/api/v1/app/office/kyc', $this->bearer($accountant))->assertForbidden();
        $this->getJson("/api/v1/app/office/kyc/{$alpha->id}/{$mine->id}", $this->bearer($accountant))->assertForbidden();
        $this->getJson("/api/v1/app/office/kyc/{$alpha->id}/pictures/{$picture->id}", $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/kyc/{$alpha->id}/{$mine->id}/approve", [], $this->bearer($accountant))->assertForbidden();
        $this->assertSame(Investor::KYC_PENDING, $mine->fresh()->kyc_status);

        $this->getJson("/api/v1/app/office/kyc/{$gamma->id}/{$other->id}", $this->bearer($manager))->assertNotFound();
        $this->getJson("/api/v1/app/office/kyc/{$alpha->id}/{$other->id}", $this->bearer($manager))->assertNotFound();
        $this->postJson("/api/v1/app/office/kyc/{$alpha->id}/{$other->id}/approve", [], $this->bearer($manager))->assertNotFound();
        $this->assertSame(Investor::KYC_PENDING, $other->fresh()->kyc_status);
    }

    // ---- O14 Investor requests ----------------------------------------

    public function test_requests_are_listed_and_a_support_question_is_answered(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $question = $this->investorRequest($alpha, '01711000501', InvestorRequest::TYPE_SUPPORT);
        $this->investorRequest($gamma, '01711000502', InvestorRequest::TYPE_SUPPORT);
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $this->getJson('/api/v1/app/office/requests', $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.type', InvestorRequest::TYPE_SUPPORT)
            ->assertJsonPath('items.0.app_can_approve', true)
            ->assertJsonPath('items.0.note_required', true);

        $url = "/api/v1/app/office/requests/{$alpha->id}/{$question->id}/approve";
        // The web's own rule: a support answer needs a note.
        $this->postJson($url, [], $this->bearer($token))->assertStatus(422);
        $this->assertSame(InvestorRequest::STATUS_PENDING, $question->fresh()->status);

        $this->postJson($url, ['note' => 'Your profit is paid on the 5th.'], $this->bearer($token))->assertOk();
        $this->assertSame(InvestorRequest::STATUS_APPROVED, $question->fresh()->status);
        $this->assertSame('Your profit is paid on the 5th.', $question->fresh()->admin_note);
    }

    public function test_a_top_up_is_left_to_the_website_and_can_still_be_rejected(): void
    {
        $company = $this->company('Alpha');
        $topUp = $this->investorRequest($company, '01711000511', InvestorRequest::TYPE_TOP_UP, 25000);
        $token = $this->tokenFor($this->staffOf($company, 'manager'));

        $this->getJson('/api/v1/app/office/requests', $this->bearer($token))
            ->assertOk()->assertJsonPath('items.0.can_decide', true)->assertJsonPath('items.0.app_can_approve', false)->assertJsonPath('items.0.amount', '25000.00');

        $this->postJson("/api/v1/app/office/requests/{$company->id}/{$topUp->id}/approve", [], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'website_only');
        $this->assertSame(InvestorRequest::STATUS_PENDING, $topUp->fresh()->status);

        $url = "/api/v1/app/office/requests/{$company->id}/{$topUp->id}/reject";
        $this->postJson($url, ['note' => ''], $this->bearer($token))->assertStatus(422);
        $this->postJson($url, ['note' => 'The money did not arrive'], $this->bearer($token))->assertOk();
        $this->assertSame(InvestorRequest::STATUS_REJECTED, $topUp->fresh()->status);
    }

    public function test_staff_without_the_flows_permission_cannot_decide_a_request(): void
    {
        $company = $this->company('Alpha');
        $topUp = $this->investorRequest($company, '01711000521', InvestorRequest::TYPE_TOP_UP, 1000);
        $accountant = $this->tokenFor($this->staffOf($company, 'accountant'));

        // An accountant sees the list (investments.view) but may not decide.
        $this->getJson('/api/v1/app/office/requests', $this->bearer($accountant))->assertOk()->assertJsonPath('items.0.can_decide', false);
        $this->postJson("/api/v1/app/office/requests/{$company->id}/{$topUp->id}/reject", ['note' => 'No'], $this->bearer($accountant))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->assertSame(InvestorRequest::STATUS_PENDING, $topUp->fresh()->status);
    }

    // ---- O15 New applications -----------------------------------------

    public function test_a_ready_draft_is_confirmed_into_the_investor_list(): void
    {
        $alpha = $this->company('Alpha');
        $gamma = $this->company('Gamma');
        $draft = $this->draft($alpha, ['name' => 'Nasima', 'phone' => '01711000601', 'nid_number' => '1234567890']);
        $missing = $this->draft($alpha, ['name' => null, 'phone' => '01711000602']);
        $this->draft($gamma, ['name' => 'Hidden', 'phone' => '01711000603', 'nid_number' => '1234567891']);
        $token = $this->tokenFor($this->staffOf($alpha, 'manager'));

        $list = $this->getJson('/api/v1/app/office/drafts', $this->bearer($token))->assertOk()->assertJsonCount(2, 'items');
        $rows = collect($list->json('items'))->keyBy('id');
        $this->assertTrue($rows[$draft->id]['ready']);
        $this->assertFalse($rows[$missing->id]['ready']);
        $this->assertNotEmpty($rows[$missing->id]['issues']);

        $this->postJson("/api/v1/app/office/drafts/{$alpha->id}/{$missing->id}/confirm", [], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->assertNotNull($missing->fresh());

        $this->postJson("/api/v1/app/office/drafts/{$alpha->id}/{$draft->id}/confirm", [], $this->bearer($token))->assertOk();
        $this->assertTrue(Investor::query()->withoutGlobalScopes()->where('company_id', $alpha->id)->where('phone', '01711000601')->exists());
        $this->assertNull(InvestorDraft::query()->withoutGlobalScopes()->withTrashed()->find($draft->id));
    }

    public function test_only_a_portal_application_is_rejected_and_only_with_a_reason(): void
    {
        $company = $this->company('Alpha');
        $application = $this->draft($company, ['name' => 'Applicant', 'phone' => '01711000611', 'source' => InvestorDraft::SOURCE_PORTAL]);
        $imported = $this->draft($company, ['name' => 'Imported', 'phone' => '01711000612']);
        $token = $this->tokenFor($this->staffOf($company, 'manager'));

        $this->postJson("/api/v1/app/office/drafts/{$company->id}/{$imported->id}/reject", ['reason' => 'Not ours'], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('error', 'website_only');
        $this->assertNotNull($imported->fresh());

        $url = "/api/v1/app/office/drafts/{$company->id}/{$application->id}/reject";
        $this->postJson($url, ['reason' => ''], $this->bearer($token))->assertStatus(422);
        $this->postJson($url, ['reason' => 'We are not taking new investors now'], $this->bearer($token))->assertOk();
        $this->assertNull(InvestorDraft::query()->withoutGlobalScopes()->withTrashed()->find($application->id));
    }

    public function test_drafts_are_closed_to_staff_without_the_manage_permission(): void
    {
        $company = $this->company('Alpha');
        $draft = $this->draft($company, ['name' => 'Nasima', 'phone' => '01711000621', 'nid_number' => '1234567890']);
        $accountant = $this->tokenFor($this->staffOf($company, 'accountant'));

        $this->getJson('/api/v1/app/office/drafts', $this->bearer($accountant))->assertForbidden();
        $this->postJson("/api/v1/app/office/drafts/{$company->id}/{$draft->id}/confirm", [], $this->bearer($accountant))->assertForbidden();
        $this->assertNotNull($draft->fresh());
    }

    public function test_investors_cannot_open_the_office_review_pages(): void
    {
        $company = $this->company('Alpha');
        $account = app(InvestorPortalAccountService::class)->ensureAccount($this->investor($company, '01711000701'));
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => self::PASSWORD])->save();
        $token = $this->tokenFor($account);

        foreach (['kyc', 'requests', 'drafts'] as $page) {
            $status = $this->getJson('/api/v1/app/office/'.$page, $this->bearer($token))->status();
            $this->assertContains($status, [401, 403], $page);
        }
    }

    // ---- Helpers -------------------------------------------------------

    /** An investor whose KYC waits for review, with a good NID, age and all three pictures. */
    private function kycInvestor(Company $company, string $phone, string $name = 'Rahim'): Investor
    {
        $investor = $this->investor($company, $phone, $name);
        $investor->forceFill([
            'nid_number' => '19'.substr($phone, -8).'123',
            'date_of_birth' => now()->subYears(30)->toDateString(),
            'kyc_status' => Investor::KYC_PENDING,
            'kyc_submitted_at' => now(),
        ])->save();

        foreach (InvestorKycDocument::REQUIRED as $type) {
            InvestorKycDocument::query()->withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'investor_id' => $investor->id,
                'type' => $type,
                'path' => 'ims/kyc/'.$investor->id.'-'.$type.'.jpg',
                'mime' => 'image/jpeg',
                'uploaded_by_type' => 'investor',
            ]);
        }

        return $investor->fresh();
    }

    private function investorRequest(Company $company, string $phone, string $type, ?int $amount = null): InvestorRequest
    {
        $investor = $this->investor($company, $phone);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);

        return InvestorRequest::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'portal_account_id' => $account->id,
            'investor_id' => $investor->id,
            'type' => $type,
            'amount' => $amount,
            'payload' => $type === InvestorRequest::TYPE_TOP_UP ? ['payment_method' => 'bank'] : null,
            'message' => 'Please help',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function draft(Company $company, array $attributes): InvestorDraft
    {
        return InvestorDraft::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'batch_id' => 'app-test-batch',
            'source' => InvestorDraft::SOURCE_TEXT,
            ...$attributes,
        ]);
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'R'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'ims_enabled' => true,
            'ims_domain' => 'ims-'.strtolower($name).'-'.self::$prefix.'.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.strtolower($name).'-'.self::$prefix.'.test',
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true, 'password' => self::PASSWORD]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user->fresh();
    }

    private function investor(Company $company, string $phone, string $name = 'Rahim'): Investor
    {
        return Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone]);
    }

    private function tokenFor(User|InvestorPortalAccount $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
