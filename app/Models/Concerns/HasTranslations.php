<?php

namespace App\Models\Concerns;

use App\Support\Locale\ContentLocale;
use Illuminate\Database\Eloquent\Model;

/**
 * Bangla and English versions of admin-entered text.
 *
 * The base column (`name`, `title`, ...) keeps the text exactly as the admin typed it. It is English by convention
 * and it is the text the ERP and the invoices use. `translations` holds the Bangla version as
 * {"name": {"bn": "..."}}; an explicit English version is stored the same way, for records whose base text is Bangla.
 *
 * A visitor sees the version in their language, else the base text, else the other language's version, so a field
 * never shows as blank. Models list their fields in `$translatable`.
 */
trait HasTranslations
{
    /** @return list<string> */
    public function translatableFields(): array
    {
        return property_exists($this, 'translatable') ? $this->translatable : [];
    }

    /** The explicit version written in $locale, or null when there is none. */
    public function translationFor(string $field, string $locale): ?string
    {
        $value = data_get($this->translations, $field.'.'.$locale);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /** The text for the visitor's language: their version, else the base text, else the other language's version. */
    public function translated(string $field, ?string $locale = null): ?string
    {
        $locale ??= ContentLocale::current();
        $other = $locale === ContentLocale::BANGLA ? ContentLocale::ENGLISH : ContentLocale::BANGLA;
        $base = $this->getAttribute($field);

        $candidates = [
            $this->translationFor($field, $locale),
            is_string($base) && trim($base) !== '' ? $base : null,
            $this->translationFor($field, $other),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== null) {
                return $candidate;
            }
        }

        // Nothing is written in either language: the base value as stored (possibly empty), as before.
        return is_string($base) ? $base : null;
    }

    /**
     * A Bangla version with no text is dropped before the record is saved. A rich-text box that is left empty is saved
     * as an empty paragraph ("<p></p>"), which is not an empty version: it would hide the base text on the site.
     */
    protected static function bootHasTranslations(): void
    {
        static::saving(function (Model $model): void {
            $model->translations = self::withoutBlankVersions($model->translations);
        });
    }

    /**
     * @param  array<string, mixed>|null  $translations
     * @return array<string, array<string, string>>|null
     */
    private static function withoutBlankVersions(?array $translations): ?array
    {
        $kept = [];

        foreach ($translations ?? [] as $field => $versions) {
            if (! is_array($versions)) {
                continue;
            }

            foreach ($versions as $locale => $value) {
                if (is_string($value) && trim(strip_tags($value)) !== '') {
                    $kept[$field][$locale] = $value;
                }
            }
        }

        return $kept === [] ? null : $kept;
    }

    /** Writes (or, for an empty value, removes) the version in $locale. The caller saves the model. */
    public function setTranslation(string $field, string $locale, ?string $value): void
    {
        $translations = $this->translations ?? [];

        if (is_string($value) && trim($value) !== '') {
            $translations[$field][$locale] = $value;
        } else {
            unset($translations[$field][$locale]);
        }

        if (isset($translations[$field]) && $translations[$field] === []) {
            unset($translations[$field]);
        }

        $this->translations = $translations === [] ? null : $translations;
    }
}
