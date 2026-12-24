<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Models\Conversation;
use App\Services\Crm\ChatSalesListService;
use App\Support\CsvSafe;
use App\Support\InfoTip;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Who to call, worked out from the WhatsApp chats: waiting for a reply, never ordered, old buyers, who asked about
 * something (ChatSalesListService). Read-only towards WhatsApp; only "contacted" is saved.
 */
class WhatsAppSalesList extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $slug = 'whatsapp-sales-list';

    protected string $view = 'filament.pages.whats-app-sales-list';

    public static function getNavigationLabel(): string
    {
        return __('WhatsApp sales list');
    }

    public function getTitle(): string
    {
        return __('WhatsApp sales list');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('WhatsApp sales list'),
            __('One row for each customer number that has chatted on WhatsApp, from all WhatsApp channels. Nothing is sent from this page. "Waiting for our reply" means the last message is the customer\'s. Cancelled, returned and refunded orders do not count. A person marked as contacted comes back when they write again. Opted-out customers and chats without a phone number are left out. The CSV has the numbers with the country code, ready for a Custom Audience in Meta Ads (only if you may use them for advertising); upload it as downloaded, because saving it again in Excel can change the numbers.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-sales-list-page'];
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('crm.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    /** Marking people and downloading the numbers. */
    public function canManage(): bool
    {
        return auth()->user()?->hasPermission('crm.manage') ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadCsv')
                ->label(__('Download CSV'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (): bool => $this->canManage())
                ->action(fn (): StreamedResponse => $this->downloadCsv()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(ChatSalesListService::class)->query()->with('customer'))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('people.last_at'))
            ->stackedOnMobile()
            ->emptyStateHeading(__('Nobody matches these filters.'))
            ->columns([
                TextColumn::make('contact_name')
                    ->label(__('Customer'))
                    ->state(fn (Conversation $record): string => $this->name($record))
                    // With no name the number is already the title, so it is not repeated under it.
                    ->description(fn (Conversation $record): ?string => $this->name($record) === '+'.$this->number($record) ? null : '+'.$this->number($record))
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(fn (Builder $query): Builder => $query
                            ->where('conversations.contact_name', 'like', "%{$search}%")
                            ->orWhere('conversations.contact_phone', 'like', "%{$search}%")
                            ->orWhereHas('customer', fn (Builder $customer): Builder => $customer->where('name', 'like', "%{$search}%")))),

                TextColumn::make('last_direction')
                    ->label(__('Reply status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'incoming' ? __('Waiting for our reply') : __('We wrote last'))
                    ->color(fn (?string $state): string => $state === 'incoming' ? 'warning' : 'gray')
                    ->placeholder('—'),

                TextColumn::make('last_at')
                    ->label(__('Last message'))
                    ->dateTime()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('people.last_at', $direction)),

                TextColumn::make('orders_count')
                    ->label(__('Orders'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('people.orders_count', $direction)),

                TextColumn::make('last_order_at')
                    ->label(__('Last order'))
                    ->date()
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('people.last_order_at', $direction)),

                TextColumn::make('contacted_at')
                    ->label(__('Contacted'))
                    ->dateTime()
                    ->placeholder('—'),
            ])
            ->filters([
                Filter::make('list')
                    ->schema([
                        Select::make('segment')
                            ->label(__('List'))
                            ->options(collect(ChatSalesListService::SEGMENTS)->map(fn (string $label): string => __($label))->all())
                            ->placeholder(__('Everyone'))
                            ->live(),
                        Select::make('days')
                            ->label(__('No order for'))
                            ->options(self::dayOptions(ChatSalesListService::OLD_BUYER_DAYS))
                            ->default(ChatSalesListService::DEFAULT_OLD_BUYER_DAYS)
                            ->selectablePlaceholder(false)
                            ->visible(fn (Get $get): bool => $get('segment') === 'old_buyers'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => app(ChatSalesListService::class)->segment(
                        $query,
                        $data['segment'] ?? null,
                        (int) ($data['days'] ?? ChatSalesListService::DEFAULT_OLD_BUYER_DAYS),
                    )),
                Filter::make('recent')
                    ->schema([
                        Select::make('days')
                            ->label(__('Last message within'))
                            ->options(self::dayOptions(ChatSalesListService::RECENT_DAYS))
                            ->placeholder(__('Any time')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['days'] ?? null, fn (Builder $query, $days): Builder => $query
                            ->where('people.last_at', '>=', now()->subDays((int) $days)))),
                Filter::make('asked')
                    ->schema([
                        TextInput::make('words')
                            ->label(__('Their messages mention'))
                            ->live(debounce: 700)
                            ->maxLength(100),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['words'] ?? null)
                        ? app(ChatSalesListService::class)->mentioning($query, trim((string) $data['words']))
                        : $query),
                Filter::make('hide_contacted')
                    ->label(__('Hide people already contacted'))
                    ->toggle()
                    ->default()
                    ->query(fn (Builder $query): Builder => app(ChatSalesListService::class)->notYetContacted($query)),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'xl' => 4])
            ->deferFilters(false)
            ->recordActions([
                Action::make('chat')
                    ->label(__('Open inbox'))
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->button()->color('gray')->outlined()
                    ->url(fn (Conversation $record): string => Inbox::getUrl(['conversation' => $record->getKey(), 'status' => 'all'])),
                Action::make('call')
                    ->label(__('Call'))
                    ->icon(Heroicon::OutlinedPhone)
                    ->button()->color('gray')->outlined()
                    ->url(fn (Conversation $record): string => 'tel:+'.$this->number($record)),
                Action::make('whatsapp')
                    ->label(__('WhatsApp'))
                    ->icon(Heroicon::OutlinedChatBubbleOvalLeftEllipsis)
                    ->button()->color('gray')->outlined()
                    ->url(fn (Conversation $record): string => 'https://wa.me/'.$this->number($record), shouldOpenInNewTab: true),
                Action::make('markContacted')
                    ->label(__('Mark contacted'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->button()
                    ->visible(fn (Conversation $record): bool => $this->canManage() && ! $this->wasContacted($record))
                    ->action(function (Conversation $record): void {
                        abort_unless($this->canManage(), 403);
                        app(ChatSalesListService::class)->markContacted($record, auth()->user());
                        Notification::make()->title(__('Marked as contacted.'))->success()->send();
                    }),
                Action::make('undoContacted')
                    ->label(__('Undo contacted'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->button()->color('gray')
                    ->visible(fn (Conversation $record): bool => $this->canManage() && $this->wasContacted($record))
                    ->action(function (Conversation $record): void {
                        abort_unless($this->canManage(), 403);
                        app(ChatSalesListService::class)->unmarkContacted($record);
                    }),
            ]);
    }

    /** The rows the table currently shows (search, filters and sort applied), as CSV. */
    public function downloadCsv(): StreamedResponse
    {
        abort_unless($this->canManage(), 403);

        $rows = $this->getFilteredSortedTableQuery()
            ->leftJoin('customers as named', fn (JoinClause $join) => $join
                ->on('named.id', '=', 'conversations.customer_id')
                ->whereNull('named.deleted_at'))
            ->addSelect('named.name as customer_name')
            ->toBase();
        $service = app(ChatSalesListService::class);

        return response()->streamDownload(function () use ($rows, $service): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            // English headings: Meta Ads maps a column called "phone" by itself.
            // No escape character: a name typed by a stranger can then never break out of its cell.
            fputcsv($out, ['name', 'phone', 'last_message', 'waiting_for_reply', 'orders', 'last_order', 'contacted'], escape: '');

            foreach ($rows->cursor() as $row) {
                fputcsv($out, CsvSafe::row([
                    $row->customer_name ?: $row->contact_name,
                    $service->dialable((string) $row->contact_phone),
                    substr((string) $row->last_at, 0, 10),
                    $row->last_direction === 'incoming' ? 'yes' : 'no',
                    (int) $row->orders_count,
                    substr((string) $row->last_order_at, 0, 10),
                    substr((string) $row->contacted_at, 0, 10),
                ]), escape: '');
            }

            fclose($out);
        }, 'whatsapp-sales-list-'.LocalTime::today().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The linked customer's name, else the chat's name, else its number. */
    protected function name(Conversation $record): string
    {
        return $record->customer?->name ?: $record->inboxDisplayName();
    }

    /** The number with the country code, digits only. */
    protected function number(Conversation $record): string
    {
        return app(ChatSalesListService::class)->dialable((string) $record->contact_phone);
    }

    protected function wasContacted(Conversation $record): bool
    {
        return $record->contacted_at !== null && $record->wrote_since_contact === null;
    }

    /**
     * @param  list<int>  $days
     * @return array<int, string>
     */
    private static function dayOptions(array $days): array
    {
        return collect($days)->mapWithKeys(fn (int $count): array => [$count => __(':days days', ['days' => $count])])->all();
    }
}
