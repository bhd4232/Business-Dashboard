<?php

namespace App\Filament\Resources\CourierProviders\Tables;

use App\Filament\Resources\CourierProviders\CourierProviderResource;
use App\Models\CourierProvider;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class CourierProvidersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Provider'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (CourierProvider $record): string => __(CourierProvider::DRIVERS[$record->driver] ?? Str::headline((string) $record->driver))),

                TextColumn::make('settings.contact_person')
                    ->label(__('Contact'))
                    ->placeholder('—')
                    ->description(fn (CourierProvider $record): string => $record->settings['phone'] ?? '—'),

                TextColumn::make('settings.warehouse')
                    ->label(__('Warehouse'))
                    ->placeholder('—'),

                TextColumn::make('sync_failure_count')
                    ->label(__('Sync'))
                    ->badge()
                    ->formatStateUsing(fn (?int $state): string => ($state ?? 0) > 0 ? __(':count failures', ['count' => $state]) : __('OK'))
                    ->color(fn (?int $state): string => ($state ?? 0) > 0 ? 'danger' : 'success')
                    ->description(fn (CourierProvider $record): string => $record->is_default ? __('Default courier') : __('Not default')),

                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),

                ViewColumn::make('phone_card')
                    ->view('filament.courier-providers.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->recordActions([
                EditAction::make()->button()->color('primary'),
                ActionGroup::make([
                    \Filament\Actions\Action::make('checkBalance')
                        ->label(__('Balance'))
                        ->icon('heroicon-o-banknotes')
                        ->visible(fn (CourierProvider $record): bool => $record->driver === CourierProvider::DRIVER_STEADFAST
                            && filled($record->credentials['api_key'] ?? null)
                            && filled($record->credentials['secret_key'] ?? null))
                        ->action(fn (CourierProvider $record) => CourierProviderResource::checkProviderBalance($record)),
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
            ->defaultSort('name');
    }
}
