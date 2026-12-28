<?php

namespace App\Reports\Definitions;

use App\Models\Order;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportMetric;
use App\Services\CustomerDueAlertService;
use App\Support\LocalTime;
use Illuminate\Support\Collection;

class CustomerDuesReport extends ReportDefinition
{
    /** Age columns in the order they are shown; "old" is what no sale explains. */
    private const AGES = ['d0_30', 'd31_60', 'd61_90', 'd90', 'old'];

    /** @var Collection<int, array<string, mixed>>|null customers with due, in the order they were added */
    private ?Collection $customers = null;

    public function key(): string
    {
        return 'customer-dues';
    }

    public function title(): string
    {
        return __('Customer Due Report');
    }

    public function description(): string
    {
        return __('Customers with outstanding balances.');
    }

    public function group(): string
    {
        return self::GROUP_SALES;
    }

    public function icon(): string
    {
        return 'heroicon-o-user-group';
    }

    public function filename(): string
    {
        return 'customer-due-report';
    }

    public function emptyHeading(): string
    {
        return __('No customer dues found');
    }

    public function usesDateRange(): bool
    {
        return false;
    }

    public function metrics(ReportFilters $filters): array
    {
        $customers = $this->customers();
        $total = round((float) $customers->sum('due'), 2);
        $count = $customers->count();
        $over90 = round((float) $customers->sum('d90'), 2);

        return [
            ReportMetric::money('total_due', __('Total due'), $total)
                ->icon('heroicon-o-banknotes')
                ->tone($total > 0 ? 'warning' : 'gray')
                ->lead()
                ->hint(__('What customers owe now; customers in Trash are left out. It is the same figure as the Customer Due account.')),
            ReportMetric::number('customers', __('Customers with due'), $count)
                ->icon('heroicon-o-user-group'),
            ReportMetric::money('average', __('Average due'), $count > 0 ? round($total / $count, 2) : 0.0)
                ->icon('heroicon-o-calculator')
                ->hint(__('Total due divided by the number of customers with due.')),
            ReportMetric::money('over_90', __('Due older than 90 days'), $over90)
                ->icon('heroicon-o-clock')
                ->tone($over90 > 0 ? 'danger' : 'gray')
                ->sub('Old due: :amount', ['amount' => ['money', (float) $customers->sum('old')]])
                ->hint($this->ageHint()),
        ];
    }

    public function charts(ReportFilters $filters): array
    {
        $customers = $this->customers();

        return [
            ReportChart::bar('ageing', __('Due by age'))
                ->labels(array_values($this->ageLabels()))
                ->series(__('Due'), collect(self::AGES)->map(fn (string $age): float => (float) $customers->sum($age))->all(), ReportChart::COLOR_BLUE)
                ->hint($this->ageHint())
                ->wide(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        $customers = $this->customers();
        $total = (float) $customers->sum('due');
        $ages = collect($this->ageLabels())->map(function (string $label, string $age) use ($customers, $total): array {
            $amount = round((float) $customers->sum($age), 2);

            return [
                'name' => $label,
                'customers' => $customers->filter(fn (array $customer): bool => $customer[$age] > 0)->count(),
                'amount' => $amount,
                'share' => $total > 0 ? round($amount / $total * 100, 1) : 0.0,
            ];
        })->values();

        return [
            ReportBreakdown::make('ageing', __('How old the due is'))
                ->columns([
                    ReportColumn::text('name', __('Age')),
                    ReportColumn::number('customers', __('Customers')),
                    ReportColumn::money('amount', __('Due'))->sum(),
                    ReportColumn::percent('share', __('Share')),
                ])
                ->rows($total > 0 ? $ages : [])
                ->hint($this->ageHint())
                ->bar('amount'),
            ReportBreakdown::make('debtors', __('Top debtors'))
                ->columns([
                    ReportColumn::text('customer', __('Customer'))->wrap(),
                    ReportColumn::text('phone', __('Phone'))->copyable(),
                    ReportColumn::money('due', __('Due')),
                    ReportColumn::money('d90', __('Over 90 days')),
                    ReportColumn::money('old', __('Old due')),
                ])
                ->rows($customers->sortByDesc('due')->take(10)->values())
                ->bar('due'),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        $labels = $this->ageLabels();

        return [
            ReportColumn::text('customer', __('Customer')),
            ReportColumn::text('phone', __('Phone'))->copyable(),
            ReportColumn::text('email', __('Email'))->copyable(),
            ...array_map(fn (string $age): ReportColumn => ReportColumn::money($age, $labels[$age])->sum(), self::AGES),
            ReportColumn::money('due', __('Due'))->sum(),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        return $this->customers();
    }

    public function screenSort(): ?array
    {
        return ['due', 'desc'];
    }

    /** @return array<string, string> */
    private function ageLabels(): array
    {
        return [
            'd0_30' => __('0–30 days'),
            'd31_60' => __('31–60 days'),
            'd61_90' => __('61–90 days'),
            'd90' => __('Over 90 days'),
            'old' => __('Old due'),
        ];
    }

    private function ageHint(): string
    {
        return __('Ages are counted from the sale date of orders still due. A payment not tied to an order is taken against the oldest due first, so the ages are approximate. What no sale explains is old due, such as the balance brought in from the old books.');
    }

    /**
     * @return Collection<int, array<string, mixed>> each customer with due and how old it is
     */
    private function customers(): Collection
    {
        if ($this->customers !== null) {
            return $this->customers;
        }

        $due = app(CustomerDueAlertService::class)->query()->orderBy('id')->toBase();
        $customers = (clone $due)->get(['id', 'name', 'phone', 'email', 'current_balance']);

        $since = fn (int $days): string => LocalTime::now()->subDays($days)->toDateString();

        // One query for every customer's unpaid sales, split by how long ago they were made.
        $sales = Order::query()
            ->whereIn('status', Order::ACCOUNTED_STATUSES)
            ->where('due_amount', '>', 0)
            ->whereIn('customer_id', app(CustomerDueAlertService::class)->query()->select('customers.id'))
            ->toBase()
            ->groupBy('customer_id')
            ->selectRaw(
                'customer_id, '
                .'sum(case when order_date >= ? then due_amount else 0 end) as d0_30, '
                .'sum(case when order_date < ? and order_date >= ? then due_amount else 0 end) as d31_60, '
                .'sum(case when order_date < ? and order_date >= ? then due_amount else 0 end) as d61_90, '
                .'sum(case when order_date < ? then due_amount else 0 end) as d90',
                [$since(30), $since(30), $since(60), $since(60), $since(90), $since(90)],
            )
            ->get()
            ->keyBy('customer_id');

        return $this->customers = $customers->map(function (object $customer) use ($sales): array {
            $balance = round((float) $customer->current_balance, 2);
            $row = [
                'customer' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'due' => $balance,
            ];

            // The newest sales are still owed first: whatever was paid without naming an order settled older due.
            $left = $balance;

            foreach (['d0_30', 'd31_60', 'd61_90', 'd90'] as $age) {
                $row[$age] = round(min($left, (float) ($sales->get($customer->id)?->{$age} ?? 0)), 2);
                $left = round($left - $row[$age], 2);
            }

            $row['old'] = $left;

            return $row;
        })->values();
    }
}
