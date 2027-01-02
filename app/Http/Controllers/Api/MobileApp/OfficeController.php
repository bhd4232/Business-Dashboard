<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Office\AllCompaniesFigures;
use App\Ims\Warehouse\ImportAlerts;
use App\Models\Company;
use App\Models\InvestmentProject;
use App\Models\InvestorGroup;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Shipment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ImsOfficeCompanies;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The office side of the IMS Android app (docs/mobile-app/ARCHITECTURE.md
 * §3.2). Every figure comes from AllCompaniesFigures, the same reader as the
 * office's "All companies" page: company by company under that company's own
 * context, over the companies this person may open (ImsOfficeCompanies), and
 * added up per currency, never across currencies. Money is sent as decimal
 * strings; the app does no money maths.
 */
class OfficeController extends Controller
{
    public function __construct(
        protected ImsOfficeCompanies $companies,
        protected AllCompaniesFigures $figures,
        protected CompanyContext $context,
    ) {}

    /**
     * The Accounts card: money in every bank / cash / mobile account of the companies the person may
     * open, and today's money in and out (moves between own accounts not counted), as the Accounts
     * Center adds them up. Companies keeping another currency are left out of the sum.
     *
     * @return array{companies: int, total: string, in_today: string, out_today: string}|null
     */
    protected function accountsCard(Request $request, string $currency): ?array
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        if (! OfficeAccountsController::canSee($user)) {
            return null;
        }

        $today = \Carbon\CarbonImmutable::instance(\App\Support\LocalTime::now())->startOfDay();
        $total = $in = $out = 0.0;
        $count = 0;
        // The companies the Accounts Center opens (every ERP company the person may open, as Warehouse).
        foreach (app(\App\Services\MobileAppStaffAccess::class)->companiesFor($user) as $company) {
            if ((string) ($company->currency ?: 'BDT') !== $currency) {
                continue;
            }
            $count++;
            [$t, $i, $o] = $this->context->within($company, function () use ($today): array {
                $book = app(\App\Services\TradeCashBookService::class);
                $day = $book->between($today, $today);

                return [(float) $book->accounts()->sum(fn (\App\Models\Account $a): float => $a->balance()), $day['in'], $day['out']];
            });
            $total += $t;
            $in += $i;
            $out += $o;
        }

