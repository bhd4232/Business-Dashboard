<?php

namespace App\Filament\Resources\CourierWebhookLogs;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CourierWebhookLogs\Pages\ListCourierWebhookLogs;
use App\Jobs\ProcessCourierWebhook;
use App\Models\CourierWebhookLog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Throwable;

class CourierWebhookLogResource extends Resource
{
    protected static ?string $model = CourierWebhookLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Webhook Logs';

    protected static ?int $navigationSort = 4;

    protected static bool $shouldRegisterNavigation = false;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('summary')
                ->label(__('Courier webhooks'))
                ->state(fn (CourierWebhookLog $record): string => self::summaryHtml($record))
                ->html()
                ->visibleFrom('md')
                ->hiddenFrom('xl'),
            TextColumn::make('event')
                ->label(__('Event'))
                ->searchable(['event', 'delivery_id'])
                ->icon(Heroicon::OutlinedBolt)
                ->extraCellAttributes(['class' => 'zz-identity-cell'])
                ->description(fn (CourierWebhookLog $record): string => trim(($record->provider?->name ?: __('No provider')).' · '.($record->delivery_id ?: __('No event ID'))))
                ->visibleFrom('xl'),
            TextColumn::make('status')
                ->badge()
                ->formatStateUsing(fn (string $state): string => self::statusLabel($state))
                ->color(fn (string $state): string => match ($state) {
                    'processed' => 'success', 'failed', 'rejected' => 'danger', 'ignored' => 'gray', default => 'warning'
                })
                ->visibleFrom('xl'),
            TextColumn::make('attempts')
                ->numeric()
                ->alignCenter()
                ->visibleFrom('xl'),
            TextColumn::make('error')
                ->limit(40)
                ->tooltip(fn (CourierWebhookLog $record): ?string => $record->error)
                ->placeholder('—')
                ->toggleable()
                ->visibleFrom('xl'),
            TextColumn::make('created_at')
                ->label(__('Received'))
                ->dateTime('d M, H:i')
                ->sortable()
                ->description(fn (CourierWebhookLog $record): ?string => $record->processed_at
                    ? __('Processed').' '.$record->processed_at->localFormat('d M Y, H:i')
                    : null)
                ->visibleFrom('xl'),
            ViewColumn::make('phone_card')
                ->view('filament.courier.webhook-log-card')
                ->label('')
                ->hiddenFrom('md')
                ->extraAttributes(['class' => 'zz-cl-card-cell']),
        ])->filters([SelectFilter::make('status')->options(['pending' => __('Pending'), 'processed' => __('Processed'), 'ignored' => __('Ignored'), 'failed' => __('Failed'), 'rejected' => __('Rejected')])])
            ->recordActions([self::processNowAction()]);
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'failed', 'rejected' => __('Failed'),
            'processed' => __('Processed'),
            'ignored' => __('Ignored'),
            default => __('Pending'),
        };
    }

    /** The narrow layout between the phone card and the full 1280px table. */
    public static function summaryHtml(CourierWebhookLog $record): string
    {
        return '<div class="space-y-1" style="min-width: 16rem">'
            .'<div class="text-xs text-gray-500 dark:text-gray-400">'.e(collect([
                $record->provider?->name ?: __('No provider'),
                $record->created_at?->localFormat('d M, H:i'),
            ])->filter()->implode(' · ')).'</div>'
            .'<div class="font-semibold">'.e($record->event ?: __('Event')).'</div>'
            .'<div class="text-sm whitespace-normal break-words">'.e(collect([
                self::statusLabel($record->status),
                __('Attempts').' '.(int) $record->attempts,
                $record->delivery_id,
            ])->filter()->implode(' · ')).'</div>'
            .(filled($record->error) ? '<div class="text-sm whitespace-normal break-words">'.e($record->error).'</div>' : '')
            .'</div>';
    }

    /**
     * Runs a waiting or failed callback right away. Callbacks are processed
     * by the queue worker; without one running they wait as Pending forever,
     * and the courier's status never reaches the order.
     */
    public static function processNowAction(): Action
    {
        return Action::make('processNow')
            ->label(__('Process now'))
            ->icon(Heroicon::OutlinedPlayCircle)
            ->visible(fn (CourierWebhookLog $record): bool => in_array($record->status, ['pending', 'failed'], true))
            ->action(function (CourierWebhookLog $record): void {
                try {
                    app()->call([new ProcessCourierWebhook($record->getKey()), 'handle']);
                } catch (Throwable $exception) {
                    Notification::make()
                        ->title(__('The callback could not be processed'))
                        ->body(str($exception->getMessage())->limit(300)->toString())
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                $record->refresh();

                Notification::make()
                    ->title(__('Callback processed'))
                    ->body($record->status === 'ignored' ? $record->error : null)
                    ->success()
                    ->send();
            });
    }

    /** Callbacks waiting longer than this mean no queue worker is picking them up. */
    public const STUCK_AFTER_MINUTES = 5;

    public static function stuckCount(): int
    {
        return CourierWebhookLog::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->count();
    }

    /**
     * A callback is saved first and processed by the queue worker. When callbacks sit in Pending, the worker is
     * not running and no courier status reaches the orders; say so where staff look.
     */
    public static function logNotice(): ?string
    {
        $stuck = self::stuckCount();

        return $stuck > 0
            ? __(':count courier callback(s) have waited more than :minutes minutes. The queue worker does not seem to be running (see docs/deployment.md) — start it, or press Process now on each one.', [
                'count' => $stuck,
                'minutes' => self::STUCK_AFTER_MINUTES,
            ])
            : null;
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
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
        return ['index' => ListCourierWebhookLogs::route('/')];
    }
}
