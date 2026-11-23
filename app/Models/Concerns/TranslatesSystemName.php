<?php

namespace App\Models\Concerns;

/**
 * A name the system itself created ("Customer Due", "Main Warehouse", "Trade Owner") reads in the admin's language
 * (owner request 2026-11-17). The database keeps the English name, so lookups, reports and migrations are unchanged;
 * only the value the model hands out is translated, and only while the stored name is still the original: a name an
 * admin typed or renamed to has no translation key and stays as typed.
 *
 * Saving a form that was filled with the translated name does not write it back: the setter keeps the English
 * original when it is given exactly the translation of it.
 */
trait TranslatesSystemName
{
    /** Is this one of the records the system created for itself? Judged on the raw attributes. */
    abstract protected function isSystemNamedRecord(): bool;

    /** The attribute isSystemNamedRecord() reads (system_key, code, slug). */
    abstract protected function systemMarkerAttribute(): string;

    /** The English names the system gives its own records. */
    abstract protected function systemDefaultNames(): array;

    /**
     * pluck('name', 'id') builds the model from the name alone, so the marker attribute is not there: judge by the
     * name then, against the short list of names the system itself gives out.
     */
    protected function isSystemNamed(string $name): bool
    {
        return array_key_exists($this->systemMarkerAttribute(), $this->attributes)
            ? $this->isSystemNamedRecord()
            : in_array($name, $this->systemDefaultNames(), true);
    }

    public function getNameAttribute(?string $value): ?string
    {
        if ($value === null || $value === '' || app()->getLocale() === 'en' || ! $this->isSystemNamed($value)) {
            return $value;
        }

        return __($value);
    }

    public function setNameAttribute(?string $value): void
    {
        $original = $this->attributes['name'] ?? null;

        if ($original !== null && $value !== null && $value !== $original && app()->getLocale() !== 'en'
            && $this->isSystemNamed($original) && $value === __($original)) {
            return;
        }

        $this->attributes['name'] = $value;
    }
}
