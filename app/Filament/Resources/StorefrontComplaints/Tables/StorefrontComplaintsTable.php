<?php

namespace App\Filament\Resources\StorefrontComplaints\Tables;

use App\Models\StorefrontComplaint;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class StorefrontComplaintsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('order'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('complaint_number')
                    ->label(__('Complaint'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (StorefrontComplaint $record): string => $record->order?->order_number ?: __('Not matched')),

                TextColumn::make('customer_name')
                    ->label(__('Customer'))
                    ->searchable()
                    ->placeholder(__('Not provided'))
                    ->description(fn (StorefrontComplaint $record): string => $record->phone ?: __('No phone')),

                TextColumn::make('issue_type')
                    ->label(__('Issue'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(StorefrontComplaint::ISSUE_TYPES[$state] ?? Str::headline($state)))
                    ->description(fn (StorefrontComplaint $record): string => Str::limit((string) $record->details, 50)),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(StorefrontComplaint::STATUSES[$state] ?? Str::headline($state)))
                    ->color(fn (string $state): string => match ($state) {
                        StorefrontComplaint::STATUS_RESOLVED => 'success',
                        StorefrontComplaint::STATUS_CLOSED => 'gray',
                        StorefrontComplaint::STATUS_REVIEWING => 'warning',
                        default => 'danger',
                    })
                    ->description(fn (StorefrontComplaint $record): string => __('Telegram: :status', ['status' => __(StorefrontComplaint::TELEGRAM_STATUSES[$record->telegram_status] ?? (string) $record->telegram_status)])),

                ViewColumn::make('phone_card')
                    ->view('filament.storefront-complaints.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('issue_type')->label(__('Issue'))->options(array_map(fn (string $label): string => __($label), StorefrontComplaint::ISSUE_TYPES)),
                SelectFilter::make('telegram_status')->label(__('Telegram'))
                    ->options(array_map(fn (string $label): string => __($label), StorefrontComplaint::TELEGRAM_STATUSES)),
            ])
            ->recordActions([
                EditAction::make()->button()->color('primary'),
            ]);
    }
}