        return ['companies' => $count, 'total' => $this->money($total), 'in_today' => $this->money($in), 'out_today' => $this->money($out)];
    }

    /** O1 CEO home: the four tiles (including live O20 Warehouse and O21 Website status) and the to-do count. */
    public function home(Request $request): JsonResponse
    {
        $build = function () use ($request): array {
            [$rows, $totals, $currency] = $this->read($request);
            $todo = $this->todo($rows);
            [$inStock, $inTransit] = $this->warehouseStatus($request);

            return [
                'ok' => true,
                'currency' => $currency,
                'investment_pool' => $this->money($totals[$currency]['capital_at_work'] ?? 0),
                'office_pending' => array_sum(array_column($todo, 'count')),
                'todo' => $todo,
                // The same lines, company by company, for the Approvals company tabs (owner 2026-12-10).
                'todo_by_company' => $this->todoByCompany($rows),
                'warehouse_in_stock' => $inStock,
                'warehouse_in_transit' => $inTransit,
                'website_online' => OfficeWebsiteController::anyOnline($this->openCompanies($request)),
                // The Accounts card under the four tiles (owner 2026-12-26): null for someone who may not see accounts.
                'accounts' => $this->accountsCard($request, $currency),

                // CEO Quotations card under the four tiles (owner 2026-12-26); null without crm.view.
                'quotations' => app(OfficeCeoQuotationsController::class)->homeBlock($request->attributes->get('mobile_app_user')),
                // "ক্রয় সামারি" card (owner 2027-01-02): this month's buying; null without Import money and cost price.
                'purchases' => OfficeAccountsImportsController::homeCard($request->attributes->get('mobile_app_user'), $currency),
                // Business health and today's sales, for the CEO's 5-second look (CEO-007/025, owner 2026-12-10).
                ...$this->health($request, $todo),
                'companies' => count($rows),
                'company_options' => $this->companyOptions($request),
                'selected_company' => $this->selectedCompanyId($request),
            ];
        };

        $ttl = app()->runningUnitTests()
            ? (int) config('ims.mobile_home_cache_seconds_in_tests', 0)
            : (int) config('ims.mobile_home_cache_seconds', 20);

        if ($ttl > 0 && ! $request->boolean('fresh')) {
            /** @var User $user */
            $user = $request->attributes->get('mobile_app_user');
            $openIds = $this->openCompanies($request)->modelKeys();
            sort($openIds);
            $cacheKey = sprintf(
                'mobile_app:office_home:u%d:c%s:o%s:l%s',
                (int) $user->getKey(),
                (string) ($this->selectedCompanyId($request) ?? 'all'),
                implode(',', $openIds),
                app()->getLocale(),
            );

            return response()->json(Cache::remember($cacheKey, now()->addSeconds($ttl), $build));
        }

        return response()->json($build());
    }

    /**
     * O20 live Warehouse tile (docs/mobile-app/STOCK-API-PLAN.md §3):
     * - in_stock: any active product with stock > 0 in the user's open companies.
     * - in_transit: any active import purchase between China purchased and Warehouse unloaded,
     *   or any booked/shipped/in_transit/customs shipment.
     *
     * @return array{0: bool, 1: bool}
     */
    protected function warehouseStatus(Request $request): array
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $inStock = false;
        $inTransit = false;
        $transitPurchaseStatuses = Purchase::ALL_OPEN_FLOW_STATUSES;
        $transitShipmentStatuses = ['booked', 'shipped', 'in_transit', 'customs'];

        foreach ($this->openCompanies($request) as $company) {
            if ($inStock && $inTransit) {
                break;
            }
            $this->context->within($company, function () use (&$inStock, &$inTransit, $transitPurchaseStatuses, $transitShipmentStatuses): void {
                if (! $inStock) {
                    $inStock = Product::query()->where('is_active', true)->where('stock', '>', 0)->exists();
                }
                if (! $inTransit) {
                    $inTransit = Purchase::query()->whereIn('status', $transitPurchaseStatuses)->exists()
                        || Shipment::query()->whereIn('status', $transitShipmentStatuses)->exists();
                }
            });
        }

        return [$inStock, $inTransit];
    }

    /**
     * Business health the way ERP dashboards show it: one traffic light per
     * area and a short list of alerts, worst first. Rules (owner 2026-12-10,
     * "as industrial ERPs do"):
     * - Imports: red when goods sit at the port past the free days, or an import
     *   is 7+ days past its ETA; amber when any import is past its ETA.
     * - Stock: red when a product with a re-order level has run out; amber when
     *   any product is at or below its re-order level.
     * - Approvals: red when something waited longer than the 48-hour target;
     *   amber when anything waits.
     * - Capital: amber when capital has to be paid back within 7 days.
     * Overall = the worst area. Areas this person may not see are left out.
     *
     * @param  list<array{key: string, count: int, oldest_at?: string|null}>  $todo
     * @return array{health: array<string, mixed>, sales_today: list<array{currency: string, amount: string, orders: int}>}
     */
    protected function health(Request $request, array $todo): array
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $today = CarbonImmutable::today();
        $alerts = [];
        $areas = [];

        $late = 0;
        $lateMaxDays = 0;
        $portOverdue = 0;
        $portMaxDays = 0;
        $lowStock = 0;
        $outOfStock = 0;
        $sales = [];

        $canImports = $user->hasPermission('purchasing.view');
        $canStock = $user->hasPermission('inventory.view');
        $canSales = $user->hasPermission('sales.view');

        foreach ($this->openCompanies($request) as $company) {
            $currency = strtoupper((string) ($company->currency ?: 'BDT'));
            $this->context->within($company, function () use ($canImports, $canStock, $canSales, $today, $currency, &$late, &$lateMaxDays, &$portOverdue, &$portMaxDays, &$lowStock, &$outOfStock, &$sales): void {
                if ($canImports) {
                    $open = Purchase::query()->with(ImportAlerts::RELATIONS)->whereIn('status', OfficeWarehouseController::IN_TRANSIT_STATUSES)->get();
                    foreach ($open as $purchase) {
                        $alert = ImportAlerts::for($purchase, $today);
                        if ($alert['late']) {
                            $late++;
                            $lateMaxDays = max($lateMaxDays, $alert['days_late']);
                        }
                        if ($alert['port_overdue']) {
                            $portOverdue++;
                            $portMaxDays = max($portMaxDays, $alert['days_at_port']);
                        }
                    }
                }

                if ($canStock) {
                    $lowStock += Product::query()->where('is_active', true)->where('reorder_level', '>', 0)->whereColumn('stock', '<=', 'reorder_level')->where('stock', '>', 0)->count();
                    $outOfStock += Product::query()->where('is_active', true)->where('reorder_level', '>', 0)->where('stock', '<=', 0)->count();
                }

                if ($canSales) {
                    $row = Order::query()->whereIn('status', Order::ACCOUNTED_STATUSES)->whereDate('order_date', $today->toDateString())
                        ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as amount')->first();
                    $sales[$currency] ??= ['amount' => 0.0, 'orders' => 0];
                    $sales[$currency]['amount'] += (float) ($row->amount ?? 0);
                    $sales[$currency]['orders'] += (int) ($row->orders ?? 0);
                }
            });
        }

        if ($canImports) {
            $areas['imports'] = $portOverdue > 0 || $lateMaxDays >= 7 ? 'red' : ($late > 0 ? 'amber' : 'green');
            if ($portOverdue > 0) {
                $alerts[] = ['key' => 'port_overdue', 'tone' => 'red', 'count' => $portOverdue, 'days' => $portMaxDays];
            }
            if ($late > 0) {
                $alerts[] = ['key' => 'imports_late', 'tone' => $lateMaxDays >= 7 ? 'red' : 'amber', 'count' => $late, 'days' => $lateMaxDays];
            }
        }

        if ($canStock) {
            $areas['stock'] = $outOfStock > 0 ? 'red' : ($lowStock > 0 ? 'amber' : 'green');
            if ($outOfStock > 0) {
                $alerts[] = ['key' => 'out_of_stock', 'tone' => 'red', 'count' => $outOfStock, 'days' => null];
            }
            if ($lowStock > 0) {
                $alerts[] = ['key' => 'low_stock', 'tone' => 'amber', 'count' => $lowStock, 'days' => null];
            }
        }

        $overdue = 0;
        $oldestDays = 0;
        $waiting = 0;
        $capitalDue = 0;
        foreach ($todo as $line) {
            if ($line['key'] === 'capital_returns') {
                $capitalDue += (int) $line['count'];

                continue;
            }
            $waiting += (int) $line['count'];
            if (! empty($line['oldest_at'])) {
                $days = (int) CarbonImmutable::parse($line['oldest_at'])->startOfDay()->diffInDays($today);
                $oldestDays = max($oldestDays, $days);
                if ($days > ImportAlerts::APPROVAL_SLA_DAYS) {
                    $overdue += (int) $line['count'];
                }
            }
        }
        $areas['approvals'] = $overdue > 0 ? 'red' : ($waiting > 0 ? 'amber' : 'green');
        if ($overdue > 0) {
            $alerts[] = ['key' => 'approvals_overdue', 'tone' => 'red', 'count' => $overdue, 'days' => $oldestDays];
        }
        $areas['capital'] = $capitalDue > 0 ? 'amber' : 'green';
        if ($capitalDue > 0) {
            $alerts[] = ['key' => 'capital_due', 'tone' => 'amber', 'count' => $capitalDue, 'days' => null];
        }

        usort($alerts, fn (array $a, array $b): int => ($a['tone'] === 'red' ? 0 : 1) <=> ($b['tone'] === 'red' ? 0 : 1));
        $overall = in_array('red', $areas, true) ? 'red' : (in_array('amber', $areas, true) ? 'amber' : 'green');

        return [
            'health' => [
                'status' => $overall,
                'areas' => $areas,
                'alerts' => $alerts,
                'port_free_days' => ImportAlerts::PORT_FREE_DAYS,
                'approval_sla_days' => ImportAlerts::APPROVAL_SLA_DAYS,
            ],
            'sales_today' => $canSales
                ? collect($sales)->map(fn (array $v, string $c): array => ['currency' => $c, 'amount' => $this->money($v['amount']), 'orders' => $v['orders']])->values()->all()
                : [],
        ];
    }

    /** O2 Investment Center. */
    public function investment(Request $request): JsonResponse
    {
        [$rows, $totals] = $this->read($request);

        $profitPaid = [];

        foreach ($rows as $row) {
            $profitPaid[$row['currency']] = ($profitPaid[$row['currency']] ?? 0) + (float) $row['profit_paid_this_month'];
        }

        $byCurrency = [];

        foreach ($totals as $currency => $sum) {
            $byCurrency[] = [
                'currency' => $currency,
                'invested' => $this->money($sum['invested']),
                'capital_at_work' => $this->money($sum['capital_at_work']),
                'received_this_month' => $this->money($sum['received_this_month']),
                'profit_paid_this_month' => $this->money($profitPaid[$currency] ?? 0),
                'payouts_due' => $this->money($sum['payouts_due']),
                'payouts_due_count' => (int) $sum['payouts_due_count'],
            ];
        }

        // How many groups and projects run now, for the tappable "Running" tiles (owner 2026-12-10).
        $running = ['groups' => 0, 'projects' => 0];

        foreach ($rows as $row) {
            app(CompanyContext::class)->within($row['company'], function () use (&$running): void {
                $running['groups'] += InvestorGroup::query()->where('status', 'running')->count();
                $running['projects'] += InvestmentProject::query()->where('status', 'running')->count();
            });
        }

        return response()->json([
            'ok' => true,
            'company_options' => $this->companyOptions($request),
            'selected_company' => $this->selectedCompanyId($request),
            'running_groups' => $running['groups'],
            'running_projects' => $running['projects'],
            'totals' => $byCurrency,
            'companies' => array_map(fn (array $row): array => [
                'id' => (int) $row['company']->getKey(),
                'name' => (string) $row['company']->name,
                'currency' => $row['currency'],
                'capital_at_work' => $this->money($row['capital_at_work']),
                'new_investors' => (int) $row['new_investors'],
                'waiting' => array_sum(array_column($row['waiting'], 'count')),
            ], $rows),
        ]);
    }

    /** O7 the to-do list, all companies together, plus the same lines company by company. */
    public function todoList(Request $request): JsonResponse
    {
        [$rows] = $this->read($request);

        return response()->json(['ok' => true, 'items' => $this->todo($rows), 'by_company' => $this->todoByCompany($rows)]);
    }

    /** C8 Notifications: the staff member's own (the bell of the web panels), newest first. */
    public function notifications(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        return response()->json([
            'ok' => true,
            'items' => $user->notifications()->latest()->limit(100)->get()->map(fn ($notification): array => [
                'id' => (string) $notification->getKey(),
                ...$this->notificationText($notification->data),
                'read' => $notification->read_at !== null,
                'created_at' => $notification->created_at?->toIso8601String(),
                // Which app page a tap opens (approvals, warehouse, proposals, courier); null = none (CEO-008).
                'target' => $notification->data['viewData']['app_target'] ?? null,
                'company_id' => isset($notification->data['viewData']['company_id']) ? (int) $notification->data['viewData']['company_id'] : null,
            ])->values()->all(),
        ]);
    }

    /** Marks one of this person's notifications read (a tap on the phone, CEO-030). */
    public function readNotification(Request $request, string $notification): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $user->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->json(['ok' => true]);
    }

    /** Marks all of this person's notifications read ("Mark all read" on the phone, CEO-030). */
    public function readAllNotifications(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $user->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /**
     * The title and body the phone shows. A server alert for the tech team (a failed deploy or
     * backup step, DeploymentErrorAlert) gets a plain title instead of its technical source
     * (CEO-030); the source stays in the body so the tech team can still find it on the website.
     *
     * @param  array<string, mixed>  $data
     * @return array{title: string, body: string}
     */
    protected function notificationText(array $data): array
    {
        if (($data['kind'] ?? null) === 'deployment-error') {
            return [
                'title' => __('Server alert for the tech team'),
                'body' => __('A background server task had a problem (:task). Business data is not affected by this alert. The full log is on the website under Deploy Error Logs.', ['task' => (string) ($data['source'] ?? '')]),
            ];
        }

        return ['title' => (string) ($data['title'] ?? ''), 'body' => (string) ($data['body'] ?? '')];
    }

    /** C11 Company picker: every company this person may open, for the chips on the top of the pages. */
    protected function companyOptions(Request $request): array
    {
        return $this->companies->for($request->attributes->get('mobile_app_user'))
            ->map(fn ($company): array => ['id' => (int) $company->getKey(), 'name' => (string) $company->name])
            ->values()
            ->all();
    }

    /** The company chosen with ?company=<id>, only when this person may open it; null = all of them. */
    protected function selectedCompanyId(Request $request): ?int
    {
        $id = (int) $request->query('company', 0);

        return $id > 0 && $this->companies->for($request->attributes->get('mobile_app_user'))->contains(fn ($company): bool => (int) $company->getKey() === $id)
            ? $id
            : null;
    }

    /** The companies the figures are read from: the chosen one, else every company this person may open. */
    protected function openCompanies(Request $request)
    {
        $open = $this->companies->for($request->attributes->get('mobile_app_user'));
        $id = $this->selectedCompanyId($request);

        return $id === null ? $open : $open->filter(fn ($company): bool => (int) $company->getKey() === $id)->values();
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, array<string, mixed>>, 2: string} */
    protected function read(Request $request): array
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $rows = $this->figures->perCompany($this->openCompanies($request));
        $totals = $this->figures->totals($rows);

        // The main currency: taka when any company uses it, else the first one.
        $currency = array_key_exists('BDT', $totals) ? 'BDT' : (array_key_first($totals) ?? 'BDT');

        return [$rows, $totals, $currency];
    }

    /**
     * The "what to do today" lines of every company, the same keys added together.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{key: string, label: string, count: int, tone: string}>
     */
    protected function todo(array $rows): array
    {
        $items = [];

        foreach ($rows as $row) {
            foreach ($row['waiting'] as $line) {
                $key = (string) $line['key'];
                $items[$key] ??= ['key' => $key, 'label' => (string) $line['label'], 'count' => 0, 'tone' => (string) $line['tone'], 'oldest_at' => null];
                $items[$key]['count'] += (int) $line['count'];
                // The oldest item across companies: the earliest "waiting since".
                $since = $line['oldest_at'] ?? null;
                if ($since !== null && ($items[$key]['oldest_at'] === null || $since < $items[$key]['oldest_at'])) {
                    $items[$key]['oldest_at'] = $since;
                }
            }
        }

        return array_values($items);
    }

    /**
     * The same "what to do today" lines, kept per company (no adding together), for the
     * Approvals company tabs. Only companies with something waiting are listed, and only
     * lines with a count; the rows come from the same reader and the same open companies
     * as todo(), so no company this person may not open can appear.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{company_id: int, company_name: string, items: list<array<string, mixed>>}>
     */
    protected function todoByCompany(array $rows): array
    {
        $companies = [];

        foreach ($rows as $row) {
            $items = [];

            foreach ($row['waiting'] as $line) {
                if ((int) $line['count'] <= 0) {
                    continue;
                }

                $items[] = [
                    'key' => (string) $line['key'],
                    'label' => (string) $line['label'],
                    'count' => (int) $line['count'],
                    'tone' => (string) $line['tone'],
                    'oldest_at' => $line['oldest_at'] ?? null,
                    'company_id' => (int) $row['company']->getKey(),
                    'company_name' => (string) $row['company']->name,
                ];
            }

            if ($items !== []) {
                $companies[] = [
                    'company_id' => (int) $row['company']->getKey(),
                    'company_name' => (string) $row['company']->name,
                    'items' => $items,
                ];
            }
        }

        return $companies;
    }

    protected function money(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
