<?php

namespace App\Services\Translation;

use App\Support\Locale\ContentLocale;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Google Cloud Translation, the Basic (v2) API: a translation service, not a language model. */
final class GoogleTranslationProvider implements TranslationProvider
{
    public const ENDPOINT = 'https://translation.googleapis.com/language/translate/v2';

    public function __construct(private readonly string $apiKey) {}

    public function translate(string $text, bool $asHtml): string
    {
        $response = Http::withHeaders(['X-Goog-Api-Key' => $this->apiKey])
            ->acceptJson()
            ->timeout(15)
            ->post(self::ENDPOINT, [
                'q' => $text,
                'source' => ContentLocale::ENGLISH,
                'target' => ContentLocale::BANGLA,
                'format' => $asHtml ? 'html' : 'text',
            ]);

        $response->throw();

        $translated = $response->json('data.translations.0.translatedText');

        if (! is_string($translated) || trim($translated) === '') {
            throw new RuntimeException('The translation service returned no text.');
        }

        // Plain text comes back HTML-escaped (an apostrophe as &#39;): store the characters themselves.
        // HTML keeps its entities, which the page needs.
        return $asHtml ? $translated : html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
