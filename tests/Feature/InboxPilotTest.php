<?php

namespace Tests\Feature;

use App\Filament\Pages\Inbox;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\ConversationMessage;
use App\Models\CrmAiRun;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Inbox is a layout exception: the chat grid, messages, composer and Livewire
 * workflow stay as they are. This covers the compact shared header, the quiet
 * selected conversation row, the phone-safe thread heading and the Bangla
 * labels added around that existing workspace.
 */
class InboxPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_keeps_the_chat_workspace_with_compact_header_and_bangla_labels(): void
    {
        $company = Company::query()->create([
            'name' => 'Inbox Pilot Co',
            'slug' => 'inbox-pilot-co',
            'invoice_prefix' => 'IPC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin);

        $channel = ConversationChannel::query()->create([
            'provider' => 'whatsapp',
            'external_id' => 'pilot-1001',
            'display_name' => 'Pilot WhatsApp',
            'access_token' => 'pilot-token',
            'app_secret' => 'pilot-secret',
            'verify_token' => 'pilot-verify',
            'is_active' => true,
        ]);

        $conversation = Conversation::query()->create([
            'channel_id' => $channel->getKey(),
            'provider' => 'whatsapp',
            'contact_name' => 'Inbox Pilot Contact',
            'contact_phone' => '01700000001',
            'status' => 'open',
            'assigned_to' => $admin->getKey(),
            'last_message_at' => now(),
        ]);

        ConversationMessage::query()->create([
            'conversation_id' => $conversation->getKey(),
            'direction' => 'incoming',
            'type' => 'text',
            'body' => 'Is the pilot order ready?',
            'delivery_status' => 'delivered',
            'sent_at' => now(),
        ]);

        $this->app->setLocale('bn');

        Livewire::test(Inbox::class)
            ->call('selectConversation', $conversation->getKey())
            ->assertSee(__('Inbox'))
            ->assertSee(__('All channels'))
            ->assertSee(__('Conversations'))
            ->assertSee(__('Conversation Tools'))
            ->assertSee(__('Conversation state'))
            ->assertSee(__('Internal note'))
            ->assertSee(__('Enter to send · Shift+Enter for a new line'))
            ->assertSeeHtml('zz-inbox-thread-panel')
            ->assertSeeHtml('zz-inbox-conversation-card')
            ->assertSeeHtml('is-selected')
            ->assertSeeHtml('data-selected="true"')
            ->assertActionVisible('filterAllChannels')
            ->assertActionHidden('useAiSuggestion');

        $this->app->setLocale('en');
    }

    public function test_the_ai_suggestion_button_shows_only_while_a_draft_is_waiting(): void
    {
        $company = Company::query()->create(['name' => 'Draft Co', 'slug' => 'draft-co', 'invoice_prefix' => 'DRC', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $channel = ConversationChannel::query()->create(['provider' => 'whatsapp', 'external_id' => 'draft-1', 'display_name' => 'Draft WhatsApp', 'is_active' => true]);
        $conversation = Conversation::query()->create(['channel_id' => $channel->getKey(), 'provider' => 'whatsapp', 'contact_name' => 'Draft Contact', 'status' => 'open', 'last_message_at' => now()]);
        $say = fn (string $body): ConversationMessage => ConversationMessage::query()->create(['conversation_id' => $conversation->getKey(), 'direction' => 'incoming', 'type' => 'text', 'body' => $body, 'delivery_status' => 'delivered', 'sent_at' => now()]);
        $question = $say('What is the price?');

        $page = Livewire::test(Inbox::class)->call('selectConversation', $conversation->getKey())->assertActionHidden('useAiSuggestion');

        CrmAiRun::query()->create(['company_id' => $company->getKey(), 'conversation_id' => $conversation->getKey(), 'source_message_id' => $question->getKey(), 'status' => 'suggested', 'suggested_reply' => 'It is 450 taka.']);

        $page->call('checkForChanges')->assertActionVisible('useAiSuggestion')
            ->callAction('useAiSuggestion')->assertSet('replyBody', 'It is 450 taka.')->assertActionHidden('useAiSuggestion');

        // On a phone the same draft is offered above the reply box, because the page header is behind the chat.
        CrmAiRun::query()->create(['company_id' => $company->getKey(), 'conversation_id' => $conversation->getKey(), 'source_message_id' => $question->getKey(), 'status' => 'suggested', 'suggested_reply' => 'It is 460 taka.']);
        $page->call('checkForChanges')->assertSeeHtml('wire:click="applyAiSuggestion"')
            ->call('applyAiSuggestion')->assertSet('replyBody', 'It is 460 taka.')->assertDontSeeHtml('wire:click="applyAiSuggestion"');

        CrmAiRun::query()->create(['company_id' => $company->getKey(), 'conversation_id' => $conversation->getKey(), 'source_message_id' => $question->getKey(), 'status' => 'suggested', 'suggested_reply' => 'Old answer.']);
        $say('And for ten pieces?');

        // the customer wrote again, so the draft no longer answers the chat
        Livewire::test(Inbox::class)->call('selectConversation', $conversation->getKey())->assertActionHidden('useAiSuggestion');
    }

    public function test_below_desktop_width_the_chat_has_a_one_line_header_and_fills_a_phone_without_changing_the_chat_grid(): void
    {
        $view = File::get(resource_path('views/filament/pages/inbox.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('zz-inbox-thread-panel', $view);
        $this->assertStringContainsString('zz-inbox-tools-panel', $view);
        $this->assertStringContainsString("'is-selected' => \$isSelected", $view);
        $this->assertStringContainsString('data-selected="{{ $isSelected ? \'true\' : \'false\' }}"', $view);
        $this->assertStringContainsString('.zz-inbox-thread-panel > .fi-section-header {', $theme);
        $this->assertStringContainsString('class="zz-chat-head xl:hidden"', $view);
        $this->assertStringContainsString('.zz-inbox .zz-chat-head {', $theme);
        $this->assertStringContainsString('.zz-inbox .zz-inbox-thread-pane {', $theme);
        $this->assertStringContainsString('bottom: calc(4.75rem + env(safe-area-inset-bottom, 0px));', $theme);
        $this->assertStringContainsString('.zz-inbox-conversation-card.is-selected {', $theme);
        $this->assertStringContainsString('h-[calc(100dvh-9rem)] min-h-0', $view);
        $this->assertStringContainsString('class="min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto pe-1"', $view);
    }
}
