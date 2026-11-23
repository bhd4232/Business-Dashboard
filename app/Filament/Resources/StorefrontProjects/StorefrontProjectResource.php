<?php

namespace App\Filament\Resources\StorefrontProjects;

use App\Filament\Clusters\Storefront;
use App\Filament\Concerns\ManagesWebsiteContent;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontProjects\Pages\CreateStorefrontProject;
use App\Filament\Resources\StorefrontProjects\Pages\EditStorefrontProject;
use App\Filament\Resources\StorefrontProjects\Pages\ListStorefrontProjects;
use App\Filament\Resources\StorefrontProjects\Pages\TrashedStorefrontProjects;
use App\Models\StorefrontProject;
use App\Services\CompanyContext;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Site → Website content → Projects (Noor Solar move, step 5b): the finished jobs the Next.js website shows as
 * references, served by `GET /api/v1/storefront/projects` and `/projects/{slug}`. Not the ERP's own work projects.
 */
class StorefrontProjectResource extends Resource
{
    use ManagesWebsiteContent;

    protected static ?string $model = StorefrontProject::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $cluster = Storefront::class;

    protected static ?int $navigationSort = 11;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Projects');
    }

    public static function getModelLabel(): string
    {
        return __('Project');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Projects');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Project'))
                ->columnSpanFull()
                ->infoTip(__('A finished job the website shows as a reference. Visitors see it in the Projects list and on its own page, so write only about work you really did.'))
                ->schema([
                    static::companyField(__('project')),
                    ...static::listingFields(),
                    ...BanglaCompanion::pair(
                        TextInput::make('title')
                            ->label(__('Title'))
                            ->required()
                            ->maxLength(191)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                                if ($operation === 'create' && blank($get('slug')) && filled($state)) {
                                    $set('slug', Str::of($state)->slug()->limit(120, '')->toString());
                                }
                            })
                            ->infoTip(__('The name visitors see, for example "500 kWp rooftop plant, Gazipur".'))
                            ->columnSpanFull(),
                        'title',
                    ),
                    TextInput::make('slug')
                        ->label(__('Slug'))
                        ->required()
                        ->maxLength(120)
                        ->regex('/^[A-Za-z0-9_-]+$/')
                        ->unique(table: 'storefront_projects', column: 'slug', ignoreRecord: true, modifyRuleUsing: fn ($rule, Get $get) => $rule->where('company_id', $get('company_id') ?: app(CompanyContext::class)->id()))
                        ->validationMessages([
                            'unique' => __('This is already used, possibly by an item in Trash. Use another one, or restore or permanently delete the one in Trash.'),
                            'regex' => __('Use English letters, numbers and hyphens only.'),
                        ])
                        ->infoTip(__('The address of the project page: /projects/your-slug. English letters, numbers and hyphens only. Changing it later breaks links already shared.'))
                        ->columnSpanFull(),
                    ...BanglaCompanion::pair(
                        TextInput::make('client_name')
                            ->label(__('Client'))
                            ->maxLength(191)
                            ->infoTip(__('The company or site the work was done for. Leave it empty if the client does not want to be named.'))
                            ->columnSpanFull(),
                        'client_name',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('location')
                            ->label(__('Location'))
                            ->maxLength(191)
                            ->infoTip(__('Town or district, for example "Gazipur, Bangladesh".'))
                            ->columnSpanFull(),
                        'location',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('project_type')
                            ->label(__('Project type'))
                            ->maxLength(120)
                            ->infoTip(__('The kind of site, in a few words, for example "Industrial rooftop" or "Commercial factory".'))
                            ->columnSpanFull(),
                        'project_type',
                    ),
                    ...BanglaCompanion::pair(
                        TextInput::make('capacity')
                            ->label(__('Capacity'))
                            ->maxLength(120)
                            ->infoTip(__('Typed as you want it shown, for example "500 kWp" or "350 kWp + 600 kWh".'))
                            ->columnSpanFull(),
                        'capacity',
                    ),
                    TextInput::make('completion_date')
                        ->label(__('Completed'))
                        ->maxLength(60)
                        ->infoTip(__('Typed as you want it shown, for example "2024" or "Q3 2024".')),
                    ...BanglaCompanion::pair(
                        Textarea::make('products_supplied')
                            ->label(__('Products supplied'))
                            ->rows(3)
                            ->maxLength(1000)
                            ->infoTip(__('What you supplied, for example "620W N-Type TOPCon panels (810 pcs), 30 kW inverters".'))
                            ->columnSpanFull(),
                        'products_supplied',
                    ),
                    ...BanglaCompanion::pair(
                        Textarea::make('summary')
                            ->label(__('Summary'))
                            ->rows(5)
                            ->maxLength(3000)
                            ->infoTip(__('A few sentences about the job. The website also uses it as the description that search engines show.'))
                            ->columnSpanFull(),
                        'summary',
                    ),
                    static::pictureUpload('image', __('Project photo'), 'storefront/projects', __('The main picture of the project, shown in the list and at the top of its page.'))
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(__('Title'))
                    ->searchable()
                    ->limit(60)
                    ->sortable(),
                TextColumn::make('client_name')
                    ->label(__('Client'))
                    ->searchable()
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('location')
                    ->label(__('Location'))
                    ->searchable()
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('capacity')
                    ->label(__('Capacity'))
                    ->toggleable(),
                TextColumn::make('completion_date')
                    ->label(__('Completed'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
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
            'index' => ListStorefrontProjects::route('/'),
            'trash' => TrashedStorefrontProjects::route('/trash'),
            'create' => CreateStorefrontProject::route('/create'),
            'edit' => EditStorefrontProject::route('/{record}/edit'),
        ];
    }
}
