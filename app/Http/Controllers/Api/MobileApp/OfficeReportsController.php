<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ERP Sales & Business Reports on the mobile app
 * (docs/mobile-app/ERP-MODULES.md §4).
 *
 * Every KPI comes from ReportService::dashboardSummary() and salesTotals(),
 * calculated per company in its own currency (never summed across currencies).
 */
class OfficeReportsController extends Controller
{
    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected ReportService $reports,
    ) {}

    public function sales(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('reports.view') && ! $user->hasPermission('finance.dashboard')) {
            return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
        }

        $period = (string) $request->query('period', 'today');
        $today = now();
        $range = $period === 'range' ? $this->calendarRange($request) : null;
        [$from, $to] = $range ?? match ($period) {
            'week' => [$today->copy()->subDays(6)->startOfDay(), $today->copy()->endOfDay()],
            'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfDay()],
            default => [$today->copy()->startOfDay(), $today->copy()->endOfDay()],
        };
        $period = $range !== null ? 'range' : (in_array($period, ['today', 'week', 'month'], true) ? $period : 'today');

        $companies = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $companies[] = $this->context->within($company, function () use ($company, $from, $to): array {
                $summary = $this->reports->dashboardSummary();
                $periodSales = $this->reports->salesTotals($from, $to);

                $topProducts = OrderItem::query()
                    ->selectRaw('product_id, SUM(quantity) as qty_sold, SUM(subtotal) as revenue')
                    ->whereHas('order', fn ($q) => $q
                        ->whereIn('status', Order::ACCOUNTED_STATUSES)
                        ->whereDate('order_date', '>=', $from->toDateString())
                        ->whereDate('order_date', '<=', $to->toDateString()))
                    ->with('product:id,name')
                    ->groupBy('product_id')
                    ->orderByDesc('revenue')
                    ->limit(5)
                    ->get()
                    ->map(fn (OrderItem $row): array => [
                        'name' => (string) ($row->product?->name ?? __('Product')),
                        'quantity' => (int) ($row->qty_sold ?? 0),
                        'revenue' => $this->decimal($row->revenue ?? 0),
                    ])->values()->all();

                return [
                    'company_id' => (int) $company->getKey(),
                    'company_name' => (string) $company->name,
                    'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
                    'period_sales' => $this->decimal($periodSales['total']),
                    'period_orders' => (int) $periodSales['count'],
                    'sales_today' => $this->decimal($summary['sales_today'] ?? 0),
                    'collections_today' => $this->decimal($summary['customer_payments_today'] ?? 0),
                    'expenses_today' => $this->decimal($summary['expenses_today'] ?? 0),
                    'customer_due' => $this->decimal($summary['customer_due'] ?? 0),
                    'supplier_due' => $this->decimal($summary['supplier_due'] ?? 0),
                    'account_balance' => $this->decimal($summary['account_balance'] ?? 0),
                    'low_stock_count' => (int) ($summary['low_stock_count'] ?? 0),
                    'purchases_in_progress' => (int) ($summary['purchases_in_progress'] ?? 0),
                    'storefront_pending' => (int) ($summary['storefront_pending_orders'] ?? 0),
                    'top_products' => $topProducts,
                ];
            });
        }

        return response()->json([
            'ok' => true,
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'companies' => $companies,
        ]);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /**
     * Days picked on the app's calendar (owner 2026-12-17): `from` and `to` as Y-m-d, `to` not before
     * `from`, nothing after today, at most 366 days. Anything else falls back to today.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    protected function calendarRange(Request $request): ?array
    {
        try {
            $from = Carbon::createFromFormat('!Y-m-d', (string) $request->query('from'));
            $to = Carbon::createFromFormat('!Y-m-d', (string) $request->query('to'));
        } catch (\Throwable) {
            return null;
        }

        if (! $from || ! $to || $to->lt($from) || $from->gt(now()->endOfDay()) || $from->diffInDays($to) > 366) {
            return null;
        }

        $to = $to->gt(now()) ? now() : $to;

        return [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
    }
}
