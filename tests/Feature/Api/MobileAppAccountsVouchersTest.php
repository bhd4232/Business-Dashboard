<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\VoucherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Accounts Center phase 3 (docs/mobile-app/ACCOUNTS-PLAN.md): the waiting vouchers and the web Voucher
 * list's Verify / Approve / Reject through VoucherService, with the web's own permissions and rules.
 */
class MobileAppAccountsVouchersTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 9700;

    private Company $company;

    private Account $cash;

    private User $submitter;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);

        $this->company = $this->company('Tasneem Trading');
        $this->submitter = $this->staff([$this->company], ['voucher.create', 'voucher.view'], 'voucher_maker');
        $this->cash = $this->in($this->company, fn (): Account => Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 50000, 'is_active' => true]));
    }

    public function test_the_list_needs_a_voucher_permission_and_an_own_company(): void
    {
        $id = $this->company->id;
        $this->voucher(Voucher::TYPE_DEBIT, 'owner_withdrawal', 1200);

        $none = $this->bearer($this->staff([$this->company], ['ims.office.access', 'accounts.view'], 'no_vouchers'));
        $this->getJson("/api/v1/app/office/accounts/{$id}/vouchers", $none)->assertStatus(403)->assertJsonPath('error', 'no_permission');

        // Any voucher.* opens the list (as the web Voucher page), but gives no button it does not hold.
        $viewer = $this->bearer($this->staff([$this->company], ['voucher.view'], 'voucher_viewer'));
        $this->getJson("/api/v1/app/office/accounts/{$id}/vouchers", $viewer)->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('amount', '1200.00')
            ->assertJsonPath('items.0.can', ['verify' => false, 'approve' => false, 'reject' => false]);
        $voucherId = $this->getJson("/api/v1/app/office/accounts/{$id}/vouchers", $viewer)->json('items.0.id');
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$voucherId}/approve", [], $viewer)->assertStatus(403);
        $this->assertSame(Voucher::STATUS_PENDING, Voucher::query()->withoutGlobalScopes()->find($voucherId)->status);

        // Another company → 404; another company's voucher through this company → 404.
        $outside = $this->company('Outside Co');
        $boss = $this->bearer($this->staff([$this->company], ['voucher.view', 'voucher.verify', 'voucher.approve', 'voucher.reject'], 'voucher_boss'));
        $this->getJson("/api/v1/app/office/accounts/{$outside->id}/vouchers", $boss)->assertNotFound();
        $theirs = $this->in($outside, function () use ($outside): Voucher {
            $account = Account::query()->create(['name' => 'Their cash', 'type' => 'cash', 'opening_balance' => 1000, 'is_active' => true]);

            return app(VoucherService::class)->submit(['type' => Voucher::TYPE_DEBIT, 'transaction_type' => 'owner_withdrawal', 'amount' => 10, 'account_id' => $account->id], $this->submitter);
        });
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$theirs->id}/approve", [], $boss)->assertNotFound();
        $this->assertSame(Voucher::STATUS_PENDING, $theirs->fresh()->status);
    }

    public function test_verify_approve_and_reject_follow_the_voucher_service(): void
    {
        $id = $this->company->id;
        $boss = $this->bearer($this->staff([$this->company], ['voucher.view', 'voucher.verify', 'voucher.approve', 'voucher.reject'], 'voucher_boss'));
        $debit = $this->voucher(Voucher::TYPE_DEBIT, 'owner_withdrawal', 5000);
        $credit = $this->voucher(Voucher::TYPE_CREDIT, 'capital_investment', 20000);
        $third = $this->voucher(Voucher::TYPE_DEBIT, 'owner_withdrawal', 700);

        $list = $this->getJson("/api/v1/app/office/accounts/{$id}/vouchers", $boss)->assertOk()->assertJsonPath('count', 3);
        $rows = collect($list->json('items'))->keyBy('id');
        // A credit voucher is verified before it is approved (VoucherService::approve()).
        $this->assertSame(['verify' => true, 'approve' => false, 'reject' => true], $rows[$credit->id]['can']);
        $this->assertSame(['verify' => true, 'approve' => true, 'reject' => true], $rows[$debit->id]['can']);

        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$credit->id}/approve", [], $boss)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$credit->id}/verify", [], $boss)->assertOk()
            ->assertJsonPath('voucher.status', Voucher::STATUS_VERIFIED)
            ->assertJsonPath('voucher.can.approve', true);
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$credit->id}/approve", [], $boss)->assertOk()->assertJsonPath('voucher.status', Voucher::STATUS_APPROVED);

        // The debit straight from pending, as the web allows; the money leaves the account.
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$debit->id}/approve", [], $boss)->assertOk()->assertJsonPath('message', 'Voucher approved.');
        $this->assertSame('65000.00', (string) $this->cash->fresh()->current_balance);

        // Reject needs a reason, and a decided voucher cannot be decided again.
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$third->id}/reject", [], $boss)->assertUnprocessable();
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$third->id}/reject", ['reason' => 'Wrong amount'], $boss)->assertOk()->assertJsonPath('voucher.status', Voucher::STATUS_REJECTED);
        $this->assertSame('Wrong amount', $third->fresh()->rejection_reason);
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$third->id}/approve", [], $boss)->assertStatus(403);

        $this->getJson("/api/v1/app/office/accounts/{$id}/vouchers", $boss)->assertOk()->assertJsonPath('count', 0)->assertJsonPath('items', []);

        // Without voucher.verify the verify call is refused even on a pending voucher.
        $approver = $this->bearer($this->staff([$this->company], ['voucher.approve'], 'voucher_approver'));
        $fourth = $this->voucher(Voucher::TYPE_DEBIT, 'owner_withdrawal', 100);
        $this->postJson("/api/v1/app/office/accounts/{$id}/vouchers/{$fourth->id}/verify", [], $approver)->assertStatus(403);
        $this->assertSame(Voucher::STATUS_PENDING, $fourth->fresh()->status);
    }

    public function test_money_came_in_makes_a_waiting_credit_voucher_through_the_voucher_service(): void
    {
        $id = $this->company->id;
        [$rahim, $karim, $order1, $order2, $other] = $this->in($this->company, function (): array {
            $rahim = Customer::query()->create(['name' => 'Rahim Store', 'phone' => '01711000001', 'address' => 'Dhaka']);
            $karim = Customer::query()->create(['name' => 'Karim Traders', 'phone' => '01811000002', 'address' => 'Khulna']);
            $o1 = Order::query()->create(['customer_id' => $rahim->id, 'customer_name' => 'Rahim Store', 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);
            $o2 = Order::query()->create(['customer_id' => $rahim->id, 'customer_name' => 'Rahim Store', 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);
            $o3 = Order::query()->create(['customer_id' => $karim->id, 'customer_name' => 'Karim Traders', 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);

            return [$rahim, $karim, $o1, $o2, $o3];
        });

        // Only the web's voucher.create permission writes it.
        $viewer = $this->bearer($this->staff([$this->company], ['voucher.view'], 'voucher_viewer'));
        $this->postJson("/api/v1/app/office/accounts/{$id}/money-in", ['account_id' => $this->cash->id, 'amount' => 100], $viewer)->assertStatus(403);
        $this->getJson("/api/v1/app/office/accounts/{$id}/money-in/customers", $viewer)->assertStatus(403);

        $maker = $this->bearer($this->submitter);
        $this->getJson("/api/v1/app/office/accounts/{$id}/money-in/customers?q=0171", $maker)->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', 'Rahim Store');
        $this->getJson("/api/v1/app/office/accounts/{$id}/money-in/customers/{$rahim->id}/invoices", $maker)->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.id', $order2->id);

        // The service's own checks come back as reasons: invoices of two customers are refused.
        $this->postJson("/api/v1/app/office/accounts/{$id}/money-in", [
            'account_id' => $this->cash->id, 'amount' => 3000, 'order_ids' => [$order1->id, $other->id],
        ], $maker)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/accounts/{$id}/money-in", ['account_id' => $this->cash->id, 'amount' => 0], $maker)->assertUnprocessable();

        $saved = $this->postJson("/api/v1/app/office/accounts/{$id}/money-in", [
            'account_id' => $this->cash->id,
            'amount' => 3000,
            'order_ids' => [$order1->id, $order2->id],
            'confirmation_source' => 'whatsapp',
            'transaction_id' => 'BK123',
            'purpose' => 'Paid by bKash',
        ], $maker)->assertCreated()
            ->assertJsonPath('voucher.type', Voucher::TYPE_CREDIT)
            ->assertJsonPath('voucher.status', Voucher::STATUS_PENDING)
            ->assertJsonPath('voucher.transaction_type', 'customer_payment')
            ->assertJsonPath('voucher.party', 'Rahim Store')
            ->assertJsonPath('voucher.amount', '3000.00');

        $voucher = Voucher::query()->withoutGlobalScopes()->find($saved->json('voucher.id'));
        $this->assertSame($rahim->id, (int) $voucher->customer_id);
        $this->assertSame($this->submitter->id, (int) $voucher->submitted_by);
        $this->assertSame([$order1->id, $order2->id], $this->in($this->company, fn (): array => $voucher->orders()->pluck('orders.id')->map(fn ($v): int => (int) $v)->sort()->values()->all()));
        $this->assertStringStartsWith('CV', $voucher->voucher_number);
        // It waits: the money is not in the account until it is verified and approved.
        $this->assertSame('50000.00', (string) $this->cash->fresh()->current_balance);

        // Another company's account, or another company → refused.
        $outside = $this->company('Outside Co');
        $theirCash = $this->in($outside, fn (): Account => Account::query()->create(['name' => 'Their cash', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => true]));
        $this->postJson("/api/v1/app/office/accounts/{$id}/money-in", ['account_id' => $theirCash->id, 'amount' => 50], $maker)->assertStatus(422);
        $this->postJson("/api/v1/app/office/accounts/{$outside->id}/money-in", ['account_id' => $theirCash->id, 'amount' => 50], $maker)->assertNotFound();
        $this->assertSame(1, Voucher::query()->withoutGlobalScopes()->count());

        // The options tell the app whether to offer the button.
        $this->getJson("/api/v1/app/office/accounts/{$id}/options", $this->bearer($this->staff([$this->company], ['voucher.create', 'accounts.view'], 'voucher_accounts')))
            ->assertOk()
            ->assertJsonPath('can.money_in', true)
            ->assertJsonPath('confirmation_sources.1.key', 'whatsapp');
    }

    private function voucher(string $type, string $transactionType, float $amount): Voucher
    {
        return $this->in($this->company, fn (): Voucher => app(VoucherService::class)->submit([
            'type' => $type,
            'transaction_type' => $transactionType,
            'amount' => $amount,
            'account_id' => $this->cash->id,
        ], $this->submitter));
    }

    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    /** @param  list<string>  $permissions */
    private function staff(array $companies, array $permissions, string $slug): User
    {
        // Every office route needs the IMS office permission first; the voucher rules come after it.
        $permissions = array_values(array_unique([...$permissions, 'ims.office.access']));
        UserRole::query()->firstOrCreate(['slug' => $slug], ['name' => 'Role '.$slug, 'permissions' => $permissions, 'is_active' => true]);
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
            'invoice_prefix' => 'AV'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            // An IMS company, as every office route needs (EnsureMobileImsOfficeAccess).
            'ims_enabled' => true,
            'ims_domain' => 'ims-v'.self::$prefix.'.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-v'.self::$prefix.'.test',
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.MobileAppToken::issue($user, 'test phone')[1]];
    }
}
