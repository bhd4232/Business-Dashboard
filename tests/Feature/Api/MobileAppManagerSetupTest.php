<?php

namespace Tests\Feature\Api;

use App\Filament\Trade\Pages\BusinessProfile;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\DeliveryChallanService;
use App\Services\InvestorPortalAccountService;
use App\Services\TradeImportService;
use App\Support\CompanyMedia;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Phase M5 of the app's Manager portal (docs/mobile-app/MANAGER-PORTAL-PLAN.md §3
 * Bring in old data, Business profile): the web Trade Setup pages through
 * /api/v1/app/office/trade/*, with the web's "trade.*" permissions and the same
 * services (TradeImportService::bringIn(), TradeBusinessProfileService). Also the
 * final check: a Trade-only manager is refused on every other office endpoint.
 */
class MobileAppManagerSetupTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private const ALL_TRADE = [
        'trade.access', 'trade.profile.manage', 'trade.sales', 'trade.purchases', 'trade.stock', 'trade.dues',
        'trade.import', 'trade.cashbook', 'trade.lc', 'trade.reports', 'trade.landed_cost', 'trade.money_accounts',
    ];

    private static int $prefix = 7800;

    private Company $company;

    private User $manager;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);

        $this->company = $this->company('Tasneem Machinery', tradePortal: true);
        $this->manager = $this->tradeUser([$this->company]);
        $this->headers = $this->bearer($this->tokenFor($this->manager));
    }

    // ---- Permissions and companies --------------------------------------

    public function test_each_setup_page_needs_its_trade_permission_and_a_trade_company(): void
    {
        Storage::fake(CompanyMedia::publicDiskName());
        $id = $this->company->id;
        $csv = fn (): UploadedFile => UploadedFile::fake()->createWithContent('buyers.csv', "name,phone,address,opening_balance\nSneaky,01711000009,X,10\n");

        // Trade Home only: every M5 endpoint says no, and nothing is written.
        $clerk = $this->tradeUser([$this->company], ['trade.access'], 'trade_home_only_m5');
        $clerkHeaders = $this->bearer($this->tokenFor($clerk));

        foreach ([
            '/api/v1/app/office/trade/import',
            "/api/v1/app/office/trade/import/{$id}/sample/buyers",
            '/api/v1/app/office/trade/profile',
            "/api/v1/app/office/trade/profile/{$id}/letterhead",
        ] as $url) {
            $this->getJson($url, $clerkHeaders)->assertStatus(403)->assertJsonPath('error', 'no_permission');
        }

        $this->post("/api/v1/app/office/trade/import/{$id}/buyers", ['file' => $csv()], $clerkHeaders + ['Accept' => 'application/json'])->assertStatus(403);
        $this->postJson("/api/v1/app/office/trade/profile/{$id}", ['phone' => '01700000000'], $clerkHeaders)->assertStatus(403);
        $this->post("/api/v1/app/office/trade/profile/{$id}/letterhead", ['letterhead' => UploadedFile::fake()->image('pad.png', 400, 100)], $clerkHeaders + ['Accept' => 'application/json'])->assertStatus(403);
        $this->deleteJson("/api/v1/app/office/trade/profile/{$id}/letterhead", [], $clerkHeaders)->assertStatus(403);
        $this->assertSame(0, Customer::query()->withoutGlobalScopes()->count());
        $this->assertNull($this->company->fresh()->phone);

        // Each permission opens only its own page, as on the web.
        $importer = $this->tradeUser([$this->company], ['trade.access', 'trade.import'], 'trade_import_m5');
        $importerHeaders = $this->bearer($this->tokenFor($importer));
        $this->getJson('/api/v1/app/office/trade/import', $importerHeaders)->assertOk();
        $this->getJson('/api/v1/app/office/trade/profile', $importerHeaders)->assertStatus(403);

        $owner = $this->tradeUser([$this->company], ['trade.access', 'trade.profile.manage'], 'trade_profile_m5');
        $ownerHeaders = $this->bearer($this->tokenFor($owner));
        $this->getJson('/api/v1/app/office/trade/profile', $ownerHeaders)->assertOk();
        $this->getJson('/api/v1/app/office/trade/import', $ownerHeaders)->assertStatus(403);

        // A company outside the person's Trade Portal companies.
        $outside = $this->company('Outside', tradePortal: true);
        $this->getJson("/api/v1/app/office/trade/import?company={$outside->id}", $this->headers)->assertStatus(404)->assertJsonPath('error', 'not_found');
        $this->getJson("/api/v1/app/office/trade/import/{$outside->id}/sample/items", $this->headers)->assertStatus(404);
        $this->post("/api/v1/app/office/trade/import/{$outside->id}/buyers", ['file' => $csv()], $this->headers + ['Accept' => 'application/json'])->assertStatus(404);
        $this->getJson("/api/v1/app/office/trade/profile?company={$outside->id}", $this->headers)->assertStatus(404);
        $this->postJson("/api/v1/app/office/trade/profile/{$outside->id}", ['phone' => '01700000000'], $this->headers)->assertStatus(404);
        $this->post("/api/v1/app/office/trade/profile/{$outside->id}/letterhead", ['letterhead' => UploadedFile::fake()->image('pad.png', 400, 100)], $this->headers + ['Accept' => 'application/json'])->assertStatus(404);
        $this->deleteJson("/api/v1/app/office/trade/profile/{$outside->id}/letterhead", [], $this->headers)->assertStatus(404);
        $this->getJson("/api/v1/app/office/trade/profile/{$outside->id}/letterhead", $this->headers)->assertStatus(404);
        $this->assertNull($outside->fresh()->phone);
        $this->assertSame(0, Customer::query()->withoutGlobalScopes()->count());

        // Ordinary staff without trade.access, and an investor token.
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true, 'password' => self::PASSWORD]);
        $staff->companies()->sync([$this->company->id => ['role' => 'sales_staff', 'is_default' => true]]);
        $this->getJson('/api/v1/app/office/trade/profile', $this->bearer($this->tokenFor($staff->fresh())))->assertStatus(403);

        $investor = $this->investorAccount($this->company('Beta', attributes: ['investor_portal_enabled' => true, 'investor_portal_domain' => 'investor-m5.test']));
        $this->getJson('/api/v1/app/office/trade/import', $this->bearer($this->tokenFor($investor)))->assertStatus(403)->assertJsonPath('error', 'wrong_side');
    }

    // ---- Bring in old data ----------------------------------------------

    public function test_old_data_comes_in_from_csv_and_excel_with_the_web_answers(): void
    {
        $id = $this->company->id;
        $json = $this->headers + ['Accept' => 'application/json'];

        $page = $this->getJson('/api/v1/app/office/trade/import', $this->headers)->assertOk()
            ->assertJsonPath('company_id', $id)
            ->assertJsonPath('max_kb', TradeImportService::MAX_FILE_KB)
            ->assertJsonPath('kinds.0.key', 'buyers')
            ->assertJsonPath('kinds.0.button', 'Bring in buyers and old dues')
            ->assertJsonPath('kinds.1.key', 'items')
            ->assertJsonPath('kinds.1.columns', TradeImportService::ITEM_HEADINGS);
        $this->assertContains('xlsx', $page->json('extensions'));

        // The sample files are the web's own.
        $sample = $this->get("/api/v1/app/office/trade/import/{$id}/sample/buyers", $this->headers)->assertOk();
        $this->assertStringContainsString('old-buyers-and-dues.csv', (string) $sample->headers->get('Content-Disposition'));
        $this->assertStringStartsWith(implode(',', TradeImportService::BUYER_HEADINGS), $sample->streamedContent());
        $items = $this->get("/api/v1/app/office/trade/import/{$id}/sample/items", $this->headers)->assertOk();
        $this->assertStringStartsWith(implode(',', TradeImportService::ITEM_HEADINGS), $items->streamedContent());

        // Buyers with their old due, from a CSV.
        $this->post("/api/v1/app/office/trade/import/{$id}/buyers", [
            'file' => UploadedFile::fake()->createWithContent('old-buyers.csv', "name,phone,address,opening_balance\nOld Party,01711000001,Fatullah,45000\n"),
        ], $json)->assertOk()
            ->assertJsonPath('created', 1)
            ->assertJsonPath('updated', 0)
            ->assertJsonPath('message', __('Done: :created new, :updated updated.', ['created' => 1, 'updated' => 0]));
        $party = $this->in($this->company, fn () => Customer::query()->where('name', 'Old Party')->firstOrFail());
        $this->assertSame(45000.0, (float) $party->current_balance);

        // Items with their stock, from an Excel file; the same file again updates them.
        $xlsx = tempnam(sys_get_temp_dir(), 'items-m5').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($xlsx);
        $writer->addRow(Row::fromValues(['name', 'unit', 'stock', 'reorder_level']));
        $writer->addRow(Row::fromValues(['Sinker SK-2', 'pcs', 300, 50]));
        $writer->close();
        $upload = fn (): UploadedFile => new UploadedFile($xlsx, 'items.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->post("/api/v1/app/office/trade/import/{$id}/items", ['file' => $upload()], $json)->assertOk()->assertJsonPath('created', 1);
        $this->post("/api/v1/app/office/trade/import/{$id}/items", ['file' => $upload()], $json)->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('created', 0);
        $sinker = $this->in($this->company, fn () => Product::query()->where('name', 'Sinker SK-2')->firstOrFail());
        $this->assertSame(300, (int) $sinker->stock);
        $this->assertSame('TRD-SINKER-SK-2', $sinker->sku);
        $this->assertSame(1, $this->in($this->company, fn () => Product::query()->where('name', 'Sinker SK-2')->count()));
        @unlink($xlsx);

        // A wrong row: nothing comes in, and the web's words and rows come back.
        $refused = $this->post("/api/v1/app/office/trade/import/{$id}/buyers", [
            'file' => UploadedFile::fake()->createWithContent('bad.csv', "name,phone,address,opening_balance\nGood Buyer,01711000002,X,5\n,01711000003,Y,7\n"),
        ], $json)->assertStatus(422)->assertJsonPath('error', 'refused')
            ->assertJsonPath('title', 'Nothing was brought in. Fix these rows and try again:');
        $this->assertStringContainsString('Row 3', (string) $refused->json('message'));
        $this->assertNotEmpty($refused->json('rows'));
        $this->assertFalse($this->in($this->company, fn () => Customer::query()->where('name', 'Good Buyer')->exists()));

        // The same answer as the web page gets from the shared service.
        $bad = tempnam(sys_get_temp_dir(), 'bad-m5');
        file_put_contents($bad, "name,phone,address,opening_balance\nGood Buyer,01711000002,X,5\n,01711000003,Y,7\n");
        $web = $this->in($this->company, fn (): array => app(TradeImportService::class)->bringIn('buyers', $bad, 'csv'));
        @unlink($bad);
        $this->assertSame($web['errors'], $refused->json('rows'));

        // A file of another type, and a file over the web's size limit.
        $this->post("/api/v1/app/office/trade/import/{$id}/buyers", ['file' => UploadedFile::fake()->create('buyers.doc', 1, 'text/plain')], $json)
            ->assertStatus(422)->assertJsonPath('message', 'Use a .csv or .xlsx file.');
        $this->post("/api/v1/app/office/trade/import/{$id}/buyers", ['file' => UploadedFile::fake()->create('buyers.pdf', 1, 'application/pdf')], $json)
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/trade/import/{$id}/buyers", ['file' => UploadedFile::fake()->create('huge.csv', TradeImportService::MAX_FILE_KB + 1, 'text/csv')], $json)
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/trade/import/{$id}/buyers", [], $json)->assertStatus(422);
        $this->assertSame(1, $this->in($this->company, fn () => Customer::query()->count()));
    }

    // ---- Business profile -----------------------------------------------

    public function test_the_business_profile_is_read_checked_and_saved_like_the_web(): void
    {
        $disk = CompanyMedia::publicDiskName();
        Storage::fake($disk);
        $id = $this->company->id;
        $this->company->forceFill(['bin_number' => '006673859-0112', 'settings' => ['keep' => 'me']])->save();

        $this->getJson('/api/v1/app/office/trade/profile', $this->headers)->assertOk()
            ->assertJsonPath('company_id', $id)
            ->assertJsonPath('profile.bin_number', '006673859-0112')
            ->assertJsonPath('profile.bank_accounts', [])
            ->assertJsonPath('has_letterhead', false)
            ->assertJsonPath('can_upload_letterhead', true);

        $this->postJson("/api/v1/app/office/trade/profile/{$id}", [
            'registered_address' => 'Registered: Narayanganj',
            'factory_address' => 'Factory: Gazipur',
            'phone' => '+880 1711-000000',
            'email' => 'office@tasneem.test',
            'tin_number' => '123456789012',
            'irc_number' => 'IRC-1',
            'bin_number' => '006673859-0112',
            'challan_bin_number' => '006673859-0403',
            'signatory_name' => 'Owner Name',
            'signatory_title' => 'Proprietor',
            'challan_terms' => "  Goods once sold are not taken back.  \n",
            'bank_accounts' => [['bank_name' => 'Islami Bank', 'branch' => 'Tongi', 'account_number' => '2050']],
            'letterhead_path' => '../../.env',
        ], $this->headers)->assertOk()
            ->assertJsonPath('message', 'Business profile saved')
            ->assertJsonPath('profile.factory_address', 'Factory: Gazipur')
            ->assertJsonPath('profile.bank_accounts.0.bank_name', 'Islami Bank')
            ->assertJsonPath('profile.bank_accounts.0.swift_code', '');

        $company = $this->company->fresh();
        $this->assertSame('Factory: Gazipur', $company->factory_address);
        $this->assertSame('006673859-0403', $company->challanBin());
        $this->assertSame('Islami Bank', $company->bank_accounts[0]['bank_name']);
        $this->assertSame(['bank_name', 'branch', 'account_name', 'account_number', 'routing_number', 'swift_code'], array_keys($company->bank_accounts[0]));
        $this->assertSame('Goods once sold are not taken back.', data_get($company->settings, DeliveryChallanService::CHALLAN_TERMS_SETTING));
        $this->assertSame('me', data_get($company->settings, 'keep'));
        $this->assertNull($company->letterhead_path, 'The form save never sets the letterhead path.');
        $this->assertTrue(AuditLog::query()->withoutGlobalScopes()->where('action', 'trade.profile_saved')->exists());

        // The web form's checks.
        foreach ([
            ['email' => 'not-an-email'],
            ['phone' => 'call me'],
            ['tin_number' => str_repeat('9', 256)],
            ['challan_terms' => str_repeat('a', 2001)],
            ['bank_accounts' => [['branch' => 'No bank name']]],
        ] as $wrong) {
            $this->postJson("/api/v1/app/office/trade/profile/{$id}", $wrong, $this->headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        }
        $this->assertSame('office@tasneem.test', $this->company->fresh()->email);

        // The letterhead: stored as the web stores it (WebP in the company's folder), shown, then taken off.
        $this->post("/api/v1/app/office/trade/profile/{$id}/letterhead", ['letterhead' => UploadedFile::fake()->image('pad.png', 2400, 400)], $this->headers + ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('has_letterhead', true);
        $path = (string) $this->company->fresh()->letterhead_path;
        $this->assertStringStartsWith(CompanyMedia::publicDirectory('company', $this->company), $path);
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk($disk)->assertExists($path);
        $this->assertSame('Factory: Gazipur', $this->company->fresh()->factory_address, 'The upload keeps the other fields.');
        $this->get("/api/v1/app/office/trade/profile/{$id}/letterhead", $this->headers)->assertOk();

        $this->post("/api/v1/app/office/trade/profile/{$id}/letterhead", ['letterhead' => UploadedFile::fake()->create('pad.pdf', 10, 'application/pdf')], $this->headers + ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->post("/api/v1/app/office/trade/profile/{$id}/letterhead", ['letterhead' => UploadedFile::fake()->create('huge.png', 12289, 'image/png')], $this->headers + ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertSame($path, $this->company->fresh()->letterhead_path);

        $this->deleteJson("/api/v1/app/office/trade/profile/{$id}/letterhead", [], $this->headers)->assertOk()->assertJsonPath('has_letterhead', false);
        $this->assertNull($this->company->fresh()->letterhead_path);
        $this->getJson("/api/v1/app/office/trade/profile/{$id}/letterhead", $this->headers)->assertStatus(404);

        // What the web page saves, the app reads (one service for both).
        $this->actingAs($this->manager);
        Filament::setCurrentPanel(Filament::getPanel('trade'));
        app(CompanyContext::class)->set($this->company->fresh());
        Livewire::test(BusinessProfile::class)
            ->fillForm(['signatory_name' => 'Web Owner', 'challan_terms' => 'From the web'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->getJson('/api/v1/app/office/trade/profile', $this->headers)->assertOk()
            ->assertJsonPath('profile.signatory_name', 'Web Owner')
            ->assertJsonPath('profile.challan_terms', 'From the web')
            ->assertJsonPath('profile.factory_address', 'Factory: Gazipur');
    }

    // ---- Final check: nothing outside office/trade/* ---------------------

    public function test_a_manager_is_refused_on_every_office_endpoint_outside_the_trade_portal(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $checked = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            /** @var RoutingRoute $route */
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/v1/app/office/') || str_starts_with($uri, 'api/v1/app/office/trade/')) {
                continue;
            }

            // A value each placeholder's own pattern takes (a number, a word, one of a list).
            $url = '/'.preg_replace_callback('/\{([^}?]+)\??\}/', function (array $match) use ($route): string {
                $pattern = $route->wheres[$match[1]] ?? null;

                if ($pattern === null) {
                    return '1';
                }

                foreach (['1', 'a', ...explode('|', $pattern)] as $candidate) {
                    if (preg_match('#^(?:'.$pattern.')$#', $candidate) === 1) {
                        return $candidate;
                    }
                }

                return '1';
            }, $uri);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->json($method, $url, [], $this->headers);
                $this->assertSame(403, $response->status(), "{$method} {$url} should refuse a manager.");
                $this->assertSame('manager_portal_only', $response->json('error'), "{$method} {$url}");
                $checked++;
            }
        }

        $this->assertGreaterThan(100, $checked, 'Every office endpoint was tried.');
        $this->getJson('/api/v1/app/office/trade/home', $this->headers)->assertOk();
    }

    // ---- Helpers --------------------------------------------------------

    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    /**
     * @param  list<Company>  $companies
     * @param  list<string>|null  $permissions
     */
    private function tradeUser(array $companies, ?array $permissions = null, string $slug = 'trade_manager_m5'): User
    {
        if (! UserRole::query()->where('slug', $slug)->exists()) {
            UserRole::query()->create(['name' => 'Role '.$slug, 'slug' => $slug, 'permissions' => $permissions ?? self::ALL_TRADE, 'is_active' => true]);
        }

        $user = User::factory()->create(['role' => $slug, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $i => $company) {
            $sync[$company->getKey()] = ['role' => $slug, 'is_default' => $i === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    /** @param  array<string, mixed>  $attributes */
    private function company(string $name, bool $tradePortal = false, array $attributes = []): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'MS'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'trade_portal_enabled' => $tradePortal,
            ...$attributes,
        ]);
    }

    private function investorAccount(Company $company): InvestorPortalAccount
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01711000779']);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => self::PASSWORD])->save();

        return $account;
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
