<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Api\MobileApp\Concerns\OpensTradeCompany;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\TradeCashBookService;
use App\Services\TradeMoneyAccountService;
use App\Services\TradeReportFileService;
use App\Services\TradeReportService;
use App\Support\ImsNumbers;
use App\Support\TradeReportFormat;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Manager portal phase M4 (docs/mobile-app/MANAGER-PORTAL-PLAN.md §3): Cash
 * and bank accounts, the Cash book with its actions, the Balance sheet and
 * the 9 Reports of the web Trade Portal, in the app. Each endpoint checks the
 * same "trade.*" permission as its web page (OpensTradeCompany) and reads or
 * writes through the same services (TradeMoneyAccountService,
 * TradeCashBookService, TradeReportService, TradeReportFileService), so the
 * web and the app show the same figures and hand out the same files.
 */
class OfficeTradeMoneyController extends Controller
{
    use OpensTradeCompany;

    public function __construct(
        private readonly TradeMoneyAccountService $accounts,
        private readonly TradeCashBookService $book,
        private readonly TradeReportService $reports,
        private readonly TradeReportFileService $files,
    ) {}

    // ------------------------------------------------------------------ Cash and bank accounts

    /** GET office/trade/accounts?company=&q=: the web list (MoneyAccountResource::table()), with the kinds for the form. */
    public function accounts(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.money_accounts', function (Company $company, User $user) use ($request): JsonResponse {
            return response()->json([
                'ok' => true,
                ...$this->companyHead($company, $user),
                'types' => collect($this->accounts->typeOptions())->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values(),
                'rows' => $this->accounts->accounts((string) $request->query('q', ''))->map(fn (Account $account): array => $this->accountRow($account))->values(),
                'can_cash_book' => $user->hasPermission('trade.cashbook'),
            ]);
        });
    }

    /** POST office/trade/accounts/{company}: "New account" (CreateMoneyAccount). */
    public function accountStore(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.money_accounts', function () use ($request): JsonResponse {
            return $this->attempt(fn (): JsonResponse => response()->json([
                'ok' => true,
                'message' => __('Created'),
                'account' => $this->accountRow($this->accounts->create($request->all())),
            ], 201));
        });
    }

    /** POST office/trade/accounts/{company}/{account}/update: "Edit" (EditMoneyAccount; a system account is not opened). */
    public function accountUpdate(Request $request, int $company, int $account): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.money_accounts', function () use ($request, $account): JsonResponse {
            $record = Account::query()->manual()->find($account);

            if (! $record) {
                return $this->tradeNotFound();
            }

            return $this->attempt(fn (): JsonResponse => response()->json([
                'ok' => true,
                'message' => __('Saved'),
                'account' => $this->accountRow($this->accounts->update($record, $request->all())),
            ]));
        });
    }

    // ------------------------------------------------------------------ Cash book

    /**
     * GET office/trade/cash-book?company=&mode=day|month&date=: the web cash
     * book (CashBook page): one day or one month, the back / forward days,
     * and the lists the three windows offer.
     */
    public function cashBook(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.cashbook', function (Company $company, User $user) use ($request): JsonResponse {
            $mode = $request->query('mode') === 'month' ? 'month' : 'day';
            $day = $this->book->dayOf((string) $request->query('date', ''));
            $atToday = $this->book->atToday($mode, $day);
            $hasAccounts = $this->book->accounts()->isNotEmpty();

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company, $user),
                'has_accounts' => $hasAccounts,
                'mode' => $mode,
                'date' => $day->toDateString(),
                'date_text' => $mode === 'month' ? ImsNumbers::digits($day->startOfMonth()->translatedFormat('F Y')) : ImsNumbers::date($day),
                'at_today' => $atToday,
                'prev' => $this->book->step($mode, $day, -1)->toDateString(),
                'next' => $atToday ? null : $this->book->step($mode, $day, 1)->toDateString(),
                // "Receive money" opens Dues, as the web button (only with that page's permission).
                'can_receive_money' => $user->hasPermission('trade.dues'),
                'can_accounts' => $user->hasPermission('trade.money_accounts'),
                'day' => $hasAccounts && $mode === 'day' ? $this->dayPayload($day) : null,
                'month' => $hasAccounts && $mode === 'month' ? $this->monthPayload($day) : null,
                'accounts' => collect(OrderPayment::accountOptions())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values(),
                'suppliers' => collect($this->book->supplierOptions())->map(fn (string $label, int $id): array => ['id' => $id, 'label' => $label])->values(),
                'categories' => collect($this->book->costCategoryOptions())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values(),
            ]);
        });
    }

    /** POST office/trade/cash-book/{company}/move-money: "Bank deposit / move money". */
    public function moveMoney(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.cashbook', function (Company $company, User $user) use ($request): JsonResponse {
            return $this->attempt(function () use ($request, $user): JsonResponse {
                $data = Validator::make($request->all(), $this->book->rules('move'))->validate();
                $this->book->moveMoney((int) $data['from_account_id'], (int) $data['to_account_id'], (float) $data['amount'], (string) $data['date'], $data['note'] ?? null, $user);

                return response()->json(['ok' => true, 'message' => __('Money moved')]);
            });
        });
    }

    /** POST office/trade/cash-book/{company}/pay-supplier: "Pay a supplier". */
    public function paySupplier(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.cashbook', function () use ($request): JsonResponse {
            return $this->attempt(function () use ($request): JsonResponse {
                $data = Validator::make($request->all(), $this->book->rules('supplier'))->validate();
                $this->book->paySupplier((int) $data['supplier_id'], (float) $data['amount'], (string) $data['date'], (int) $data['account_id'], $data['note'] ?? null);

                return response()->json(['ok' => true, 'message' => __('Supplier payment recorded')]);
            });
        });
    }

    /** POST office/trade/cash-book/{company}/cost: "Other cost" (an existing kind, or a new one by name). */
    public function recordCost(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.cashbook', function () use ($request): JsonResponse {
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

    // ------------------------------------------------------------------ Balance sheet

    /** GET office/trade/balance-sheet?company=: today's has / owes / left (BalanceSheet page; "trade.cashbook"). */
    public function balanceSheet(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.cashbook', function (Company $company, User $user): JsonResponse {
            $sheet = $this->book->balanceSheet();

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company, $user),
                'date_text' => __('Today, :date', ['date' => ImsNumbers::date(CarbonImmutable::now())]),
                ...collect($sheet)->map(fn (float $value): string => $this->decimal($value))->all(),
                'note' => __('What the business has, less what it owes. Bank loans and the LC margin are not in the system yet.'),
            ]);
        });
    }

    // ------------------------------------------------------------------ Reports

    /** GET office/trade/reports?company=: the 9 reports (Reports page), each with its period kind. */
    public function reportList(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.reports', function (Company $company, User $user): JsonResponse {
            return response()->json([
                'ok' => true,
                ...$this->companyHead($company, $user),
                'reports' => collect(TradeReportService::REPORTS)->map(fn (array $report, string $key): array => [
                    'key' => $key,
                    'title' => __($report[0]),
                    'kind' => $report[1],
                ])->values(),
            ]);
        });
    }

    /**
     * GET office/trade/reports/{report}?company=&from=&to=: one report on
     * screen (Report page): the period, the columns and every cell written as
     * the web writes it (TradeReportFormat::text()), the total row and notes.
     */
    public function report(Request $request, string $report): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.reports', function (Company $company, User $user) use ($request, $report): JsonResponse {
            if (! array_key_exists($report, TradeReportService::REPORTS)) {
                return $this->tradeNotFound();
            }

            $defaults = $this->reports->defaults($report);
            $from = (string) $this->reports->fromDate($report, (string) ($request->query('from') ?: $defaults['from']));
            $to = (string) ($request->query('to') ?: $defaults['to']);
            $data = $this->reports->build($report, $from, $to);
            [$start, $end] = $this->reports->period($this->reports->kind($report), $from, $to);
            $cells = fn (array $row): array => array_map(fn (array $column): string => TradeReportFormat::text($row[$column['key']] ?? null, $column['type']), $data['columns']);

            return response()->json([
                'ok' => true,
                ...$this->companyHead($company, $user),
                'key' => $report,
                'title' => $data['title'],
                'kind' => $this->reports->kind($report),
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'period' => $data['period'],
                'columns' => array_map(fn (array $column): array => [
                    'key' => $column['key'],
                    'label' => $column['label'],
                    'type' => $column['type'],
                    'numeric' => TradeReportFormat::isNumeric($column['type']),
                ], $data['columns']),
                'rows' => array_map($cells, $data['rows']),
                'totals' => $data['totals'] ? $cells($data['totals']) : null,
                'notes' => $data['notes'],
            ]);
        });
    }

    /**
     * GET office/trade/reports/{company}/{report}/{format}?from=&to=: the PDF
     * (English, as the web's) or Excel file of the same period, made by the
     * web's own code (TradeReportFileService), to open or share.
     */
    public function reportFile(Request $request, int $company, string $report, string $format): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.reports', function (Company $company) use ($request, $report, $format): Response {
            if (! array_key_exists($report, TradeReportService::REPORTS)) {
                return $this->tradeNotFound();
            }

            $from = $this->reports->fromDate($report, $request->query('from'));
            $to = $request->query('to');

            if ($format === 'xlsx') {
                $file = $this->files->excel($report, $from, $to, $company);

                return response()->download($file['path'], $file['filename'], [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])->deleteFileAfterSend();
            }

            $file = $this->files->pdf($report, $from, $to, $company);

            return response($file['content'], 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            ]);
        });
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    protected function accountRow(Account $account): array
    {
        return [
            'id' => (int) $account->getKey(),
            'name' => (string) $account->name,
            'type' => (string) $account->type,
            'type_label' => $this->accounts->typeOptions()[$account->type] ?? (string) $account->type,
            'opening_balance' => $this->decimal($account->opening_balance),
            'balance' => $this->decimal($account->balance()),
            'is_active' => (bool) $account->is_active,
            'can_edit' => ! $account->isSystem(),
        ];
    }

    /** @return array<string, mixed> */
    protected function dayPayload(CarbonImmutable $day): array
    {
        $book = $this->book->day($day);

        return [
            'opening' => $this->decimal($book['opening']),
            'lines' => array_map(fn (array $line): array => [
                'kind' => $line['kind'],
                'label' => $line['label'],
                'detail' => collect([$line['detail'], $line['account']])->filter()->implode(' · '),
                'direction' => $line['direction'],
                'amount' => $this->decimal($line['amount']),
            ], $book['lines']),
            'in' => $this->decimal($book['in']),
            'out' => $this->decimal($book['out']),
            'closing' => $this->decimal($book['closing']),
            'accounts' => array_map(fn (array $account): array => [
                'name' => $account['name'],
                'type' => $account['type'],
                'balance' => $this->decimal($account['balance']),
            ], $book['accounts']),
        ];
    }

    /** @return array<string, mixed> */
    protected function monthPayload(CarbonImmutable $day): array
    {
        $month = $this->book->month($day);
        $kinds = [];

        foreach ($this->book->kindLabels() as $kind => $label) {
            if (isset($month['kinds'][$kind])) {
                $kinds[] = ['key' => $kind, 'label' => $label, 'in' => $this->decimal($month['kinds'][$kind]['in']), 'out' => $this->decimal($month['kinds'][$kind]['out'])];
            }
        }

        return [
            'opening' => $this->decimal($month['opening']),
            'in' => $this->decimal($month['in']),
            'out' => $this->decimal($month['out']),
            'closing' => $this->decimal($month['closing']),
            'kinds' => $kinds,
            'costs' => collect($month['costs'])->map(fn (float $amount, string $name): array => ['name' => $name, 'amount' => $this->decimal($amount)])->values()->all(),
            'days' => array_map(fn (array $row): array => [
                'date' => $row['date']->toDateString(),
                'date_text' => ImsNumbers::date($row['date']),
                'in' => $this->decimal($row['in']),
                'out' => $this->decimal($row['out']),
            ], $month['days']),
        ];
    }

    /** @return array<string, mixed> */
    protected function companyHead(Company $company, User $user): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
            'companies' => $this->tradeCompanyList($user),
        ];
    }

    /**
     * Runs $work; a refusal (the form's checks or the service's own rules) comes
     * back as 422 "refused" with every reason, as the web's TradeErrors notice.
     *
     * @param  callable(): JsonResponse  $work
     */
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

    protected function decimal(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
