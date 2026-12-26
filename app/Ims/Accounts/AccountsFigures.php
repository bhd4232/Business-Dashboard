<?php

namespace App\Ims\Accounts;

use App\Models\Account;
use App\Models\Supplier;
use App\Models\Voucher;
use App\Services\CustomerDueAlertService;
use App\Services\ReportService;
use App\Services\TradeCashBookService;
use App\Support\LocalTime;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * The CEO's Accounts Center (owner 2026-12-26, docs/mobile-app/ACCOUNTS-PLAN.md): one company's
 * money, from the ERP's own sums. Banks, cash and mobile banking are the company's own accounts
 * (`Account::manual()`, as the web Cash Book); the days' lines, the money in and out by kind, and
 * what the business has and owes come from TradeCashBookService; profit from the Profit report;
 * customer dues from CustomerDueAlertService. No new accounting rule. Call inside the company.
 */
class AccountsFigures
{
    public const PERIODS = ['today', 'week', 'month', 'range'];

    public const MAX_RANGE_DAYS = 366;

    /** One account's page shows at most this many lines (newest first). */
    public const LINE_LIMIT = 300;

    public function __construct(
        protected TradeCashBookService $book,
        protected ReportService $reports,
        protected CustomerDueAlertService $customerDues,
    ) {}

    /**
     * The days a request asks for: today, the last 7 days, this month, or calendar days
     * (`from` / `to` as Y-m-d, `to` not before `from`, nothing after today, at most a year).
     * Anything else is today.
     *
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} period, first day, last day
     */
    public static function range(?string $period, ?string $from = null, ?string $to = null): array
    {
        $now = CarbonImmutable::instance(LocalTime::now());
        $period = in_array($period, self::PERIODS, true) ? $period : 'today';

        if ($period === 'range') {
            try {
                $start = CarbonImmutable::createFromFormat('!Y-m-d', (string) $from, LocalTime::zone());
                $end = CarbonImmutable::createFromFormat('!Y-m-d', (string) $to, LocalTime::zone());
            } catch (\Throwable) {
                $start = $end = false;
            }

            if ($start && $end && ! $end->lt($start) && ! $start->gt($now->endOfDay()) && $start->diffInDays($end) <= self::MAX_RANGE_DAYS) {
                return ['range', $start->startOfDay(), $end->gt($now) ? $now->startOfDay() : $end->startOfDay()];
            }

            $period = 'today';
        }

        return match ($period) {
            'week' => ['week', $now->subDays(6)->startOfDay(), $now->startOfDay()],
            'month' => ['month', $now->startOfMonth(), $now->startOfDay()],
            default => ['today', $now->startOfDay(), $now->startOfDay()],
        };
    }

    /**
     * Everything on the Accounts Center page for the days picked.
     *
     * @return array<string, mixed>
     */
    public function overview(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $accounts = $this->book->accounts();
        $days = $this->book->between($from, $to);
        $sheet = $this->book->balanceSheet();
        $labels = $this->book->kindLabels();

        // Money in and out by the Cash Book's own kinds; moves between own accounts are not money in or out.
        $counted = collect($days['lines'])->where('kind', '!=', TradeCashBookService::KIND_MOVE);
        $kinds = [];
        foreach (array_keys($labels) as $kind) {
            $ofKind = $counted->where('kind', $kind);
            if ($ofKind->isNotEmpty()) {
                $kinds[] = [
                    'key' => $kind,
                    'label' => $labels[$kind],
                    'in' => round((float) $ofKind->where('direction', 'in')->sum('amount'), 2),
                    'out' => round((float) $ofKind->where('direction', 'out')->sum('amount'), 2),
                ];
            }
        }

        $costTotal = (float) $counted->where('kind', TradeCashBookService::KIND_COST)->where('direction', 'out')->sum('amount');
        $costs = $counted->where('kind', TradeCashBookService::KIND_COST)->where('direction', 'out')
            ->groupBy('label')
            ->map(fn ($group, string $label): array => [
                'label' => $label,
                'amount' => round((float) $group->sum('amount'), 2),
                'share_percent' => $costTotal > 0 ? round((float) $group->sum('amount') / $costTotal * 100, 1) : 0.0,
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();

        $rows = $accounts->map(fn (Account $account): array => [
            'id' => (int) $account->getKey(),
            'name' => (string) $account->name,
            'type' => (string) $account->type,
            'balance' => round($account->balance(), 2),
        ])->sortByDesc('balance')->values()->all();

        $cash = round((float) collect($rows)->where('type', 'cash')->sum('balance'), 2);
        $total = round((float) collect($rows)->sum('balance'), 2);

        return [
            'money' => [
                'total' => $total,
                'cash' => $cash,
                'bank' => round($total - $cash, 2),
                'in' => $days['in'],
                'out' => $days['out'],
            ],
            'position' => [
                'receivable' => $sheet['receivable'],
                'payable' => $sheet['payable'],
                'stock' => $sheet['stock'],
                'net' => $sheet['net'],
            ],
            'profit' => round((float) $this->reports->profit(Carbon::instance($from), Carbon::instance($to->endOfDay()))->sum('profit'), 2),
            'kinds' => $kinds,
            'costs' => $costs,
            'accounts' => $rows,
            'attention' => $this->attention($rows),
        ];
    }

    /**
     * What wants the boss's eye now: an account below nought, vouchers waiting for approval,
     * money owed to suppliers, money customers owe.
     *
     * @param  list<array{id: int, name: string, type: string, balance: float}>  $accounts
     * @return array<string, mixed>
     */
    public function attention(array $accounts): array
    {
        $waiting = Voucher::query()->whereIn('status', [Voucher::STATUS_PENDING, Voucher::STATUS_VERIFIED]);
        $oldest = (clone $waiting)->min('created_at');
        $suppliers = Supplier::query()->where('current_balance', '>', 0);

        return [
            'below_zero' => collect($accounts)->filter(fn (array $a): bool => $a['balance'] < 0)->values()->all(),
            'vouchers' => [
                'count' => (int) (clone $waiting)->count(),
                'amount' => round((float) (clone $waiting)->sum('amount'), 2),
                'oldest_days' => $oldest ? (int) CarbonImmutable::parse($oldest)->startOfDay()->diffInDays(CarbonImmutable::instance(LocalTime::now())->startOfDay()) : null,
            ],
            'suppliers' => [
                'count' => (int) (clone $suppliers)->count(),
                'amount' => round((float) (clone $suppliers)->sum('current_balance'), 2),
            ],
            'customers' => [
                'count' => $this->customerDues->count(),
                'amount' => round($this->customerDues->totalDue(), 2),
            ],
        ];
    }

    /**
     * One account for the days picked: the money at the start and the end, in and out, and its
     * lines, newest first.
     *
     * @return array<string, mixed>
     */
    public function account(Account $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = $this->book->between($from, $to, $account);
        $lines = array_reverse($days['lines']);

        return [
            'account' => [
                'id' => (int) $account->getKey(),
                'name' => (string) $account->name,
                'type' => (string) $account->type,
                'balance' => round($account->balance(), 2),
            ],
            'opening' => $days['opening'],
            'closing' => $days['closing'],
            'in' => $days['in'],
            'out' => $days['out'],
            'lines' => array_slice($lines, 0, self::LINE_LIMIT),
            'more' => max(0, count($lines) - self::LINE_LIMIT),
        ];
    }
}
