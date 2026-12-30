<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\StorefrontCustomerToken;
use App\Models\SupportChatThread;
use App\Services\ResellerStaffService;
use App\Services\SupportChat\SupportChatService;
use App\Services\SupportChat\SupportChatSettingsService;
use App\Services\SupportChat\SupportSurface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * The reseller portal's support chat, reached by the StorX panel with its token sign-in: the same surface, rules and
 * thread as in the portal, and each login only ever sees its own thread.
 */
class StorxSupportChatApiTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        $this->buildTeam();
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
    }

    public function test_the_chat_is_closed_until_the_company_turns_it_on(): void
    {
        $this->send('GET', 'support-chat', [], $this->token($this->leader))->assertNotFound();
        $this->send('GET', 'support-chat', [], null)->assertUnauthorized();
    }

    public function test_a_reseller_gets_their_own_portal_thread_and_the_company_number(): void
    {
        $this->turnOn();
        $token = $this->token($this->leader);
        $this->send('GET', 'support-chat', [], $token)->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.contact.phone', '01711999999');

        // Without the AI the answer comes from the company's own replies, else the number to call. No outside call.
        $messages = $this->send('POST', 'support-chat/send', ['text' => 'zzqx qwerty blorp'], $token)->assertOk()->json('data.messages');
        $this->assertSame('fallback', end($messages)['source']);
        $this->assertStringContainsString('01711999999', end($messages)['body']);
        Http::assertNothingSent();

        // The very thread the portal's own chat opens for this login.
        $thread = SupportChatThread::query()->where('surface', SupportSurface::RESELLER)->sole();
        $this->assertSame(SupportChatService::accountKey('customer', $this->leader->getKey()), $thread->owner_key);

        // Another reseller, and the reseller's own staff, each start their own and never see this one.
        foreach ([$this->member, app(ResellerStaffService::class)->add($this->leader, ['name' => 'Helper', 'phone' => '01755000001', 'email' => null, 'password' => 'helper-password'])->staff] as $other) {
            $theirs = $this->send('GET', 'support-chat', [], $this->token($other))->assertOk()->json('data.messages');
            $this->assertNotContains('zzqx qwerty blorp', array_column($theirs, 'body'));
        }
        $this->assertSame(3, SupportChatThread::query()->where('surface', SupportSurface::RESELLER)->count());

        $this->send('POST', 'support-chat/send', ['text' => ''], $token)->assertStatus(422);
        $this->send('POST', 'support-chat/reset', [], $token)->assertOk();
        $this->assertNotContains('zzqx qwerty blorp', array_column($this->send('GET', 'support-chat', [], $token)->json('data.messages'), 'body'));
    }

    protected function turnOn(): void
    {
        app(SupportChatSettingsService::class)->save($this->company, SupportSurface::RESELLER, ['enabled' => true, 'phone' => '01711999999', 'whatsapp' => '', 'hours' => '10am-8pm']);
        $this->company->refresh();
    }

    protected function token(Customer $customer): string
    {
        return StorefrontCustomerToken::issue($customer)[1];
    }

    protected function send(string $method, string $path, array $body, ?string $token): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, array_filter(['Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => $token, 'X-Locale' => 'en']));
    }
}
