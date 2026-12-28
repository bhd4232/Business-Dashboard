<?php

namespace App\Filament\Resources\Offers\Tables;

use App\Filament\Resources\Offers\OfferResource;
use App\Models\Offer;
use App\Services\OfferPricingService;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use App\Support\Lang;
use App\Support\BanglaDigits;

class OffersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('company'))
            ->columns([
                TextColumn::make('title')
                    ->label(__('Offer'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Offer $record): string => collect([
                        __(Offer::TYPES[$record->type] ?? (string) $record->type),
                        $record->isCollection() ? __(Offer::COLLECTION_KINDS[$record->collection_kind] ?? (string) $record->collection_kind) : null,
                        $record->company?->name,
                    ])->filter()->implode(' · ')),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(Offer::STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        Offer::STATUS_PUBLISHED => 'success',
                        Offer::STATUS_ARCHIVED => 'gray',
                        default => 'warning',
                    })
                    ->sortable(),

                TextColumn::make('final_price')
                    ->label(__('Price'))
                    ->state(fn (Offer $record): string => $record->isCollection() ? '—' : MoneyFormatter::screenCurrency(app(OfferPricingService::class)->finalPrice($record))),

                TextColumn::make('items_count')
                    ->label(__('Products'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::numberFormat((float) $state))
                    ->counts('items')
                    ->badge()
                    ->color(fn (int|string $state): string => (int) $state > 0 ? 'primary' : 'gray'),

                TextColumn::make('ends_at')
                    ->label(__('Ends at'))
                    ->dateTime()
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('collection_kind')
                    ->label(__('Collection kind'))
                    ->badge()
                    ->placeholder('-')
                    ->formatStateUsing(fn (?string $state): string => __(Offer::COLLECTION_KINDS[$state] ?? (string) $state))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('is_ai_generated')
                    ->label(__('AI generated'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Yes') : __('No'))
                    ->color(fn (bool $state): string => $state ? 'info' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.offers.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-offer-card-cell']),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('Type'))->options(Lang::map(Offer::TYPES)),
                SelectFilter::make('status')->label(__('Status'))->options(Lang::map(Offer::STATUSES)),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
                ActionGroup::make([
                    Action::make('previewLandingPage')
                        ->label(__('Preview'))
                        ->icon('heroicon-o-eye')
                        ->url(fn (Offer $record): string => OfferResource::previewUrl($record))
                        ->openUrlInNewTab()
                        ->visible(fn (Offer $record): bool => ! $record->isCollection()),
                    Action::make('openLandingPage')
                        ->label(__('Open page'))
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->url(fn (Offer $record): string => OfferResource::publicUrl($record))
                        ->openUrlInNewTab()
                        ->visible(fn (Offer $record): bool => ! $record->isCollection() && $record->status === Offer::STATUS_PUBLISHED && filled($record->company?->domain)),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No offers yet'))
            ->emptyStateDescription(__('Create an offer, combo or collection to show it on the storefront.'));
    }
}
