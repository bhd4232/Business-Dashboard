<?php

namespace App\Filament\Resources\StockMovements\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\WarehouseTransferService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ListStockMovements extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StockMovementResource::class;

    public function getTitle(): string
    {
        return __('Stock movements');
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->transferStockAction(),
            CreateAction::make()
                ->label(__('Add movement'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }

    protected function transferStockAction(): Action
    {
        return Action::make('transferStock')
            ->label(__('Transfer stock'))
            ->icon('heroicon-o-arrows-right-left')
            ->color('gray')
            ->visible(fn (): bool => Auth::user()?->can('create', StockMovement::class) ?? false)
            ->schema([
                Section::make(__('Transfer details'))
                    ->icon('heroicon-o-arrows-right-left')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->schema([
                        Select::make('from_warehouse_id')
                            ->label(__('From warehouse'))
                            ->options(fn (): array => $this->warehouseOptions())
                            ->searchable()
                            ->required(),

                        Select::make('to_warehouse_id')
                            ->label(__('To warehouse'))
                            ->options(fn (): array => $this->warehouseOptions())
                            ->searchable()
                            ->required(),

                        Select::make('product_id')
                            ->label(__('Product'))
                            ->options(fn (): array => Product::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->live()
                            ->required(),

                        Select::make('product_variant_id')
                            ->label(__('Variation'))
                            ->options(fn (Get $get): array => ProductVariant::query()
                                ->where('product_id', $get('product_id'))
                                ->where('is_active', true)
                                ->orderBy('sort_order')
                                ->get()
                                ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->getKey() => $variant->label()])
                                ->all())
                            ->visible(fn (Get $get): bool => (bool) Product::query()->whereKey($get('product_id'))->value('has_variants'))
                            ->required(fn (Get $get): bool => (bool) Product::query()->whereKey($get('product_id'))->value('has_variants')),

                        TextInput::make('quantity')
                            ->label(__('Quantity'))
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->infoTip(__('This records two stock movements: out of the first warehouse and into the second. The total stock does not change.')),

                        Textarea::make('note')
                            ->label(__('Note'))
                            ->rows(2)
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])->columns(['default' => 1, 'md' => 2]),
            ])
            ->modalHeading(__('Transfer stock between warehouses'))
            ->modalSubmitActionLabel(__('Transfer'))
            ->action(function (array $data): void {
                $from = Warehouse::query()->findOrFail((int) $data['from_warehouse_id']);
                $to = Warehouse::query()->findOrFail((int) $data['to_warehouse_id']);
                $product = Product::query()->findOrFail((int) $data['product_id']);
                $variant = filled($data['product_variant_id'] ?? null)
                    ? ProductVariant::query()->findOrFail((int) $data['product_variant_id'])
                    : null;

                try {
                    app(WarehouseTransferService::class)->transfer(
                        $product,
                        $variant,
                        $from,
                        $to,
                        (int) $data['quantity'],
                        $data['note'] ?? null,
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(collect($exception->errors())->flatten()->first() ?? __('The stock could not be transferred.'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(__('Stock transferred to :warehouse.', ['warehouse' => $to->name]))
                    ->success()
                    ->send();

                $this->resetTable();
            });
    }

    /** @return array<int, string> */
    protected function warehouseOptions(): array
    {
        return Warehouse::query()
            ->where('company_id', app(CompanyContext::class)->id())
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
