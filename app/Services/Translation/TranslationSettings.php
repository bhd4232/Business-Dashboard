<?php

namespace App\Services\Translation;

use App\Models\StorefrontSetting;

/**
 * The settings of the translation engine: the engine, its key and, for an AI model, its name and address. They come
 * from the company's storefront row (forCompany) or from the Storefront Settings form (fromValues), so "Test the engine"
 * can try what the admin has typed before it is saved.
 */
final readonly class TranslationSettings
{
    public function __construct(
        public TranslationEngine $engine = TranslationEngine::Google,
        public ?string $apiKey = null,
        public ?string $model = null,
        public ?string $baseUrl = null,
        public ?string $region = null,
    ) {}

    /** The settings saved on the company's storefront row: the Next.js site, or the Blade row without one. */
    public static function forCompany(?int $companyId): self
    {
        $setting = StorefrontSetting::primaryFor($companyId);

        return self::fromValues([
            'translation_engine' => $setting?->translation_engine,
            'translation_model' => $setting?->translation_model,
            'translation_base_url' => $setting?->translation_base_url,
            'translation_credentials' => $setting?->translation_credentials,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values  The storefront setting fields: translation_engine, translation_model,
     *                                        translation_base_url and translation_credentials (api_key, region).
     */
    public static function fromValues(array $values): self
    {
        $credentials = is_array($values['translation_credentials'] ?? null) ? $values['translation_credentials'] : [];
        $engine = is_string($values['translation_engine'] ?? null) ? $values['translation_engine'] : '';

        return new self(
            engine: TranslationEngine::tryFrom($engine) ?? TranslationEngine::Google,
            apiKey: self::clean($credentials['api_key'] ?? null),
            model: self::clean($values['translation_model'] ?? null),
            baseUrl: self::clean($values['translation_base_url'] ?? null),
            region: self::clean($credentials['region'] ?? null),
        );
    }

    /** What is missing before the engine can answer, in words for the admin, or null when it is ready. */
    public function problem(): ?string
    {
        if ($this->apiKey === null) {
            return __('Add the Translation API key in Storefront Settings (Next.js site) first.');
        }

        if ($this->engine->usesModel() && $this->model === null) {
            return __('Enter the AI model name in Storefront Settings (Next.js site) first.');
        }

        if ($this->engine->usesBaseUrl()) {
            if ($this->baseUrl === null) {
                return __('Enter the AI service address in Storefront Settings (Next.js site) first.');
            }

            if (! str_starts_with($this->baseUrl, 'https://')) {
                return __('The AI service address must start with https://.');
            }
        }

        return null;
    }

    private static function clean(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
