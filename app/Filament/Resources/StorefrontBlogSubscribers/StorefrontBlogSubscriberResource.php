<?php

namespace App\Filament\Resources\StorefrontBlogSubscribers;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Resources\StorefrontBlogSubscribers\Pages\ListStorefrontBlogSubscribers;
use App\Filament\Resources\StorefrontBlogSubscribers\Pages\TrashedStorefrontBlogSubscribers;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontBlogSubscriber;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Site → Website content → Blog subscribers (Noor Solar move, step 1b): the e-mail addresses that subscribed to the
 * website's blog (`POST /api/v1/storefront/blog/subscribe`), with a CSV download. Settings managers see and export them,
 * a Super Admin deletes (Trash). Nothing is mailed to them yet.
 */
class StorefrontBlogSubscriberResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontBlogSubscriber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 18;

    protected static ?string $recordTitleAttribute = 'email';

    public static function getNavigationLabel(): string
    {
        return __('Blog subscribers');
    }

    public static function getModelLabel(): string
    {
        return __('Blog subscriber');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog subscribers');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                PhoneCardColumn::make(fn (StorefrontBlogSubscriber $record): array => [
                    'title' => $record->email,
                    'aside' => LocalTime::date($record->created_at),
                    'meta' => [$record->locale === 'bn' ? __('Bangla') : __('English')],
                ]),
                TextColumn::make('email')
                    ->label(__('E-mail'))
                    ->searchable()
                    ->copyable(),
                TextColumn::make('locale')
                    ->label(__('Language'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'bn' ? __('Bangla') : __('English')),
                TextColumn::make('created_at')
                    ->label(__('Subscribed'))
                    ->dateTime()
                    ->sortable(),
                static::companyColumn(),
            ])
            ->filters([
                SelectFilter::make('locale')
                    ->label(__('Language'))
                    ->options(['en' => __('English'), 'bn' => __('Bangla')]),
            ])
            ->recordActions([
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No blog subscribers yet'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontBlogSubscribers::route('/'),
            'trash' => TrashedStorefrontBlogSubscribers::route('/trash'),
        ];
    }
}
