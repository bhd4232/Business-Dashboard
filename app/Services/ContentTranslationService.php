<?php

namespace App\Services;

use App\Models\StorefrontSetting;
use App\Support\Locale\ContentLocale;
use App\Support\ModuleGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Writes the Bangla version of admin-entered English text: the auto-fill next to the English field in the admin,
 * and the storefront:translate-drafts command for existing records.
 *
 * The service is Google Cloud Translation (v2), which translates into Bangla. Its key is the company's encrypted
 * "Translation API key" in Storefront Settings, like the other website credentials. Without a key nothing is sent
 * anywhere and the admin types the Bangla text.
 */
final class ContentTranslationService
{
    public const ENDPOINT = 'https://translation.googleapis.com/language/translate/v2';

    /** Google accepts at most 30,000 characters per request. A longer text is left for the admin to write. */
    public const MAX_CHARACTERS = 25000;

    public function __construct(private readonly ?string $apiKey = null) {}

    public static function forCompany(?int $companyId): self
    {
        $credentials = StorefrontSetting::primaryFor($companyId)?->translation_credentials ?? [];
        $key = is_array($credentials) ? ($credentials['api_key'] ?? null) : null;

        return new self(is_string($key) && trim($key) !== '' ? trim($key) : null);
    }

    public function hasKey(): bool
    {
        return $this->apiKey !== null;
    }

    /** True when the text contains Bangla letters (the Bangla Unicode block). */
    public static function containsBangla(string $text): bool
    {
        return preg_match('/[\x{0980}-\x{09FF}]/u', $text) === 1;
    }

    /** True when the text contains HTML tags, as the rich-text description does. */
    public static function looksLikeHtml(string $text): bool
    {
        return preg_match('#</?[a-z][^>]*>#i', $text) === 1;
    }

    /**
     * The Bangla version of an English text. A text that is already Bangla is returned as it is. Returns null when no
     * version can be made: no key, an empty text, a text over the limit, or a failed call. A failed call is reported
     * to the Super Admins through ModuleGuard, never hidden.
     */
    public function toBangla(string $text, ?bool $html = null): ?string
    {
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        if (self::containsBangla($text)) {
            return $text;
        }

        if ($this->apiKey === null || mb_strlen($text) > self::MAX_CHARACTERS) {
            return null;
        }

        $asHtml = $html ?? self::looksLikeHtml($text);

        try {
            $response = Http::withHeaders(['X-Goog-Api-Key' => $this->apiKey])
                ->acceptJson()
                ->timeout(15)
                ->post(self::ENDPOINT, [
                    'q' => $text,
                    'source' => ContentLocale::ENGLISH,
                    'target' => ContentLocale::BANGLA,
                    'format' => $asHtml ? 'html' : 'text',
                ]);

            if ($response->failed()) {
                throw new RuntimeException('The translation service answered HTTP '.$response->status().'.');
            }

            $translated = $response->json('data.translations.0.translatedText');

            if (! is_string($translated) || trim($translated) === '') {
                throw new RuntimeException('The translation service returned no text.');
            }

            // Plain text comes back HTML-escaped (an apostrophe as &#39;): store the characters themselves.
            // HTML keeps its entities, which the page needs.
            return trim($asHtml ? $translated : html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } catch (Throwable $exception) {
            ModuleGuard::report('storefront-translation', $exception);

            return null;
        }
    }

    /**
     * Fills the missing Bangla versions of $fields on $record, then saves it. A field that already has a Bangla
     * version is never touched, and the base (English) text is never changed. With $dryRun nothing is written.
     *
     * @param  list<string>  $fields
     * @return array{filled: list<string>, bangla_main: list<string>, unavailable: list<string>}
     *                                                                                           filled: a Bangla version is written (or would be). bangla_main: the base text is already
     *                                                                                           Bangla, so the English version still has to be entered. unavailable: no key, too long,
     *                                                                                           or the call failed.
     */
    public function fillMissing(Model $record, array $fields, bool $dryRun = false): array
    {
        $report = ['filled' => [], 'bangla_main' => [], 'unavailable' => []];

        foreach ($fields as $field) {
            if ($record->translationFor($field, ContentLocale::BANGLA) !== null) {
                continue;
            }

            $main = $record->getAttribute($field);

            if (! is_string($main) || trim($main) === '') {
                continue;
            }

            if (self::containsBangla($main)) {
                $report['bangla_main'][] = $field;
            }

            // A dry run only counts: no call to the service, nothing written.
            if ($dryRun) {
                $canTranslate = self::containsBangla($main) || ($this->hasKey() && mb_strlen(trim($main)) <= self::MAX_CHARACTERS);
                $report[$canTranslate ? 'filled' : 'unavailable'][] = $field;

                continue;
            }

            $bangla = $this->toBangla($main);

            if ($bangla === null) {
                $report['unavailable'][] = $field;

                continue;
            }

            $report['filled'][] = $field;
            $record->setTranslation($field, ContentLocale::BANGLA, $bangla);
        }

        if (! $dryRun && $report['filled'] !== []) {
            $record->save();
        }

        return $report;
    }
}
