<?php

namespace App\Filament\Resources\InvestorDrafts\Pages;

use App\Filament\Resources\InvestorDrafts\InvestorDraftResource;
use App\Filament\Resources\Pages\TrashedRecords;

/** Investor drafts that were discarded (owner answer 2026-11-07): restore one, or delete it for good. */
class TrashedInvestorDrafts extends TrashedRecords
{
    protected static string $resource = InvestorDraftResource::class;
}
