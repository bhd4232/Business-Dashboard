<?php

namespace App\Services\Translation;

use App\Support\Locale\ContentLocale;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Microsoft Azure Translator (Text translation 3.0): a translation service, not a language model. */
final class AzureTranslationProvider implements TranslationProvider
{
    public const ENDPOINT = 'https://api.cognitive.microsofttranslator.com/translate';

    public function __construct(
        private readonly string $apiKey,
        private readonly ?string $region = null,
    ) {}

    public function translate(string $text, bool $asHtml): string
    {
        $response = Http::withHeaders(array_filter([
            'Ocp-Apim-Subscription-Key' => $this->apiKey,
            'Ocp-Apim-Subscription-Region' => $this->region,
        ]))
            ->acceptJson()
            ->timeout(15)
            ->post(self::ENDPOINT.'?'.http_build_query([
                'api-version' => '3.0',
                'from' => ContentLocale::ENGLISH,
                'to' => ContentLocale::BANGLA,
                'textType' => $asHtml ? 'html' : 'plain',
            ]), [['Text' => $text]]);

        $response->throw();

        $translated = $response->json('0.translations.0.text');

        if (! is_string($translated) || trim($translated) === '') {
            throw new RuntimeException('The translation service returned no text.');
        }

        return $translated;
    }
}
