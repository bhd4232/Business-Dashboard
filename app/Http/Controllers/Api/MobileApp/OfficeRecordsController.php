<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Investments\MoneyConfirmationService;
use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorGroupMember;
use App\Models\InvestorInvite;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ImsOfficeCompanies;
use App\Services\Investment\InvestorPlacementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The office side's lists and the one money action of phase 1
 * (docs/mobile-app/ARCHITECTURE.md O3–O8): investors, projects and the money
 * waiting to be confirmed, from every company this person may open, each read
 * under its own CompanyContext. The permissions are the web's own:
 * `investments.view` to look, `ims.investments.confirm` to confirm money
 * (MoneyConfirmationService checks it again). Money goes out as decimal strings.
 */
class OfficeRecordsController extends Controller
{
    /** Rows per company in a list; the app searches for anything further. */
    public const LIST_LIMIT = 100;

    public function __construct(
        protected ImsOfficeCompanies $companies,
        protected CompanyContext $context,
        protected MoneyConfirmationService $money,
    ) {}

    // ---- O3 / O4 Investors ---------------------------------------------

    public function investors(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        // "Lifetime invested" as the web's investor list: group money once (not once per project), without money still waiting to be confirmed.
        $items = $this->eachCompany($request, 'investments.view', fn (Company $company): array => Investor::query()
            ->withLifetimeInvested()
            ->with(['investments:id,investor_id,status', 'groupMemberships' => fn ($query) => $query->where('status', '!=', InvestorGroupMember::STATUS_WITHDRAWN)->with('group:id,group_code')])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$search.'%')))
            ->orderBy('name')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (Investor $investor): array => [
                ...$this->companyKeys($company),
                'id' => (int) $investor->getKey(),
                'name' => (string) $investor->name,
                'phone' => $investor->phone,
                'kyc_status' => (string) $investor->kyc_status,
                'status' => $investor->investmentStatus(),
                'lifetime_invested' => $this->decimal($investor->totalInvestedLifetime()),
                // The groups this investor is in now (not those left), for the app's group chips.
                'groups' => $investor->groupMemberships->map(fn (InvestorGroupMember $member): array => [
                    'id' => (int) $member->group_id,
                    'code' => (string) $member->group?->group_code,
                ])->unique('id')->values()->all(),
            ])->all());

        if ($items === null) {
            return $this->forbidden();
        }

        usort($items, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function investor(Request $request, int $company, int $investor): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.view', function (Company $company) use ($request, $investor): JsonResponse {
            $record = Investor::query()->with(['investments.project:id,project_code,name,status', 'nominees'])->withCount('bankAccounts')->findOrFail($investor);
            $user = $this->user($request);
            // Papers only for investments.manage, as on the web (InvestorResource "Paper copies").
            $canManage = $user->hasPermission('investments.manage');
            $investorId = $record->investorId();

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                'id' => (int) $record->getKey(),
                'name' => (string) $record->name,
                'phone' => $record->phone,
                // Owner 2026-12-17: the investor's own WhatsApp number (null = not given).
                'whatsapp_number' => $record->whatsapp_number,
                'email' => $record->email,
                'kyc_status' => (string) $record->kyc_status,
                'status' => $record->investmentStatus(),
                'lifetime_invested' => $this->decimal($record->totalInvestedLifetime()),
                'profit_received' => $this->decimal($record->totalProfitReceivedLifetime()),
                'investor_type' => (string) $record->investor_type,
                'guardian_name' => $record->guardian_name,
                'date_of_birth' => $record->date_of_birth?->toDateString(),
                'address' => $record->address,
                // Masked like the investor's own "My details" page: only the last 4 characters.
                'investor_id' => $investorId === null ? null : str_repeat('•', max(0, mb_strlen($investorId) - 4)).mb_substr($investorId, -4),
                'kyc_submitted_at' => $record->kyc_submitted_at?->toIso8601String(),
                'kyc_can_open' => ($user->hasPermission('ims.kyc.review') || $user->hasPermission('investments.manage')) && $record->kyc_status !== Investor::KYC_NOT_SUBMITTED,
                'nominees' => $record->nominees->map(fn ($nominee): array => [
                    'name' => (string) $nominee->name,
                    'relation' => $nominee->relation,
                    'share_percent' => $nominee->share_percent === null ? null : (float) $nominee->share_percent,
                    // The web's "Edit nominees" form shows these to `investments.manage` only; the app
                    // sends the whole list back when it saves, so nothing is lost.
                    ...($canManage ? ['phone' => $nominee->phone, 'nid' => $nominee->nid, 'address' => $nominee->address] : []),
                ])->values()->all(),
                'trade_licence_number' => $record->isCompany() ? $record->trade_licence_number : null,
                'tin_number' => $record->isCompany() ? $record->tin_number : null,
                'representative_name' => $record->isCompany() ? $record->representative_name : null,
                'representative_designation' => $record->isCompany() ? $record->representative_designation : null,
                'representative_phone' => $record->isCompany() ? $record->representative_phone : null,
                'bank_accounts' => (int) $record->bank_accounts_count,
                // The payout accounts themselves, numbers masked to the last 4 digits as ERPs and banks show them (CEO-023).
                'payout_accounts' => $record->bankAccounts()->orderByDesc('is_default')->orderBy('id')->get()->map(function ($account): array {
                    $number = (string) ($account->type === \App\Models\InvestorBankAccount::TYPE_MFS ? $account->mfs_number : $account->account_number);
                    $digits = preg_replace('/\s+/', '', $number) ?? '';

                    return [
                        'type' => (string) $account->type,
                        'provider' => (string) ($account->type === \App\Models\InvestorBankAccount::TYPE_MFS
                            ? (\App\Models\InvestorBankAccount::MFS_PROVIDERS[$account->mfs_provider] ?? $account->mfs_provider)
                            : trim($account->bank_name.($account->branch_name ? ', '.$account->branch_name : ''))),
                        'account_name' => $account->account_name,
                        'number_masked' => $digits === '' ? null : '•••• '.mb_substr($digits, -4),
                        'status' => (string) $account->status,
                        'is_default' => (bool) $account->is_default,
                    ];
                })->values()->all(),
                'can_manage' => $canManage,
                // Owner 2026-12-17: joined through an invite made for a group or project and not in it yet:
                // the app offers to add the money there.
                'invited_for' => $canManage ? $this->invitedFor($record) : null,
                'documents' => $canManage ? $record->documents()->latest('id')->limit(50)->get()
                    ->map(fn ($document): array => OfficeInvestorManageController::documentRow($company, $document))->all() : [],
                'investments' => $record->investments->sortByDesc('id')->values()->map(fn (Investment $investment): array => [
                    'id' => (int) $investment->getKey(),
                    'project' => $investment->project ? trim($investment->project->project_code.' — '.$investment->project->name, ' —') : null,
                    'amount' => $this->decimal($investment->amount),
                    'status' => (string) $investment->status,
                    'invested_at' => ($investment->invested_at ?? $investment->created_at)?->toDateString(),
                ])->all(),
            ]);
        });
    }

    /** The group or project of the invite this investor joined through, while it still takes money and they are not in it yet. */
    protected function invitedFor(Investor $record): ?array
    {
        $invite = InvestorInvite::query()->with(['group', 'project'])->where('investor_id', $record->getKey())
            ->where(fn ($query) => $query->whereNotNull('group_id')->orWhereNotNull('project_id'))
            ->latest('id')->first();

        if ($invite === null) {
            return null;
        }

        $already = $invite->group_id
            ? InvestorGroupMember::query()->where('group_id', $invite->group_id)->where('investor_id', $record->getKey())->exists()
            : Investment::query()->where('project_id', $invite->project_id)->where('investor_id', $record->getKey())->exists();

        if ($already) {
            return null;
        }

        $placement = app(InvestorPlacementService::class);

        try {
            $place = $placement->resolve($invite->placeKey());
        } catch (ValidationException) {
            return null;
        }

        return ['key' => (string) $invite->placeKey(), 'label' => $placement->label($place)];
    }

    // ---- O5 / O6 Projects ----------------------------------------------

    public function projects(Request $request): JsonResponse
    {
        $items = $this->eachCompany($request, 'investments.view', fn (Company $company): array => InvestmentProject::query()
            ->with('group:id,group_code,name')
            ->orderByRaw("CASE status WHEN 'running' THEN 0 WHEN 'open' THEN 1 WHEN 'closed' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (InvestmentProject $project): array => [...$this->companyKeys($company), ...$this->projectRow($project)])
            ->all());

        return $items === null ? $this->forbidden() : response()->json(['ok' => true, 'items' => $items]);
    }

    public function project(Request $request, int $company, int $project): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.view', function (Company $company) use ($request, $project): JsonResponse {
            $record = InvestmentProject::query()->with(['group:id,group_code,name', 'investments.investor:id,name'])->findOrFail($project);
            $canManage = $this->user($request)->hasPermission('investments.manage');

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                ...$this->projectRow($record),
                'investor_count' => $record->investments->pluck('investor_id')->unique()->count(),
                // "Move to Trash" for a project made by mistake or for testing (owner 2026-12-17).
                'can_trash' => $canManage && OfficeInvestorManageController::trashRefusal($this->user($request), $record) === null,
                'documents' => $canManage ? $record->documents()->latest('id')->limit(50)->get()
                    ->map(fn ($document): array => OfficeInvestorManageController::documentRow($company, $document))->all() : [],
                'investors' => $record->investments->sortByDesc('amount')->values()->map(fn (Investment $investment): array => [
                    'investor_id' => (int) $investment->investor_id,
                    'name' => (string) $investment->investor?->name,
                    'amount' => $this->decimal($investment->amount),
                    'status' => (string) $investment->status,
                ])->all(),
            ]);
        });
    }

    // ---- O8 Money to confirm -------------------------------------------

    public function money(Request $request): JsonResponse
    {
        $user = $this->user($request);

        // The web page's own rule (PendingMoney::canAccess).
        if (! $this->mayOpenMoney($user)) {
            return $this->forbidden();
        }

        $items = $this->eachCompany($request, null, function (Company $company) use ($user): array {
            $canConfirm = $user->hasPermission('ims.investments.confirm');
            $rows = [];

            foreach (InvestorGroupMember::query()->pending()->with(['investor', 'group'])->latest('id')->limit(self::LIST_LIMIT)->get() as $member) {
                $rows[] = $this->moneyRow($company, 'deposit', $member, $member->group ? trim($member->group->group_code.' — '.$member->group->name, ' —') : null, $canConfirm);
            }

            foreach (Investment::query()->pending()->with(['investor', 'project'])->latest('id')->limit(self::LIST_LIMIT)->get() as $investment) {
                $rows[] = $this->moneyRow($company, 'investment', $investment, $investment->project ? trim($investment->project->project_code.' — '.$investment->project->name, ' —') : null, $canConfirm);
            }

            return $rows;
        });

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['recorded_at'], (string) $a['recorded_at']));

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function confirmMoney(Request $request, int $company, string $kind, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.investments.confirm', function () use ($request, $kind, $id): JsonResponse {
            $record = $this->moneyRecord($kind, $id);

            try {
                $this->money->confirm($record, $this->user($request));
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            return response()->json(['ok' => true, 'message' => __('Money confirmed')]);
        });
    }

    public function removeMoney(Request $request, int $company, string $kind, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.investments.confirm', function () use ($request, $kind, $id): JsonResponse {
            $record = $this->moneyRecord($kind, $id);

            try {
                $this->money->discard($record, $this->user($request), (string) $request->input('reason', ''));
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            return response()->json(['ok' => true, 'message' => __('Removed')]);
        });
    }

    // ---- Helpers -------------------------------------------------------

    /**
     * Runs $read under each company this person may open and puts the rows
     * together; null when $permission is given and they lack it.
     *
     * @param  callable(Company): list<array<string, mixed>>  $read
     * @return list<array<string, mixed>>|null
     */
    protected function eachCompany(Request $request, ?string $permission, callable $read): ?array
    {
        $user = $this->user($request);

        if ($permission !== null && ! $user->hasPermission($permission)) {
            return null;
        }

        $rows = [];

        foreach ($this->companies->for($user) as $company) {
            array_push($rows, ...$this->context->within($company, fn (): array => $read($company)));
        }

        return $rows;
    }

    /** @param  callable(Company): JsonResponse  $callback */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $callback): JsonResponse
    {
        $user = $this->user($request);
        $company = $this->companies->for($user)->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        // A company this person may not open looks the same as one that does not exist.
        abort_if($company === null, 404);

        if (! $user->hasPermission($permission)) {
            return $this->forbidden();
        }

        return $this->context->within($company, fn (): JsonResponse => $callback($company));
    }

    protected function mayOpenMoney(User $user): bool
    {
        return $user->hasPermission('ims.investments.confirm') || $user->hasPermission('ims.reconcile') || $user->hasPermission('investments.manage');
    }

    protected function moneyRecord(string $kind, int $id): Investment|InvestorGroupMember
    {
        return match ($kind) {
            'deposit' => InvestorGroupMember::query()->findOrFail($id),
            'investment' => Investment::query()->findOrFail($id),
            default => abort(404),
        };
    }

    /** @return array<string, mixed> */
    protected function moneyRow(Company $company, string $kind, Investment|InvestorGroupMember $record, ?string $into, bool $canConfirm): array
    {
        return [
            ...$this->companyKeys($company),
            'kind' => $kind,
            'id' => (int) $record->getKey(),
            'investor_id' => (int) $record->investor_id,
            'investor' => (string) $record->investor?->name,
            'into' => $into,
            'amount' => $this->decimal($record->amount),
            'paid_by' => $record->payment_method ?? null,
            'reference' => $record->payment_reference,
            'kyc_status' => (string) $record->investor?->kyc_status,
            'recorded_at' => $record->created_at?->toIso8601String(),
            'can_confirm' => $canConfirm,
        ];
    }

    /** @return array<string, mixed> */
    protected function projectRow(InvestmentProject $project): array
    {
        return [
            'id' => (int) $project->getKey(),
            'code' => (string) $project->project_code,
            'name' => (string) $project->name,
            'status' => (string) $project->status,
            'group' => $project->group ? trim($project->group->group_code.' — '.$project->group->name, ' —') : null,
            'group_id' => $project->group_id === null ? null : (int) $project->group_id,
            'sequence' => $project->sequence_in_group === null ? null : (int) $project->sequence_in_group,
            'company_contribution' => $this->decimal($project->company_contribution_amount),
            'investor_share_percent' => (float) $project->investor_share_percent,
            'channel_partner_share_percent' => (float) $project->channel_partner_share_percent,
            'company_share_percent' => (float) $project->company_share_percent,
            'target' => $project->target_amount === null ? null : $this->decimal($project->target_amount),
            'invested' => $this->decimal($project->totalInvested()),
            'start_date' => $project->start_date?->toDateString(),
            'end_date' => $project->end_date?->toDateString(),
        ];
    }

    /** @return array{company_id: int, company: string, currency: string} */
    protected function companyKeys(Company $company): array
    {
        return ['company_id' => (int) $company->getKey(), 'company' => (string) $company->name, 'currency' => $company->currency ?: 'BDT'];
    }

    protected function user(Request $request): User
    {
        return $request->attributes->get('mobile_app_user');
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function refused(ValidationException $exception): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => collect($exception->errors())->flatten()->first()], 422);
    }

    protected function decimal(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
