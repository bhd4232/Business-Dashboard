<?php

namespace App\Filament\Resources\StorefrontPages;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Forms\DescriptionEditor;
use App\Filament\Resources\StorefrontPages\Pages\CreateStorefrontPage;
use App\Filament\Resources\StorefrontPages\Pages\EditStorefrontPage;
use App\Filament\Resources\StorefrontPages\Pages\ListStorefrontPages;
use App\Filament\Resources\StorefrontPages\Pages\TrashedStorefrontPages;
use App\Models\StorefrontPage;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\BanglaDigits;
use App\Support\CompanyMedia;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StorefrontPageResource extends Resource
{
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;
    use TrashFollowsDelete;

    protected static ?string $model = StorefrontPage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Pages');
    }

    public static function getModelLabel(): string
    {
        return __('Storefront page');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Storefront Pages');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Page'))
                ->icon('heroicon-o-document-text')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('Create public storefront pages such as About, Return Policy, Privacy Policy, and Terms.'))
                ->schema([
                    Select::make('company_id')
                        ->label(__('Company'))
                        ->relationship('company', 'name', modifyQueryUsing: fn ($query) => CompanyMedia::constrainCompanyQuery($query))
                        ->rule(CompanyMedia::companyAccessRule())
                        ->required(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->visible(fn (): bool => app(CompanyContext::class)->isAllCompanies())
                        ->infoTip(__('Select the company that will own this page.'))
                        ->searchable()
                        ->preload()
                        ->live(),
                    Select::make('storefront_setting_id')
                        ->label(__('Show on'))
                        ->options(fn (Get $get, ?StorefrontPage $record): array => StorefrontSetting::siteChoicesFor(
                            (int) ($get('company_id') ?? $record?->company_id ?? app(CompanyContext::class)->id()) ?: null,
                        ))
                        ->rule(fn (Get $get, ?StorefrontPage $record) => Rule::exists('storefront_settings', 'id')
                            ->where('company_id', (int) ($get('company_id') ?? $record?->company_id ?? app(CompanyContext::class)->id())))
                        ->placeholder(__('All sites'))
                        ->infoTip(__('Leave on "All sites" to show it on both the Blade storefront and the Next.js site, or pick one site to keep it off the other.')),
                    Toggle::make('is_published')
                        ->label(__('Published'))
                        ->default(false)
                        ->infoTip(__('Unpublished pages return a 404 publicly.')),
                    ...BanglaCompanion::pair(
                        TextInput::make('title')
                            ->label(__('Title'))
                            ->required()
                            ->maxLength(255),
                        'title',
                    ),
                    TextInput::make('slug')
                        ->label(__('Slug'))
                        ->required()
                        ->maxLength(120)
                        ->alphaDash()
                        ->unique(table: 'storefront_pages', column: 'slug', ignoreRecord: true, modifyRuleUsing: fn ($rule, $get) => $rule->where('company_id', $get('company_id')))
                        ->validationMessages(['unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.')])
                        ->infoTip(__('Used in the public URL: /pages/your-slug')),
                    ...BanglaCompanion::pair(
                        Textarea::make('excerpt')
                            ->label(__('Excerpt'))
                            ->rows(2)
                            ->maxLength(500)
                            ->infoTip(__('Short subtitle shown under the page title.'))
                            ->columnSpanFull(),
                        'excerpt',
                    ),
                    TextInput::make('sort_order')
                        ->label(__('Sort order'))
                        ->numeric()
                        ->default(0)
                        ->minValue(0),
                ])
                ->columns(['default' => 1, 'md' => 2]),

            Section::make(__('Cover image'))
                ->icon('heroicon-o-photo')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    FileUpload::make('cover_image')
                        ->label(__('Cover image'))
                        ->infoTip(__('Wide banner shown at the top of the page. Automatically compressed to WebP on upload.'))
                        ->image()
                        ->maxSize(2048)
                        ->tap(static::browserImagePrecompression())
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(fn (Get $get, ?StorefrontPage $record): string => CompanyMedia::publicDirectory('storefront/pages', $record, $get('company_id')))
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->disabled(fn (Get $get, ?StorefrontPage $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
                        ->imageEditor()
                        ->saveUploadedFileUsing(static::optimizeImageUpload())
                        ->hintAction(static::selectFromMediaHubAction()),
                ]),

            Section::make(__('Content'))
                ->icon('heroicon-o-document-text')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    ...DescriptionEditor::pair(
                        RichEditor::make('content')
                            ->hiddenLabel()
                            ->required()
                            ->columnSpanFull(),
                        'content',
                    ),
                ]),

            Section::make(__('SEO'))
                ->icon('heroicon-o-magnifying-glass')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    ...BanglaCompanion::pair(
                        TextInput::make('meta_title')
                            ->label(__('Meta title'))
                            ->maxLength(70),
                        'meta_title',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('meta_description')
                            ->label(__('Meta description'))
                            ->rows(3)
                            ->maxLength(160)
                            ->columnSpanFull(),
                        'meta_description',
                    ),
                ])
                ->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['company', 'storefrontSetting']))
            ->columns([
                ViewColumn::make('cover')
                    ->view('filament.storefront-pages.table-cover')
                    ->label(__('Image')),

                TextColumn::make('title')
                    ->label(__('Page'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (StorefrontPage $record): ?string => $record->excerpt
                        ? Str::limit((string) $record->excerpt, 90)
                        : null),

                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('show_on')
                    ->label(__('Site'))
                    ->badge()
                    ->state(fn (StorefrontPage $record): string => $record->storefrontSetting?->siteTypeLabel() ?? __('All sites'))
                    ->description(fn (StorefrontPage $record): ?string => $record->company?->name)
                    ->color(fn (StorefrontPage $record): string => match (true) {
                        $record->storefront_setting_id === null => 'gray',
                        (bool) $record->storefrontSetting?->isNextjs() => 'success',
                        default => 'info',
                    }),
                TextColumn::make('is_published')
                    ->label(__('Published'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Published') : __('Draft'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('sort_order')
                    ->label(__('Sort order'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::numberFormat((float) $state))
                    ->sortable(),

                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.storefront-pages.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-page-card-cell']),
            ])
            ->filters([
                TernaryFilter::make('is_published')
                    ->label(__('Published'))
                    ->trueLabel(__('Published'))
                    ->falseLabel(__('Draft')),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No storefront pages yet'))
            ->emptyStateDescription(__('Create About, Return Policy, Privacy Policy and other public pages.'));
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('storefront_pages') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canCreate(): bool
    {
        return SchemaFacade::hasTable('storefront_pages') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canEdit($record): bool
    {
        return SchemaFacade::hasTable('storefront_pages') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canDelete($record): bool
    {
        return SchemaFacade::hasTable('storefront_pages') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function canDeleteAny(): bool
    {
        return SchemaFacade::hasTable('storefront_pages') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStorefrontPages::route('/'),
            'trash' => TrashedStorefrontPages::route('/trash'),
            'create' => CreateStorefrontPage::route('/create'),
            'edit' => EditStorefrontPage::route('/{record}/edit'),
        ];
    }
}
