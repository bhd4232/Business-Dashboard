<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Ims\Kyc\KycService;
use App\Models\AgreementAcceptance;
use App\Models\AgreementTemplate;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Services\AgreementService;
use App\Services\CompanySettingsService;
use App\Services\InvestorPortfolio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Investor Portal phase 2 on the phone (docs/mobile-app/ARCHITECTURE.md §3.3):
 * I11 KYC (App\Filament\Ims\Portal\Pages\Kyc) and I6 Agreements
 * (App\Filament\Investor\Pages\Agreements). Same services and rules as those
 * pages: KycService::submit and AgreementService::accept; each company is
 * read under its own company context. The phone scans the NID card with
 * Google's on-device document scanner and sends JPEG pictures.
 */
class InvestorKycController extends Controller
{
    /** Statuses in which the web KYC page lets the investor send pictures. */
    private const SENDABLE = [Investor::KYC_NOT_SUBMITTED, Investor::KYC_REJECTED, Investor::KYC_PENDING];

    public function __construct(protected InvestorPortfolio $portfolio) {}

    // ---- I11 KYC -----------------------------------------------------------

    /** Where the KYC stands in every company where the KYC page is open (an investor entry with IMS live). */
    public function kyc(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $settings = app(CompanySettingsService::class);
        $items = [];

        foreach ($this->kycEntries($current) as $entry) {
            $company = $entry['company'];
            $name = $settings->name($company);

            $this->portfolio->inCompany($current, (int) $company->getKey(), function (InvestorPortalAccount $account) use ($company, $name, &$items): void {
                $investor = $account->investor;
                $status = (string) ($investor->kyc_status ?: Investor::KYC_NOT_SUBMITTED);

                $items[] = [
                    'company_id' => (int) $company->getKey(),
                    'company' => $name,
                    'status' => $status,
                    'status_label' => Investor::kycStatusLabel($status),
                    'note' => $status === Investor::KYC_REJECTED ? $investor->kyc_note : null,
                    'can_send' => in_array($status, self::SENDABLE, true),
                    'needs_nid_number' => blank($investor->nid_number),
                    'needs_date_of_birth' => blank($investor->date_of_birth),
                ];
            });
        }

        return response()->json(['ok' => true, 'items' => $items]);
    }

    /** The NID front, back and a selfie (as on the web page); the investor's own act. */
    public function kycSubmit(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $companyId = (int) ($request->input('company_id') ?: $current->company_id);
        abort_unless($this->kycEntries($current)->contains(fn (array $entry): bool => (int) $entry['company']->getKey() === $companyId), 404);

        try {
            $this->portfolio->inCompany($current, $companyId, function (InvestorPortalAccount $account) use ($request): void {
                $investor = $account->investor;

                if (! in_array((string) ($investor->kyc_status ?: Investor::KYC_NOT_SUBMITTED), self::SENDABLE, true)) {
                    throw ValidationException::withMessages(['kyc' => __('This KYC is already verified.')]);
                }

                // The web form's rules: three pictures, each at most 8 MB; NID number and date of birth only when missing.
                $data = validator($request->all(), [
                    'nid_front' => ['required', 'file', 'image', 'max:8192'],
                    'nid_back' => ['required', 'file', 'image', 'max:8192'],
                    'selfie' => ['required', 'file', 'image', 'max:8192'],
                    'nid_number' => [blank($investor->nid_number) ? 'required' : 'nullable', 'string', 'max:30'],
                    'date_of_birth' => [blank($investor->date_of_birth) ? 'required' : 'nullable', 'date', 'before_or_equal:'.now()->subYears(18)->toDateString()],
                ], [], [
                    'nid_front' => __('Front of the NID card'),
                    'nid_back' => __('Back of the NID card'),
                    'selfie' => __('A selfie (your face, clearly)'),
                    'nid_number' => __('NID number'),
                    'date_of_birth' => __('Date of birth'),
                ])->validate();

                app(KycService::class)->submit(
                    $investor,
                    ['nid_front' => $request->file('nid_front'), 'nid_back' => $request->file('nid_back'), 'selfie' => $request->file('selfie')],
                    'investor',
                    (int) $account->getKey(),
                    ['nid_number' => $data['nid_number'] ?? null, 'date_of_birth' => $data['date_of_birth'] ?? null],
                );
            });
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        }

        return response()->json(['ok' => true, 'message' => __('Thank you. The office will check your KYC soon.')]);
    }

    // ---- I6 Agreements -----------------------------------------------------

    /** Agreements waiting to be accepted, and the ones already accepted, in every company. */
    public function agreements(Request $request): JsonResponse
    {
        $current = $this->account($request);
        $settings = app(CompanySettingsService::class);
        $waiting = [];
        $accepted = [];

        foreach ($this->portfolio->entries($current) as $entry) {
            $company = $entry['company'];
            $name = $settings->name($company);

            $this->portfolio->inCompany($current, (int) $company->getKey(), function (InvestorPortalAccount $account) use ($company, $name, &$waiting, &$accepted): void {
                app(AgreementService::class)->outstanding($account)->each(function (AgreementTemplate $template) use ($company, $name, &$waiting): void {
                    $waiting[] = [
                        'company_id' => (int) $company->getKey(),
                        'company' => $name,
                        'id' => (int) $template->getKey(),
                        'title' => (string) $template->title,
                        'version' => (int) $template->version,
                        'body' => (string) $template->body,
                    ];
                });

                AgreementAcceptance::query()->where('portal_account_id', $account->getKey())->with('template')->orderByDesc('accepted_at')->get()
                    ->each(function (AgreementAcceptance $acceptance) use ($company, $name, &$accepted): void {
                        $accepted[] = [
                            'company_id' => (int) $company->getKey(),
                            'company' => $name,
                            'id' => (int) $acceptance->getKey(),
                            'title' => (string) $acceptance->template?->title,
                            'version' => (int) $acceptance->template?->version,
                            'body' => (string) $acceptance->template?->body,
                            'accepted_at' => $acceptance->accepted_at?->toIso8601String(),
                        ];
                    });
            });
        }

        return response()->json(['ok' => true, 'waiting' => $waiting, 'accepted' => $accepted]);
    }

    /** "I have read and agree": recorded with time, IP and device by AgreementService, as on the web. */
    public function acceptAgreement(Request $request, int $company, int $template): JsonResponse
    {
        $current = $this->account($request);
        abort_unless($this->portfolio->entries($current)->contains(fn (array $entry): bool => (int) $entry['company']->getKey() === $company), 404);

        try {
            $this->portfolio->inCompany($current, $company, function (InvestorPortalAccount $account) use ($request, $template): void {
                $record = app(AgreementService::class)->outstanding($account)->firstWhere('id', $template);
                abort_if($record === null, 404);

                app(AgreementService::class)->accept($account, $record, $request);
            });
        } catch (ValidationException $exception) {
            return $this->refused($exception);
        }

        return response()->json(['ok' => true, 'message' => __('Thank you. Your acceptance is recorded.')]);
    }

    // ---- helpers -----------------------------------------------------------

    /**
     * Companies where the KYC page is open: an investor account in a company where IMS is live.
     *
     * @return \Illuminate\Support\Collection<int, array{company: \App\Models\Company, account: InvestorPortalAccount}>
     */
    protected function kycEntries(InvestorPortalAccount $current): \Illuminate\Support\Collection
    {
        return $this->portfolio->entries($current)
            ->filter(fn (array $entry): bool => $entry['account']->isInvestor() && $entry['company']->imsIsLive())
            ->values();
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
