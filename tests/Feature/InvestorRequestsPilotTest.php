<?php

namespace Tests\Feature;

use App\Filament\Resources\InvestorRequests\Pages\ListInvestorRequests;
use App\Models\Company;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\InvestorRequest;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvestorRequestsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private InvestorPortalAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Request Pilot Co',
            'slug' => 'request-pilot-'.uniqid(),
            'invoice_prefix' => 'RPC'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $investor = Investor::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Support Person',
            'phone' => '01887654321',
            'nid_number' => '1989123456789',
        ]);

        $this->account = InvestorPortalAccount::query()->create([
            'company_id' => $this->company->id,
            'investor_id' => $investor->id,
            'name' => $investor->name,
            'phone' => $investor->phone,
            'status' => InvestorPortalAccount::STATUS_ACTIVE,
        ]);
    }

    public function test_the_request_queue_uses_compact_rows_and_phone_cards(): void
    {
        $request = $this->request([
            'type' => InvestorRequest::TYPE_SUPPORT,
            'message' => 'How much profit did the project make?',
        ]);

        Livewire::test(ListInvestorRequests::class)
            ->assertOk()
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-request-card')
            ->assertSee('Support Person')
            ->assertSee('Question / support')
            ->assertSee('Pending')
            ->assertSee('How much profit did the project make?')
            ->assertCanSeeTableRecords([$request]);
    }

    public function test_a_decided_request_shows_its_decision_note_on_the_phone_card(): void
    {
        $request = $this->request([
            'type' => InvestorRequest::TYPE_SUPPORT,
            'message' => 'Please call me.',
        ]);
        $request->forceFill([
            'status' => InvestorRequest::STATUS_REJECTED,
            'admin_note' => 'We called this morning.',
            'decided_at' => now(),
        ])->save();

        Livewire::test(ListInvestorRequests::class)
            ->filterTable('status', InvestorRequest::STATUS_REJECTED)
            ->assertSeeHtml('zz-request-card')
            ->assertSee('Note to the investor')
            ->assertSee('We called this morning.');
    }

    public function test_reject_stays_available_under_the_row_menu(): void
    {
        $request = $this->request([
            'type' => InvestorRequest::TYPE_SUPPORT,
            'message' => 'Please call me.',
        ]);

        Livewire::test(ListInvestorRequests::class)
            ->callTableAction('reject', $request, data: ['admin_note' => 'We called this morning.'])
            ->assertHasNoTableActionErrors();

        $request->refresh();
        $this->assertSame(InvestorRequest::STATUS_REJECTED, $request->status);
        $this->assertSame('We called this morning.', $request->admin_note);
    }

    private function request(array $attributes): InvestorRequest
    {
        return InvestorRequest::query()->create([
            'company_id' => $this->company->id,
            'portal_account_id' => $this->account->id,
            'investor_id' => $this->account->investor_id,
            'message' => 'Request message',
            ...$attributes,
        ]);
    }
}
