<?php

namespace App\Filament\Resources\Investors\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Investors\InvestorResource;
use App\Ims\Onboarding\NomineeService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateInvestor extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = InvestorResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }

    protected function handleRecordCreation(array $data): Model
    {
        [$data, $files] = InvestorResource::splitPaperCopies($data);
        $nominees = (array) ($data['nominees'] ?? []);
        unset($data['nominees']);

        return DB::transaction(function () use ($data, $files, $nominees): Model {
            $investor = parent::handleRecordCreation($data);
            InvestorResource::attachPaperCopies($investor, $files);

            // One to five nominees (owner 2026-11-28); a company has none.
            if (! $investor->isCompany() && $nominees !== []) {
                app(NomineeService::class)->replace($investor, $nominees, 'staff');
            }

            return $investor;
        });
    }
}
