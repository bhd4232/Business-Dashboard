<?php

namespace App\Filament\Trade\Pages;

use App\Services\TradeImportService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * "Bring in old data": buyers with their old due, and items with their stock,
 * from a CSV or Excel file (TradeImportService). Each has a sample file to
 * fill in. Needs "trade.import".
 */
class ImportOldData extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'import';

    protected string $view = 'filament.trade.pages.import-old-data';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('trade.import') ?? false;
    }

    public function getTitle(): string
    {
        return __('Bring in old data');
    }

    public static function getNavigationLabel(): string
    {
        return __('Bring in old data');
    }

    public function importBuyersAction(): Action
    {
        return $this->importAction('importBuyers', __('Bring in buyers and old dues'), 'importBuyers');
    }

    public function importItemsAction(): Action
    {
        return $this->importAction('importItems', __('Bring in items and stock'), 'importItems');
    }

    public function buyerSampleAction(): Action
    {
        return Action::make('buyerSample')->label(__('Sample file'))->icon('heroicon-o-arrow-down-tray')->color('gray')
            ->action(fn () => app(TradeImportService::class)->buyerSample());
    }

    public function itemSampleAction(): Action
    {
        return Action::make('itemSample')->label(__('Sample file'))->icon('heroicon-o-arrow-down-tray')->color('gray')
            ->action(fn () => app(TradeImportService::class)->itemSample());
    }

    protected function importAction(string $name, string $label, string $method): Action
    {
        $kind = array_search($method, TradeImportService::KINDS, true);

        return Action::make($name)
            ->label($label)
            ->icon('heroicon-o-arrow-up-tray')
            ->schema([
                FileUpload::make('file')
                    ->label(__('CSV or Excel file'))
                    ->acceptedFileTypes(TradeImportService::ACCEPTED_TYPES)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data) use ($kind): void {
                $file = Arr::first(Arr::wrap($data['file'] ?? null));
                abort_unless($file instanceof TemporaryUploadedFile, 422);

                // The checks and the answer live in TradeImportService::bringIn(), shared with the app.
                $answer = app(TradeImportService::class)->bringIn($kind, $file->getRealPath(), $file->getClientOriginalExtension());

                if ($answer['ok']) {
                    Notification::make()->title($answer['title'])->success()->send();

                    return;
                }

                $notice = Notification::make()->title($answer['title'])->danger();

                if ($answer['body'] !== null) {
                    $notice->body($answer['body'])->persistent();
                }

                $notice->send();
            });
    }
}
