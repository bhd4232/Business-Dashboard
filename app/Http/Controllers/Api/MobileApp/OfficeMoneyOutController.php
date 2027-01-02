<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Ims\Capital\CapitalCalculator;
use App\Ims\Capital\CapitalReturnService;
use App\Ims\Capital\MaturityQueue;
use App\Models\CapitalReturn;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investment;
use App\Models\InvestorCycleElection;
use App\Models\InvestorGroupMember;
use App\Models\PayoutBatch;
use App\Models\PayoutBatchItem;
use App\Models\ProjectSettlement;
use App\Models\SettlementPayout;
use App\Models\User;
use App\Services\Investment\CycleElectionService;
use App\Services\Investment\PayoutBatchService;
use App\Services\Investment\PayoutCompletionService;
use App\Services\Investment\ProjectProfitShareService;
use App\Services\Investment\SettlementService;
use App\Support\Lang;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Phase 2 office pages (docs/mobile-app/ARCHITECTURE.md O11, O12, O13): money
 * going out — settlements and their investor payouts, capital paid back, and
 * payout batches. The rules are the web's own (ProjectSettlementResource and
 * its payouts list, CapitalReturnResource, PayoutBatchResource) and the same
 * services do the work (SettlementService, PayoutCompletionService,
 * CapitalReturnService, PayoutBatchService). What needs the web's bigger
 * forms stays there: settling finished projects, voiding a settlement (Super
 * Admin), recording a payout election, making a batch and its payment list.
 */
class OfficeMoneyOutController extends OfficeRecordsController
{
    /** Capital maturing within this many days is listed as due (the web's "Pay back capital" list). */
    public const DUE_DAYS = 30;

    // ---- O11 Settlements -----------------------------------------------

    public function settlements(Request $request): JsonResponse
    {
        // The web list: everything, newest first. The app puts the ones still to act on first.
        $items = $this->eachCompany($request, 'investments.view', fn (Company $company): array => ProjectSettlement::query()
            ->with('project')
            ->withCount(['payouts as pending_payouts' => fn ($query) => $query->where('payment_status', 'pending')])
            ->orderByRaw("case status when 'draft' then 0 when 'confirmed' then 1 else 2 end")
            ->orderByDesc('settled_at')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (ProjectSettlement $settlement): array => [...$this->companyKeys($company), ...$this->settlementRow($settlement)])
            ->all());

        if ($items === null) {
            return $this->forbidden();
        }

