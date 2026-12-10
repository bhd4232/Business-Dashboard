<?php

namespace App\Filament\Resources\QuickReplies;

use App\Filament\Clusters\Crm;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\QuickReplies\Pages\CreateQuickReply;
use App\Filament\Resources\QuickReplies\Pages\EditQuickReply;
use App\Filament\Resources\QuickReplies\Pages\ListQuickReplies;
use App\Filament\Resources\QuickReplies\Pages\TrashedQuickReplies;
use App\Models\QuickReply;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class QuickReplyResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = QuickReply::class;

    public static function getModelLabel(): string
    {
        return __('Quick Reply');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Quick Replies');
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookmark;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'shortcut';

    public static function getNavigationLabel(): string
    {
        return __('Quick Replies');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Quick Reply'))
                ->icon('heroicon-o-bookmark')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('shortcut')
                        ->label(__('Shortcut'))
                        ->required()
                        ->maxLength(255)
                        ->placeholder(__('delivery'))
                        ->infoTip(__('Short label shown in the Inbox insert list - not sent to the customer.')),
                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true),
                    Textarea::make('body')
                        ->label(__('Body'))
                        ->required()
                        ->rows(4)
                        ->infoTip(__('Inserted into the reply box exactly as written, ready to edit before sending.'))
                        ->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('shortcut')
                    ->label(__('Shortcut'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (QuickReply $record): ?string => filled($record->body)
                        ? Str::limit((string) $record->body, 90)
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
                    ->view('filament.quick-replies.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-quick-reply-card-cell']),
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
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No quick replies yet'))
            ->emptyStateDescription(__('Add reusable reply snippets for the Inbox.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuickReplies::route('/'),
            'trash' => TrashedQuickReplies::route('/trash'),
            'create' => CreateQuickReply::route('/create'),
            'edit' => EditQuickReply::route('/{record}/edit'),
        ];
    }
}
