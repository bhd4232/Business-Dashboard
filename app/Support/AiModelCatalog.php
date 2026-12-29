<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Models a provider has switched off, or has said it will. A saved setting that still names one stops working, so
 * the screens warn and name the model to use instead. Dates and replacements are from each provider's own
 * documentation (read 2026-12-29). Only calls to the provider's own address are stopped: a proxy or a gateway may
 * still serve an old model, under its own name.
 */
final class AiModelCatalog
{
    /** Warn this many days before the provider switches a model off. */
    public const WARN_DAYS = 90;

    /** @var array<string, array{0: string, 1: string}> model => [date it stops, what to use instead] */
    private const ENDS = [
        // Anthropic
        'claude-opus-4-5' => ['2027-01-22', 'claude-opus-5-6'],
        'claude-sonnet-4-5' => ['2026-11-30', 'claude-sonnet-5-6'],
        'claude-opus-4-1' => ['2026-08-05', 'claude-opus-5-6'],
        'claude-sonnet-4' => ['2026-06-15', 'claude-sonnet-5-6'],
        'claude-sonnet-4-0' => ['2026-06-15', 'claude-sonnet-5-6'],
        'claude-opus-4' => ['2026-06-15', 'claude-opus-5-6'],
        'claude-opus-4-0' => ['2026-06-15', 'claude-opus-5-6'],
        'claude-3-haiku' => ['2026-04-20', 'claude-haiku-5-5'],
        'claude-3-7-sonnet' => ['2026-02-19', 'claude-sonnet-5-6'],
        'claude-3-7-sonnet-latest' => ['2026-02-19', 'claude-sonnet-5-6'],
        'claude-3-5-haiku' => ['2026-02-19', 'claude-haiku-5-5'],
        'claude-3-5-haiku-latest' => ['2026-02-19', 'claude-haiku-5-5'],
        'claude-3-opus' => ['2026-01-05', 'claude-opus-5-6'],
        'claude-3-opus-latest' => ['2026-01-05', 'claude-opus-5-6'],
        'claude-3-5-sonnet' => ['2025-10-28', 'claude-sonnet-5-6'],
        'claude-3-5-sonnet-latest' => ['2025-10-28', 'claude-sonnet-5-6'],
        'claude-3-sonnet' => ['2025-07-21', 'claude-sonnet-5-6'],
        'claude-2.1' => ['2025-07-21', 'claude-sonnet-5-6'],
        'claude-2.0' => ['2025-07-21', 'claude-sonnet-5-6'],

        // OpenAI text
        'gpt-3.5-turbo' => ['2026-10-23', 'gpt-5.6-terra'],
        'gpt-3.5-turbo-1106' => ['2026-09-28', 'gpt-5.6-terra'],
        'gpt-4' => ['2026-10-23', 'gpt-5.6-sol'],
        'gpt-4-0613' => ['2026-10-23', 'gpt-5.6-sol'],
        'gpt-4-1106-preview' => ['2026-10-23', 'gpt-5.6-sol'],
        'gpt-4-turbo' => ['2026-10-23', 'gpt-5.6-sol'],
        'gpt-4o-2024-05-13' => ['2026-10-23', 'gpt-5.6-sol'],
        'gpt-4.1-nano' => ['2026-10-23', 'gpt-5.6-luna'],
        'o1' => ['2026-10-23', 'gpt-5.6-sol'],
        'o1-pro' => ['2026-10-23', 'gpt-5.6-sol'],
        'o3-mini' => ['2026-10-23', 'gpt-5.6-sol'],
        'o4-mini' => ['2026-10-23', 'gpt-5.6-terra'],
        'o3' => ['2026-12-11', 'gpt-6.2-sol'],
        'o3-pro' => ['2026-12-11', 'gpt-6.2-sol'],
        'gpt-5' => ['2026-12-11', 'gpt-6.2-sol'],
        'gpt-5-pro' => ['2026-12-11', 'gpt-6.2-sol'],
        'gpt-5-mini' => ['2026-12-11', 'gpt-5.6-terra'],
        'gpt-5-nano' => ['2026-12-11', 'gpt-6-luna'],
        'gpt-5-chat-latest' => ['2026-07-23', 'gpt-5.6-sol'],
        'gpt-5.1-chat-latest' => ['2026-07-23', 'gpt-5.6-sol'],
        'gpt-5.2-chat-latest' => ['2026-08-10', 'gpt-5.6-sol'],
        'gpt-5.3-chat-latest' => ['2026-08-10', 'gpt-5.6-sol'],
        'gpt-4o' => ['2027-01-14', 'gpt-6-luna'],
        'gpt-4o-mini' => ['2027-01-14', 'gpt-6-luna'],
        'gpt-4.1' => ['2027-01-14', 'gpt-6-luna'],
        'gpt-4.1-mini' => ['2027-01-14', 'gpt-6-luna'],
        'gpt-5.1' => ['2027-04-01', 'gpt-6.2-sol'],
        'gpt-5.4-nano' => ['2027-04-01', 'gpt-6-luna'],

        // OpenAI images and speech
        'dall-e-2' => ['2026-05-12', 'gpt-image-2.6-flare'],
        'dall-e-3' => ['2026-05-12', 'gpt-image-2.6-flare'],
        'gpt-image-1' => ['2026-10-23', 'gpt-image-2.6-flare'],
        'gpt-image-1-mini' => ['2026-12-01', 'gpt-image-2.6-flare'],
        'gpt-image-1.5' => ['2026-12-01', 'gpt-image-2.6-flare'],
        'gpt-image-2' => ['2027-02-10', 'gpt-image-2.6-sunburst'],
        'whisper-1' => ['2027-02-26', 'gpt-transcribe'],
        'gpt-4o-transcribe' => ['2027-02-26', 'gpt-transcribe'],
        'gpt-4o-transcribe-diarize' => ['2027-02-26', 'gpt-transcribe'],
        'gpt-4o-mini-transcribe' => ['2027-02-26', 'gpt-transcribe'],

        // Google images
        'gemini-2.0-flash-preview-image-generation' => ['2025-11-14', 'gemini-nano-banana-3'],
        'gemini-2.5-flash-image-preview' => ['2026-01-15', 'gemini-nano-banana-3'],
        'gemini-3.1-flash-image-preview' => ['2026-06-25', 'gemini-nano-banana-3'],
        'gemini-3-pro-image-preview' => ['2026-06-25', 'gemini-3-pro-image'],
        'gemini-2.5-flash-image' => ['2027-03-15', 'gemini-3.1-flash-lite-image'],
        'imagen-3.0-generate-002' => ['2025-11-10', 'gemini-nano-banana-3'],
        'imagen-4.0-generate-preview-06-06' => ['2026-02-17', 'gemini-nano-banana-3'],
        'imagen-4.0-ultra-generate-preview-06-06' => ['2026-02-17', 'gemini-nano-banana-3'],

        // Google video
        'veo-2.0-generate-001' => ['2026-06-30', 'gemini-omni-1.2-flash'],
        'veo-3.0-generate-001' => ['2026-06-30', 'gemini-omni-1.2-flash'],
        'veo-3.0-fast-generate-001' => ['2026-06-30', 'gemini-omni-1.2-flash'],
        'veo-3.0-generate-preview' => ['2025-11-12', 'gemini-omni-1.2-flash'],
        'veo-3.0-fast-generate-preview' => ['2025-11-12', 'gemini-omni-1.2-flash'],
        'gemini-omni-flash-preview' => ['2026-10-22', 'gemini-omni-1.2-flash'],
    ];

