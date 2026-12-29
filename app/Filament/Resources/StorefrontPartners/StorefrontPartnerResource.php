<?php

namespace App\Filament\Resources\StorefrontPartners;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Resources\StorefrontPartners\Pages\CreateStorefrontPartner;
use App\Filament\Resources\StorefrontPartners\Pages\EditStorefrontPartner;
use App\Filament\Resources\StorefrontPartners\Pages\ListStorefrontPartners;
use App\Filament\Resources\StorefrontPartners\Pages\TrashedStorefrontPartners;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontPartner;
use App\Support\CompanyMedia;
use App\Support\StorefrontApi\Media;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Site → Website content → Partners (Noor Solar move, step 5a): the brands and companies the Next.js website shows by
 * their logo, served by `GET /api/v1/storefront/partners`. A name and a logo, so no Bangla version.
 */
class StorefrontPartnerResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontPartner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 16;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Partners');
    }

    public static function getModelLabel(): string
    {
        return __('Partner');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Partners');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Partner'))
                ->columnSpanFull()
                ->infoTip(__('A brand or company the website shows by its logo. Add only those you have permission to show.'))
                ->schema([
                    static::companyField(__('partner')),
                    ...static::listingFields(),
                    TextInput::make('name')
                        ->label(__('Name'))
                        ->required()
                        ->maxLength(191)
                        ->infoTip(__('Shown when the logo cannot be loaded, and read aloud by screen readers.')),
                    TextInput::make('url')
                        ->label(__('Website link'))
                        ->url()
                        ->maxLength(500)
                        ->infoTip(__('Where a click on the logo goes. Optional.')),
                    static::pictureUpload('logo', __('Logo'), 'storefront/partners')
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontPartner $record): array => [
                    'title' => $record->name,
                    'sub' => $record->url,
                    'image' => CompanyMedia::filamentPublicUrl($record->logo, $record),
                    'badge' => $record->is_active ? null : __('Inactive'),
                ]),
                ImageColumn::make('logo')
                    ->label(__('Logo'))
                    ->getStateUsing(fn (StorefrontPartner $record): ?string => Media::url($record->logo, $record->company)),
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('url')
                    ->label(__('Website link'))
                    ->limit(40)
                    ->toggleable(),
                static::companyColumn(),
                static::activeColumn(),
                static::sortOrderColumn(),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontPartners::route('/'),
            'trash' => TrashedStorefrontPartners::route('/trash'),
            'create' => CreateStorefrontPartner::route('/create'),
            'edit' => EditStorefrontPartner::route('/{record}/edit'),
        ];
    }
}
