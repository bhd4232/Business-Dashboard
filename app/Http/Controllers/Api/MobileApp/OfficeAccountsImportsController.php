<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Accounts\PurchaseSummary;
use App\Models\Company;
use App\Models\LandedCostLine;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\LandedCostService;
use App\Services\MobileAppStaffAccess;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CEO Accounts, phase 2: the money of each import (docs/mobile-app/ACCOUNTS-PLAN.md "ধাপ ২").
 * Read only. Every figure is one the ERP already keeps or works out:
 * - the purchase's own invoice money (subtotal, discount, VAT, total_amount, paid_amount,
 *   due_amount, payment_method_summary), as the web purchase page's Totals;
 * - its China-to-BD costs (Purchase::CHINA_TO_BD_COST_FIELDS + custom_costs,
 *   Purchase::chinaToBdCostTotal(), Purchase::landedCostTotal());
 * - each item's allocated cost and landed unit cost (purchase_items), as on the web;
 * - the LC file's landed-cost lines and worksheet (LandedCostService::worksheet()), as the
 *   web Trade Landed cost page;
 * - the product's own selling price (Product::baseSellingPrice()).
 * No new sums: the app gets the numbers side by side, never a margin worked out here.
 *
 * Who: Accounts (OfficeAccountsController::canSee) and purchasing view (the web purchase page).
 * The per-piece costs and the buying price of each item are cost-price figures:
 * only for User::canSeeCostPrice(), as the app's Selling and Accounts pages.
 * Companies: MobileAppStaffAccess::companiesFor(); another company answers 404.
 */
class OfficeAccountsImportsController extends Controller
{
    public const FILTERS = ['open', 'due', 'all'];

