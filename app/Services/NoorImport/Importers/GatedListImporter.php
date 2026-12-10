<?php

namespace App\Services\NoorImport\Importers;

use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Database\Eloquent\Model;

/**
 * A short list of the old site whose rows the owner confirms one by one (testimonials, FAQ, figures, certificates,
 * partners). The old site shows a built-in set of such rows when its tables are empty, and its "sample" flag cannot
 * tell a real row from a seed row, so nothing here is imported until the owner has said yes to that row. Every row
 * that is not confirmed is listed in the review file with its flag.
 */
abstract class GatedListImporter extends Importer
{
    /** The table of the export. */
    abstract protected function table(): string;

    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** One line the owner reads to decide. @param array<string, mixed> $row */
    abstract protected function label(array $row): string;

    /**
     * The ERP columns of the new record.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    abstract protected function attributes(array $row, ImportContext $context): array;

    public function run(ImportContext $context): void
    {
        foreach ($context->export->rows($this->table()) as $row) {
            $id = (string) ($row['id'] ?? '');

            if ($id === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $confirmed = $context->confirmed($this->entity(), $id);
            $flag = ($row['isSample'] ?? false) ? 'sample flag ON' : 'sample flag off';
            $state = ($row['isActive'] ?? true) ? 'shown on the old site' : 'hidden on the old site';
            $context->report->review($this->entity(), $id, $this->label($row)." ({$state}; {$flag})", $confirmed);

            if (! $confirmed) {
                $context->report->count($this->entity(), ImportReport::UNCONFIRMED);

                continue;
            }

            $this->create($context, $id, fn (): Model => $this->model()::query()->create($this->attributes($row, $context)));
        }
    }

    /** @param array<string, mixed> $row */
    protected function active(array $row): bool
    {
        return (bool) ($row['isActive'] ?? true);
    }
}
