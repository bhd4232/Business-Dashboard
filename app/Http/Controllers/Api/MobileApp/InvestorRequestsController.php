<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Support\ImsNumbers;
use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestorCycleElection;
use App\Models\InvestorGroupMember;
use App\Models\InvestorPortalAccount;
use App\Models\InvestorRequest;
use App\Models\SettlementPayout;
use App\Services\CompanySettingsService;
use App\Services\Investment\InvestmentTargets;
use App\Services\InvestorPortalService;
use App\Services\InvestorPortfolio;
use App\Services\InvestorRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Investor Portal phase 2 on the phone (docs/mobile-app/ARCHITECTURE.md §3.3):
 * I12 "My businesses" and I7 "Requests". The same readers, choices and
 * InvestorRequestService as the web pages App\Filament\Investor\Pages\MyBusinesses
 * and App\Filament\Investor\Pages\Requests; nothing is decided here. Money is
 * sent as decimal strings and is never added across companies.
 */
class InvestorRequestsController extends Controller
{
    public function __construct(
        protected InvestorPortfolio $portfolio,
        protected InvestorPortalService $portal,
    ) {}

    /** I12 My businesses: one row per company, each worked out in its own company. */
    public function businesses(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $settings = app(CompanySettingsService::class);
        $rows = [];

        foreach ($this->portfolio->entries($current) as $entry) {
            $company = $entry['company'];
            $row = $this->portfolio->inCompany($current, (int) $company->getKey(), function (InvestorPortalAccount $account) use ($company, $current, $settings): array {
                $investor = $account->investor_id !== null && $account->investor()->exists();
                $partner = $account->isChannelPartner();
                $summary = $investor ? $this->portal->investorSummary($account) : [];

                return [
                    'company_id' => (int) $company->getKey(),
                    'name' => $settings->name($company),
                    'currency' => $company->currency ?: 'BDT',
                    'current' => (int) $company->getKey() === (int) $current->company_id,
                    'investor' => $investor,
                    'partner' => $partner,
                    'capital_at_work' => $this->money($summary['capital_at_work'] ?? 0),
                    'total_invested' => $this->money($summary['total_invested'] ?? 0),
                    'profit_received' => $this->money($summary['profit_received'] ?? 0),
                    'profit_pending' => $this->money($summary['profit_pending'] ?? 0),
                    'commission_due' => $this->money($partner ? ($this->portal->partnerSummary($account)['due'] ?? 0) : 0),
                ];
            });

            $rows[] = $row;
        }

        return response()->json(['ok' => true, 'items' => $rows]);
    }

