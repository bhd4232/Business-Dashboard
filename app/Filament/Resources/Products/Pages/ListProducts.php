<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\ProductCsvService;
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

class ListProducts extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ProductResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.products.list-kpis'),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function getTabs(): array
    {
        $all = Product::query();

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
            'low' => Tab::make(__('Low stock'))
                ->badge((clone $all)->whereColumn('stock', '<=', 'reorder_level')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereColumn('stock', '<=', 'reorder_level')),
        ];
    }

    /**
     * The "Quick Edit" row action is an EditAction, and Filament would
     * otherwise hand every EditAction the full edit-page URL (so it would
     * navigate away instead of opening its slide-over). Exempt only that
     * named action; the plain "Edit (full page)" action keeps its redirect.
     */
    public function getDefaultActionUrl(Action $action): ?string
    {
        if ($action->getName() === 'quickEdit') {
            return null;
        }

        return parent::getDefaultActionUrl($action);
    }

    /**
     * Below 1024px the page header turns these buttons into its one three-line
     * page menu (components/header, owner request 2026-11-04); the old
     * "Product actions" copy of the buttons for phones is not needed any more.
     */
    protected function getHeaderActions(): array
    {
        $actions = [
            Action::make('importCsv')
                ->label(__('Import CSV'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('create', Product::class)
                    && auth()->user()?->canPerformModelAbility('update', Product::class))
                ->schema([
                    FileUpload::make('csv')
                        ->label(__('Product CSV'))
                        ->disk('local')
                        ->directory('imports/products')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->required()
                        ->infoTip(__('Use SKU as the unique key. Existing SKUs will be updated.')),
                ])
                ->action(function (array $data, ProductCsvService $products): void {
                    abort_unless(
                        auth()->user()?->canPerformModelAbility('create', Product::class)
                            && auth()->user()?->canPerformModelAbility('update', Product::class),
                        403,
                    );

                    $file = is_array($data['csv'] ?? null)
                        ? reset($data['csv'])
                        : ($data['csv'] ?? null);

                    $path = $file ? Storage::disk('local')->path($file) : null;

                    if (! $path) {
                        return;
                    }

                    $result = $products->import($path);

                    Storage::disk('local')->delete($file);

                    Notification::make()
                        ->title(__('Products imported'))
                        ->body(__('Created :created and updated :updated products.', ['created' => \App\Support\BanglaDigits::localize((string) $result['created']), 'updated' => \App\Support\BanglaDigits::localize((string) $result['updated'])]))
                        ->success()
                        ->send();
                }),

            Action::make('downloadSampleCsv')
                ->label(__('Sample CSV'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->url(route('products.import.sample'))
                ->openUrlInNewTab()
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('viewAny', Product::class)),

            // Open the dedicated searchable, filterable stock-editing page.
            Action::make('bulkUpdateStock')
                ->label(__('Bulk Update Stock'))
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(fn (): string => BulkUpdateStock::getUrl())
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('update', Product::class)),

            Action::make('exportCsv')
                ->label(__('Export CSV'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(route('products.export.csv'))
                ->openUrlInNewTab()
                ->visible(fn (): bool => auth()->user()?->canPerformModelAbility('viewAny', Product::class)),

            CreateAction::make(),
        ];

        return [
            TrashedRecords::linkAction(ProductResource::class),
            ...$actions,
        ];
    }
}
