<?php

namespace App\Filament\Resources\StorefrontCertifications;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontCertifications\Pages\CreateStorefrontCertification;
use App\Filament\Resources\StorefrontCertifications\Pages\EditStorefrontCertification;
use App\Filament\Resources\StorefrontCertifications\Pages\ListStorefrontCertifications;
use App\Filament\Resources\StorefrontCertifications\Pages\TrashedStorefrontCertifications;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontCertification;
use App\Support\CompanyMedia;
use App\Support\StorefrontApi\Media;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Site → Website content → Certificates (Noor Solar move, step 5a): the certificates, licences and memberships the
 * Next.js website shows, served by `GET /api/v1/storefront/certifications`.
 */
class StorefrontCertificationResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontCertification::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 15;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Certificates');
    }

    public static function getModelLabel(): string
    {
        return __('Certificate');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Certificates');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Certificate'))
                ->columnSpanFull()
                ->infoTip(__('A certificate, licence or membership of the company, with a picture of the document. Add only documents the company really holds.'))
                ->schema([
                    static::companyField(__('certificate')),
                    ...static::listingFields(),
                    ...BanglaCompanion::pair(
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(191),
                        'name',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('issuer')
                            ->label(__('Issued by'))
                            ->maxLength(191),
                        'issuer',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('description')
                            ->label(__('Description'))
                            ->rows(3)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                        'description',
                    ),
                    static::pictureUpload('image', __('Picture of the document'), 'storefront/certifications', __('A photo or scan of the certificate. Optional.'))
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontCertification $record): array => [
                    'title' => $record->name,
                    'sub' => $record->issuer,
                    'image' => CompanyMedia::filamentPublicUrl($record->image, $record),
                    'badge' => $record->is_active ? null : __('Inactive'),
                ]),
                ImageColumn::make('image')
                    ->label(__('Picture'))
                    ->getStateUsing(fn (StorefrontCertification $record): ?string => Media::url($record->image, $record->company)),
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('issuer')
                    ->label(__('Issued by'))
                    ->searchable(),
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
            'index' => ListStorefrontCertifications::route('/'),
            'trash' => TrashedStorefrontCertifications::route('/trash'),
            'create' => CreateStorefrontCertification::route('/create'),
            'edit' => EditStorefrontCertification::route('/{record}/edit'),
        ];
    }
}
