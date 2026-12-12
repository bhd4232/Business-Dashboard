<?php

namespace App\Filament\Resources\StorefrontMetaEvents;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\StorefrontMetaEvents\Pages\ListStorefrontMetaEvents;
use App\Jobs\RetryStorefrontMetaEventJob;
use App\Models\StorefrontMetaEvent;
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

class StorefrontMetaEventResource extends Resource
{
    protected static ?string $model = StorefrontMetaEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $cluster = Storefront::class;

    protected static ?string $navigationLabel = 'Meta Events';

    protected static ?int $navigationSort = 9;

    protected static bool $shouldRegisterNavigation = false;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('summary')
                    ->label(__('Meta events'))
                    ->state(fn (StorefrontMetaEvent $record): string => self::summaryHtml($record))
                    ->html()
                    ->hiddenFrom('xl'),
                TextColumn::make('event_name')
                    ->label(__('Event'))
                    ->icon(Heroicon::OutlinedSignal)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->searchable()
                    ->description(fn (StorefrontMetaEvent $record): string => collect([
                        $record->created_at?->localFormat('d M Y, H:i'),
                        $record->order?->order_number ? __('Order').' '.$record->order->order_number : null,
                    ])->filter()->implode(' · '))
                    ->visibleFrom('xl'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        StorefrontMetaEvent::STATUS_SENT => __('Sent'),
                        StorefrontMetaEvent::STATUS_FAILED => __('Failed'),
                        default => __('Pending'),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        StorefrontMetaEvent::STATUS_SENT => 'success',
                        StorefrontMetaEvent::STATUS_FAILED => 'danger',
                        default => 'warning',
                    })
                    ->visibleFrom('xl'),
                TextColumn::make('payload_summary.value')
                    ->label(__('Value'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->placeholder('-')
                    ->visibleFrom('xl'),
                TextColumn::make('attempts')
                    ->numeric()
                    ->sortable()
                    ->visibleFrom('xl'),
                TextColumn::make('sent_at')
                    ->label(__('Sent'))
                    ->dateTime('d M, H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->visibleFrom('xl'),
                TextColumn::make('pixel_id')
                    ->label(__('Pixel / Dataset'))
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visibleFrom('xl'),
                TextColumn::make('event_id')
                    ->label(__('Deduplication ID'))
                    ->copyable()
                    ->searchable()
                    ->limit(26)
                    ->tooltip(fn (StorefrontMetaEvent $record): ?string => $record->event_id)
                    ->toggleable()
                    ->visibleFrom('xl'),
                TextColumn::make('payload_summary.workflow_stage')
                    ->label(__('Workflow Stage'))
                    ->badge()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visibleFrom('xl'),
                TextColumn::make('error')
                    ->limit(60)
                    ->tooltip(fn (StorefrontMetaEvent $record): ?string => $record->error)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visibleFrom('xl'),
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

    /** The narrow layout below 1280px: event, when, and the result in one record cell. */
    public static function summaryHtml(StorefrontMetaEvent $record): string
    {
        $status = match ($record->status) {
            StorefrontMetaEvent::STATUS_SENT => __('Sent'),
            StorefrontMetaEvent::STATUS_FAILED => __('Failed'),
            default => __('Pending'),
        };

        $color = match ($record->status) {
            StorefrontMetaEvent::STATUS_SENT => 'text-success-600 dark:text-success-400',
            StorefrontMetaEvent::STATUS_FAILED => 'text-danger-600 dark:text-danger-400',
            default => 'text-warning-600 dark:text-warning-400',
        };

        $details = collect([
            data_get($record->payload_summary, 'value') !== null ? __('Value').' '.data_get($record->payload_summary, 'value') : null,
            $record->attempts ? __('Attempts').' '.$record->attempts : null,
            $record->error,
        ])->filter()->implode(' · ');

        return '<div class="space-y-1" style="min-width: 16rem">'
            .'<div class="text-xs text-gray-500 dark:text-gray-400">'.e(collect([
                $record->created_at?->localFormat('d M H:i'),
                $record->order?->order_number ? __('Order').' '.$record->order->order_number : null,
            ])->filter()->implode(' · ')).'</div>'
            .'<div class="font-semibold">'.e($record->event_name).'</div>'
            .'<div class="text-sm whitespace-normal break-words"><span class="font-semibold '.$color.'">'.e($status).'</span>'
            .($details !== '' ? ' <span class="text-gray-500 dark:text-gray-400">· '.e($details).'</span>' : '')
            .'</div></div>';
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
