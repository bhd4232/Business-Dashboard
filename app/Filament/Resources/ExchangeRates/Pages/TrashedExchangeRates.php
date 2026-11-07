<?php

namespace App\Filament\Resources\ExchangeRates\Pages;

use App\Filament\Resources\ExchangeRates\ExchangeRateResource;
use App\Filament\Resources\Pages\TrashedRecords;

/**
 * Deleted exchange rates (owner answer 2026-11-07, docs/delete-and-trash-plan.md T8).
 */
class TrashedExchangeRates extends TrashedRecords
{
    protected static string $resource = ExchangeRateResource::class;
}
