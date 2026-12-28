<?php

namespace App\Filament\Resources\StorefrontStats;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontStats\Pages\CreateStorefrontStat;
use App\Filament\Resources\StorefrontStats\Pages\EditStorefrontStat;
use App\Filament\Resources\StorefrontStats\Pages\ListStorefrontStats;
use App\Filament\Resources\StorefrontStats\Pages\TrashedStorefrontStats;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontStat;
use App\Support\BanglaDigits;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Site → Website content → Statistics (Noor Solar move, step 5a): the figures the Next.js website shows with a caption,
 * served by `GET /api/v1/storefront/stats`. The owner types every number; none is counted from the ERP.
 */
class StorefrontStatResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontStat::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 14;

    protected static ?string $recordTitleAttribute = 'label';

    public static function getNavigationLabel(): string
    {
        return __('Statistics');
    }

    public static function getModelLabel(): string
    {
        return __('Statistic');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Statistics');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Statistic'))
                ->columnSpanFull()
                ->infoTip(__('A figure with a caption, for example "250" with "MW supplied". You type the number yourself; the website does not count it from your sales, so show only figures you can stand behind.'))
                ->schema([
                    static::companyField(__('statistic')),
                    ...static::listingFields(),
                    ...BanglaCompanion::pair(
                        TextInput::make('label')
                            ->label(__('Caption'))
                            ->required()
                            ->maxLength(191)
                            ->infoTip(__('What the number counts, for example "Projects delivered".'))
                            ->columnSpanFull(),
                        'label',
                    ),
                    TextInput::make('value')
                        ->label(__('Number'))
                        ->numeric()
                        ->required()
                        ->default(0)
                        ->minValue(0),
                    TextInput::make('prefix')
                        ->label(__('Before the number'))
                        ->maxLength(20)
                        ->infoTip(__('A symbol or code shown before the number, for example "BDT".')),
                    TextInput::make('suffix')
                        ->label(__('After the number'))
                        ->maxLength(20)
                        ->infoTip(__('A unit or a plus sign shown after the number, for example "MW+" or "%".')),
                    ...BanglaCompanion::pair(
                        TextInput::make('description')
                            ->label(__('Short note'))
                            ->maxLength(500)
                            ->infoTip(__('One line under the caption. Optional.'))
                            ->columnSpanFull(),
                        'description',
                    ),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontStat $record): array => [
                    'title' => $record->label,
                    'aside' => BanglaDigits::localize(trim(($record->prefix ?? '').rtrim(rtrim(number_format((float) $record->value, 2, '.', ','), '0'), '.').($record->suffix ?? ''))),
                    'badge' => $record->is_active ? null : __('Inactive'),
                    'body' => $record->description,
                ]),
                TextColumn::make('label')
                    ->label(__('Caption'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('value')
                    ->label(__('Number'))
                    ->formatStateUsing(fn (StorefrontStat $record): string => BanglaDigits::localize(trim(($record->prefix ?? '').rtrim(rtrim(number_format((float) $record->value, 2, '.', ','), '0'), '.').($record->suffix ?? ''))))
                    ->sortable(),
                TextColumn::make('description')
                    ->label(__('Short note'))
                    ->limit(60)
                    ->toggleable(),
                static::companyColumn(),
                static::activeColumn(),
                static::sortOrderColumn(),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontStats::route('/'),
            'trash' => TrashedStorefrontStats::route('/trash'),
            'create' => CreateStorefrontStat::route('/create'),
            'edit' => EditStorefrontStat::route('/{record}/edit'),
        ];
    }
}
