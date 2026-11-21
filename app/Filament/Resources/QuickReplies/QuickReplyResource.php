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
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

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

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Quick Reply'))->columnSpanFull()->schema([
                TextInput::make('shortcut')
                    ->required()
                    ->maxLength(255)
                    ->placeholder(__('delivery'))
                    ->infoTip(__('Short label shown in the Inbox insert list - not sent to the customer.')),
                Textarea::make('body')
                    ->required()
                    ->rows(3)
                    ->infoTip(__('Inserted into the reply box exactly as written, ready to edit before sending.')),
                Toggle::make('is_active')
                    ->label(__('Active'))
                    ->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('shortcut')->searchable()->limit(40),
            TextColumn::make('body')->placeholder('-')->limit(60),
            IconColumn::make('is_active')->label(__('Active'))->boolean(),
            TextColumn::make('updated_at')->dateTime()->sortable(),
        ]);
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
