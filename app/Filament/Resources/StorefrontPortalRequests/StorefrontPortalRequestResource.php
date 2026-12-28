<?php

namespace App\Filament\Resources\StorefrontPortalRequests;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Resources\StorefrontPortalRequests\Pages\EditStorefrontPortalRequest;
use App\Filament\Resources\StorefrontPortalRequests\Pages\ListStorefrontPortalRequests;
use App\Filament\Resources\StorefrontPortalRequests\Pages\TrashedStorefrontPortalRequests;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontPortalRequest;
use App\Support\Lang;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Site → Website content → Guest-post requests (Tasneem move, step 2a): what visitors sent through the website's
 * guest-post / backlink portal (`POST /api/v1/storefront/portal/requests`). Staff only change the status and write
 * their own notes; what the visitor sent stays as sent. Whether the portal is open, its domain rating and contacts are
 * on the Next.js site row (Storefront Settings → Website Content → Guest-post portal). Settings managers work the
 * requests; only a Super Admin deletes (Trash). Access is also answered in `Gate::before`.
 */
class StorefrontPortalRequestResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontPortalRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 21;

    public static function getNavigationLabel(): string
    {
        return __('Guest-post requests');
    }

    public static function getModelLabel(): string
    {
        return __('Guest-post request');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Guest-post requests');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function hasRecordTitle(): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof StorefrontPortalRequest ? $record->name : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('What the visitor sent'))
                ->columnSpanFull()
                ->schema([
                    Select::make('service')
                        ->label(__('Service'))
                        ->options(Lang::map(StorefrontPortalRequest::SERVICES))
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('name')->label(__('Name'))->disabled()->dehydrated(false),
                    TextInput::make('email')->label(__('Email'))->disabled()->dehydrated(false),
                    TextInput::make('phone')->label(__('Phone'))->disabled()->dehydrated(false),
                    TextInput::make('site_url')->label(__('Website'))->disabled()->dehydrated(false),
                    TextInput::make('site_dr')->label(__('Domain rating'))->disabled()->dehydrated(false),
                    TextInput::make('niche')->label(__('Niche'))->disabled()->dehydrated(false),
                    TextInput::make('target_url')->label(__('Target link'))->disabled()->dehydrated(false),
                    TextInput::make('anchor_text')->label(__('Anchor text'))->disabled()->dehydrated(false),
                    Textarea::make('message')->label(__('Message'))->rows(5)->disabled()->dehydrated(false)->columnSpanFull(),
                ])
                ->columns(2),
            Section::make(__('Staff'))
                ->columnSpanFull()
                ->schema([
                    Select::make('status')
                        ->label(__('Status'))
                        ->options(Lang::map(StorefrontPortalRequest::STATUSES))
                        ->required()
                        ->native(false),
                    Textarea::make('admin_notes')
                        ->label(__('Staff notes'))
                        ->rows(4)
                        ->maxLength(5000)
                        ->infoTip(__('For staff only. The visitor never sees these notes.'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                PhoneCardColumn::make(fn (StorefrontPortalRequest $record): array => [
                    'title' => $record->name,
                    'phone' => $record->phone,
                    'sub' => $record->email,
                    'badge' => Lang::map(StorefrontPortalRequest::STATUSES)[$record->status] ?? $record->status,
                    'aside' => LocalTime::date($record->created_at),
                    'meta' => [Lang::map(StorefrontPortalRequest::SERVICES)[$record->service] ?? $record->service, $record->site_url],
                ]),
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable(['name', 'email', 'site_url'])
                    ->description(fn (StorefrontPortalRequest $record): ?string => $record->email),
                TextColumn::make('service')
                    ->label(__('Service'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(StorefrontPortalRequest::SERVICES)[$state] ?? (string) $state),
                TextColumn::make('site_url')
                    ->label(__('Website'))
                    ->limit(40)
                    ->url(fn (StorefrontPortalRequest $record): ?string => preg_match('#^https?://#i', (string) $record->site_url) === 1 ? $record->site_url : null, shouldOpenInNewTab: true),
                TextColumn::make('site_dr')
                    ->label(__('Domain rating'))
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(StorefrontPortalRequest::STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        StorefrontPortalRequest::STATUS_ACCEPTED => 'success',
                        StorefrontPortalRequest::STATUS_REJECTED => 'danger',
                        StorefrontPortalRequest::STATUS_REVIEWING => 'info',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')
                    ->label(__('Submitted'))
                    ->since()
                    ->sortable(),
                static::companyColumn(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(Lang::map(StorefrontPortalRequest::STATUSES)),
                SelectFilter::make('service')
                    ->label(__('Service'))
                    ->options(Lang::map(StorefrontPortalRequest::SERVICES)),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No guest-post requests yet'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontPortalRequests::route('/'),
            'trash' => TrashedStorefrontPortalRequests::route('/trash'),
            'edit' => EditStorefrontPortalRequest::route('/{record}/edit'),
        ];
    }
}
