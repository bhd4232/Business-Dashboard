<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Filament\Concerns\HasGuardedNavigationBadge;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\AttentionItem;
use App\Models\Conversation;
use App\Models\ConversationModeEvent;
use App\Services\Crm\AttentionQueueService;
use App\Services\Crm\ConversationModeService;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\Lang;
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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Chats the AI handed to the team, with how long each waited for a person
 * (16_AI_INBOX_CONTROL_PLANE_PLAN.md §4.3). The push alert says "look now";
 * this page is the record.
 */
class NeedsAttention extends Page implements HasTable
{
    use HasGuardedNavigationBadge;
    use HasTabs;
    use InteractsWithTable;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 8;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    public static function getNavigationLabel(): string
    {
        return __('Needs attention');
    }

    public function getTitle(): string
    {
        return __('Needs attention');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Needs attention'),
            __('Chats and website leads waiting for a person, how long each waited, and how it ended. An item is late after its response target passes.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-attention-page'];
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('crm.view') ?? false;
    }

    protected static function navigationBadge(): ?string
    {
        $open = AttentionItem::query()->open()->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return AttentionItem::query()->open()->whereNull('first_response_at')->whereNotNull('due_at')->where('due_at', '<', now())->exists()
            ? 'danger'
            : 'warning';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->loadDefaultActiveTab();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    /** What is waiting, what is late, what is mine; the finished ones are a tab away. */
    public function getTabs(): array
    {
        // Counted when the tabs are drawn, not when they are made, so a row just closed is already left out.
        return [
            'open' => Tab::make(__('Waiting'))
                ->badge(fn (): string => BanglaDigits::number(AttentionItem::query()->open()->count()))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('resolved_at')),
            'late' => Tab::make(__('Late'))
                ->badge(fn (): ?string => ($late = self::late(AttentionItem::query()->open())->count()) > 0 ? BanglaDigits::number($late) : null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => self::late($query->whereNull('resolved_at'))),
            'mine' => Tab::make(__('Given to me'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNull('resolved_at')
                    ->where(fn (Builder $any): Builder => $any
                        ->whereHas('conversation', fn (Builder $q): Builder => $q->where('assigned_to', auth()->id()))
                        ->orWhereHas('lead', fn (Builder $q): Builder => $q->where('assigned_to', auth()->id())))),
            'done' => Tab::make(__('Done'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('resolved_at')),
            'all' => Tab::make(__('All')),
        ];
    }

    /** No first reply yet and the response target has passed. */
    private static function late(Builder $query): Builder
    {
        return $query->whereNull('first_response_at')->whereNotNull('due_at')->where('due_at', '<', now());
    }

    /** "১ ঘণ্টা ৩৫ মিনিট": how long the customer waited for a person, or has been waiting. */
    public static function waitText(AttentionItem $record): string
    {
        $minutes = $record->waitMinutes();
        $digits = fn (int $number): string => BanglaDigits::localize((string) $number);

        if ($minutes >= 2880) {
            return __(':days days', ['days' => $digits(intdiv($minutes, 1440))]);
        }

        if ($minutes < 60) {
            return __(':minutes min', ['minutes' => $digits($minutes)]);
        }

        return $minutes % 60 === 0
            ? $digits(intdiv($minutes, 60)).' '.__('hours')
            : __(':hours h :minutes min', ['hours' => $digits(intdiv($minutes, 60)), 'minutes' => $digits($minutes % 60)]);
    }

    /** The time alone for today, date and time for an older item. */
    public static function openedText(AttentionItem $record): string
    {
        return LocalTime::todayOrDateTime($record->opened_at, '—');
    }

    public static function handlerName(AttentionItem $record): ?string
    {
        return $record->conversation?->assignedUser?->name ?? $record->lead?->assignedUser?->name;
    }

    protected function canManage(): bool
    {
        return auth()->user()?->hasPermission('crm.manage') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AttentionItem::query()->with(['conversation.assignedUser', 'lead.assignedUser', 'firstResponder', 'resolver']))
            ->modifyQueryUsing($this->modifyQueryWithActiveTab(...))
            ->defaultSort('opened_at', 'desc')
            ->poll('15s')
            ->columns([
                TextColumn::make('customer')->label(__('Customer'))
                    ->state(fn (AttentionItem $record): string => $record->conversation?->profileDisplayName() ?? $record->lead?->name ?? '—')
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $any): Builder => $any
                        ->whereHas('conversation', fn (Builder $q): Builder => $q->where('contact_name', 'like', "%{$search}%"))
                        ->orWhereHas('lead', fn (Builder $q): Builder => $q->where('name', 'like', "%{$search}%"))))
                    ->description(fn (AttentionItem $record): string => __('Opened :time', ['time' => self::openedText($record)])),

                TextColumn::make('reason')->label(__('Reason'))
                    ->formatStateUsing(fn (?string $state): string => $state ? __(Conversation::HANDOVER_REASONS[$state] ?? $state) : '')
                    ->description(fn (AttentionItem $record): ?string => ConversationModeEvent::noteForScreen($record->note))
                    ->wrap(),

                // Red while late, green once a person answered; who answered sits under it.
                TextColumn::make('waiting')->label(__('Waited'))
                    ->state(fn (AttentionItem $record): string => self::waitText($record))
                    ->badge()
                    ->color(fn (AttentionItem $record): string => match (true) {
                        $record->isOverdue() => 'danger',
                        $record->first_response_at !== null => 'success',
                        default => 'gray',
                    })
                    ->description(fn (AttentionItem $record): ?string => match (true) {
                        $record->isOverdue() => __('Late'),
                        $record->firstResponder !== null => __('Answered by :name', ['name' => $record->firstResponder->name]),
                        default => null,
                    }),

                TextColumn::make('handler')->label(__('Handled by'))
                    ->state(fn (AttentionItem $record): ?string => self::handlerName($record))
                    ->placeholder('—')
                    ->visibleFrom('lg'),

                TextColumn::make('outcome')->label(__('Outcome'))->badge()->placeholder(__('Still open'))
                    ->formatStateUsing(fn (?string $state): string => $state ? __(Lang::map(AttentionItem::OUTCOMES)[$state] ?? $state) : '')
                    ->color(fn (?string $state): string => match ($state) {
                        'answered' => 'success',
                        'never_answered' => 'danger',
                        default => 'gray',
                    })
                    // An open item has no outcome yet: the column is for the finished ones.
                    ->visible(fn (): bool => in_array($this->activeTab, ['done', 'all'], true)),

                TextColumn::make('resolved_at')->label(__('Closed'))->dateTime()->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn (): bool => in_array($this->activeTab, ['done', 'all'], true)),

