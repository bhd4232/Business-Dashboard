<?php

namespace App\Filament\Resources\Leads\Tables;

use App\Models\Lead;
use App\Services\Crm\LeadConversionService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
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
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Lead'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Lead $record): string => $record->phone ?: __('No phone')),


                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'new' => 'gray',
                        'contacted' => 'warning',
                        'quoted' => 'info',
                        'won' => 'success',
                        'lost' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => Lang::map(Lead::STATUSES)[$state] ?? (string) $state)
                    ->description(fn (Lead $record): string => __($record->temperature).' · '.($record->qualification_score ?? 0)),

                TextColumn::make('source')
                    ->label(__('Source'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(Lead::SOURCES)[$state] ?? (string) $state)
                    ->description(fn (Lead $record): string => $record->assignedUser?->name ?: __('Unassigned')),

                TextColumn::make('estimated_value')
                    ->label(__('Value'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('next_follow_up_at')
                    ->label(__('Follow-up'))
                    ->dateTime()
                    ->sortable()
                    ->placeholder('—')
                    ->color(fn ($state) => $state?->isPast() ? 'danger' : null)
                    ->description(fn (Lead $record): string => $record->next_follow_up_at?->isPast() ? __('Overdue') : __('Scheduled')),

                ViewColumn::make('phone_card')
                    ->view('filament.leads.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->options(Lang::map(Lead::STATUSES)),
                SelectFilter::make('temperature')->label(__('Temperature'))->options(['cold' => __('Cold'), 'warm' => __('Warm'), 'hot' => __('Hot')]),
                Filter::make('unassigned')->label(__('Unassigned leads'))->query(fn (Builder $query) => $query->whereNull('assigned_to')),
                SelectFilter::make('source')->label(__('Source'))->options(Lang::map(Lead::SOURCES)),
                SelectFilter::make('assigned_to')->label(__('Assigned To'))->relationship('assignedUser', 'name'),
                Filter::make('follow_up_today')
                    ->label(__("Today's follow-ups"))
                    ->query(fn (Builder $query): Builder => $query->whereDate('next_follow_up_at', today())),
                Filter::make('follow_up_overdue')
                    ->label(__('Overdue follow-ups'))
                    ->query(fn (Builder $query): Builder => $query
                        ->where('next_follow_up_at', '<', now())
                        ->whereNotIn('status', ['won', 'lost'])),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
                ActionGroup::make([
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
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ]);
    }
}
