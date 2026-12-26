<?php

namespace Tests\Feature;

use App\Models\ChatOrderLink;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\ConversationMessage;
use App\Models\Product;
use App\Services\CompanyContext;
use App\Services\Crm\AiReplyService;
use App\Services\Crm\AiSettingsService;
use App\Services\Crm\ConversationMessengerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The wholesale chat flow: price with photos, "which and how many", and the minimum order quantity. */
class AiWholesaleFlowTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://erp.example.com']);
        Cache::flush();
        $this->company = Company::query()->create(['name' => 'Gift Co', 'slug' => 'gift-co', 'invoice_prefix' => 'GC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'domain' => 'shop.example.com', 'is_active' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->save();
        $this->product = Product::query()->create(['name' => 'Gift Box', 'sku' => 'GB-1', 'price' => 100, 'sale_price' => 100, 'cost_price' => 60, 'stock' => 500, 'moq' => 12, 'unit' => 'pcs', 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE, 'image' => 'https://cdn.example.com/box.jpg']);
    }

    private function save(array $extra = []): void
    {
        app(AiSettingsService::class)->save($this->company, 'messaging', [...AiSettingsService::DEFAULTS, 'enabled' => true, 'api_key' => 'key', 'model' => 'claude-test', ...$extra]);
        $this->company->refresh();
    }

    private function chat(string $body): Conversation
    {
        $channel = ConversationChannel::query()->firstOrCreate(
            ['provider' => 'whatsapp', 'external_id' => 'phone-id'],
            ['display_name' => 'WhatsApp', 'access_token' => 'token', 'connection_type' => 'coexistence', 'is_active' => true],
        );
        $conversation = Conversation::query()->create([
            'channel_id' => $channel->id, 'provider' => 'whatsapp', 'external_contact_id' => '8801700000001',
            'contact_phone' => '8801700000001', 'contact_name' => 'Rahim', 'status' => 'open', 'ai_enabled' => true,
        ]);
        $conversation->messages()->create(['direction' => 'incoming', 'type' => 'text', 'body' => $body, 'external_message_id' => 'wamid.in', 'sent_at' => now()]);

        return $conversation->fresh();
    }

    private function tool(string $name, array $input): array
    {
        return ['content' => [['type' => 'tool_use', 'id' => 'tu_'.uniqid(), 'name' => $name, 'input' => $input]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]];
    }

    /** @param list<array{0: string, 1: array<string, mixed>}> $calls the model's tool calls, in order */
    private function answer(Conversation $conversation, array $calls): void
    {
        $sequence = Http::sequence();
        foreach ($calls as [$name, $input]) {
            $sequence->push($this->tool($name, $input));
        }
        Http::fake([
            'api.anthropic.com/*' => $sequence,
            'graph.facebook.com/*' => fn (Request $request) => Http::response(['messages' => [['id' => 'wamid.'.uniqid()]]]),
        ]);
        app(AiReplyService::class)->maybeReply($conversation);
    }

    /** @return list<ConversationMessage> */
    private function sent(Conversation $conversation): array
    {
        return $conversation->messages()->where('direction', 'outgoing')->orderBy('id')->get()->all();
    }

    private function submit(array $keys, array $extra = []): array
    {
        return ['submit_reply', ['answer' => 'ok', 'reply_keys' => $keys, 'language' => 'bn', 'confidence' => 0.95, 'needs_human' => false, ...$extra]];
    }

    public function test_a_price_answer_asks_which_product_and_how_many_and_is_followed_by_the_photo(): void
    {
        $this->save(['proactive_mode_enabled' => true, 'whatsapp_product_photos_enabled' => true]);
        $conversation = $this->chat('gift box er price koto');

        $this->answer($conversation, [
            ['lookup_product', ['name' => 'Gift Box']],
            $this->submit(['product:'.$this->product->id], ['prompt_key' => 'product_quantity']),
        ]);

        [$text, $photo] = $this->sent($conversation);
        $this->assertStringContainsString('১০০ টাকা', $text->body);
        $this->assertStringContainsString('আপনি কোন প্রোডাক্টটা নিতে চাচ্ছেন এবং কত পিস নিবেন?', $text->body);
        $this->assertSame('image', $photo->type);
        $this->assertSame('https://cdn.example.com/box.jpg', $photo->media_path);
        $this->assertStringContainsString('Gift Box', $photo->body);
        $this->assertSame(ConversationMessengerService::CARDS_KIND, data_get($photo->ai_meta, 'kind'));
    }

    public function test_no_photo_is_sent_while_the_switch_is_off(): void
    {
        $conversation = $this->chat('gift box er price koto');

        $this->answer($conversation, [
            ['lookup_product', ['name' => 'Gift Box']],
            $this->submit(['product:'.$this->product->id]),
        ]);

        $this->assertCount(1, $this->sent($conversation));
    }

    public function test_a_quantity_below_the_minimum_gets_the_condition_and_no_order_link(): void
    {
        $conversation = $this->chat('gift box 5 pc nibo');

        $this->answer($conversation, [
            ['create_order_link', ['items' => [['product_id' => $this->product->id, 'quantity' => 5]]]],
            $this->submit(['moq:'.$this->product->id]),
        ]);

        $this->assertSame(0, ChatOrderLink::query()->count());
        $this->assertSame('আমাদের মিনিমাম অর্ডার কোয়ান্টিটি ১২ পিস।', $this->sent($conversation)[0]->body);
    }

    public function test_an_order_link_without_a_quantity_starts_at_the_minimum(): void
    {
        $conversation = $this->chat('gift box nibo');

        $this->answer($conversation, [
            ['lookup_product', ['name' => 'Gift Box']],
            ['create_order_link', ['items' => [['product_id' => $this->product->id]]]],
            $this->submit(['moq:'.$this->product->id]),
        ]);

        $this->assertSame(12, ChatOrderLink::query()->sole()->prefill['items'][0]['quantity']);
    }
}
