<?php

namespace App\Filament\Resources\StaffSheets\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StaffSheets\StaffSheetResource;
use App\Support\InfoTip;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListStaffSheets extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StaffSheetResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Staff sheets'),
            __('Small tables the staff keep together, such as price lists. You see the team sheets and your own. If someone saves a sheet while you have it open, your save is stopped so their work is not lost: open it again and make your change once more.'),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('New sheet')),
            TrashedRecords::linkAction(StaffSheetResource::class),
        ];
    }
}
