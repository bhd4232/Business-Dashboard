<?php

namespace Tests\Feature;

use App\Filament\Pages\NeedsAttention;
use App\Models\AttentionItem;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Needs attention pilot: compact queue rows and phone cards on the same triage rules. */
class NeedsAttentionPilotTest extends TestCase
{
    use RefreshDatabase;

    private function company(): Company
    {
        $company = Company::query()->create([
            'name' => 'Attention Pilot Co',
            'slug' => 'attention-pilot-co',
            'invoice_prefix' => 'APT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        return $company;
    }

    private function item(Company $company, string $reason = 'complaint'): AttentionItem
    {
        $channel = ConversationChannel::query()->create([
            'provider' => 'messenger',
            'external_id' => 'attention-page-'.$reason,
            'display_name' => 'Attention Page',
            'access_token' => 'test',
            'is_active' => true,
        ]);
        $conversation = Conversation::query()->create([
            'channel_id' => $channel->getKey(),
            'provider' => 'messenger',
            'external_contact_id' => 'psid-'.$reason,
            'contact_name' => 'Pilot Customer',
            'status' => 'open',
            'ai_enabled' => true,
        ]);

        return AttentionItem::query()->create([
            'company_id' => $company->getKey(),
            'conversation_id' => $conversation->getKey(),
            'kind' => 'handover',
            'reason' => $reason,
            'note' => 'Parcel arrived damaged.',
            'opened_at' => now()->subMinutes(12),
            'due_at' => now()->subMinutes(2),
        ]);
    }

    public function test_needs_attention_uses_compact_rows_and_a_phone_card(): void
    {
        $company = $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $item = $this->item($company);

        Livewire::test(NeedsAttention::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$item])
            ->assertSee('Pilot Customer')
            ->assertSee('Parcel arrived damaged.')
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-attention-page')
            ->assertSeeHtml('zz-attention-card')
            ->assertSeeHtml('zz-attention-wait')
            ->assertSeeHtml('fi-grid');
    }

    public function test_needs_attention_labels_and_heading_info_work_in_bangla(): void
    {
        $company = $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->item($company);

        $this->app->setLocale('bn');

        Livewire::test(NeedsAttention::class)
            ->assertOk()
            ->assertSee(__('Needs attention'))
            ->assertSee(__('Customer'))
            ->assertSee(__('Reason'))
            ->assertSee(__('First reply'))
            ->assertSee(__('Still open'))
            ->assertSee(__('Opened :time', ['time' => now()->subMinutes(12)->format('d M, H:i')]), escape: false);

        $this->app->setLocale('en');
    }

    public function test_needs_attention_layout_is_scoped_to_its_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/needs-attention.blade.php'));
        $card = File::get(resource_path('views/filament/needs-attention/card.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('<div class="fi-grid">', $view);
        $this->assertStringContainsString('zz-attention-card', $card);
        $this->assertStringContainsString('zz-attention-wait', $card);
        $this->assertStringContainsString('.zz-attention-page .fi-ta-cell-phone-card,', $theme);
        $this->assertStringContainsString('.zz-attention-page .fi-ta-row > .fi-ta-cell-phone-card {', $theme);
        $this->assertStringContainsString('.zz-attention-page .fi-ta-filter-indicators {', $theme);
    }
}
