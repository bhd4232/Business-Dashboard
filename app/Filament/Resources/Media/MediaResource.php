<?php

namespace App\Filament\Resources\Media;

use App\Filament\Clusters\Settings;
use App\Filament\Concerns\OptimizesUploadedImages;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Models\Media;
use App\Services\CompanyContext;
use App\Support\CompanyMedia;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * The Media Hub: every image a company has uploaded, in one place — used
 * directly for add/delete, and browsed from any image field's "Select From
 * Media" action (see App\Filament\Concerns\SelectableFromMediaHub).
 *
 * Images-only for now, matching the owner's scoping decision. Deliberately
 * has no create/edit form — uploading is a header action (any number of
 * files at once) and deleting is a row/bulk action; there is nothing else
 * on a Media row worth a full edit page yet.
 */
class MediaResource extends Resource
{
    use OptimizesUploadedImages;

    protected static ?string $model = Media::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $cluster = Settings::class;

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'original_filename';

    public static function getNavigationLabel(): string
    {
        return __('Media Hub');
    }

    public static function getModelLabel(): string
    {
        return __('Image');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Media Hub');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->contentGrid(['sm' => 2, 'md' => 3, 'lg' => 4, 'xl' => 5])
            ->columns([
                Stack::make([
                    ViewColumn::make('original_filename')
                        ->view('filament.media.card')
                        ->label(__('File'))
                        ->searchable(),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                DeleteAction::make()
                    ->modalDescription(__('This permanently deletes the image file. It will no longer display anywhere it is already in use.'))
                    ->using(function (Media $record): void {
                        $record->deleteFile();
                        $record->delete();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->modalDescription(__('This permanently deletes the image files. They will no longer display anywhere they are already in use.'))
                        ->using(function (Collection $records): void {
                            $records->each(function (Media $record): void {
                                $record->deleteFile();
                                $record->delete();
                            });
                        }),
                ])
                    ->dropdownPlacement('bottom-end')
                    ->dropdownOffset(80),
            ])
            ->emptyStateHeading(__('No images yet'))
            ->emptyStateDescription(__('Upload images to reuse them in any image field.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMedia::route('/'),
        ];
    }

    public static function uploadAction(): Action
    {
        return Action::make('upload')
            ->label(__('Upload Images'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->extraAttributes(['data-header-pinned' => true])
            ->modalHeading(__('Upload Images'))
            ->modalSubmitActionLabel(__('Upload'))
            ->disabled(fn (): bool => ! app(CompanyContext::class)->hasCompany())
            ->schema([
                FileUpload::make('files')
                    ->label(__('Images'))
                    ->image()
                    ->multiple()
                    ->reorderable(false)
                    ->maxFiles(20)
                    ->maxSize(2048)
                    ->tap(static::browserImagePrecompression())
                    ->disk(fn (): string => CompanyMedia::publicDiskName())
                    ->directory(fn (): string => CompanyMedia::publicDirectory('media-hub'))
                    ->saveUploadedFileUsing(static::optimizeImageUpload())
                    ->required()
                    ->infoTip(__('Automatically compressed to WebP. Each of these becomes visible on any image field via "Select From Media".')),
            ])
            ->action(function (array $data): void {
                Notification::make()
                    ->title(count($data['files'] ?? []).' image(s) added to the Media Hub')
                    ->success()
                    ->send();
            });
    }
}
