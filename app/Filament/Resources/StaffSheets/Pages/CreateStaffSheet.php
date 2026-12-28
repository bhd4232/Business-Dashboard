<?php

namespace App\Filament\Resources\StaffSheets\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StaffSheets\StaffSheetResource;
use App\Services\StaffSheetService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateStaffSheet extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StaffSheetResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(StaffSheetService::class)->create(
            (string) ($data['title'] ?? ''),
            (string) ($data['template'] ?? StaffSheetService::TEMPLATE_BLANK),
            (string) ($data['visibility'] ?? ''),
            Auth::user(),
        );
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }

    protected function getRedirectUrl(): string
    {
        return StaffSheetResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
