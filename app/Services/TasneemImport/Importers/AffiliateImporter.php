<?php

namespace App\Services\TasneemImport\Importers;

use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;

/**
 * The affiliates are not imported: whether the ERP keeps them is an open owner decision (PLAN.md). They are only
 * counted, so the owner sees how many wait.
 */
class AffiliateImporter extends TasneemImporter
{
    public function entity(): string
    {
        return 'affiliate';
    }

    public function run(ImportContext $context): void
    {
        $count = count($context->export->rows('Affiliate'));

        if ($count > 0) {
            $context->report->count($this->entity(), ImportReport::SKIPPED, $count);
            $context->report->note($this->entity(), __('Affiliates are not imported until the owner decides about them (:count in the export).', ['count' => $count]));
        }
    }
}
