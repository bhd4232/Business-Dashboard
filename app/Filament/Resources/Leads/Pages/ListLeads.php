<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(LeadResource::class),
            Action::make('exportWebsiteRequests')
                ->label(__('Export website requests (CSV)'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(route('leads.export.website-requests')),
            CreateAction::make(),
        ];
    }
}
