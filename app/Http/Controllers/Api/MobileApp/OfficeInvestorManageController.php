<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\InvestmentDocument;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\ImsOfficeCompanies;
use App\Support\InvestorIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The office adds an investor itself, and reads the investment papers
 * (docs/mobile-app/ARCHITECTURE.md O3 / O7). The web's own rules, nothing new:
 *
 * - Adding follows ERP → Investments → Investors → New (InvestorResource::form and
 *   CreateInvestor): `investments.manage`; a person (a company investor stays on the
 *   web); name, phone and NID / passport required; the phone once per company
 *   (CompanyScopedUnique) and the NID once per company (Investor::booted checks it
 *   again); the NID paper copies are saved as the "investor_nid" category in the
 *   company's private storage, exactly like the form's "Paper copies" upload.
 *   Nominees stay optional, as on the web, and are added on the web.
 * - Papers are shown to `investments.manage` only ("only users who can manage
 *   investments can see them", InvestorResource), and every download is logged.
 */
class OfficeInvestorManageController extends Controller
{
    /** Same as the web upload: 10 MB, PDF or picture. */
    protected const FILE_RULE = ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'];

    public const LIST_LIMIT = 100;

    public function __construct(
        protected ImsOfficeCompanies $companies,
        protected CompanyContext $context,
        protected CompanyStorageService $storage,
    ) {}

    /** The companies where this person may add an investor. */
    public function options(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('investments.manage')) {
            return $this->forbidden();
        }

        return response()->json([
            'ok' => true,
            'companies' => $this->companies->for($user)->map(fn (Company $company): array => [
                'key' => (string) $company->getKey(),
                'label' => (string) $company->name,
            ])->values()->all(),
        ]);
    }

    public function store(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company) use ($request): JsonResponse {
            $validator = Validator::make($request->all(), [
                'name' => ['required', 'string', 'max:255'],
                'guardian_name' => ['nullable', 'string', 'max:255'],
                'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
                'phone' => ['required', 'string', 'max:40'],
                'email' => ['nullable', 'email', 'max:255'],
                'nid_number' => ['required', 'string', 'max:40'],
                'address' => ['nullable', 'string', 'max:2000'],
                'nid_files' => ['nullable', 'array', 'max:10'],
                'nid_files.*' => self::FILE_RULE,
            ]);

            if ($validator->fails()) {
                return $this->refusedMessage((string) $validator->errors()->first());
            }

            $data = $validator->validated();

            if (Investor::query()->where('phone', trim($data['phone']))->exists()) {
                return $this->refusedMessage(__('validation.unique', ['attribute' => __('phone')]));
            }

            $owner = Investor::query()->where('nid_hash', InvestorIdentity::hash($data['nid_number']) ?? '-')->first();

            if ($owner) {
                return $this->refusedMessage(__('This NID / passport number already belongs to investor :name.', ['name' => $owner->name]));
            }

            /** @var list<UploadedFile> $files */
            $files = array_values(array_filter((array) $request->file('nid_files', [])));

            try {
                $investor = DB::transaction(function () use ($company, $data, $files, $request): Investor {
                    $investor = Investor::query()->create([
                        'company_id' => $company->getKey(),
                        'investor_type' => Investor::TYPE_INDIVIDUAL,
                        'name' => trim($data['name']),
                        'guardian_name' => filled($data['guardian_name'] ?? null) ? trim($data['guardian_name']) : null,
                        'date_of_birth' => $data['date_of_birth'] ?? null,
                        'phone' => trim($data['phone']),
                        'email' => filled($data['email'] ?? null) ? trim($data['email']) : null,
                        'nid_number' => trim($data['nid_number']),
                        'address' => filled($data['address'] ?? null) ? trim($data['address']) : null,
                    ]);

                    $disk = $this->storage->privateDiskName();
                    $directory = $this->storage->privateDirectory($company, 'investment-documents');

                    foreach ($files as $file) {
                        $investor->documents()->create([
                            'company_id' => $company->getKey(),
                            'category' => InvestmentDocument::CATEGORY_INVESTOR_NID,
                            'file_path' => $file->store($directory, $disk),
                            'uploaded_by' => $this->user($request)->getKey(),
                        ]);
                    }

                    return $investor;
                });
            } catch (ValidationException $exception) {
                return $this->refusedMessage((string) collect($exception->errors())->flatten()->first());
            }

            return response()->json(['ok' => true, 'message' => __('Saved'), 'id' => (int) $investor->getKey(), 'company_id' => (int) $company->getKey()]);
        });
    }

    /** O7 Documents: the latest investment papers of every company, newest first. */
    public function documents(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('investments.manage')) {
            return $this->forbidden();
        }

        $items = [];

        foreach ($this->companies->for($user) as $company) {
            array_push($items, ...$this->context->within($company, fn (): array => InvestmentDocument::query()
                ->with('documentable')
                ->latest('id')
                ->limit(self::LIST_LIMIT)
                ->get()
                ->map(fn (InvestmentDocument $document): array => self::documentRow($company, $document))
                ->all()));
        }

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['uploaded_at'], (string) $a['uploaded_at']));

        return response()->json(['ok' => true, 'items' => $items]);
    }

    public function download(Request $request, int $company, int $document): StreamedResponse|JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company) use ($document): StreamedResponse {
            $record = InvestmentDocument::query()->findOrFail($document);

            abort_if(blank($record->file_path), 404);

            try {
                $location = $this->storage->locatePrivate($record->file_path, $company);
            } catch (InvalidArgumentException) {
                abort(404);
            }

            abort_if($location === null, 404);

            app(AuditLogService::class)->record('investment_document.downloaded', $record, [], ['via' => 'mobile_app']);

            return Storage::disk($location['disk'])->response(
                $location['path'],
                basename($location['path']),
                ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
                'attachment',
            );
        });
    }

    /** @return array<string, mixed> */
    public static function documentRow(Company $company, InvestmentDocument $document): array
    {
        $owner = $document->documentable;

        return [
            'company_id' => (int) $company->getKey(),
            'company' => (string) $company->name,
            'id' => (int) $document->getKey(),
            'category' => (string) $document->category,
            'label' => filled($document->label) ? (string) $document->label : InvestmentDocument::categoryLabel($document->category),
            'owner' => match (true) {
                $owner instanceof Investor => (string) $owner->name,
                $owner instanceof InvestmentProject => trim($owner->project_code.' — '.$owner->name, ' —'),
                default => null,
            },
            // "about" and a plain date: the same row shape as the investor's own Documents page.
            'about' => $owner instanceof Investor ? (string) $owner->name
                : ($owner instanceof InvestmentProject ? trim($owner->project_code.' — '.$owner->name, ' —') : (string) $company->name),
            'file_type' => strtolower(pathinfo((string) $document->file_path, PATHINFO_EXTENSION)),
            'created_at' => $document->created_at?->toDateString(),
            'uploaded_at' => $document->created_at?->toIso8601String(),
        ];
    }

    /** @param  callable(Company): (JsonResponse|StreamedResponse)  $callback */
    protected function inCompany(Request $request, int $companyId, callable $callback): JsonResponse|StreamedResponse
    {
        $user = $this->user($request);
        $company = $this->companies->for($user)->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        abort_if($company === null, 404);

        if (! $user->hasPermission('investments.manage')) {
            return $this->forbidden();
        }

        return $this->context->within($company, fn () => $callback($company));
    }

    protected function user(Request $request): User
    {
        return $request->attributes->get('mobile_app_user');
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function refusedMessage(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }
}
