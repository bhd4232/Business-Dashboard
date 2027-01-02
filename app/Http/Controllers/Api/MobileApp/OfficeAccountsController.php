<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Accounts\AccountsFigures;
use App\Models\Account;
use App\Models\Company;
use App\Models\Expense;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Services\MobileAppStaffAccess;
use App\Services\ReportExportService;
use App\Services\TradeCashBookService;
use App\Support\BanglaPdf;
use App\Support\LocalTime;
use App\Support\MemoryLimit;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The CEO's Accounts Center (owner 2026-12-26, docs/mobile-app/ACCOUNTS-PLAN.md): one company's
 * money, its banks / cash / mobile-banking accounts, and the web Cash Book's three money actions
 * (move money between own accounts, pay a supplier, record a cost) with the account picked from a
 * list. No bank integration (owner 2026-12-26). The figures come from AccountsFigures, the
 * actions go through TradeCashBookService with its own checks, and each action needs the ERP
 * permission of the record it makes.
 */
class OfficeAccountsController extends Controller
{
    /** The ERP report files offered on the page (keys of the web Reports page). */
    public const REPORTS = ['expenses', 'ledger', 'customer-dues', 'supplier-dues', 'profit'];

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected AccountsFigures $figures,
        protected TradeCashBookService $book,
    ) {}

    /**
     * GET office/accounts?company_id=&period=: the Accounts Center page. With no company_id it opens
     * the person's default company when they may open it, else the first.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $open = $this->staffAccess->companiesFor($user);
        $asked = (int) $request->query('company_id', 0);
        if ($asked === 0) {
            $default = (int) ($user->defaultCompany()?->getKey() ?? 0);
            $asked = (int) (($open->first(fn (Company $c): bool => (int) $c->getKey() === $default) ?? $open->first())?->getKey() ?? 0);
        }

        return $this->inCompany($request, $asked, function (Company $company, User $user) use ($request, $open): JsonResponse {
            [$period, $from, $to] = AccountsFigures::range($request->query('period'), $request->query('from'), $request->query('to'));
            $data = $this->figures->overview($from, $to);

            return response()->json([
                'ok' => true,
                ...$this->head($company, $period, $from, $to),
                'money' => $this->money($data['money']),
                // Stock value (and net worth, which holds it) is worked out from cost prices (User::canSeeCostPrice()).
                'position' => [
                    ...$this->money($data['position']),
                    'stock' => $user->canSeeCostPrice() ? $this->decimal($data['position']['stock']) : null,
                    'net' => $user->canSeeCostPrice() ? $this->decimal($data['position']['net']) : null,
                ],
                // Profit is a cost figure: only for someone who may see cost prices (the web Profit report's rule).
                'profit' => $user->canSeeCostPrice() ? $this->decimal($data['profit']) : null,
                'kinds' => array_map(fn (array $k): array => [...$k, 'in' => $this->decimal($k['in']), 'out' => $this->decimal($k['out'])], $data['kinds']),
                'costs' => array_map(fn (array $c): array => [...$c, 'amount' => $this->decimal($c['amount'])], $data['costs']),
                'accounts' => array_map(fn (array $a): array => $this->accountRow($a), $data['accounts']),
                'attention' => [
                    'below_zero' => array_map(fn (array $a): array => $this->accountRow($a), $data['attention']['below_zero']),
                    'vouchers' => [...$data['attention']['vouchers'], 'amount' => $this->decimal($data['attention']['vouchers']['amount'])],
                    'suppliers' => [...$data['attention']['suppliers'], 'amount' => $this->decimal($data['attention']['suppliers']['amount'])],
                    'customers' => [...$data['attention']['customers'], 'amount' => $this->decimal($data['attention']['customers']['amount'])],
                ],
                'can' => $this->can($user),
                'companies' => $open->map(fn (Company $c): array => [
                    'id' => (int) $c->getKey(),
                    'name' => (string) $c->name,
                    'currency' => (string) ($c->currency ?: 'BDT'),
                    'logo_url' => OfficeWebsiteController::logoUrl($c),
                ])->values()->all(),
            ]);
        });
    }

    /** GET office/accounts/{company}/accounts/{account}?period=: one bank / cash / mobile account. */
    public function account(Request $request, int $company, int $account): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company) use ($request, $account): JsonResponse {
            $model = $this->book->accounts()->first(fn (Account $a): bool => (int) $a->getKey() === $account);
            if (! $model instanceof Account) {
                return $this->notFound();
            }

            [$period, $from, $to] = AccountsFigures::range($request->query('period'), $request->query('from'), $request->query('to'));
            $data = $this->figures->account($model, $from, $to);

            return response()->json([
                'ok' => true,
                ...$this->head($company, $period, $from, $to),
                'account' => $this->accountRow($data['account']),
                'opening' => $this->decimal($data['opening']),
                'closing' => $this->decimal($data['closing']),
                'in' => $this->decimal($data['in']),
                'out' => $this->decimal($data['out']),
                'lines' => array_map(fn (array $line): array => [...$line, 'amount' => $this->decimal($line['amount'])], $data['lines']),
                'more' => $data['more'],
            ]);
        });
    }

    /** GET office/accounts/{company}/options: the lists behind the forms' dropdowns. */
    public function options(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company, User $user): JsonResponse {
            return response()->json([
                'ok' => true,
                'company_id' => (int) $company->getKey(),
                'currency' => (string) ($company->currency ?: 'BDT'),
                'today' => LocalTime::today(),
                'accounts' => $this->book->accounts()
                    ->map(fn (Account $a): array => $this->accountRow(['id' => (int) $a->getKey(), 'name' => (string) $a->name, 'type' => (string) $a->type, 'balance' => round($a->balance(), 2)]))
                    ->values()->all(),
                'suppliers' => collect($this->book->supplierOptions())->map(fn (string $label, int $id): array => ['id' => $id, 'label' => $label])->values()->all(),
                'cost_categories' => collect($this->book->costCategoryOptions())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
                // "How was it confirmed?" for "Money came in" (the web credit voucher's "Confirmed Via").
                'confirmation_sources' => collect(Voucher::CONFIRMATION_SOURCES)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => __($label)])->values()->all(),
                'can' => $this->can($user),
                // "Record a cost" may be read from a receipt photo (ERP audit A4): Smart Scan allowed and set up.
                'can_scan' => OfficeCostScanController::canScan($user, $company),
            ]);
        });
    }

    /** POST office/accounts/{company}/move: money from one own account to another (e.g. cash into the bank). */
    public function move(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($request): JsonResponse {
            if (! $this->can($user)['move']) {
                return $this->forbidden();
            }

            return $this->attempt(function () use ($request, $user): JsonResponse {
                $data = Validator::make($request->all(), $this->book->rules('move'))->validate();
                $this->book->moveMoney((int) $data['from_account_id'], (int) $data['to_account_id'], (float) $data['amount'], (string) $data['date'], $data['note'] ?? null, $user);

                return response()->json(['ok' => true, 'message' => __('Money moved')]);
            });
        });
    }

    /** POST office/accounts/{company}/pay-supplier: money paid to a supplier from an account. */
    public function paySupplier(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($request): JsonResponse {
            if (! $this->can($user)['pay_supplier']) {
                return $this->forbidden();
            }

            return $this->attempt(function () use ($request): JsonResponse {
                $data = Validator::make($request->all(), $this->book->rules('supplier'))->validate();
                $this->book->paySupplier((int) $data['supplier_id'], (float) $data['amount'], (string) $data['date'], (int) $data['account_id'], $data['note'] ?? null);

                return response()->json(['ok' => true, 'message' => __('Supplier payment recorded')]);
            });
        });
    }

    /** POST office/accounts/{company}/cost: a cost paid from an account. */
    public function cost(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($request): JsonResponse {
            if (! $this->can($user)['cost']) {
                return $this->forbidden();
            }

            return $this->attempt(function () use ($request): JsonResponse {
                $data = Validator::make($request->all(), $this->book->rules('cost'))->validate();
                $this->book->recordCost(
                    filled($data['expense_category_id'] ?? null) ? (int) $data['expense_category_id'] : null,
                    $data['new_category'] ?? null,
                    (float) $data['amount'],
                    (string) $data['date'],
                    (int) $data['account_id'],
                    $data['note'] ?? null,
                );

                return response()->json(['ok' => true, 'message' => __('Cost recorded')]);
            });
        });
    }

    /**
     * GET office/accounts/{company}/report/{type}?period=&format=pdf|xlsx: the ERP's own report file,
     * with the web Reports page's permission (reports.export), audit line and files.
     */
    public function report(Request $request, int $company, string $type, ReportExportService $exports, CompanySettingsService $settings): Response
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($request, $type, $exports, $settings): Response {
            if (! $user->canExportReports() || ($type === 'profit' && ! $user->canSeeCostPrice())) {
                return $this->forbidden();
            }
            if (! in_array($type, self::REPORTS, true)) {
                return $this->notFound();
            }

            [, $from, $to] = AccountsFigures::range($request->query('period'), $request->query('from'), $request->query('to'));
            $format = $request->query('format') === 'xlsx' ? 'xlsx' : 'pdf';
            $request->query->set('date_from', $from->toDateString());
            $request->query->set('date_to', $to->toDateString());
            $exports->audit($request, $format, $type);

            if ($format === 'xlsx') {
                // Built whole here: a streamed file would read its rows after the company is let go.
                $streamed = $exports->downloadXlsx($type, $from->toDateString(), $to->toDateString());
                ob_start();
                $streamed->sendContent();
                $bytes = (string) ob_get_clean();
                $filename = trim(Str::after((string) $streamed->headers->get('Content-Disposition'), 'filename='), '"') ?: $type.'.xlsx';

                return response($bytes, 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                ]);
            }

            MemoryLimit::atLeast();
            $data = $exports->pdfData($type, $from->toDateString(), $to->toDateString());
            $html = view('reports.pdf', [...$data, 'company' => $settings->profile()])->render();

            return response(BanglaPdf::render($html, $data['title'], 'A4-L', ['use_kwt' => true]), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$data['filename'].'"',
            ]);
        });
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Opens one company the person may open (404 otherwise) for someone who may see the
     * accounts (accounts.view) or the finance dashboard (403 otherwise).
     *
     * @param  callable(Company, User): Response  $read
     */
    protected function inCompany(Request $request, int $companyId, callable $read): Response
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! self::canSee($user)) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return $this->notFound();
        }

        return $this->context->within($company, fn (): Response => $read($company, $user));
    }

    public static function canSee(User $user): bool
    {
        return $user->canPerformModelAbility('viewAny', Account::class) || $user->canAccessFinanceDashboard();
    }

    /** @return array{move: bool, pay_supplier: bool, cost: bool, money_in: bool, export: bool, cost_price: bool} */
    protected function can(User $user): array
    {
        return [
            // The move is approved at once (as the web Cash Book), so it needs both.
            'move' => $user->canCreateFundTransfer() && $user->canApproveFundTransfer(),
            'pay_supplier' => $user->canPerformModelAbility('create', SupplierPayment::class),
            'cost' => $user->canPerformModelAbility('create', Expense::class),
            // "Money came in": the web's credit voucher (ERP audit A3), which waits for Verify and Approve.
            'money_in' => $user->canCreateVoucher(),
            'export' => $user->canExportReports(),
            // Profit, stock value, net worth and the Profit report (ProfitReport::canAccess()).
            'cost_price' => $user->canSeeCostPrice(),
        ];
    }

    /** @return array<string, mixed> */
    protected function head(Company $company, string $period, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => (string) ($company->currency ?: 'BDT'),
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    /**
     * @param  array{id: int, name: string, type: string, balance: float}  $a
     * @return array<string, mixed>
     */
    protected function accountRow(array $a): array
    {
        return [
            'id' => $a['id'],
            'name' => $a['name'],
            'type' => $a['type'],
            'type_label' => __(Account::TYPES[$a['type']] ?? $a['type']),
            'balance' => $this->decimal($a['balance']),
        ];
    }

    /**
     * @param  array<string, float>  $values
     * @return array<string, string>
     */
    protected function money(array $values): array
    {
        return array_map(fn (float $v): string => $this->decimal($v), $values);
    }

    /** A refused action comes back as 422 with every reason, as the Manager portal's cash book. */
    protected function attempt(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (ValidationException $exception) {
            return response()->json([
                'ok' => false,
                'error' => 'refused',
                'message' => collect($exception->errors())->flatten()->unique()->implode("\n"),
                'errors' => $exception->errors(),
            ], 422);
        }
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
