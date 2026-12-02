<?php

namespace App\Filament\Resources\StorefrontBlogSubscribers;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\StorefrontBlogSubscribers\Pages\ListStorefrontBlogSubscribers;
use App\Models\StorefrontBlogSubscriber;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Site → Website content → Newsletter subscribers (Noor Solar move): the e-mail addresses the website's blog collected.
 * Staff export the list, and mark someone who asked to stop (they stay in the list, out of the export; subscribing
 * again brings them back). There is no Delete and no Edit.
 */
class StorefrontBlogSubscriberResource extends Resource
{
    protected static ?string $model = StorefrontBlogSubscriber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 12;

    protected static ?string $recordTitleAttribute = 'email';

    public static function getNavigationLabel(): string
    {
        return __('Newsletter subscribers');
    }

    public static function getModelLabel(): string
    {
        return __('Subscriber');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Newsletter subscribers');
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('storefront_blog_subscribers') && (auth()->user()?->canManageSettings() ?? false);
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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label(__('Email'))->searchable()->copyable(),
                TextColumn::make('locale')
                    ->label(__('Language'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'bn' ? __('Bangla') : __('English')),
                TextColumn::make('unsubscribed_at')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (StorefrontBlogSubscriber $record): string => $record->isSubscribed() ? __('Subscribed') : __('Unsubscribed'))
                    ->color(fn (StorefrontBlogSubscriber $record): string => $record->isSubscribed() ? 'success' : 'gray'),
                TextColumn::make('created_at')->label(__('Subscribed on'))->date()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('subscribed')
                    ->label(__('Subscribed'))
                    ->placeholder(__('All'))
                    ->trueLabel(__('Subscribed'))
                    ->falseLabel(__('Unsubscribed'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNull('unsubscribed_at'),
                        false: fn (Builder $query): Builder => $query->whereNotNull('unsubscribed_at'),
                        blank: fn (Builder $query): Builder => $query,
                    )
                    ->default(true),
            ])
            ->headerActions([
                Action::make('exportCsv')
                    ->label(__('Export CSV'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->visible(fn (): bool => static::canViewAny())
                    ->action(fn () => static::export()),
            ])
            ->recordActions([
                Action::make('unsubscribe')
                    ->label(__('Mark as unsubscribed'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('gray')
                    ->visible(fn (StorefrontBlogSubscriber $record): bool => $record->isSubscribed() && static::canViewAny())
                    ->requiresConfirmation()
                    ->modalHeading(__('Mark this person as unsubscribed?'))
                    ->action(function (StorefrontBlogSubscriber $record): void {
                        $record->forceFill(['unsubscribed_at' => now()])->save();
                        Notification::make()->title(__('Marked as unsubscribed'))->success()->send();
                    }),
                Action::make('resubscribe')
                    ->label(__('Subscribe again'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (StorefrontBlogSubscriber $record): bool => ! $record->isSubscribed() && static::canViewAny())
                    ->action(function (StorefrontBlogSubscriber $record): void {
                        $record->forceFill(['unsubscribed_at' => null])->save();
                        Notification::make()->title(__('Subscribed again'))->success()->send();
                    }),
            ]);
    }

    /** The addresses of everyone who is still subscribed, as a CSV file (e-mail, language, date). */
    protected static function export(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['email', 'language', 'subscribed_on']);

            StorefrontBlogSubscriber::query()->subscribed()->orderBy('id')->each(function (StorefrontBlogSubscriber $subscriber) use ($out): void {
                fputcsv($out, [$subscriber->email, $subscriber->locale, $subscriber->created_at?->format('Y-m-d')]);
            });

            fclose($out);
        }, 'newsletter-subscribers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontBlogSubscribers::route('/'),
        ];
    }
}
