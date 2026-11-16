<?php

namespace Tests\Feature;

use App\Filament\Pages\SupportChatSettings;
use App\Http\Controllers\SupportChatController;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\StorefrontSetting;
use App\Models\SupportChatThread;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\AiSettingsService;
use App\Services\SupportChat\SupportChatKnowledge;
use App\Services\SupportChat\SupportChatService;
use App\Services\SupportChat\SupportChatSettingsService;
use App\Services\SupportChat\SupportSurface;
use App\Support\SupportChatWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The support chat on the website and every dashboard
 * (19_SUPPORT_CHAT_PLAN.md): asking for a person gives the surface's number,
 * every surface reads only its own guide / answers / chats, and one company
 * never sees another's.
 */
class SupportChatTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->makeCompany('Alpha Co', 'alpha-co', 'alpha.example.test');
        $this->other = $this->makeCompany('Beta Co', 'beta-co', 'beta.example.test');
        [, $this->token] = CompanyApiKey::generate($this->company);
        app(CompanyContext::class)->set($this->company);
        foreach (SupportSurface::ALL as $surface) {
            $this->settings()->save($this->company, $surface, ['enabled' => true, 'phone' => '01711000000', 'whatsapp' => '01811000000', 'hours' => '10am-8pm']);
        }
        $this->company->refresh();
    }

    private function makeCompany(string $name, string $slug, string $domain): Company
    {
        $company = Company::query()->create(['name' => $name, 'slug' => $slug, 'domain' => $domain, 'domain_verified' => true, 'invoice_prefix' => strtoupper(substr($slug, 0, 3)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'trade_portal_enabled' => true]);
        StorefrontSetting::query()->create(['company_id' => $company->getKey(), 'site_type' => StorefrontSetting::SITE_NEXTJS, 'is_published' => true, 'nextjs_site_enabled' => true]);

        return $company->fresh();
    }

    private function settings(): SupportChatSettingsService
    {
        return app(SupportChatSettingsService::class);
    }

    private function chat(string $surface = SupportSurface::WEBSITE, string $owner = 'visitor:aaa', ?Company $company = null): array
    {
        $company ??= $this->company;
        $thread = app(SupportChatService::class)->openThread($company, $surface, $owner);

        return [$thread, fn (string $text): array => app(SupportChatService::class)->send($thread, $text)];
    }

    private function enableAi(array $extra = []): void
    {
        app(AiSettingsService::class)->save($this->company, 'messaging', [...AiSettingsService::DEFAULTS, 'enabled' => true, 'api_key' => 'key', 'model' => 'claude-test', ...$extra]);
        $this->company->refresh();
    }

    public function test_a_new_chat_starts_with_the_greeting(): void
    {
        [$thread] = $this->chat();

        $messages = app(SupportChatService::class)->messages($thread);
        $this->assertCount(1, $messages);
        $this->assertSame('assistant', $messages[0]['role']);
        $this->assertSame('greeting', $messages[0]['source']);

        $this->settings()->save($this->company, SupportSurface::WEBSITE, ['greeting' => 'আসসালামু আলাইকুম']);
        $second = app(SupportChatService::class)->openThread($this->company->fresh(), SupportSurface::WEBSITE, 'visitor:bbb');
        $this->assertSame('আসসালামু আলাইকুম', app(SupportChatService::class)->messages($second)[0]['body']);
    }

    public function test_asking_for_a_person_gives_the_phone_and_whatsapp_numbers(): void
    {
        foreach (['I want to talk to a human', 'আমি মানুষের সাথে কথা বলতে চাই', 'please share your phone number'] as $index => $text) {
            [$thread, $send] = $this->chat(owner: 'visitor:person'.$index);
            [, $reply] = $send($text);

            $this->assertSame('contact', $reply['source'], $text);
            $this->assertStringContainsString('01711000000', $reply['body']);
            $this->assertStringContainsString('01811000000', $reply['body']);
            $this->assertStringContainsString('10am-8pm', $reply['body']);
            $this->assertSame('tel:01711000000', $reply['contact']['phone_url']);
            $this->assertSame('https://wa.me/8801811000000', $reply['contact']['whatsapp_url']);
            $this->assertNotNull($thread->fresh()->asked_person_at);
        }
    }

    public function test_the_number_falls_back_to_the_company_hotline_and_never_to_another_surface(): void
    {
        $this->settings()->save($this->company, SupportSurface::WEBSITE, ['phone' => '', 'whatsapp' => '']);
        $this->company->forceFill(['settings' => [...(array) $this->company->fresh()->settings, 'invoice' => ['hotline' => '09611000000', 'whatsapp' => '01911000000']]])->save();

        [, $send] = $this->chat();
        [, $reply] = $send('contact number please');
        $this->assertStringContainsString('09611000000', $reply['body']);
        $this->assertStringContainsString('01911000000', $reply['body']);

        // The trade surface keeps its own number; the website's blank one did not touch it.
        $this->assertSame('01711000000', $this->settings()->contact($this->company->fresh(), SupportSurface::TRADE)['phone']);
    }

    public function test_with_no_number_at_all_the_bot_says_so(): void
    {
        $this->settings()->save($this->other, SupportSurface::WEBSITE, ['enabled' => true]);
        [, $send] = $this->chat(company: $this->other->fresh());
        [, $reply] = $send('I want a human');

        $this->assertSame('contact', $reply['source']);
        $this->assertStringContainsString('No phone number has been added', $reply['body']);
    }

    public function test_saved_answers_belong_to_one_surface(): void
    {
        $this->settings()->save($this->company, SupportSurface::RESELLER, ['answers' => [['keywords' => 'withdraw fee, উইথড্র', 'answer' => 'Withdrawals take two days.']]]);
        $this->company->refresh();

        [, $reseller] = $this->chat(SupportSurface::RESELLER, 'customer:1');
        $this->assertSame('Withdrawals take two days.', $reseller('what is the withdraw fee')[1]['body']);

        [, $website] = $this->chat(SupportSurface::WEBSITE, 'visitor:ccc');
        $this->assertNotSame('Withdrawals take two days.', $website('what is the withdraw fee')[1]['body']);
    }

    public function test_each_dashboard_answers_from_its_own_guide_only(): void
    {
        $knowledge = app(SupportChatKnowledge::class);

        $reseller = implode(' ', $knowledge->passages($this->company, SupportSurface::RESELLER, 'payout accounts'));
        $this->assertStringContainsString('Payout accounts', $reseller);

        $trade = implode(' ', $knowledge->passages($this->company, SupportSurface::TRADE, 'cash book'));
        $this->assertNotSame('', $trade);

        // Something only the investor guide talks about is not found on the other dashboards.
        $this->assertSame([], $knowledge->passages($this->company, SupportSurface::RESELLER, 'mudarabah nominee'));
        $this->assertSame([], $knowledge->passages($this->company, SupportSurface::TRADE, 'mudarabah nominee'));
        $this->assertNotSame([], $knowledge->passages($this->company, SupportSurface::INVESTOR, 'mudarabah nominee'));

        [, $send] = $this->chat(SupportSurface::RESELLER, 'customer:7');
        [, $reply] = $send('how do I add payout accounts');
        $this->assertSame('guide', $reply['source']);
        $this->assertStringContainsString('Payout accounts', $reply['body']);
    }

    public function test_an_unknown_question_gets_a_fallback_with_the_numbers(): void
    {
        [, $send] = $this->chat(SupportSurface::RESELLER, 'customer:9');
        [, $reply] = $send('zzqx qwerty blorp');

        $this->assertSame('fallback', $reply['source']);
        $this->assertStringContainsString('01711000000', $reply['body']);
    }

    public function test_the_ai_answers_only_when_it_is_on_and_live_and_sees_only_its_own_surface(): void
    {
        $this->enableAi();
        Http::fake(['*' => Http::response(['content' => [['type' => 'text', 'text' => 'Open the Payout accounts page and press Add.']], 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]])]);

        [, $send] = $this->chat(SupportSurface::RESELLER, 'customer:11');
        [, $reply] = $send('how do I add payout accounts');

        $this->assertSame('ai', $reply['source']);
        Http::assertSent(function ($request): bool {
            $system = (string) data_get($request->data(), 'system');

            return str_contains($system, 'reseller portal')
                && str_contains($system, 'Payout accounts')
                && ! str_contains($system, 'Mudarabah')
                && ! array_key_exists('tools', $request->data());
        });
    }

    public function test_an_amount_the_passages_do_not_contain_is_never_passed_on(): void
    {
        $this->enableAi();
        Http::fake(['*' => Http::response(['content' => [['type' => 'text', 'text' => 'The fee is 9999 taka.']], 'usage' => []])]);

        [, $send] = $this->chat(SupportSurface::RESELLER, 'customer:12');
        [, $reply] = $send('how do I add payout accounts');

        $this->assertSame('guide', $reply['source']);
        $this->assertStringNotContainsString('9999', $reply['body']);
    }

    public function test_practice_mode_and_a_surface_switch_keep_the_ai_out(): void
    {
        $this->enableAi(['ai_live' => false]);
        Http::fake();
        [, $send] = $this->chat(SupportSurface::RESELLER, 'customer:13');
        $this->assertSame('guide', $send('how do I add payout accounts')[1]['source']);
        Http::assertNothingSent();

        $this->enableAi(['ai_live' => true]);
        $this->settings()->save($this->company, SupportSurface::RESELLER, ['ai_enabled' => false]);
        $this->company->refresh();
        [, $send] = $this->chat(SupportSurface::RESELLER, 'customer:14');
        $this->assertSame('guide', $send('how do I add payout accounts')[1]['source']);
        Http::assertNothingSent();
    }

    public function test_the_ai_says_no_answer_and_the_guide_takes_over(): void
    {
        $this->enableAi();
        Http::fake(['*' => Http::response(['content' => [['type' => 'text', 'text' => 'NO_ANSWER']], 'usage' => []])]);

        [, $send] = $this->chat(SupportSurface::RESELLER, 'customer:15');
        $this->assertSame('guide', $send('how do I add payout accounts')[1]['source']);
    }

    public function test_chats_are_private_to_their_owner_surface_and_company(): void
    {
        $service = app(SupportChatService::class);
        [$mine, $send] = $this->chat(SupportSurface::WEBSITE, SupportChatService::visitorKey('visitor-token-one-1234'));
        $send('hello there');

        $again = $service->openThread($this->company, SupportSurface::WEBSITE, SupportChatService::visitorKey('visitor-token-one-1234'));
        $this->assertSame($mine->getKey(), $again->getKey());
        $this->assertCount(3, $service->messages($again));

        $stranger = $service->openThread($this->company, SupportSurface::WEBSITE, SupportChatService::visitorKey('visitor-token-two-5678'));
        $this->assertNotSame($mine->getKey(), $stranger->getKey());
        $this->assertCount(1, $service->messages($stranger));

        // Same owner key on another surface, or in another company, is a different chat.
        $otherSurface = $service->openThread($this->company, SupportSurface::TRADE, SupportChatService::visitorKey('visitor-token-one-1234'));
        $this->assertNotSame($mine->getKey(), $otherSurface->getKey());
        $this->settings()->save($this->other, SupportSurface::WEBSITE, ['enabled' => true]);
        $otherCompany = $service->openThread($this->other->fresh(), SupportSurface::WEBSITE, SupportChatService::visitorKey('visitor-token-one-1234'));
        $this->assertNotSame($mine->getKey(), $otherCompany->getKey());
        $this->assertSame($this->other->getKey(), $otherCompany->company_id);

        $service->closeThread($this->company, SupportSurface::WEBSITE, SupportChatService::visitorKey('visitor-token-one-1234'));
        $this->assertNotSame($mine->getKey(), $service->openThread($this->company, SupportSurface::WEBSITE, SupportChatService::visitorKey('visitor-token-one-1234'))->getKey());
    }

    public function test_the_blade_storefront_widget_route_serves_a_visitor_and_needs_a_token(): void
    {
        $token = 'abcdefghijklmnop1234';
        $this->getJson('http://alpha.example.test/support-chat')->assertStatus(422);

        $open = $this->getJson('http://alpha.example.test/support-chat', ['X-Support-Visitor' => $token])->assertOk();
        $this->assertSame('greeting', $open->json('data.messages.0.source'));

        $reply = $this->postJson('http://alpha.example.test/support-chat/send', ['text' => 'talk to a human'], ['X-Support-Visitor' => $token])->assertOk();
        $this->assertSame('contact', $reply->json('data.messages.1.source'));

        $this->postJson('http://alpha.example.test/support-chat/send', ['text' => 'hi'], ['X-Support-Visitor' => 'short'])->assertStatus(422);

        $this->settings()->save($this->company, SupportSurface::WEBSITE, ['enabled' => false]);
        $this->getJson('http://alpha.example.test/support-chat', ['X-Support-Visitor' => $token])->assertNotFound();
    }

    public function test_the_next_js_api_serves_the_chat_with_the_company_key(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->token, 'X-Support-Visitor' => 'nextjs-visitor-token-1'];

        $this->getJson('/api/v1/storefront/support-chat', ['X-Support-Visitor' => 'nextjs-visitor-token-1'])->assertStatus(401);
        $this->getJson('/api/v1/storefront/support-chat', $headers)->assertOk()->assertJsonPath('data.messages.0.source', 'greeting');
        $this->postJson('/api/v1/storefront/support-chat/send', ['text' => 'I need an agent'], $headers)
            ->assertOk()->assertJsonPath('data.messages.1.contact.whatsapp_url', 'https://wa.me/8801811000000');
        $this->postJson('/api/v1/storefront/support-chat/reset', [], $headers)->assertOk()->assertJsonCount(1, 'data.messages');
    }

    public function test_the_trade_dashboard_chat_needs_a_signed_in_account_and_uses_the_trade_surface(): void
    {
        $this->getJson('/trade/support-chat')->assertUnauthorized();

        $owner = User::factory()->create(['role' => 'trade_owner', 'is_active' => true]);
        $owner->companies()->attach($this->company->getKey(), ['role' => 'trade_owner', 'is_default' => true]);

        $this->actingAs($owner)->getJson('/trade/support-chat')->assertOk()->assertJsonPath('data.messages.0.source', 'greeting');
        $this->actingAs($owner)->postJson('/trade/support-chat/send', ['text' => 'human please'])
            ->assertOk()->assertJsonPath('data.messages.1.contact.phone', '01711000000');

        $thread = SupportChatThread::query()->latest('id')->first();
        $this->assertSame(SupportSurface::TRADE, $thread->surface);
        $this->assertSame('web:'.$owner->getKey(), $thread->owner_key);
        $this->assertSame($this->company->getKey(), $thread->company_id);
    }

    public function test_the_widget_renders_and_never_prints_an_unsafe_colour(): void
    {
        $html = (string) SupportChatWidget::forWebsite('red;} body{display:none', '#ffffff');

        $this->assertStringContainsString('data-surface="website"', $html);
        $this->assertStringContainsString('/support-chat', $html);
        $this->assertStringNotContainsString('body{display:none', $html);

        $this->settings()->save($this->company, SupportSurface::WEBSITE, ['enabled' => false]);
        $this->assertSame('', (string) SupportChatWidget::forWebsite());
    }

    public function test_a_surface_that_is_switched_off_shows_nothing(): void
    {
        $this->settings()->save($this->company, SupportSurface::TRADE, ['enabled' => false]);
        $owner = User::factory()->create(['role' => 'trade_owner', 'is_active' => true]);
        $owner->companies()->attach($this->company->getKey(), ['role' => 'trade_owner', 'is_default' => true]);

        $this->actingAs($owner)->getJson('/trade/support-chat')->assertNotFound();
        $this->assertSame('', (string) SupportChatWidget::forPanel(SupportSurface::TRADE));
    }

    public function test_staff_see_and_change_only_the_surfaces_their_permissions_cover(): void
    {
        $service = app(SupportChatService::class);
        $investor = $service->openThread($this->company, SupportSurface::INVESTOR, 'investor:1');
        $service->send($investor, 'where is my profit');
        $website = $service->openThread($this->company, SupportSurface::WEBSITE, 'visitor:zzz');
        $service->send($website, 'hello store');

        $crm = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $crm->companies()->attach($this->company->getKey(), ['role' => 'sales_staff', 'is_default' => true]);
        $this->assertTrue($crm->hasPermission('crm.manage'));
        $this->assertFalse($crm->hasPermission('investments.view'));
        $this->actingAs($crm);

        $page = Livewire::test(SupportChatSettings::class);
        $this->assertSame([SupportSurface::WEBSITE, SupportSurface::RESELLER], array_keys($page->instance()->surfaces()));
        $surfaces = $page->instance()->threads()->pluck('surface')->all();
        $this->assertContains(SupportSurface::WEBSITE, $surfaces);
        $this->assertNotContains(SupportSurface::INVESTOR, $surfaces);
        $this->assertCount(0, $page->instance()->messagesOf($investor->getKey()));
        $this->assertGreaterThan(0, $page->instance()->messagesOf($website->getKey())->count());

        $page->set('data.website.phone', '01999999999')->call('save', SupportSurface::WEBSITE);
        $this->assertSame('01999999999', $this->settings()->all($this->company->fresh(), SupportSurface::WEBSITE)['phone']);
        $page->call('save', SupportSurface::INVESTOR)->assertForbidden();
    }

    public function test_a_new_visitor_token_per_message_does_not_get_past_the_address_limit(): void
    {
        $limit = SupportChatController::WEBSITE_MESSAGES_PER_HOUR_PER_ADDRESS;
        RateLimiter::hit('support-chat-ip:'.$this->company->getKey().':'.sha1('127.0.0.1'), 3600);

        for ($i = 1; $i < $limit; $i++) {
            RateLimiter::hit('support-chat-ip:'.$this->company->getKey().':'.sha1('127.0.0.1'), 3600);
        }

        $this->postJson('http://alpha.example.test/support-chat/send', ['text' => 'hi'], ['X-Support-Visitor' => 'a-brand-new-token-0001'])
            ->assertStatus(429);
    }

    public function test_the_next_js_api_counts_the_visitor_address_it_forwards(): void
    {
        $limit = SupportChatController::WEBSITE_MESSAGES_PER_HOUR_PER_ADDRESS;
        $key = 'support-chat-ip:'.$this->company->getKey().':'.sha1('203.0.113.9');
        for ($i = 0; $i < $limit; $i++) {
            RateLimiter::hit($key, 3600);
        }

        $headers = fn (string $token): array => ['Authorization' => 'Bearer '.$this->token, 'X-Support-Visitor' => $token];

        // A fresh visitor token does not help: the forwarded address is the same.
        $this->postJson('/api/v1/storefront/support-chat/send', ['text' => 'hi', 'client_ip' => '203.0.113.9'], $headers('nextjs-visitor-token-2'))
            ->assertStatus(429);
        // Another visitor, and a call that forwards no address at all, still get through.
        $this->postJson('/api/v1/storefront/support-chat/send', ['text' => 'hi', 'client_ip' => '203.0.113.10'], $headers('nextjs-visitor-token-3'))
            ->assertOk();
        $this->postJson('/api/v1/storefront/support-chat/send', ['text' => 'hi'], $headers('nextjs-visitor-token-4'))
            ->assertOk();
        // A made-up address is ignored, not counted under its own name.
        $this->postJson('/api/v1/storefront/support-chat/send', ['text' => 'hi', 'client_ip' => 'not-an-ip'], $headers('nextjs-visitor-token-5'))
            ->assertOk();
    }

    public function test_one_company_cannot_send_more_website_messages_per_day_than_its_cap(): void
    {
        config(['security.support_chat_website_messages_per_day_per_company' => 3]);
        $headers = fn (string $token): array => ['Authorization' => 'Bearer '.$this->token, 'X-Support-Visitor' => $token];

        foreach ([1, 2, 3] as $n) {
            $this->postJson('/api/v1/storefront/support-chat/send', ['text' => 'hi', 'client_ip' => '203.0.113.'.$n], $headers('daily-cap-token-000'.$n))->assertOk();
        }

        $this->postJson('/api/v1/storefront/support-chat/send', ['text' => 'hi', 'client_ip' => '203.0.113.99'], $headers('daily-cap-token-0099'))
            ->assertStatus(429);
    }
}
