<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Filament\Support\ChatLabelActions;
use App\Models\ChatLabel;
use App\Models\Conversation;
use App\Services\Crm\ChatLabelService;
use App\Services\Crm\ChatSalesListService;
use App\Support\BanglaDigits;
use App\Support\CsvSafe;
use App\Support\InfoTip;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Resources\Concerns\HasTabs;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Who to call, worked out from the WhatsApp chats: waiting for a reply, never ordered, old buyers, who asked about
 * something (ChatSalesListService). Read-only towards WhatsApp; only "contacted" is saved.
 */
class WhatsAppSalesList extends Page implements HasTable
{
    use HasTabs;
    use InteractsWithTable;

    private const TABS = ['all', 'waiting', 'no_order', 'old_buyers', 'contacted'];

    /** @var array<string, array<string, int>> the tab numbers read in this request, by the filters they were read with */
    private array $counts = [];

    /** @var array<int, list<array{key:string, name:string, color:string, source:string}>> labels read in this request */
    private array $chips = [];

    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $slug = 'whatsapp-sales-list';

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

        $this->loadDefaultActiveTab();

        // "See customers" on the Chat labels page opens the list filtered by that label.
        $label = (string) request()->query('label', '');

        if ($label !== '') {
            $this->tableFilters = ['label' => ['values' => [$label]]];
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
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
                ->color('gray')
                ->visible(fn (): bool => $this->canManage())
                ->action(fn (): StreamedResponse => $this->downloadCsv()),
        ];
    }

    /** The lists of the segment filter, now tabs, and the people already contacted. */
    public function getTabs(): array
    {
        $labels = [
            'all' => __('All'),
            'waiting' => __(ChatSalesListService::SEGMENTS['waiting']),
            'no_order' => __(ChatSalesListService::SEGMENTS['no_order']),
            'old_buyers' => __(ChatSalesListService::SEGMENTS['old_buyers']),
            'contacted' => __('Contacted'),
        ];

        return collect($labels)->map(fn (string $label, string $tab): Tab => Tab::make($label)
            ->badge(fn (): ?string => $this->tabCount($tab))
            ->badgeColor($tab === 'waiting' ? 'warning' : 'gray'))
            ->all();
    }

    /**
     * A tab's number. It is asked for when the tabs are drawn, not when they are made, so a filter removed in this
     * request already counts; the numbers are read once for each state of the filters.
     */
    private function tabCount(string $tab): ?string
    {
        $days = $this->oldBuyerDays();
        $all = $this->includesContacted();
        $counts = $this->counts[$days.':'.(int) $all] ??= app(ChatSalesListService::class)->counts($days, $all);

        return $counts[$tab] > 0 ? BanglaDigits::number($counts[$tab]) : null;
    }

    /** The open tab; anything else in the address bar is the whole list. */
    public function openView(): string
    {
        return in_array($this->activeTab, self::TABS, true) ? $this->activeTab : 'all';
    }

    public function includesContacted(): bool
    {
        return (bool) ($this->tableFilters['include_contacted']['isActive'] ?? false);
    }

    protected function oldBuyerDays(): int
    {
        $days = (int) ($this->tableFilters['old']['days'] ?? 0);

        return in_array($days, ChatSalesListService::OLD_BUYER_DAYS, true) ? $days : ChatSalesListService::DEFAULT_OLD_BUYER_DAYS;
    }

    private function onOpenTab(Builder $query): Builder
    {
        $service = app(ChatSalesListService::class);
        $view = $this->openView();

        if ($view === 'contacted') {
            return $service->contacted($query);
        }

        $query = $service->segment($query, $view === 'all' ? null : $view, $this->oldBuyerDays());

        return $this->includesContacted() ? $query : $service->notYetContacted($query);
    }

    /** The tab counts are read again after a mark changes. */
    private function recount(): void
    {
        $this->counts = [];
    }

    /** @return list<array{key:string, name:string, color:string, source:string}> */
    public function chipsFor(Conversation $record): array
    {
        if (! array_key_exists($record->getKey(), $this->chips)) {
            // Read once for the whole page of rows.
            $this->chips += app(ChatLabelService::class)->chips(collect($this->getTableRecords()->all())->push($record));
        }

        return $this->chips[$record->getKey()] ?? [];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(ChatSalesListService::class)->query()->with('customer'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $this->onOpenTab($query))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('people.last_at'))
            ->emptyStateIcon(Heroicon::OutlinedChatBubbleLeftRight)
            ->emptyStateHeading(fn (): string => $this->openView() === 'contacted'
                ? __('Nobody is marked as contacted.')
                : __('Nobody matches these filters.'))
            ->columns([
                TextColumn::make('contact_name')
                    ->label(__('Customer'))
                    ->state(fn (Conversation $record): string => $this->name($record))
                    // With no name the number is already the title, so it is not repeated under it.
                    ->description(fn (Conversation $record): ?string => $this->name($record) === '+'.$this->number($record) ? null : '+'.$this->number($record))
                    ->weight('medium')
                    ->wrap()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        // A number may be typed in Bangla digits.
                        $term = BanglaDigits::toLatin($search);

                        return $query->where(fn (Builder $query): Builder => $query
                            ->where('conversations.contact_name', 'like', "%{$term}%")
                            ->orWhere('conversations.contact_phone', 'like', "%{$term}%")
                            ->orWhereHas('customer', fn (Builder $customer): Builder => $customer->where('name', 'like', "%{$term}%")));
                    }),

                TextColumn::make('labels')
                    ->label(__('Labels'))
                    ->state(fn (Conversation $record): array => array_column($this->chipsFor($record), 'name'))
                    ->badge()
                    ->color(fn (string $state, Conversation $record): array => ChatLabel::palette(collect($this->chipsFor($record))->firstWhere('name', $state)['color'] ?? null))
                    ->placeholder('—')
                    ->wrap(),

                TextColumn::make('last_direction')
                    ->label(__('Reply status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'incoming' ? __('Waiting for our reply') : __('We wrote last'))
                    ->color(fn (?string $state): string => $state === 'incoming' ? 'warning' : 'gray')
                    ->placeholder('—')
                    ->visible(fn (): bool => $this->openView() !== 'waiting'),

                TextColumn::make('last_at')
                    ->label(__('Last message'))
                    ->state(fn (Conversation $record): string => LocalTime::todayOrDateTime($record->last_at, '—'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('people.last_at', $direction)),

                TextColumn::make('orders_count')
                    ->label(__('Orders'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number((int) $state))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('people.orders_count', $direction))
                    ->visible(fn (): bool => $this->openView() !== 'no_order'),

                TextColumn::make('last_order_at')
                    ->label(__('Last order'))
                    ->date()
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('people.last_order_at', $direction))
                    ->visible(fn (): bool => $this->openView() !== 'no_order'),

                TextColumn::make('contacted_at')
                    ->label(__('Contacted'))
                    ->state(fn (Conversation $record): string => $this->wasContacted($record) ? LocalTime::todayOrDateTime($record->contacted_at) : '—')
                    ->visible(fn (): bool => $this->openView() === 'contacted' || $this->includesContacted()),

                ViewColumn::make('phone_card')
                    ->view('filament.whats-app-sales-list.card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-sales-list-card-cell']),
            ])
            ->filters([
                SelectFilter::make('label')
                    ->label(__('Label'))
                    ->multiple()
                    ->options(fn (): array => app(ChatLabelService::class)->filterOptions())
                    // Any of the chosen labels.
                    ->query(fn (Builder $query, array $data): Builder => app(ChatLabelService::class)->filter($query, array_values($data['values'] ?? []))),
                Filter::make('old')
                    ->schema([
                        Select::make('days')
                            ->label(__('No order for'))
                            ->options(self::dayOptions(ChatSalesListService::OLD_BUYER_DAYS))
                            ->default(ChatSalesListService::DEFAULT_OLD_BUYER_DAYS)
                            ->selectablePlaceholder(false),
                    ])
                    ->visible(fn (): bool => $this->openView() === 'old_buyers')
                    // Always said on that tab, so it is clear what "old" means there.
                    ->indicateUsing(fn (): array => $this->openView() === 'old_buyers'
                        ? [Indicator::make(__(':days days without an order', ['days' => BanglaDigits::number($this->oldBuyerDays())]))->removable(false)]
                        : []),
                Filter::make('recent')
                    ->schema([
                        Select::make('days')
                            ->label(__('Last message within'))
                            ->options(self::dayOptions(ChatSalesListService::RECENT_DAYS))
                            ->placeholder(__('Any time')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['days'] ?? null, fn (Builder $query, $days): Builder => $query
                            ->where('people.last_at', '>=', now()->subDays((int) $days))))
                    ->indicateUsing(fn (array $data): array => filled($data['days'] ?? null)
                        ? [Indicator::make(__('Last message within :days days', ['days' => BanglaDigits::number((int) $data['days'])]))->removeField('days')]
                        : []),
                Filter::make('asked')
                    ->schema([
                        TextInput::make('words')
                            ->label(__('Their messages mention'))
                            ->live(debounce: 700)
                            ->maxLength(100),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['words'] ?? null)
                        ? app(ChatSalesListService::class)->mentioning($query, trim((string) $data['words']))
                        : $query)
                    ->indicateUsing(fn (array $data): array => filled($data['words'] ?? null)
                        ? [Indicator::make(__('Messages mention: :words', ['words' => trim((string) $data['words'])]))->removeField('words')]
                        : []),
                // Read by the tab's query: contacted people are left out unless this is on.
                Filter::make('include_contacted')
                    ->label(__('Include people already contacted'))
                    ->toggle()
                    ->visible(fn (): bool => $this->openView() !== 'contacted'),
            ])
            ->deferFilters(false)
            ->recordActions([
                Action::make('chat')
                    ->label(__('Open inbox'))
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->button()->color('gray')
                    ->url(fn (Conversation $record): string => Inbox::getUrl(['conversation' => $record->getKey(), 'status' => 'all'])),
                ActionGroup::make([
                    ChatLabelActions::edit(
                        fn (array $arguments, ?Conversation $record): ?Conversation => $record,
                        function (): void {
                            $this->chips = [];
                        },
                    ),
                    Action::make('call')
                        ->label(__('Call'))
                        ->icon(Heroicon::OutlinedPhone)
                        ->url(fn (Conversation $record): string => 'tel:+'.$this->number($record)),
                    Action::make('whatsapp')
                        ->label(__('WhatsApp'))
                        ->icon(Heroicon::OutlinedChatBubbleOvalLeftEllipsis)
                        ->url(fn (Conversation $record): string => 'https://wa.me/'.$this->number($record), shouldOpenInNewTab: true),
                    Action::make('markContacted')
                        ->label(__('Mark contacted'))
                        ->icon(Heroicon::OutlinedCheck)
                        ->color('success')
                        ->visible(fn (Conversation $record): bool => $this->canManage() && ! $this->wasContacted($record))
                        ->action(function (Conversation $record): void {
                            abort_unless($this->canManage(), 403);
                            app(ChatSalesListService::class)->markContacted($record, auth()->user());
                            $this->recount();
                            Notification::make()->title(__('Marked as contacted.'))->success()->send();
                        }),
                    Action::make('undoContacted')
                        ->label(__('Undo contacted'))
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (Conversation $record): bool => $this->canManage() && $this->wasContacted($record))
                        ->action(function (Conversation $record): void {
                            abort_unless($this->canManage(), 403);
                            app(ChatSalesListService::class)->unmarkContacted($record);
                            $this->recount();
                        }),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkAction::make('addLabel')
                    ->label(__('Add label'))
                    ->icon(Heroicon::OutlinedTag)
                    ->color('gray')
                    ->visible(fn (): bool => $this->canManage())
                    ->schema([
                        Select::make('label')
                            ->label(__('Label'))
                            ->options(fn (): array => ChatLabel::query()->inUse()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->requiredWithout('name'),
                        TextInput::make('name')
                            ->label(__('Or a new label'))
                            ->maxLength(100),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        abort_unless($this->canManage(), 403);
                        $this->addLabel($records, $data);
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /** @param array{label?:int|string|null, name?:string|null} $data */
    private function addLabel(Collection $records, array $data): void
    {
        $service = app(ChatLabelService::class);
        $added = 0;

        foreach ($records as $record) {
            // A label belongs to one company, so a list of several companies may need one of the same name in each.
            $chosen = filled($data['name'] ?? null)
                ? $service->findOrCreate((int) $record->company_id, (string) $data['name'])
                : ChatLabel::query()->find($data['label'] ?? null);

            if (! $chosen) {
                continue;
            }

            if ((int) $chosen->company_id !== (int) $record->company_id) {
                $chosen = $service->findOrCreate((int) $record->company_id, $chosen->name, $chosen->color);
            }

            $service->assign($record, $chosen, auth()->user());
            $added++;
        }

        $this->chips = [];
        Notification::make()->title(__('Label added to :count customers.', ['count' => BanglaDigits::number($added)]))->success()->send();
    }

    /** The rows the table currently shows (search, filters and sort applied), as CSV. */
    public function downloadCsv(): StreamedResponse
    {
        abort_unless($this->canManage(), 403);

        $rows = $this->getFilteredSortedTableQuery()
            ->leftJoin('customers as named', fn (JoinClause $join) => $join
                ->on('named.id', '=', 'conversations.customer_id')
                ->whereNull('named.deleted_at'))
            ->addSelect('named.name as customer_name');
        $service = app(ChatSalesListService::class);
        $labels = app(ChatLabelService::class);

        return response()->streamDownload(function () use ($rows, $service, $labels): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            // English headings: Meta Ads maps a column called "phone" by itself.
            // No escape character: a name typed by a stranger can then never break out of its cell.
            fputcsv($out, ['name', 'phone', 'last_message', 'waiting_for_reply', 'orders', 'last_order', 'contacted', 'labels'], escape: '');

            foreach ($rows->cursor()->chunk(500) as $page) {
                $chips = $labels->chips($page->values());

                foreach ($page as $row) {
                    fputcsv($out, CsvSafe::row([
                        $row->customer_name ?: $row->contact_name,
                        $service->dialable((string) $row->contact_phone),
                        substr((string) $row->getRawOriginal('last_at'), 0, 10),
                        $row->last_direction === 'incoming' ? 'yes' : 'no',
                        (int) $row->orders_count,
                        substr((string) $row->getRawOriginal('last_order_at'), 0, 10),
                        substr((string) $row->getRawOriginal('contacted_at'), 0, 10),
                        implode(', ', array_column($chips[$row->getKey()] ?? [], 'name')),
                    ]), escape: '');
                }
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
        return collect($days)->mapWithKeys(fn (int $count): array => [$count => __(':days days', ['days' => BanglaDigits::number($count)])])->all();
    }
}
