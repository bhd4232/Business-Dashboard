<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Filament\Widgets\CrmSalesMetrics;
use App\Models\ConversationModeEvent;
use App\Models\CrmAiRun;
use App\Support\InfoTip;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class SalesAutomation extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = Crm::class;

    // Every other CRM cluster item declares an explicit navigationSort
    // (Leads = 0, the cluster's intended landing page); without one here
    // this page sorted before Leads and silently became the cluster root
    // instead, per Filament's default ordering.
    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $title = 'Sales Automation';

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
        return __('Sales automation');
    }

    public function getTitle(): string
    {
        return __('Sales automation');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Sales automation'),
            __('AI sales runs, handovers and costs from the last 30 days. Review a suggested reply or open the conversation.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-sales-automation-page'];
    }

    protected function getHeaderWidgets(): array
    {
        return [CrmSalesMetrics::class];
    }

    public function table(Table $table): Table
    {
        return $table->query(CrmAiRun::query()->where('is_test', false)->with('conversation'))->defaultSort('id', 'desc')->columns([
            TextColumn::make('customer')->label(__('Customer'))
                ->state(fn (CrmAiRun $record): string => $record->conversation?->profileDisplayName() ?? '—')
                ->weight('medium')
                ->description(fn (CrmAiRun $record): string => $record->created_at ? LocalTime::dateTime($record->created_at) : '—')
                ->searchable(query: fn (Builder $query, string $search): Builder => $query
                    ->whereHas('conversation', fn (Builder $conversation): Builder => $conversation
                        ->where('contact_name', 'like', "%{$search}%"))),

            TextColumn::make('status')->label(__('Status'))->badge()
                ->formatStateUsing(fn (?string $state): string => __((string) str_replace('_', ' ', ucfirst((string) $state))))
                ->color(fn (string $state): string => match ($state) {
                    'sent' => 'success',
                    'suggested' => 'info',
                    'handed_off' => 'warning',
                    'failed', 'budget_blocked' => 'danger',
                    default => 'gray',
                }),

            TextColumn::make('reason')->label(__('Reason'))
                ->formatStateUsing(fn (?string $state): ?string => ConversationModeEvent::noteForScreen($state))
                ->wrap()->limit(140),

            TextColumn::make('model')->label(__('Model'))->toggleable()->visibleFrom('xl'),
            TextColumn::make('estimated_cost_usd')->label(__('Estimated USD'))->placeholder(__('Rates not configured'))->visibleFrom('xl'),

            TextColumn::make('input_tokens')->label(__('Input tokens'))->numeric()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('output_tokens')->label(__('Output tokens'))->numeric()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('duration_ms')->label(__('Duration (ms)'))->numeric()->toggleable(isToggledHiddenByDefault: true),

            ViewColumn::make('phone_card')
                ->view('filament.sales-automation.card')
                ->label('')
                ->hiddenFrom('md')
                ->extraAttributes(['class' => 'zz-sales-run-card-cell']),
        ])->filters([
            SelectFilter::make('status')->label(__('Status'))->options([
                'sent' => __('Sent'),
                'suggested' => __('Suggested'),
                'skipped' => __('Skipped'),
                'handed_off' => __('Handed off'),
                'budget_blocked' => __('Budget blocked'),
                'failed' => __('Failed'),
                'running' => __('Running'),
                'dismissed' => __('Dismissed'),
            ]),
        ])->recordActions([
            Action::make('review')->label(__('Review suggestion'))->icon(Heroicon::OutlinedEye)
                ->button()
                ->color('primary')
                ->visible(fn (CrmAiRun $record) => filled($record->suggested_reply))
                ->schema([Textarea::make('reply')->label(__('Suggested reply'))->disabled()->rows(7), Textarea::make('evidence')->label(__('Evidence'))->disabled()->rows(8)])
                ->fillForm(fn (CrmAiRun $record) => ['reply' => $record->suggested_reply, 'evidence' => json_encode($record->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)])
                ->modalSubmitAction(false)->modalCancelActionLabel(__('Close')),
            Action::make('inbox')->label(__('Open inbox'))->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->iconButton()->color('gray')
                ->url(fn (CrmAiRun $record) => Inbox::getUrl(['conversation' => $record->conversation_id, 'status' => 'all'])),
            Action::make('dismiss')->label(__('Dismiss'))->icon(Heroicon::OutlinedXMark)
                ->iconButton()->color('gray')
                ->visible(fn (CrmAiRun $record) => $record->status === 'suggested' && auth()->user()?->hasPermission('crm.manage'))
                ->action(function (CrmAiRun $record): void {
                    abort_unless(auth()->user()?->hasPermission('crm.manage'), 403);
                    $record->update(['status' => 'dismissed']);
                }),
        ]);
    }
}
