<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\InvestmentDocument;
use App\Ims\Onboarding\NomineeService;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Investor;
use App\Models\InvestorNominee;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\ImsOfficeCompanies;
use App\Services\Investment\InvestorPlacementService;
use App\Services\LinkedRecordsGuard;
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
 *   CreateInvestor): `investments.manage`; name and phone required, the phone once per
 *   company (CompanyScopedUnique).
 *   - A person: NID / passport required, once per company (Investor::booted checks it
 *     again); nominees optional, one to five, shares adding up to 100% (NomineeService).
 *   - A company: trade licence, TIN and the authorised representative's name,
 *     designation, NID and phone required, the licence and TIN once per company
 *     (Investor::checkCompanyDetails); no nominees (owner 2026-11-28).
 *   - Paper copies are saved in the company's private storage under the same categories
 *     as the form's "Paper copies" upload (a person's and a company's papers differ).
 * - Owner 2026-12-17: a new investor is always put in a group or a project, with the money (amount, date, how it
 *   was paid, "the money has not arrived yet"), by the web's own rules (InvestorPlacementService). The same form
 *   puts an existing investor in another group or project.
 * - Nominees of a person are replaced all at once, as the web's "Edit nominees".
 * - A new project follows ERP → Investments → Projects → New (InvestmentProjectResource):
 *   `investments.manage`; the code is made on save; the three profit shares must add up to
 *   100% (InvestmentProject::booted checks it again); "Settled" cannot be chosen. Fund
 *   sources, the investment window, a purchase link and the company's own contribution
 *   stay on the web.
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
            // Owner 2026-12-17: the open groups and projects of each company, one of which the new investor joins.
            'places' => $this->companies->for($user)->flatMap(fn (Company $company): array => $this->context->within(
                $company,
                fn (): array => array_map(fn (array $place): array => ['company_id' => (int) $company->getKey(), ...$place], app(InvestorPlacementService::class)->choices()),
            ))->values()->all(),
            'payment_methods' => collect(Investment::PAYMENT_METHODS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => __($label)])->values()->all(),
            'max_nominees' => InvestorNominee::MAX,
            'durations' => collect(InvestmentProject::DURATIONS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => __($label)])->values()->all(),
            'project_statuses' => collect(InvestmentProject::STATUSES)->except('settled')->map(fn (string $label, string $key): array => ['key' => $key, 'label' => __($label)])->values()->all(),
            // The web form's defaults (InvestmentProjectResource::form).
            'default_shares' => ['investor' => '40', 'channel_partner' => '10', 'company' => '50'],
        ]);
    }

    public function store(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company) use ($request): JsonResponse {
            $isCompany = $request->input('investor_type') === Investor::TYPE_COMPANY;
            $validator = Validator::make($request->all(), [
                'investor_type' => ['nullable', 'in:'.implode(',', array_keys(Investor::TYPES))],
                'name' => ['required', 'string', 'max:255'],
                'phone' => ['required', 'string', 'max:40'],
                'whatsapp_number' => ['nullable', 'string', 'max:40'],
                'email' => ['nullable', 'email', 'max:255'],
                'address' => ['nullable', 'string', 'max:2000'],
                // A person
                'guardian_name' => ['nullable', 'string', 'max:255'],
                'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
                'nid_number' => [$isCompany ? 'nullable' : 'required', 'string', 'max:40'],
                'nid_files' => ['nullable', 'array', 'max:10'],
                'nid_files.*' => self::FILE_RULE,
                // The nominees' NID copies (the web form's "Nominee NID / Passport copy"), each with the nominee's name.
                'nominee_nid_files' => ['nullable', 'array', 'max:10'],
                'nominee_nid_files.*' => self::FILE_RULE,
                'nominee_nid_labels' => ['nullable', 'array', 'max:10'],
                'nominee_nid_labels.*' => ['nullable', 'string', 'max:255'],
                // A company
                'trade_licence_number' => [$isCompany ? 'required' : 'nullable', 'string', 'max:80'],
                'tin_number' => [$isCompany ? 'required' : 'nullable', 'string', 'max:40'],
                'representative_name' => [$isCompany ? 'required' : 'nullable', 'string', 'max:255'],
                'representative_designation' => [$isCompany ? 'required' : 'nullable', 'string', 'max:120'],
                'representative_nid' => [$isCompany ? 'required' : 'nullable', 'string', 'max:40'],
                'representative_phone' => [$isCompany ? 'required' : 'nullable', 'string', 'max:40'],
                'trade_licence_files' => ['nullable', 'array', 'max:10'],
                'trade_licence_files.*' => self::FILE_RULE,
                'tin_files' => ['nullable', 'array', 'max:10'],
                'tin_files.*' => self::FILE_RULE,
                'representative_nid_files' => ['nullable', 'array', 'max:10'],
                'representative_nid_files.*' => self::FILE_RULE,
                ...self::placeRules(),
            ]);

            if ($validator->fails()) {
                return $this->refusedMessage((string) $validator->errors()->first());
            }

            $data = $validator->validated();

            if (Investor::query()->where('phone', trim($data['phone']))->exists()) {
                return $this->refusedMessage(__('validation.unique', ['attribute' => __('phone')]));
            }

            if (! $isCompany) {
                $owner = Investor::query()->where('nid_hash', InvestorIdentity::hash($data['nid_number']) ?? '-')->first();

                if ($owner) {
                    return $this->refusedMessage(__('This NID / passport number already belongs to investor :name.', ['name' => $owner->name]));
                }
            }

            try {
                $place = app(InvestorPlacementService::class)->resolve($data['place']);
            } catch (ValidationException $exception) {
                return $this->refusedMessage((string) collect($exception->errors())->flatten()->first());
            }

            $nominees = $isCompany ? [] : $this->nomineeRows($request->input('nominees'));

            try {
                app(NomineeService::class)->validate($nominees);
            } catch (ValidationException $exception) {
                return $this->refusedMessage((string) collect($exception->errors())->flatten()->first());
            }

            // Upload field => document category, a person's papers and a company's papers apart (InvestorResource).
            $papers = $isCompany
                ? ['trade_licence_files' => InvestmentDocument::CATEGORY_TRADE_LICENCE, 'tin_files' => InvestmentDocument::CATEGORY_TIN_CERTIFICATE, 'representative_nid_files' => InvestmentDocument::CATEGORY_REPRESENTATIVE_NID]
                : ['nid_files' => InvestmentDocument::CATEGORY_INVESTOR_NID, 'nominee_nid_files' => InvestmentDocument::CATEGORY_NOMINEE_NID];

            $clean = fn (string $key): ?string => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

            try {
                $investor = DB::transaction(function () use ($company, $data, $papers, $request, $isCompany, $clean, $nominees, $place): Investor {
                    $investor = Investor::query()->create([
                        'company_id' => $company->getKey(),
                        'investor_type' => $isCompany ? Investor::TYPE_COMPANY : Investor::TYPE_INDIVIDUAL,
                        'name' => trim($data['name']),
                        'phone' => trim($data['phone']),
                        'whatsapp_number' => $clean('whatsapp_number'),
                        'email' => $clean('email'),
                        'address' => $clean('address'),
                        ...($isCompany ? [
                            'trade_licence_number' => $clean('trade_licence_number'),
                            'tin_number' => $clean('tin_number'),
                            'representative_name' => $clean('representative_name'),
                            'representative_designation' => $clean('representative_designation'),
                            'representative_nid' => $clean('representative_nid'),
                            'representative_phone' => $clean('representative_phone'),
                        ] : [
                            'guardian_name' => $clean('guardian_name'),
                            'date_of_birth' => $data['date_of_birth'] ?? null,
                            'nid_number' => $clean('nid_number'),
                        ]),
                    ]);

                    $disk = $this->storage->privateDiskName();
                    $directory = $this->storage->privateDirectory($company, 'investment-documents');

                    foreach ($papers as $field => $category) {
                        /** @var list<UploadedFile> $files */
                        $files = array_values(array_filter((array) $request->file($field, [])));
                        // A nominee's copy says whose it is ("Rahim — NID front"); the other papers need no label.
                        $labels = $field === 'nominee_nid_files' ? array_values((array) ($data['nominee_nid_labels'] ?? [])) : [];

                        foreach ($files as $index => $file) {
                            $investor->documents()->create([
                                'company_id' => $company->getKey(),
                                'category' => $category,
                                'label' => filled($labels[$index] ?? null) ? trim((string) $labels[$index]) : null,
                                'file_path' => $file->store($directory, $disk),
                                'uploaded_by' => $this->user($request)->getKey(),
                            ]);
                        }
                    }

                    // One to five nominees (owner 2026-11-28); a company has none (CreateInvestor).
                    if ($nominees !== []) {
                        app(NomineeService::class)->replace($investor, $nominees, 'staff');
                    }

                    // The group or project and the money (owner 2026-12-17), all or nothing with the investor.
                    app(InvestorPlacementService::class)->place($investor, $place, $data, $this->user($request));

                    return $investor;
                });
            } catch (ValidationException $exception) {
                return $this->refusedMessage((string) collect($exception->errors())->flatten()->first());
            }

            return response()->json(['ok' => true, 'message' => __('Saved'), 'id' => (int) $investor->getKey(), 'company_id' => (int) $company->getKey()]);
        });
    }

    /**
     * Puts an existing investor in a group or project with the money (owner 2026-12-17), e.g. one who joined
     * through an invite made for a group: the web's Add member / New investment (InvestorPlacementService).
     */
    public function place(Request $request, int $company, int $investor): JsonResponse
    {
        return $this->inCompany($request, $company, function () use ($request, $investor): JsonResponse {
            $record = Investor::query()->findOrFail($investor);
            $validator = Validator::make($request->all(), self::placeRules());

            if ($validator->fails()) {
                return $this->refusedMessage((string) $validator->errors()->first());
            }

            $placement = app(InvestorPlacementService::class);

            try {
                $place = $placement->resolve($validator->validated()['place']);
                $placement->place($record, $place, $validator->validated(), $this->user($request));
            } catch (ValidationException $exception) {
                return $this->refusedMessage((string) collect($exception->errors())->flatten()->first());
            }

            return response()->json(['ok' => true, 'message' => __('Saved')]);
        });
    }

    /** The group or project and the money, as on the web's Add member / New investment forms. */
    public static function placeRules(): array
    {
        return [
            'place' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
            'invested_at' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:'.implode(',', array_keys(Investment::PAYMENT_METHODS))],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'pending' => ['nullable', 'boolean'],
        ];
    }

    /** The web's "Edit nominees" (NomineesRelationManager): the whole list is replaced at once. */
    public function nominees(Request $request, int $company, int $investor): JsonResponse
    {
        return $this->inCompany($request, $company, function () use ($request, $investor): JsonResponse {
            $record = Investor::query()->findOrFail($investor);

            if ($record->isCompany()) {
                return $this->refusedMessage(__('A company investor has no nominees.'));
            }

            try {
                app(NomineeService::class)->replace($record, $this->nomineeRows($request->input('nominees')), 'staff');
            } catch (ValidationException $exception) {
                return $this->refusedMessage((string) collect($exception->errors())->flatten()->first());
            }

            return response()->json(['ok' => true, 'message' => __('Nominees saved')]);
        });
    }

    /** ERP → Investments → Projects → New, the fields a phone needs (InvestmentProjectResource::form). */
    public function storeProject(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, function (Company $company) use ($request): JsonResponse {
            $validator = Validator::make($request->all(), [
                'name' => ['required', 'string', 'max:255'],
                'deal_reference' => ['nullable', 'string', 'max:255'],
                'duration_type' => ['required', 'in:'.implode(',', array_keys(InvestmentProject::DURATIONS))],
                'trade_cycle_days' => ['nullable', 'required_if:duration_type,custom_days', 'integer', 'min:1'],
                'start_date' => ['required', 'date'],
                'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
                'target_amount' => ['nullable', 'numeric', 'min:0'],
                'investor_share_percent' => ['required', 'numeric', 'min:0', 'max:100'],
                'channel_partner_share_percent' => ['required', 'numeric', 'min:0', 'max:100'],
                'company_share_percent' => ['required', 'numeric', 'min:0', 'max:100'],
                'status' => ['required', 'in:'.implode(',', array_keys(array_diff_key(InvestmentProject::STATUSES, ['settled' => true])))],
                'description' => ['nullable', 'string', 'max:5000'],
            ]);

            if ($validator->fails()) {
                return $this->refusedMessage((string) $validator->errors()->first());
            }

            $data = $validator->validated();
            $total = (float) $data['investor_share_percent'] + (float) $data['channel_partner_share_percent'] + (float) $data['company_share_percent'];

            if (abs($total - 100) > 0.001) {
                return $this->refusedMessage(__('Investor, channel partner, and company shares must total exactly 100%.'));
            }

            try {
                $project = InvestmentProject::query()->create([
                    'company_id' => $company->getKey(),
                    'name' => trim($data['name']),
                    'deal_reference' => filled($data['deal_reference'] ?? null) ? trim($data['deal_reference']) : null,
                    'duration_type' => $data['duration_type'],
                    'trade_cycle_days' => $data['duration_type'] === 'custom_days' ? (int) $data['trade_cycle_days'] : null,
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'] ?? null,
                    'target_amount' => $data['target_amount'] ?? null,
                    'company_contribution_amount' => 0,
                    'investor_share_percent' => $data['investor_share_percent'],
                    'channel_partner_share_percent' => $data['channel_partner_share_percent'],
                    'company_share_percent' => $data['company_share_percent'],
                    'status' => $data['status'],
                    'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                ]);
            } catch (ValidationException $exception) {
                return $this->refusedMessage((string) collect($exception->errors())->flatten()->first());
            }

            return response()->json(['ok' => true, 'message' => __('Saved'), 'id' => (int) $project->getKey(), 'company_id' => (int) $company->getKey(), 'code' => (string) $project->project_code]);
        });
    }

    /**
     * Moves a project made by mistake or for testing to Trash (owner 2026-12-17), the web's own rules:
     * the name typed first (TypeToConfirmDelete), the Gate decides who may delete (`investments`
     * module), and a project with money, costs, a settlement or anything else that relies on it
     * is never deleted (GuardedDelete / LinkedRecordsGuard). A group's project was made by the
     * group's cycle and stays with it. Restore and delete-for-good stay on the web's Trash page.
     */
    public function trashProject(Request $request, int $company, int $project): JsonResponse
    {
        return $this->inCompany($request, $company, function () use ($request, $project): JsonResponse {
            $record = InvestmentProject::query()->findOrFail($project);
            $refusal = static::trashRefusal($this->user($request), $record);

            if ($refusal !== null) {
                return $this->refusedMessage($refusal);
            }

            if (trim((string) $request->input('name')) !== trim((string) $record->name)) {
                return $this->refusedMessage(__('Type the name exactly as shown to move it to Trash.'));
            }

            app(AuditLogService::class)->record('ims.project_trashed_from_app', $record, null, ['code' => $record->project_code, 'name' => $record->name]);
            $record->delete();

            return response()->json(['ok' => true, 'message' => __('Moved to Trash')]);
        });
    }

    /** Why this project cannot go to Trash from the app, or null when it can. */
    public static function trashRefusal(User $user, InvestmentProject $project): ?string
    {
        if (! $user->can('delete', $project)) {
            return __('You do not have permission to move projects to Trash.');
        }

        if ($project->isGrouped()) {
            return __('This project belongs to an investor group: the group made it for its cycle, so it stays.');
        }

        return app(LinkedRecordsGuard::class)->refusal($project);
    }

    /**
     * Nominee rows from the phone: a JSON list (a multipart form sends it as text) or an array.
     *
     * @return list<array{name: string, relation: ?string, phone: ?string, nid: ?string, address: ?string, share_percent: float}>
     */
    protected function nomineeRows(mixed $input): array
    {
        if (is_string($input)) {
            $input = json_decode($input, true);
        }

        return collect(is_array($input) ? $input : [])
            ->filter(fn ($row): bool => is_array($row) && filled($row['name'] ?? null))
            ->map(fn (array $row): array => [
                'name' => mb_substr(trim((string) $row['name']), 0, 255),
                'relation' => filled($row['relation'] ?? null) ? mb_substr(trim((string) $row['relation']), 0, 100) : null,
                'phone' => filled($row['phone'] ?? null) ? mb_substr(trim((string) $row['phone']), 0, 30) : null,
                'nid' => filled($row['nid'] ?? null) ? mb_substr(trim((string) $row['nid']), 0, 40) : null,
                'address' => filled($row['address'] ?? null) ? mb_substr(trim((string) $row['address']), 0, 500) : null,
                'share_percent' => max(0, min(100, (float) ($row['share_percent'] ?? 100))),
            ])
            ->values()
            ->all();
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
            // Who the paper belongs to, so the app can show each investor's papers together (owner 2026-12-13).
            'owner_type' => match (true) {
                $owner instanceof Investor => 'investor',
                $owner instanceof InvestmentProject => 'project',
                default => 'company',
            },
            'owner_id' => $owner instanceof Investor || $owner instanceof InvestmentProject ? (int) $owner->getKey() : null,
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
