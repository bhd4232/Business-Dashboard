<?php

namespace App\Filament\Resources\Companies;

use App\Filament\Clusters\CompanyManagement;
use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Concerns\SelectableFromMediaHub;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Trade\Pages\BusinessProfile;
use App\Models\Company;
use App\Services\CompanyDeletionService;
use App\Services\DynamicColorService;
use App\Support\CompanyMedia;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\ColorEntry;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyResource extends Resource
{
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;

    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $cluster = CompanyManagement::class;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Company Profile'))
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('slug')
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                    TextInput::make('business_type')
                        ->maxLength(255),
                    TextInput::make('invoice_prefix')
                        ->required()
                        ->maxLength(20)
                        ->rule('regex:/^[A-Za-z0-9-]+$/')
                        ->unique(ignoreRecord: true)
                        ->dehydrateStateUsing(fn (?string $state): string => Str::upper(trim((string) $state))),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true),
                ])
                ->columns(2),

            Section::make(__('Branding and Contact'))
                ->columnSpanFull()
                ->schema([
                    FileUpload::make('logo')
                        ->infoTip(__('Save the company first, then upload its logo. Images are automatically compressed to WebP.'))
                        ->image()
                        ->tap(static::browserCompactImagePrecompression())
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(function (?Company $record): string {
                            if (! $record?->exists) {
                                throw ValidationException::withMessages([
                                    'logo' => 'Save the company before uploading its logo.',
                                ]);
                            }

                            return CompanyMedia::publicDirectory('company', $record);
                        })
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->disabled(fn (?Company $record): bool => ! $record?->exists || ! CompanyMedia::canResolve($record))
                        ->imageEditor()
                        ->saveUploadedFileUsing(static::optimizeCompactImageUpload())
                        ->hintAction(static::selectFromMediaHubAction())
                        ->downloadable()
                        ->openable(),
                    TextInput::make('phone')
                        ->tel()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->email()
                        ->maxLength(255),
                    Textarea::make('address')
                        ->rows(3)
                        ->columnSpanFull(),
                    TextInput::make('google_maps_url')
                        ->label(__('Google Maps link'))
                        ->url()
                        ->maxLength(500)
                        ->columnSpanFull()
                        ->infoTip(__('Go to your location on Google Maps, tap "Share" → "Copy link", and paste it here. Leave empty to fall back to an auto-generated (less precise) search link built from the address above.')),
                    ColorPicker::make('dashboard_color')
                        ->label(__('Dashboard Color'))
                        ->infoTip(__('This company\'s admin panel color (sidebar, buttons, links). Separate from any storefront branding color.'))
                        ->default('#F59E0B')
                        ->live(onBlur: true)
                        ->required(),
                    Select::make('dashboard_color_foreground')
                        ->label(__('Button text color'))
                        ->options([
                            DynamicColorService::FOREGROUND_AUTO => __('Auto — white on dark, dark on light'),
                            DynamicColorService::FOREGROUND_WHITE => __('White'),
                            DynamicColorService::FOREGROUND_DARK => __('Dark'),
                        ])
                        ->default(DynamicColorService::FOREGROUND_AUTO)
                        ->native(false)
                        ->required()
                        ->infoTip(__('The text colour used on the company-coloured buttons. Auto picks white or dark from the background brightness; White and Dark force one.')),
                ])
                ->columns(2),

            Section::make(__('Import/Export Registration'))
                ->infoTip(__('Printed as the Buyer/Applicant block on this company\'s Purchase PI/CI/Packing List documents.'))
                ->columnSpanFull()
                ->schema([
                    TextInput::make('bin_number')
                        ->label(__('BIN Number'))
                        ->maxLength(255),
                    TextInput::make('irc_number')
                        ->label(__('IRC Number'))
                        ->maxLength(255),
                    TextInput::make('tin_number')
                        ->label(__('TIN Number'))
                        ->maxLength(255),
                    TextInput::make('signatory_name')
                        ->label(__('Authorized Signatory Name'))
                        ->maxLength(255),
                    TextInput::make('signatory_title')
                        ->label(__('Signatory Title'))
                        ->placeholder(__('e.g. Proprietor, Managing Director'))
                        ->maxLength(255),
                    FileUpload::make('signature_path')
                        ->label(__('Authorized Signature / Stamp'))
                        ->infoTip(__('Save the company first, then upload. Printed on the PI/Packing List signature block.'))
                        ->image()
                        ->tap(static::browserCompactImagePrecompression())
                        ->disk(fn (): string => CompanyMedia::publicDiskName())
                        ->directory(function (?Company $record): string {
                            if (! $record?->exists) {
                                throw ValidationException::withMessages([
                                    'signature_path' => __('Save the company before uploading its signature.'),
                                ]);
                            }

                            return CompanyMedia::publicDirectory('company', $record);
                        })
                        ->fetchFileInformation(false)
                        ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
                        ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
                        ->disabled(fn (?Company $record): bool => ! $record?->exists || ! CompanyMedia::canResolve($record))
                        ->imageEditor()
                        ->saveUploadedFileUsing(static::optimizeCompactImageUpload())
                        ->hintAction(static::selectFromMediaHubAction())
                        ->downloadable()
                        ->openable(),
                ])
                ->columns(2)
                ->collapsible(),

            Section::make(__('Trade Portal'))
                ->infoTip(__('A simple phone-first portal at /trade for shop work (sales, stock, LC files). People with the "Trade Portal" permissions open it with their usual sign-in.'))
                ->columnSpanFull()
                ->schema([
                    Toggle::make('trade_portal_enabled')
                        ->label(__('Trade Portal is on for this company'))
                        ->infoTip(__('Only a Super Admin can switch it on or off.'))
                        ->disabled(fn (): bool => ! (Auth::user()?->isSuperAdmin() ?? false))
                        ->columnSpanFull(),
                    Textarea::make('registered_address')
                        ->label(__('Registered trade address'))
                        ->infoTip(__('As written on the trade licence and the import papers.'))
                        ->rows(3),
                    Textarea::make('factory_address')
                        ->label(__('Factory / letterhead address'))
                        ->infoTip(__('Printed on the letterhead and the Delivery Challan.'))
                        ->rows(3),
                    TextInput::make('challan_bin_number')
                        ->label(__('BIN for the Delivery Challan'))
                        ->infoTip(__('Leave empty when it is the same as the BIN Number above.'))
                        ->maxLength(255),
                    BusinessProfile::letterheadUpload(),
                    BusinessProfile::bankAccountsRepeater()
                        ->label(__('Bank accounts'))
                        ->hiddenLabel(false)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->collapsible()
                ->visible(fn (): bool => SchemaFacade::hasColumn('companies', 'trade_portal_enabled')),

            Section::make(__('Localization'))
                ->columnSpanFull()
                ->schema([
                    TextInput::make('currency')
                        ->default('BDT')
                        ->required()
                        ->maxLength(12)
                        ->suffix('৳')
                        ->infoTip(__('Currency code, for example BDT (Tk).')),
                    Select::make('timezone')
                        ->options([
                            'Asia/Dhaka' => 'Asia/Dhaka',
                            'UTC' => 'UTC',
                            'Asia/Dubai' => 'Asia/Dubai',
                            'Asia/Kolkata' => 'Asia/Kolkata',
                            'Asia/Shanghai' => 'Asia/Shanghai',
                            'Europe/London' => 'Europe/London',
                            'America/New_York' => 'America/New_York',
                        ])
                        ->default('Asia/Dhaka')
                        ->required()
                        ->searchable(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Company'))
                    ->icon(Heroicon::OutlinedBuildingStorefront)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->description(fn (Company $record): string => collect([$record->business_type, $record->slug])->filter()->implode(' · '))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('domain')
                    ->label(__('Storefront Domain'))
                    ->formatStateUsing(fn (?string $state): string => $state ?: '-')
                    ->description(fn (Company $record): ?string => $record->domain
                        ? ($record->domain_verified ? __('Verified') : __('Not verified'))
                        : null)
                    ->color(fn (Company $record): string => $record->domain && $record->domain_verified ? 'success' : 'gray')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('invoice_prefix')
                    ->label(__('Invoice prefix'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('currency')
                    ->label(__('Currency'))
                    ->description(fn (Company $record): string => (string) $record->timezone),
                ColorColumn::make('dashboard_color')
                    ->label(__('Color'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('domain_verified')
                    ->label(__('Domain Verified'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Verified') : __('Not verified'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('business_type')
                    ->label(__('Business type'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('timezone')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('reseller_module_enabled')
                    ->label(__('Resellers'))
                    ->boolean()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.companies.company-card')
                    ->label('')
                    ->hiddenFrom('xl')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
                ActionGroup::make([
                    EditAction::make()
                        ->visible(fn (Company $record): bool => static::canEdit($record)),
                    static::deleteAction(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::deleteBulkAction(),
                ]),
            ]);
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription(__('This permanently deletes the company, its audit metadata, and its automatic system accounts. If business records still belong to it, deletion will be blocked so no operational data is lost.'))
            ->using(fn (Company $record): bool => app(CompanyDeletionService::class)->delete($record))
            ->failureNotificationTitle(__('Company was not deleted'))
            ->failureNotificationBody('This company still owns business records. Move or delete those records first, then try again.');
    }

    public static function deleteBulkAction(): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->using(function (DeleteBulkAction $action, $records): void {
                foreach ($records as $record) {
                    if (! app(CompanyDeletionService::class)->delete($record)) {
                        $action->reportBulkProcessingFailure(
                            'company-has-records',
                            'One or more companies still own business records and were kept.',
                        );
                    }
                }
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            ImageEntry::make('logo')
                ->state(fn (Company $record): ?string => CompanyMedia::publicUrl($record->logo, $record)),
            TextEntry::make('name'),
            TextEntry::make('slug'),
            TextEntry::make('domain')
                ->label(__('Storefront Domain'))
                ->placeholder('-'),
            IconEntry::make('domain_verified')
                ->label(__('Domain Verified'))
                ->boolean(),
            TextEntry::make('business_type'),
            TextEntry::make('invoice_prefix')
                ->badge(),
            TextEntry::make('phone'),
            TextEntry::make('email'),
            TextEntry::make('address'),
            TextEntry::make('currency')
                ->badge(),
            TextEntry::make('timezone'),
            ColorEntry::make('dashboard_color')
                ->label(__('Dashboard Color')),
            TextEntry::make('dashboard_color_foreground')
                ->label(__('Button text color'))
                ->formatStateUsing(fn (?string $state): string => match ($state) {
                    DynamicColorService::FOREGROUND_WHITE => __('White'),
                    DynamicColorService::FOREGROUND_DARK => __('Dark'),
                    default => __('Auto — white on dark, dark on light'),
                }),
            IconEntry::make('is_active')
                ->boolean(),
        ]);
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('companies') && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canCreate(): bool
    {
        return SchemaFacade::hasTable('companies') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function canView($record): bool
    {
        $user = Auth::user();

        return SchemaFacade::hasTable('companies')
            && $record instanceof Company
            && (bool) ($user?->canManageSettings()
                && ($user->isSuperAdmin() || $user->canAccessCompany((int) $record->getKey())));
    }

    public static function canEdit($record): bool
    {
        return static::canView($record);
    }

    public static function canDelete($record): bool
    {
        return SchemaFacade::hasTable('companies') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->whereIn('companies.id', $user->companies()->select('companies.id'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'view' => ViewCompany::route('/{record}'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }
}
