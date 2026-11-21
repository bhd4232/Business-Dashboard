<?php

namespace Tests\Feature;

use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Resources\Vouchers\Pages\ViewVoucher;
use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\FundSource;
use App\Models\ResellerPayoutRequest;
use App\Models\StorefrontSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\ResellerPayoutService;
use App\Services\VoucherService;
use App\Services\VoucherShareService;
use App\Services\VoucherTrashService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request (2026-11-20): every debit voucher that waits to be paid can be shared as a signed link to its PDF.
 * The link stops working once the voucher is paid (and when it is rejected, cancelled or removed); the account
 * number is shown in full.
 */
class VoucherShareTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $admin;

    protected FundSource $fundSource;

    protected ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create(['name' => 'Share Co', 'slug' => 'share-co', 'invoice_prefix' => 'SHR', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $account = Account::query()->create(['name' => 'Main Bank', 'type' => 'bank', 'opening_balance' => 100000]);
        $this->fundSource = FundSource::query()->create(['name' => 'Main', 'type' => 'owner_investment', 'account_id' => $account->id]);
        $this->category = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent', 'is_active' => true]);
    }

    public function test_only_a_debit_voucher_that_waits_to_be_paid_can_be_shared(): void
    {
        $shares = app(VoucherShareService::class);
        $voucher = $this->debit();

        $this->assertTrue($shares->isShareable($voucher));
        $voucher->update(['status' => Voucher::STATUS_VERIFIED]);
        $this->assertTrue($shares->isShareable($voucher->fresh()));

        foreach ([Voucher::STATUS_APPROVED, Voucher::STATUS_REJECTED, Voucher::STATUS_CANCELLED] as $status) {
            $voucher->update(['status' => $status]);
            $this->assertFalse($shares->isShareable($voucher->fresh()), $status);
        }

        $credit = Voucher::query()->create(['voucher_number' => 'CV-1', 'type' => Voucher::TYPE_CREDIT, 'status' => Voucher::STATUS_PENDING, 'transaction_type' => 'customer_payment', 'amount' => 10, 'submitted_by' => $this->admin->id]);
        $this->assertFalse($shares->isShareable($credit));
        $this->get($this->shareUrl($credit))->assertNotFound();
    }

    public function test_the_signed_link_opens_the_pdf_without_signing_in_and_a_changed_link_is_refused(): void
    {
        $voucher = $this->debit();
        $url = app(VoucherShareService::class)->url($voucher);

        $response = $this->get($url)->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());

        // Not signed, or changed after signing: refused.
        $this->get(route('vouchers.share', ['voucher' => $voucher->getKey()]))->assertForbidden();
        $this->get($url.'&x=1')->assertForbidden();
        $this->get(str_replace('/vouchers/'.$voucher->getKey().'/', '/vouchers/'.($voucher->getKey() + 1).'/', $url))->assertForbidden();
    }

    public function test_the_link_stops_working_once_the_voucher_is_paid_rejected_cancelled_or_removed(): void
    {
        $this->actingAs($this->admin);
        $service = app(VoucherService::class);
        $shares = app(VoucherShareService::class);

        $paid = $this->debit(10);
        $rejected = $this->debit(20);
        $cancelled = $this->debit(30);
        $removed = $this->debit(40);
        $urls = collect([$paid, $rejected, $cancelled, $removed])->mapWithKeys(fn (Voucher $voucher): array => [$voucher->getKey() => $shares->url($voucher)]);

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        // A request without a signed-in company (the public link above) leaves no company set: the next actions run in ours.
        app(CompanyContext::class)->set($this->company);
        $service->approve($paid, $this->admin);
        $service->reject($rejected, 'Wrong supplier', $this->admin);
        $service->cancel($cancelled);
        app(VoucherTrashService::class)->trash($removed, $this->admin);

        $this->get($urls[$paid->getKey()])->assertStatus(410)->assertSee('This voucher has been paid');
        $this->get($urls[$rejected->getKey()])->assertStatus(410)->assertSee('This voucher was rejected');
        $this->get($urls[$cancelled->getKey()])->assertStatus(410)->assertSee('This voucher was cancelled');
        $this->get($urls[$removed->getKey()])->assertStatus(410)->assertSee('This voucher was removed');
        // The closed page shows nothing of the payment.
        $this->get($urls[$paid->getKey()])->assertDontSee('Main Bank');
    }

    public function test_a_reseller_payout_voucher_shows_the_whole_account_number_and_is_closed_when_the_request_is_paid(): void
    {
        StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'is_published' => true, 'theme_color' => '#0F766E']);
        $reseller = new Customer(['name' => 'Rima', 'business_name' => 'Rima Fashion', 'phone' => '01712000000', 'reseller_status' => 'approved', 'is_active' => true]);
        $reseller->company_id = $this->company->getKey();
        $reseller->save();
        $request = ResellerPayoutRequest::query()->create(['customer_id' => $reseller->getKey(), 'amount' => 4600, 'method' => 'bkash', 'account_details' => '01712 345678']);
        $voucher = app(ResellerPayoutService::class)->openVoucher($request);
        $this->assertNotNull($voucher);
        $shares = app(VoucherShareService::class);
        $url = $shares->url($voucher);

        $to = $shares->payTo($voucher);
        $this->assertSame('Rima Fashion', $to['name']);
        $this->assertSame('01712 345678', $to['account']);
        $html = view('vouchers.share-pdf', ['voucher' => $voucher->load(['supplier', 'customer', 'account', 'expenseCategory', 'submitter', 'company']), 'company' => ['name' => 'Share Co'], 'currency' => 'BDT', 'to' => $to])->render();
        $this->assertStringContainsString('bKash · 01712 345678', $html);
        $this->assertStringContainsString('Rima Fashion', $html);
        $this->assertStringContainsString($voucher->voucher_number, $html);
        $this->assertStringContainsString('4,600', $html);
        $this->get($url)->assertOk();

        // The payer fills in the voucher and approves it: the request is paid, and the link is closed.
        $voucher->update(['account_id' => $this->fundSource->account_id, 'expense_category_id' => $this->category->id, 'transaction_id' => 'TX77']);
        app(VoucherService::class)->approve($voucher->fresh(), $this->admin);

        $this->assertSame(ResellerPayoutRequest::STATUS_PAID, $request->fresh()->status);
        $this->get($url)->assertStatus(410)->assertSee('This voucher has been paid');
    }

    public function test_the_message_names_the_voucher_amount_and_who_to_pay_and_the_link_opens_in_the_sharers_language(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Karim Traders', 'phone' => '01811000000']);
        $voucher = $this->debit(2500, ['supplier_id' => $supplier->getKey(), 'transaction_type' => 'supplier_payment']);
        $shares = app(VoucherShareService::class);

        app()->setLocale('bn');
        $url = $shares->url($voucher);
        $message = $shares->message($voucher, $url);

        $this->assertStringContainsString('lang=bn', $url);
        $this->assertStringContainsString($voucher->voucher_number, $message);
        $this->assertStringContainsString('Karim Traders', $message);
        $this->assertStringContainsString($url, $message);

        // Closed in Bangla for the person the Bangla link was sent to.
        app()->setLocale('en');
        $voucher->update(['status' => Voucher::STATUS_APPROVED]);
        $this->get($url)->assertStatus(410)->assertSee('এই ভাউচার পরিশোধ হয়ে গেছে');
    }

    public function test_the_share_button_is_on_the_voucher_list_and_page_only_while_it_waits_to_be_paid(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->getKey()]);
        $waiting = $this->debit(900);
        $done = $this->debit(800);
        app(VoucherService::class)->approve($done, $this->admin);

        Livewire::test(ListVouchers::class)
            ->assertTableActionVisible('share', $waiting)
            ->assertTableActionHidden('share', $done)
            ->mountTableAction('share', $waiting)
            ->assertMountedActionModalSeeHtml('data-share-message')
            ->assertMountedActionModalSee([$waiting->voucher_number, 'vouchers/'.$waiting->getKey().'/share']);

        Livewire::test(ViewVoucher::class, ['record' => $waiting->getKey()])->assertActionVisible('share');
        Livewire::test(ViewVoucher::class, ['record' => $done->getKey()])->assertActionHidden('share');
    }

    protected function debit(float $amount = 1000, array $extra = []): Voucher
    {
        return app(VoucherService::class)->submit([
            'type' => Voucher::TYPE_DEBIT,
            'transaction_type' => 'business_expense',
            'amount' => $amount,
            'fund_source_id' => $this->fundSource->id,
            'account_id' => $this->fundSource->account_id,
            'expense_category_id' => $this->category->id,
            'confirmation_source' => 'manual',
            'purpose' => 'Test payment',
        ] + $extra, $this->admin);
    }

    protected function shareUrl(Voucher $voucher): string
    {
        return URL::signedRoute('vouchers.share', ['voucher' => $voucher->getKey()]);
    }
}
