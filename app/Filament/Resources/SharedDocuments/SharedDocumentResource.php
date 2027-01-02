<?php

namespace App\Filament\Resources\SharedDocuments;

use App\Filament\Clusters\Settings;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\SharedDocuments\Pages\CreateSharedDocument;
use App\Filament\Resources\SharedDocuments\Pages\EditSharedDocument;
use App\Filament\Resources\SharedDocuments\Pages\ListSharedDocuments;
use App\Filament\Resources\SharedDocuments\Pages\TrashedSharedDocuments;
use App\Models\SharedDocument;
use App\Services\CompanyStorageService;
use App\Support\CompanyMedia;
use App\Support\ImsPanelLinks;
use App\Support\PdfPrint;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Upload a PDF and send its link (owner 2027-01-02): the link never changes,
 * also when a new file is uploaded. Who may open this is the Gate's answer
 * (`settings.manage`, AppServiceProvider).
 */
class SharedDocumentResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = SharedDocument::class;

    protected static ?string $cluster = Settings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?int $navigationSort = 8;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Shared documents');
    }

    public static function getModelLabel(): string
    {
        return __('shared document');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Shared documents');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Document'))
                ->icon('heroicon-o-document-text')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->schema([
                    TextInput::make('share_link')
                        ->label(__('Link'))
                        ->formatStateUsing(fn (?SharedDocument $record): ?string => $record?->shareUrl())
                        ->readOnly()
                        ->dehydrated(false)
                        ->copyable(copyMessage: __('Link copied'))
                        ->infoTip(__('Anyone who has this link can open the file, without signing in.'))
                        ->visible(fn (?SharedDocument $record): bool => $record !== null),
                    TextInput::make('title')->label(__('Title'))->required()->maxLength(255),
                    FileUpload::make('file_path')
                        ->label(__('PDF file'))
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(12288)
                        ->disk(fn (): string => app(CompanyStorageService::class)->privateDiskName())
                        ->directory(fn (?SharedDocument $record): string => app(CompanyStorageService::class)->privateDirectory(CompanyMedia::require($record), 'shared-documents'))
                        ->visibility('private')
                        ->previewable(false)
                        ->openable(false)
                        ->storeFileNamesIn('original_name')
                        ->required()
                        ->infoTip(__('PDF only, up to 12 MB. To change the document, upload the new file here: the link stays the same.')),
                    Toggle::make('is_active')
                        ->label(__('Link works'))
                        ->default(true)
                        ->infoTip(__('Turn this off to stop the link without deleting anything. Turning it on again brings the same link back.')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('Title'))
                    ->searchable(['title', 'original_name'])
                    ->sortable()
                    ->description(fn (SharedDocument $record): ?string => $record->original_name)
                    ->wrap(),
                TextColumn::make('link')
                    ->label(__('Link'))
                    ->state(fn (SharedDocument $record): string => $record->shareUrl())
                    ->limit(40)
                    ->icon(Heroicon::OutlinedClipboard)
                    ->copyable()
                    ->copyMessage(__('Link copied')),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->state(fn (SharedDocument $record): string => $record->is_active ? __('Working') : __('Off'))
                    ->color(fn (SharedDocument $record): string => $record->is_active ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label(__('Updated'))->dateTime()->sortable(),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(__('Open file'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->url(fn (SharedDocument $record): string => $record->shareUrl())
                    ->openUrlInNewTab()
                    ->visible(fn (SharedDocument $record): bool => $record->is_active),
                static::printAction(),
                EditAction::make(),
            ]);
    }

    /** Prints the file itself, so it also works while the public link is off. */
    public static function printAction(): Action
    {
        return PdfPrint::action(fn (SharedDocument $record): string => ImsPanelLinks::route('shared-documents.file', ['document' => $record->getKey()]));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSharedDocuments::route('/'),
            'trash' => TrashedSharedDocuments::route('/trash'),
            'create' => CreateSharedDocument::route('/create'),
            'edit' => EditSharedDocument::route('/{record}/edit'),
        ];
    }
}
