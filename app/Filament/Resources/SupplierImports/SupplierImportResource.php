<?php

namespace App\Filament\Resources\SupplierImports;

use App\Filament\Clusters\Purchasing;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Purchases\PurchaseResource;
use App\Filament\Resources\SupplierImports\Pages\ListSupplierImports;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierImport;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\SupplierImportService;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Captures posted by the paired Alibaba/1688 browser extension, reviewed and
 * turned into a draft purchase. Opened from Create purchase → Import from
 * supplier link; not a normal sidebar entry.
 */
class SupplierImportResource extends Resource
{
    protected static ?string $model = SupplierImport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static ?string $cluster = Purchasing::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('Supplier import');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Supplier imports');
    }

    public static function canViewAny(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Purchase::class);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->latest())
            ->poll('15s')
            ->columns([
                TextColumn::make('title')
                    ->label(__('Product'))
                    ->wrap()
                    ->searchable()
                    ->icon('heroicon-o-shopping-bag'),

                TextColumn::make('source')
                    ->label(__('Site'))
                    ->badge()
                    ->visibleFrom('xl')
                    ->formatStateUsing(fn (string $state): string => Lang::map(SupplierImport::SOURCES)[$state] ?? strtoupper($state)),

                TextColumn::make('payload')
                    ->label(__('Items'))
                    ->getStateUsing(fn (SupplierImport $record): int => count($record->payload['items'] ?? [])),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        SupplierImport::STATUS_PENDING => __('Waiting for review'),
                        SupplierImport::STATUS_IMPORTED => __('Imported'),
                        SupplierImport::STATUS_DISCARDED => __('Discarded'),
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        SupplierImport::STATUS_PENDING => 'warning',
                        SupplierImport::STATUS_IMPORTED => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('created_at')
                    ->label(__('Captured'))
                    ->dateTime()
                    ->sortable()
                    ->visibleFrom('xl'),

                ViewColumn::make('phone_card')
                    ->view('filament.supplier-imports.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        SupplierImport::STATUS_PENDING => __('Waiting for review'),
                        SupplierImport::STATUS_IMPORTED => __('Imported'),
                        SupplierImport::STATUS_DISCARDED => __('Discarded'),
                    ]),
            ])
            ->recordActions([
                Action::make('review')
                    ->label(__('Review & import'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('primary')
                    ->button()
                    ->visible(fn (SupplierImport $record): bool => $record->status === SupplierImport::STATUS_PENDING)
                    ->modalHeading(__('Import this supplier product'))
                    ->modalDescription(fn (SupplierImport $record): string => $record->source_url)
                    ->fillForm(fn (SupplierImport $record): array => self::reviewDefaults($record))
                    ->schema([
                        TextInput::make('product_name')
                            ->label(__('Product name'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('cost_price')
                            ->label(__('Cost price (per piece)'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0)
                            ->required(),

                        TextInput::make('sale_price')
                            ->label(__('Selling price (per piece)'))
                            ->numeric()
                            ->prefix('৳')
                            ->minValue(0.01)
                            ->required()
                            ->infoTip(__('You set this yourself. The marketplace price only fills the cost price.')),

                        TextInput::make('quantity')
                            ->label(__('Quantity bought'))
                            ->integer()
                            ->minValue(1)
                            ->required(fn (Get $get): bool => (bool) $get('create_purchase'))
                            ->visible(fn (Get $get): bool => (bool) $get('create_purchase')),

                        Placeholder::make('detected_variants')
                            ->label(__('Detected variations'))
                            ->content(function (SupplierImport $record): HtmlString {
                                $variants = self::capturedVariants($record);

                                if ($variants === []) {
                                    return new HtmlString('<p class="text-sm text-gray-500 dark:text-gray-400">'.e(__('None detected; one simple product will be created.')).'</p>');
                                }

                                $rows = collect($variants)->take(8)->map(function (array $variant): string {
                                    $options = collect($variant['options'] ?? [])
                                        ->map(fn ($value, $key): string => e((string) $key).': '.e((string) $value))
                                        ->implode(', ');

                                    return '<li>'.($options !== '' ? $options : e(__('Variation'))).'</li>';
                                })->implode('');

                                $more = count($variants) > 8
                                    ? '<p class="mt-1 text-xs text-gray-500 dark:text-gray-400">'.e(__('+ :count more', ['count' => count($variants) - 8])).'</p>'
                                    : '';

                                return new HtmlString('<ul class="list-disc space-y-1 ps-5 text-sm">'.$rows.'</ul>'.$more);
                            })
                            ->columnSpanFull(),

                        Toggle::make('use_variants')
                            ->label(__('Create the detected variations'))
                            ->default(true)
                            ->visible(fn (SupplierImport $record): bool => self::capturedVariants($record) !== [])
                            ->infoTip(__('Turn this off to import one simple product if the captured options are wrong.')),

                        Toggle::make('create_purchase')
                            ->label(__('Create a draft purchase too'))
                            ->default(true)
                            ->infoTip(__('Turn this off to save only a catalog product: no purchase, supplier, quantity or warehouse is needed. It stays inactive until you publish it.')),

                        TextInput::make('preorder_advance_percent')
                            ->label(__('Pre-order advance (%)'))
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->default(100)
                            ->required(fn (Get $get): bool => (bool) $get('create_purchase'))
                            ->visible(fn (Get $get): bool => (bool) $get('create_purchase'))
                            ->infoTip(__('The percentage a customer pays online when pre-ordering this Upcoming product. 100 means full payment.')),

                        Select::make('supplier_id')
                            ->label(__('Supplier'))
                            ->options(fn (): array => Supplier::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->required(fn (Get $get): bool => (bool) $get('create_purchase'))
                            ->visible(fn (Get $get): bool => (bool) $get('create_purchase')),

                        Select::make('warehouse_id')
                            ->label(__('Warehouse'))
                            ->options(fn (): array => Warehouse::query()
                                ->where('company_id', app(CompanyContext::class)->id())
                                ->where('is_active', true)
                                ->orderByDesc('is_default')
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->default(fn (): ?int => Warehouse::defaultIdForCompany(app(CompanyContext::class)->id()))
                            ->searchable()
                            ->required(fn (Get $get): bool => (bool) $get('create_purchase'))
                            ->visible(fn (Get $get): bool => (bool) $get('create_purchase')),
                    ])
                    ->action(function (SupplierImport $record, array $data): void {
                        try {
                            if (! (bool) ($data['create_purchase'] ?? true)) {
                                $product = app(SupplierImportService::class)->importCatalog($record, $data);

                                Notification::make()
                                    ->title(__('Product :name saved as an internal draft.', ['name' => $product->name]))
                                    ->success()
                                    ->send();

                                redirect(ProductResource::getUrl('view', ['record' => $product]));

                                return;
                            }

                            $purchase = app(SupplierImportService::class)->import($record, $data);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title(collect($exception->errors())->flatten()->first() ?? __('The supplier product could not be imported.'))
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title(__('Draft purchase :number created. The product is Upcoming/pre-order until it is received.', ['number' => $purchase->purchase_number]))
                            ->success()
                            ->send();

                        redirect(PurchaseResource::getUrl('view', ['record' => $purchase]));
                    }),

                ActionGroup::make([
                    Action::make('discard')
                        ->label(__('Discard'))
                        ->icon('heroicon-o-x-mark')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading(__('Discard this supplier capture?'))
                        ->action(fn (SupplierImport $record) => app(SupplierImportService::class)->discard($record)),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (SupplierImport $record): bool => $record->status === SupplierImport::STATUS_PENDING),
            ]);
    }

    /** @return array<string, mixed> */
    protected static function reviewDefaults(SupplierImport $record): array
    {
        $item = $record->payload['items'][0] ?? [];
        $price = (float) ($item['price'] ?? 0);

        return [
            'product_name' => $record->title ?: ($item['title'] ?? ''),
            'cost_price' => $price,
            'quantity' => max(1, (int) ($item['moq'] ?? 1)),
            'use_variants' => self::capturedVariants($record) !== [],
            'create_purchase' => true,
            'preorder_advance_percent' => 100,
            'warehouse_id' => Warehouse::defaultIdForCompany((int) $record->company_id),
        ];
    }

    /**
     * Best-effort variation rows captured by the extension.
     *
     * @return list<array<string, mixed>>
     */
    protected static function capturedVariants(SupplierImport $record): array
    {
        $variants = $record->payload['items'][0]['variants'] ?? [];

        return is_array($variants) ? array_values(array_filter($variants, 'is_array')) : [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplierImports::route('/'),
        ];
    }
}
