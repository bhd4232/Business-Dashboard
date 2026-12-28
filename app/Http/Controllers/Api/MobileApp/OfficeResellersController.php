<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerPayoutRequest;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ERP Resellers & Withdrawal Requests on the mobile app
 * (docs/mobile-app/ERP-MODULES.md §8).
 *
 * Mirrors ResellersTable (approve/reject pending applications) and
 * ResellerPayoutRequestResource (approve/reject withdrawal requests).
 */
class OfficeResellersController extends Controller
{
    public const LIST_LIMIT = 80;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('sales.view')) {
            return $this->forbidden();
        }

        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));
        $canManage = $user->hasPermission('sales.update');
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use ($company, $status, $search, $canManage, &$items): void {
                $rows = Customer::query()
                    ->where('reseller_status', '!=', 'none')
                    ->withSum('depositEntries as deposit_balance', 'amount')
                    ->with('referrer:id,name')
                    ->withCount(['resellerOrders', 'teamMembers'])
                    ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('reseller_status', $status))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('business_name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')))
                    ->orderByRaw("CASE reseller_status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $r) {
                    $st = (string) $r->reseller_status;
                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $r->getKey(),
                        'name' => (string) $r->name,
                        'business_name' => $r->business_name,
                        'phone' => $r->phone,
                        'status' => $st,
                        'status_label' => __(Customer::RESELLER_STATUSES[$st] ?? ucfirst($st)),
                        'orders_count' => (int) ($r->reseller_orders_count ?? 0),
                        'deposit_balance' => $this->decimal($r->deposit_balance ?? 0),
                        // The team leader program: who brought them in, and whether they lead a team themselves.
                        'team_leader_name' => $r->referrer?->name,
                        'team_leader_status' => (string) ($r->team_leader_status ?: Customer::LEADER_NONE),
                        'team_size' => $r->hasLeaderRate() ? (int) $r->team_members_count : 0,
                        'can_approve' => $canManage && $st === 'pending',
                        'can_reject' => $canManage && $st !== 'rejected',
                    ];
                }
            });
        }

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function approve(Request $request, int $company, int $customer): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.update', function () use ($customer): JsonResponse {
            $record = Customer::query()->where('reseller_status', '!=', 'none')->findOrFail($customer);

            if ($record->reseller_status !== 'pending') {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Only pending applications can be approved.')], 422);
            }

            $record->ensureResellerSlug();
            $record->reseller_status = 'approved';
            $record->save();

            return response()->json(['ok' => true, 'message' => __('Reseller approved.')]);
        });
    }

    public function reject(Request $request, int $company, int $customer): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.update', function () use ($request, $customer): JsonResponse {
            $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
            $record = Customer::query()->where('reseller_status', '!=', 'none')->findOrFail($customer);

            if ($record->reseller_status === 'rejected') {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('This reseller is already rejected.')], 422);
            }

            $record->update([
                'reseller_status' => 'rejected',
                // Shown to the applicant; their own application note is left as it was.
                'reseller_rejection_reason' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
            ]);

            return response()->json(['ok' => true, 'message' => __('Reseller rejected.')]);
        });
    }

    public function payoutRequests(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('sales.view') && ! $user->hasPermission('voucher.verify') && ! $user->hasPermission('voucher.approve')) {
            return $this->forbidden();
        }

        $status = trim((string) $request->query('status', ''));
        $canManage = $user->hasPermission('sales.update') || $user->hasPermission('voucher.approve');
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use ($company, $status, $canManage, &$items): void {
                $rows = ResellerPayoutRequest::query()
                    ->with('reseller:id,name,business_name,phone')
                    ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
                    ->orderByRaw("CASE status WHEN 'requested' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $row) {
                    $st = (string) $row->status;
                    $hasVoucher = $row->voucher_id !== null;
                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $row->getKey(),
                        'reseller_name' => (string) ($row->reseller?->business_name ?: $row->reseller?->name ?: __('Reseller')),
                        'reseller_phone' => $row->reseller?->phone,
                        'amount' => $this->decimal($row->amount ?? 0),
                        'method' => __(ResellerPayoutRequest::METHODS[$row->method] ?? ucfirst((string) $row->method)),
                        'account_details' => (string) ($row->account_details ?? ''),
                        'status' => $st,
                        'status_label' => __(ResellerPayoutRequest::STATUSES[$st] ?? ucfirst($st)),
                        'requested_at' => $row->created_at?->toDateString(),
                        'can_approve' => $canManage && $st === ResellerPayoutRequest::STATUS_REQUESTED && ! $hasVoucher,
                        'can_reject' => $canManage && in_array($st, [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED], true) && ! $hasVoucher,
                    ];
                }
            });
        }

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function approvePayout(Request $request, int $company, int $payoutRequest): JsonResponse
    {
        return $this->inCompanyAny($request, $company, ['sales.update', 'voucher.approve'], function (Company $company, User $user) use ($payoutRequest): JsonResponse {
            $record = ResellerPayoutRequest::query()->findOrFail($payoutRequest);

            if ($record->status !== ResellerPayoutRequest::STATUS_REQUESTED || $record->voucher_id !== null) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('This withdrawal request cannot be approved here.')], 422);
            }

            $record->update([
                'status' => ResellerPayoutRequest::STATUS_APPROVED,
                'approved_at' => now(),
                'processed_by' => $user->getKey(),
            ]);

            return response()->json(['ok' => true, 'message' => __('Withdrawal approved.')]);
        });
    }

    public function rejectPayout(Request $request, int $company, int $payoutRequest): JsonResponse
    {
        return $this->inCompanyAny($request, $company, ['sales.update', 'voucher.approve'], function (Company $company, User $user) use ($request, $payoutRequest): JsonResponse {
            $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
            $record = ResellerPayoutRequest::query()->findOrFail($payoutRequest);

            if (! in_array($record->status, [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED], true) || $record->voucher_id !== null) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('This withdrawal request cannot be rejected here.')], 422);
            }

            $record->update([
                'status' => ResellerPayoutRequest::STATUS_REJECTED,
                'admin_note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : $record->admin_note,
                'processed_by' => $user->getKey(),
            ]);

            return response()->json(['ok' => true, 'message' => __('Withdrawal rejected.')]);
        });
    }

    /** @param  callable(Company, User): JsonResponse  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): JsonResponse
    {
        return $this->inCompanyAny($request, $companyId, [$permission], $read);
    }

    /**
     * @param  list<string>  $permissions
     * @param  callable(Company, User): JsonResponse  $read
     */
    protected function inCompanyAny(Request $request, int $companyId, array $permissions, callable $read): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $allowed = false;
        foreach ($permissions as $p) {
            if ($user->hasPermission($p)) {
                $allowed = true;
                break;
            }
        }
        if (! $allowed) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): JsonResponse => $read($company, $user));
    }

    /** @return array{company_id: int, company_name: string, currency: string} */
    protected function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
