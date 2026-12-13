<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\StaffSheet;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Services\StaffSheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff sheets on the IMS app (website-admin move, step 3 part 2): the Noor Solar staff app's sheets, now on the ERP.
 *
 * List (team sheets and the person's own, across the companies they may open), open one with its grid, start a new
 * one from a template, save a rename / the grid / who sees it, and delete (to Trash). The rules are StaffSheetService's
 * and the Gate's, as on the web: `sheets.use` to open, add and edit; a private sheet only for its owner; a save that
 * names the version the person opened, while someone else saved since, is refused with 409 (`sheet_conflict`); delete
 * by the owner, or by someone who manages users for a team sheet, after typing the sheet's name.
 */
class OfficeStaffSheetController extends Controller
{
    public const LIST_LIMIT = 100;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected StaffSheetService $sheets,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('sheets.use')) {
            return $this->forbidden();
        }

        $items = [];

        foreach ($this->scopedCompanies($request, $user) as $company) {
            $this->context->within($company, function () use ($company, $user, &$items): void {
                $rows = StaffSheet::query()
                    ->visibleTo($user)
                    ->with(['owner:id,name', 'updater:id,name'])
                    ->latest('updated_at')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $sheet) {
                    $items[] = $this->row($company, $sheet, $user);
                }
            });
        }

        usort($items, fn (array $a, array $b): int => strcmp((string) $b['updated_at'], (string) $a['updated_at']));

        return response()->json([
            'ok' => true,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
            'templates' => collect(StaffSheetService::TEMPLATES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => __($label)])->values()->all(),
            'visibilities' => collect(StaffSheet::VISIBILITIES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => __($label)])->values()->all(),
        ]);
    }

    public function show(Request $request, int $company, int $sheet): JsonResponse
    {
        return $this->withSheet($request, $company, $sheet, fn (Company $company, StaffSheet $found, User $user): JsonResponse => response()->json([
            'ok' => true,
            'sheet' => [...$this->row($company, $found, $user), 'data' => $found->data],
        ]));
    }

    public function store(Request $request, int $company): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:'.StaffSheetService::MAX_TITLE],
            'template' => ['sometimes', 'string', Rule::in(array_keys(StaffSheetService::TEMPLATES))],
            'visibility' => ['sometimes', 'string', Rule::in(array_keys(StaffSheet::VISIBILITIES))],
        ]);

        return $this->inCompany($request, $company, function (Company $company, User $user) use ($data): JsonResponse {
            $sheet = $this->sheets->create(
                $data['title'],
                $data['template'] ?? StaffSheetService::TEMPLATE_BLANK,
                $data['visibility'] ?? StaffSheet::VISIBILITY_TEAM,
                $user,
            );

            return response()->json([
                'ok' => true,
                'message' => __('Created.'),
                'sheet' => [...$this->row($company, $sheet->refresh(), $user), 'data' => $sheet->data],
            ], 201);
        });
    }

    public function update(Request $request, int $company, int $sheet): JsonResponse
    {
        $request->validate([
            'title' => ['sometimes', 'string', 'max:'.StaffSheetService::MAX_TITLE],
            'visibility' => ['sometimes', 'string'],
            'data' => ['sometimes'],
            'base_updated_at' => ['nullable', 'string', 'max:40'],
        ]);

        return $this->withSheet($request, $company, $sheet, function (Company $company, StaffSheet $found, User $user) use ($request): JsonResponse {
            // A StaffSheetConflictException answers 409 by itself.
            $saved = $this->sheets->save($found, $request->only(['title', 'data', 'visibility']), $request->input('base_updated_at'), $user);

            return response()->json([
                'ok' => true,
                'message' => __('Saved.'),
                'sheet' => [...$this->row($company, $saved->refresh(), $user), 'data' => $saved->data],
            ]);
        });
    }

    public function destroy(Request $request, int $company, int $sheet): JsonResponse
    {
        return $this->withSheet($request, $company, $sheet, function (Company $company, StaffSheet $found, User $user) use ($request): JsonResponse {
            if (! $user->can('delete', $found)) {
                return $this->forbidden();
            }

            if (trim((string) $request->input('confirm', '')) !== trim((string) $found->title)) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('This does not match the name shown above. Copy it and paste it here.')], 422);
            }

            $found->delete();

            return response()->json(['ok' => true, 'message' => __('Moved to Trash.')]);
        });
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    protected function row(Company $company, StaffSheet $sheet, User $user): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'id' => (int) $sheet->getKey(),
            'title' => (string) $sheet->title,
            'visibility' => (string) $sheet->visibility,
            'visibility_label' => __(StaffSheet::VISIBILITIES[$sheet->visibility] ?? (string) $sheet->visibility),
            'rows' => (int) $sheet->row_count,
            'cols' => (int) $sheet->col_count,
            'owner_name' => $sheet->owner?->name,
            'updated_by_name' => $sheet->updater?->name,
            'is_mine' => (int) $sheet->owner_id === (int) $user->getKey(),
            'can_delete' => $user->can('delete', $sheet),
            // The version to send back as `base_updated_at` on the next save.
            'updated_at' => $this->sheets->version($sheet),
        ];
    }

    /** @param  callable(Company, StaffSheet, User): JsonResponse  $then */
    protected function withSheet(Request $request, int $companyId, int $sheetId, callable $then): JsonResponse
    {
        return $this->inCompany($request, $companyId, function (Company $company, User $user) use ($sheetId, $then): JsonResponse {
            $sheet = StaffSheet::query()->visibleTo($user)->whereKey($sheetId)->first();

            return $sheet === null
                ? response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('That sheet was not found.')], 404)
                : $then($company, $sheet, $user);
        });
    }

    /** @param  callable(Company, User): JsonResponse  $then */
    protected function inCompany(Request $request, int $companyId, callable $then): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPermission('sheets.use')) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): JsonResponse => $then($company, $user));
    }

    protected function user(Request $request): User
    {
        return $request->attributes->get('mobile_app_user');
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    /**
     * The companies a list covers: every company of the person, or only `?company=` when the app's
     * website picker chose one (owner, 2026-12-13). A company the person may not open gives an empty list.
     */
    protected function scopedCompanies(Request $request, \App\Models\User $user): \Illuminate\Support\Collection
    {
        $only = (int) $request->query('company', 0);

        return $this->staffAccess->companiesFor($user)->when($only > 0, fn ($c) => $c->where('id', $only))->values();
    }
}
