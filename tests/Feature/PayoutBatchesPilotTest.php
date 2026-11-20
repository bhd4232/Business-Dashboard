<?php

namespace Tests\Feature;

use App\Filament\Resources\PayoutBatches\Pages\ListPayoutBatches;
use App\Filament\Resources\PayoutBatches\Pages\ViewPayoutBatch;
use App\Models\Company;
use App\Models\PayoutBatch;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PayoutBatchesPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Batch Pilot Co',
            'slug' => 'batch-pilot-'.uniqid(),
            'invoice_prefix' => 'BPC'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_payout_batches_use_compact_rows_and_a_phone_card(): void
    {
        $batch = PayoutBatch::query()->create([
            'company_id' => $this->company->id,
            'batch_number' => 7,
            'payout_date' => now()->toDateString(),
            'created_by' => auth()->id(),
        ]);
        $batch->forceFill(['item_count' => 2, 'total_amount' => 45000])->save();

        Livewire::test(ListPayoutBatches::class)
            ->assertOk()
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-batch-card')
            ->assertSee('Batch #7')
            ->assertSee('Draft')
            ->assertCanSeeTableRecords([$batch])
            ->searchTable('7')
            ->assertCanSeeTableRecords([$batch]);
    }

    public function test_the_batch_view_uses_identity_and_detail_cards(): void
    {
        $batch = PayoutBatch::query()->create([
            'company_id' => $this->company->id,
            'batch_number' => 8,
            'payout_date' => now()->toDateString(),
            'created_by' => auth()->id(),
        ]);
        $batch->forceFill(['item_count' => 0, 'total_amount' => 0])->save();

        Livewire::test(ViewPayoutBatch::class, ['record' => $batch->getRouteKey()])
            ->assertOk()
            ->assertSeeHtml('zz-pd-head')
            ->assertSeeHtml('zz-pd-facts')
            ->assertSeeHtml('zz-pd-grid')
            ->assertSee('Payout batch')
            ->assertSee('Batch #8')
            ->assertSee('Batch details')
            ->assertSee('Payment');
    }
}
