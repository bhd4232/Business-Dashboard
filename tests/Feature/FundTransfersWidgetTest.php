<?php

namespace Tests\Feature;

use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Widgets\FundTransfersWidget;
use App\Models\Account;
use App\Models\Company;
use App\Models\FundTransfer;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FundTransfersWidgetTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Account $from;

    private Account $to;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Fund Transfer Co', 'slug' => 'fund-transfer-co', 'invoice_prefix' => 'FTC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->from = Account::query()->create(['name' => 'Main Bank', 'type' => 'bank', 'opening_balance' => 10000]);
        $this->to = Account::query()->create(['name' => 'Petty Cash', 'type' => 'cash', 'opening_balance' => 0]);
    }

    private function transfer(string $number, string $status = FundTransfer::STATUS_PENDING): FundTransfer
    {
        $transfer = FundTransfer::query()->create([
            'company_id' => $this->company->getKey(),
            'transfer_number' => $number,
            'from_account_id' => $this->from->getKey(),
            'to_account_id' => $this->to->getKey(),
            'amount' => 500,
            'transaction_cost' => 10,
            'requested_by' => $this->user->getKey(),
        ]);

        if ($status !== FundTransfer::STATUS_PENDING) {
            $transfer->forceFill(['status' => $status])->save();
        }

        return $transfer->refresh();
    }

    public function test_the_fold_shows_a_live_summary_and_opens_to_compact_rows(): void
    {
        $this->transfer('FT-WIDGET-1');

        Livewire::test(FundTransfersWidget::class)
            ->assertSet('isOpen', false)
            ->assertSee('Fund Transfers')
            ->assertSee('1 pending')
            ->assertSee('1 this month')
            ->assertSee('zz-ft-widget', escape: false)
            ->assertSee('zz-ft-body', escape: false)
            ->assertSee('type=fund_transfer', escape: false)
            ->call('toggle')
            ->assertSet('isOpen', true)
            ->assertSee('FT-WIDGET-1')
            ->assertSee('Main Bank')
            ->assertSee('Petty Cash')
            ->assertSee('Approve')
            ->assertSee('Reject');
    }

    public function test_view_all_expands_the_fold_beyond_the_first_five_rows(): void
    {
        foreach (range(1, 6) as $index) {
            $this->transfer("FT-PAGE-{$index}");
        }

        Livewire::test(FundTransfersWidget::class)
            ->assertSee('View all')
            ->assertDontSee('FT-PAGE-1')
            ->call('showAllTransfers')
            ->assertSet('showAll', true)
            ->assertSee('FT-PAGE-1');
    }

    public function test_a_status_deep_link_opens_the_fold_and_filters_the_rows(): void
    {
        $this->transfer('FT-PENDING');
        $this->transfer('FT-APPROVED', FundTransfer::STATUS_APPROVED);

        Livewire::test(FundTransfersWidget::class, ['ftStatus' => FundTransfer::STATUS_APPROVED])
            ->assertSet('isOpen', true)
            ->assertSee('zz-ft-filter', escape: false)
            ->assertSee('Approved')
            ->assertSee('FT-APPROVED')
            ->assertDontSee('FT-PENDING');
    }

    public function test_the_fold_approves_a_pending_transfer_through_its_action(): void
    {
        $transfer = $this->transfer('FT-APPROVE-ME');

        Livewire::test(FundTransfersWidget::class)
            ->mountAction('approve', arguments: ['transfer' => $transfer->getKey()])
            ->assertActionMounted('approve')
            ->callMountedAction();

        $this->assertSame(FundTransfer::STATUS_APPROVED, $transfer->fresh()->status);
    }

    public function test_the_new_transfer_link_opens_the_fund_transfer_voucher_form(): void
    {
        Livewire::withQueryParams(['type' => Voucher::FORM_TYPE_FUND_TRANSFER])
            ->test(CreateVoucher::class)
            ->assertFormSet(['type' => Voucher::FORM_TYPE_FUND_TRANSFER]);
    }
}
