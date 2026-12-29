<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Filament\Reseller\Concerns\LoadsMoreRecords;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutRequest;
use App\Services\ResellerCommissionService;
use App\Support\BanglaDigits;
use App\Support\CsvSafe;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reseller portal Phase 5 (13_RESELLER_PORTAL_PLAN.md §3 row 4): the
 * reseller's full commission history -- one row per order -- with status and
 * date filters, plus monthly totals. Read-only: commission rows are only ever
 * written by ResellerCommissionService when the order changes.
 */
class Earnings extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;
    use LoadsMoreRecords;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.reseller.pages.earnings';

    public function getTitle(): string
    {
        return __('Earnings');
    }

    public static function getNavigationLabel(): string
    {
        return __('Earnings');
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label(__('Download CSV'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->downloadCsv()),
            Action::make('withdraw')
                ->label(__('Withdraw'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->extraAttributes(['data-header-pinned' => true])
                ->url(fn (): string => Withdrawals::getUrl()),
        ];
    }

    /** The commissions the list shows (its status, dates and search), as a spreadsheet. */
    protected function downloadCsv(): StreamedResponse
    {
        $records = $this->getFilteredSortedTableQuery()->get();
        $day = fn ($value): string => $value ? Carbon::parse($value)->setTimezone(LocalTime::zone())->format('Y-m-d') : '';

        return response()->streamDownload(function () use ($records, $day): void {
            $handle = fopen('php://output', 'w');
            // Byte-order mark: Excel then reads the file as UTF-8, so Bangla stays readable.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [__('Order'), __('Date'), __('Sale amount'), __('Your cost'), __('My profit'), __('Status'), __('Payable since')]);

            foreach ($records as $record) {
                fputcsv($handle, CsvSafe::row([
                    $record->order?->order_number,
                    $day($record->created_at),
                    number_format((float) $record->sales_amount, 2, '.', ''),
                    number_format((float) $record->base_amount, 2, '.', ''),
                    number_format((float) $record->amount, 2, '.', ''),
                    ResellerCommission::portalLabel($record->status),
                    $day($record->payable_at),
                ]));
            }

            fclose($handle);
        }, 'earnings-'.LocalTime::today().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The four figures above the list: what can be withdrawn, what waits for delivery, what is being paid out and
     * what was paid out so far, with the counts behind the middle two.
     *
     * @return array{available: float, pending: float, pending_orders: int, in_process: float, in_process_requests: int, withdrawn: float}
     */
    public function figures(): array
    {
        $balances = app(ResellerCommissionService::class)->balances($this->reseller());

        return [
            'available' => $balances['available'],
            'pending' => $balances['pending'],
            'pending_orders' => ResellerCommission::query()
                ->where('customer_id', $this->reseller()->getKey())
                ->where('status', ResellerCommission::STATUS_PENDING)
                ->count(),
            'in_process' => $balances['in_process'],
            'in_process_requests' => ResellerPayoutRequest::query()
                ->where('customer_id', $this->reseller()->getKey())
                ->whereIn('status', [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED])
                ->count(),
            'withdrawn' => $balances['withdrawn'],
            // A team leader's share: part of the payable balance, but not of the orders listed here.
            'team' => $this->reseller()->hasLeaderRate() || $balances['team_earned'] > 0 ? $balances['team_earned'] : null,
        ];
    }

    /**
     * Chips above the list: every commission, then one per status, with counts.
     *
     * @return array<string, array{label: string, count: int}>
     */
    public function statusChips(): array
    {
        $counts = ResellerCommission::query()
            ->where('customer_id', $this->reseller()->getKey())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $chips = ['all' => ['label' => __('All'), 'count' => (int) $counts->sum()]];

        foreach (array_keys(ResellerCommission::STATUSES) as $status) {
            $chips[$status] = ['label' => ResellerCommission::portalLabel($status), 'count' => (int) ($counts[$status] ?? 0)];
        }

        return $chips;
    }

    public function activeStatus(): string
    {
        $value = $this->tableFilters['status']['value'] ?? null;

        return is_string($value) && array_key_exists($value, ResellerCommission::STATUSES) ? $value : 'all';
    }

    /** One tap on a chip sets the table's status filter (the filter menu in the toolbar shows the same choice). */
    public function setStatus(string $status): void
    {
        $this->tableFilters['status']['value'] = $status === 'all' ? null : $status;
        $this->resetPage();
    }

    /**
     * Last 12 months that have any (non-cancelled) commission, newest first.
     * A cancelled/returned order earns nothing, so it isn't counted here.
     *
     * @return list<array{month: string, orders: int, pending: string, payable: string}>
     */
    public function monthlyTotals(): array
    {
        $currency = $this->currency();
        $pending = ResellerCommission::STATUS_PENDING;
        $payable = ResellerCommission::STATUS_PAYABLE;

        return ResellerCommission::query()
            ->where('customer_id', $this->reseller()->getKey())
            ->where('status', '!=', ResellerCommission::STATUS_CANCELLED)
            ->selectRaw(ResellerCommission::monthExpression().' as period, count(*) as orders, '
                ."sum(case when status = '{$pending}' then amount else 0 end) as pending_total, "
                ."sum(case when status = '{$payable}' then amount else 0 end) as payable_total")
            ->groupBy('period')
            ->orderByDesc('period')
            ->limit(12)
            ->get()
            ->map(fn (ResellerCommission $row): array => [
                // "!" resets the day to 1, so "2026-02" never overflows into March.
                'month' => BanglaDigits::formatDate($date = Carbon::createFromFormat('!Y-m', $row->getAttribute('period')), $date->isCurrentYear() ? 'F' : 'F Y'),
                'orders' => (int) $row->getAttribute('orders'),
                'pending' => MoneyFormatter::screenCurrency((float) $row->getAttribute('pending_total'), $currency),
                'payable' => MoneyFormatter::screenCurrency((float) $row->getAttribute('payable_total'), $currency),
            ])
            ->all();
    }

    public function table(Table $table): Table
    {
        $currency = $this->currency();

        return $table
            ->extraAttributes(['class' => 'rp-card-table rp-no-phone-search'])
            ->header(fn (): View => view('filament.reseller.partials.chips', [
                'chips' => $this->statusChips(),
                'active' => $this->activeStatus(),
                'method' => 'setStatus',
                'nullKey' => null,
                'label' => __('Status'),
                'attr' => 'data-earning-status-chips',
                'itemAttr' => 'data-status-chip',
            ]))
            ->query(fn (): Builder => ResellerCommission::query()
                ->where('customer_id', $this->reseller()->getKey())
                ->with('order'))
            ->columns([
                // Phone: one card per commission (the other columns show from the md breakpoint up).
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.reseller.columns.commission-card')
                    ->viewData(['currency' => $currency])
                    ->hiddenFrom('md'),

                TextColumn::make('order.order_number')
                    ->visibleFrom('md')
                    ->label(__('Order'))
                    ->formatStateUsing(fn (?string $state): string => '#'.($state ?? '—'))
                    ->weight('semibold')
                    ->searchable(),

                TextColumn::make('created_at')
                    ->visibleFrom('md')
                    ->label(__('Date'))
                    ->formatStateUsing(fn ($state): ?string => $state ? BanglaDigits::formatDate(Carbon::parse($state), 'j M') : null)
                    ->sortable(),

                TextColumn::make('sales_amount')
                    ->visibleFrom('md')
                    ->label(__('Sale amount'))
                    ->state(fn (ResellerCommission $record): string => MoneyFormatter::screenCurrency($record->sales_amount, $currency)),

                TextColumn::make('base_amount')
                    ->visibleFrom('md')
                    ->label(__('Your cost'))
                    ->state(fn (ResellerCommission $record): string => MoneyFormatter::screenCurrency($record->base_amount, $currency))
                    ->toggleable(),

                TextColumn::make('amount')
                    ->visibleFrom('md')
                    ->label(__('My profit'))
                    ->state(fn (ResellerCommission $record): string => MoneyFormatter::screenCurrency($record->amount, $currency))
                    ->weight('bold')
                    ->sortable(),

                TextColumn::make('status')
                    ->visibleFrom('md')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ResellerCommission::portalLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        ResellerCommission::STATUS_PAYABLE => 'success',
                        ResellerCommission::STATUS_CANCELLED => 'danger',
                        default => 'warning',
                    }),

                TextColumn::make('payable_at')
                    ->visibleFrom('md')
                    ->label(__('Payable since'))
                    ->formatStateUsing(fn ($state): ?string => $state ? BanglaDigits::formatDate(Carbon::parse($state), 'j M') : null)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(collect(array_keys(ResellerCommission::STATUSES))->mapWithKeys(fn (string $status): array => [$status => ResellerCommission::portalLabel($status)])->all()),

                Filter::make('created_at')
                    ->label(__('Date range'))
                    ->schema([
                        DatePicker::make('from')->label(__('From')),
                        DatePicker::make('until')->label(__('Until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('created_at', '<=', $date))),
            ])
            ->filtersTriggerAction(fn (Action $action): Action => $action
                ->button()
                ->color('gray')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->label(__('Date range')))
            ->paginationPageOptions($this->loadMoreSteps())
            ->defaultPaginationPageOption(10)
            ->searchPlaceholder(__('Search order number...'))
            ->defaultSort('created_at', 'desc');
    }
}
