<?php

namespace App\Filament\Resources\Offers\Tables;

use App\Filament\Resources\Offers\OfferResource;
use App\Models\Offer;
use App\Services\OfferPricingService;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use App\Support\Lang;

class OffersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(Offer::TYPES)[$state] ?? (string) $state))
                    ->sortable(),
                TextColumn::make('collection_kind')
                    ->label(__('Collection kind'))
                    ->badge()
                    ->placeholder('-')
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(Offer::COLLECTION_KINDS)[$state] ?? (string) $state))
                    ->toggleable(),
                TextColumn::make('ends_at')
                    ->label(__('Ends at'))
                    ->dateTime()
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(Offer::STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        Offer::STATUS_PUBLISHED => 'success',
                        Offer::STATUS_ARCHIVED => 'gray',
                        default => 'warning',
                    })
                    ->sortable(),
                TextColumn::make('company.name')
                    ->label(__('Company'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('final_price')
                    ->label(__('Price'))
                    ->state(fn (Offer $record): string => $record->isCollection() ? '-' : MoneyFormatter::screenCurrency(app(OfferPricingService::class)->finalPrice($record))),
                TextColumn::make('items_count')
                    ->label(__('Products'))
                    ->counts('items')
                    ->badge(),
                IconColumn::make('is_ai_generated')
                    ->label(__('AI Generated'))
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->options(fn (): array => array_map(fn (string $label): string => __($label), Offer::TYPES)),
                SelectFilter::make('status')->options(Lang::map(Offer::STATUSES)),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([
                EditAction::make(),
                Action::make('previewLandingPage')
                    ->label(__('Preview'))
                    ->icon('heroicon-o-eye')
                    ->url(fn (Offer $record): string => OfferResource::previewUrl($record))
                    ->openUrlInNewTab()
                    ->visible(fn (Offer $record): bool => ! $record->isCollection()),
                Action::make('openLandingPage')
                    ->label(__('Open Page'))
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Offer $record): string => OfferResource::publicUrl($record))
                    ->openUrlInNewTab()
                    ->visible(fn (Offer $record): bool => ! $record->isCollection() && $record->status === Offer::STATUS_PUBLISHED && filled($record->company?->domain)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