    /** I7 The person's requests in every company, newest first. */
    public function requests(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'items' => array_map(fn (array $row): array => [
                'company_id' => (int) $row['company_id'],
                'id' => (int) $row['request_id'],
                'company' => (string) $row['company_name'],
                'currency' => (string) $row['currency'],
                'type' => (string) $row['type'],
                'type_label' => InvestorRequest::typeLabel($row['type']),
                'about' => (string) $row['about'],
                'amount' => $row['amount'] === null ? null : $this->money($row['amount']),
                'status' => (string) $row['status'],
                'status_label' => InvestorRequest::statusLabel($row['status']),
                'answer' => $row['admin_note'],
                'created_at' => $row['created_at']?->toDateString(),
                'can_cancel' => (bool) $row['pending'],
            ], $this->portfolio->requests($this->account($request))),
        ]);
    }

    /**
     * The new-request form's choices, the same as the web form: the kinds this
     * person may send, and every choice keyed "<company id>:<key>".
     */
    public function options(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $targets = app(InvestmentTargets::class);

        return response()->json([
            'ok' => true,
            'types' => $this->pairs(array_map(fn (string $label): string => __($label), $this->allowedTypes($account))),
            'targets' => $this->pairs($this->portfolio->choices($account, fn (): array => $targets->options())),
            'withdrawal_targets' => $this->pairs($this->portfolio->choices($account, fn (InvestorPortalAccount $one): array => $this->withdrawalOptions($one))),
            'payouts' => $this->pairs($this->portfolio->choices($account, fn (InvestorPortalAccount $one): array => $this->portal->payouts($one)
                ->where('payment_status', 'pending')->whereDoesntHave('cycleElection')->with('settlement.project')->get()
                ->mapWithKeys(fn (SettlementPayout $payout): array => [
                    $payout->getKey() => $this->portal->projectLabel($payout->settlement?->project).' — '.ImsNumbers::money($payout->total_payout, $payout->company?->currency ?: 'BDT'),
                ])->all())),
            'elections' => $this->pairs(collect(InvestorCycleElection::ELECTIONS)->map(fn (string $label): string => __($label))->all()),
            'payment_methods' => $this->pairs(collect(Investment::PAYMENT_METHODS)->map(fn (string $label): string => __($label))->all()),
        ]);
    }

    /** Sends a new request to the company of what was chosen, as the web form does. */
    public function store(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $type = (string) $request->input('type', '');

        if (! array_key_exists($type, $this->allowedTypes($account))) {
            return $this->refusedWith(__('Choose what the request is about.'));
        }

        $data = $request->only(['target', 'amount', 'payment_method', 'payment_reference', 'sent_on', 'settlement_payout_id', 'election', 'next_target', 'message']);
        $data['message'] = mb_substr(trim((string) ($data['message'] ?? '')), 0, 2000) ?: null;
        $data['payment_reference'] = filled($data['payment_reference'] ?? null) ? mb_substr((string) $data['payment_reference'], 0, 100) : null;

        if ($type === InvestorRequest::TYPE_SUPPORT && $data['message'] === null) {
            return $this->refusedWith(__('Write your question.'));
        }

        // Only a partial choice has an amount (partial reinvest, or keeping part of the profit in the group, owner 2026-12-15).
        if ($type === InvestorRequest::TYPE_REINVEST && ! in_array($data['election'] ?? null, ['partial_reinvest', 'partial_keep'], true)) {
            unset($data['amount']);
        }

        $main = match ($type) {
            InvestorRequest::TYPE_TOP_UP, InvestorRequest::TYPE_WITHDRAWAL, InvestorRequest::TYPE_EMERGENCY => 'target',
            InvestorRequest::TYPE_REINVEST => 'settlement_payout_id',
            default => null,
        };

        try {
            if ($main === null) {
                app(InvestorRequestService::class)->create($account, $type, $data);
            } else {
                $chosen = InvestorPortfolio::splitChoice($data[$main] ?? null);

                if ($chosen === null) {
                    return $this->refusedWith(__('Choose what the request is about.'));
                }

                [$companyId] = $chosen;

                foreach (['target', 'settlement_payout_id', 'next_target'] as $field) {
                    if (filled($data[$field] ?? null)) {
                        $split = InvestorPortfolio::splitChoice((string) $data[$field]);

                        // Every choice in one request belongs to the same company.
                        if ($split === null || $split[0] !== $companyId) {
                            return $this->refusedWith(__('Choose what the request is about.'));
                        }

                        $data[$field] = $split[1];
                    }
                }

                $this->portfolio->inCompany($account, $companyId, fn (InvestorPortalAccount $one) => app(InvestorRequestService::class)->create($one, $type, $data));
            }
        } catch (ValidationException $exception) {
            return $this->refusedWith((string) collect($exception->errors())->flatten()->first());
        }

        return response()->json(['ok' => true, 'message' => __('Request sent. The company will answer here.')]);
    }

    /** Cancels one of the person's own pending requests, in that request's company. */
    public function cancel(Request $request, int $company, int $investorRequest): JsonResponse
    {
        try {
            $this->portfolio->inCompany($this->account($request), $company, function (InvestorPortalAccount $account) use ($investorRequest): void {
                $record = InvestorRequest::query()->where('portal_account_id', $account->getKey())->find($investorRequest);
                abort_if($record === null, 404);
                app(InvestorRequestService::class)->cancel($account, $record);
            });
        } catch (ValidationException $exception) {
            return $this->refusedWith((string) collect($exception->errors())->flatten()->first());
        }

        return response()->json(['ok' => true]);
    }

    /**
     * The kinds of request the web form offers this person: no question while
     * IMS is live (questions go to Support), and an emergency withdrawal only
     * when the company allowed it for this investor.
     *
     * @return array<string, string>
     */
    protected function allowedTypes(InvestorPortalAccount $account): array
    {
        if (! $account->isInvestor()) {
            return [];
        }

        $company = Company::query()->find($account->company_id);

        return collect(InvestorRequest::TYPES)
            ->when($company?->imsIsLive(), fn ($types) => $types->except(InvestorRequest::TYPE_SUPPORT))
            ->when(! ($account->investor?->emergency_withdrawal_allowed ?? false), fn ($types) => $types->except(InvestorRequest::TYPE_EMERGENCY))
            ->all();
    }

    /**
     * Groups the investor is in and projects outside any group they have money
     * in, keyed g<id> / p<id> (the web Requests page's withdrawal choices).
     *
     * @return array<string, string>
     */
    protected function withdrawalOptions(InvestorPortalAccount $account): array
    {
        $targets = app(InvestmentTargets::class);
        $options = [];

        InvestorGroupMember::query()
            ->where('investor_id', $account->investor_id ?? 0)
            ->where('status', InvestorGroupMember::STATUS_ACTIVE)
            ->with('group')
            ->get()
            ->each(function (InvestorGroupMember $member) use (&$options, $targets): void {
                $options['g'.$member->group_id] = $targets->label($member->group);
            });

        $this->portal->investments($account)
            ->where('status', Investment::STATUS_ACTIVE)->whereNull('group_member_id')->with('project')->get()
            ->each(function (Investment $investment) use (&$options): void {
                $options['p'.$investment->project_id] = $this->portal->projectLabel($investment->project);
            });

        return $options;
    }

    /**
     * @param  array<string, string>  $options
     * @return list<array{key: string, label: string}>
     */
    protected function pairs(array $options): array
    {
        return collect($options)->map(fn (string $label, string|int $key): array => ['key' => (string) $key, 'label' => $label])->values()->all();
    }

    protected function account(Request $request): InvestorPortalAccount
    {
        return $request->attributes->get('mobile_app_account');
    }

    protected function refusedWith(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }

    protected function money(float|int|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
