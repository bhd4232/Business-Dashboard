<?php

namespace App\Filament\Resources\Investors\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Investors\InvestorResource;
use App\Ims\Onboarding\NomineeService;
use App\Models\Investor;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditInvestor extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = InvestorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            $this->getStickySaveFormAction(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Investor $investor */
        $investor = $this->getRecord();

        // Every nominee (or the one kept on the investor's own fields) goes into the repeater.
        $data['nominees'] = $investor->nomineeList()->map(fn (array $nominee): array => [
            'name' => $nominee['name'],
            'relation' => $nominee['relation'],
            'phone' => $nominee['phone'],
            'nid' => $nominee['nid'],
            'address' => $nominee['address'],
            'share_percent' => $nominee['share'] ?? 100,
        ])->all();

        return $data;
    }

    /** @param  Investor  $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        [$data, $files] = InvestorResource::splitPaperCopies($data);
        $nominees = array_key_exists('nominees', $data) ? (array) $data['nominees'] : null;
        unset($data['nominees']);

        return DB::transaction(function () use ($record, $data, $files, $nominees): Model {
            $investor = parent::handleRecordUpdate($record, $data);
            InvestorResource::attachPaperCopies($investor, $files);

            // Only when the nominees were touched, so a plain save does not rewrite them.
            if ($nominees !== null && ! $investor->isCompany() && ! app(NomineeService::class)->unchanged($investor, $nominees)) {
                app(NomineeService::class)->replace($investor, $nominees, 'staff');
            }

            return $investor;
        });
    }

    protected function afterSave(): void
    {
        // The uploads are now documents; clear the fields so saving again does not add them twice.
        foreach (array_keys(InvestorResource::PAPER_COPY_UPLOADS) as $field) {
            $this->data[$field] = [];
        }
    }
}
