<?php

namespace Tests\Unit;

use App\Services\ContentTranslationService;
use App\Services\Translation\AnthropicTranslationProvider;
use App\Services\Translation\AzureTranslationProvider;
use App\Services\Translation\GoogleTranslationProvider;
use App\Services\Translation\TranslationEngine;
use App\Services\Translation\TranslationSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ContentTranslationServiceTest extends TestCase
{
    public function test_google_sends_the_english_text_with_the_company_key_and_returns_the_bangla(): void
    {
        Http::fake([GoogleTranslationProvider::ENDPOINT => Http::response(['data' => ['translations' => [['translatedText' => 'চাল']]]])]);

        $this->assertSame('চাল', $this->google('secret-key')->toBangla('Rice'));

        Http::assertSent(fn (Request $request): bool => $request->url() === GoogleTranslationProvider::ENDPOINT
            && $request->hasHeader('X-Goog-Api-Key', 'secret-key')
            && $request['q'] === 'Rice'
            && $request['source'] === 'en'
            && $request['target'] === 'bn'
            && $request['format'] === 'text');
    }

    public function test_html_is_sent_as_html_so_its_tags_survive(): void
    {
        Http::fake([GoogleTranslationProvider::ENDPOINT => Http::response(['data' => ['translations' => [['translatedText' => '<p>ভালো চাল</p>']]]])]);

        $this->assertSame('<p>ভালো চাল</p>', $this->google('secret-key')->toBangla('<p>Good rice</p>'));

        Http::assertSent(fn (Request $request): bool => $request['format'] === 'html');
    }

    public function test_without_a_key_nothing_is_sent_and_nothing_is_returned(): void
    {
        Http::fake();

        $this->assertNull($this->google(null)->toBangla('Rice'));
        Http::assertNothingSent();
    }

    public function test_a_text_that_is_already_bangla_is_returned_without_a_call(): void
    {
        Http::fake();

        $this->assertSame('চাল', $this->google('secret-key')->toBangla(' চাল '));
        Http::assertNothingSent();
    }

    public function test_a_text_over_the_service_limit_is_not_sent(): void
    {
        Http::fake();

        $this->assertNull($this->google('secret-key')->toBangla(str_repeat('a', ContentTranslationService::MAX_CHARACTERS + 1)));
        Http::assertNothingSent();
    }

    public function test_a_failed_call_returns_null_and_is_reported_to_the_super_admins(): void
    {
        Log::spy();
        Http::fake([GoogleTranslationProvider::ENDPOINT => Http::response(['error' => ['message' => 'API key not valid']], 403)]);

        $this->assertNull($this->google('secret-key')->toBangla('Rice'));

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message): bool => str_starts_with($message, 'Module error [storefront-translation]'))
            ->once();
    }

    public function test_plain_text_is_stored_decoded_and_html_keeps_its_entities(): void
    {
        Http::fake(fn (Request $request) => Http::response(['data' => ['translations' => [[
            'translatedText' => $request['format'] === 'html' ? '<p>চাল &#39;ভালো&#39;</p>' : 'চাল &#39;ভালো&#39; &amp; দাম',
        ]]]]));

        $service = $this->google('secret-key');

        $this->assertSame("চাল 'ভালো' & দাম", $service->toBangla('Rice'), 'plain text: the characters, not the escapes');
        $this->assertSame('<p>চাল &#39;ভালো&#39;</p>', $service->toBangla('<p>Rice</p>'), 'HTML keeps its entities');
    }

    public function test_the_bangla_and_html_checks(): void
    {
        $this->assertTrue(ContentTranslationService::containsBangla('চাল'));
        $this->assertFalse(ContentTranslationService::containsBangla('Rice'));
        $this->assertTrue(ContentTranslationService::looksLikeHtml('<p>Good</p>'));
        $this->assertFalse(ContentTranslationService::looksLikeHtml('Rice < 5 kg'));
    }

    public function test_azure_sends_the_key_the_region_and_the_text_type_and_reads_the_translation(): void
    {
        Http::fake(fn () => Http::response([['translations' => [['text' => 'চাল', 'to' => 'bn']]]]));
        $service = new ContentTranslationService(new TranslationSettings(
            engine: TranslationEngine::Azure,
            apiKey: 'azure-key',
            region: 'southeastasia',
        ));

        $this->assertSame('চাল', $service->toBangla('Rice'));

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), AzureTranslationProvider::ENDPOINT)
            && str_contains($request->url(), 'api-version=3.0')
            && str_contains($request->url(), 'from=en')
            && str_contains($request->url(), 'to=bn')
            && str_contains($request->url(), 'textType=plain')
            && $request->hasHeader('Ocp-Apim-Subscription-Key', 'azure-key')
            && $request->hasHeader('Ocp-Apim-Subscription-Region', 'southeastasia')
            && data_get($request->data(), '0.Text') === 'Rice');
    }

    public function test_an_ai_model_sends_the_chat_request_to_the_chosen_address_with_the_model_name(): void
    {
        Http::fake(fn () => Http::response(['choices' => [['message' => ['content' => 'পাইকারি উপহার']]]]));
        $service = new ContentTranslationService(new TranslationSettings(
            engine: TranslationEngine::OpenAi,
            apiKey: 'ai-key',
            model: 'deepseek-flash',
            baseUrl: 'https://api.deepseek.com/',
        ));

        $this->assertSame('পাইকারি উপহার', $service->toBangla('Wholesale gifts'));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.deepseek.com/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer ai-key')
            && $request['model'] === 'deepseek-flash'
            && $request['messages'][0]['role'] === 'system'
            && str_contains($request['messages'][0]['content'], 'Bangla')
            && $request['messages'][1] === ['role' => 'user', 'content' => 'Wholesale gifts']);
    }

    public function test_a_code_fence_around_an_ai_answer_is_removed(): void
    {
        Http::fake(fn () => Http::response(['choices' => [['message' => ['content' => "```\nপাইকারি উপহার\n```"]]]]));
        $service = new ContentTranslationService(new TranslationSettings(
            engine: TranslationEngine::OpenAi,
            apiKey: 'ai-key',
            model: 'deepseek-flash',
            baseUrl: 'https://api.deepseek.com',
        ));

        $this->assertSame('পাইকারি উপহার', $service->toBangla('Wholesale gifts'));
    }

    public function test_claude_sends_the_key_the_version_and_the_model_and_joins_the_text_blocks(): void
    {
        Http::fake(fn () => Http::response(['content' => [
            ['type' => 'text', 'text' => 'পাইকারি '],
            ['type' => 'text', 'text' => 'উপহার'],
        ]]));
        $service = new ContentTranslationService(new TranslationSettings(
            engine: TranslationEngine::Anthropic,
            apiKey: 'claude-key',
            model: 'claude-haiku-5-5',
        ));

        $this->assertSame('পাইকারি উপহার', $service->toBangla('Wholesale gifts'));

        Http::assertSent(fn (Request $request): bool => $request->url() === AnthropicTranslationProvider::ENDPOINT
            && $request->hasHeader('x-api-key', 'claude-key')
            && $request->hasHeader('anthropic-version', AnthropicTranslationProvider::API_VERSION)
            && $request['model'] === 'claude-haiku-5-5'
            && $request['messages'] === [['role' => 'user', 'content' => 'Wholesale gifts']]);
    }

    public function test_an_ai_model_without_its_address_is_not_called_and_the_problem_is_named(): void
    {
        Http::fake();
        $service = new ContentTranslationService(new TranslationSettings(
            engine: TranslationEngine::OpenAi,
            apiKey: 'ai-key',
            model: 'deepseek-flash',
        ));

        $this->assertSame('Enter the AI service address in Storefront Settings (Next.js site) first.', $service->problem());
        $this->assertNull($service->toBangla('Rice'));
        Http::assertNothingSent();
    }

    public function test_an_ai_service_address_must_start_with_https(): void
    {
        $settings = new TranslationSettings(
            engine: TranslationEngine::OpenAi,
            apiKey: 'ai-key',
            model: 'deepseek-flash',
            baseUrl: 'http://api.example.test',
        );

        $this->assertSame('The AI service address must start with https://.', $settings->problem());
    }

    public function test_the_settings_read_from_the_form_values_default_to_google_and_ignore_blank_strings(): void
    {
        $settings = TranslationSettings::fromValues([
            'translation_engine' => 'unknown-engine',
            'translation_model' => '   ',
            'translation_credentials' => ['api_key' => ' key '],
        ]);

        $this->assertSame(TranslationEngine::Google, $settings->engine);
        $this->assertSame('key', $settings->apiKey);
        $this->assertNull($settings->model);
        $this->assertNull($settings->problem());
    }

    public function test_the_test_button_reports_the_service_answer_when_it_fails(): void
    {
        Http::fake(fn () => Http::response(['error' => ['message' => 'Authentication Fails']], 401));
        $service = new ContentTranslationService(new TranslationSettings(
            engine: TranslationEngine::Anthropic,
            apiKey: 'wrong-key',
            model: 'claude-haiku-5-5',
        ));

        $this->expectException(RequestException::class);

        $service->testTranslation();
    }

    public function test_the_test_button_returns_the_bangla_of_the_sample_sentence(): void
    {
        Http::fake(fn () => Http::response(['data' => ['translations' => [['translatedText' => 'সুপ্রভাত']]]]));

        $this->assertSame('সুপ্রভাত', $this->google('secret-key')->testTranslation());
    }

    private function google(?string $apiKey): ContentTranslationService
    {
        return new ContentTranslationService(new TranslationSettings(apiKey: $apiKey));
    }
}
