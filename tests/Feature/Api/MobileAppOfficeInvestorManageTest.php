<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\InvestmentDocument;
use App\Models\Investor;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The office adds an investor and reads the investment papers on the phone (O3 / O7). */
class MobileAppOfficeInvestorManageTest extends TestCase
{
    use RefreshDatabase;

    private static int $prefix = 8600;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Storage::fake('local');
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_office_adds_an_investor_with_nid_scans_and_sees_the_full_detail(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));

        $this->getJson('/api/v1/app/office/investors/new-options', $headers)->assertOk()->assertJsonPath('companies.0.key', (string) $company->id);

        $response = $this->post("/api/v1/app/office/investors/{$company->id}", [
            'name' => 'Karim Uddin',
            'guardian_name' => 'Abdul Karim',
            'date_of_birth' => '1985-05-10',
            'phone' => '01811000501',
            'nid_number' => '1234567890123',
            'address' => 'Dhaka',
            'nid_files' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')],
        ], $headers)->assertOk()->assertJsonPath('ok', true);

        $investor = Investor::query()->withoutGlobalScopes()->findOrFail($response->json('id'));
        $this->assertSame($company->id, $investor->company_id);
        $this->assertSame('1234567890123', $investor->nid_number);
        $this->assertSame(Investor::KYC_NOT_SUBMITTED, $investor->kyc_status);
        $this->assertSame(2, InvestmentDocument::query()->withoutGlobalScopes()->where('documentable_id', $investor->id)->where('category', InvestmentDocument::CATEGORY_INVESTOR_NID)->count());

        $detail = $this->getJson("/api/v1/app/office/investors/{$company->id}/{$investor->id}", $headers)
            ->assertOk()
            ->assertJsonPath('guardian_name', 'Abdul Karim')
            ->assertJsonPath('can_manage', true)
            ->assertJsonPath('kyc_can_open', false)
            ->assertJsonCount(2, 'documents');
        $this->assertStringEndsWith('0123', $detail->json('investor_id'));
        $this->assertStringNotContainsString('123456789', $detail->json('investor_id'));

        // The papers list and a download.
        $document = $this->getJson('/api/v1/app/office/documents', $headers)->assertOk()->assertJsonPath('items.0.owner', 'Karim Uddin')->json('items.0');
        $this->get("/api/v1/app/office/documents/{$company->id}/{$document['id']}/download", $headers)->assertOk();
    }

    public function test_the_phone_and_the_nid_may_belong_to_one_investor_only(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));
        $first = ['name' => 'Karim', 'phone' => '01811000502', 'nid_number' => '9876543210'];

        $this->post("/api/v1/app/office/investors/{$company->id}", $first, $headers)->assertOk();
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$first, 'nid_number' => '1111111111'], $headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$first, 'phone' => '01811000503'], $headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/investors/{$company->id}", ['name' => 'No NID', 'phone' => '01811000504'], $headers)->assertStatus(422);
        $this->assertSame(1, Investor::query()->withoutGlobalScopes()->count());
    }

    public function test_without_investments_manage_nothing_is_added_and_no_paper_is_shown(): void
    {
        $company = $this->imsCompany('Alpha');
        UserRole::query()->create(['name' => 'Viewer', 'slug' => 'ims_viewer', 'permissions' => ['dashboard.view', 'ims.office.access', 'investments.view'], 'is_active' => true]);
        $headers = $this->bearer($this->staffOf($company, 'ims_viewer'));
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01811000505']);

        $this->post("/api/v1/app/office/investors/{$company->id}", ['name' => 'X', 'phone' => '01811000506', 'nid_number' => '2222222222'], $headers)->assertStatus(403);
        $this->getJson('/api/v1/app/office/documents', $headers)->assertStatus(403);
        $this->getJson("/api/v1/app/office/investors/{$company->id}/{$investor->id}", $headers)
            ->assertOk()->assertJsonPath('can_manage', false)->assertJsonCount(0, 'documents');
    }

    public function test_another_company_looks_like_nothing(): void
    {
        $mine = $this->imsCompany('Alpha');
        $other = $this->imsCompany('Beta');
        // A staff member of one company cannot add an investor to another.
        UserRole::query()->create(['name' => 'Manager IMS', 'slug' => 'ims_manager', 'permissions' => ['dashboard.view', 'ims.office.access', 'investments.view', 'investments.manage'], 'is_active' => true]);
        $staff = $this->bearer($this->staffOf($mine, 'ims_manager'));

        $this->post("/api/v1/app/office/investors/{$other->id}", ['name' => 'X', 'phone' => '01811000507', 'nid_number' => '3333333333'], $staff)->assertStatus(404);
        $this->post("/api/v1/app/office/investors/{$mine->id}", ['name' => 'X', 'phone' => '01811000507', 'nid_number' => '3333333333'], $staff)->assertOk();
    }

    private function imsCompany(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name, 'slug' => 'co-'.uniqid(), 'invoice_prefix' => 'N'.(++self::$prefix), 'currency' => 'BDT', 'is_active' => true,
            'ims_enabled' => true, 'ims_domain' => 'ims-'.strtolower($name).'.test',
        ]);
        StorefrontSetting::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'site_type' => StorefrontSetting::SITE_BLADE]);

        return $company;
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user->fresh();
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.MobileAppToken::issue($user, 'test phone')[1], 'Accept' => 'application/json'];
    }
}
