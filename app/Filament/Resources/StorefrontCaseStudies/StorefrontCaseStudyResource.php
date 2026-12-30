<?php

namespace App\Filament\Resources\StorefrontCaseStudies;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontCaseStudies\Pages\CreateStorefrontCaseStudy;
use App\Filament\Resources\StorefrontCaseStudies\Pages\EditStorefrontCaseStudy;
use App\Filament\Resources\StorefrontCaseStudies\Pages\ListStorefrontCaseStudies;
use App\Filament\Resources\StorefrontCaseStudies\Pages\TrashedStorefrontCaseStudies;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontCaseStudy;
use App\Support\BanglaDigits;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Site → Website content → Verified reviews (Tasneem move, step 2a): customer stories with a page of their own,
 * served by `GET /api/v1/storefront/case-studies` and `/case-studies/{slug}` once approved. Settings managers write and
 * approve them; only a Super Admin deletes (Trash). Access is also answered in `Gate::before`.
 */
class StorefrontCaseStudyResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontCaseStudy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 19;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Verified reviews');
    }

    public static function getModelLabel(): string
    {
        return __('Verified review');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Verified reviews');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Customer'))
                ->columnSpanFull()
                ->infoTip(__('A real customer\'s story about a machine they bought, with a page of its own on the website. Write only what the customer agreed to publish. The website shows it only when its status is Approved.'))
                ->schema([
                    static::companyField(__('verified review')),
                    Select::make('status')
                        ->label(__('Status'))
                        ->options(Lang::map(StorefrontCaseStudy::STATUSES))
                        ->default(StorefrontCaseStudy::STATUS_PENDING)
                        ->required()
                        ->native(false),
                    TextInput::make('sort_order')
                        ->label(__('Sort order'))
                        ->numeric()
                        ->default(0)
                        ->minValue(0)
                        ->infoTip(__('The website lists the lowest number first.')),
                    ...BanglaCompanion::pair(
                        TextInput::make('name')
                            ->label(__('Customer name'))
                            ->required()
                            ->maxLength(191)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                                if ($operation === 'create' && blank($get('slug')) && filled($state)) {
                                    $set('slug', Str::of($state)->slug()->limit(120, '')->toString());
                                }
                            })
                            ->columnSpanFull(),
                        'name',
                    ),
                    static::slugField('storefront_case_studies', 120, __('The address of the review page, for example /verified-customer-review/your-slug. English letters, numbers and hyphens only. Changing it later breaks links already shared.')),
                    ...BanglaCompanion::pair(TextInput::make('role')->label(__('Role'))->maxLength(191)->infoTip(__('The customer\'s position, for example "Managing Director".')), 'role'),
                    ...BanglaCompanion::pair(TextInput::make('customer_company')->label(__('Company'))->maxLength(191), 'customer_company'),
                    ...BanglaCompanion::pair(TextInput::make('location')->label(__('Location'))->maxLength(191), 'location'),
                    TextInput::make('district')
                        ->label(__('District'))
                        ->maxLength(120)
                        ->infoTip(__('The district the website groups reviews by, for example "Gazipur".')),
                    ...BanglaCompanion::pair(TextInput::make('machine_model')->label(__('Machine model'))->maxLength(191), 'machine_model'),
                    Select::make('rating')
                        ->label(__('Rating'))
                        ->options([5 => '5', 4 => '4', 3 => '3', 2 => '2', 1 => '1'])
                        ->default(5)
                        ->required()
                        ->native(false),
                    static::pictureUpload('person_image', __('Customer photo'), 'storefront/case-studies', __('A portrait of the customer, shown at the top of the review.'))
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Section::make(__('Story'))
                ->columnSpanFull()
                ->schema([
                    ...BanglaCompanion::pair(TextInput::make('headline')->label(__('Headline'))->maxLength(255)->columnSpanFull(), 'headline'),
                    ...BanglaCompanion::pair(Textarea::make('excerpt')->label(__('Card text'))->rows(2)->maxLength(1000)->infoTip(__('One or two sentences shown on the review card in the list.'))->columnSpanFull(), 'excerpt'),
                    ...BanglaCompanion::pair(Textarea::make('summary')->label(__('Summary'))->rows(4)->maxLength(3000)->infoTip(__('A short summary at the top of the review page. Search engines also show it.'))->columnSpanFull(), 'summary'),
                    ...BanglaCompanion::pair(Textarea::make('story')->label(__('Story'))->rows(10)->maxLength(20000)->infoTip(__('The full story in the customer\'s words or yours. A blank line starts a new paragraph.'))->columnSpanFull(), 'story'),
                ]),
            Section::make(__('Photos'))
                ->columnSpanFull()
                ->infoTip(__('Up to 12 photos of the machine and the factory, each with a short caption and a tag such as "Installation".'))
                ->schema([
                    Repeater::make('gallery')
                        ->hiddenLabel()
                        ->schema([
                            static::pictureUpload('path', __('Photo'), 'storefront/case-studies')
                                ->required()
                                ->columnSpanFull(),
                            TextInput::make('caption')
                                ->label(__('Caption'))
                                ->maxLength(StorefrontCaseStudy::MAX_CAPTION),
                            TextInput::make('tag')
                                ->label(__('Tag'))
                                ->maxLength(StorefrontCaseStudy::MAX_TAG),
                        ])
                        ->columns(2)
                        ->maxItems(StorefrontCaseStudy::MAX_GALLERY)
                        ->reorderable()
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['caption'] ?? null)
                        ->addActionLabel(__('Add a photo'))
                        ->defaultItems(0)
                        ->columnSpanFull(),
                ])
                ->collapsible(),
            Section::make(__('Video'))
                ->columnSpanFull()
                ->infoTip(__('One video of the customer or the machine at work: a YouTube or Google Drive link, or a video file.'))
                ->schema([
                    Select::make('video_type')
                        ->label(__('Video kind'))
                        ->options(Lang::map(StorefrontCaseStudy::VIDEO_TYPES))
                        ->placeholder(__('No video'))
                        ->native(false)
                        ->live(),
                    TextInput::make('video_title')
                        ->label(__('Video title'))
                        ->maxLength(191)
                        ->visible(fn (Get $get): bool => filled($get('video_type'))),
                    TextInput::make('video_url')
                        ->label(__('Video link'))
                        ->url()
                        ->maxLength(500)
                        ->visible(fn (Get $get): bool => in_array($get('video_type'), [StorefrontCaseStudy::VIDEO_YOUTUBE, StorefrontCaseStudy::VIDEO_DRIVE], true))
                        ->required(fn (Get $get): bool => in_array($get('video_type'), [StorefrontCaseStudy::VIDEO_YOUTUBE, StorefrontCaseStudy::VIDEO_DRIVE], true))
                        ->columnSpanFull(),
                    static::videoUpload('video_path', __('Video file'), 'storefront/case-studies', __('An MP4 or WebM file of up to 200 MB.'))
                        ->visible(fn (Get $get): bool => $get('video_type') === StorefrontCaseStudy::VIDEO_DIRECT)
                        ->required(fn (Get $get): bool => $get('video_type') === StorefrontCaseStudy::VIDEO_DIRECT)
                        ->columnSpanFull(),
                    static::pictureUpload('video_thumbnail', __('Video still picture'), 'storefront/case-studies', __('The picture shown before the video plays.'))
                        ->visible(fn (Get $get): bool => filled($get('video_type')))
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (StorefrontCaseStudy $record): array => [
                    'title' => $record->name,
                    'sub' => $record->machine_model,
                    'badge' => Lang::map(StorefrontCaseStudy::STATUSES)[$record->status] ?? $record->status,
                    'badgeColor' => $record->status === 'published' ? 'success' : 'gray',
                    'aside' => $record->rating ? '★ '.BanglaDigits::numberFormat($record->rating) : null,
                    'body' => $record->headline,
                ]),
                TextColumn::make('name')
                    ->label(__('Customer name'))
                    ->searchable(['name', 'customer_company', 'machine_model'])
                    ->sortable()
                    ->description(fn (StorefrontCaseStudy $record): ?string => collect([$record->customer_company, $record->district])->filter()->implode(' · ') ?: null),
                TextColumn::make('machine_model')
                    ->label(__('Machine model'))
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('rating')
                    ->label(__('Rating'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::numberFormat((float) $state))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(StorefrontCaseStudy::STATUSES)[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        StorefrontCaseStudy::STATUS_APPROVED => 'success',
                        StorefrontCaseStudy::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->toggleable(isToggledHiddenByDefault: true),
                static::companyColumn(),
                static::sortOrderColumn(),
            ])
            ->defaultSort('sort_order')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(Lang::map(StorefrontCaseStudy::STATUSES)),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('primary')
                    ->visible(fn (StorefrontCaseStudy $record): bool => static::canEdit($record) && $record->status !== StorefrontCaseStudy::STATUS_APPROVED)
                    ->action(fn (StorefrontCaseStudy $record) => static::moderate($record, StorefrontCaseStudy::STATUS_APPROVED)),
                Action::make('reject')
                    ->label(__('Reject'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (StorefrontCaseStudy $record): bool => static::canEdit($record) && $record->status !== StorefrontCaseStudy::STATUS_REJECTED)
                    ->action(fn (StorefrontCaseStudy $record) => static::moderate($record, StorefrontCaseStudy::STATUS_REJECTED)),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No verified reviews yet'));
    }

    public static function moderate(StorefrontCaseStudy $record, string $status): void
    {
        abort_unless(static::canEdit($record) && array_key_exists($status, StorefrontCaseStudy::STATUSES), 403);

        $record->update(['status' => $status]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontCaseStudies::route('/'),
            'trash' => TrashedStorefrontCaseStudies::route('/trash'),
            'create' => CreateStorefrontCaseStudy::route('/create'),
            'edit' => EditStorefrontCaseStudy::route('/{record}/edit'),
        ];
    }
}
