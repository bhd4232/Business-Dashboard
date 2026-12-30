<?php

namespace Tests\Feature;

use App\Filament\Pages\ImageProviderSettings;
use App\Filament\Pages\PromptEnhancerSettings;
use App\Models\Company;
use App\Models\User;
use App\Notifications\BusinessAlert;
use App\Services\Ai\AiConnectionCheck;
use App\Services\CompanyContext;
use App\Services\Crm\AiSettingsService;
use App\Services\ImageGeneration\ImageProviderSettingsService;
use App\Services\PromptEnhancement\PromptEnhancerConfigService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class AiProviderCheckTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Check Co',
            'slug' => 'check-co-'.uniqid(),
            'invoice_prefix' => 'CHK'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        $this->actingAs($this->user);
    }

    private function check(): AiConnectionCheck
    {
        return app(AiConnectionCheck::class);
    }

    public function test_a_text_connection_that_answers_is_reported_as_working(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'OK'], 'finish_reason' => 'stop']]])]);

        $answer = $this->check()->text('openai', 'sk-live', 'gpt-6-luna', null);

        $this->assertSame(AiConnectionCheck::OK, $answer['status']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.openai.com/v1/chat/completions');
    }

    public function test_a_refused_key_is_reported_without_showing_it(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Incorrect API key provided: sk-secret-123']], 401)]);

        $answer = $this->check()->text('openai', 'sk-secret-123', 'gpt-6-luna', null);

        $this->assertSame(AiConnectionCheck::FAILED, $answer['status']);
        $this->assertStringContainsString('401', $answer['message']);
        $this->assertStringNotContainsString('sk-secret-123', $answer['message']);
    }

    public function test_a_web_page_instead_of_an_ai_answer_fails(): void
    {
        Http::fake(['*' => Http::response('<html>Welcome</html>', 200)]);

        $answer = $this->check()->text('anthropic', 'sk-live', 'claude-haiku-5-5', 'https://example.com/messages');

        $this->assertSame(AiConnectionCheck::FAILED, $answer['status']);
    }

    public function test_voice_is_tested_with_a_short_silent_recording(): void
    {
        Http::fake(['api.openai.com/v1/audio/transcriptions' => Http::response(['text' => ''])]);

        $answer = $this->check()->voice('sk-live', '', null);

        $this->assertSame(AiConnectionCheck::OK, $answer['status']);
        Http::assertSent(fn (Request $request): bool => $request->isMultipart()
            && collect($request->data())->contains(fn (array $part): bool => $part['name'] === 'file' && str_starts_with((string) $part['contents'], 'RIFF')));
    }

    public function test_a_media_provider_is_only_asked_about_its_model(): void
    {
        Http::fake([
            'api.openai.com/v1/models/gpt-image-2.6-flare' => Http::response(['id' => 'gpt-image-2.6-flare']),
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'not found']], 404),
        ]);

        $found = $this->check()->media(['api_format' => 'openai', 'model' => 'gpt-image-2.6-flare', 'api_key' => 'sk-live', 'base_url' => '']);
        $missing = $this->check()->media(['api_format' => 'google', 'model' => 'gemini-nope', 'api_key' => 'g-live', 'base_url' => '']);
        $custom = $this->check()->media(['api_format' => 'custom', 'model' => 'x', 'api_key' => 'sk-live', 'base_url' => 'https://images.example.com']);

        $this->assertSame(AiConnectionCheck::OK, $found['status']);
        $this->assertSame(AiConnectionCheck::FAILED, $missing['status']);
        $this->assertSame(AiConnectionCheck::UNTESTED, $custom['status']);
        Http::assertSentCount(2);
    }

    public function test_the_daily_check_tells_super_admins_once_about_a_switched_off_model(): void
    {
        Http::fake();
        app(AiSettingsService::class)->save($this->company, AiSettingsService::TOOL_MESSAGING, [
            'enabled' => true, 'api_format' => 'anthropic', 'model' => 'claude-3-opus', 'api_key' => 'sk-ant',
        ]);
        // Saving settings tells the team the company changed; only the check's own alerts are counted.
        Notification::fake();

        $this->artisan('ai:check-models')->assertExitCode(0);
        $this->artisan('ai:check-models')->assertExitCode(0);

        Notification::assertSentToTimes($this->user, BusinessAlert::class, 1);
        Notification::assertSentTo($this->user, BusinessAlert::class, fn (BusinessAlert $alert): bool => str_contains(
            (string) json_encode($alert->toDatabase($this->user), JSON_UNESCAPED_UNICODE),
            'claude-3-opus',
        ));
        Http::assertNothingSent();
    }

    public function test_the_daily_check_reports_a_key_the_provider_refuses(): void
    {
        Http::fake(['api.openai.com/v1/models/*' => Http::response(['error' => ['message' => 'bad key']], 401)]);
        app(ImageProviderSettingsService::class)->save($this->company, [
            ['label' => 'Studio', 'api_format' => 'openai', 'model' => 'gpt-image-2.6-flare', 'api_key' => 'sk-old', 'is_default' => true],
        ]);
        Notification::fake();

        $this->artisan('ai:check-models')->assertExitCode(0);

        Notification::assertSentTo($this->user, BusinessAlert::class, fn (BusinessAlert $alert): bool => str_contains(
            (string) json_encode($alert->toDatabase($this->user), JSON_UNESCAPED_UNICODE),
            'Studio',
        ));
    }

    public function test_the_daily_check_stays_quiet_when_everything_answers(): void
    {
        Http::fake(['api.anthropic.com/v1/models/*' => Http::response(['id' => 'claude-haiku-5-5'])]);
        app(PromptEnhancerConfigService::class)->save($this->company, [
            'enabled' => true, 'api_format' => 'anthropic', 'model' => 'claude-haiku-5-5', 'api_key' => 'sk-ant',
        ]);
        Notification::fake();

        $this->artisan('ai:check-models')->assertExitCode(0);

        Notification::assertNothingSent();
    }

    public function test_the_page_button_never_sends_the_saved_key_to_a_changed_address(): void
    {
        Http::fake(['api.openai.com/v1/models/*' => Http::response(['id' => 'gpt-image-2.6-flare'])]);
        app(ImageProviderSettingsService::class)->save($this->company, [
            ['label' => 'Studio', 'api_format' => 'openai', 'model' => 'gpt-image-2.6-flare', 'api_key' => 'sk-saved', 'is_default' => true],
        ]);

        $page = Livewire::test(ImageProviderSettings::class);
        $item = array_key_first($page->get('data.image_provider_profiles'));
        $button = TestAction::make('testProvider')->schemaComponent("image_provider_profiles.{$item}.api_key");

        $page->callAction($button);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer sk-saved'));

        $page->set("data.image_provider_profiles.{$item}.base_url", 'https://elsewhere.example.com/v1/images/generations')
            ->callAction($button);
        Http::assertSentCount(1);
    }

    public function test_the_prompt_enhancer_button_tries_the_typed_settings(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'OK']], 'stop_reason' => 'end_turn'])]);

        Livewire::test(PromptEnhancerSettings::class)
            ->set('data.api_format', 'anthropic')
            ->set('data.model', 'claude-haiku-5-5')
            ->set('data.api_key', 'sk-typed')
            ->callAction(TestAction::make('testConnection')->schemaComponent('api_key'))
            ->assertNotified(__('It works: the key and the model ":model" answered.', ['model' => 'claude-haiku-5-5']));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-api-key', 'sk-typed'));
    }
}
