<?php

namespace App\Services\TasneemImport;

use App\Models\StorefrontSetting;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fills fields of the company's Next.js site row (Storefront Settings) the way the Noor Solar settings import does:
 * **only what is empty is filled, nothing staff already set is overwritten**, English and Bangla one by one, and a part
 * filled once is remembered (`import_records`), so a field staff clear on purpose is not filled again by a re-run.
 */
trait FillsEmptySettings
{
    /** @var list<string> parts written in this run */
    private array $parts = [];

    /** @var list<string> parts kept because the ERP already had them */
    private array $kept = [];

    protected function setting(ImportContext $context): ?StorefrontSetting
    {
        $this->parts = [];
        $this->kept = [];
        $setting = StorefrontSetting::nextjsFor($context->company->getKey());

        if ($setting === null) {
            $context->report->note($this->entity(), __('The company has no Next.js site row yet (Storefront Settings): create it first, then run this part again.'));
        }

        return $setting;
    }

    /** Sets a plain field (or a list, a number) when it is empty here. */
    protected function fill(ImportContext $context, StorefrontSetting $setting, string $field, mixed $value, ?int $limit = null): void
    {
        $value = $this->cut($context, $value, $limit, $field);

        if ($this->blankValue($value)) {
            return;
        }

        if ($this->wants($context, $field, $this->blankValue($setting->getAttribute($field)))) {
            $setting->setAttribute($field, $value);
            $this->parts[] = $field;
        }
    }

    /** Sets the Bangla version of a translatable field when it has none here. */
    protected function fillBangla(ImportContext $context, StorefrontSetting $setting, string $field, mixed $value, ?int $limit = null): void
    {
        $value = $this->cut($context, $value, $limit, $field.' (bn)');

        if ($this->blankValue($value)) {
            return;
        }

        if ($this->wants($context, $field.'.bn', $setting->translationFor($field, 'bn') === null)) {
            $setting->setTranslation($field, 'bn', $value);
            $this->parts[] = $field.'.bn';
        }
    }

    /**
     * Saves the row and remembers what was written, in one step, then counts and notes it.
     */
    protected function saveSetting(ImportContext $context, StorefrontSetting $setting): void
    {
        try {
            DB::transaction(function () use ($setting, $context): void {
                if ($setting->isDirty()) {
                    $setting->save();
                }

                foreach ($this->parts as $part) {
                    $context->remember($this->entity(), $part, $setting);
                }
            });
        } catch (Throwable $exception) {
            $context->report->count($this->entity(), ImportReport::FAILED);
            $context->report->note($this->entity(), __('The settings were not imported: :reason', ['reason' => Str::limit($exception->getMessage(), 200)]));

            return;
        }

        $context->report->count($this->entity(), ImportReport::CREATED, count($this->parts));

        if ($this->kept !== []) {
            $context->report->note($this->entity(), __('Already filled here, so kept as they are (:count): :list', ['count' => count($this->kept), 'list' => implode(', ', $this->kept)]));
        }
    }

    /**
     * Whether this part is to be written. One imported before is never written again (staff may have cleared it on
     * purpose) and one the ERP already has is kept; both count as "already here".
     */
    protected function wants(ImportContext $context, string $part, bool $empty): bool
    {
        if ($context->known($this->entity(), $part) !== null) {
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return false;
        }

        if (! $empty) {
            $this->kept[] = $part;
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return false;
        }

        return true;
    }

    private function blankValue(mixed $value): bool
    {
        return $value === null || $value === false || $value === [] || (is_string($value) && trim($value) === '');
    }

    private function cut(ImportContext $context, mixed $value, ?int $limit, string $field): mixed
    {
        if (is_string($value)) {
            $value = trim($value);

            if ($limit !== null && mb_strlen($value) > $limit) {
                $context->report->note($this->entity(), __('The text of :field is longer than the field takes (:limit characters) and was cut.', ['field' => $field, 'limit' => $limit]));
                $value = mb_substr($value, 0, $limit);
            }
        }

        return $value;
    }
}