    /** @var array<string, array{0: string, 1: string}> the rest of a family, by the start of the name */
    private const FAMILY_ENDS = [
        'imagen-' => ['2026-08-17', 'gemini-nano-banana-3'],
        'veo-' => ['2026-10-22', 'gemini-omni-1.2-flash'],
    ];

    /**
     * What a provider has said about this model, or null when nothing is known or the end is far off.
     *
     * @return array{model: string, date: Carbon, replacement: string, retired: bool}|null
     */
    public static function notice(?string $model): ?array
    {
        $name = strtolower(trim((string) $model));
        $name = preg_replace('#^models/#', '', $name) ?? $name;

        if ($name === '') {
            return null;
        }

        // A dated snapshot ("claude-sonnet-4-5-20250929", "gpt-5-2025-08-07") ends with its family.
        $family = preg_replace('/-(\d{8}|\d{4}-\d{2}-\d{2})$/', '', $name) ?? $name;
        $end = self::ENDS[$name] ?? self::ENDS[$family] ?? null;

        if ($end === null) {
            foreach (self::FAMILY_ENDS as $prefix => $value) {
                if (str_starts_with($name, $prefix)) {
                    $end = $value;
                    break;
                }
            }
        }

        if ($end === null) {
            return null;
        }

        $date = Carbon::parse($end[0], LocalTime::zone())->startOfDay();
        $retired = LocalTime::now()->greaterThanOrEqualTo($date);

        if (! $retired && LocalTime::now()->diffInDays($date) > self::WARN_DAYS) {
            return null;
        }

        return ['model' => trim((string) $model), 'date' => $date, 'replacement' => $end[1], 'retired' => $retired];
    }

    public static function isRetired(?string $model): bool
    {
        return (bool) (self::notice($model)['retired'] ?? false);
    }

    /** The sentence shown to a person about this model, or null when there is nothing to say. */
    public static function message(?string $model): ?string
    {
        $notice = self::notice($model);

        if ($notice === null) {
            return null;
        }

        $replace = ['model' => $notice['model'], 'date' => LocalTime::date($notice['date']), 'replacement' => $notice['replacement']];

        return $notice['retired']
            ? __('The model :model was switched off by its provider on :date. Choose :replacement (or another current model) in the settings.', $replace)
            : __('The model :model will be switched off on :date. Change it to :replacement before then.', $replace);
    }
}
