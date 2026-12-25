<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StaffSheet;
use App\Services\NoorImport\Concerns\ReadsOldRows;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\StaffMap;
use App\Services\StaffSheetService;
use Illuminate\Support\Str;

/**
 * The staff app's sheets (price lists and the like) become CRM → Staff sheets with the same grid (step 1b import).
 *
 * - The owner, and who made and last saved a sheet, are found through an ERP user with the same e-mail.
 * - A team sheet comes in even when its owner has no ERP user (then it has no owner).
 * - A private ("only me") sheet whose owner has no ERP user is left out and listed: with no owner nobody could open it,
 *   and making it a team sheet would show it to everyone. Run the import again once that person has an ERP user.
 * - A sheet whose grid the ERP cannot read (or larger than 2 MB) is reported as failed.
 */
class StaffSheetImporter extends Importer
{
    use ReadsOldRows;

    public function entity(): string
    {
        return 'staff_sheet';
    }

    public function run(ImportContext $context): void
    {
        $staff = new StaffMap($context);
        $sheets = app(StaffSheetService::class);
        $waiting = [];

        foreach ($context->export->rows('StaffSheet') as $row) {
            $id = (string) ($row['id'] ?? '');

            if ($id === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $title = Str::limit(trim((string) ($row['title'] ?? '')) ?: 'Sheet', StaffSheetService::MAX_TITLE, '');
            $private = strtoupper(trim((string) ($row['visibility'] ?? 'TEAM'))) === 'PRIVATE';
            $ownerKey = filled($row['ownerId'] ?? null) ? $row['ownerId'] : ($row['createdBy'] ?? null);
            $owner = $staff->userId($ownerKey);

            if ($private && $owner === null) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);
                $waiting[] = $title.' ('.($staff->label($ownerKey) ?? '?').')';

                continue;
            }

            $this->create($context, $id, function () use ($sheets, $row, $title, $private, $owner, $staff): StaffSheet {
                $grid = $sheets->clean($row['data'] ?? null);
                $sheet = new StaffSheet([
                    'title' => $title,
                    'data' => $grid['data'],
                    'row_count' => $grid['rows'],
                    'col_count' => $grid['cols'],
                    'visibility' => $private ? StaffSheet::VISIBILITY_PRIVATE : StaffSheet::VISIBILITY_TEAM,
                    'owner_id' => $owner,
                    'created_by' => $staff->userId($row['createdBy'] ?? null) ?? $owner,
                    'updated_by' => $staff->userId($row['updatedBy'] ?? null),
                ]);
                $sheet->created_at = $this->date($row['createdAt'] ?? null) ?? now();
                $sheet->updated_at = $this->date($row['updatedAt'] ?? null) ?? $sheet->created_at;
                $sheet->save();

                return $sheet;
            });
        }

        if ($waiting !== []) {
            $context->report->note($this->entity(), __('These "only me" sheets were left out, because their owner has no ERP user in this company yet (owner in brackets): :list', ['list' => implode('; ', $waiting)]));
        }

        $staff->noteMissing($this->entity());
    }
}
