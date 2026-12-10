<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Support\SupportService;
use App\Models\ChannelPartner;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorBankAccount;
use App\Models\InvestorPortalAccount;
use App\Models\SupportThread;
use App\Services\CompanySettingsService;
use App\Services\InvestorBankAccountService;
use App\Services\InvestorPortfolio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Investor Portal phase 2 on the phone (docs/mobile-app/ARCHITECTURE.md §3.3):
 * I9 Support (App\Filament\Ims\Portal\Pages\Support) and I10 Profile, payment
 * accounts and nominees (App\Filament\Investor\Pages\Profile, BankAccounts,
 * App\Filament\Ims\Portal\Pages\Nominees). Same services and rules as those
 * pages; each company is read under its own company context. Nominees are
 * shown only — changing them stays on the website.
 */
class InvestorAccountController extends Controller
{
    public function __construct(protected InvestorPortfolio $portfolio) {}

    // ---- I9 Support ------------------------------------------------------

    /** The person's conversations in every company where IMS is live, newest first, and where a new one can go. */
    public function support(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $settings = app(CompanySettingsService::class);
        $threads = collect();
        $companies = [];
        $projects = [];

        foreach ($this->supportEntries($current) as $entry) {
            $company = $entry['company'];
            $name = $settings->name($company);
            $companies[] = ['key' => (string) $company->getKey(), 'label' => $name];

            $this->portfolio->inCompany($current, (int) $company->getKey(), function (InvestorPortalAccount $account) use ($company, $name, &$threads, &$projects): void {
                SupportThread::query()->where('investor_portal_account_id', $account->getKey())->with('project')->latest('last_message_at')->get()
                    ->each(function (SupportThread $thread) use ($company, $name, &$threads): void {
                        $threads->push([
                            'company_id' => (int) $company->getKey(),
                            'company' => $name,
                            'id' => (int) $thread->getKey(),
                            'subject' => (string) $thread->subject,
                            'project' => $thread->project?->name,
                            'status' => (string) $thread->status,
                            'unread' => (bool) $thread->investor_unread,
                            'last_message_at' => $thread->last_message_at?->toIso8601String(),
                        ]);
                    });

                foreach ($this->projectOptions($account) as $id => $label) {
                    $projects[] = ['key' => $company->getKey().':'.$id, 'label' => $label];
                }
            });
        }

        return response()->json([
            'ok' => true,
            'items' => $threads->sortByDesc('last_message_at')->values()->all(),
            'companies' => $companies,
            'projects' => $projects,
        ]);
    }

    /** One of the person's own conversations; opening it marks it read, as on the web. */
    public function supportThread(Request $request, int $company, int $thread): JsonResponse
    {
        $this->abortUnlessSupportCompany($request, $company);

        return $this->portfolio->inCompany($this->account($request), $company, function (InvestorPortalAccount $account) use ($thread, $company): JsonResponse {
            $record = $this->ownThread($account, $thread);
            app(SupportService::class)->markReadByInvestor($record);

            return response()->json([
                'ok' => true,
                'company_id' => $company,
                'company' => app(CompanySettingsService::class)->name(),
                'id' => (int) $record->getKey(),
                'subject' => (string) $record->subject,
                'project' => $record->project?->name,
                'status' => (string) $record->status,
                'can_reply' => true,
                'can_close' => false,
                'messages' => $record->messages()->orderBy('id')->get()->map(fn ($message): array => [
                    'id' => (int) $message->getKey(),
                    'from_staff' => (bool) $message->from_staff,
                    'by' => $message->from_staff ? __('Office') : (string) $account->name,
                    'body' => (string) $message->body,
                    'sent_at' => $message->created_at?->toIso8601String(),
                ])->values()->all(),
            ]);
        });
    }

    /** A new question to the office of the chosen company (the person's home company when none is chosen). */
    public function supportOpen(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $companyId = (int) ($request->input('company_id') ?: $current->company_id);
        $this->abortUnlessSupportCompany($request, $companyId);

        try {
            $thread = $this->portfolio->inCompany($current, $companyId, function (InvestorPortalAccount $account) use ($request): SupportThread {
                $projectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;
                $projectId = $projectId !== null && array_key_exists($projectId, $this->projectOptions($account)) ? $projectId : null;

                return app(SupportService::class)->open($account, (string) $request->input('subject', ''), (string) $request->input('body', ''), $projectId);
            });
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        }

        return response()->json(['ok' => true, 'message' => __('Sent. The office will answer here.'), 'company_id' => $companyId, 'id' => (int) $thread->getKey()]);
    }

    public function supportReply(Request $request, int $company, int $thread): JsonResponse
    {
        $this->abortUnlessSupportCompany($request, $company);

        try {
            $this->portfolio->inCompany($this->account($request), $company, function (InvestorPortalAccount $account) use ($request, $thread): void {
                app(SupportService::class)->investorReply($this->ownThread($account, $thread), $account, (string) $request->input('body', ''));
            });
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        }

        return response()->json(['ok' => true]);
    }

    // ---- I10 Profile, payment accounts, nominees --------------------------

