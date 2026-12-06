<?php

namespace App\Support\Locale;

/**
 * The text of one item of a list kept as JSON (a contact line, a process step), picked for the visitor's language.
 * The item holds the English text as typed (`title`) and its Bangla text inside `translations`
 * (`translations.title.bn`), the way a model with HasTranslations holds it. The order of preference is the same: the
 * visitor's language, else the base text, else the other language, so a field never shows blank.
 */
final class TranslatedText
{
    /** @param  array<string, mixed>  $item */
    public static function of(array $item, string $field, ?string $locale = null): ?string
    {
        $locale ??= ContentLocale::current();
        $other = $locale === ContentLocale::BANGLA ? ContentLocale::ENGLISH : ContentLocale::BANGLA;
        $base = $item[$field] ?? null;

        foreach ([
            data_get($item, 'translations.'.$field.'.'.$locale),
            $base,
            data_get($item, 'translations.'.$field.'.'.$other),
        ] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }
}
