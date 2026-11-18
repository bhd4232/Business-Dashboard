<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Models\Customer;
use App\Services\CustomerCsvService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class ListCustomers extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CustomerResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.customers.list-kpis'),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function getTabs(): array
    {
        $all = Customer::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'active' => Tab::make(__('Active'))
                ->badge((clone $all)->where('is_active', true)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_active', true)),
            'inactive' => Tab::make(__('Inactive'))
                ->badge((clone $all)->where('is_active', false)->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_active', false)),
            'due' => Tab::make(__('With due'))
                ->badge((clone $all)->where('current_balance', '>', 0)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('current_balance', '>', 0)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importCsv')
                ->label(__('Import CSV'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('create', Customer::class)
                    && auth()->user()?->canPerformModelAbility('update', Customer::class))
                ->schema([
                    FileUpload::make('csv')
                        ->label(__('Customer CSV'))
                        ->disk('local')
                        ->directory('imports/customers')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->required()
                        ->infoTip(__('Existing customers are matched by email first, then phone.')),
                ])
                ->action(function (array $data, CustomerCsvService $customers): void {
                    abort_unless(
                        auth()->user()?->canPerformModelAbility('create', Customer::class)
                            && auth()->user()?->canPerformModelAbility('update', Customer::class),
                        403,
                    );

                    $file = is_array($data['csv'] ?? null)
                        ? reset($data['csv'])
                        : ($data['csv'] ?? null);

                    $path = $file ? Storage::disk('local')->path($file) : null;

                    if (! $path) {
                        return;
                    }

                    $result = $customers->import($path);

                    Storage::disk('local')->delete($file);

                    Notification::make()
                        ->title(__('Customers imported'))
                        ->body(__('Created :created and updated :updated customers.', ['created' => \App\Support\BanglaDigits::localize((string) $result['created']), 'updated' => \App\Support\BanglaDigits::localize((string) $result['updated'])]))
                        ->success()
                        ->send();
                }),

            Action::make('downloadSampleCsv')
                ->label(__('Sample CSV'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->url(route('customers.import.sample'))
                ->openUrlInNewTab()
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('viewAny', Customer::class)),

            Action::make('exportCsv')
                ->label(__('Export CSV'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(route('customers.export.csv'))
                ->openUrlInNewTab()
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('viewAny', Customer::class)),

            TrashedRecords::linkAction(CustomerResource::class),

            CreateAction::make(),
        ];
    }
}
