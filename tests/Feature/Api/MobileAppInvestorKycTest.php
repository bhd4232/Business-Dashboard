<?php

namespace Tests\Feature\Api;

use App\Ims\Kyc\NidOcr;
use App\Models\AgreementAcceptance;
use App\Models\AgreementTemplate;
use App\Models\Company;
use App\Models\Investor;
use App\Models\InvestorKycDocument;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

/** Investor Portal phase 2 on the phone: I11 KYC and I6 Agreements. */
class MobileAppInvestorKycTest extends TestCase
{
    use RefreshDatabase;

    private static int $prefix = 8400;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Storage::fake('local');
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
        $this->mock(NidOcr::class, fn (MockInterface $mock) => $mock->shouldReceive('available')->andReturnFalse());
    }

    public function test_investor_sends_the_three_pictures_and_the_kyc_waits_for_review(): void
    {
        $company = $this->company('Alpha', ims: true);
        $account = $this->account($company, '01711000401', 'Investor A');
        $headers = $this->bearer($account);

        $item = $this->getJson('/api/v1/app/investor/kyc', $headers)->assertOk()->json('items.0');
        $this->assertSame(Investor::KYC_NOT_SUBMITTED, $item['status']);
        $this->assertTrue($item['can_send']);
        $this->assertTrue($item['needs_nid_number']);
        $this->assertTrue($item['needs_date_of_birth']);

        // Missing details are refused, as on the web form.
        $this->post('/api/v1/app/investor/kyc', $this->pictures(), $headers)->assertStatus(422)->assertJsonPath('error', 'refused');

        $this->post('/api/v1/app/investor/kyc', [...$this->pictures(), 'nid_number' => '1234567890', 'date_of_birth' => '1990-01-01'], $headers)
            ->assertOk()->assertJsonPath('ok', true);

        $investor = $account->investor->fresh();
        $this->assertSame(Investor::KYC_PENDING, $investor->kyc_status);
        $this->assertSame('1234567890', $investor->nid_number);
        $this->assertSame(3, InvestorKycDocument::query()->withoutGlobalScopes()->where('investor_id', $investor->id)->where('uploaded_by_type', 'investor')->count());

        $item = $this->getJson('/api/v1/app/investor/kyc', $headers)->json('items.0');
        $this->assertSame(Investor::KYC_PENDING, $item['status']);
        $this->assertFalse($item['needs_nid_number']);
    }

    public function test_a_verified_kyc_cannot_be_sent_again_and_a_wrong_file_is_refused(): void
    {
        $company = $this->company('Alpha', ims: true);
        $account = $this->account($company, '01711000411', 'Investor A');
        $account->investor->forceFill(['nid_number' => '1234567890', 'date_of_birth' => '1990-01-01'])->save();
        $headers = $this->bearer($account);

        $pictures = $this->pictures();
        $pictures['selfie'] = UploadedFile::fake()->createWithContent('selfie.jpg', '<?php echo "no";');
        $this->post('/api/v1/app/investor/kyc', $pictures, $headers)->assertStatus(422);

        $account->investor->forceFill(['kyc_status' => Investor::KYC_VERIFIED])->save();
        $this->assertFalse($this->getJson('/api/v1/app/investor/kyc', $headers)->json('items.0.can_send'));
        $this->post('/api/v1/app/investor/kyc', $this->pictures(), $headers)->assertStatus(422);
    }

    public function test_without_ims_there_is_no_kyc_and_another_company_is_not_found(): void
    {
        $off = $this->company('Beta', ims: false);
        $c = $this->account($off, '01711000421', 'Investor C');
        $this->assertSame([], $this->getJson('/api/v1/app/investor/kyc', $this->bearer($c))->json('items'));
        $this->post('/api/v1/app/investor/kyc', $this->pictures(), $this->bearer($c))->assertNotFound();

        $alpha = $this->company('Alpha', ims: true);
        $a = $this->account($alpha, '01711000422', 'Investor A');
        $this->post('/api/v1/app/investor/kyc', [...$this->pictures(), 'company_id' => $off->id], $this->bearer($a))->assertNotFound();
    }

    public function test_investor_reads_and_accepts_the_current_agreement(): void
    {
        $company = $this->company('Alpha', ims: true);
        $account = $this->account($company, '01711000431', 'Investor A');
        $template = $this->agreement($company, 'Investor deed', 'Body text');
        $headers = $this->bearer($account);

        $list = $this->getJson('/api/v1/app/investor/agreements', $headers)->assertOk()->json();
        $this->assertSame([$template->id], array_column($list['waiting'], 'id'));
        $this->assertSame('Body text', $list['waiting'][0]['body']);
        $this->assertSame([], $list['accepted']);

        $this->postJson("/api/v1/app/investor/agreements/{$company->id}/{$template->id}/accept", [], $headers + ['User-Agent' => 'ZamZam app test'])->assertOk();

        $acceptance = AgreementAcceptance::query()->withoutGlobalScopes()->sole();
        $this->assertSame($account->id, (int) $acceptance->portal_account_id);
        $this->assertSame('ZamZam app test', $acceptance->user_agent);

        $list = $this->getJson('/api/v1/app/investor/agreements', $headers)->json();
        $this->assertSame([], $list['waiting']);
        $this->assertSame(['Investor deed'], array_column($list['accepted'], 'title'));

        // Accepting again or a template that is not waiting is not found.
        $this->postJson("/api/v1/app/investor/agreements/{$company->id}/{$template->id}/accept", [], $headers)->assertNotFound();
    }

    public function test_an_agreement_of_another_company_cannot_be_accepted(): void
    {
        $alpha = $this->company('Alpha', ims: true);
        $beta = $this->company('Beta', ims: true);
        $account = $this->account($alpha, '01711000441', 'Investor A');
        $other = $this->agreement($beta, 'Beta deed', 'Beta body');

        $this->postJson("/api/v1/app/investor/agreements/{$beta->id}/{$other->id}/accept", [], $this->bearer($account))->assertNotFound();
        $this->postJson("/api/v1/app/investor/agreements/{$alpha->id}/{$other->id}/accept", [], $this->bearer($account))->assertNotFound();
        $this->assertSame(0, AgreementAcceptance::query()->withoutGlobalScopes()->count());
    }

    public function test_routes_need_an_investor_token(): void
    {
        $this->getJson('/api/v1/app/investor/kyc')->assertUnauthorized();
        $this->postJson('/api/v1/app/investor/kyc')->assertUnauthorized();
        $this->getJson('/api/v1/app/investor/agreements')->assertUnauthorized();
        $this->postJson('/api/v1/app/investor/agreements/1/1/accept')->assertUnauthorized();
    }

    /** @return array<string, UploadedFile> */
    private function pictures(): array
    {
        $jpeg = "\xFF\xD8\xFF\xE0".str_repeat('x', 200);

        return [
            'nid_front' => UploadedFile::fake()->createWithContent('front.jpg', $jpeg),
            'nid_back' => UploadedFile::fake()->createWithContent('back.jpg', $jpeg),
            'selfie' => UploadedFile::fake()->createWithContent('selfie.jpg', $jpeg),
        ];
    }

    private function agreement(Company $company, string $title, string $body): AgreementTemplate
    {
        $template = AgreementTemplate::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'kind' => AgreementTemplate::KIND_INVESTOR,
            'title' => $title,
            'body' => $body,
        ]);
        $template->forceFill(['published_at' => now()])->save();

        return $template;
    }

    private function company(string $name, bool $ims): Company
    {
        $prefix = ++self::$prefix;
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'K'.$prefix,
            'currency' => 'BDT',
            'is_active' => true,
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.strtolower($name).'-'.$prefix.'.test',
            ...($ims ? ['ims_enabled' => true, 'ims_domain' => 'ims-'.strtolower($name).'-'.$prefix.'.test'] : []),
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function account(Company $company, string $phone, string $name): InvestorPortalAccount
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => $name, 'phone' => $phone]);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => 'a-strong-password-1'])->save();

        return $account;
    }

    /** @return array<string, string> */
    private function bearer(InvestorPortalAccount $account): array
    {
        return ['Authorization' => 'Bearer '.MobileAppToken::issue($account, 'test phone')[1], 'Accept' => 'application/json'];
    }
}
