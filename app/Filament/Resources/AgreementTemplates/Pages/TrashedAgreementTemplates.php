<?php

namespace App\Filament\Resources\AgreementTemplates\Pages;

use App\Filament\Resources\AgreementTemplates\AgreementTemplateResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Deleted draft agreement templates (owner request 2026-11-01, docs/delete-and-trash-plan.md T7a).
 */
class TrashedAgreementTemplates extends TrashedRecords
{
    protected static string $resource = AgreementTemplateResource::class;
}
