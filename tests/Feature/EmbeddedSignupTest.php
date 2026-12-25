<?php

namespace Tests\Feature;

use App\Filament\Pages\ConnectWhatsAppBusinessApp;
use App\Models\Company;
use App\Models\ConversationChannel;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Meta\EmbeddedSignupSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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
            '*' => Http::response([], 200),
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
            '*' => Http::response([], 200),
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
            '*' => Http::response([], 200),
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

    public function test_a_missing_account_id_stops_before_exchanging_the_code(): void
    {
        $this->connectSetUp();
        Http::fake();

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('completeEmbeddedSignup', 'auth-code-1', '  ', '9990001111')
            ->assertNotified(__('Could not complete the connection'))
            ->call('completeEmbeddedSignup', '', 'waba-1', '9990001111')
            ->assertNotified(__('Could not complete the connection'));

        Http::assertNothingSent();
        $this->assertSame(0, ConversationChannel::withoutGlobalScopes()->count());
    }

    public function test_the_business_app_finish_reads_the_number_and_asks_for_contacts_then_history(): void
    {
        $company = $this->connectSetUp();
        $this->fakeMeta([$this->phoneNumber('555000111', true)]);

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('completeEmbeddedSignup', 'auth-code', 'waba-9', '')
            ->assertNotified(__('WhatsApp Business App connected'));

        $channel = ConversationChannel::query()->where('external_id', '555000111')->firstOrFail();
        $this->assertSame($company->getKey(), $channel->company_id);
        $this->assertSame('coexistence', $channel->connection_type);
        $this->assertSame('waba-9', $channel->waba_id);
        $this->assertSame('Shop 555000111', $channel->display_name);
        $this->assertSame('+880 1711-000111', $channel->businessAppSync()['display_phone_number']);
        $this->assertSame([], $channel->pendingBusinessAppSyncSteps());
        $this->assertSame(['smb_app_state_sync', 'history'], $this->syncsAsked());
    }

    public function test_a_refused_sync_keeps_the_number_and_can_be_asked_again(): void
    {
        $this->connectSetUp();
        $this->fakeMeta([$this->phoneNumber('555000111', true)], Http::sequence()
            ->push(['request_id' => 'contacts-1'], 200)
            ->push(['error' => ['message' => 'Please try again later', 'code' => 2]], 400)
            ->push(['request_id' => 'history-1'], 200));

        $page = Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('completeEmbeddedSignup', 'auth-code', 'waba-9', '')
            ->assertNotified(__('Connected, but the sync did not start'));

        $channel = ConversationChannel::query()->where('external_id', '555000111')->firstOrFail();
        $this->assertSame(['history'], $channel->pendingBusinessAppSyncSteps());
        $this->assertSame('coexistence_sync', $channel->last_error_source);
        $page->assertSee(__('History not requested'))->assertSee(__('Request sync'));

        $page->call('requestSync', $channel->getKey())
            ->assertNotified(__('Sync requested. Contacts and chats arrive over the next few minutes.'))
            ->assertDontSee(__('History not requested'));

        $channel->refresh();
        $this->assertSame([], $channel->pendingBusinessAppSyncSteps());
        $this->assertSame('history-1', $channel->businessAppSync()['history']['request_id']);
        $this->assertNull($channel->last_error);
        // Contacts were accepted the first time and are not asked for again.
        $this->assertSame(['smb_app_state_sync', 'history', 'history'], $this->syncsAsked());
    }

    public function test_reconnecting_keeps_what_was_synced_when_meta_refuses_a_second_sync(): void
    {
        $this->connectSetUp();
        $asked = ['requested_at' => now()->subDays(3)->toIso8601String(), 'request_id' => 'first'];
        ConversationChannel::query()->create([
            'provider' => 'whatsapp', 'connection_type' => 'coexistence', 'external_id' => '555000111', 'waba_id' => 'waba-9',
            'display_name' => 'My shop', 'access_token' => 'token-old', 'is_active' => true,
            'business_app_sync' => ['smb_app_state_sync' => $asked, 'history' => $asked, 'history_progress' => 100],
        ]);
        $refusal = ['error' => ['message' => 'Synchronization can only be requested once', 'code' => 100]];
        $this->fakeMeta([$this->phoneNumber('555000111', true)], Http::sequence()->push($refusal, 400)->push($refusal, 400));

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('completeEmbeddedSignup', 'auth-code', 'waba-9', '')
            ->assertNotified(__('WhatsApp Business App connected'));

        $channel = ConversationChannel::query()->sole();
        $this->assertSame('My shop', $channel->display_name);
        $this->assertSame('business-token', $channel->access_token);
        $this->assertSame('first', $channel->businessAppSync()['history']['request_id']);
        $this->assertSame(100, $channel->businessAppSync()['history_progress']);
    }

    public function test_an_account_with_no_phone_app_number_is_not_connected(): void
    {
        $this->connectSetUp();
        $this->fakeMeta([$this->phoneNumber('555000111', false)]);

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('completeEmbeddedSignup', 'auth-code', 'waba-9', '')
            ->assertNotified(__('Could not complete the connection'));

        $this->assertSame(0, ConversationChannel::withoutGlobalScopes()->count());
        $this->assertSame([], $this->syncsAsked());
    }

    public function test_on_an_account_with_several_numbers_the_new_phone_app_number_is_connected(): void
    {
        $this->connectSetUp();
        ConversationChannel::query()->create([
            'provider' => 'whatsapp', 'connection_type' => 'coexistence', 'external_id' => '555000111',
            'waba_id' => 'waba-9', 'display_name' => 'First shop', 'access_token' => 'token-old', 'is_active' => true,
        ]);
        $this->fakeMeta([$this->phoneNumber('555000111', true), $this->phoneNumber('555000222', true), $this->phoneNumber('555000333', false)]);

        Livewire::test(ConnectWhatsAppBusinessApp::class)->call('completeEmbeddedSignup', 'auth-code', 'waba-9', '');

        $this->assertSame(['555000111', '555000222'], ConversationChannel::query()->orderBy('id')->pluck('external_id')->all());
        $this->assertSame('token-old', ConversationChannel::query()->where('external_id', '555000111')->firstOrFail()->access_token);
        $this->assertSame(['smb_app_state_sync', 'history'], $this->syncsAsked());
    }

    public function test_the_sync_cannot_be_asked_after_metas_24_hours(): void
    {
        $this->connectSetUp();
        ConversationChannel::query()->create([
            'provider' => 'whatsapp', 'connection_type' => 'coexistence', 'external_id' => '555000111', 'waba_id' => 'waba-9',
            'display_name' => 'Old shop', 'access_token' => 'token', 'is_active' => true,
            'business_app_sync' => ['connected_at' => now()->subHours(25)->toIso8601String()],
        ]);

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->assertSee(__('The 24 hours to sync have passed'))
            ->assertDontSee(__('Request sync'));
    }

    public function test_the_page_listens_for_the_business_app_finish_event(): void
    {
        $this->connectSetUp();

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->assertSeeHtml('FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING')
            ->assertSeeHtml('x-on:message.window="onMetaMessage($event)"');
    }

    public function test_what_meta_says_when_its_window_closes_is_shown_and_logged(): void
    {
        $this->connectSetUp();
        Log::spy();

        Livewire::test(ConnectWhatsAppBusinessApp::class)
            ->call('reportSignupProblem', 'PHONE_NUMBER_SETUP', 'This number cannot be used', '3441069', 'session-1')
            ->assertNotified(__('Meta\'s window closed before finishing'));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['step'] === 'PHONE_NUMBER_SETUP'
            && $context['error'] === 'This number cannot be used' && $context['error_code'] === '3441069');
    }

    private function connectSetUp(): Company
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);
        app(EmbeddedSignupSettingsService::class)->save($company, [
            'app_id' => '123456789', 'config_id' => 'config-abc', 'verify_token' => 'verify-xyz', 'app_secret' => 'app-secret-value',
        ]);

        return $company;
    }

    /** @return array<string, mixed> */
    private function phoneNumber(string $id, bool $onPhoneApp): array
    {
        return [
            'id' => $id, 'display_phone_number' => '+880 1711-'.substr($id, -6), 'verified_name' => 'Shop '.$id,
            'is_on_biz_app' => $onPhoneApp, 'platform_type' => 'CLOUD_API',
        ];
    }

    /** @param array<int, array<string, mixed>> $numbers */
    private function fakeMeta(array $numbers, ?ResponseSequence $syncs = null): void
    {
        $fakes = [
            '*/oauth/access_token*' => Http::response(['access_token' => 'business-token'], 200),
            '*/subscribed_apps' => Http::response(['success' => true], 200),
            '*/smb_app_data' => $syncs ?? Http::response(['messaging_product' => 'whatsapp', 'request_id' => 'request-1'], 200),
            '*/phone_numbers*' => Http::response(['data' => array_map(fn (array $number): array => Arr::except($number, ['is_on_biz_app', 'platform_type']), $numbers)], 200),
        ];

        foreach ($numbers as $number) {
            $fakes['*/'.$number['id'].'?*'] = Http::response(Arr::except($number, ['id']), 200);
        }

        Http::fake($fakes);
    }

    /** @return array<int, string> the sync_type of every sync asked from Meta, in order */
    private function syncsAsked(): array
    {
        return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/smb_app_data'))
            ->map(fn (array $pair): string => (string) $pair[0]['sync_type'])
            ->values()
            ->all();
    }
}
