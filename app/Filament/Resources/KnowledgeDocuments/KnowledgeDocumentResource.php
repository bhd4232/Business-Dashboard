<?php

namespace App\Filament\Resources\KnowledgeDocuments;

use App\Filament\Clusters\Crm;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\KnowledgeDocuments\Pages\CreateKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\EditKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\ListKnowledgeDocuments;
use App\Filament\Resources\KnowledgeDocuments\Pages\TrashedKnowledgeDocuments;
use App\Models\KnowledgeDocument;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The company's own documents for the sales agent (16_AI_INBOX_CONTROL_PLANE_PLAN.md §4.6).
 * What is written here is sent to customers as written, so only people who
 * can reply and manage the CRM can change it (same rule as Broadcasts).
 */
class KnowledgeDocumentResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = KnowledgeDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Knowledge base');
    }

    public static function getModelLabel(): string
    {
        return __('knowledge document');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Knowledge base');
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('crm.manage') ?? false;
    }

    /** Delete, Restore and Delete permanently need their own permission (owner decision 2026-11-07). */
    public static function canDelete(Model $record): bool
    {
        return Auth::user()?->canDeleteContentRecords() ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return Auth::user()?->canDeleteContentRecords() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Document'))
                ->icon('heroicon-o-book-open')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()->schema([
                    TextInput::make('title')
                        ->label(__('Title'))
                        ->required()
                        ->maxLength(255),
                    Textarea::make('content')
                        ->label(__('Content'))
                        ->required()
                        ->rows(16)
                        ->maxLength(KnowledgeDocument::MAX_CONTENT)
                        ->infoTip(__('Write one topic under each heading (a line starting with #). The AI picks a short passage of up to about 700 characters and it is sent to the customer exactly as written, so put full sentences with the real numbers here.'))
                        ->hintAction(static::importAction()),
                    Hidden::make('source_file'),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->infoTip(__('Only active documents are used by the AI.'))
                        ->default(true),
                ])->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    protected static function importAction(): Action
    {
        return Action::make('importFile')
            ->label(__('Import file'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading(__('Import file'))
            ->modalDescription(__('Upload a .md or .txt file. Its text replaces the content above.'))
            ->schema([
                FileUpload::make('file')
                    ->label(__('File'))
                    ->infoTip(__('Only the text of the file is read. Up to 200 KB.'))
                    ->storeFiles(false)
                    ->maxSize(200)
                    ->required(),
            ])
            ->action(function (array $data, Set $set, Get $get): void {
                $file = $data['file'] ?? null;
                if (! $file instanceof TemporaryUploadedFile) {
                    return;
                }
                $text = trim((string) $file->get());
                $set('content', Str::limit($text, KnowledgeDocument::MAX_CONTENT, ''));
                $set('source_file', Str::limit($file->getClientOriginalName(), 255, ''));
                if (blank($get('title'))) {
                    $set('title', Str::limit(
                        preg_match('/^\s{0,3}#\s+(.+)$/mu', $text, $heading) ? trim($heading[1]) : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                        255,
                        '',
                    ));
                }
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(__('Title'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (KnowledgeDocument $record): ?string => filled($record->source_file)
                        ? __('File').': '.$record->source_file
                        : null),

                TextColumn::make('is_active')
                    ->label(__('Active'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->since()
                    ->sortable(),

                ViewColumn::make('phone_card')
                    ->view('filament.knowledge-documents.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-knowledge-card-cell']),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
            ])
            ->emptyStateHeading(__('No knowledge documents yet'))
            ->emptyStateDescription(__('Add a document the AI can answer from.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKnowledgeDocuments::route('/'),
            'trash' => TrashedKnowledgeDocuments::route('/trash'),
            'create' => CreateKnowledgeDocument::route('/create'),
            'edit' => EditKnowledgeDocument::route('/{record}/edit'),
        ];
    }
}
