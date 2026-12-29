<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Models\CrmSalesFollowUp;
use App\Services\Crm\SalesFollowUpService;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class SalesFollowUps extends Page implements HasTable
{
    use HasTabs;
    use InteractsWithTable;

    /** The statuses behind each tab. */
    private const SCHEDULED = ['pending', 'sending'];

    private const REVIEW = ['review', 'unknown'];

    private const SENT = ['sent', 'completed'];

    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    protected static ?string $cluster = Crm::class;

    // See SalesAutomation::$navigationSort — same gap, same fix; placed
    // right after it since the two pages are part of the same feature.
    protected static ?int $navigationSort = 8;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $title = 'Sales Follow-ups';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('crm.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->loadDefaultActiveTab();
    }

    public static function getNavigationLabel(): string
    {
        return __('Sales follow-ups');
    }

    public function getTitle(): string
    {
        return __('Sales follow-ups');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Sales follow-ups'),
            __('Scheduled reminders for conversations that have not replied. Open the chat to answer, or cancel a reminder that is no longer wanted.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-sales-followups-page'];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    /** What is still to go, what needs a person, what went out and what was stopped. */
    public function getTabs(): array
    {
        // Counted when the tabs are drawn, not when they are made, so a reminder just cancelled is already left out.
        $count = fn (array $statuses): ?string => ($rows = CrmSalesFollowUp::query()->whereIn('status', $statuses)->count()) > 0
            ? BanglaDigits::number($rows)
            : null;
        $only = fn (array $statuses) => fn (Builder $query): Builder => $query->whereIn('status', $statuses);

        return [
            'scheduled' => Tab::make(__('Scheduled'))
                ->badge(fn (): ?string => $count(self::SCHEDULED))
                ->badgeColor('warning')
                ->modifyQueryUsing($only(self::SCHEDULED)),
            'review' => Tab::make(__('Needs review'))
                ->badge(fn (): ?string => $count(self::REVIEW))
                ->badgeColor('danger')
                ->modifyQueryUsing($only(self::REVIEW)),
            'sent' => Tab::make(__('Sent'))->modifyQueryUsing($only(self::SENT)),
            'cancelled' => Tab::make(__('Cancelled'))->modifyQueryUsing($only(['cancelled'])),
            'all' => Tab::make(__('All')),
        ];
    }

    /** The status is written only where a tab holds more than one. */
    public function showsStatus(): bool
    {
        return in_array($this->activeTab, ['review', 'sent', 'all'], true);
    }

    /** What the customer was offered: a checkout link or a quotation. */
    public static function offerText(CrmSalesFollowUp $record): ?string
    {
        return match (true) {
            str_starts_with((string) $record->event_key, 'link:') => __('Checkout link'),
            str_starts_with((string) $record->event_key, 'quotation:') => $record->quotation?->quotation_number
                ? __('Quotation :number', ['number' => $record->quotation->quotation_number])
                : __('Quotation'),
            default => null,
        };
    }

    /** When it went out for a finished one, when it is due otherwise. */
    public static function timeText(CrmSalesFollowUp $record): string
    {
        $at = in_array($record->status, self::SENT, true) ? ($record->sent_at ?? $record->due_at) : $record->due_at;

        return LocalTime::todayOrDateTime($at, '—');
    }

    /** "২টি রিমাইন্ডার সম্পন্ন · শেষ পাঠানো ০৮:০৬ PM" */
    public static function progressText(CrmSalesFollowUp $record): string
    {
        $done = (int) $record->step > 0
            ? __(':count reminders done', ['count' => BanglaDigits::localize((string) $record->step)])
            : __('No reminder done yet');

        if ($record->sent_at === null || in_array($record->status, self::SENT, true)) {
            return $done;
        }

        return $done.' · '.__('Last sent :time', ['time' => LocalTime::todayOrDateTime($record->sent_at)]);
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => __('Pending'),
            'sending' => __('Sending'),
            'review' => __('Review'),
            'unknown' => __('Unknown delivery'),
            'sent' => __('Sent'),
            'completed' => __('Completed'),
            'cancelled' => __('Cancelled'),
            default => __(ucfirst($status)),
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CrmSalesFollowUp::query()->with(['conversation', 'quotation']))
            ->modifyQueryUsing($this->modifyQueryWithActiveTab(...))
            // Coming reminders soonest first; everything else newest first.
            ->defaultSort('due_at', fn (): string => $this->activeTab === 'scheduled' ? 'asc' : 'desc')
            ->columns([
                TextColumn::make('customer')->label(__('Customer'))
                    ->state(fn (CrmSalesFollowUp $record): string => $record->conversation?->profileDisplayName() ?? '—')
                    ->weight('medium')
                    ->description(fn (CrmSalesFollowUp $record): ?string => self::offerText($record))
                    ->searchable(query: fn ($query, string $search) => $query
                        ->whereHas('conversation', fn ($conversation) => $conversation
                            ->where('contact_name', 'like', "%{$search}%"))),

                TextColumn::make('due_at')->label(__('Reminder time'))
                    ->state(fn (CrmSalesFollowUp $record): string => self::timeText($record))
                    ->sortable()
                    ->description(fn (CrmSalesFollowUp $record): string => self::progressText($record)),

                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (?string $state): string => self::statusLabel((string) $state))
                    ->color(fn (string $state): string => match ($state) {
                        'sent', 'completed' => 'success',
                        'pending', 'sending' => 'warning',
                        'cancelled' => 'gray',
                        default => 'danger',
                    })
                    ->visible(fn (): bool => $this->showsStatus()),

                TextColumn::make('reason')->label(__('Reason'))
                    ->formatStateUsing(fn (?string $state): ?string => SalesFollowUpService::reasonText($state))
                    ->wrap()->limit(140),

                ViewColumn::make('phone_card')
                    ->view('filament.sales-follow-ups.card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-sales-followup-card-cell']),
            ])
            ->recordActions([
                Action::make('inbox')->label(__('Open inbox'))->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->button()
                    ->color('gray')
                    ->url(fn (CrmSalesFollowUp $record): string => Inbox::getUrl(['conversation' => $record->conversation_id, 'status' => 'all'])),
                ActionGroup::make([
                    Action::make('cancel')->label(__('Cancel reminder'))->icon(Heroicon::OutlinedXMark)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (CrmSalesFollowUp $record): bool => $record->status === 'pending' && (auth()->user()?->hasPermission('crm.manage') ?? false))
                        ->action(function (CrmSalesFollowUp $record): void {
                            abort_unless(auth()->user()?->hasPermission('crm.manage'), 403);
                            CrmSalesFollowUp::query()->whereKey($record->getKey())->where('status', 'pending')->update(['status' => 'cancelled', 'reason' => 'Cancelled by staff.']);
                        }),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedClock)
            ->emptyStateHeading(__('No reminders here'));
    }
}
