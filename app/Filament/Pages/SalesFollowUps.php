<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Models\CrmSalesFollowUp;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class SalesFollowUps extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = Crm::class;

    // See SalesAutomation::$navigationSort — same gap, same fix; placed
    // right after it since the two pages are part of the same feature.
    protected static ?int $navigationSort = 8;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $title = 'Sales Follow-ups';

    protected string $view = 'filament.pages.sales-automation';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('crm.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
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

    public function table(Table $table): Table
    {
        return $table->query(CrmSalesFollowUp::query()->with('conversation'))->defaultSort('due_at', 'desc')->columns([
            TextColumn::make('customer')->label(__('Customer'))
                ->state(fn (CrmSalesFollowUp $record): string => $record->conversation?->profileDisplayName() ?? '—')
                ->weight('medium')
                ->description(fn (CrmSalesFollowUp $record): string => __('Trigger: :trigger', ['trigger' => $record->event_key]))
                ->searchable(query: fn ($query, string $search) => $query
                    ->whereHas('conversation', fn ($conversation) => $conversation
                        ->where('contact_name', 'like', "%{$search}%"))),

            TextColumn::make('due_at')->label(__('Due'))->dateTime('d M, H:i')->sortable()
                ->description(fn (CrmSalesFollowUp $record): string => __(':count reminders done', ['count' => $record->step])),

            TextColumn::make('status')->label(__('Status'))->badge()
                ->formatStateUsing(fn (?string $state): string => __(ucfirst((string) $state)))
                ->color(fn (string $state): string => match ($state) {
                    'sent', 'completed' => 'success',
                    'pending', 'sending' => 'warning',
                    'cancelled' => 'gray',
                    default => 'danger',
                }),

            TextColumn::make('reason')->label(__('Reason'))->wrap()->limit(140),
            TextColumn::make('sent_at')->label(__('Sent'))->dateTime('d M, H:i')->placeholder('—')->visibleFrom('xl'),

            ViewColumn::make('phone_card')
                ->view('filament.sales-follow-ups.card')
                ->label('')
                ->hiddenFrom('md')
                ->extraAttributes(['class' => 'zz-sales-followup-card-cell']),
        ])->filters([
            SelectFilter::make('status')->label(__('Status'))->options([
                'pending' => __('Pending'),
                'sent' => __('Sent'),
                'cancelled' => __('Cancelled'),
                'review' => __('Review'),
                'unknown' => __('Unknown delivery'),
                'sending' => __('Sending'),
                'completed' => __('Completed'),
            ]),
        ])->recordActions([
            Action::make('inbox')->label(__('Open inbox'))->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->button()->color('gray')->outlined()
                ->url(fn (CrmSalesFollowUp $record) => Inbox::getUrl(['conversation' => $record->conversation_id, 'status' => 'all'])),
            Action::make('cancel')->label(__('Cancel reminder'))->icon(Heroicon::OutlinedXMark)
                ->iconButton()->color('danger')
                ->requiresConfirmation()
                ->visible(fn (CrmSalesFollowUp $record) => $record->status === 'pending' && auth()->user()?->hasPermission('crm.manage'))
                ->action(function (CrmSalesFollowUp $record): void {
                    abort_unless(auth()->user()?->hasPermission('crm.manage'), 403);
                    CrmSalesFollowUp::query()->whereKey($record->getKey())->where('status', 'pending')->update(['status' => 'cancelled', 'reason' => 'Cancelled by staff.']);
                }),
        ]);
    }
}
