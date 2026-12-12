<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Api\MobileApp\Concerns\OpensTradeCompany;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\TradeBusinessProfileService;
use App\Services\TradeImportService;
use App\Support\SpreadsheetCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Manager portal phase M5 (docs/mobile-app/MANAGER-PORTAL-PLAN.md §3): the web
 * Trade Portal's Setup pages in the app. "Bring in old data" (ImportOldData,
 * "trade.import") reads the file through TradeImportService::bringIn() and
 * answers with the web's words; "Business profile" (BusinessProfile,
 * "trade.profile.manage") reads, checks and saves through
 * TradeBusinessProfileService, the letterhead included.
 */
class OfficeTradeSetupController extends Controller
{
    use OpensTradeCompany;

    public function __construct(
        private readonly TradeImportService $imports,
        private readonly TradeBusinessProfileService $profile,
    ) {}

    // ------------------------------------------------------------------ Bring in old data

    /** GET office/trade/import?company=: the page's two cards, with the file rules. */
    public function import(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.import', function (Company $company, User $user): JsonResponse {
            return response()->json([
                'ok' => true,
                ...$this->companyHead($company, $user),
                'extensions' => SpreadsheetCsv::EXTENSIONS,
                'max_kb' => TradeImportService::MAX_FILE_KB,
                'kinds' => [
                    [
                        'key' => 'buyers',
                        'title' => __('Buyers and old dues'),
                        'note' => __('Columns: name, phone, address, opening_balance (the money they still owe from the old books). A buyer with the same phone is updated, not added twice.'),
                        'button' => __('Bring in buyers and old dues'),
                        'columns' => TradeImportService::BUYER_HEADINGS,
                    ],
                    [
                        'key' => 'items',
                        'title' => __('Items and stock'),
                        'note' => __('Columns: name, unit, sale_price, cost_price, stock (how many are on the shelf now), reorder_level. The same item name brought in again is updated.'),
                        'button' => __('Bring in items and stock'),
                        'columns' => TradeImportService::ITEM_HEADINGS,
                    ],
                ],
            ]);
        });
    }

    /** GET office/trade/import/{company}/sample/{kind}: the web's "Sample file" (CSV). */
    public function importSample(Request $request, int $company, string $kind): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.import', fn (): Response => $this->imports->sampleFor($kind));
    }

    /**
     * POST office/trade/import/{company}/{kind} (multipart "file"): one "Bring in"
     * press. The web upload's checks (CSV / Excel types, 12 MB), then the web's
     * answer: 200 with the counts, or 422 "refused" with the title and the rows to fix.
     */
    public function importUpload(Request $request, int $company, string $kind): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.import', function () use ($request, $kind): JsonResponse {
            return $this->attempt(function () use ($request, $kind): JsonResponse {
                Validator::make($request->all(), [
                    'file' => ['required', 'file', 'max:'.TradeImportService::MAX_FILE_KB, 'mimetypes:'.implode(',', TradeImportService::ACCEPTED_TYPES)],
                ])->validate();

                /** @var UploadedFile $file */
                $file = $request->file('file');
                $answer = $this->imports->bringIn($kind, (string) $file->getRealPath(), $file->getClientOriginalExtension());

                if (! $answer['ok']) {
                    return response()->json([
                        'ok' => false,
                        'error' => 'refused',
                        'message' => trim($answer['title']."\n".($answer['body'] ?? '')),
                        'title' => $answer['title'],
                        'rows' => $answer['errors'],
                    ], 422);
                }

                return response()->json([
                    'ok' => true,
                    'message' => $answer['title'],
                    'created' => $answer['created'],
                    'updated' => $answer['updated'],
                ]);
            });
        });
    }

    // ------------------------------------------------------------------ Business profile

    /** GET office/trade/profile?company=: what the web page shows when it opens. */
    public function profile(Request $request): JsonResponse
    {
        return $this->inTradeCompany($request, $this->tradeCompanyId($request), 'trade.profile.manage', function (Company $company, User $user): JsonResponse {
            return response()->json(['ok' => true, ...$this->companyHead($company, $user), ...$this->profilePayload($company)]);
        });
    }

    /** POST office/trade/profile/{company}: "Save" (every field but the letterhead, which is its own upload). */
    public function profileSave(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.profile.manage', function (Company $company, User $user) use ($request): JsonResponse {
            return $this->attempt(function () use ($request, $company, $user): JsonResponse {
                $data = Validator::make($request->all(), $this->profile->rules())->validated();
                $data['bank_accounts'] = collect($data['bank_accounts'] ?? [])
                    ->map(fn (array $bank): array => [...array_fill_keys(TradeBusinessProfileService::BANK_FIELDS, null), ...$bank])
                    ->values()
                    ->all();
                $data['challan_terms'] ??= '';

                $saved = $this->profile->save($company, $data);

                return response()->json(['ok' => true, 'message' => __('Business profile saved'), ...$this->companyHead($saved, $user), ...$this->profilePayload($saved)]);
            });
        });
    }

    /** POST office/trade/profile/{company}/letterhead (multipart "letterhead"): a new letterhead picture. */
    public function letterheadUpload(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.profile.manage', function (Company $company, User $user) use ($request): JsonResponse {
            if (! $this->profile->canUploadLetterhead($company)) {
                return $this->refused(__('A letterhead cannot be uploaded for this company.'));
            }

            return $this->attempt(function () use ($request, $company, $user): JsonResponse {
                Validator::make($request->all(), $this->profile->letterheadRules())->validate();
                $saved = $this->profile->storeLetterhead($company, $request->file('letterhead'));

                return response()->json(['ok' => true, 'message' => __('Business profile saved'), ...$this->companyHead($saved, $user), ...$this->profilePayload($saved)]);
            });
        });
    }

    /** DELETE office/trade/profile/{company}/letterhead: the letterhead taken off. */
    public function letterheadRemove(Request $request, int $company): JsonResponse
    {
        return $this->inTradeCompany($request, $company, 'trade.profile.manage', function (Company $company, User $user): JsonResponse {
            $saved = $this->profile->removeLetterhead($company);

            return response()->json(['ok' => true, 'message' => __('Business profile saved'), ...$this->companyHead($saved, $user), ...$this->profilePayload($saved)]);
        });
    }

    /** GET office/trade/profile/{company}/letterhead: the letterhead picture itself. */
    public function letterhead(Request $request, int $company): Response
    {
        return $this->inTradeCompany($request, $company, 'trade.profile.manage', fn (Company $company): Response => $this->profile->letterheadResponse($company) ?? $this->tradeNotFound());
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    protected function profilePayload(Company $company): array
    {
        $values = $this->profile->values($company);
        $text = fn (string $key): string => (string) ($values[$key] ?? '');

        return [
            'profile' => [
                'registered_address' => $text('registered_address'),
                'factory_address' => $text('factory_address'),
                'phone' => $text('phone'),
                'email' => $text('email'),
                'tin_number' => $text('tin_number'),
                'irc_number' => $text('irc_number'),
                'bin_number' => $text('bin_number'),
                'challan_bin_number' => $text('challan_bin_number'),
                'signatory_name' => $text('signatory_name'),
                'signatory_title' => $text('signatory_title'),
                'challan_terms' => $text('challan_terms'),
                'bank_accounts' => collect($values['bank_accounts'] ?? [])
                    ->map(fn ($bank): array => collect(TradeBusinessProfileService::BANK_FIELDS)->mapWithKeys(fn (string $field): array => [$field => (string) data_get($bank, $field, '')])->all())
                    ->values()
                    ->all(),
            ],
            'has_letterhead' => filled($values['letterhead_path'] ?? null),
            'can_upload_letterhead' => $this->profile->canUploadLetterhead($company),
            'letterhead_max_kb' => TradeBusinessProfileService::LETTERHEAD_MAX_KB,
        ];
    }

    /** @return array<string, mixed> */
    protected function companyHead(Company $company, User $user): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'companies' => $this->tradeCompanyList($user),
        ];
    }

    /**
     * Runs $work; a refusal (the field checks) comes back as 422 "refused" with every
     * reason, as the other Manager endpoints answer.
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

    protected function refused(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message, 'errors' => []], 422);
    }
}
