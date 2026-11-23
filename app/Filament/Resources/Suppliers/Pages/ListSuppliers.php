<?php

namespace App\Filament\Resources\Suppliers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\Supplier;
use App\Services\SupplierCsvService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;

class ListSuppliers extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importCsv')
                ->label(__('Import CSV'))
                ->icon('heroicon-o-arrow-up-tray')
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('create', Supplier::class)
                    && auth()->user()?->canPerformModelAbility('update', Supplier::class))
                ->schema([
                    FileUpload::make('csv')
                        ->label(__('Supplier CSV'))
                        ->disk('local')
                        ->directory('imports/suppliers')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->required()
                        ->infoTip(__('Existing suppliers are matched by email first, then phone, then company name.')),
                ])
                ->action(function (array $data, SupplierCsvService $suppliers): void {
                    abort_unless(
                        auth()->user()?->canPerformModelAbility('create', Supplier::class)
                            && auth()->user()?->canPerformModelAbility('update', Supplier::class),
                        403,
                    );

                    $file = is_array($data['csv'] ?? null)
                        ? reset($data['csv'])
                        : ($data['csv'] ?? null);

                    $path = $file ? Storage::disk('local')->path($file) : null;

                    if (! $path) {
                        return;
                    }

                    $result = $suppliers->import($path);

                    Storage::disk('local')->delete($file);

                    Notification::make()
                        ->title(__('Suppliers imported'))
                        ->body(__('Created :created and updated :updated suppliers.', ['created' => \App\Support\BanglaDigits::localize((string) $result['created']), 'updated' => \App\Support\BanglaDigits::localize((string) $result['updated'])]))
                        ->success()
                        ->send();
                }),

            Action::make('downloadSampleCsv')
                ->label(__('Sample CSV'))
                ->icon('heroicon-o-document-arrow-down')
                ->url(route('suppliers.import.sample'))
                ->openUrlInNewTab()
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('viewAny', Supplier::class)),

            Action::make('exportCsv')
                ->label(__('Export CSV'))
                ->icon('heroicon-o-arrow-down-tray')
                ->url(route('suppliers.export.csv'))
                ->openUrlInNewTab()
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('viewAny', Supplier::class)),

            TrashedRecords::linkAction(SupplierResource::class),

            CreateAction::make(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
