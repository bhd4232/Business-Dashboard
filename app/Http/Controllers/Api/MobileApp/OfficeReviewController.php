<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Filament\Resources\InvestorDrafts\InvestorDraftResource;
use App\Filament\Resources\InvestorRequests\InvestorRequestResource;
use App\Ims\Files\ImsFiles;
use App\Ims\Kyc\KycService;
use App\Models\Company;
use App\Models\Investor;
use App\Models\InvestorDraft;
use App\Models\InvestorKycDocument;
use App\Models\InvestorRequest;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Investment\InvestorImportService;
use App\Services\InvestorOnboardingService;
use App\Services\InvestorRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 2 office pages (docs/mobile-app/ARCHITECTURE.md O9, O14, O15): KYC
 * review, investor requests and new applications (investor drafts). Every
 * rule is the web's own — the same permission checks as the Filament pages
 * (KycReviewResource, InvestorRequestResource, InvestorDraftResource) and the
 * same services do the work (KycService, InvestorRequestService,
 * InvestorImportService, InvestorOnboardingService). What needs a money form
 * on the web (a top-up or an emergency withdrawal) or editing a draft stays on
 * the website; the app says so instead of inventing its own form.
 */
class OfficeReviewController extends OfficeRecordsController
{
    /** Request types the app can decide; the rest need the web's money form. */
    public const APP_DECIDES = [InvestorRequest::TYPE_WITHDRAWAL, InvestorRequest::TYPE_REINVEST, InvestorRequest::TYPE_SUPPORT];

    // ---- O9 KYC review -------------------------------------------------