                ViewColumn::make('phone_card')
                    ->view('filament.needs-attention.card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-attention-card-cell']),
            ])
            ->filters([
                SelectFilter::make('reason')->label(__('Reason'))
                    ->options(collect(Conversation::HANDOVER_REASONS)->map(fn (string $label): string => __($label))->all()),
                SelectFilter::make('outcome')->label(__('Outcome'))
                    ->options(collect(AttentionItem::OUTCOMES)->map(fn (string $label): string => __($label))->all()),
                // Also the finished items that were late (the "Late" tab holds only those still waiting).
                Filter::make('late')->label(__('Late only'))->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNull('first_response_at')->whereNotNull('due_at')
                        ->where(fn (Builder $q): Builder => $q->whereColumn('due_at', '<', 'resolved_at')
                            ->orWhere(fn (Builder $open): Builder => $open->whereNull('resolved_at')->where('due_at', '<', now())))),
            ])
            ->recordActions([
                Action::make('inbox')->label(__('Open inbox'))->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->button()
                    ->color('gray')
                    ->visible(fn (AttentionItem $record): bool => $record->conversation_id !== null)
                    ->url(fn (AttentionItem $record): ?string => $record->conversation_id
                        ? Inbox::getUrl(['conversation' => $record->conversation_id, 'status' => 'all'])
                        : null),
                Action::make('lead')->label(__('Open lead'))->icon(Heroicon::OutlinedUser)
                    ->button()
                    ->color('gray')
                    ->visible(fn (AttentionItem $record): bool => $record->lead_id !== null && LeadResource::canViewAny())
                    ->url(fn (AttentionItem $record): ?string => $record->lead_id ? LeadResource::getUrl('view', ['record' => $record->lead_id]) : null),
                ActionGroup::make([
                    Action::make('claim')->label(__('Claim'))->icon(Heroicon::OutlinedHandRaised)
                        ->visible(fn (AttentionItem $record): bool => $this->canManage() && $record->resolved_at === null
                            && $record->conversation !== null && (int) $record->conversation->assigned_to !== (int) auth()->id())
                        ->action(fn (AttentionItem $record) => $this->claim($record)),
                    Action::make('done')->label(__('Done'))->icon(Heroicon::OutlinedCheck)
                        ->color('success')
                        ->visible(fn (AttentionItem $record): bool => $this->canManage() && $record->resolved_at === null)
                        ->action(fn (AttentionItem $record) => $this->markDone($record)),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading(__('Nothing is waiting'));
    }

    public function claim(AttentionItem $item): void
    {
        abort_unless($this->canManage(), 403);
        $conversation = $item->conversation;
        if (! $conversation) {
            return;
        }

        $conversation->forceFill(['assigned_to' => auth()->id()])->saveQuietly();
        if (! $conversation->isHumanMode()) {
            app(ConversationModeService::class)->toHuman($conversation, 'dashboard', auth()->user());
        }
    }

    public function markDone(AttentionItem $item): void
    {
        abort_unless($this->canManage(), 403);
        app(AttentionQueueService::class)->markDone($item, auth()->user());
    }
}
