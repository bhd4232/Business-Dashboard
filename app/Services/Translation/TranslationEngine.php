<?php

namespace App\Services\Translation;

/**
 * The service that writes the Bangla version of admin-entered text. The admin picks it in Storefront Settings (Next.js
 * site), so the engine and the AI model can be changed without a code change.
 */
enum TranslationEngine: string
{
    case Google = 'google';
    case Azure = 'azure';
    case OpenAi = 'openai';
    case Anthropic = 'anthropic';

    public function label(): string
    {
        return match ($this) {
            self::Google => __('Google Cloud Translation'),
            self::Azure => __('Microsoft Azure Translator'),
            self::OpenAi => __('AI model (OpenAI-compatible: DeepSeek, OpenAI, OpenRouter and others)'),
            self::Anthropic => __('AI model (Anthropic Claude)'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $engine) {
            $options[$engine->value] = $engine->label();
        }

        return $options;
    }

    /** An AI model: the engine needs the name of the model. */
    public function usesModel(): bool
    {
        return $this === self::OpenAi || $this === self::Anthropic;
    }

    /** The OpenAI-compatible engine needs the address of its API. The address of Claude is fixed. */
    public function usesBaseUrl(): bool
    {
        return $this === self::OpenAi;
    }

    /** Azure's region, needed when the Translator resource is regional. */
    public function usesRegion(): bool
    {
        return $this === self::Azure;
    }
}
