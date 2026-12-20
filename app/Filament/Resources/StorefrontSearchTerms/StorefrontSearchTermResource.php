<?php

namespace App\Filament\Resources\StorefrontSearchTerms;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\InWebsiteContentMenu;
use App\Filament\Resources\StorefrontSearchTerms\Pages\ListStorefrontSearchTerms;
use App\Models\StorefrontSearchTerm;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Site → Website content → Trending searches (owner decision 2026-12-20, design item 6): the words visitors searched on
 * the Blade storefront and in the reseller stores, most searched first. The Market Hub home shows the top words as
 * chips; a word switched to Hidden never shows. Rows are counters: nobody adds, edits or deletes them.
 */
class StorefrontSearchTermResource extends Resource
{
    use InWebsiteContentMenu;

    protected static ?string $model = StorefrontSearchTerm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 19;

    protected static ?string $recordTitleAttribute = 'term';

    public static function getNavigationLabel(): string
    {
        return __('Trending searches');
    }

    public static function getModelLabel(): string
    {
        return __('Search word');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Trending searches');
    }

    public static function canViewAny(): bool
    {
        return Schema::hasTable('storefront_search_terms') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('searches', 'desc')
            ->columns([
                TextColumn::make('term')
                    ->label(__('Search word'))
                    ->searchable(),
                TextColumn::make('searches')
                    ->label(__('Searches'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('last_searched_at')
                    ->label(__('Last searched'))
                    ->dateTime()
                    ->sortable(),
                ToggleColumn::make('is_hidden')
                    ->label(__('Hidden'))
                    ->disabled(fn (): bool => ! (Auth::user()?->canManageSettings() ?? false)),
                TextColumn::make('company.name')
                    ->label(__('Company'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_hidden')->label(__('Hidden')),
            ])
            ->emptyStateHeading(__('No searches yet'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontSearchTerms::route('/'),
        ];
    }
}
