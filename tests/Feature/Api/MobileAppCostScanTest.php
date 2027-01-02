<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseScan;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\ExpenseScan\ExpenseScanConfigService;
use App\Services\ExpenseScan\ExpenseScanReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Accounts Center → "Record a cost" read from a receipt photo (ERP audit A4): the web's Smart Scan reads the photo,
 * the web's Publish saves it, the person's own scans only.
 */
class MobileAppCostScanTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private const SCANNER = ['ims.office.access', 'accounts.view', 'accounts.create', 'expenses.ai_scan'];

    private static int $prefix = 9950;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
        $this->company = $this->company('Tasneem Trading');
    }

    public function test_one_line_fills_the_form_and_saving_publishes_it_as_the_web_does(): void
    {
        [$cash, $transport] = $this->in($this->company, fn (): array => [
            Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 10000, 'is_active' => true]),
            ExpenseCategory::query()->create(['name' => 'Transport', 'slug' => 'transport', 'is_active' => true]),
        ]);
        $me = $this->bearer($this->tokenFor($this->staff([$this->company], self::SCANNER, 'scanner')));
        $id = $this->company->id;

        // Not set up yet: no row in the form, and the photo is refused.
        $this->getJson("/api/v1/app/office/accounts/{$id}/options", $me)->assertOk()->assertJsonPath('can_scan', false);
        $this->post("/api/v1/app/office/accounts/{$id}/cost/scan", ['photo' => UploadedFile::fake()->image('r.jpg')], $me)->assertStatus(403);

        $this->configure();
        $this->getJson("/api/v1/app/office/accounts/{$id}/options", $me)->assertOk()->assertJsonPath('can_scan', true);
        $this->fakeClaude([
            ['date' => '2026-12-20', 'description' => 'CNG fare', 'amount' => 350, 'category_id' => $transport->id, 'new_category_name' => null, 'account_id' => null, 'confidence' => 0.9],
        ]);

        $this->post("/api/v1/app/office/accounts/{$id}/cost/scan", [], $me)->assertStatus(422)
            ->assertJsonPath('message', 'The receipt photo must be uploaded.');
        $scan = $this->post("/api/v1/app/office/accounts/{$id}/cost/scan", ['photo' => UploadedFile::fake()->image('r.jpg', 400, 300)], $me)->assertOk()
            ->assertJsonPath('status', ExpenseScan::STATUS_READY)
            ->assertJsonPath('lines.0.amount', '350.00')
            ->assertJsonPath('lines.0.date', '2026-12-20')
            ->assertJsonPath('lines.0.category_id', $transport->id)
            ->assertJsonPath('lines.0.description', 'CNG fare')
            ->json('id');
        $this->getJson("/api/v1/app/office/accounts/{$id}/cost/scan/{$scan}", $me)->assertOk()->assertJsonPath('status', ExpenseScan::STATUS_READY);

        // Someone else's scan is not theirs to see or save.
        $other = $this->bearer($this->tokenFor($this->staff([$this->company], self::SCANNER, 'scanner')));
        $this->getJson("/api/v1/app/office/accounts/{$id}/cost/scan/{$scan}", $other)->assertNotFound();
        $this->postJson("/api/v1/app/office/accounts/{$id}/cost/scan/{$scan}/save", ['account_id' => $cash->id], $other)->assertNotFound();

        // The form corrected the amount; the web's Publish makes the expense and pays it from the account.
        $this->postJson("/api/v1/app/office/accounts/{$id}/cost/scan/{$scan}/save", [
            'account_id' => $cash->id, 'amount' => 300, 'date' => '2026-12-20', 'expense_category_id' => $transport->id, 'note' => 'CNG to the port',
        ], $me)->assertOk()->assertJsonPath('message', '1 expense published');

        $expense = $this->in($this->company, fn () => Expense::query()->sole());
        $this->assertSame('300.00', (string) $expense->amount);
        $this->assertSame($cash->id, (int) $expense->account_id);
        $this->assertSame($scan, (int) $expense->expense_scan_id);
        $this->assertSame('CNG to the port', $expense->note);
        $this->assertSame(9700.0, (float) $cash->fresh()->current_balance);

        // Saved once only.
        $this->postJson("/api/v1/app/office/accounts/{$id}/cost/scan/{$scan}/save", ['account_id' => $cash->id, 'amount' => 300, 'date' => '2026-12-20'], $me)
            ->assertStatus(422)->assertJsonPath('message', 'This scan has already been published.');
    }

    public function test_several_lines_are_all_published_from_the_chosen_account(): void
    {
        $this->configure();
        $cash = $this->in($this->company, fn () => Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 1000, 'is_active' => true]));
        $me = $this->bearer($this->tokenFor($this->staff([$this->company], self::SCANNER, 'scanner')));
        $id = $this->company->id;
        $this->fakeClaude([
            ['date' => '2026-12-20', 'description' => 'Tea', 'amount' => 80, 'category_id' => null, 'new_category_name' => 'Entertainment', 'account_id' => null, 'confidence' => 0.9],
            ['date' => '2026-12-20', 'description' => 'Rickshaw', 'amount' => 120, 'category_id' => null, 'new_category_name' => 'Transport', 'account_id' => null, 'confidence' => 0.9],
        ]);
        $scan = $this->post("/api/v1/app/office/accounts/{$id}/cost/scan", ['photo' => UploadedFile::fake()->image('r.jpg')], $me)->assertOk()
            ->assertJsonCount(2, 'lines')->json('id');

        $this->postJson("/api/v1/app/office/accounts/{$id}/cost/scan/{$scan}/save", ['account_id' => $cash->id], $me)
            ->assertOk()->assertJsonPath('message', '2 expenses published');
        $this->assertSame(800.0, (float) $cash->fresh()->current_balance);
    }

    public function test_it_needs_smart_scan_and_the_right_to_record_a_cost(): void
    {
        $this->configure();
        $id = $this->company->id;
        $noScan = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'accounts.view', 'accounts.create'], 'no_scan')));
        $noCost = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'accounts.view', 'expenses.ai_scan'], 'no_cost')));

        foreach ([$noScan, $noCost] as $headers) {
            $this->getJson("/api/v1/app/office/accounts/{$id}/options", $headers)->assertOk()->assertJsonPath('can_scan', false);
            $this->post("/api/v1/app/office/accounts/{$id}/cost/scan", ['photo' => UploadedFile::fake()->image('r.jpg')], $headers)->assertStatus(403);
        }
        $this->assertSame(0, ExpenseScan::query()->withoutGlobalScopes()->count());
    }

    // ---- helpers

    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    private function configure(): void
    {
        app(ExpenseScanConfigService::class)->save($this->company, [
            'enabled' => true, 'api_format' => 'anthropic', 'provider' => 'Anthropic', 'model' => 'claude-opus-5', 'api_key' => 'sk-ant-test',
        ]);
        $this->company->refresh();
    }

    /** @param  array<int, array<string, mixed>>  $expenses */
    private function fakeClaude(array $expenses): void
    {
        Http::fake([
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => ExpenseScanReader::TOOL_NAME, 'input' => ['expenses' => $expenses]]],
                'usage' => ['input_tokens' => 1000, 'output_tokens' => 200],
            ]),
        ]);
    }

    private function staff(array $companies, array $permissions, string $slug): User
    {
        if (! UserRole::query()->where('slug', $slug)->exists()) {
            UserRole::query()->create(['name' => 'Role '.$slug, 'slug' => $slug, 'permissions' => $permissions, 'is_active' => true]);
        }

        $user = User::factory()->create(['role' => $slug, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $i => $company) {
            $sync[$company->getKey()] = ['role' => $slug, 'is_default' => $i === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'AC'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'ims_enabled' => true,
            'ims_domain' => 'ims-'.self::$prefix.'.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.self::$prefix.'.test',
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function tokenFor(User $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