    /**
     * The details the company holds (read-only, as on the web Profile page:
     * a change goes through the office), the nominees, and the payment
     * accounts in every company.
     */
    public function details(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $settings = app(CompanySettingsService::class);
        $investor = $current->isInvestor() ? $current->investor : null;
        $partner = $current->isChannelPartner() ? $current->channelPartner : null;
        $id = $investor?->investorId();

        $accounts = [];
        $companies = [];

        foreach ($this->portfolio->entries($current) as $entry) {
            $company = $entry['company'];
            $name = $settings->name($company);
            $companies[] = ['key' => (string) $company->getKey(), 'label' => $name];

            $this->portfolio->inCompany($current, (int) $company->getKey(), function (InvestorPortalAccount $account) use ($company, $name, &$accounts): void {
                $this->ownBankAccounts($account)->orderByDesc('id')->get()->each(function (InvestorBankAccount $bank) use ($company, $name, &$accounts): void {
                    $accounts[] = [
                        'company_id' => (int) $company->getKey(),
                        'company' => $name,
                        'id' => (int) $bank->getKey(),
                        'type' => (string) $bank->type,
                        'display' => $bank->displayName(),
                        'account_name' => $bank->account_name,
                        'status' => (string) $bank->status,
                        'status_label' => InvestorBankAccount::statusLabel($bank->status),
                        'rejection_reason' => $bank->rejection_reason,
                        'is_default' => (bool) $bank->is_default,
                    ];
                });
            });
        }

        return response()->json([
            'ok' => true,
            'name' => (string) $current->name,
            'phone' => $current->phone,
            'email' => $investor?->email ?? $partner?->email,
            'address' => $investor?->address ?? $partner?->address,
            'is_company' => (bool) ($investor?->isCompany() ?? false),
            // The ID is shown with only its last 4 characters on the phone.
            'investor_id_masked' => $id === null || $id === '' ? null : '••••'.mb_substr($id, -4),
            'tin_number' => $investor?->isCompany() ? $investor->tin_number : null,
            'representative' => $investor?->isCompany() ? [
                'name' => $investor->representative_name,
                'designation' => $investor->representative_designation,
                'phone' => $investor->representative_phone,
            ] : null,
            'nominees' => $investor === null || $investor->isCompany() ? [] : $investor->nomineeList()->map(fn (array $nominee): array => [
                'name' => $nominee['name'],
                'relation' => $nominee['relation'],
                'phone' => $nominee['phone'],
                'share' => $nominee['share'],
            ])->values()->all(),
            'payment_accounts' => $accounts,
            'companies' => $companies,
            'mfs_providers' => collect(InvestorBankAccount::MFS_PROVIDERS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
        ]);
    }

    /** Adds a payment account in the chosen company; it waits for the company's approval (InvestorBankAccountService). */
    public function addBankAccount(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $companyId = (int) ($request->input('company_id') ?: $current->company_id);

        try {
            $this->portfolio->inCompany($current, $companyId, function (InvestorPortalAccount $account) use ($request): void {
                $holder = $this->holder($account);
                abort_if($holder === null, 403);

                app(InvestorBankAccountService::class)->add($holder, $request->only(['type', 'bank_name', 'branch_name', 'routing_number', 'account_name', 'account_number', 'mfs_provider', 'mfs_number']));
            });
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        }

        return response()->json(['ok' => true, 'message' => __('Sent to the company for approval.')]);
    }

    // ---- helpers -----------------------------------------------------------

    /**
     * Companies where Support is open to this person: an investor account in a
     * company where IMS is live (the Support page lives in the IMS portal).
     *
     * @return \Illuminate\Support\Collection<int, array{company: \App\Models\Company, account: InvestorPortalAccount}>
     */
    protected function supportEntries(InvestorPortalAccount $current): \Illuminate\Support\Collection
    {
        return $this->portfolio->entries($current)
            ->filter(fn (array $entry): bool => $entry['account']->isInvestor() && $entry['company']->imsIsLive())
            ->values();
    }

    protected function abortUnlessSupportCompany(Request $request, int $companyId): void
    {
        abort_unless($this->supportEntries($this->account($request))->contains(fn (array $entry): bool => (int) $entry['company']->getKey() === $companyId), 404);
    }

    protected function ownThread(InvestorPortalAccount $account, int $thread): SupportThread
    {
        $record = SupportThread::query()->where('investor_portal_account_id', $account->getKey())->with(['messages', 'project'])->find($thread);
        abort_if($record === null, 404);

        return $record;
    }

    /** @return array<int, string> the projects the investor has money in (the web Support page's choice) */
    protected function projectOptions(InvestorPortalAccount $account): array
    {
        return InvestmentProject::query()->whereIn('id', Investment::query()->where('investor_id', $account->investor_id ?? 0)->select('project_id'))->pluck('name', 'id')->all();
    }

    protected function holder(InvestorPortalAccount $account): Investor|ChannelPartner|null
    {
        return $account->isInvestor() ? $account->investor : ($account->isChannelPartner() ? $account->channelPartner : null);
    }

    /** The web BankAccounts page's own accounts query. */
    protected function ownBankAccounts(InvestorPortalAccount $account): Builder
    {
        return InvestorBankAccount::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('holder_type', (new Investor)->getMorphClass())->where('holder_id', $account->isInvestor() ? $account->investor_id : 0))
            ->orWhere(fn (Builder $query) => $query->where('holder_type', (new ChannelPartner)->getMorphClass())->where('holder_id', $account->isChannelPartner() ? $account->channel_partner_id : 0)));
    }

    protected function account(Request $request): InvestorPortalAccount
    {
        return $request->attributes->get('mobile_app_account');
    }

    protected function refused(ValidationException $exception): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => (string) collect($exception->errors())->flatten()->first()], 422);
    }
}
