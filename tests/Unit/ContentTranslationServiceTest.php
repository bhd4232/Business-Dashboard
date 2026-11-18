<?php

namespace Tests\Unit;

use App\Services\ContentTranslationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ContentTranslationServiceTest extends TestCase
{
    public function test_the_english_text_goes_out_with_the_company_key_and_the_bangla_comes_back(): void
    {
        Http::fake([ContentTranslationService::ENDPOINT => Http::response(['data' => ['translations' => [['translatedText' => 'চাল']]]])]);

        $this->assertSame('চাল', (new ContentTranslationService('secret-key'))->toBangla('Rice'));

        Http::assertSent(fn (Request $request): bool => $request->url() === ContentTranslationService::ENDPOINT
            && $request->hasHeader('X-Goog-Api-Key', 'secret-key')
            && $request['q'] === 'Rice'
            && $request['source'] === 'en'
            && $request['target'] === 'bn'
            && $request['format'] === 'text');
    }

    public function test_html_is_sent_as_html_so_its_tags_survive(): void
    {
        Http::fake([ContentTranslationService::ENDPOINT => Http::response(['data' => ['translations' => [['translatedText' => '<p>ভালো চাল</p>']]]])]);

        $this->assertSame('<p>ভালো চাল</p>', (new ContentTranslationService('secret-key'))->toBangla('<p>Good rice</p>'));

        Http::assertSent(fn (Request $request): bool => $request['format'] === 'html');
    }

    public function test_without_a_key_nothing_is_sent_and_nothing_is_returned(): void
    {
        Http::fake();

        $this->assertNull((new ContentTranslationService(null))->toBangla('Rice'));
        Http::assertNothingSent();
    }

    public function test_a_text_that_is_already_bangla_is_returned_without_a_call(): void
    {
        Http::fake();

        $this->assertSame('চাল', (new ContentTranslationService('secret-key'))->toBangla(' চাল '));
        Http::assertNothingSent();
    }

    public function test_a_text_over_the_service_limit_is_not_sent(): void
    {
        Http::fake();

        $this->assertNull((new ContentTranslationService('secret-key'))->toBangla(str_repeat('a', ContentTranslationService::MAX_CHARACTERS + 1)));
        Http::assertNothingSent();
    }

    public function test_a_failed_call_returns_null_and_is_reported_to_the_super_admins(): void
    {
        Log::spy();
        Http::fake([ContentTranslationService::ENDPOINT => Http::response(['error' => ['message' => 'API key not valid']], 403)]);

        $this->assertNull((new ContentTranslationService('secret-key'))->toBangla('Rice'));

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message): bool => str_starts_with($message, 'Module error [storefront-translation]'))
            ->once();
    }

    public function test_the_key_is_recognised_as_a_key_only_when_it_is_not_blank(): void
    {
        $this->assertFalse((new ContentTranslationService(null))->hasKey());
        $this->assertTrue((new ContentTranslationService('secret-key'))->hasKey());
    }

    public function test_plain_text_is_stored_decoded_and_html_keeps_its_entities(): void
    {
        Http::fake(fn (Request $request) => Http::response(['data' => ['translations' => [[
            'translatedText' => $request['format'] === 'html' ? '<p>চাল &#39;ভালো&#39;</p>' : 'চাল &#39;ভালো&#39; &amp; দাম',
        ]]]]));

        $service = new ContentTranslationService('secret-key');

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
}
