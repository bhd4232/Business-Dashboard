<?php

namespace Tests\Feature;

use App\Filament\Pages\ConnectWhatsAppBusinessApp;
use App\Models\Company;
use App\Models\ConversationChannel;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Meta\EmbeddedSignupService;
use App\Services\Meta\EmbeddedSignupSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class EmbeddedSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCompanyAndUser(string $role = 'super_admin'): array
    {
        $suffix = (string) Str::random(6);
        $company = Company::query()->create([
            'name' => 'Signup Co '.$suffix, 'slug' => 'signup-co-'.Str::lower($suffix), 'invoice_prefix' => 'S'.Str::upper(substr($suffix, 0, 2)),
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        app(CompanyContext::class)->set($company);

        return [$company, $user];
    }

    public function test_only_super_admin_can_access_the_connect_page(): void
    {
        [$company, $manager] = $this->makeCompanyAndUser('manager');
        $this->actingAs($manager)->withSession(['current_company_id' => $company->id])
            ->get('/admin/crm/connect-whats-app-business-app')
            ->assertForbidden();

        [$adminCompany, $superAdmin] = $this->makeCompanyAndUser('super_admin');
        $this->actingAs($superAdmin)->withSession(['current_company_id' => $adminCompany->id])
            ->get('/admin/crm/connect-whats-app-business-app')
            ->assertOk();
    }

    public function test_saving_settings_encrypts_the_app_secret_and_never_round_trips_it(): void
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->set('settings.app_id', '123456789')
            ->set('settings.config_id', 'config-abc')
            ->set('settings.verify_token', 'verify-xyz')
            ->set('settings.app_secret', 'super-secret-value')
            ->call('save')
            ->assertSet('settings.app_secret', '')
            ->assertSet('settings.has_app_secret', true)
            ->assertSet('settings.ready', true);

        $stored = (array) $company->fresh()->settings['embedded_signup'];
        $this->assertNotSame('super-secret-value', $stored['app_secret']);
        $this->assertSame('super-secret-value', app(EmbeddedSignupSettingsService::class)->all($company->fresh())['app_secret']);
    }

    public function test_completing_embedded_signup_creates_a_coexistence_channel_scoped_to_the_company(): void
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        app(EmbeddedSignupSettingsService::class)->save($company, [
            'app_id' => '123456789', 'config_id' => 'config-abc', 'verify_token' => 'verify-xyz', 'app_secret' => 'app-secret-value',
        ]);

        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'long-lived-token-abc'], 200),
            '*/subscribed_apps' => Http::response(['success' => true], 200),
        ]);

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('completeEmbeddedSignup', 'auth-code-1', 'waba-1', '9990001111', 'Owner Shop');

        $channel = ConversationChannel::withoutGlobalScopes()->where('external_id', '9990001111')->first();
        $this->assertNotNull($channel);
        $this->assertSame($company->getKey(), $channel->company_id);
        $this->assertSame('whatsapp', $channel->provider);
        $this->assertSame('coexistence', $channel->connection_type);
        $this->assertSame('waba-1', $channel->waba_id);
        $this->assertSame('long-lived-token-abc', $channel->access_token);
        $this->assertSame('app-secret-value', $channel->app_secret);
        $this->assertSame('verify-xyz', $channel->verify_token);
        $this->assertTrue($channel->is_active);
        // Not a Business app finish: there is nothing to sync.
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/smb_app_data'));
    }

    protected function superAdminWithSignupSettings(): Company
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        app(EmbeddedSignupSettingsService::class)->save($company, [
            'app_id' => '123456789', 'config_id' => 'config-abc', 'verify_token' => 'verify-xyz', 'app_secret' => 'app-secret-value',
        ]);

        return $company;
    }

    /** What the popup's finish message makes the page call for a number already on the Business app. */
    protected function finishBusinessAppOnboarding(): Testable
    {
        return Livewire::test(ConnectWhatsAppBusinessApp::class)->call(
            'completeEmbeddedSignup', 'auth-code', 'waba-1', '', null, EmbeddedSignupService::BUSINESS_APP_FINISH_EVENT,
        );
    }

    public function test_business_app_onboarding_reads_the_number_from_the_waba_and_requests_both_syncs(): void
    {
        $company = $this->superAdminWithSignupSettings();

        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
            '*/waba-1/phone_numbers*' => Http::response(['data' => [
                ['id' => '5550001111', 'display_phone_number' => '+880 1700-000000', 'verified_name' => 'ZamZam Shop'],
            ]]),
            '*/subscribed_apps' => Http::response(['success' => true]),
            '*/5550001111/smb_app_data' => Http::response(['messaging_product' => 'whatsapp', 'request_id' => 'req-1']),
        ]);

        $this->finishBusinessAppOnboarding()->assertNotified(__('WhatsApp Business App connected'));

        $channel = ConversationChannel::withoutGlobalScopes()->where('external_id', '5550001111')->firstOrFail();
        $this->assertSame($company->getKey(), $channel->company_id);
        $this->assertSame('coexistence', $channel->connection_type);
        $this->assertSame('waba-1', $channel->waba_id);
        $this->assertSame('ZamZam Shop', $channel->display_name);
        $this->assertSame('business-token', $channel->access_token);

        // Webhooks are subscribed first, then contacts, then history: each once, with the new token.
        $calls = Http::recorded()->map(fn (array $pair): string => basename((string) parse_url($pair[0]->url(), PHP_URL_PATH)));
        $this->assertSame(['access_token', 'phone_numbers', 'subscribed_apps', 'smb_app_data', 'smb_app_data'], $calls->all());

        $syncs = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/smb_app_data'))->map(fn (array $pair): array => $pair[0]->data())->values();
        $this->assertSame(['messaging_product' => 'whatsapp', 'sync_type' => 'smb_app_state_sync'], $syncs[0]);
        $this->assertSame(['messaging_product' => 'whatsapp', 'sync_type' => 'history'], $syncs[1]);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/smb_app_data') && $request->hasHeader('Authorization', 'Bearer business-token'));
        // The number is already registered on WhatsApp: it is never registered again.
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/register'));
    }

    public function test_business_app_onboarding_picks_the_app_number_when_the_waba_holds_several(): void
    {
        $this->superAdminWithSignupSettings();

        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
            '*/waba-1/phone_numbers*' => Http::response(['data' => [
                ['id' => '1000000001', 'verified_name' => 'API only'],
                ['id' => '1000000002', 'verified_name' => 'Shop phone'],
            ]]),
            '*/1000000001?fields=is_on_biz_app' => Http::response(['id' => '1000000001', 'is_on_biz_app' => false]),
            '*/1000000002?fields=is_on_biz_app' => Http::response(['id' => '1000000002', 'is_on_biz_app' => true]),
            '*/subscribed_apps' => Http::response(['success' => true]),
            '*/smb_app_data' => Http::response(['request_id' => 'req-1']),
        ]);

        $this->finishBusinessAppOnboarding()->assertNotified(__('WhatsApp Business App connected'));

        $this->assertSame(['1000000002'], ConversationChannel::withoutGlobalScopes()->pluck('external_id')->all());
    }

    public function test_business_app_onboarding_saves_nothing_when_the_waba_has_no_app_number(): void
    {
        $this->superAdminWithSignupSettings();

        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
            '*/waba-1/phone_numbers*' => Http::response(['data' => []]),
        ]);

        $this->finishBusinessAppOnboarding()->assertNotified(__('Could not complete the connection'));

        $this->assertSame(0, ConversationChannel::withoutGlobalScopes()->count());
        Http::assertSentCount(2);
    }

    public function test_the_one_time_sync_is_not_requested_when_webhooks_cannot_be_subscribed(): void
    {
        $this->superAdminWithSignupSettings();

        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
            '*/waba-1/phone_numbers*' => Http::response(['data' => [['id' => '5550001111']]]),
            '*/subscribed_apps' => Http::response(['error' => ['message' => 'Missing permission', 'code' => 200]], 403),
        ]);

        $this->finishBusinessAppOnboarding()->assertNotified(__('Could not complete the connection'));

        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/smb_app_data'));
    }

    public function test_a_refused_sync_request_keeps_the_number_connected_and_says_so(): void
    {
        $this->superAdminWithSignupSettings();

        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
            '*/waba-1/phone_numbers*' => Http::response(['data' => [['id' => '5550001111']]]),
            '*/subscribed_apps' => Http::response(['success' => true]),
            '*/smb_app_data' => Http::response(['error' => ['message' => 'Sync not allowed', 'code' => 100]], 400),
        ]);

        $this->finishBusinessAppOnboarding()->assertNotified(__('Number linked, but the history sync was not requested'));

        $channel = ConversationChannel::withoutGlobalScopes()->where('external_id', '5550001111')->firstOrFail();
        $this->assertSame('WhatsApp Business App', $channel->display_name);
        $this->assertStringContainsString('Sync not allowed', (string) $channel->last_error);
        // Contacts failed, so history is not asked for on its own.
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/smb_app_data')));
    }

    public function test_the_page_listens_for_the_business_app_finish_event(): void
    {
        $view = File::get(resource_path('views/filament/pages/connect-whats-app-business-app.blade.php'));

        $this->assertStringContainsString("'".EmbeddedSignupService::BUSINESS_APP_FINISH_EVENT."'", $view);
        $this->assertStringContainsString('this._signupEvent ?? null', $view);
    }

    public function test_a_refused_sync_can_be_asked_again_without_connecting_again(): void
    {
        $this->superAdminWithSignupSettings();
        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
            '*/waba-1/phone_numbers*' => Http::response(['data' => [['id' => '5550001111', 'display_phone_number' => '+880 1700-000000']]]),
            '*/subscribed_apps' => Http::response(['success' => true]),
            '*/smb_app_data' => Http::sequence()
                ->push(['request_id' => 'contacts-1'])
                ->push(['error' => ['message' => 'Please try again later', 'code' => 2]], 400)
                ->push(['request_id' => 'history-1']),
        ]);

        $page = $this->finishBusinessAppOnboarding()->assertNotified(__('Number linked, but the history sync was not requested'));
        $channel = ConversationChannel::withoutGlobalScopes()->where('external_id', '5550001111')->firstOrFail();
        $this->assertSame(['history'], $channel->pendingBusinessAppSyncSteps());
        $page->assertSee('+880 1700-000000')->assertSee(__('History not requested'))->assertSee(__('Request sync'));

        $page->call('requestSync', $channel->getKey())
            ->assertNotified(__('Sync requested. Contacts and chats arrive over the next few minutes.'))
            ->assertDontSee(__('History not requested'));

        $channel->refresh();
        $this->assertSame([], $channel->pendingBusinessAppSyncSteps());
        $this->assertSame('history-1', $channel->businessAppSync()['history']['request_id']);
        $this->assertNull($channel->last_error);
        // Contacts were accepted the first time and are not asked for again.
        $asked = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/smb_app_data'))
            ->map(fn (array $pair): string => $pair[0]['sync_type'])->values()->all();
        $this->assertSame(['smb_app_state_sync', 'history', 'history'], $asked);
    }

    public function test_connecting_again_after_a_new_onboarding_asks_for_both_syncs_again(): void
    {
        $company = $this->superAdminWithSignupSettings();
        $asked = ['requested_at' => now()->subDays(3)->toIso8601String(), 'request_id' => 'first'];
        ConversationChannel::query()->create([
            'company_id' => $company->getKey(), 'provider' => 'whatsapp', 'connection_type' => 'coexistence', 'external_id' => '5550001111',
            'waba_id' => 'waba-1', 'display_name' => 'Shop', 'access_token' => 'token-old', 'is_active' => true,
            'business_app_sync' => ['smb_app_state_sync' => $asked, 'history' => $asked, 'history_progress' => 100],
        ]);
        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
            '*/waba-1/phone_numbers*' => Http::response(['data' => [['id' => '5550001111']]]),
            '*/subscribed_apps' => Http::response(['success' => true]),
            '*/smb_app_data' => Http::response(['request_id' => 'second']),
        ]);

        $this->finishBusinessAppOnboarding()->assertNotified(__('WhatsApp Business App connected'));

        $sync = ConversationChannel::withoutGlobalScopes()->where('external_id', '5550001111')->firstOrFail()->businessAppSync();
        $this->assertSame('second', $sync['history']['request_id']);
        $this->assertArrayNotHasKey('history_progress', $sync);
    }

    public function test_a_second_number_on_the_same_account_is_added_rather_than_the_first_reconnected(): void
    {
        $company = $this->superAdminWithSignupSettings();
        ConversationChannel::query()->create([
            'company_id' => $company->getKey(), 'provider' => 'whatsapp', 'connection_type' => 'coexistence', 'external_id' => '1000000001',
            'waba_id' => 'waba-1', 'display_name' => 'First shop', 'access_token' => 'token-old', 'is_active' => true,
        ]);
        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token']),
            '*/waba-1/phone_numbers*' => Http::response(['data' => [['id' => '1000000001'], ['id' => '1000000002']]]),
            '*/1000000001?fields=is_on_biz_app' => Http::response(['is_on_biz_app' => true]),
            '*/1000000002?fields=is_on_biz_app' => Http::response(['is_on_biz_app' => true]),
            '*/subscribed_apps' => Http::response(['success' => true]),
            '*/smb_app_data' => Http::response(['request_id' => 'req-1']),
        ]);

        $this->finishBusinessAppOnboarding()->assertNotified(__('WhatsApp Business App connected'));

        $this->assertSame('token-old', ConversationChannel::withoutGlobalScopes()->where('external_id', '1000000001')->firstOrFail()->access_token);
        $this->assertSame('business-token', ConversationChannel::withoutGlobalScopes()->where('external_id', '1000000002')->firstOrFail()->access_token);
    }

    public function test_the_sync_cannot_be_asked_after_metas_24_hours(): void
    {
        $company = $this->superAdminWithSignupSettings();
        ConversationChannel::query()->create([
            'company_id' => $company->getKey(), 'provider' => 'whatsapp', 'connection_type' => 'coexistence', 'external_id' => '5550001111',
            'waba_id' => 'waba-1', 'display_name' => 'Old shop', 'access_token' => 'token', 'is_active' => true,
            'business_app_sync' => ['connected_at' => now()->subHours(25)->toIso8601String()],
        ]);

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->assertSee(__('The 24 hours to sync have passed'))
            ->assertDontSee(__('Request sync'));
    }

    public function test_what_meta_says_when_its_window_closes_is_shown_and_logged(): void
    {
        $this->superAdminWithSignupSettings();
        Log::spy();

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->assertSeeHtml('x-on:message.window="onMetaMessage($event)"')
            ->call('reportSignupProblem', 'PHONE_NUMBER_SETUP', 'This number cannot be used', '3441069', 'session-1')
            ->assertNotified(__('Meta\'s window closed before finishing'));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['step'] === 'PHONE_NUMBER_SETUP'
            && $context['error'] === 'This number cannot be used' && $context['error_code'] === '3441069');
    }

    public function test_reconnecting_the_same_number_updates_the_existing_channel_instead_of_duplicating(): void
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        app(EmbeddedSignupSettingsService::class)->save($company, [
            'app_id' => '123456789', 'config_id' => 'config-abc', 'verify_token' => 'verify-xyz', 'app_secret' => 'app-secret-value',
        ]);

        Http::fake([
            '*/oauth/access_token*' => Http::sequence()
                ->push(['access_token' => 'token-one'], 200)
                ->push(['access_token' => 'token-two'], 200),
            '*/subscribed_apps' => Http::response(['success' => true], 200),
        ]);

        $component = Livewire::test(ConnectWhatsAppBusinessApp::class);
        $component->call('completeEmbeddedSignup', 'auth-code-1', 'waba-1', '9990001111');
        $component->call('completeEmbeddedSignup', 'auth-code-2', 'waba-1', '9990001111');

        $this->assertSame(1, ConversationChannel::withoutGlobalScopes()->where('external_id', '9990001111')->count());
        $this->assertSame('token-two', ConversationChannel::withoutGlobalScopes()->where('external_id', '9990001111')->first()->access_token);
    }

    public function test_reconnecting_a_number_whose_channel_is_in_trash_brings_the_channel_back(): void
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        app(EmbeddedSignupSettingsService::class)->save($company, [
            'app_id' => '123456789', 'config_id' => 'config-abc', 'verify_token' => 'verify-xyz', 'app_secret' => 'app-secret-value',
        ]);

        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 'token-new'], 200),
            '*/subscribed_apps' => Http::response(['success' => true], 200),
        ]);

        $trashed = ConversationChannel::query()->create([
            'provider' => 'whatsapp', 'external_id' => '9990002222', 'waba_id' => 'waba-1', 'display_name' => 'Old', 'access_token' => 'token-old', 'is_active' => true,
        ]);
        $trashed->delete();

        Livewire::test(ConnectWhatsAppBusinessApp::class)->call('completeEmbeddedSignup', 'auth-code', 'waba-1', '9990002222');

        // The Phone Number ID is unique, so the same row is reused: it is live again, not a second one hidden in Trash.
        $this->assertSame(1, ConversationChannel::withoutGlobalScopes()->withTrashed()->where('external_id', '9990002222')->count());
        $channel = ConversationChannel::query()->where('external_id', '9990002222')->first();
        $this->assertNotNull($channel);
        $this->assertNull($channel->deleted_at);
        $this->assertSame('token-new', $channel->access_token);
    }

    public function test_failed_code_exchange_does_not_create_a_channel_and_does_not_throw(): void
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        app(EmbeddedSignupSettingsService::class)->save($company, [
            'app_id' => '123456789', 'config_id' => 'config-abc', 'verify_token' => 'verify-xyz', 'app_secret' => 'app-secret-value',
        ]);

        Http::fake([
            '*/oauth/access_token*' => Http::response(['error' => ['message' => 'Invalid authorization code', 'code' => 100]], 400),
        ]);

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('completeEmbeddedSignup', 'bad-code', 'waba-1', '9990001111');

        $this->assertSame(0, ConversationChannel::withoutGlobalScopes()->where('external_id', '9990001111')->count());
    }

    public function test_missing_waba_or_phone_number_id_stops_before_exchanging_the_code(): void
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        app(EmbeddedSignupSettingsService::class)->save($company, [
            'app_id' => '123456789', 'config_id' => 'config-abc', 'verify_token' => 'verify-xyz', 'app_secret' => 'app-secret-value',
        ]);

        Http::fake();

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('completeEmbeddedSignup', 'auth-code-1', '', '9990001111')
            ->assertNotified(__('Could not complete the connection'))
            ->call('completeEmbeddedSignup', 'auth-code-1', 'waba-1', '  ')
            ->assertNotified(__('Could not complete the connection'));

        Http::assertNothingSent();
        $this->assertSame(0, ConversationChannel::withoutGlobalScopes()->count());
    }
}
