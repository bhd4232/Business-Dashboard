<?php

namespace App\Filament\Resources\StorefrontMetaEvents;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\StorefrontMetaEvents\Pages\ListStorefrontMetaEvents;
use App\Filament\Support\PhoneCardColumn;
use App\Jobs\RetryStorefrontMetaEventJob;
use App\Models\StorefrontMetaEvent;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StorefrontMetaEventResource extends Resource
{
    protected static ?string $model = StorefrontMetaEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $cluster = Storefront::class;

    protected static ?string $navigationLabel = 'Meta Events';

    protected static ?int $navigationSort = 9;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('storefront meta event');
    }

    public static function getPluralModelLabel(): string
    {
        return __('storefront meta events');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                PhoneCardColumn::make(fn (StorefrontMetaEvent $record): array => [
                    'title' => $record->event_name,
                    'badge' => static::statusLabel($record->status),
                    'badgeColor' => static::statusColor($record->status),
                    'meta' => [LocalTime::dateTime($record->created_at), $record->order?->order_number],
                    'note' => $record->error ? Str::limit($record->error, 120) : null,
                ]),
                TextColumn::make('created_at')->label(__('Created'))->dateTime()->sortable(),
                TextColumn::make('event_name')->label(__('Event'))->badge()->searchable(),
                TextColumn::make('pixel_id')->toggleable(isToggledHiddenByDefault: true)->label(__('Pixel / Dataset'))->copyable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => static::statusLabel($state))
                    ->color(fn (string $state): string => static::statusColor($state)),
                TextColumn::make('order.order_number')->label(__('Order'))->searchable()->placeholder('-'),
                TextColumn::make('event_id')->label(__('Deduplication ID'))->copyable()->searchable()->toggleable(),
                TextColumn::make('payload_summary.value')->toggleable(isToggledHiddenByDefault: true)->label(__('Value'))->moneyWithoutTrailingZeroes('BDT')->placeholder('-'),
                TextColumn::make('payload_summary.workflow_stage')->toggleable(isToggledHiddenByDefault: true)->label(__('Workflow Stage'))->badge()->placeholder('-'),
                TextColumn::make('attempts')->toggleable(isToggledHiddenByDefault: true)->numeric()->sortable(),
                TextColumn::make('sent_at')->toggleable(isToggledHiddenByDefault: true)->dateTime()->placeholder('-')->sortable(),
                TextColumn::make('error')->limit(80)->wrap()->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('event_name')
                    ->label(__('Event'))
                    ->options(fn (): array => StorefrontMetaEvent::query()
                        ->distinct()
                        ->orderBy('event_name')
                        ->pluck('event_name', 'event_name')
                        ->all()),
                SelectFilter::make('status')->options([
                    StorefrontMetaEvent::STATUS_PENDING => __('Pending'),
                    StorefrontMetaEvent::STATUS_SENT => __('Sent'),
                    StorefrontMetaEvent::STATUS_FAILED => __('Failed'),
                ]),
            ])
            ->recordActions([
                Action::make('retry')
                    ->label(__('Retry'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (StorefrontMetaEvent $record): bool => $record->status !== StorefrontMetaEvent::STATUS_SENT
                        && (Auth::user()?->hasPermission('sales.manage') ?? false))
                    ->action(function (StorefrontMetaEvent $record): void {
                        RetryStorefrontMetaEventJob::dispatch($record->getKey());
                        Notification::make()
                            ->title(__('Meta event retry queued'))
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            StorefrontMetaEvent::STATUS_PENDING => __('Pending'),
            StorefrontMetaEvent::STATUS_SENT => __('Sent'),
            StorefrontMetaEvent::STATUS_FAILED => __('Failed'),
            default => $status,
        };
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            StorefrontMetaEvent::STATUS_SENT => 'success',
            StorefrontMetaEvent::STATUS_FAILED => 'danger',
            default => 'warning',
        };
    }

    public static function canViewAny(): bool
    {
        return Schema::hasTable('storefront_meta_events') && (Auth::user()?->hasPermission('sales.view') ?? false);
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

    public static function getPages(): array
    {
        return ['index' => ListStorefrontMetaEvents::route('/')];
    }
}
