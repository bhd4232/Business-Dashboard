<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\InvestmentDocument;
use App\Models\InvestmentProject;
use App\Models\Investment;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\InvestorGroupMember;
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

        $response = $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company),
            'name' => 'Karim Uddin',
            'guardian_name' => 'Abdul Karim',
            'date_of_birth' => '1985-05-10',
            'phone' => '01811000501',
            'whatsapp_number' => '01911000501',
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
            // Owner 2026-12-17: the WhatsApp number is its own field, apart from the phone.
            ->assertJsonPath('phone', '01811000501')
            ->assertJsonPath('whatsapp_number', '01911000501')
            ->assertJsonPath('can_manage', true)
            ->assertJsonPath('kyc_can_open', false)
            ->assertJsonCount(2, 'documents');
        $this->assertStringEndsWith('0123', $detail->json('investor_id'));
        $this->assertStringNotContainsString('123456789', $detail->json('investor_id'));

        // The papers list and a download.
        $document = $this->getJson('/api/v1/app/office/documents', $headers)->assertOk()->assertJsonPath('items.0.owner', 'Karim Uddin')->assertJsonPath('items.0.owner_type', 'investor')->json('items.0');
        $this->get("/api/v1/app/office/documents/{$company->id}/{$document['id']}/download", $headers)->assertOk();
    }

    public function test_nominee_nid_copies_are_saved_as_nominee_papers_with_the_nominees_name(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));

        $id = $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company),
            'name' => 'Karim', 'phone' => '01811000521', 'nid_number' => '5555555555',
            'nominees' => json_encode([['name' => 'Rahima', 'share_percent' => 100]]),
            'nominee_nid_files' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')],
            'nominee_nid_labels' => ['Rahima — NID front', 'Rahima — NID back'],
        ], $headers)->assertOk()->json('id');

        $papers = InvestmentDocument::query()->withoutGlobalScopes()->where('documentable_id', $id)->orderBy('id')->get();
        $this->assertSame([InvestmentDocument::CATEGORY_NOMINEE_NID, InvestmentDocument::CATEGORY_NOMINEE_NID], $papers->pluck('category')->all());
        $this->assertSame(['Rahima — NID front', 'Rahima — NID back'], $papers->pluck('label')->all());

        // A company investor has no nominees, so no nominee papers either.
        $companyId = $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company),
            'investor_type' => 'company', 'name' => 'Rupali Traders Ltd', 'phone' => '01811000522',
            'trade_licence_number' => 'trad-9', 'tin_number' => '9999', 'representative_name' => 'Hasan',
            'representative_designation' => 'Director', 'representative_nid' => '7778889991', 'representative_phone' => '01811000523',
            'nominee_nid_files' => [UploadedFile::fake()->image('front.jpg')],
        ], $headers)->assertOk()->json('id');
        $this->assertSame(0, InvestmentDocument::query()->withoutGlobalScopes()->where('documentable_id', $companyId)->count());
    }

    public function test_the_phone_and_the_nid_may_belong_to_one_investor_only(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));
        $first = ['name' => 'Karim', 'phone' => '01811000502', 'nid_number' => '9876543210'];

        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), ...$first], $headers)->assertOk();
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), ...$first, 'nid_number' => '1111111111'], $headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), ...$first, 'phone' => '01811000503'], $headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), 'name' => 'No NID', 'phone' => '01811000504'], $headers)->assertStatus(422);
        $this->assertSame(1, Investor::query()->withoutGlobalScopes()->count());
    }

    public function test_without_investments_manage_nothing_is_added_and_no_paper_is_shown(): void
    {
        $company = $this->imsCompany('Alpha');
        UserRole::query()->create(['name' => 'Viewer', 'slug' => 'ims_viewer', 'permissions' => ['dashboard.view', 'ims.office.access', 'investments.view'], 'is_active' => true]);
        $headers = $this->bearer($this->staffOf($company, 'ims_viewer'));
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01811000505']);

        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), 'name' => 'X', 'phone' => '01811000506', 'nid_number' => '2222222222'], $headers)->assertStatus(403);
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

        $this->post("/api/v1/app/office/investors/{$other->id}", [...$this->money($other), 'name' => 'X', 'phone' => '01811000507', 'nid_number' => '3333333333'], $staff)->assertStatus(404);
        $this->post("/api/v1/app/office/investors/{$mine->id}", [...$this->money($mine), 'name' => 'X', 'phone' => '01811000507', 'nid_number' => '3333333333'], $staff)->assertOk();
    }

    public function test_office_adds_a_company_investor_with_its_papers_and_no_nominees(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));
        $fields = [
            'investor_type' => 'company', 'name' => 'Rupali Traders Ltd', 'phone' => '01811000601',
            'trade_licence_number' => 'trad-123', 'tin_number' => '555666777',
            'representative_name' => 'Hasan Ali', 'representative_designation' => 'Director',
            'representative_nid' => '7778889990', 'representative_phone' => '01811000602',
        ];

        // Every company field is required, as on the web.
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), ...$fields, 'tin_number' => ''], $headers)->assertStatus(422)->assertJsonPath('error', 'refused');

        $id = $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company),
            ...$fields,
            'nominees' => json_encode([['name' => 'Ignored', 'share_percent' => 100]]),
            'trade_licence_files' => [UploadedFile::fake()->image('licence.jpg')],
            'tin_files' => [UploadedFile::fake()->image('tin.jpg')],
            'nid_files' => [UploadedFile::fake()->image('not-for-a-company.jpg')],
        ], $headers)->assertOk()->json('id');

        $investor = Investor::query()->withoutGlobalScopes()->findOrFail($id);
        $this->assertTrue($investor->isCompany());
        $this->assertSame('TRAD-123', $investor->trade_licence_number);
        $this->assertNull($investor->nid_number);
        $this->assertSame(0, $investor->nominees()->withoutGlobalScopes()->count());
        $categories = InvestmentDocument::query()->withoutGlobalScopes()->where('documentable_id', $id)->pluck('category')->sort()->values()->all();
        $this->getJson("/api/v1/app/office/investors/{$company->id}/{$id}", $headers)->assertOk()
            ->assertJsonPath('investor_type', 'company')->assertJsonPath('representative_name', 'Hasan Ali');
        $this->assertSame([InvestmentDocument::CATEGORY_TIN_CERTIFICATE, InvestmentDocument::CATEGORY_TRADE_LICENCE], $categories);

        // The licence belongs to one investor only.
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), ...$fields, 'phone' => '01811000603', 'tin_number' => '111'], $headers)->assertStatus(422);
        // A company investor has no nominees.
        $this->postJson("/api/v1/app/office/investors/{$company->id}/{$id}/nominees", ['nominees' => [['name' => 'X']]], $headers)->assertStatus(422)->assertJsonPath('error', 'refused');
    }

    public function test_nominees_are_added_with_the_person_and_replaced_later_by_the_web_rules(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));
        $person = ['name' => 'Karim', 'phone' => '01811000611', 'nid_number' => '4444444444'];

        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), ...$person, 'nominees' => json_encode([
            ['name' => 'Wife', 'share_percent' => 60], ['name' => 'Son', 'share_percent' => 30],
        ])], $headers)->assertStatus(422);

        $id = $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company), ...$person, 'nominees' => json_encode([
            ['name' => 'Ayesha', 'relation' => 'Wife', 'share_percent' => 60], ['name' => 'Rafiq', 'relation' => 'Son', 'share_percent' => 40],
        ])], $headers)->assertOk()->json('id');

        $this->getJson("/api/v1/app/office/investors/{$company->id}/{$id}", $headers)->assertOk()
            ->assertJsonPath('nominees.0.name', 'Ayesha')->assertJsonPath('nominees.0.relation', 'Wife');
        $investor = Investor::query()->withoutGlobalScopes()->findOrFail($id);
        $this->assertSame(['Ayesha', 'Rafiq'], $investor->nominees()->withoutGlobalScopes()->orderBy('id')->pluck('name')->all());

        $this->postJson("/api/v1/app/office/investors/{$company->id}/{$id}/nominees", ['nominees' => [['name' => 'Ayesha', 'share_percent' => 10]]], $headers)
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertSame([100.0], $investor->nominees()->withoutGlobalScopes()->whereNull('deleted_at')->pluck('share_percent')->map(fn ($v) => (float) $v)->all());

        $six = array_map(fn (int $i): array => ['name' => "N{$i}", 'share_percent' => 10], range(1, 6));
        $this->postJson("/api/v1/app/office/investors/{$company->id}/{$id}/nominees", ['nominees' => $six], $headers)->assertStatus(422);
    }

    public function test_office_starts_a_project_with_a_profit_split_of_100(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));
        $this->getJson('/api/v1/app/office/investors/new-options', $headers)->assertOk()
            ->assertJsonPath('default_shares.investor', '40')
            ->assertJsonMissing(['key' => 'settled']);
        $project = [
            'name' => 'Shearing machine import', 'duration_type' => '6_month', 'start_date' => '2026-12-01',
            'target_amount' => '1500000', 'investor_share_percent' => 40, 'channel_partner_share_percent' => 10, 'company_share_percent' => 50, 'status' => 'open',
        ];

        $this->postJson("/api/v1/app/office/projects/{$company->id}", [...$project, 'company_share_percent' => 40], $headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/projects/{$company->id}", [...$project, 'status' => 'settled'], $headers)->assertStatus(422);
        $this->postJson("/api/v1/app/office/projects/{$company->id}", [...$project, 'duration_type' => 'custom_days'], $headers)->assertStatus(422);

        $response = $this->postJson("/api/v1/app/office/projects/{$company->id}", $project, $headers)->assertOk();
        $saved = InvestmentProject::query()->withoutGlobalScopes()->findOrFail($response->json('id'));
        $this->assertSame(180, $saved->trade_cycle_days);
        $this->assertNotEmpty($saved->project_code);
        $this->assertSame($saved->project_code, $response->json('code'));

        $this->getJson("/api/v1/app/office/projects/{$company->id}/{$saved->id}", $headers)->assertOk()->assertJsonPath('name', 'Shearing machine import');
    }

    public function test_a_test_project_goes_to_trash_only_after_its_name_is_typed(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));
        $project = InvestmentProject::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id, 'name' => 'Test project', 'duration_type' => 'custom_days', 'trade_cycle_days' => 30,
            'start_date' => '2026-12-01', 'investor_share_percent' => 40, 'channel_partner_share_percent' => 0, 'company_share_percent' => 60, 'status' => 'open',
        ]);

        $this->getJson("/api/v1/app/office/projects/{$company->id}/{$project->id}", $headers)->assertOk()->assertJsonPath('can_trash', true);
        $this->postJson("/api/v1/app/office/projects/{$company->id}/{$project->id}/trash", ['name' => 'Test'], $headers)->assertStatus(422);
        $this->assertNotSoftDeleted($project);

        $this->postJson("/api/v1/app/office/projects/{$company->id}/{$project->id}/trash", ['name' => 'Test project'], $headers)
            ->assertOk()->assertJsonPath('message', 'Moved to Trash');
        $this->assertSoftDeleted($project);
    }

    public function test_a_viewer_cannot_move_a_project_to_trash(): void
    {
        $company = $this->imsCompany('Alpha');
        UserRole::query()->create(['name' => 'Viewer', 'slug' => 'ims_viewer3', 'permissions' => ['dashboard.view', 'ims.office.access', 'investments.view'], 'is_active' => true]);
        $headers = $this->bearer($this->staffOf($company, 'ims_viewer3'));
        $project = InvestmentProject::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id, 'name' => 'Kept', 'duration_type' => 'custom_days', 'trade_cycle_days' => 30,
            'start_date' => '2026-12-01', 'investor_share_percent' => 40, 'channel_partner_share_percent' => 0, 'company_share_percent' => 60, 'status' => 'open',
        ]);

        $this->postJson("/api/v1/app/office/projects/{$company->id}/{$project->id}/trash", ['name' => 'Kept'], $headers)->assertStatus(403);
        $this->assertNotSoftDeleted($project);
    }

    public function test_without_investments_manage_no_project_or_nominee_is_saved(): void
    {
        $company = $this->imsCompany('Alpha');
        UserRole::query()->create(['name' => 'Viewer', 'slug' => 'ims_viewer2', 'permissions' => ['dashboard.view', 'ims.office.access', 'investments.view'], 'is_active' => true]);
        $headers = $this->bearer($this->staffOf($company, 'ims_viewer2'));
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01811000621']);

        $this->postJson("/api/v1/app/office/projects/{$company->id}", ['name' => 'X'], $headers)->assertStatus(403);
        $this->postJson("/api/v1/app/office/investors/{$company->id}/{$investor->id}/nominees", ['nominees' => []], $headers)->assertStatus(403);
        $this->assertSame(0, InvestmentProject::query()->withoutGlobalScopes()->count());
    }

    public function test_a_new_investor_must_join_an_open_group_or_project_with_the_money(): void
    {
        $company = $this->imsCompany('Alpha');
        $headers = $this->bearer($this->staffOf($company, 'super_admin'));
        $open = InvestorGroup::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Open group']);
        $running = InvestorGroup::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Running group']);
        $running->forceFill(['status' => InvestorGroup::STATUS_RUNNING])->save();
        $project = InvestmentProject::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id, 'name' => 'Phone import', 'duration_type' => 'custom_days', 'trade_cycle_days' => 30,
            'start_date' => now()->toDateString(), 'investor_share_percent' => 40, 'channel_partner_share_percent' => 10, 'company_share_percent' => 50, 'status' => 'open',
        ]);

        // The choices: open groups and projects only, with the company, and the web's payment methods.
        $options = $this->getJson('/api/v1/app/office/investors/new-options', $headers)->assertOk();
        $keys = array_column($options->json('places'), 'key');
        $this->assertContains('group:'.$open->id, $keys);
        $this->assertContains('project:'.$project->id, $keys);
        $this->assertNotContains('group:'.$running->id, $keys);
        $this->assertSame($company->id, $options->json('places.0.company_id'));
        $this->assertContains('cash', array_column($options->json('payment_methods'), 'key'));

        $person = ['name' => 'Karim', 'phone' => '01811000701', 'nid_number' => '7000000001'];
        // No place, a group that already runs, no amount: nothing is saved.
        $this->post("/api/v1/app/office/investors/{$company->id}", $person, $headers)->assertStatus(422);
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company, ['place' => 'group:'.$running->id]), ...$person], $headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company, ['amount' => '']), ...$person], $headers)->assertStatus(422);
        $this->assertSame(0, Investor::query()->withoutGlobalScopes()->count());

        // A group: a deposit waiting for the money, as the web's Add member.
        $id = $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company, ['place' => 'group:'.$open->id, 'amount' => '75000']), ...$person], $headers)->assertOk()->json('id');
        $member = InvestorGroupMember::query()->withoutGlobalScopes()->where('investor_id', $id)->firstOrFail();
        $this->assertSame($open->id, $member->group_id);
        $this->assertSame('75000.00', (string) $member->amount);
        $this->assertSame(InvestorGroupMember::STATUS_PENDING, $member->status);

        // A project: an investment, as the web's New investment.
        $other = $this->post("/api/v1/app/office/investors/{$company->id}", [...$this->money($company, ['place' => 'project:'.$project->id, 'payment_method' => 'bkash']), 'name' => 'Rahim', 'phone' => '01811000702', 'nid_number' => '7000000002'], $headers)->assertOk()->json('id');
        $investment = Investment::query()->withoutGlobalScopes()->where('investor_id', $other)->firstOrFail();
        $this->assertSame($project->id, $investment->project_id);
        $this->assertSame('bkash', $investment->payment_method);
        $this->assertSame(Investment::STATUS_PENDING, $investment->status);

        // An existing investor is put in another place with the same form.
        $this->postJson("/api/v1/app/office/investors/{$company->id}/{$other}/place", $this->money($company, ['place' => 'group:'.$open->id, 'amount' => '20000']), $headers)->assertOk();
        $this->assertTrue(InvestorGroupMember::query()->withoutGlobalScopes()->where('investor_id', $other)->where('group_id', $open->id)->exists());
        $this->postJson("/api/v1/app/office/investors/{$company->id}/{$other}/place", $this->money($company, ['place' => 'project:999999']), $headers)->assertStatus(422);
    }

    public function test_another_companys_group_is_not_a_choice(): void
    {
        $mine = $this->imsCompany('Alpha');
        $other = $this->imsCompany('Beta');
        $headers = $this->bearer($this->staffOf($mine, 'super_admin'));
        $theirs = InvestorGroup::query()->withoutGlobalScopes()->create(['company_id' => $other->id, 'name' => 'Theirs']);

        $this->post("/api/v1/app/office/investors/{$mine->id}", [...$this->money($mine, ['place' => 'group:'.$theirs->id]), 'name' => 'X', 'phone' => '01811000711', 'nid_number' => '7000000011'], $headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->assertSame(0, Investor::query()->withoutGlobalScopes()->count());
    }

    /** Owner 2026-12-17: a new investor always joins a group or project, with the money. */
    private function money(Company $company, array $overrides = []): array
    {
        $group = InvestorGroup::query()->withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => 'Test group']);

        return [
            'place' => 'group:'.$group->id, 'amount' => '50000', 'invested_at' => now()->toDateString(),
            'payment_method' => 'cash', 'pending' => '1', ...$overrides,
        ];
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
