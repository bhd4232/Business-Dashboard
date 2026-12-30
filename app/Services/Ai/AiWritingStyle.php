<?php

namespace App\Services\Ai;

use App\Models\Company;

/**
 * How the shop wants AI-written marketing text to read: one language and a short brand voice, used by the landing
 * page builder, the ad assistant and Content Creation. Nothing set means each tool writes as it always has.
 */
class AiWritingStyle
{
    public const SETTINGS_PATH = 'ai_tools.writing_style';

    public const LANGUAGE_DEFAULT = '';

    public const LANGUAGE_BANGLA = 'bn';

    public const LANGUAGE_ENGLISH = 'en';

    public const LANGUAGE_MIX = 'mix';

    /** @var array<string, string> */
    public const LANGUAGES = [
        self::LANGUAGE_BANGLA => 'Bangla',
        self::LANGUAGE_ENGLISH => 'English',
        self::LANGUAGE_MIX => 'Bangla with everyday English words',
    ];

    public const MAX_BRAND_VOICE = 2000;

    /** @var array<string, string> */
    private const LANGUAGE_RULES = [
        self::LANGUAGE_BANGLA => 'write in Bengali (Bangla script); keep brand and product names as they are.',
        self::LANGUAGE_ENGLISH => 'write in English.',
        self::LANGUAGE_MIX => 'write the way Bangladeshi shops post online: mostly Bengali (Bangla script), keeping the everyday English words shoppers use, such as offer, delivery and order.',
    ];

    /** @return array{language: string, brand_voice: string} */
    public function settings(Company $company): array
    {
        $stored = (array) data_get($company->settings, self::SETTINGS_PATH, []);
        $language = (string) ($stored['language'] ?? '');

        return [
            'language' => array_key_exists($language, self::LANGUAGES) ? $language : self::LANGUAGE_DEFAULT,
            'brand_voice' => trim((string) ($stored['brand_voice'] ?? '')),
        ];
    }

    public function save(Company $company, ?string $language, ?string $brandVoice): void
    {
        $settings = (array) $company->settings;

        data_set($settings, self::SETTINGS_PATH, [
            'language' => array_key_exists((string) $language, self::LANGUAGES) ? (string) $language : self::LANGUAGE_DEFAULT,
            'brand_voice' => mb_substr(trim((string) $brandVoice), 0, self::MAX_BRAND_VOICE),
        ]);

        $company->forceFill(['settings' => $settings])->save();
    }

    /**
     * The lines added to a tool's instructions, or an empty string when the shop set nothing. $language overrides the
     * shop's language for one request.
     */
    public function instructions(?Company $company, ?string $language = null): string
    {
        if ($company === null) {
            return '';
        }

        $settings = $this->settings($company);
        $rule = self::LANGUAGE_RULES[$language ?? $settings['language']] ?? null;
        $lines = [];

        if ($rule !== null) {
            $lines[] = '- Language: '.$rule;
        }

        if ($settings['brand_voice'] !== '') {
            $lines[] = '- Brand voice (how the shop wants to sound): '.$settings['brand_voice'];
        }

        return $lines === [] ? '' : "\n\nThe shop's writing style, for all text a customer will read:\n".implode("\n", $lines)
            ."\nThe style never overrides the other rules: no invented prices, facts or promises.";
    }
}