    public function kycList(Request $request): JsonResponse
    {
        if (! $this->mayOpenKyc($this->user($request))) {
            return $this->forbidden();
        }

        // The web list opens on the ones waiting for review.
        $items = $this->eachCompany($request, null, fn (Company $company): array => Investor::query()
            ->where('kyc_status', Investor::KYC_PENDING)
            ->orderByDesc('kyc_submitted_at')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (Investor $investor): array => [
                ...$this->companyKeys($company),
                'id' => (int) $investor->getKey(),
                'name' => (string) $investor->name,
                'phone' => $investor->phone,
                'kyc_status' => (string) $investor->kyc_status,
                'kyc_label' => Investor::kycStatusLabel($investor->kyc_status),
                'sent_at' => $investor->kyc_submitted_at?->toIso8601String(),
            ])->all());

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['sent_at'], (string) $a['sent_at']));

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function kycShow(Request $request, int $company, int $investor): JsonResponse
    {
        return $this->inKycCompany($request, $company, function (Company $company) use ($request, $investor): JsonResponse {
            $record = Investor::query()->findOrFail($investor);
            $saved = $record->kyc_check ?? [];
            $pictures = $record->kycDocuments()->latest('id')->get()->unique('type')->keyBy('type');

            return response()->json([
                'ok' => true,
                ...$this->companyKeys($company),
                ...$this->kycDetail($record, $pictures->all(), app(KycService::class)->checklist($record, $saved['ocr']['state'] ?? null)),
                'can_review' => $this->user($request)->hasPermission('ims.kyc.review') && $record->kyc_status === Investor::KYC_PENDING,
            ]);
        });
    }

    /** One KYC picture, as the office file route: logged, never cached. */
    public function kycPicture(Request $request, int $company, int $document): Response
    {
        return $this->inKycCompany($request, $company, function (Company $company) use ($document): Response {
            $record = InvestorKycDocument::query()->findOrFail($document);
            app(AuditLogService::class)->record('ims.kyc_picture_viewed', $record, null, ['type' => $record->type, 'via' => 'app']);

            $response = app(ImsFiles::class)->response($company, $record->path, $record->type);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        });
    }

    public function kycApprove(Request $request, int $company, int $investor): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.kyc.review', function () use ($request, $investor): JsonResponse {
            try {
                app(KycService::class)->approve(Investor::query()->findOrFail($investor), $this->user($request));
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            return response()->json(['ok' => true, 'message' => __('KYC approved')]);
        });
    }

    public function kycReject(Request $request, int $company, int $investor): JsonResponse
    {
        return $this->inCompany($request, $company, 'ims.kyc.review', function () use ($request, $investor): JsonResponse {
            try {
                app(KycService::class)->reject(Investor::query()->findOrFail($investor), $this->user($request), (string) $request->input('reason', ''));
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            return response()->json(['ok' => true, 'message' => __('KYC turned down')]);
        });
    }

    // ---- O14 Investor requests ----------------------------------------

    public function requests(Request $request): JsonResponse
    {
        $user = $this->user($request);

        // The web list opens on the pending ones.
        $items = $this->eachCompany($request, 'investments.view', fn (Company $company): array => InvestorRequest::query()
            ->with(['investor', 'project', 'group', 'payout.settlement.project'])
            ->where('status', InvestorRequest::STATUS_PENDING)
            ->latest('id')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (InvestorRequest $record): array => [...$this->companyKeys($company), ...$this->requestRow($record, $user)])
            ->all());

        if ($items === null) {
            return $this->forbidden();
        }

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['sent_at'], (string) $a['sent_at']));

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function requestApprove(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.view', function () use ($request, $id): JsonResponse {
            $record = InvestorRequest::query()->findOrFail($id);

            if (! in_array($record->type, self::APP_DECIDES, true)) {
                return response()->json(['ok' => false, 'error' => 'website_only', 'message' => __('This request needs the money details. Approve it on the website.')], 422);
            }

            try {
                app(InvestorRequestService::class)->approve($record, $this->user($request), ['admin_note' => $request->input('note')]);
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            return response()->json(['ok' => true, 'message' => __('Request approved')]);
        });
    }

    public function requestReject(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.view', function () use ($request, $id): JsonResponse {
            $record = InvestorRequest::query()->findOrFail($id);
            $note = trim((string) $request->input('note', ''));

            try {
                // The service checks the decided state; the permission check is the web's own (canDecide).
                if (! $this->user($request)->hasPermission(InvestorRequestService::permissionFor($record->type))) {
                    throw ValidationException::withMessages(['request' => __('You do not have permission to decide this request.')]);
                }

                if (mb_strlen($note) > 2000) {
                    throw ValidationException::withMessages(['admin_note' => __('Write a shorter reason.')]);
                }

                app(InvestorRequestService::class)->reject($record, $this->user($request), $note);
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            return response()->json(['ok' => true, 'message' => __('Request rejected')]);
        });
    }

    // ---- O15 New applications (investor drafts) ------------------------

    public function drafts(Request $request): JsonResponse
    {
        $items = $this->eachCompany($request, 'investments.manage', fn (Company $company): array => InvestorDraft::query()
            ->with(['existingInvestor:id,name,phone', 'project:id,project_code,name', 'group:id,group_code,name'])
            ->orderBy('id')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (InvestorDraft $draft): array => [...$this->companyKeys($company), ...$this->draftRow($draft)])
            ->all());

        return $items === null ? $this->forbidden() : response()->json(['ok' => true, 'items' => $items]);
    }

    public function draftConfirm(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.manage', function () use ($id): JsonResponse {
            $draft = InvestorDraft::query()->with('existingInvestor')->findOrFail($id);
            $message = InvestorDraftResource::confirmedMessage($draft);

            try {
                app(InvestorImportService::class)->confirm($draft);
            } catch (ValidationException $exception) {
                return $this->refused($exception);
            }

            return response()->json(['ok' => true, 'message' => $message]);
        });
    }

    public function draftReject(Request $request, int $company, int $id): JsonResponse
    {
        return $this->inCompany($request, $company, 'investments.manage', function () use ($request, $id): JsonResponse {
            $draft = InvestorDraft::query()->findOrFail($id);
            $reason = trim((string) $request->input('reason', ''));

            // "Reject application" is only for portal sign-ups (the web hides it for imported rows).
            if ($draft->source !== InvestorDraft::SOURCE_PORTAL) {
                return response()->json(['ok' => false, 'error' => 'website_only', 'message' => __('Only an application from the investor portal can be rejected here.')], 422);
            }

            if ($reason === '' || mb_strlen($reason) > 1000) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Give the applicant a reason.')], 422);
            }

            app(InvestorOnboardingService::class)->reject($draft, $reason);
            // A turned-down application is closed, not kept in Trash (its files are already gone).
            $draft->forceDelete();

            return response()->json(['ok' => true, 'message' => __('Application rejected')]);
        });
    }

    // ---- Helpers -------------------------------------------------------

    /** The web page's own rule (KycReviewResource::canAccess). */
    protected function mayOpenKyc(User $user): bool
    {
        return $user->hasPermission('ims.kyc.review') || $user->hasPermission('investments.manage');
    }

    /** @param  callable(Company): Response  $callback */
    protected function inKycCompany(Request $request, int $companyId, callable $callback): Response
    {
        $user = $this->user($request);
        $company = $this->companies->for($user)->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        abort_if($company === null, 404);

        if (! $this->mayOpenKyc($user)) {
            return $this->forbidden();
        }

        return $this->context->within($company, fn (): Response => $callback($company));
    }

    /**
     * @param  array<string, InvestorKycDocument>  $pictures  type => latest picture
     * @param  array<string, array<string, mixed>>  $checklist
     * @return array<string, mixed>
     */
    protected function kycDetail(Investor $investor, array $pictures, array $checklist): array
    {
        return [
            'id' => (int) $investor->getKey(),
            'name' => (string) $investor->name,
            'phone' => $investor->phone,
            'date_of_birth' => $investor->date_of_birth?->toDateString(),
            'nid' => $investor->investorId(),
            'kyc_status' => (string) $investor->kyc_status,
            'kyc_label' => Investor::kycStatusLabel($investor->kyc_status),
            'note' => $investor->kyc_note,
            'sent_at' => $investor->kyc_submitted_at?->toIso8601String(),
            'pictures' => collect(InvestorKycDocument::REQUIRED)->map(fn (string $type): array => [
                'type' => $type,
                'label' => InvestorKycDocument::typeLabel($type),
                'id' => isset($pictures[$type]) ? (int) $pictures[$type]->getKey() : null,
            ])->all(),
            'checks' => collect($checklist)->map(fn (array $item, string $key): array => [
                'key' => $key,
                'ok' => $item['ok'],
                'label' => __($item['label']),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function requestRow(InvestorRequest $record, User $user): array
    {
        $mayDecide = $record->isPending() && $user->hasPermission(InvestorRequestService::permissionFor($record->type));

        return [
            'id' => (int) $record->getKey(),
            'type' => (string) $record->type,
            'type_label' => InvestorRequest::typeLabel($record->type),
            'investor' => (string) $record->investor?->name,
            'phone' => $record->investor?->phone,
            'details' => InvestorRequestResource::details($record),
            'message' => $record->message,
            'amount' => $record->amount === null ? null : $this->decimal($record->amount),
            'status' => (string) $record->status,
            'sent_at' => $record->created_at?->toIso8601String(),
            'can_decide' => $mayDecide,
            // Decided in the app only when the web asks for nothing but a note.
            'app_can_approve' => $mayDecide && in_array($record->type, self::APP_DECIDES, true),
            'note_required' => $record->type === InvestorRequest::TYPE_SUPPORT,
        ];
    }

    /** @return array<string, mixed> */
    protected function draftRow(InvestorDraft $draft): array
    {
        $issues = $draft->blockingIssues();
        $target = $draft->group ? ($draft->group->group_code ?: $draft->group->name) : ($draft->project ? ($draft->project->project_code ?: $draft->project->name) : null);

        return [
            'id' => (int) $draft->getKey(),
            'name' => $draft->name,
            'phone' => $draft->phone,
            'existing_investor' => $draft->existingInvestor?->name,
            'source' => (string) $draft->source,
            'source_label' => InvestorDraftResource::sourceDescription($draft),
            'is_application' => $draft->source === InvestorDraft::SOURCE_PORTAL,
            'ready' => $issues === [],
            'issues' => $issues,
            'notes' => $draft->importNoteMessages(),
            'target' => $target,
            'amount' => (float) $draft->investment_amount > 0 ? $this->decimal($draft->investment_amount) : null,
            'created_at' => $draft->created_at?->toIso8601String(),
        ];
    }
}
