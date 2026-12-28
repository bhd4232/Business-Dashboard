<?php

namespace App\Filament\Resources\StorefrontTestimonials;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontTestimonials\Pages\CreateStorefrontTestimonial;
use App\Filament\Resources\StorefrontTestimonials\Pages\EditStorefrontTestimonial;
use App\Filament\Resources\StorefrontTestimonials\Pages\ListStorefrontTestimonials;
use App\Filament\Resources\StorefrontTestimonials\Pages\TrashedStorefrontTestimonials;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontTestimonial;
use App\Support\BanglaDigits;
use App\Support\CompanyMedia;
use App\Support\Lang;
use App\Support\StorefrontApi\Media;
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
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Site → Website content → Testimonials (Noor Solar move, step 5a): what customers say about the company, shown on the
 * Next.js website and served by `GET /api/v1/storefront/testimonials`.
 */
class StorefrontTestimonialResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontTestimonial::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 12;

    protected static ?string $recordTitleAttribute = 'author_name';

    public static function getNavigationLabel(): string
    {
        return __('Testimonials');
    }

    public static function getModelLabel(): string
    {
        return __('Testimonial');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Testimonials');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Testimonial'))
                ->columnSpanFull()
                ->infoTip(__('What a customer says about the company. Write it as the customer said it, and add it only with their agreement.'))
                ->schema([
                    static::companyField(__('testimonial')),
                    ...static::listingFields(),
                    ...BanglaCompanion::pair(
                        Textarea::make('quote')
                            ->label(__('Quote'))
                            ->required()
                            ->rows(4)
                            ->maxLength(1500)
                            ->columnSpanFull(),
                        'quote',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('author_name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(191),
                        'author_name',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('author_role')
                            ->label(__('Job title'))
                            ->maxLength(191),
                        'author_role',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('author_company')
                            ->label(__('Customer\'s company'))
                            ->maxLength(191),
                        'author_company',
                    ),
                    static::pictureUpload('photo', __('Photo'), 'storefront/testimonials', __('A portrait or the company\'s logo, shown beside the quote. Optional.'))
                        ->columnSpanFull(),
                    // Tasneem move, step 2a: a star rating (the Tasneem Knit website's visitor reviews have one).
                    Select::make('rating')
                        ->label(__('Rating'))
                        ->options([5 => '5', 4 => '4', 3 => '3', 2 => '2', 1 => '1'])
                        ->placeholder(__('No rating'))
                        ->native(false)
                        ->infoTip(__('Optional stars from 1 to 5. A review a visitor sent through the website carries the stars they chose.')),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontTestimonial $record): array => [
                    'title' => $record->author_name,
                    'sub' => $record->author_company,
                    'image' => CompanyMedia::filamentPublicUrl($record->photo, $record),
                    'badge' => $record->is_active ? null : __('Inactive'),
                    'body' => Str::limit((string) $record->quote, 140),
                    'meta' => [$record->rating ? '★ '.BanglaDigits::numberFormat($record->rating) : null],
                ]),
                ImageColumn::make('photo')
                    ->label(__('Photo'))
                    ->getStateUsing(fn (StorefrontTestimonial $record): ?string => Media::url($record->photo, $record->company))
                    ->circular(),
                TextColumn::make('author_name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('author_company')
                    ->label(__('Customer\'s company'))
                    ->searchable(),
                TextColumn::make('quote')
                    ->label(__('Quote'))
                    ->limit(60)
                    ->toggleable(),
                TextColumn::make('rating')
                    ->label(__('Rating'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::numberFormat((float) $state))
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('source')
                    ->label(__('Sent by'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(StorefrontTestimonial::SOURCES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => $state === StorefrontTestimonial::SOURCE_VISITOR ? 'warning' : 'gray')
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
            'index' => ListStorefrontTestimonials::route('/'),
            'trash' => TrashedStorefrontTestimonials::route('/trash'),
            'create' => CreateStorefrontTestimonial::route('/create'),
            'edit' => EditStorefrontTestimonial::route('/{record}/edit'),
        ];
    }
}
