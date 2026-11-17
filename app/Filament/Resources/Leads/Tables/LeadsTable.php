<?php

namespace App\Filament\Resources\Leads\Tables;

use App\Models\Lead;
use App\Services\Crm\LeadConversionService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Lang;

class LeadsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('phone')->searchable(),
                TextColumn::make('temperature')->badge()->sortable()->formatStateUsing(fn (?string $state): string => __(ucfirst((string) $state))),
                TextColumn::make('qualification_score')->label(__('Qualification score'))->sortable(),
                TextColumn::make('source')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(Lead::SOURCES)[$state] ?? (string) $state),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'new' => 'gray',
                        'contacted' => 'warning',
                        'quoted' => 'info',
                        'won' => 'success',
                        'lost' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => Lang::map(Lead::STATUSES)[$state] ?? (string) $state),
                TextColumn::make('estimated_value')->moneyWithoutTrailingZeroes('BDT')->sortable()->placeholder('-'),
                TextColumn::make('assignedUser.name')->label(__('Assigned To'))->placeholder('-'),
                TextColumn::make('next_follow_up_at')
                    ->label(__('Next Follow-up'))
                    ->dateTime()
                    ->sortable()
                    ->placeholder('-')
                    ->color(fn ($state) => $state?->isPast() ? 'danger' : null),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(Lang::map(Lead::STATUSES)),
                SelectFilter::make('temperature')->options(['cold' => __('Cold'), 'warm' => __('Warm'), 'hot' => __('Hot')]),
                Filter::make('unassigned')->label(__('Unassigned leads'))->query(fn (Builder $query) => $query->whereNull('assigned_to')),
                SelectFilter::make('source')->options(Lang::map(Lead::SOURCES)),
                SelectFilter::make('assigned_to')->relationship('assignedUser', 'name')->label(__('Assigned To')),
                Filter::make('follow_up_today')
                    ->label(__('Today\'s follow-ups'))
                    ->query(fn (Builder $query): Builder => $query->whereDate('next_follow_up_at', today())),
                Filter::make('follow_up_overdue')
                    ->label(__('Overdue follow-ups'))
                    ->query(fn (Builder $query): Builder => $query
                        ->where('next_follow_up_at', '<', now())
                        ->whereNotIn('status', ['won', 'lost'])),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('convertToCustomer')
                    ->label(__('Convert to Customer'))
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->color('success')
                    ->visible(fn (Lead $record): bool => ! $record->converted_customer_id)
                    ->requiresConfirmation()
                    ->action(function (Lead $record): void {
                        $customer = app(LeadConversionService::class)->convertToCustomer($record);
                        Notification::make()
                            ->title(__('Lead converted to customer: :name', ['name' => $customer->name]))
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
