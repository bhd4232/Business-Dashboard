<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Filament\Reseller\Pages\PayoutAccounts;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerCommission;
use App\Models\ResellerExpense;
use App\Models\ResellerPayoutAccount;
use App\Models\ResellerPayoutRequest;
use App\Models\ResellerProduct;
use App\Services\ResellerBalanceStatementService;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOwnCourierService;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use App\Support\PayoutAccountMask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The reseller's balances, withdrawals and dashboard figures. Owner only: staff logins never reach it. */
class MoneyController extends ResellerApiController
{
    private const LATEST = 30;

    public function __construct(
        protected ResellerCommissionService $commissions,
        protected ResellerOwnCourierService $courier,
    ) {}

    public function show(Request $request, ResellerBalanceStatementService $statement): JsonResponse
    {
        $reseller = $this->reseller($request);
        $balances = $this->commissions->balances($reseller);

        return response()->json(['data' => [
            'available' => $balances['available'],
            'pending' => $balances['pending'],
            'in_process' => $balances['in_process'],
            'deposit' => $this->courier->depositBalance($reseller),
            'minimum' => $this->minimum($reseller),
            // Account numbers leave the ERP masked; a withdrawal names a saved account by its id.
            'accounts' => $reseller->resellerPayoutAccounts()->orderByDesc('is_default')->orderBy('id')->get()->map(fn (ResellerPayoutAccount $account): array => [
                'id' => (int) $account->getKey(),
                'method' => $account->method,
                'number' => PayoutAccountMask::mask($account->method, $account->account_details),
                'is_default' => $account->is_default,
            ])->all(),
            'withdrawals' => $reseller->resellerPayoutRequests()->latest()->latest('id')->limit(self::LATEST)->get()->map(fn (ResellerPayoutRequest $payout): array => [
                'id' => (int) $payout->getKey(),
                'amount' => (float) $payout->amount,
                'method' => $payout->method,
                'number' => PayoutAccountMask::mask($payout->method, $payout->account_details),
                'status' => $payout->status,
                'date' => $payout->created_at?->toIso8601String(),
                'reference' => $payout->payment_reference,
                // The store's note is for the reseller only when a request was rejected.
                'reason' => $payout->status === ResellerPayoutRequest::STATUS_REJECTED ? $payout->admin_note : null,
            ])->all(),
            'statement' => $statement->build($reseller)['rows']->take(self::LATEST)->map(fn (array $row): array => [
                'date' => $row['date']?->toIso8601String(),
                'part' => $row['part'],
                'text' => $row['description'],
                'order' => $row['order'],
                'amount' => $row['amount'],
                'balance' => $row['balance'],
            ])->values()->all(),
        ]]);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'max:999999999'],
            'account_id' => ['nullable', 'integer'],
            'method' => ['required_without:account_id', 'nullable', Rule::in(array_keys(ResellerPayoutRequest::METHODS))],
            'account_details' => ['required_without:account_id', 'nullable', 'string', 'max:500'],
            'save_account' => ['nullable', 'boolean'],
        ]);
        $reseller = $this->reseller($request);

        return $this->once($request, 'withdrawal', function () use ($reseller, $data): array {
            $amount = round((float) $data['amount'], 2);
            $minimum = $this->minimum($reseller);

            if ($amount < $minimum) {
                throw ValidationException::withMessages(['amount' => __('The minimum withdrawal is :amount.', ['amount' => MoneyFormatter::screenNumber($minimum)])]);
            }

            $saved = isset($data['account_id']) ? $reseller->resellerPayoutAccounts()->find($data['account_id']) : null;

            if (isset($data['account_id']) && ! $saved) {
                throw ValidationException::withMessages(['account_id' => __('Choose where to send the money.')]);
            }

            $method = $saved?->method ?? $data['method'];
            $details = $saved?->account_details ?? trim($data['account_details']);
            $payout = $this->commissions->requestPayout($reseller, $amount, $method, $details);

            if (! $payout) {
                throw ValidationException::withMessages(['amount' => __('The amount is more than your available balance.')]);
            }

            if (! $saved && ($data['save_account'] ?? false)) {
                PayoutAccounts::remember($reseller, $method, $details);
            }

            return ['id' => (int) $payout->getKey(), 'amount' => (float) $payout->amount];
        });
    }

    /** The home page's figures, with the current year month by month. */
    public function dashboard(Request $request, OrderController $orders): JsonResponse
    {
        $reseller = $this->reseller($request);
        $balances = $this->commissions->balances($reseller);
        $account = $reseller->resellerPayoutAccounts()->where('is_default', true)->first();
        $year = $this->year($reseller);

        return response()->json(['data' => [
            'name' => $reseller->name,
            'store_name' => $reseller->resellerStoreName(),
            'store_label' => $reseller->storx_label,
            'store_url' => $reseller->resellerStoreUrl(),
            'member_since' => $reseller->created_at?->toIso8601String(),
            'level' => $reseller->resellerLevel?->name,
            'return_charge' => $reseller->resellerReturnCharge(),
            'minimum' => $this->minimum($reseller),
            'payout_account' => $account ? ['method' => $account->method, 'number' => PayoutAccountMask::mask($account->method, $account->account_details)] : null,
            'available' => $balances['available'],
            'shipping' => $reseller->resellerOrders()->getQuery()->inWorkflowStage(Order::STAGE_SHIPPING)->count(),
            'listed' => ResellerProduct::query()->where('customer_id', $reseller->getKey())->where('is_active', true)->count(),
            'totals' => [
                'pending' => $balances['pending'],
                'earned' => $balances['earned'],
                'withdrawn' => $balances['withdrawn'],
                'expense' => round((float) ResellerExpense::query()->where('customer_id', $reseller->getKey())->sum('amount'), 2),
            ],
            'year' => $year,
            'customers' => $orders->regularCustomers($reseller),
            'orders' => $reseller->resellerOrders()->with(['customer', 'items.product', 'items.productVariant', 'resellerCommission'])
                ->latest('order_date')->latest('id')->limit(4)->get()
                ->map(fn (Order $order): array => $orders->summary($order, false))->all(),
        ]]);
    }

    /**
     * Sales, profit and expenses of each month of this year, counted as the portal's Profit report counts them:
     * sales and profit by the order's date, expenses by the date the reseller gave.
     *
     * @return array<string, mixed>
     */
    protected function year(Customer $reseller): array
    {
        $year = Carbon::now(LocalTime::zone())->year;
        $between = [$year.'-01-01', $year.'-12-31'];
        $months = ['sales' => array_fill(0, 12, 0.0), 'profit' => array_fill(0, 12, 0.0), 'expense' => array_fill(0, 12, 0.0)];

        $reseller->resellerOrders()
            ->whereIn('status', Order::ACCOUNTED_STATUSES)->whereDate('order_date', '>=', $between[0])->whereDate('order_date', '<=', $between[1])
            ->with('items')->chunkById(500, function ($chunk) use (&$months): void {
                foreach ($chunk as $order) {
                    $months['sales'][$order->order_date->month - 1] += $order->buyerTotal();
                }
            });

        ResellerCommission::query()
            ->where('customer_id', $reseller->getKey())->where('status', '!=', ResellerCommission::STATUS_CANCELLED)
            ->whereHas('order', fn ($query) => $query->whereDate('order_date', '>=', $between[0])->whereDate('order_date', '<=', $between[1]))
            ->with('order:id,order_date')->get()
            ->each(function (ResellerCommission $commission) use (&$months): void {
                $months['profit'][$commission->order->order_date->month - 1] += (float) $commission->amount;
            });

        ResellerExpense::query()
            ->where('customer_id', $reseller->getKey())->whereDate('expense_date', '>=', $between[0])->whereDate('expense_date', '<=', $between[1])
            ->get(['amount', 'expense_date'])
            ->each(function (ResellerExpense $expense) use (&$months): void {
                $months['expense'][$expense->expense_date->month - 1] += (float) $expense->amount;
            });

        return ['year' => $year] + array_map(fn (array $values): array => [
            'total' => round(array_sum($values), 2),
            'months' => array_map(fn (float $value): float => round($value, 2), $values),
        ], $months);
    }

    protected function minimum(Customer $reseller): float
    {
        return max(0.01, $reseller->resellerMinWithdrawal());
    }
}