        $order = ['draft' => 0, 'confirmed' => 1];
        usort($items, fn (array $a, array $b): int => [$order[$a['status']] ?? 2, (string) $b['settled_at']] <=> [$order[$b['status']] ?? 2, (string) $a['settled_at']]);

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function settlementShow(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.view', function (Company $company) use ($request, $id): JsonResponse {
            $settlement = ProjectSettlement::query()->with('project')
                ->withCount(['payouts as pending_payouts' => fn ($query) => $query->where('payment_status', 'pending')])
                ->findOrFail($id);
            $maySettle = $this->user($request)->hasPermission('investments.settle');
            $payouts = $settlement->payouts()->with(['investor', 'cycleElection'])->orderBy('id')->get();
            $completion = app(PayoutCompletionService::class);
            // Profit can be kept only in a running group (CycleElectionService::recordKeep()).
            $groupRunning = (bool) $settlement->project?->group?->isRunning();

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                ...$this->settlementRow($settlement),
                'total_revenue' => $this->decimal($settlement->total_revenue),
                'total_cost' => $this->decimal($settlement->total_cost),
                'channel_partner_amount' => $this->decimal($settlement->channel_partner_amount),
                'loss_reason' => $settlement->loss_reason,
                'can_confirm' => $maySettle && $settlement->status === 'draft',
                // "Change the account" (owner 2026-12-15): the account form again, until someone is paid.
                'can_change_account' => $maySettle && $settlement->project !== null && app(ProjectProfitShareService::class)->canCalculate($settlement->project),
                'payouts' => $payouts->map(function (SettlementPayout $payout) use ($settlement, $maySettle, $completion, $groupRunning): array {
                    $batch = $payout->payment_status === 'pending' ? $completion->liveBatchItem($payout)?->batch : null;
                    $election = $payout->cycleElection;

                    return [
                        'id' => (int) $payout->getKey(),
                        'investor' => (string) $payout->investor?->name,
                        'investment_amount' => $this->decimal($payout->investment_amount),
                        'profit_share' => $this->decimal($payout->profit_share_amount),
                        'capital_loss' => $this->decimal($payout->capital_loss_amount),
                        'total_payout' => $this->decimal($payout->total_payout),
                        'status' => (string) $payout->payment_status,
                        'paid_at' => $payout->paid_at?->toDateString(),
                        'in_batch' => $batch?->label(),
                        // The web's "Mark as Paid": a pending payout of a confirmed settlement, not held by a batch.
                        'can_mark_paid' => $maySettle && $settlement->status === 'confirmed' && $payout->payment_status === 'pending' && $batch === null,
                        // The investor's choice for this payout (owner 2026-12-15: profit can stay in the group).
                        'election' => $election?->election,
                        'election_label' => $election ? (Lang::map(InvestorCycleElection::ELECTIONS)[$election->election] ?? (string) $election->election) : null,
                        'kept_in_group' => $this->decimal($payout->keptInGroup()),
                        'payable' => $this->decimal($payout->amountToSend()),
                        // The web's "Record Election" with a keep choice: a pending payout with a profit, no choice yet, not in a batch.
                        'can_keep' => $maySettle && $groupRunning && $election === null && $payout->payment_status === 'pending'
                            && $settlement->status === 'confirmed' && (float) $payout->principal_returned_amount == 0.0
                            && $batch === null && (float) $payout->profit_share_amount > 0,
                    ];
                })->all(),
            ]);
        });
    }

    public function settlementConfirm(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request, $id): JsonResponse {
            $settlement = ProjectSettlement::query()->findOrFail($id);

            // "Show to the investors" (owner 2026-12-15): the draft account is published.
            return $this->decide(fn () => app(SettlementService::class)->confirmSettlement($settlement, (int) $this->user($request)->getKey()), __('The investors can see their profit now'));
        });
    }

    /**
     * "Keep the profit in the group" on one payout (owner 2026-12-15, the web's Record Election
     * with Keep Profit in the Group): all of the profit, or the amount typed, stays in the
     * investor's running group and joins their capital; the rest is paid as usual.
     */
    public function payoutKeep(Request $request, int $company, int $id, int $payout): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request, $id, $payout): JsonResponse {
            $record = SettlementPayout::query()->where('settlement_id', $id)->findOrFail($payout);
            $full = $request->boolean('full');
            $amount = $request->input('amount');

            if (! $full && (! is_numeric($amount) || (float) $amount <= 0)) {
                return $this->refusedWith(__('Enter the amount to keep in the group.'));
            }

            return $this->decide(fn () => app(CycleElectionService::class)->recordElection(
                $record,
                $full ? 'keep' : 'partial_keep',
                $full ? null : round((float) $amount, 2),
                null,
                (int) $this->user($request)->getKey(),
            ), __('The profit stays in the group'));
        });
    }

    public function payoutPaid(Request $request, int $company, int $id, int $payout): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.settle', function () use ($request, $id, $payout): JsonResponse {
            $record = SettlementPayout::query()->where('settlement_id', $id)->findOrFail($payout);

            return $this->decide(fn () => app(PayoutCompletionService::class)->markPaid($record, $this->user($request)), __('Investor payout marked paid'));
        });
    }

    // ---- O12 Capital returns -------------------------------------------

    public function capitalReturns(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('ims.capital_returns.manage') && ! $user->hasPermission('investments.view')) {
            return $this->forbidden();
        }

        $mayManage = $user->hasPermission('ims.capital_returns.manage');
        $due = [];
        $paid = [];
        $accounts = [];

        $this->eachCompany($request, null, function (Company $company) use (&$due, &$paid, &$accounts, $mayManage): array {
            $today = CarbonImmutable::today();

            foreach (app(MaturityQueue::class)->dueWithin(self::DUE_DAYS, $today) as $row) {
                $record = $row['record'];
                $due[] = [
                    ...$this->companyKeys($company),
                    'target' => ($record instanceof InvestorGroupMember ? 'm:' : 'i:').$record->getKey(),
                    'investor' => (string) $record->investor?->name,
                    'place' => $this->placeOf($record),
                    'outstanding' => $this->decimal($row['outstanding']),
                    'maturity_date' => $row['maturity_date']->toDateString(),
                    'overdue' => $row['overdue'],
                ];
            }

            foreach (CapitalReturn::query()->with('investor')->orderByDesc('returned_on')->orderByDesc('id')->limit(self::LIST_LIMIT)->get() as $return) {
                $paid[] = [
                    ...$this->companyKeys($company),
                    'id' => (int) $return->getKey(),
                    'investor' => (string) $return->investor?->name,
                    'amount' => $this->decimal($return->amount),
                    'returned_on' => $return->returned_on?->toDateString(),
                    'method' => $return->method ? __(Investment::PAYMENT_METHODS[$return->method] ?? $return->method) : null,
                    'reference' => $return->reference,
                    'status' => (string) $return->status,
                    'void_reason' => $return->void_reason,
                    'has_proof' => filled($return->proof_path),
                    'can_void' => $mayManage && $return->status === CapitalReturn::STATUS_PAID,
                ];
            }

            if ($mayManage) {
                foreach (FundSource::moneyAccountOptions() as $id => $name) {
                    $accounts[] = [...$this->companyKeys($company), 'id' => (int) $id, 'name' => (string) $name];
                }
            }

            return [];
        });

        usort($due, fn (array $a, array $b): int => strcmp($a['maturity_date'], $b['maturity_date']));
        usort($paid, fn (array $a, array $b): int => strcmp((string) $b['returned_on'], (string) $a['returned_on']));

        return response()->json([
            'ok' => true,
            'can_pay' => $mayManage,
            'due' => $due,
            'paid' => array_slice($paid, 0, self::LIST_LIMIT),
            'accounts' => $accounts,
            'methods' => collect(Investment::PAYMENT_METHODS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => __($label)])->values()->all(),
        ]);
    }

    /** The web's "Pay back capital" form: amount, date, money account, method, reference, note and an optional proof. */
    public function capitalPay(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.capital_returns.manage', function () use ($request): JsonResponse {
            $target = $this->resolveTarget((string) $request->input('target', ''));

            if ($target === null) {
                return $this->refusedWith(__('There is no capital at work here to pay back.'));
            }

            $amount = $request->input('amount');
            $date = (string) $request->input('returned_on', '');
            $method = (string) $request->input('method', '');
            $reference = trim((string) $request->input('reference', ''));
            $proof = $request->file('proof');

            if (! is_numeric($amount) || (float) $amount < 0.01) {
                return $this->refusedWith(__('Enter an amount greater than zero.'));
            }

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > now()->toDateString()) {
                return $this->refusedWith(__('Choose the day it was paid (today or earlier).'));
            }

            if (! array_key_exists($method, Investment::PAYMENT_METHODS)) {
                return $this->refusedWith(__('Choose how it was paid.'));
            }

            if (mb_strlen($reference) > 255) {
                return $this->refusedWith(__('Write a shorter reference.'));
            }

            $fundSource = FundSource::forAccount($request->input('account_id'));

            if ($fundSource === null) {
                return $this->refusedWith(__('Pick a fund source that has a linked account.'));
            }

            if ($proof !== null && ! $proof->isValid()) {
                return $this->refusedWith(__('The proof file could not be read. Try again.'));
            }

            $data = [
                'amount' => (float) $amount,
                'returned_on' => $date,
                'fund_source_id' => $fundSource->getKey(),
                'method' => $method,
                'reference' => $reference === '' ? null : $reference,
                'note' => trim((string) $request->input('note', '')) ?: null,
            ];

            // The service checks the permission, what is left to pay back, and the proof file type and size.
            return $this->decide(fn () => app(CapitalReturnService::class)->record($target, $data, $this->user($request), $proof), __('Capital paid back'));
        });
    }

    public function capitalVoid(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.capital_returns.manage', function () use ($request, $id): JsonResponse {
            $return = CapitalReturn::query()->findOrFail($id);

            // The service checks the reason (at least 10 letters) and that it is not voided yet.
            return $this->decide(fn () => app(CapitalReturnService::class)->void($return, (string) $request->input('reason', ''), $this->user($request)), __('Return voided'));
        });
    }

    // ---- O13 Payout batches --------------------------------------------

    public function batches(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $this->mayOpenBatches($user)) {
            return $this->forbidden();
        }

        // Live batches (still to approve or pay) first, then the latest finished ones.
        $items = $this->eachCompany($request, null, fn (Company $company): array => PayoutBatch::query()
            ->with(['creator', 'approver'])
            ->orderByRaw("case when status in ('draft', 'approved', 'exported') then 0 else 1 end")
            ->orderByDesc('batch_number')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (PayoutBatch $batch): array => [...$this->companyKeys($company), ...$this->batchRow($batch)])
            ->all());

        usort($items, fn (array $a, array $b): int => [$a['live'] ? 0 : 1, (string) $b['made_at']] <=> [$b['live'] ? 0 : 1, (string) $a['made_at']]);

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function batchShow(Request $request, int $company, int $id): JsonResponse
    {
        $user = $this->user($request);
        $open = $this->companies->for($user)->first(fn (Company $c): bool => (int) $c->getKey() === $company);

        abort_if($open === null, 404);

        if (! $this->mayOpenBatches($user)) {
            return $this->forbidden();
        }

        return $this->context->within($open, function () use ($open, $id, $user): JsonResponse {
            $batch = PayoutBatch::query()->with(['creator', 'approver'])->findOrFail($id);
            $mayCreate = $user->hasPermission('investments.payout_batch_create');
            $mayApprove = $user->hasPermission('investments.payout_batch_approve');
            $paying = in_array($batch->status, [PayoutBatch::STATUS_APPROVED, PayoutBatch::STATUS_EXPORTED], true);

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($open),
                ...$this->batchRow($batch),
                'notes' => $batch->notes,
                // A batch is approved by someone other than the person who made it (PayoutBatchService::approve()).
                'can_approve' => $batch->status === PayoutBatch::STATUS_DRAFT && $mayApprove && (int) $batch->created_by !== (int) $user->getKey(),
                'made_by_you' => (int) $batch->created_by === (int) $user->getKey(),
                'can_complete' => $paying && $mayCreate,
                'can_cancel' => $batch->isLive() && ($mayCreate || $mayApprove),
                'items' => $batch->items()->with('payable.settlement.project')->orderBy('id')->get()->map(fn (PayoutBatchItem $item): array => [
                    'id' => (int) $item->getKey(),
                    'payee' => (string) $item->payee_name,
                    'kind' => $item->payable_type === (new SettlementPayout)->getMorphClass() ? __('Investor') : __('Channel partner'),
                    'project' => $item->payable?->settlement?->project?->project_code,
                    'account' => $item->accountDisplay(),
                    'amount' => $this->decimal($item->amount),
                    'status' => (string) $item->status,
                    'status_label' => PayoutBatchItem::statusLabel($item->status),
                    'failure_reason' => $item->failure_reason,
                    'can_mark_failed' => $paying && $mayCreate && $item->status === PayoutBatchItem::STATUS_PENDING,
                ])->all(),
            ]);
        });
    }

    public function batchApprove(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.payout_batch_approve', function () use ($request, $id): JsonResponse {
            $batch = PayoutBatch::query()->findOrFail($id);

            return $this->decide(fn () => app(PayoutBatchService::class)->approve($batch, $this->user($request)), __('Batch approved'));
        });
    }

    public function batchComplete(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.payout_batch_create', function () use ($request, $id): JsonResponse {
            $batch = PayoutBatch::query()->findOrFail($id);
            $reference = trim((string) $request->input('bank_reference', ''));
            $paidOn = (string) $request->input('paid_on', '');

            if (mb_strlen($reference) > 255) {
                return $this->refusedWith(__('Write a shorter reference.'));
            }

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidOn)) {
                return $this->refusedWith(__('Choose the day it was paid.'));
            }

            // The service checks the batch state and that the reference is there.
            return $this->decide(fn () => app(PayoutBatchService::class)->complete($batch, $this->user($request), $reference, $paidOn), __('Batch recorded as paid'));
        });
    }

    public function batchCancel(Request $request, int $company, int $id): JsonResponse
    {
        $user = $this->user($request);
        // Either batch permission may cancel (the web's own rule); the service checks it again.
        $permission = $user->hasPermission('investments.payout_batch_create') ? 'investments.payout_batch_create' : 'investments.payout_batch_approve';

        return $this->inCompany($request, $company, $permission, function () use ($request, $id): JsonResponse {
            $batch = PayoutBatch::query()->findOrFail($id);
            $reason = trim((string) $request->input('reason', ''));

            if (mb_strlen($reason) > 2000) {
                return $this->refusedWith(__('Write a shorter reason.'));
            }

            return $this->decide(fn () => app(PayoutBatchService::class)->cancel($batch, $this->user($request), $reason), __('Batch cancelled'));
        });
    }

    public function batchItemFailed(Request $request, int $company, int $id, int $item): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.payout_batch_create', function () use ($request, $id, $item): JsonResponse {
            $record = PayoutBatchItem::query()->where('payout_batch_id', $id)->findOrFail($item);
            $reason = trim((string) $request->input('reason', ''));

            if (mb_strlen($reason) > 2000) {
                return $this->refusedWith(__('Write a shorter reason.'));
            }

            return $this->decide(fn () => app(PayoutBatchService::class)->markItemFailed($record, $this->user($request), $reason), __('Payout marked failed'));
        });
    }

    // ---- Helpers -------------------------------------------------------

    /** The web page's own rule (PayoutBatchResource::canViewAny). */
    protected function mayOpenBatches(User $user): bool
    {
        return $user->hasPermission('investments.payout_batch_create') || $user->hasPermission('investments.payout_batch_approve');
    }

    /** "m:12" (a group deposit) or "i:34" (an investment), as the web's form. */
    protected function resolveTarget(string $key): Investment|InvestorGroupMember|null
    {
        [$kind, $id] = array_pad(explode(':', $key, 2), 2, null);

        if (! ctype_digit((string) $id)) {
            return null;
        }

        return match ($kind) {
            'm' => InvestorGroupMember::query()->find((int) $id),
            'i' => Investment::query()->find((int) $id),
            default => null,
        };
    }

    protected function placeOf(Investment|InvestorGroupMember $record): ?string
    {
        if ($record instanceof InvestorGroupMember) {
            return $record->group?->name;
        }

        return $record->project?->name;
    }

    /** Runs a service step; its refusals come back as the ERP's own words. */
    protected function decide(callable $work, string $message): JsonResponse
    {
        try {
            $work();
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        } catch (RuntimeException $exception) {
            return $this->refusedWith(__($exception->getMessage()));
        }

        return response()->json(['ok' => true, 'message' => $message]);
    }

    protected function refusedWith(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }

    /** @return array<string, mixed> */
    protected function settlementRow(ProjectSettlement $settlement): array
    {
        return [
            'id' => (int) $settlement->getKey(),
            'project' => (string) $settlement->project?->name,
            'project_id' => (int) $settlement->project_id,
            'project_code' => $settlement->project?->project_code,
            'group_id' => $settlement->project?->group_id === null ? null : (int) $settlement->project->group_id,
            'net_profit' => $this->decimal($settlement->net_profit),
            'investor_pool' => $this->decimal($settlement->investor_pool_amount),
            'company_net' => $this->decimal($settlement->company_net_amount),
            'outcome' => (string) $settlement->outcome,
            'outcome_label' => Lang::map(ProjectSettlement::OUTCOMES)[$settlement->outcome] ?? (string) $settlement->outcome,
            'is_loss' => (float) $settlement->net_profit < 0,
            'by_hand' => $settlement->isManualBasis(),
            'status' => (string) $settlement->status,
            'status_label' => __(ProjectSettlement::STATUSES[$settlement->status] ?? (string) $settlement->status),
            'settled_at' => $settlement->settled_at?->toIso8601String(),
            'pending_payouts' => (int) ($settlement->pending_payouts ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    protected function batchRow(PayoutBatch $batch): array
    {
        return [
            'id' => (int) $batch->getKey(),
            'label' => $batch->label(),
            'status' => (string) $batch->status,
            'status_label' => PayoutBatch::statusLabel($batch->status),
            'live' => $batch->isLive(),
            'item_count' => (int) $batch->item_count,
            'total' => $this->decimal($batch->total_amount),
            'payout_date' => $batch->payout_date?->toDateString(),
            'made_by' => $batch->creator?->name,
            'approved_by' => $batch->approver?->name,
            'made_at' => $batch->created_at?->toIso8601String(),
        ];
    }
}