    public const LIST_LIMIT = 60;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected LandedCostService $landedCost,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $this->canSee($user)) {
            return $this->forbidden();
        }

        $open = $this->staffAccess->companiesFor($user);
        $wanted = (int) $request->query('company_id', 0);
        $company = $wanted > 0 ? $open->first(fn (Company $c): bool => (int) $c->getKey() === $wanted) : $open->first();

        if (! $company) {
            return $wanted > 0 ? $this->notFound() : $this->forbidden();
        }

        $filter = in_array($request->query('filter'), self::FILTERS, true) ? (string) $request->query('filter') : 'open';

        $payload = $this->context->within($company, function () use ($filter): array {
            $base = fn () => Purchase::query()->where('status', '!=', Purchase::STATUS_CANCELLED);
            $openQuery = fn () => $base()->where('status', '!=', Purchase::STATUS_RECEIVED);

            $rows = match ($filter) {
                'due' => $base()->where('due_amount', '>', 0),
                'all' => $base(),
                default => $openQuery(),
            };

            $list = $rows->with(['supplier:id,name', 'lcFile:id,purchase_id,stage'])
                ->latest('purchase_date')->latest('id')
                ->limit(self::LIST_LIMIT)
                ->get();

            return [
                'totals' => [
                    'open_count' => $openQuery()->count(),
                    'open_total' => $this->money((float) $openQuery()->sum('total_amount')),
                    'paid' => $this->money((float) $openQuery()->sum('paid_amount')),
                    'due' => $this->money((float) $base()->sum('due_amount')),
                    'due_count' => $base()->where('due_amount', '>', 0)->count(),
                ],
                'items' => $list->map(fn (Purchase $p): array => $this->row($p))->values()->all(),
            ];
        });

        return response()->json([
            'ok' => true,
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => 'BDT',
            'companies' => $open->map(fn (Company $c): array => ['id' => (int) $c->getKey(), 'name' => (string) $c->name])->values()->all(),
            'filter' => $filter,
            'can' => ['cost_price' => $user->canSeeCostPrice()],
            ...$payload,
        ]);
    }

    public function show(Request $request, int $company, int $purchase): JsonResponse
    {
        $user = $this->user($request);

        if (! $this->canSee($user)) {
            return $this->forbidden();
        }

        $open = $this->staffAccess->companiesFor($user)->first(fn (Company $c): bool => (int) $c->getKey() === $company);

        if (! $open) {
            return $this->notFound();
        }

        $canCost = $user->canSeeCostPrice();

        return $this->context->within($open, function () use ($open, $purchase, $canCost): JsonResponse {
            $record = Purchase::query()->with(['supplier:id,name', 'items.product', 'lcFile.landedCostLines'])->find($purchase);

            if (! $record) {
                return $this->notFound();
            }

            $costs = collect(Purchase::CHINA_TO_BD_COST_FIELDS)
                ->map(fn (string $label, string $field): array => ['label' => __($label), 'amount' => (float) ($record->{$field} ?? 0)])
                ->merge(collect($record->custom_costs ?? [])->map(fn (array $c): array => [
                    'label' => (string) ($c['label'] ?? ''),
                    'amount' => (float) ($c['amount'] ?? 0),
                ]))
                ->filter(fn (array $c): bool => $c['amount'] != 0.0)
                ->map(fn (array $c): array => ['label' => $c['label'], 'amount' => $this->money($c['amount'])])
                ->values()->all();

            $lc = $record->lcFile;
            $sheet = $lc ? $this->landedCost->worksheet($lc) : null;
            $sheetUnits = collect($sheet['items'] ?? [])->values();

            return response()->json([
                'ok' => true,
                'company_id' => (int) $open->getKey(),
                'company_name' => (string) $open->name,
                'currency' => 'BDT',
                'can' => ['cost_price' => $canCost],
                ...$this->row($record),
                'payment_method' => $record->payment_method_summary,
                'money' => [
                    'subtotal' => $this->money((float) $record->subtotal),
                    'discount' => $this->money((float) $record->discount),
                    'vat' => $this->money((float) $record->vat),
                    'total' => $this->money((float) $record->total_amount),
                    'paid' => $this->money((float) $record->paid_amount),
                    'due' => $this->money((float) $record->due_amount),
                ],
                // China-to-BD costs written on the purchase (web: "China to BD Costs").
                'costs' => $costs,
                'costs_total' => $this->money($record->chinaToBdCostTotal()),
                'landed_total' => $this->money($record->landedCostTotal()),
                // The Trade Portal landed-cost worksheet of the purchase's LC file, when it has one.
                'lc' => $lc ? [
                    'id' => (int) $lc->id,
                    'stage' => (string) $lc->stage,
                    'stage_label' => __(\App\Models\LcFile::STAGES[$lc->stage] ?? (string) $lc->stage),
                    'rate' => $sheet['rate'],
                    'goods_usd' => $this->money((float) $sheet['goods_usd']),
                    'goods_bdt' => $this->money((float) $sheet['goods_bdt']),
                    'lines' => collect($sheet['lines'])->map(fn (LandedCostLine $line): array => [
                        'label' => $line->displayLabel(),
                        'paid_by' => LandedCostLine::sourceLabel($line->source),
                        'amount' => $this->money((float) $line->amount),
                        'paid_on' => LocalTime::date($line->paid_on),
                    ])->values()->all(),
                    'costs' => $this->money((float) $sheet['costs']),
                    'total' => $this->money((float) $sheet['total']),
                    'per_unit' => $canCost ? $this->money((float) $sheet['per_unit']) : null,
                    'applied' => $lc->landed_cost_applied_at !== null,
                ] : null,
                'items' => $record->items->values()->map(fn (PurchaseItem $item, int $i): array => [
                    'id' => (int) $item->id,
                    'product' => (string) ($item->product?->name ?? __('Deleted product')),
                    'quantity' => (int) $item->quantity,
                    // Buying price and landed costs: cost-price figures.
                    'unit_cost' => $canCost ? $this->money((float) $item->unit_cost) : null,
                    'landed_unit_cost' => $canCost ? $this->money((float) $item->landed_unit_cost) : null,
                    'lc_landed_unit' => $canCost && isset($sheetUnits[$i]) ? $this->money((float) $sheetUnits[$i]['landed_unit']) : null,
                    'selling_price' => $item->product ? $this->money($item->product->baseSellingPrice()) : null,
                ])->all(),
            ]);
        });
    }

    /**
     * GET office/accounts/purchase-summary?company_id=&month=Y-m — "ক্রয় সামারি" (owner 2027-01-02): one month's
     * buying in the owner's report style, from PurchaseSummary. Buying prices are cost-price figures, so the page
     * is only for User::canSeeCostPrice() on top of the Import money rule (403 otherwise). Month: the current one
     * unless another of the last months is asked for.
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! self::canSeeSummary($user)) {
            return $this->forbidden();
        }

        $open = $this->staffAccess->companiesFor($user);
        $wanted = (int) $request->query('company_id', 0);
        $company = $wanted > 0 ? $open->first(fn (Company $c): bool => (int) $c->getKey() === $wanted) : $open->first();

        if (! $company) {
            return $wanted > 0 ? $this->notFound() : $this->forbidden();
        }

        $now = CarbonImmutable::now(LocalTime::zone());
        $month = (string) $request->query('month', '');
        $start = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)
            ? CarbonImmutable::createFromFormat('!Y-m', $month, LocalTime::zone())
            : $now->startOfMonth();

        if ($start->greaterThan($now->startOfMonth())) {
            $start = $now->startOfMonth();
        }

        $payload = $this->context->within($company, function () use ($company, $start, $now): array {
            $summary = new PurchaseSummary($company);

            return ['months' => $summary->months($now), ...$summary->build($start, $start->endOfMonth())];
        });

        return response()->json([
            'ok' => true,
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'companies' => $open->map(fn (Company $c): array => ['id' => (int) $c->getKey(), 'name' => (string) $c->name])->values()->all(),
            'currency' => 'BDT',
            'month' => $start->format('Y-m'),
            ...$payload,
        ]);
    }

    /**
     * The Purchase summary card on the CEO home (owner 2027-01-02): this month's buying over every company the
     * person may open in the home's currency. Null for someone who may not open the page (buying prices).
     *
     * @return array{month: string, total: string, purchase_count: int, on_the_way: int, companies: int}|null
     */
    public static function homeCard(User $user, string $currency): ?array
    {
        if (! self::canSeeSummary($user)) {
            return null;
        }

        $now = CarbonImmutable::now(LocalTime::zone());
        $total = 0.0;
        $count = $onTheWay = $companies = 0;

        foreach (app(MobileAppStaffAccess::class)->companiesFor($user) as $company) {
            if ((string) ($company->currency ?: 'BDT') !== $currency) {
                continue;
            }
            $companies++;
            $month = app(CompanyContext::class)->within($company, fn (): array => (new PurchaseSummary($company))->monthTotal($now->startOfMonth(), $now->endOfMonth()));
            $total += $month['total'];
            $count += $month['purchase_count'];
            $onTheWay += $month['on_the_way'];
        }

        if ($companies === 0) {
            return null;
        }

        return [
            'month' => $now->format('Y-m'),
            'total' => number_format(round($total, 2), 2, '.', ''),
            'purchase_count' => $count,
            'on_the_way' => $onTheWay,
            'companies' => $companies,
        ];
    }

    /**
     * The Purchase summary sits in Warehouse → Purchasing (owner 2027-01-02: every page in its own place): the
     * person may see purchases, and — buying prices — "See product cost price".
     */
    public static function canSeeSummary(User $user): bool
    {
        return $user->canPerformModelAbility('viewAny', Purchase::class) && $user->canSeeCostPrice();
    }

    public static function canSee(User $user): bool
    {
        return OfficeAccountsController::canSee($user) && $user->canPerformModelAbility('viewAny', Purchase::class);
    }

    /** @return array<string, mixed> */
    protected function row(Purchase $p): array
    {
        return [
            'id' => (int) $p->id,
            'number' => (string) $p->purchase_number,
            'supplier' => $p->supplier?->name,
            'date' => LocalTime::date($p->purchase_date),
            'status' => (string) $p->status,
            'status_label' => __(Purchase::STATUSES[$p->status] ?? (string) $p->status),
            'lc_stage_label' => $p->lcFile ? __(\App\Models\LcFile::STAGES[$p->lcFile->stage] ?? (string) $p->lcFile->stage) : null,
            'total' => $this->money((float) $p->total_amount),
            'paid' => $this->money((float) $p->paid_amount),
            'due' => $this->money((float) $p->due_amount),
        ];
    }

    protected function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        return $user;
    }

    protected function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }
}
