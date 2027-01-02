<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Models\Company;
use App\Models\InvestmentProject;
use App\Models\ProjectProfitReport;
use App\Models\ProjectSettlement;
use App\Services\Investment\GroupPendingSettlementService;
use App\Services\Investment\ProfitShareReportService;
use App\Services\Investment\ProjectProfitShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Settling a finished project from the IMS app (owner, 2026-12-11): the web's
 * three settlement steps on the phone, worked out by the web's own services.
 *
 *  1. Profit share report — the project page's "Profit share report" form
 *     (`ProjectProfitReport`, figures by `ProfitShareReportService`).
 *  2. Share profit — the project page's "Share profit with investors"
 *     (`ProjectProfitShareService`: close, settle from the report, confirm).
 *  3. Settle many — Project Settlements' "Settle finished projects" and the
 *     group's "Prepare pending settlements" (`GroupPendingSettlementService`).
 *
 * The app adds nothing up: every figure it shows comes from here.
 */
class OfficeSettleController extends OfficeMoneyOutController
{
    /** Longest list of lines a report may have (the web's repeater has no limit; a phone needs one). */
    public const MAX_LINES = 50;

    /** Projects whose period is over and that have no settlement yet, oldest end first. */
    public function finished(Request $request): JsonResponse
    {
        $maySettle = $this->user($request)->hasPermission('investments.settle');

        $items = $this->eachCompany($request, 'investments.view', function (Company $company) use ($maySettle): array {
            $ready = array_map('intval', app(GroupPendingSettlementService::class)->candidates()->modelKeys());

            return InvestmentProject::query()
                ->with(['group:id,group_code,name', 'profitReport'])
                ->whereDoesntHave('settlement')
                ->where(fn ($query) => $query->where('status', 'closed')
                    ->orWhere(fn ($query) => $query->where('status', 'running')->whereNotNull('end_date')->whereDate('end_date', '<=', now()->toDateString())))
                ->orderByRaw('CASE WHEN end_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('end_date')
                ->orderBy('id')
                ->limit(self::LIST_LIMIT)
                ->get()
                ->map(fn (InvestmentProject $project): array => [
                    ...$this->companyKeys($company),
                    ...$this->finishedRow($project, $maySettle, in_array((int) $project->getKey(), $ready, true)),
                ])
                ->all();
        });

        if ($items === null) {
            return $this->forbidden();
        }

        return response()->json(['ok' => true, 'can_settle' => $maySettle, 'items' => $items]);
    }

    /** The project's profit share report: what was typed, the figures and each investor's line. */
    public function report(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.view', function (Company $company) use ($request, $id): JsonResponse {
            $project = InvestmentProject::query()->with(['group:id,group_code,name', 'profitReport'])->findOrFail($id);
            $report = $project->profitReport;
            $service = app(ProfitShareReportService::class);
            $figures = $report ? $service->figures($project, $report) : null;
            $maySettle = $this->user($request)->hasPermission('investments.settle');

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                ...$this->projectRow($project),
                'settled' => $project->settlement()->exists(),
                'can_edit' => $maySettle && ! $project->settlement()->exists(),
                // The account form (owner 2026-12-15, the web's "Make the account" / "Change the account").
                'can_account' => $maySettle && app(ProjectProfitShareService::class)->canCalculate($project),
                'account' => $this->accountOut($project),
                'account_day' => $this->accountDay($project),
                'can_share' => $maySettle && app(ProjectProfitShareService::class)->canShare($project),
                'report' => $report ? [
                    'machine_name' => $report->machine_name,
                    'purchase_items' => $this->itemsOut($report->purchase_items),
                    'selling_amount' => $this->decimal($report->selling_amount),
                    'local_items' => $this->itemsOut($report->local_items),
                ] : null,
                'figures' => $figures ? $this->figuresOut($figures) : null,
                'lines' => $figures ? $this->linesOut($project, (int) $figures['rate_per_lac']) : [],
            ]);
        });
    }

    /** The figures of a report as it is being typed; nothing is saved. */
    public function preview(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request, $id): JsonResponse {
            $project = InvestmentProject::query()->findOrFail($id);

            try {
                // Still being typed: a line whose details are not written yet is left out, not refused.
                $data = $this->reportInput($request, saving: false);
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            $figures = app(ProfitShareReportService::class)->figures($project, new ProjectProfitReport($data));

            // Each investor's profit at the typed rate, so the confirm page shows it while typing (owner 2026-12-13).
            return response()->json(['ok' => true, 'figures' => $this->figuresOut($figures), 'lines' => $this->linesOut($project, (int) $figures['rate_per_lac'])]);
        });
    }

    /** Saves the report, as the project page's "Profit share report" form does. */
    public function saveReport(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request, $id): JsonResponse {
            $project = InvestmentProject::query()->findOrFail($id);

            if ($project->settlement()->exists()) {
                return $this->refusedWith(__('This project is already settled, so its report cannot change.'));
            }

            try {
                $data = $this->reportInput($request);
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            app(ProfitShareReportService::class)->save($project, $data);

            return response()->json(['ok' => true, 'message' => __('Profit share report saved')]);
        });
    }

    /** "Share profit with investors": close, settle from the report and confirm, in one step. */
    public function share(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request, $id): JsonResponse {
            $project = InvestmentProject::query()->findOrFail($id);
            $day = (string) $request->input('settled_on', '');

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day > now()->toDateString()) {
                return $this->refusedWith(__('Choose the settlement day (today or earlier).'));
            }

            // Owner (2026-12-13): the confirm page sends the report as corrected there; it is saved
            // and the profit shared from it in one step. An older app sends no report: the saved one is used.
            try {
                $typed = $request->has('selling_amount') ? $this->reportInput($request) : null;

                $settlement = DB::transaction(function () use ($project, $typed, $request, $day): ProjectSettlement {
                    if ($typed !== null) {
                        app(ProfitShareReportService::class)->save($project, $typed);
                    }

                    $net = (float) (app(ProfitShareReportService::class)->settlementInputs($project->refresh())['net'] ?? 0);

                    return app(ProjectProfitShareService::class)->share($project, $net, (int) $this->user($request)->getKey(), Carbon::parse($day));
                });
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            } catch (RuntimeException $exception) {
                return $this->refusedWith(__($exception->getMessage()));
            }

            return response()->json(['ok' => true, 'message' => __('Profit shared with the investors'), 'settlement_id' => (int) $settlement->getKey()]);
        });
    }

    /**
     * Confirms a draft settlement from the report as corrected on the confirm page (owner
     * 2026-12-13, as the web's "Confirm Settlement"): the report is saved, the draft worked
     * out again from it on its own date, and confirmed.
     */
    public function confirmDraft(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request, $id): JsonResponse {
            $draft = ProjectSettlement::query()->with('project')->findOrFail($id);

            if ($draft->status !== 'draft' || $draft->project === null) {
                return $this->refusedWith(__('Only a draft settlement can be confirmed.'));
            }

            try {
                $typed = $this->reportInput($request);

                $settlement = DB::transaction(function () use ($draft, $typed, $request): ProjectSettlement {
                    app(ProfitShareReportService::class)->save($draft->project, $typed);

                    return app(ProjectProfitShareService::class)->confirmDraftFromReport($draft, (int) $this->user($request)->getKey());
                });
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            } catch (RuntimeException $exception) {
                return $this->refusedWith(__($exception->getMessage()));
            }

            return response()->json(['ok' => true, 'message' => __('Settlement confirmed'), 'settlement_id' => (int) $settlement->getKey()]);
        });
    }

    /**
     * The account form (owner 2026-12-15, as the web project page's "Make the account" /
     * "Change the account"): the report as typed in its two steps is saved and the project's
     * account made from it as a draft to check. Changing an account nobody has been paid from
     * replaces it with the new figures; an account the investors already see stays shown.
     */
    public function account(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request, $id): JsonResponse {
            $project = InvestmentProject::query()->findOrFail($id);
            $day = (string) $request->input('settled_on', '');

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day > now()->toDateString()) {
                return $this->refusedWith(__('Choose the account date (today or earlier).'));
            }

            try {
                $typed = $this->reportInput($request);
                $settlement = app(ProjectProfitShareService::class)->calculate($project, $typed, Carbon::parse($day), (int) $this->user($request)->getKey());
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            } catch (RuntimeException $exception) {
                return $this->refusedWith(__($exception->getMessage()));
            }

            return response()->json([
                'ok' => true,
                'message' => $settlement->status === 'confirmed'
                    ? __('The account is saved and the investors can see it')
                    : __('The account is saved. Check it, then show it to the investors.'),
                'settlement_id' => (int) $settlement->getKey(),
                'status' => (string) $settlement->status,
            ]);
        });
    }

    /** "Settle finished projects": the chosen ready projects of one company, settled from their reports. */
    public function settleMany(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request): JsonResponse {
            $chosen = collect((array) $request->input('project_ids', []))
                ->filter(fn ($id): bool => is_numeric($id))
                ->map(fn ($id): int => (int) $id)
                ->unique();

            if ($chosen->isEmpty()) {
                return $this->refusedWith(__('Choose at least one project.'));
            }

            $service = app(GroupPendingSettlementService::class);
            $reports = app(ProfitShareReportService::class);
            $profits = $service->candidates()
                ->filter(fn (InvestmentProject $project): bool => $chosen->contains((int) $project->getKey()))
                ->mapWithKeys(fn (InvestmentProject $project): array => [(int) $project->getKey() => $reports->settlementInputs($project)['net'] ?? null])
                ->all();
            $confirm = $request->boolean('confirm');

            try {
                $made = $service->prepare(null, $profits, (int) $this->user($request)->getKey(), confirm: $confirm);
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            } catch (RuntimeException $exception) {
                return $this->refusedWith(__($exception->getMessage()));
            }

            return response()->json([
                'ok' => true,
                'message' => $confirm
                    ? __(':count settlements confirmed', ['count' => $made->count()])
                    : __(':count pending settlements prepared', ['count' => $made->count()]),
                'settlement_ids' => $made->map(fn ($settlement): int => (int) $settlement->getKey())->values()->all(),
            ]);
        });
    }

    /** @return array{id: int, status: string, settled_on: ?string, has_paid: bool}|null the project's account, if made */
    protected function accountOut(InvestmentProject $project): ?array
    {
        $settlement = $project->settlement;

        return $settlement === null ? null : [
            'id' => (int) $settlement->getKey(),
            'status' => (string) $settlement->status,
            'settled_on' => $settlement->settled_at?->toDateString(),
            'has_paid' => $settlement->hasPaidPayouts(),
        ];
    }

    /** The day the account form starts on, as on the web: the account's own day, else the project's end, never after today. */
    protected function accountDay(InvestmentProject $project): string
    {
        $day = ($project->settlement?->settled_at ?? $project->end_date ?? now())->toDateString();

        return min($day, now()->toDateString());
    }

    /** @return list<array<string, mixed>> each investor's line of the project at this rate per lakh */
    protected function linesOut(InvestmentProject $project, int $rate): array
    {
        return app(ProfitShareReportService::class)->lines($project, $rate)->map(fn (array $line): array => [
            'investor_id' => (int) $line['investor_id'],
            'name' => (string) $line['name'],
            'amount' => $this->decimal($line['amount']),
            'lakhs' => (float) $line['lakhs'],
            'profit' => $this->decimal($line['profit']),
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    protected function finishedRow(InvestmentProject $project, bool $maySettle, bool $ready): array
    {
        $inputs = app(ProfitShareReportService::class)->settlementInputs($project);

        return [
            ...$this->projectRow($project),
            'has_report' => $inputs !== null,
            'report_net' => $inputs === null ? null : $this->decimal($inputs['net']),
            'rate_per_lac' => $inputs === null ? null : (int) $inputs['rate'],
            'can_report' => $maySettle,
            'can_share' => $maySettle && app(ProjectProfitShareService::class)->canShare($project),
            'can_account' => $maySettle && app(ProjectProfitShareService::class)->canCalculate($project),
            // Ready for "Settle finished projects" (the web lists only these there).
            'can_settle_many' => $maySettle && $ready,
        ];
    }

    /**
     * The report as typed, cleaned like the web form: empty lines are dropped, and saving an amount without details is refused.
     *
     * @return array{machine_name: ?string, purchase_items: list<array{label: string, amount: float}>, selling_amount: float, local_items: list<array{label: string, amount: float}>}
     *
     * @throws ValidationException
     */
    protected function reportInput(Request $request, bool $saving = true): array
    {
        $selling = $request->input('selling_amount');

        if (! is_numeric($selling) || (float) $selling < 0) {
            throw ValidationException::withMessages(['selling_amount' => __('Enter the selling amount (0 or more).')]);
        }

        $machine = trim((string) $request->input('machine_name', ''));

        if (mb_strlen($machine) > 255) {
            throw ValidationException::withMessages(['machine_name' => __('Write a shorter name.')]);
        }

        return [
            'machine_name' => $machine === '' ? null : $machine,
            'purchase_items' => $this->itemsIn($request->input('purchase_items', []), $saving),
            'selling_amount' => round((float) $selling, 2),
            'local_items' => $this->itemsIn($request->input('local_items', []), $saving),
        ];
    }

    /**
     * @return list<array{label: string, amount: float}>
     *
     * @throws ValidationException
     */
    protected function itemsIn(mixed $items, bool $saving): array
    {
        $items = is_array($items) ? array_values($items) : [];

        if (count($items) > self::MAX_LINES) {
            throw ValidationException::withMessages(['items' => __('A report can have at most :count lines in each list.', ['count' => self::MAX_LINES])]);
        }

        $clean = [];

        foreach ($items as $item) {
            $label = trim((string) (is_array($item) ? ($item['label'] ?? '') : ''));
            $amount = is_array($item) ? ($item['amount'] ?? null) : null;

            if ($label === '') {
                if ($saving && (float) (is_numeric($amount) ? $amount : 0) != 0.0) {
                    throw ValidationException::withMessages(['items' => __('Write the details of every line that has an amount.')]);
                }

                continue;
            }

            if (mb_strlen($label) > 255) {
                throw ValidationException::withMessages(['items' => __('Write shorter details.')]);
            }

            if ($amount !== null && $amount !== '' && (! is_numeric($amount) || (float) $amount < 0)) {
                throw ValidationException::withMessages(['items' => __('Each amount must be a number, 0 or more.')]);
            }

            $clean[] = ['label' => $label, 'amount' => round((float) ($amount ?? 0), 2)];
        }

        return $clean;
    }

    /** @return list<array{label: string, amount: string}> */
    protected function itemsOut(?array $items): array
    {
        return collect($items ?? [])->map(fn (array $item): array => [
            'label' => (string) ($item['label'] ?? ''),
            'amount' => $this->decimal($item['amount'] ?? 0),
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    protected function figuresOut(array $figures): array
    {
        return [
            'purchase_total' => $this->decimal($figures['purchase_total']),
            'selling' => $this->decimal($figures['selling']),
            'gross' => $this->decimal($figures['gross']),
            'gross_percent' => (float) $figures['gross_percent'],
            'local_total' => $this->decimal($figures['local_total']),
            'net' => $this->decimal($figures['net']),
            'net_percent' => (float) $figures['net_percent'],
            'loss' => $this->decimal($figures['loss']),
            'investor_percent' => (float) $figures['investor_percent'],
            'pool' => $this->decimal($figures['pool']),
            'pool_percent' => (float) $figures['pool_percent'],
            'cycle_days' => (int) $figures['cycle_days'],
            'yearly_percent' => (float) $figures['yearly_percent'],
            'rate_per_lac' => (int) $figures['rate_per_lac'],
        ];
    }
}
