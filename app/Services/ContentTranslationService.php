<?php

namespace App\Services;

use App\Services\Ai\AiUsage;
use App\Services\Translation\AnthropicTranslationProvider;
use App\Services\Translation\AzureTranslationProvider;
use App\Services\Translation\CountsTokens;
use App\Services\Translation\GoogleTranslationProvider;
use App\Services\Translation\OpenAiCompatibleTranslationProvider;
use App\Services\Translation\TranslationEngine;
use App\Services\Translation\TranslationProvider;
use App\Services\Translation\TranslationSettings;
use App\Support\Locale\ContentLocale;
use App\Support\ModuleGuard;
use App\Support\SecretScrubber;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;
use Throwable;

/**
 * Writes the Bangla version of admin-entered English text: the AI icon next to a Bangla field, the "Translate all to
 * Bangla" button of a page, and the storefront:translate-drafts command for existing records.
 *
 * Nothing is translated on its own: every call starts from an admin's click or from the command. The engine (Google
 * Cloud Translation, Microsoft Azure Translator, or an AI model), its key, and for an AI model its name and address
 * come from the company's Storefront Settings (Next.js site), see TranslationSettings. Without a complete setup
 * nothing is sent anywhere and the admin types the Bangla text.
 */
final class ContentTranslationService
{
    /** The longest English text sent in one request. */
    public const MAX_CHARACTERS = 25000;

    public function __construct(
        private readonly TranslationSettings $settings,
        private readonly ?int $companyId = null,
    ) {}

    public static function forCompany(?int $companyId): self
    {
        return new self(TranslationSettings::forCompany($companyId), $companyId);
    }

    /** What is missing before the engine can work, in words for the admin, or null when it is ready. */
    public function problem(): ?string
    {
        return $this->settings->problem();
    }

    public function hasKey(): bool
    {
        return $this->settings->apiKey !== null;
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
     * version can be made: an empty text, an incomplete setup, a text over the limit, or a failed call. A failed call
     * is reported to the Super Admins through ModuleGuard, never hidden.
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

        if ($this->problem() !== null || mb_strlen($text) > self::MAX_CHARACTERS) {
            return null;
        }

        $translated = $this->translate($text, $html ?? self::looksLikeHtml($text));

        return $translated !== null && $translated !== '' ? $translated : null;
    }

    /** One call to the engine, logged in the AI usage log; null when it failed or the AI budget is used up. */
    private function translate(string $text, bool $asHtml): ?string
    {
        $usage = app(AiUsage::class);
        $model = $this->settings->model ?? $this->settings->engine->value;

        if (! $usage->allowed($this->companyId, AiUsage::TRANSLATION, $model)) {
            return null;
        }

        $provider = $this->provider();
        $row = ['provider' => $this->settings->engine->value, 'model' => $model];
        $started = microtime(true);

        try {
            $translated = trim($provider->translate($text, $asHtml));
        } catch (Throwable $exception) {
            $usage->record($this->companyId, AiUsage::TRANSLATION, [
                ...$row,
                'status' => AiUsage::FAILED,
                'error' => SecretScrubber::scrub($exception->getMessage(), [(string) $this->settings->apiKey]),
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);
            ModuleGuard::report('storefront-translation', $exception);

            return null;
        }

        $usage->record($this->companyId, AiUsage::TRANSLATION, [
            ...$row,
            ...($provider instanceof CountsTokens ? AiUsage::tokens($provider->lastUsage()) : []),
            'status' => AiUsage::OK,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        return $translated;
    }

    /**
     * The engine's answer to one short sentence, for the "Test the engine" button. Unlike toBangla() it does not hide a
     * failure: the exception says what the service answered.
     *
     * @throws RuntimeException when the setup is incomplete or the answer is empty
     * @throws Throwable when the service cannot answer
     */
    public function testTranslation(string $sample = 'Good morning'): string
    {
        if (($problem = $this->problem()) !== null) {
            throw new RuntimeException($problem);
        }

        $translated = trim($this->provider()->translate($sample, false));

        if ($translated === '') {
            throw new RuntimeException(__('The engine answered with an empty text.'));
        }

        return $translated;
    }

    /**
     * Fills the missing Bangla versions of $fields on $record, then saves it. A field that already has a Bangla
     * version is never touched, and the base (English) text is never changed. With $dryRun nothing is written.
     *
     * @param  list<string>  $fields
     * @return array{filled: list<string>, bangla_main: list<string>, unavailable: list<string>}
     *                                                                                           filled: a Bangla version is written (or would be). bangla_main: the base text is already
     *                                                                                           Bangla, so the English version still has to be entered. unavailable: no setup, too long,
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
                $canTranslate = self::containsBangla($main)
                    || ($this->problem() === null && mb_strlen(trim($main)) <= self::MAX_CHARACTERS);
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

    /** The provider of the chosen engine. Only called once problem() is null, so every setting it needs is present. */
    private function provider(): TranslationProvider
    {
        $settings = $this->settings;

        return match ($settings->engine) {
            TranslationEngine::Google => new GoogleTranslationProvider((string) $settings->apiKey),
            TranslationEngine::Azure => new AzureTranslationProvider((string) $settings->apiKey, $settings->region),
            TranslationEngine::OpenAi => new OpenAiCompatibleTranslationProvider(
                (string) $settings->apiKey,
                (string) $settings->baseUrl,
                (string) $settings->model,
            ),
            TranslationEngine::Anthropic => new AnthropicTranslationProvider((string) $settings->apiKey, (string) $settings->model),
        };
    }
}
