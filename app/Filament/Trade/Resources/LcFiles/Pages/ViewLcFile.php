<?php

namespace App\Filament\Trade\Resources\LcFiles\Pages;

use App\Filament\Trade\Resources\LcFiles\LcFileResource;
use App\Filament\Trade\TradeErrors;
use App\Ims\Warehouse\ImportPapers;
use App\Models\LcFile;
use App\Services\LcFileService;
use App\Services\MachineSerialService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Http\UploadedFile;

/**
 * One LC file: the stages with the current one marked, the main numbers, and
 * the five papers — each ready to print, or with what is still missing.
 */
class ViewLcFile extends ViewRecord
{
    protected static string $resource = LcFileResource::class;

    protected string $view = 'filament.trade.lc-files.view';

    public function getTitle(): string
    {
        $file = $this->getRecord();

        return filled($file->purchase?->lc_number)
            ? __('LC :number', ['number' => $file->purchase->lc_number])
            : __('LC file — :supplier', ['supplier' => $file->purchase?->supplier?->name ?? '—']);
    }

    public function getRecord(): LcFile
    {
        return parent::getRecord();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('nextStage')
                ->extraAttributes(['data-header-pinned' => true])
                ->label(fn (): string => __('Move to: :stage', ['stage' => LcFile::stageLabel($this->getRecord()->nextStage())]))
                ->icon('heroicon-o-arrow-right-circle')
                ->visible(fn (): bool => $this->getRecord()->nextStage() !== null)
                ->requiresConfirmation()
                ->action(function (Action $action): void {
                    TradeErrors::attempt(fn () => app(LcFileService::class)->nextStage($this->getRecord()))
                        ? Notification::make()->title(__('Stage changed'))->success()->send()
                        : $action->halt();
                }),
            Action::make('landedCost')
                ->extraAttributes(['data-header-pinned' => true])
                ->label(__('Landed cost'))
                ->icon('heroicon-o-calculator')
                ->color('gray')
                ->visible(fn (): bool => LandedCost::canAccess())
                ->url(fn (): string => LcFileResource::getUrl('landed-cost', ['record' => $this->getRecord()])),
            Action::make('serials')
                ->label(__('Serial numbers'))
                ->icon('heroicon-o-qr-code')
                ->color('gray')
                ->visible(fn (): bool => $this->getRecord()->purchase?->items()->exists() ?? false)
                ->schema([
                    Select::make('product_id')
                        ->label(__('Item'))
                        ->options(fn (): array => $this->getRecord()->purchase->items()->with('product')->get()
                            ->mapWithKeys(fn ($item): array => [$item->product_id => ($item->product?->name ?? '—').' × '.(int) $item->quantity])
                            ->all())
                        ->required(),
                    Textarea::make('serials')
                        ->label(__('Serial numbers'))
                        ->infoTip(__('One per line. Optional: write them only for machines that have one.'))
                        ->rows(6)
                        ->required(),
                ])
                ->action(function (array $data, Action $action): void {
                    $added = 0;

                    TradeErrors::attempt(function () use ($data, &$added): void {
                        $added = app(MachineSerialService::class)->addToPurchase($this->getRecord()->purchase, (int) $data['product_id'], (string) $data['serials']);
                    })
                        ? Notification::make()->title(__(':count serial numbers saved', ['count' => $added]))->success()->send()
                        : $action->halt();
                }),
            Action::make('uploadScan')
                ->label(__('Upload scan'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->schema([
                    FileUpload::make('file')
                        ->label(__('File'))
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                        ->maxSize(10240)
                        ->storeFiles(false)
                        ->required(),
                    TextInput::make('label')
                        ->label(__('Name (optional)'))
                        ->maxLength(150),
                ])
                ->action(function (array $data, Action $action): void {
                    $file = $this->getRecord();
                    $upload = $data['file'] ?? null;
                    $company = $file->purchase?->company;

                    if (! $upload instanceof UploadedFile || $company === null) {
                        $action->halt();

                        return;
                    }

                    [$name, $mime, $bytes] = ImportPapers::read($upload);

                    TradeErrors::attempt(fn () => app(ImportPapers::class)->storeLcScan($company, auth()->id(), $file, $name, $mime, $bytes, $data['label'] ?? null))
                        ? Notification::make()->title(__('LC paper uploaded.'))->success()->send()
                        : $action->halt();
                }),
            EditAction::make()->label(__('Edit details'))->icon('heroicon-o-pencil-square')->color('gray'),
        ];
    }
}
