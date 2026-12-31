<?php

namespace App\Filament\Resources\ChatLabels;

use App\Filament\Clusters\Crm;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Pages\WhatsAppSalesList;
use App\Filament\Resources\ChatLabels\Pages\ListChatLabels;
use App\Filament\Resources\ChatLabels\Pages\TrashedChatLabels;
use App\Filament\Support\PhoneCardColumn;
use App\Models\ChatLabel;
use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\Crm\ChatLabelService;
use App\Support\BanglaDigits;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The company's chat labels: its own ones and those taken from a phone's WhatsApp Business labels. */
class ChatLabelResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = ChatLabel::class;

    protected static ?string $slug = 'chat-labels';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 11;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('Chat label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Chat labels');
    }

    public static function getNavigationLabel(): string
    {
        return __('Chat labels');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')
                ->label(__('Label name'))
                ->required()
                ->maxLength(100)
                // The phone names its labels; renaming one is done in the WhatsApp Business app.
                ->disabled(fn (?ChatLabel $record): bool => $record?->isNamedByPhone() ?? false)
                ->infoTip(fn (?ChatLabel $record): ?string => ($record?->isNamedByPhone() ?? false)
                    ? __('This label comes from the phone, so rename it in the WhatsApp Business app.')
                    : null)
                ->rule(fn (?ChatLabel $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    // With "All companies" chosen, a new label goes to the default company (BelongsToCompany).
                    $company = $record?->company_id ?? app(CompanyContext::class)->id() ?? Company::defaultCompanyId();
                    $other = app(ChatLabelService::class)->findByName((int) $company, (string) $value);

                    if ($other && ! $other->is($record)) {
                        $fail($other->trashed()
                            ? __('A label with this name is in Trash. Restore it from there.')
                            : __('A label with this name already exists.'));
                    }
                }),
            Select::make('color')
                ->label(__('Colour'))
                ->options(fn (): array => collect(ChatLabel::COLORS)->map(fn (string $name): string => __($name))->all())
                ->default('blue')
                ->required()
                ->selectablePlaceholder(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                PhoneCardColumn::make(fn (ChatLabel $record): array => [
                    'title' => $record->name,
                    'sub' => self::sourceOf($record),
                    'badge' => self::customersOf($record),
                    'badgeColor' => ChatLabel::palette($record->color),
                ]),
                TextColumn::make('name')
                    ->label(__('Label'))
                    ->badge()
                    ->color(fn (ChatLabel $record): array => ChatLabel::palette($record->color))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('source')
                    ->label(__('Source'))
                    ->state(fn (ChatLabel $record): string => self::sourceOf($record)),
                TextColumn::make('customers')
                    ->label(__('Customers'))
                    ->state(fn (ChatLabel $record): string => self::customersOf($record)),
            ])
            ->defaultSort('name')
            ->recordActions([
                Action::make('customers')
                    ->label(__('See customers'))
                    ->icon(Heroicon::OutlinedQueueList)
                    ->button()
                    ->color('gray')
                    ->visible(fn (): bool => WhatsAppSalesList::canAccess())
                    ->url(fn (ChatLabel $record): string => WhatsAppSalesList::getUrl(['label' => 'l:'.$record->getKey()])),
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No labels yet'));
    }

    private static function sourceOf(ChatLabel $record): string
    {
        if ($record->isNamedByPhone()) {
            return __('Phone (WhatsApp Business)');
        }

        return $record->from_phone ? __('Removed on the phone') : __('ERP');
    }

    private static function customersOf(ChatLabel $record): string
    {
        return __(':count customers', ['count' => BanglaDigits::number(app(ChatLabelService::class)->customerCount($record))]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListChatLabels::route('/'),
            'trash' => TrashedChatLabels::route('/trash'),
        ];
    }
}
