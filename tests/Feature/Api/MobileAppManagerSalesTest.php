<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DeliveryChallan;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\MachineSerial;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\DeliveryChallanService;
use App\Services\InvestorPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase M2 of the app's Manager portal (docs/mobile-app/MANAGER-PORTAL-PLAN.md
 * §3 Sales, Dues, Stock): the web Trade pages' list, form and actions through
 * /api/v1/app/office/trade/*, with the same permissions, the same services
 * and the same refusals.
 */
class MobileAppManagerSalesTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private const ALL_TRADE = [
        'trade.access', 'trade.profile.manage', 'trade.sales', 'trade.purchases', 'trade.stock', 'trade.dues',
        'trade.import', 'trade.cashbook', 'trade.lc', 'trade.reports', 'trade.landed_cost', 'trade.money_accounts',
    ];

    private static int $prefix = 7300;

    private Company $company;

    private Account $cashBox;

    private User $manager;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);

        $this->company = $this->company('Tasneem Machinery', tradePortal: true, attributes: ['signatory_name' => 'Afsar', 'signatory_title' => 'Proprietor', 'phone' => '01700000000']);
        $this->cashBox = $this->in($this->company, fn (): Account => Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => true]));
        $this->manager = $this->tradeUser([$this->company]);
        $this->headers = $this->bearer($this->tokenFor($this->manager));
    }

    // ---- Permissions and companies --------------------------------------

    public function test_each_page_needs_its_trade_permission_and_a_trade_company(): void
    {
        $id = $this->company->id;
        $challan = $this->in($this->company, fn (): DeliveryChallan => app(DeliveryChallanService::class)->create(['buyer_name' => 'Rahim', 'items' => [['description' => 'Gift']]]));
        $customer = $challan->customer;
        $product = $this->in($this->company, fn (): Product => $this->product('Feeder', 3));

        // Trade Home only: every Sales / Dues / Stock endpoint says no.
        $clerk = $this->tradeUser([$this->company], ['trade.access'], 'trade_home_only');
        $clerkHeaders = $this->bearer($this->tokenFor($clerk));

        foreach ([
            '/api/v1/app/office/trade/challans',
            '/api/v1/app/office/trade/challans/new',
            "/api/v1/app/office/trade/challans/{$id}/{$challan->id}",
            "/api/v1/app/office/trade/challans/{$id}/{$challan->id}/pdf",
            '/api/v1/app/office/trade/dues',
            "/api/v1/app/office/trade/dues/{$id}/{$customer->id}",
            '/api/v1/app/office/trade/stock',
        ] as $url) {
            $this->getJson($url, $clerkHeaders)->assertStatus(403)->assertJsonPath('error', 'no_permission');
        }

        foreach ([
            "/api/v1/app/office/trade/challans/{$id}" => ['buyer_name' => 'X'],
            "/api/v1/app/office/trade/challans/{$id}/{$challan->id}/cancel" => ['reason' => 'Wrong buyer'],
            "/api/v1/app/office/trade/dues/{$id}/{$customer->id}/receive" => ['against' => 'old', 'amount' => 5],
            "/api/v1/app/office/trade/stock/{$id}" => ['name' => 'X'],
            "/api/v1/app/office/trade/stock/{$id}/{$product->id}/correct" => ['stock' => 1, 'reason' => 'Shelf'],
        ] as $url => $body) {
            $this->postJson($url, $body, $clerkHeaders)->assertStatus(403);
        }

        // Each permission opens only its own page, as on the web.
        $seller = $this->tradeUser([$this->company], ['trade.access', 'trade.sales'], 'trade_seller');
        $sellerHeaders = $this->bearer($this->tokenFor($seller));
        $this->getJson('/api/v1/app/office/trade/challans', $sellerHeaders)->assertOk();
        $this->getJson('/api/v1/app/office/trade/dues', $sellerHeaders)->assertStatus(403);
        $this->getJson('/api/v1/app/office/trade/stock', $sellerHeaders)->assertStatus(403);

        // A company outside the person's Trade Portal companies, and another company's challan.
        $outside = $this->company('Outside', tradePortal: true);
        $theirs = $this->in($outside, fn (): DeliveryChallan => app(DeliveryChallanService::class)->create(['buyer_name' => 'Stranger', 'items' => [['description' => 'Gift']]]));
        $this->getJson("/api/v1/app/office/trade/challans?company={$outside->id}", $this->headers)->assertStatus(404)->assertJsonPath('error', 'not_found');
        $this->getJson("/api/v1/app/office/trade/challans/{$outside->id}/{$theirs->id}", $this->headers)->assertStatus(404);
        $this->getJson("/api/v1/app/office/trade/challans/{$id}/{$theirs->id}", $this->headers)->assertStatus(404);
        $this->postJson("/api/v1/app/office/trade/challans/{$id}/{$theirs->id}/cancel", ['reason' => 'Not mine at all'], $this->headers)->assertStatus(404);
        $this->assertFalse($theirs->refresh()->isCancelled());

        // Ordinary staff without trade.access, and an investor token.
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true, 'password' => self::PASSWORD]);
        $staff->companies()->sync([$this->company->id => ['role' => 'sales_staff', 'is_default' => true]]);
        $this->getJson('/api/v1/app/office/trade/challans', $this->bearer($this->tokenFor($staff->fresh())))->assertStatus(403);

        $investor = $this->investorAccount($this->company('Beta', attributes: ['investor_portal_enabled' => true, 'investor_portal_domain' => 'investor-m2.test']));
        $this->getJson('/api/v1/app/office/trade/stock', $this->bearer($this->tokenFor($investor)))->assertStatus(403)->assertJsonPath('error', 'wrong_side');
    }

    // ---- Sales -----------------------------------------------------------

    public function test_a_challan_is_written_seen_paid_given_serials_printed_and_cancelled_from_the_app(): void
    {
        $id = $this->company->id;
        [$machine, $cam] = $this->in($this->company, fn (): array => [$this->product('Knitting machine', 5, 'set'), $this->product('CAM', 2000)]);
        $purchase = $this->in($this->company, function () use ($machine): Purchase {
            $supplier = Supplier::query()->create(['name' => 'Hengli']);
            $purchase = Purchase::query()->create(['supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(), 'status' => 'draft']);
            $purchase->items()->create(['product_id' => $machine->id, 'quantity' => 2, 'unit_cost' => 1, 'total_cost' => 2]);

            return $purchase;
        });
        $this->in($this->company, fn () => MachineSerial::query()->create(['product_id' => $machine->id, 'purchase_id' => $purchase->id, 'serial_number' => 'SN-001']));

        // The form starts as the web form does.
        $this->getJson('/api/v1/app/office/trade/challans/new', $this->headers)
            ->assertOk()
            ->assertJsonPath('challan_number', '001')
            ->assertJsonPath('authorised_name', 'Afsar')
            ->assertJsonPath('authorised_designation', 'Proprietor')
            ->assertJsonPath('accounts.0.id', $this->cashBox->id)
            ->assertJsonFragment(['id' => $machine->id, 'name' => 'Knitting machine', 'unit' => 'set', 'stock' => 5]);

        $form = [
            'challan_number' => '026',
            'challan_date' => now()->toDateString(),
            'buyer_name' => 'Madina Knitwear',
            'buyer_address' => 'Narayanganj',
            'items' => [
                ['product_id' => $machine->id, 'description' => 'Rib + Interlock', 'quantity' => 2, 'unit' => 'set', 'unit_price' => 750000],
                ['product_id' => $cam->id, 'description' => 'CAM', 'quantity' => 864, 'unit' => 'pcs', 'remarks' => 'Att. M/C'],
            ],
            'advance_amount' => 100000,
            'cash_amount' => 800000,
            'payment_account_id' => $this->cashBox->id,
            'cheque_number' => '3097332',
            'due_terms' => 'Within 2 months',
        ];

        // The form's total and due lines come from the server.
        $this->postJson('/api/v1/app/office/trade/challans/preview', $form, $this->headers)
            ->assertOk()
            ->assertJsonPath('total', '1500000.00')
            ->assertJsonPath('due', '600000.00');

        $created = $this->postJson("/api/v1/app/office/trade/challans/{$id}", $form, $this->headers)
            ->assertCreated()
            ->assertJsonPath('challan.challan_number', '026')
            ->assertJsonPath('challan.total', '1500000.00')
            ->assertJsonPath('challan.due_now', '600000.00')
            ->assertJsonPath('challan.paid_so_far', '900000.00')
            ->assertJsonPath('challan.status', 'given')
            ->assertJsonPath('challan.can.receive', true)
            ->assertJsonPath('challan.can.serials', true)
            ->assertJsonPath('challan.can.cancel', true)
            ->assertJsonCount(2, 'challan.payments')
            ->assertJsonPath('challan.items.0.line_total', '1500000.00')
            ->assertJsonPath('challan.serial_options.0.label', 'SN-001 — Knitting machine');
        $challanId = (int) $created->json('challan.id');

        // The same result as the web service: stock out, the due on the buyer.
        $challan = $this->in($this->company, fn (): DeliveryChallan => DeliveryChallan::query()->findOrFail($challanId));
        $this->assertSame(3, (int) $machine->refresh()->stock);
        $this->assertSame(1136, (int) $cam->refresh()->stock);
        $this->assertSame(600000.0, $this->in($this->company, fn (): float => $challan->dueNow()));
        $this->assertSame(600000.0, (float) $this->in($this->company, fn () => Customer::query()->where('name', 'Madina Knitwear')->value('current_balance')));

        // The list (and its filters) shows what the web table shows.
        $this->getJson('/api/v1/app/office/trade/challans', $this->headers)
            ->assertOk()
            ->assertJsonPath('rows.0.id', $challanId)
            ->assertJsonPath('rows.0.due', '600000.00')
            ->assertJsonPath('rows.0.status', 'given');
        $this->getJson('/api/v1/app/office/trade/challans?with_due=1', $this->headers)->assertJsonCount(1, 'rows');
        $this->getJson('/api/v1/app/office/trade/challans?status=cancelled', $this->headers)->assertJsonCount(0, 'rows');
        $this->getJson('/api/v1/app/office/trade/challans?q=Madina', $this->headers)->assertJsonCount(1, 'rows');

        // Receive money: more than the due is refused with the service's words.
        $this->postJson("/api/v1/app/office/trade/challans/{$id}/{$challanId}/receive", ['amount' => 700000, 'date' => now()->toDateString(), 'account_id' => $this->cashBox->id], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused')
            ->assertJsonPath('message', __('Enter an amount from 1 up to the due (:due).', ['due' => number_format(600000, 2)]));
        $this->postJson("/api/v1/app/office/trade/challans/{$id}/{$challanId}/receive", ['amount' => 200000, 'date' => now()->toDateString()], $this->headers)
            ->assertStatus(422);
        $this->postJson("/api/v1/app/office/trade/challans/{$id}/{$challanId}/receive", ['amount' => 200000, 'date' => now()->toDateString(), 'account_id' => $this->cashBox->id, 'note' => 'Cheque DBBL'], $this->headers)
            ->assertOk()
            ->assertJsonPath('message', __('Money received'))
            ->assertJsonPath('challan.due_now', '400000.00')
            ->assertJsonCount(3, 'challan.payments');

        // Serial numbers on the challan.
        $serial = $this->in($this->company, fn (): MachineSerial => MachineSerial::query()->where('serial_number', 'SN-001')->firstOrFail());
        $this->postJson("/api/v1/app/office/trade/challans/{$id}/{$challanId}/serials", ['serials' => [$serial->id]], $this->headers)
            ->assertOk()
            ->assertJsonPath('challan.items.0.serials', 'SN-001')
            ->assertJsonPath('challan.serial_options.0.chosen', true);
        $this->assertSame($challanId, (int) $serial->refresh()->delivery_challan_id);

        // Print: the challan page as a PDF.
        $pdf = $this->get("/api/v1/app/office/trade/challans/{$id}/{$challanId}/pdf", $this->headers)->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->assertStringContainsString('delivery-challan-026.pdf', (string) $pdf->headers->get('Content-Disposition'));

        // Cancel: a reason of at least 5 letters; the goods go back and the serials are free.
        $this->postJson("/api/v1/app/office/trade/challans/{$id}/{$challanId}/cancel", ['reason' => 'no'], $this->headers)->assertStatus(422);
        $this->postJson("/api/v1/app/office/trade/challans/{$id}/{$challanId}/cancel", ['reason' => 'Written for the wrong buyer'], $this->headers)
            ->assertOk()
            ->assertJsonPath('message', __('Challan cancelled'))
            ->assertJsonPath('challan.status', 'cancelled')
            ->assertJsonPath('challan.due_now', '0.00')
            ->assertJsonPath('challan.can.cancel', false)
            ->assertJsonPath('challan.can.receive', false);
        $this->assertSame(5, (int) $machine->refresh()->stock);
        $this->assertNull($serial->refresh()->delivery_challan_id);
        $this->getJson('/api/v1/app/office/trade/challans?status=cancelled', $this->headers)->assertJsonCount(1, 'rows');
    }

    public function test_a_challan_is_refused_with_the_web_reasons(): void
    {
        $id = $this->company->id;
        $machine = $this->in($this->company, fn (): Product => $this->product('Knitting machine', 1, 'set'));

        // Not enough stock: refused by name, nothing written.
        $this->postJson("/api/v1/app/office/trade/challans/{$id}", [
            'challan_number' => '001', 'challan_date' => now()->toDateString(), 'buyer_name' => 'Rahim',
            'items' => [['product_id' => $machine->id, 'description' => 'Machine', 'quantity' => 2, 'unit_price' => 100]],
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused')
            ->assertJsonPath('message', __('Not enough ":item" in stock: :stock left, :quantity on this challan.', ['item' => 'Knitting machine', 'stock' => 1, 'quantity' => 2]));

        // Money paid without saying where it went.
        $this->postJson("/api/v1/app/office/trade/challans/{$id}", [
            'challan_number' => '001', 'challan_date' => now()->toDateString(), 'buyer_name' => 'Rahim',
            'items' => [['product_id' => $machine->id, 'description' => 'Machine', 'quantity' => 1, 'unit_price' => 100]],
            'cash_amount' => 50,
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('message', __('Choose where the money went.'));

        // The form's own checks: buyer name and a line are needed, a future date is refused.
        $this->postJson("/api/v1/app/office/trade/challans/{$id}", ['challan_number' => '001', 'challan_date' => now()->addDay()->toDateString()], $this->headers)
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['buyer_name', 'items', 'challan_date']]);

        $this->assertSame(0, $this->in($this->company, fn (): int => DeliveryChallan::query()->count()));
        $this->assertSame(1, (int) $machine->refresh()->stock);
    }

    // ---- Dues ------------------------------------------------------------

    public function test_dues_list_and_receive_money_against_a_challan_or_the_old_due(): void
    {
        $id = $this->company->id;
        [$customer, $challan] = $this->in($this->company, function (): array {
            $customer = Customer::query()->create(['name' => 'Rahim Knit', 'phone' => '01811111111', 'opening_balance' => 50000, 'current_balance' => 50000]);
            $machine = $this->product('Machine', 2, 'set');
            $challan = app(DeliveryChallanService::class)->create([
                'customer_id' => $customer->id, 'buyer_name' => 'Rahim Knit',
                'items' => [['product_id' => $machine->id, 'description' => 'Machine', 'quantity' => 1, 'unit_price' => 300000]],
            ]);
            Customer::query()->create(['name' => 'Paid Up', 'current_balance' => 0]);

            return [$customer->refresh(), $challan];
        });

        $this->getJson('/api/v1/app/office/trade/dues', $this->headers)
            ->assertOk()
            ->assertJsonPath('total', '350000.00')
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.name', 'Rahim Knit')
            ->assertJsonPath('rows.0.due', '350000.00')
            ->assertJsonPath('accounts.0.name', 'Cash box');
        $this->getJson('/api/v1/app/office/trade/dues?q=0181', $this->headers)->assertJsonCount(1, 'rows');

        // The "For" choices are the web's (DueResource::againstOptions()).
        $expected = $this->in($this->company, fn (): array => app(DeliveryChallanService::class)->againstOptions($customer));
        $this->getJson("/api/v1/app/office/trade/dues/{$id}/{$customer->id}", $this->headers)
            ->assertOk()
            ->assertJsonPath('against', collect($expected)->map(fn ($label, $key): array => ['key' => (string) $key, 'label' => $label])->values()->all());

        // An account is needed; an unknown "for" is refused.
        $this->postJson("/api/v1/app/office/trade/dues/{$id}/{$customer->id}/receive", ['against' => (string) $challan->id, 'amount' => 1000, 'date' => now()->toDateString()], $this->headers)
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/trade/dues/{$id}/{$customer->id}/receive", ['against' => '99999', 'amount' => 1000, 'date' => now()->toDateString(), 'account_id' => $this->cashBox->id], $this->headers)
            ->assertStatus(422)->assertJsonPath('message', __('Choose what the money is for.'));

        $this->postJson("/api/v1/app/office/trade/dues/{$id}/{$customer->id}/receive", ['against' => (string) $challan->id, 'amount' => 300000, 'date' => now()->toDateString(), 'account_id' => $this->cashBox->id], $this->headers)
            ->assertOk()
            ->assertJsonPath('message', __('Money received'))
            ->assertJsonPath('due', '50000.00');
        $this->postJson("/api/v1/app/office/trade/dues/{$id}/{$customer->id}/receive", ['against' => DeliveryChallanService::OLD_DUE, 'amount' => 50000, 'date' => now()->toDateString(), 'account_id' => $this->cashBox->id], $this->headers)
            ->assertOk()
            ->assertJsonPath('due', '0.00');

        $this->assertSame(0.0, $this->in($this->company, fn (): float => $challan->refresh()->dueNow()));
        $this->getJson('/api/v1/app/office/trade/dues', $this->headers)->assertJsonCount(0, 'rows')->assertJsonPath('total', '0.00');
    }

    // ---- Stock -----------------------------------------------------------

    public function test_stock_list_new_item_edit_and_count_correction(): void
    {
        $id = $this->company->id;
        $this->in($this->company, function (): void {
            $low = $this->product('Needle', 4);
            $low->forceFill(['reorder_level' => 10])->save();
            $this->product('Machine', 6, 'set');
            Product::query()->create(['name' => 'C&F cost', 'sku' => 'CF-1', 'sale_price' => 0, 'price' => 0, 'is_active' => true, 'status' => Product::STATUS_COMING_SOON]);
        });

        $this->getJson('/api/v1/app/office/trade/stock', $this->headers)
            ->assertOk()
            ->assertJsonPath('low_count', 1)
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.name', 'Machine')
            ->assertJsonPath('rows.1.is_low', true);
        $this->getJson('/api/v1/app/office/trade/stock?low=1', $this->headers)->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.name', 'Needle');

        // New item: the form's checks, then the item with its opening stock in the ledger.
        $this->postJson("/api/v1/app/office/trade/stock/{$id}", ['unit' => 'pcs'], $this->headers)
            ->assertStatus(422)->assertJsonStructure(['errors' => ['name', 'sale_price']]);
        $created = $this->postJson("/api/v1/app/office/trade/stock/{$id}", ['name' => 'Needle VO 71', 'unit' => 'pcs', 'sale_price' => 12, 'reorder_level' => 100, 'opening_stock' => 500], $this->headers)
            ->assertCreated()
            ->assertJsonPath('item.stock', 500)
            ->assertJsonPath('item.sale_price', '12.00');
        $item = $this->in($this->company, fn (): Product => Product::query()->findOrFail($created->json('item.id')));
        $this->assertStringStartsWith('TRD-', $item->sku);
        $this->assertSame('opening', $this->in($this->company, fn () => StockMovement::query()->where('product_id', $item->id)->value('type')));

        // Edit the details; the count is not touched.
        $this->postJson("/api/v1/app/office/trade/stock/{$id}/{$item->id}/update", ['name' => 'Needle VO 71-A', 'unit' => 'pcs', 'sale_price' => 15, 'reorder_level' => 50], $this->headers)
            ->assertOk()
            ->assertJsonPath('item.name', 'Needle VO 71-A')
            ->assertJsonPath('item.reorder_level', 50)
            ->assertJsonPath('item.stock', 500);

        // Correct the count: a reason is needed.
        $this->postJson("/api/v1/app/office/trade/stock/{$id}/{$item->id}/correct", ['stock' => 480], $this->headers)->assertStatus(422);
        $this->postJson("/api/v1/app/office/trade/stock/{$id}/{$item->id}/correct", ['stock' => 480, 'reason' => 'Counted the shelf'], $this->headers)
            ->assertOk()
            ->assertJsonPath('message', __('Stock corrected'))
            ->assertJsonPath('item.stock', 480);
        $this->assertSame(480, (int) $item->refresh()->stock);
    }

    // ---- Helpers ---------------------------------------------------------

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    private function product(string $name, int $stock, string $unit = 'pcs'): Product
    {
        $product = Product::query()->create(['name' => $name, 'sku' => 'T-'.uniqid(), 'unit' => $unit, 'sale_price' => 0, 'price' => 0, 'is_active' => true]);
        $product->setStockFromProductForm($stock);

        return $product->refresh();
    }

    /**
     * @param  list<Company>  $companies
     * @param  list<string>|null  $permissions
     */
    private function tradeUser(array $companies, ?array $permissions = null, string $slug = 'trade_manager_m2'): User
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
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01711000999']);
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
