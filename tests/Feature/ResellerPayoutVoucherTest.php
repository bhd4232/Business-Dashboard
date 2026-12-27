<?php

namespace Tests\Feature;

use App\Filament\Pages\ResellerSettings;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Resources\ResellerPayoutRequests\Pages\ListResellerPayoutRequests;
use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\FundSource;
use App\Models\Order;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutRequest;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\ResellerCommissionService;
use App\Services\ResellerPayoutService;
use App\Services\VoucherService;
use App\Services\VoucherTrashService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request (2026-11-20): a reseller's withdrawal request makes a payout voucher for the person who pays the
 * resellers; when they write "paid" on it (approve it), the request is paid and the reseller sees it.
 */
class ResellerPayoutVoucherTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected User $payer;

    protected User $admin;

    protected FundSource $fundSource;

    protected ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Payout Co', 'slug' => 'payout-co', 'domain' => 'payout-co.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'PAY', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'is_published' => true, 'theme_color' => '#0F766E']);
        app(CompanyContext::class)->set($this->company);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true, 'name' => 'Owner']);
        $this->payer = User::factory()->create(['role' => 'super_admin', 'is_active' => true, 'name' => 'Payer']);
        $account = Account::query()->create(['name' => 'bKash Merchant', 'type' => 'bank', 'opening_balance' => 100000]);
        $this->fundSource = FundSource::query()->create(['name' => 'Reseller Payouts', 'type' => 'owner_investment', 'account_id' => $account->id]);
        $this->category = ExpenseCategory::query()->create(['name' => 'Reseller commission', 'slug' => 'reseller-commission', 'is_active' => true]);

        $customer = new Customer(['name' => 'Rima', 'business_name' => 'Rima Fashion', 'phone' => '01712345678', 'reseller_status' => 'approved', 'is_active' => true]);
        $customer->company_id = $this->company->getKey();
        $customer->save();
        $this->reseller = $customer;

        $order = Order::withoutEvents(fn () => Order::query()->create([
            'company_id' => $this->company->getKey(), 'order_number' => 'P-1', 'customer_id' => $customer->getKey(), 'reseller_customer_id' => $customer->getKey(),
            'customer_name' => 'Buyer', 'order_date' => now()->toDateString(), 'subtotal' => 0, 'discount' => 0, 'vat' => 0, 'shipping_fee' => 0,
            'total_amount' => 0, 'paid_amount' => 0, 'due_amount' => 0, 'status' => 'completed', 'source' => Order::SOURCE_STOREFRONT,
        ]));
        ResellerCommission::query()->create([
            'company_id' => $this->company->getKey(), 'customer_id' => $customer->getKey(), 'order_id' => $order->getKey(),
            'sales_amount' => 10000, 'base_amount' => 0, 'amount' => 10000, 'status' => 'payable', 'payable_at' => now(),
        ]);
    }

    public function test_a_withdrawal_request_makes_a_pending_voucher_for_the_payer_and_holds_the_balance(): void
    {
        StorefrontSetting::query()->update(['reseller_payout_user_id' => $this->payer->getKey()]);

        $request = $this->request(4600);
        $voucher = $request->voucher;

        $this->assertNotNull($voucher);
        $this->assertSame(Voucher::STATUS_PENDING, $voucher->status);
        $this->assertSame(Voucher::TYPE_DEBIT, $voucher->type);
        $this->assertSame('business_expense', $voucher->transaction_type);
        $this->assertSame('4600.00', $voucher->amount);
        $this->assertSame($this->payer->getKey(), $voucher->submitted_by);
        $this->assertSame($this->company->getKey(), $voucher->company_id);
        $this->assertSame('bkash', $voucher->payment_method);
        $this->assertStringContainsString('Rima Fashion', (string) $voucher->purpose);
        $this->assertStringContainsString('01712345678', (string) $voucher->purpose);
        $this->assertStringContainsString('request #'.$request->getKey(), (string) $voucher->purpose);
        // The money is held for the reseller from the moment of the request, as before.
        $this->assertSame(5400.0, app(ResellerCommissionService::class)->balances($this->reseller)['available']);
    }

    public function test_without_a_chosen_payer_the_voucher_goes_to_the_first_super_admin_and_a_missing_payer_never_loses_the_request(): void
    {
        $request = $this->request(1000);
        $this->assertSame($this->admin->getKey(), $request->voucher->submitted_by);

        User::query()->update(['is_active' => false]);
        $second = $this->request(500);

        $this->assertSame(ResellerPayoutRequest::STATUS_REQUESTED, $second->status);
        $this->assertNull($second->voucher_id);
    }

    public function test_the_voucher_starts_from_the_account_and_category_of_the_last_paid_payout(): void
    {
        $first = $this->request(1000);
        $this->actingAs($this->payer);
        $first->voucher->update(['fund_source_id' => $this->fundSource->id, 'account_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id, 'transaction_id' => 'TX1']);
        app(VoucherService::class)->approve($first->voucher, $this->payer);

        $next = $this->request(700)->voucher;

        $this->assertSame($this->fundSource->id, $next->fund_source_id);
        $this->assertSame($this->fundSource->account_id, $next->account_id);
        $this->assertSame($this->category->id, $next->expense_category_id);
    }

    public function test_approving_the_voucher_marks_the_request_paid_with_the_transaction_id_and_the_reseller_sees_it(): void
    {
        $request = $this->request(4600);
        $voucher = $request->voucher;

        // Not before the payer has filled in what Finance and the reseller need.
        $none = ['account_id' => null, 'expense_category_id' => null, 'transaction_id' => null];
        foreach ([[], ['account_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id], ['transaction_id' => 'TX9']] as $partial) {
            $voucher->update([...$none, ...$partial]);
            try {
                app(VoucherService::class)->approve($voucher->fresh(), $this->payer);
                $this->fail('The voucher must not be approved while it lacks the account, category or transaction ID.');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(ResellerPayoutRequest::STATUS_REQUESTED, $request->fresh()->status);

        // The amount must stay what the reseller asked for.
        $voucher->update(['account_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id, 'transaction_id' => 'TX9', 'amount' => 4000]);
        try {
            app(VoucherService::class)->approve($voucher->fresh(), $this->payer);
            $this->fail('A changed amount must be refused.');
        } catch (ValidationException) {
        }

        $voucher->update(['amount' => 4600]);
        app(VoucherService::class)->approve($voucher->fresh(), $this->payer);

        $request->refresh();
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $request->status);
        $this->assertSame('TX9', $request->payment_reference);
        $this->assertNotNull($request->paid_at);
        $this->assertSame($this->payer->getKey(), $request->processed_by);
        $this->assertSame(Voucher::STATUS_APPROVED, $voucher->fresh()->status);
        $balances = app(ResellerCommissionService::class)->balances($this->reseller);
        $this->assertSame(4600.0, $balances['withdrawn']);
        $this->assertSame(5400.0, $balances['available']);
    }

    public function test_a_rejected_cancelled_or_removed_voucher_turns_the_request_down_and_frees_the_balance(): void
    {
        $this->actingAs($this->admin);

        $rejected = $this->request(1000);
        app(VoucherService::class)->reject($rejected->voucher, 'Wrong account number', $this->admin);
        $this->assertSame(ResellerPayoutRequest::STATUS_REJECTED, $rejected->fresh()->status);
        $this->assertSame('Wrong account number', $rejected->fresh()->admin_note);

        $cancelled = $this->request(500);
        app(VoucherService::class)->cancel($cancelled->voucher);
        $this->assertSame(ResellerPayoutRequest::STATUS_REJECTED, $cancelled->fresh()->status);
        $this->assertSame(__('The payout voucher was cancelled.'), $cancelled->fresh()->admin_note);

        $removed = $this->request(300);
        app(VoucherTrashService::class)->trash($removed->voucher, $this->admin);
        $this->assertSame(ResellerPayoutRequest::STATUS_REJECTED, $removed->fresh()->status);
        $this->assertSame(10000.0, app(ResellerCommissionService::class)->balances($this->reseller)['available'] + 0.0);

        // Brought back from Trash while it still waits to be paid: the request waits again.
        app(VoucherTrashService::class)->restore($removed->voucher()->withTrashed()->first(), $this->admin);
        $this->assertSame(ResellerPayoutRequest::STATUS_REQUESTED, $removed->fresh()->status);
        $this->assertNull($removed->fresh()->admin_note);
    }

    public function test_staff_verify_then_approve_from_the_request_list_and_the_account_is_chosen_in_the_approve_window(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
        $pay = $this->request(1200);
        $turn = $this->request(800);
        $this->assertNull($pay->voucher->account_id);

        // Waiting: Verify is there, Approve is not yet, and the old status-only buttons are gone for a request with a voucher.
        Livewire::test(ListResellerPayoutRequests::class)
            ->assertTableActionVisible('verifyVoucher', $pay)
            ->assertTableActionHidden('approveVoucher', $pay)
            ->assertTableActionHidden('markPaid', $pay)
            ->assertTableActionHidden('approve', $pay)
            // The payment must be shown: neither a transaction ID nor a screenshot is refused.
            ->callTableAction('verifyVoucher', $pay, data: ['transaction_id' => '', 'screenshot' => null])
            ->assertHasTableActionErrors();
        $this->assertSame(Voucher::STATUS_PENDING, $pay->fresh()->voucher->status);

        Livewire::test(ListResellerPayoutRequests::class)
            ->callTableAction('verifyVoucher', $pay, data: ['transaction_id' => 'TRX55'])
            ->assertHasNoTableActionErrors();

        $pay->refresh();
        $this->assertSame(Voucher::STATUS_VERIFIED, $pay->voucher->status);
        $this->assertSame('TRX55', $pay->voucher->transaction_id);
        $this->assertSame(ResellerPayoutRequest::STATUS_REQUESTED, $pay->status);

        // Verified: Approve shows, and its window asks for the account and the category the voucher lacks.
        $component = Livewire::test(ListResellerPayoutRequests::class)
            ->assertTableActionHidden('verifyVoucher', $pay)
            ->assertTableActionVisible('approveVoucher', $pay)
            ->mountTableAction('approveVoucher', $pay)
            ->assertMountedActionModalSee('does not say which account');
        // Pressing Approve without choosing an account is refused (the window's fields are required) ...
        $component->callMountedTableAction()->assertHasErrors(['mountedActions.0.data.fund_source_id', 'mountedActions.0.data.expense_category_id']);
        // ... and with the account and the category chosen it goes through.
        $component->setTableActionData(['fund_source_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id])->callMountedTableAction()->assertHasNoTableActionErrors();

        $pay->refresh();
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $pay->status);
        $this->assertSame('TRX55', $pay->payment_reference);
        $this->assertSame(Voucher::STATUS_APPROVED, $pay->voucher->status);
        $this->assertSame($this->fundSource->account_id, $pay->voucher->account_id);

        // Reject works from the same list, through the voucher.
        Livewire::test(ListResellerPayoutRequests::class)->callTableAction('reject', $turn, data: ['admin_note' => 'Number is not a bKash number']);
        $turn->refresh();
        $this->assertSame(ResellerPayoutRequest::STATUS_REJECTED, $turn->status);
        $this->assertSame('Number is not a bKash number', $turn->admin_note);
        $this->assertSame(Voucher::STATUS_REJECTED, $turn->voucher->status);
    }

    public function test_a_screenshot_can_stand_in_for_the_transaction_id_and_the_vouchers_own_approve_asks_for_the_account_too(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
        $request = $this->request(2200);
        $path = $this->company->storageRoot().'/private/voucher-attachments/proof.png';

        // Without a transaction ID or a screenshot the voucher cannot even be verified.
        try {
            app(VoucherService::class)->verify($request->voucher, $this->admin);
            $this->fail('A withdrawal voucher without evidence must not be verified.');
        } catch (ValidationException) {
        }

        app(ResellerPayoutService::class)->verifyWithEvidence($request->fresh(), null, $path, $this->admin);

        $voucher = $request->fresh()->voucher;
        $this->assertSame(Voucher::STATUS_VERIFIED, $voucher->status);
        $this->assertSame(1, $voucher->attachments()->count());
        $this->assertNull($voucher->transaction_id);

        // The Vouchers list's own Approve opens the same account window for a withdrawal voucher.
        Livewire::test(ListVouchers::class)
            ->callTableAction('approve', $voucher, data: ['fund_source_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id])
            ->assertHasNoTableActionErrors();

        $request->refresh();
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $request->status);
        // Only a screenshot was given, so the reseller sees no transaction ID.
        $this->assertNull($request->payment_reference);
    }

    public function test_a_request_made_before_this_change_still_gets_its_voucher_when_staff_mark_it_paid(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
        $old = ResellerPayoutRequest::query()->create(['customer_id' => $this->reseller->getKey(), 'amount' => 900, 'method' => 'nagad', 'account_details' => '01811000000']);
        $this->assertNull($old->voucher_id);

        Livewire::test(ListResellerPayoutRequests::class)
            ->callTableAction('markPaid', $old, data: ['payment_reference' => 'OLD1', 'fund_source_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id])
            ->assertHasNoTableActionErrors();

        $old->refresh();
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $old->status);
        $this->assertSame(Voucher::STATUS_PENDING, $old->voucher->status);
    }

    public function test_the_payer_is_chosen_in_reseller_settings_among_people_who_can_approve_vouchers(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
        app(CompanyContext::class)->set($this->company);
        $clerk = User::factory()->create(['role' => 'staff', 'is_active' => true, 'name' => 'Clerk']);
        $this->company->users()->syncWithoutDetaching([$clerk->getKey() => ['role' => 'staff']]);

        $component = Livewire::test(ResellerSettings::class)
            ->assertFormFieldExists('reseller_payout_user_id', function ($field) use ($clerk): bool {
                $options = $field->getOptions();

                return array_key_exists($this->payer->getKey(), $options) && ! array_key_exists($clerk->getKey(), $options);
            });

        $component->fillForm(['reseller_payout_user_id' => $this->payer->getKey()])->call('save')->assertHasNoFormErrors();
        $this->assertSame($this->payer->getKey(), StorefrontSetting::query()->where('company_id', $this->company->getKey())->value('reseller_payout_user_id'));
    }

    public function test_the_command_makes_the_missing_vouchers_of_waiting_requests_only_with_apply(): void
    {
        StorefrontSetting::query()->update(['reseller_payout_user_id' => $this->payer->getKey()]);
        $waiting = ResellerPayoutRequest::query()->create(['customer_id' => $this->reseller->getKey(), 'amount' => 700, 'method' => 'nagad', 'account_details' => '01811000000']);
        $approved = ResellerPayoutRequest::query()->create(['customer_id' => $this->reseller->getKey(), 'amount' => 300, 'method' => 'bkash', 'account_details' => '01712345678', 'status' => ResellerPayoutRequest::STATUS_APPROVED]);
        $paid = ResellerPayoutRequest::query()->create(['customer_id' => $this->reseller->getKey(), 'amount' => 200, 'method' => 'bkash', 'account_details' => '01712345678', 'status' => ResellerPayoutRequest::STATUS_PAID]);
        $rejected = ResellerPayoutRequest::query()->create(['customer_id' => $this->reseller->getKey(), 'amount' => 100, 'method' => 'bkash', 'account_details' => '01712345678', 'status' => ResellerPayoutRequest::STATUS_REJECTED]);
        $withVoucher = $this->request(400);
        $before = Voucher::withoutGlobalScopes()->count();

        $this->artisan('reseller:open-payout-vouchers')->assertSuccessful()->expectsOutputToContain('Nothing was changed');
        $this->assertSame($before, Voucher::withoutGlobalScopes()->count());
        $this->assertNull($waiting->fresh()->voucher_id);

        $this->artisan('reseller:open-payout-vouchers', ['--apply' => true])->assertSuccessful();

        // The waiting and the approved request got a pending voucher for the payer; the others were left alone.
        $this->assertSame($before + 2, Voucher::withoutGlobalScopes()->count());
        foreach ([$waiting, $approved] as $request) {
            $voucher = $request->fresh()->voucher;
            $this->assertNotNull($voucher);
            $this->assertSame(Voucher::STATUS_PENDING, $voucher->status);
            $this->assertSame($this->payer->getKey(), $voucher->submitted_by);
            $this->assertSame((float) $request->amount, (float) $voucher->amount);
        }
        $this->assertNull($paid->fresh()->voucher_id);
        $this->assertNull($rejected->fresh()->voucher_id);
        $this->assertSame($withVoucher->voucher_id, $withVoucher->fresh()->voucher_id);

        // Run again: nothing is left to make.
        $this->artisan('reseller:open-payout-vouchers', ['--apply' => true])->assertSuccessful()->expectsOutputToContain('already has its voucher');
        $this->assertSame($before + 2, Voucher::withoutGlobalScopes()->count());

        // The new voucher works like any other: the payer fills it in and approves it, and the request is paid.
        $voucher = $waiting->fresh()->voucher;
        $voucher->update(['account_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id, 'transaction_id' => 'OLD7']);
        app(VoucherService::class)->approve($voucher->fresh(), $this->payer);
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $waiting->fresh()->status);
    }

    public function test_the_command_says_so_when_nobody_can_pay_the_waiting_requests(): void
    {
        $request = ResellerPayoutRequest::query()->create(['customer_id' => $this->reseller->getKey(), 'amount' => 700, 'method' => 'nagad', 'account_details' => '01811000000']);
        User::query()->update(['is_active' => false]);

        $this->artisan('reseller:open-payout-vouchers', ['--apply' => true])->assertFailed()->expectsOutputToContain('nobody can pay them');
        $this->assertNull($request->fresh()->voucher_id);
    }

    /** Owner report 2026-12-26: the accounts were there (bKash, Nagad, bank) but the "Paid from" list was empty. */
    public function test_the_approve_window_lists_the_companys_money_accounts_even_when_no_fund_source_exists(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
        FundSource::query()->delete();
        $bkash = Account::query()->create(['name' => 'bKash Personal', 'type' => 'mobile_banking', 'opening_balance' => 10000]);
        $nagad = Account::query()->create(['name' => 'Nagad Personal', 'type' => 'mobile_banking', 'opening_balance' => 10000]);
        $bank = Account::query()->create(['name' => 'City Bank', 'type' => 'bank', 'opening_balance' => 10000]);
        $closed = Account::query()->create(['name' => 'Old Cash Box', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => false]);

        $pay = $this->request(1200);
        $next = $this->request(800);
        app(ResellerPayoutService::class)->verifyWithEvidence($pay->fresh(), 'TRX-9', null, $this->admin);

        $options = null;
        $window = Livewire::test(ListResellerPayoutRequests::class)
            ->mountTableAction('approveVoucher', $pay->fresh())
            ->assertFormFieldExists('fund_source_id', checkFieldUsing: function ($field) use (&$options): bool {
                $options = $field->getOptions();

                return true;
            });

        foreach ([$bkash, $nagad, $bank] as $account) {
            $this->assertSame($account->name, $options[$account->id] ?? null);
        }
        $this->assertArrayNotHasKey($closed->id, $options);
        // The system accounts (stock value, customer due...) are not money anyone pays from.
        $this->assertSame([], array_values(array_intersect(array_keys($options), Account::query()->whereNotNull('system_key')->pluck('id')->all())));

        $window->setTableActionData(['fund_source_id' => $nagad->id, 'expense_category_id' => $this->category->id])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $pay->refresh();
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $pay->status);
        $this->assertSame($nagad->id, $pay->voucher->account_id);
        $this->assertSame($nagad->id, FundSource::query()->findOrFail($pay->voucher->fund_source_id)->account_id);

        // The next withdrawal's window starts on the account that paid last time.
        app(ResellerPayoutService::class)->verifyWithEvidence($next->fresh(), 'TRX-10', null, $this->admin);
        Livewire::test(ListResellerPayoutRequests::class)
            ->mountTableAction('approveVoucher', $next->fresh())
            ->assertTableActionDataSet(['fund_source_id' => $nagad->id, 'expense_category_id' => $this->category->id]);
    }

    /** Owner request 2026-12-27: the account is shown at every approval, on the one used last, and can be changed. */
    public function test_the_account_is_shown_at_every_approval_and_can_be_changed(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
        $nagad = Account::query()->create(['name' => 'Nagad Personal', 'type' => 'mobile_banking', 'opening_balance' => 10000]);
        $details = ['fund_source_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id];

        $first = $this->request(1000);
        app(ResellerPayoutService::class)->verifyWithEvidence($first->fresh(), 'TRX-1', null, $this->admin);
        app(ResellerPayoutService::class)->approveWithDetails($first->fresh(), ['fund_source_id' => $this->fundSource->id, 'expense_category_id' => $details['expense_category_id']], $this->admin);
        $this->travel(5)->minutes();

        // The next voucher already carries that account; the window still shows it, and another can be picked.
        $second = $this->request(700);
        $this->assertSame($this->fundSource->account_id, $second->voucher->account_id);
        app(ResellerPayoutService::class)->verifyWithEvidence($second->fresh(), 'TRX-2', null, $this->admin);
        Livewire::test(ListResellerPayoutRequests::class)
            ->mountTableAction('approveVoucher', $second->fresh())
            ->assertMountedActionModalSee('account chosen below')
            ->assertTableActionDataSet(['fund_source_id' => $this->fundSource->account_id])
            ->setTableActionData(['fund_source_id' => $nagad->id])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $second->refresh();
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $second->status);
        $this->assertSame($nagad->id, $second->voucher->account_id);
        $this->assertSame($nagad->id, FundSource::query()->findOrFail($second->voucher->fund_source_id)->account_id);
        $this->assertSame($this->category->id, $second->voucher->expense_category_id);
        $this->travel(5)->minutes();

        // Left as it is shown, the voucher keeps its fund source, even when the account has an older one.
        $third = $this->request(300);
        $capital = FundSource::query()->create(['name' => 'Owner money', 'type' => 'owner_investment', 'account_id' => $nagad->id]);
        $third->voucher->update(['fund_source_id' => $capital->id, 'account_id' => $nagad->id]);
        app(ResellerPayoutService::class)->verifyWithEvidence($third->fresh(), 'TRX-3', null, $this->admin);
        Livewire::test(ListVouchers::class)
            ->mountTableAction('approve', $third->fresh()->voucher)
            ->assertTableActionDataSet(['fund_source_id' => $nagad->id])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $third->refresh();
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $third->status);
        $this->assertSame($capital->id, $third->voucher->fund_source_id);
        $this->assertSame($nagad->id, $third->voucher->account_id);
    }

    public function test_an_account_without_enough_money_is_refused_and_another_can_still_be_chosen(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
        $empty = Account::query()->create(['name' => 'Empty Nagad', 'type' => 'mobile_banking', 'opening_balance' => 0]);
        $pay = $this->request(1200);
        app(ResellerPayoutService::class)->verifyWithEvidence($pay->fresh(), 'TRX-9', null, $this->admin);

        // From the request list and from the Vouchers list alike.
        Livewire::test(ListResellerPayoutRequests::class)
            ->callTableAction('approveVoucher', $pay->fresh(), data: ['fund_source_id' => $empty->id, 'expense_category_id' => $this->category->id]);
        Livewire::test(ListVouchers::class)
            ->callTableAction('approve', $pay->fresh()->voucher, data: ['fund_source_id' => $empty->id, 'expense_category_id' => $this->category->id]);

        $voucher = $pay->fresh()->voucher;
        $this->assertSame(Voucher::STATUS_VERIFIED, $voucher->status);
        $this->assertNull($voucher->account_id);
        $this->assertSame(ResellerPayoutRequest::STATUS_REQUESTED, $pay->fresh()->status);

        Livewire::test(ListResellerPayoutRequests::class)
            ->callTableAction('approveVoucher', $pay->fresh(), data: ['fund_source_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id])
            ->assertHasNoTableActionErrors();
        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $pay->fresh()->status);
    }

    public function test_the_money_of_another_company_is_neither_listed_nor_accepted(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
        $pay = $this->request(1200);
        app(ResellerPayoutService::class)->verifyWithEvidence($pay->fresh(), 'TRX-9', null, $this->admin);

        $other = Company::query()->create(['name' => 'Other Co', 'slug' => 'other-co', 'domain' => 'other-co.example.test', 'domain_verified' => true, 'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true])->fresh();
        $theirs = app(CompanyContext::class)->within($other, fn (): Account => Account::query()->create(['name' => 'Their bKash', 'type' => 'mobile_banking', 'opening_balance' => 0]));

        // A super admin looking at every company still sees only the accounts of the request's company.
        app(CompanyContext::class)->all();
        Livewire::test(ListResellerPayoutRequests::class)
            ->mountTableAction('approveVoucher', $pay->fresh())
            ->assertFormFieldExists('fund_source_id', checkFieldUsing: fn ($field): bool => ! array_key_exists($theirs->id, $field->getOptions()) && array_key_exists($this->fundSource->account_id, $field->getOptions()));

        $this->expectException(ValidationException::class);
        app(ResellerPayoutService::class)->approveWithDetails($pay->fresh(), ['fund_source_id' => FundSource::forAccount($theirs->id)->id, 'expense_category_id' => $this->category->id], $this->admin);
    }

    protected function request(float $amount): ResellerPayoutRequest
    {
        app(CompanyContext::class)->set($this->company);
        $request = app(ResellerCommissionService::class)->requestPayout($this->reseller, $amount, 'bkash', '01712 345678');
        $this->assertNotNull($request);

        return $request->fresh();
    }
}
