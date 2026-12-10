<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Office\AllCompaniesFigures;
use App\Models\Company;
use App\Models\InvestmentProject;
use App\Models\InvestorGroup;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Shipment;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ImsOfficeCompanies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    /** O1 CEO home: the four tiles (including live O20 Warehouse and O21 Website status) and the to-do count. */
    public function home(Request $request): JsonResponse
    {
        [$rows, $totals, $currency] = $this->read($request);
        $todo = $this->todo($rows);
        [$inStock, $inTransit] = $this->warehouseStatus($request);

        return response()->json([
            'ok' => true,
            'currency' => $currency,
            'investment_pool' => $this->money($totals[$currency]['capital_at_work'] ?? 0),
            'office_pending' => array_sum(array_column($todo, 'count')),
            'todo' => $todo,
            'warehouse_in_stock' => $inStock,
            'warehouse_in_transit' => $inTransit,
            'website_online' => OfficeWebsiteController::anyOnline($this->openCompanies($request)),
            'companies' => count($rows),
            'company_options' => $this->companyOptions($request),
            'selected_company' => $this->selectedCompanyId($request),
        ]);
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
        $transitPurchaseStatuses = [
            Purchase::STATUS_CHINA_PURCHASED,
            Purchase::STATUS_FACTORY_PICKUP,
            Purchase::STATUS_CHINA_PORT_SHIPPED,
            Purchase::STATUS_CHITTAGONG_ARRIVED,
            Purchase::STATUS_CHITTAGONG_UNLOADED,
            Purchase::STATUS_IN_TRANSIT_TO_WAREHOUSE,
            Purchase::STATUS_WAREHOUSE_UNLOADED,
        ];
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

    /** O7 the to-do list, all companies together. */
    public function todoList(Request $request): JsonResponse
    {
        [$rows] = $this->read($request);

        return response()->json(['ok' => true, 'items' => $this->todo($rows)]);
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
                'title' => (string) ($notification->data['title'] ?? ''),
                'body' => (string) ($notification->data['body'] ?? ''),
                'read' => $notification->read_at !== null,
                'created_at' => $notification->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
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
                $items[$key] ??= ['key' => $key, 'label' => (string) $line['label'], 'count' => 0, 'tone' => (string) $line['tone']];
                $items[$key]['count'] += (int) $line['count'];
            }
        }

        return array_values($items);
    }

    protected function money(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
