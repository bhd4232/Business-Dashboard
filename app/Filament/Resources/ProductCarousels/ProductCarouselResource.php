<?php

namespace App\Filament\Resources\ProductCarousels;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\ProductCarousels\Pages\CreateProductCarousel;
use App\Filament\Resources\ProductCarousels\Pages\EditProductCarousel;
use App\Filament\Resources\ProductCarousels\Pages\ListProductCarousels;
use App\Filament\Resources\ProductCarousels\Pages\TrashedProductCarousels;
use App\Models\Product;
use App\Models\ProductCarousel;
use App\Services\CompanyContext;
use App\Support\BanglaDigits;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;

class ProductCarouselResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = ProductCarousel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Homepage Carousels');
    }

    public static function getModelLabel(): string
    {
        return __('Homepage carousel');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Homepage Carousels');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Carousel'))
                ->icon('heroicon-o-rectangle-group')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('Curated, titled product sections shown on the storefront homepage. Products are hand-picked; only active, available products are shown publicly.'))
                ->schema([
                    Select::make('company_id')
                        ->label(__('Company'))
                        ->relationship('company', 'name')
                        ->required(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->visible(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->infoTip(__('Select the company that will own this carousel.'))
                        ->searchable()
                        ->preload()
                        ->live(),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true)
                        ->infoTip(__('Inactive carousels are hidden from the storefront.')),
                    TextInput::make('title')
                        ->label(__('Title'))
                        ->required()
                        ->maxLength(255)
                        ->infoTip(__('Shown as the section heading, e.g. "Best Sellers".')),
                    TextInput::make('subtitle')
                        ->label(__('Subtitle'))
                        ->maxLength(255)
                        ->infoTip(__('Optional short line under the heading.')),
                    TextInput::make('sort_order')
                        ->label(__('Sort order'))
                        ->numeric()
                        ->default(0)
                        ->minValue(0)
                        ->infoTip(__('Lower numbers appear first on the homepage.')),
                ])->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Products'))
                ->columnSpanFull()
                ->infoTip(__('Hand-pick the products for this carousel. Only products of the selected company are listed.'))
                ->schema([
                    Select::make('products')
                        ->label(__('Products'))
                        ->relationship(
                            name: 'products',
                            titleAttribute: 'name',
                            modifyQueryUsing: fn (Builder $query, $get) => $query->when(
                                $get('company_id'),
                                fn (Builder $q, $companyId) => $q->where('company_id', $companyId),
                            ),
                        )
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->getOptionLabelFromRecordUsing(fn (Product $record): string => $record->name)
                        ->getOptionLabelsUsing(fn (array $values): array => Product::query()->withoutGlobalScopes()->whereIn('id', $values)->pluck('name', 'id')->all())
                        ->required()
                        ->columnSpanFull()
                        ->infoTip(__('Pick at least one product. Out-of-scope company products are never shown publicly.')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('company'))
            ->columns([
                TextColumn::make('title')
                    ->label(__('Carousel'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (ProductCarousel $record): ?string => $record->subtitle ?: null),

                TextColumn::make('company.name')
                    ->label(__('Company'))
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('products_count')
                    ->counts('products')
                    ->label(__('Products'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::numberFormat((float) $state))
                    ->badge()
                    ->color(fn (int|string $state): string => (int) $state > 0 ? 'primary' : 'gray'),

                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('sort_order')
                    ->label(__('Sort order'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::numberFormat((float) $state))
                    ->numeric()
                    ->sortable(),

                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.product-carousels.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-carousel-card-cell']),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No homepage carousels yet'))
            ->emptyStateDescription(__('Add a curated product row to the storefront homepage.'));
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('product_carousels') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canCreate(): bool
    {
        return SchemaFacade::hasTable('product_carousels') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canEdit($record): bool
    {
        return SchemaFacade::hasTable('product_carousels') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canDelete($record): bool
    {
        return SchemaFacade::hasTable('product_carousels') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canDeleteAny(): bool
    {
        return SchemaFacade::hasTable('product_carousels') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductCarousels::route('/'),
            'trash' => TrashedProductCarousels::route('/trash'),
            'create' => CreateProductCarousel::route('/create'),
            'edit' => EditProductCarousel::route('/{record}/edit'),
        ];
    }
}
