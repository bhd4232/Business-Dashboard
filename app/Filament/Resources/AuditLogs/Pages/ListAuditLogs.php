<?php

namespace App\Filament\Resources\AuditLogs\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = AuditLogResource::class;
}
