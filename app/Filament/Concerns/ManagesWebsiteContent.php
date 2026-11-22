<?php

namespace App\Filament\Concerns;

use App\Services\CompanyContext;
use App\Support\CompanyMedia;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * What the screens of the website's content lists share (testimonials, FAQ, figures, certificates, partners, projects,
 * blog posts; Noor Solar move, step 5): who may open, change and delete them, the company field of an "all companies"
 * view, the Active switch and sort order, the picture upload, and the sidebar group (Site → Website content).
 *
 * The same people as the other Site screens (hero slides, pages): whoever manages settings opens, adds and edits; only
 * a Super Admin deletes, restores and deletes permanently. The Trash of the resource follows the delete rule.
 */
trait ManagesWebsiteContent
{
    use InWebsiteContentMenu;
    use OptimizesUploadedImages;
    use SelectableFromMediaHub;
    use TrashFollowsDelete;

    public static function canViewAny(): bool
    {
        return static::tableExists() && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canCreate(): bool
    {
        return static::tableExists() && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canEdit($record): bool
    {
        return static::tableExists() && (Auth::user()?->canManageSettings() ?? false);
    }

    public static function canDelete($record): bool
    {
        return static::tableExists() && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function canDeleteAny(): bool
    {
        return static::tableExists() && (Auth::user()?->isSuperAdmin() ?? false);
    }

    protected static function tableExists(): bool
    {
        /** @var class-string<Model> $model */
        $model = static::getModel();

        return Schema::hasTable((new $model)->getTable());
    }

    /** The company that owns the record: only asked for in the "all companies" view; otherwise it is the chosen company. */
    protected static function companyField(string $what): Select
    {
        return Select::make('company_id')
            ->relationship('company', 'name', modifyQueryUsing: fn ($query) => CompanyMedia::constrainCompanyQuery($query))
            ->rule(CompanyMedia::companyAccessRule())
            ->required(fn (): bool => app(CompanyContext::class)->isAllCompanies())
            ->visible(fn (): bool => app(CompanyContext::class)->isAllCompanies())
            ->infoTip(__('Select the company that will own this :what.', ['what' => $what]))
            ->searchable()
            ->preload()
            ->live();
    }

    /** The Active switch and the sort order every list has. @return list<Toggle|TextInput> */
    protected static function listingFields(): array
    {
        return [
            Toggle::make('is_active')
                ->label(__('Active'))
                ->default(true)
                ->infoTip(__('Turn off to keep it off the website without deleting it.')),
            TextInput::make('sort_order')
                ->label(__('Sort order'))
                ->numeric()
                ->default(0)
                ->minValue(0)
                ->infoTip(__('The website lists the lowest number first.')),
        ];
    }

    /** A picture on the company's public disk, compressed to WebP on upload. */
    protected static function pictureUpload(string $name, string $label, string $area, ?string $tip = null): FileUpload
    {
        $field = FileUpload::make($name)
            ->label($label)
            ->image()
            ->maxSize(2048)
            ->tap(static::browserImagePrecompression())
            ->saveUploadedFileUsing(static::optimizeImageUpload())
            ->disk(fn (): string => CompanyMedia::publicDiskName())
            ->directory(fn (Get $get, ?Model $record): string => CompanyMedia::publicDirectory($area, $record, $get('company_id')))
            ->fetchFileInformation(false)
            ->getUploadedFileUsing(CompanyMedia::publicFileMetadataCallback())
            ->getOpenableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->getDownloadableFileUrlUsing(CompanyMedia::publicFileUrlCallback())
            ->disabled(fn (Get $get, ?Model $record): bool => ! CompanyMedia::canResolve($record, $get('company_id')))
            ->imageEditor()
            ->downloadable()
            ->openable()
            ->hintAction(static::selectFromMediaHubAction());

        return $tip === null ? $field : $field->infoTip($tip);
    }

    protected static function activeColumn(): IconColumn
    {
        return IconColumn::make('is_active')
            ->label(__('Active'))
            ->boolean()
            ->sortable();
    }

    protected static function sortOrderColumn(): TextColumn
    {
        return TextColumn::make('sort_order')
            ->label(__('Sort order'))
            ->sortable();
    }

    protected static function companyColumn(): TextColumn
    {
        return TextColumn::make('company.name')
            ->label(__('Company'))
            ->searchable()
            ->sortable()
            ->toggleable(isToggledHiddenByDefault: true);
    }
}
