<?php

namespace Tests\Feature;

use App\Filament\Pages\Inbox;
use App\Filament\Pages\WhatsAppWebLogin;
use App\Jobs\AiAutoReplyJob;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\ConversationMessage;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\AiReplyService;
use App\Services\Crm\AiSettingsService;
use App\Services\Crm\ConversationMessengerService;
use App\Services\Crm\SalesFollowUpService;
use App\Services\WhatsAppWeb\WhatsAppWebSendPolicy;
use App\Services\WhatsAppWeb\WhatsAppWebSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Replies from the ERP on a QR-linked number: off by default, only answers, stopped at the first warning. */
class WhatsAppWebSendingTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'bridge-webhook-secret-0123456789abcdef';

    private Company $company;

    private ConversationChannel $channel;

    private User $admin;

    /** What the fake bridge answers to a message: null = queued, else a reason code (HTTP 409). */
    private ?string $bridgeRefuses = null;

    /** A bridge that has not been redeployed: it reports no send queue. */
    private bool $oldBridge = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://erp.example.com']);
        Cache::flush();

        $this->company = Company::query()->create([
            'name' => 'Gift Co', 'slug' => 'gift-co', 'invoice_prefix' => 'GC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'domain' => 'shop.example.com', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        app(WhatsAppWebSettingsService::class)->save($this->company, ['bridge_url' => 'https://bridge.test', 'api_key' => 'bridge-api-key-0123456789abcdef']);

        $this->channel = ConversationChannel::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'provider' => 'whatsapp', 'connection_type' => 'web', 'web_status' => 'connected',
            'external_id' => 'web-test-session', 'display_name' => 'Sales WhatsApp', 'app_secret' => self::SECRET,
            'auto_create_leads' => true, 'is_active' => true,
        ]);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        Http::fake([
            'bridge.test/sessions/web-test-session/messages' => fn () => $this->bridgeRefuses === null
                ? Http::response(['status' => 'queued', 'position' => 1], 202)
                : Http::response(['error' => $this->bridgeRefuses], 409),
            'bridge.test/*' => fn () => Http::response(['id' => 'web-test-session', 'status' => 'connected', 'qr' => null, 'phone' => '8801711000000', 'history_progress' => 100,
                ...($this->oldBridge ? [] : ['sending' => ['paused' => null, 'queued' => 0, 'sent_last_hour' => 0, 'sent_last_day' => 0]])], 200),
        ]);
    }

    private function turnOn(bool $ai = false): void
    {
        $this->channel->forceFill(['web_send_enabled' => true, 'web_ai_enabled' => $ai])->save();
    }

    private function event(string $type, array $data)
    {
        $body = json_encode(['type' => $type, 'session_id' => 'web-test-session', 'data' => $data]);

        $response = $this->call('POST', "/webhooks/whatsapp-web/{$this->channel->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BRIDGE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
        ], $body);
        app(CompanyContext::class)->set($this->company);

        return $response->assertOk();
    }

    private function live(string $id, array $overrides = []): Conversation
    {
        $this->event('messages', ['history' => false, 'messages' => [array_merge([
            'kind' => 'message', 'id' => $id, 'chat_jid' => '8801812345678@s.whatsapp.net', 'chat_phone' => '8801812345678',
            'from_me' => false, 'push_name' => 'Rahim', 'timestamp' => now()->timestamp, 'type' => 'text', 'body' => 'দাম কত?',
            'media' => null, 'quoted_id' => null,
        ], $overrides)]]);

        return Conversation::query()->where('channel_id', $this->channel->id)->sole();
    }

    private function reply(Conversation $conversation, string $body = 'জ্বি ভাই, বলছি।'): ConversationMessage
    {
        return app(ConversationMessengerService::class)->send($conversation, $body, $this->admin);
    }

    private function assertRefused(Conversation $conversation, string $reason): void
    {
        try {
            $this->reply($conversation);
            $this->fail('The message should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertSame($reason, $exception->errors()['body'][0]);
        }
    }

    /** @return list<Request> requests handed to the bridge's send queue */
    private function handedToBridge(): array
    {
        return Http::recorded(fn (Request $request): bool => str_starts_with($request->url(), 'https://bridge.test/') && str_ends_with($request->url(), '/messages'))
            ->map(fn (array $pair): Request => $pair[0])->values()->all();
    }

    public function test_nothing_is_sent_until_replies_are_turned_on_for_the_number(): void
    {
        $this->assertRefused($this->live('IN1'), __('Replies from the ERP are off for this number. Reply from the WhatsApp Business app on your phone.'));
        $this->assertSame([], $this->handedToBridge());
    }

    public function test_a_staff_reply_waits_in_the_bridge_queue_and_is_marked_sent_when_the_bridge_says_so(): void
    {
        $this->turnOn();
        $conversation = $this->live('IN1');

        $message = $this->reply($conversation);

        $this->assertSame('sending', $message->delivery_status);
        $id = Str::afterLast($message->external_message_id, ':');
        $request = $this->handedToBridge()[0];
        $this->assertSame([$id, '8801812345678@s.whatsapp.net', 'text', 'জ্বি ভাই, বলছি।'], [$request['id'], $request['to'], $request['type'], $request['text']]);
        $this->assertSame(['gap_seconds' => 8, 'per_hour' => 60, 'per_day' => 300], $request['limits']);

        // WhatsApp echoes the sent message back through the bridge: it is not saved a second time.
        $this->live($id, ['from_me' => true, 'push_name' => null, 'body' => 'জ্বি ভাই, বলছি।']);
        $this->assertSame(2, ConversationMessage::query()->count());

        $this->event('send_status', ['id' => $id, 'status' => 'sent', 'reason' => null]);
        $this->assertSame('sent', $message->fresh()->delivery_status);
    }

    public function test_a_message_the_bridge_refuses_fails_without_any_fallback_and_can_be_retried_by_a_person(): void
    {
        $this->turnOn();
        $conversation = $this->live('IN1');
        $this->bridgeRefuses = 'duplicate';

        $message = $this->reply($conversation);

        $this->assertSame('failed', $message->delivery_status);
        $this->assertSame(__('The same message was just sent in this chat.'), data_get($message->raw_payload, 'error.message'));
        Http::assertSentCount(1); // the bridge only: no SMS, no Meta

        $this->bridgeRefuses = null;
        $retried = app(ConversationMessengerService::class)->retry($message, $this->admin);
        $this->assertSame('sending', $retried->delivery_status);
        $this->assertNotSame($this->handedToBridge()[0]['id'], $this->handedToBridge()[1]['id']);
    }

    public function test_a_pause_the_bridge_did_not_report_is_still_recorded(): void
    {
        $this->turnOn();
        $conversation = $this->live('IN1');
        $this->bridgeRefuses = 'paused';

        $this->assertSame('failed', $this->reply($conversation)->delivery_status);
        $this->assertSame('paused', $this->channel->fresh()->web_send_pause_reason);
    }

    public function test_only_a_customer_who_wrote_within_24_hours_and_has_not_said_stop_can_be_answered(): void
    {
        $this->turnOn();

        $conversation = $this->live('IN1', ['timestamp' => now()->subHours(25)->timestamp]);
        $this->assertRefused($conversation, __('The customer wrote more than 24 hours ago. Reply from the WhatsApp Business app on your phone.'));

        $conversation = $this->live('IN2', ['body' => 'আমাকে আর মেসেজ দিবেন না।']);
        $this->assertNotNull($conversation->opted_out_at);
        $this->assertRefused($conversation, __('This customer asked to stop messages.'));

        $conversation->forceFill(['opted_out_at' => null])->save();
        $conversation->messages()->where('direction', 'incoming')->delete();
        $this->assertRefused($conversation, __('Only a chat the customer started can be answered.'));
        $this->assertSame([], $this->handedToBridge());
    }

    public function test_the_stop_rule_reads_the_message_strictly(): void
    {
        foreach (['stop', 'STOP!', 'Unsubscribe', 'স্টপ', 'msg diben na', 'আর মেসেজ পাঠাবেন না ভাই'] as $body) {
            $this->assertTrue(WhatsAppWebSendPolicy::asksToStop($body), $body);
        }

        foreach (['নন স্টপ ডেলিভারি হবে?', 'bus stop er pashe', 'দাম কত?', 'বন্ধ কবে থাকে?'] as $body) {
            $this->assertFalse(WhatsAppWebSendPolicy::asksToStop($body), $body);
        }
    }

    public function test_broadcasts_follow_ups_and_automatic_notices_are_never_sent_on_it(): void
    {
        $this->turnOn(ai: true);
        $conversation = $this->live('IN1');

        foreach ([['meta' => ['source' => 'broadcast']], ['meta' => ['source' => 'sales_follow_up']], []] as $automation) {
            try {
                app(ConversationMessengerService::class)->send($conversation, 'Offer!', null, 'text', null, $automation);
                $this->fail('The message should have been refused.');
            } catch (ValidationException $exception) {
                $this->assertSame(__('A QR-linked number only answers the customer. Broadcasts, follow-ups and automatic notices are not sent on it.'), $exception->errors()['body'][0]);
            }
        }

        $this->assertNull(app(SalesFollowUpService::class)->schedule($conversation));
        $this->assertSame([], $this->handedToBridge());
    }

    public function test_a_message_typed_on_the_phone_takes_the_chat_from_the_ai(): void
    {
        Queue::fake([AiAutoReplyJob::class]);
        $this->turnOn(ai: true);
        $this->live('IN1');
        Queue::assertPushed(AiAutoReplyJob::class, 1);

        $conversation = $this->live('PHONE1', ['from_me' => true, 'push_name' => null, 'body' => 'আমি দেখছি']);

        $this->assertTrue($conversation->isHumanMode());
        $this->assertFalse($conversation->ai_enabled);
        $this->assertDatabaseHas('conversation_mode_events', ['conversation_id' => $conversation->id, 'source' => 'phone_reply']);
    }

    public function test_the_ai_is_asked_only_about_a_fresh_message_on_a_number_with_ai_on(): void
    {
        Queue::fake([AiAutoReplyJob::class]);

        $this->turnOn();
        $conversation = $this->live('IN1');
        $this->turnOn(ai: true);
        $this->live('IN2', ['timestamp' => now()->subMinutes(30)->timestamp]); // replayed after an outage
        $this->event('messages', ['history' => true, 'messages' => [['kind' => 'message', 'id' => 'OLD1', 'chat_jid' => '8801812345678@s.whatsapp.net',
            'chat_phone' => '8801812345678', 'from_me' => false, 'push_name' => 'Rahim', 'timestamp' => now()->timestamp, 'type' => 'text', 'body' => 'x', 'media' => null, 'quoted_id' => null]]]);
        Queue::assertNothingPushed();
        $this->assertFalse($conversation->fresh()->ai_enabled);

        $this->live('IN3');
        Queue::assertPushed(AiAutoReplyJob::class, 1);
        $this->assertTrue($conversation->fresh()->ai_enabled);
    }

    public function test_the_ai_answer_goes_through_the_bridge_with_the_company_minimum_quantity(): void
    {
        Queue::fake([AiAutoReplyJob::class]);
        app(AiSettingsService::class)->save($this->company, 'messaging', [...AiSettingsService::DEFAULTS, 'enabled' => true, 'api_key' => 'key', 'model' => 'claude-test', 'min_order_quantity' => 12]);
        $this->company->refresh();
        $product = Product::query()->create(['name' => 'Gift Box', 'sku' => 'GB-1', 'price' => 100, 'sale_price' => 100, 'cost_price' => 60, 'stock' => 500, 'unit' => 'pcs', 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE]);
        $this->turnOn(ai: true);
        $conversation = $this->live('IN1', ['body' => 'Gift Box dam koto?']);

        $tool = fn (string $name, array $input): array => ['content' => [['type' => 'tool_use', 'id' => 'tu_'.uniqid(), 'name' => $name, 'input' => $input]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]];
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($tool('lookup_product', ['query' => 'Gift Box']))
            ->push($tool('submit_reply', ['answer' => 'ok', 'reply_keys' => ['product:'.$product->id, 'moq:'.$product->id], 'language' => 'bn', 'confidence' => 0.95, 'needs_human' => false]))]);

        app(AiReplyService::class)->maybeReply($conversation);

        $message = $conversation->messages()->where('generated_by', 'ai')->sole();
        $this->assertSame('sending', $message->delivery_status);
        $this->assertStringContainsString('১২', $message->body);
        $this->assertCount(1, $this->handedToBridge());
        $this->assertSame($message->body, $this->handedToBridge()[0]['text']);
    }

    public function test_a_warning_from_whatsapp_pauses_the_number_until_a_super_admin_resumes_it(): void
    {
        $this->turnOn();
        $conversation = $this->live('IN1');
        $message = $this->reply($conversation);

        $this->event('send_status', ['id' => Str::afterLast($message->external_message_id, ':'), 'status' => 'failed', 'reason' => 'restricted']);
        $this->event('send_paused', ['reason' => 'restricted']);

        $this->assertSame('failed', $message->fresh()->delivery_status);
        $this->assertSame('restricted', $this->channel->fresh()->web_send_pause_reason);
        $this->assertRefused($conversation, __('Sending is paused: :reason', ['reason' => __('WhatsApp restricted this number.')]));

        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->id]);
        Livewire::test(WhatsAppWebLogin::class)->callAction('resumeSending', arguments: ['channel' => $this->channel->id]);

        $this->assertNull($this->channel->fresh()->web_send_paused_at);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/resume'));
    }

    public function test_an_ai_answer_that_is_not_sent_goes_to_the_team(): void
    {
        $this->turnOn(ai: true);
        Queue::fake([AiAutoReplyJob::class]);
        $conversation = $this->live('IN1');
        $message = app(ConversationMessengerService::class)->send($conversation, 'জ্বি', null, 'text', null, ['meta' => ['web_auto_reply' => true]]);

        $this->event('send_status', ['id' => Str::afterLast($message->external_message_id, ':'), 'status' => 'failed', 'reason' => 'expired']);

        $this->assertTrue($conversation->fresh()->isHumanMode());
    }

    public function test_being_logged_out_pauses_sending(): void
    {
        $this->turnOn();

        $this->event('connection', ['status' => 'logged_out', 'phone' => null]);

        $this->assertSame('logged_out', $this->channel->fresh()->web_send_pause_reason);
    }

    public function test_turning_replies_on_needs_the_risk_to_be_accepted(): void
    {
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->id]);

        Livewire::test(WhatsAppWebLogin::class)
            ->callAction('enableReplies', data: ['accept' => false], arguments: ['channel' => $this->channel->id])
            ->assertHasActionErrors(['accept']);
        $this->assertFalse($this->channel->fresh()->web_send_enabled);

        Livewire::test(WhatsAppWebLogin::class)
            ->callAction('enableReplies', data: ['accept' => true], arguments: ['channel' => $this->channel->id])
            ->assertHasNoActionErrors()
            ->callAction('enableAi', arguments: ['channel' => $this->channel->id])
            ->callAction('sendLimits', data: ['gap_seconds' => 20, 'per_hour' => 30, 'per_day' => 200], arguments: ['channel' => $this->channel->id]);

        $channel = $this->channel->fresh();
        $this->assertTrue($channel->web_send_enabled);
        $this->assertTrue($channel->web_ai_enabled);
        $this->assertSame($this->admin->id, (int) $channel->web_send_accepted_by);
        $this->assertSame(['gap_seconds' => 20, 'per_hour' => 30, 'per_day' => 200], $channel->webSendLimits());

        Livewire::test(WhatsAppWebLogin::class)->callAction('disableReplies', arguments: ['channel' => $this->channel->id]);
        $this->assertFalse($this->channel->fresh()->web_ai_enabled);
    }

    public function test_replies_stay_off_while_the_bridge_is_too_old_to_send(): void
    {
        $this->oldBridge = true;
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->id]);

        Livewire::test(WhatsAppWebLogin::class)
            ->callAction('enableReplies', data: ['accept' => true], arguments: ['channel' => $this->channel->id])
            ->assertNotified(__('Could not reach the bridge'));

        $this->assertFalse($this->channel->fresh()->web_send_enabled);
    }

    public function test_a_chat_that_cannot_be_answered_here_offers_the_phones_whatsapp_but_never_after_stop(): void
    {
        $conversation = $this->live('IN1');
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->id]);
        $link = 'https://wa.me/8801812345678';

        // Replies are off for the number: one slim line, a note button and the phone's WhatsApp.
        Livewire::test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSeeHtml('zz-reply-blocked')
            ->assertSee(__('Reply from the phone'))
            ->assertSeeHtml($link);

        $this->turnOn();
        Livewire::test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertDontSeeHtml('zz-reply-blocked')
            ->assertDontSeeHtml($link);

        $this->channel->forceFill(['web_send_enabled' => false])->save();
        $this->live('IN2', ['body' => 'stop']);

        Livewire::test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertDontSeeHtml($link);
    }

    public function test_the_inbox_says_why_a_chat_cannot_be_answered_and_can_undo_a_stop(): void
    {
        $this->turnOn();
        $conversation = $this->live('IN1', ['body' => 'stop']);
        $this->actingAs($this->admin)->withSession(['current_company_id' => $this->company->id]);

        Livewire::test(Inbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSee(__('This customer asked to stop messages.'))
            ->assertSee(__('AI auto-reply off'))
            ->assertDontSee(__('AI is handling this chat'))
            ->call('allowMessagesAgain')
            ->assertDontSee(__('This customer asked to stop messages.'))
            ->set('replyBody', 'জ্বি ভাই')
            ->call('sendReply')
            ->assertHasNoErrors();

        $this->assertSame('sending', $conversation->messages()->where('direction', 'outgoing')->sole()->delivery_status);
    }
}
