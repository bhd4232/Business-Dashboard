<?php

namespace App\Services\NoorImport\Concerns;

use App\Services\NoorImport\ImportContext;
use Illuminate\Support\Carbon;

/** Small readers the step 1b importers share: an old date, and the ERP record an old row already became. */
trait ReadsOldRows
{
    protected function date(mixed $value): ?Carbon
    {
        return filled($value) ? Carbon::parse((string) $value) : null;
    }

    /** The id of the ERP record an old row of `$entity` became (an earlier run or this one), or null. */
    protected function knownId(ImportContext $context, string $entity, mixed $oldId): ?int
    {
        $known = filled($oldId) ? $context->known($entity, (string) $oldId) : null;

        return $known?->record_id !== null ? (int) $known->record_id : null;
    }
}
