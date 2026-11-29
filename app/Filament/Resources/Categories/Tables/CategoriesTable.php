<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\Category;
use App\Support\CompanyMedia;
use App\Support\StorefrontCategoryIcons;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('image')
                    ->label(__('Image'))
                    ->state(fn (Category $record): ?string => CompanyMedia::filamentPublicUrl($record->image, $record))
                    ->height(42)
                    ->square(),

                TextColumn::make('name')
                    ->label(__('Product category'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Category $record): string => Str::limit(
                        __('Slug').': '.$record->slug.($record->tagline ? ' · '.$record->tagline : ''),
                        80,
                    )),

                TextColumn::make('products_count')
                    ->label(__('Products'))
                    ->counts('products')
                    ->badge()
                    ->color(fn (int|string $state): string => (int) $state > 0 ? 'primary' : 'gray'),

                IconColumn::make('icon')
                    ->label(__('Icon fallback'))
                    ->icon(fn (?string $state): string => StorefrontCategoryIcons::normalize($state) ?? 'heroicon-o-tag')
                    ->tooltip(fn (?string $state): string => StorefrontCategoryIcons::label($state) ?? __('Category initial'))
                    ->color(fn (?string $state): string => StorefrontCategoryIcons::normalize($state) ? 'primary' : 'gray')
                    ->toggleable(),

                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),

                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(__('Created'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.categories.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-category-card-cell']),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->recordActions([
                ViewAction::make()
                    ->button()
                    ->color('primary'),
                ActionGroup::make([
                    EditAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
