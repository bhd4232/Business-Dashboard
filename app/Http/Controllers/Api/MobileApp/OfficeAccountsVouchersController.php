<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Services\VoucherLinkedPayoutsService;
use App\Services\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accounts Center phase 3 (docs/mobile-app/ACCOUNTS-PLAN.md "ধাপ ৩: Voucher"): the vouchers waiting for a
 * decision (pending or verified, the same rows the page's "Needs a look" counts) and the web Voucher
 * list's three actions, Verify, Approve and Reject, through VoucherService with the web's own checks:
 *
 * - the list opens for whoever the web Voucher page opens for (VoucherResource::canViewAny(): a Super Admin
 *   or any "voucher.*" permission), in the person's own companies (another company → 404);
 * - Verify: a pending voucher, User::canVerifyVoucher(); Approve: pending or verified, canApproveVoucher()
 *   (VoucherService::approve() keeps its rule that a credit voucher is verified first); Reject: pending or
 *   verified, canRejectVoucher(), with a reason;
 * - a reseller's withdrawal voucher is approved where the web asks for its paying account (Resellers →
 *   withdrawal requests), so this list offers no Approve for it.
 *
 * No new rule and no figure the web Voucher page does not show.
 */
class OfficeAccountsVouchersController extends Controller
{
    public const LIST_LIMIT = 100;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected VoucherService $vouchers,
        protected VoucherLinkedPayoutsService $payouts,
    ) {}

    /** GET office/accounts/{company}/vouchers: the waiting vouchers, oldest first (as "Needs a look" counts them). */
    public function index(Request $request, int $company): Response
    {
        return $this->inCompany($request, $company, function (Company $company, User $user): JsonResponse {
            $waiting = Voucher::query()->whereIn('status', [Voucher::STATUS_PENDING, Voucher::STATUS_VERIFIED]);
            $rows = (clone $waiting)
                ->with(['account:id,name', 'submitter:id,name', 'verifier:id,name', 'customer:id,name', 'supplier:id,name', 'expenseCategory:id,name'])
                ->withCount('attachments')
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit(self::LIST_LIMIT)
                ->get();

            return response()->json([
                'ok' => true,
                'company_id' => (int) $company->getKey(),
                'company_name' => (string) $company->name,
                'currency' => (string) ($company->currency ?: 'BDT'),
                'count' => (int) (clone $waiting)->count(),
                'amount' => $this->decimal((clone $waiting)->sum('amount')),
                'items' => $rows->map(fn (Voucher $voucher): array => $this->row($voucher, $user))->values()->all(),
            ]);
        });
    }

    public function verify(Request $request, int $company, int $voucher): Response
    {
        return $this->act($request, $company, $voucher, function (Voucher $record, User $user): string {
            if (! $record->isPending() || ! $user->canVerifyVoucher()) {
                abort($this->forbidden());
            }
            $this->vouchers->verify($record, $user);

            return __('Voucher verified.');
        });
    }

    public function approve(Request $request, int $company, int $voucher): Response
    {
        return $this->act($request, $company, $voucher, function (Voucher $record, User $user): string {
            if (! in_array($record->status, [Voucher::STATUS_PENDING, Voucher::STATUS_VERIFIED], true) || ! $user->canApproveVoucher() || $this->payouts->waitingRequest($record)) {
                abort($this->forbidden());
            }
            $this->vouchers->approve($record, $user);

            return __('Voucher approved.');
        });
    }

    public function reject(Request $request, int $company, int $voucher): Response
    {
        $reason = trim((string) $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason']);

        return $this->act($request, $company, $voucher, function (Voucher $record, User $user) use ($reason): string {
            if (! in_array($record->status, [Voucher::STATUS_PENDING, Voucher::STATUS_VERIFIED], true) || ! $user->canRejectVoucher()) {
                abort($this->forbidden());
            }
            $this->vouchers->reject($record, $reason, $user);

            return __('Voucher rejected.');
        });
    }

    /**
     * GET office/accounts/{company}/money-in/customers?q= — "Money came in" (ERP audit A3): the customers to pick
     * from, as the web credit voucher's "Customer Account" search (name or phone), at most 20.
     */
    public function moneyInCustomers(Request $request, int $company): Response
    {
        return $this->inCompany($request, $company, function () use ($request): JsonResponse {
            if (! $request->attributes->get('mobile_app_user')->canCreateVoucher()) {
                return $this->forbidden();
            }
            $q = trim((string) $request->query('q', ''));

            $rows = Customer::query()
                ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")))
                ->orderBy('name')
                ->limit(20)
                ->get(['id', 'name', 'phone']);

            return response()->json([
                'ok' => true,
                'items' => $rows->map(fn (Customer $c): array => [
                    'id' => (int) $c->getKey(),
                    'name' => (string) $c->name,
                    'phone' => $c->phone,
                ])->values()->all(),
            ]);
        });
    }

    /**
     * GET office/accounts/{company}/money-in/customers/{customer}/invoices — that customer's latest 50 orders, the
     * list the web credit voucher's "Order Invoices" search offers once a customer is chosen, with what is still due.
     */
    public function moneyInInvoices(Request $request, int $company, int $customer): Response
    {
        return $this->inCompany($request, $company, function () use ($request, $customer): JsonResponse {
            if (! $request->attributes->get('mobile_app_user')->canCreateVoucher()) {
                return $this->forbidden();
            }
            if (! Customer::query()->whereKey($customer)->exists()) {
                return $this->notFound();
            }

            $orders = Order::query()
                ->where('customer_id', $customer)
                ->latest('id')
                ->limit(50)
                ->get(['id', 'order_number', 'order_date', 'total_amount', 'due_amount']);

            return response()->json([
                'ok' => true,
                'items' => $orders->map(fn (Order $o): array => [
                    'id' => (int) $o->getKey(),
                    'number' => (string) $o->order_number,
                    'date' => $o->order_date?->toDateString(),
                    'total' => $this->decimal($o->total_amount ?? 0),
                    'due' => $this->decimal($o->due_amount ?? 0),
                ])->values()->all(),
            ]);
        });
    }

    /**
     * POST office/accounts/{company}/money-in — "Money came in" (ACCOUNTS-PLAN ধাপ ৩, ERP audit A3): the web's
     * credit voucher (VoucherResource form, type credit, always a customer payment) through VoucherService::submit(),
     * with its own checks and the web's permission (User::canCreateVoucher()). Like every credit voucher it waits:
     * the money reaches the account only after it is verified and then approved.
     */
    public function moneyIn(Request $request, int $company): Response
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($request): JsonResponse {
            if (! $user->canCreateVoucher()) {
                return $this->forbidden();
            }

            $data = $request->validate([
                'account_id' => ['required', 'integer'],
                'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
                'customer_id' => ['nullable', 'integer'],
                'order_ids' => ['nullable', 'array', 'max:50'],
                'order_ids.*' => ['integer'],
                'confirmation_source' => ['nullable', 'string', Rule::in(array_keys(Voucher::CONFIRMATION_SOURCES))],
                'transaction_id' => ['nullable', 'string', 'max:120'],
                'purpose' => ['nullable', 'string', 'max:2000'],
            ]);

            // The receiving account is one of the company's own (the web form's list: Account::manual()).
            $account = Account::query()->manual()->find((int) $data['account_id']);
            if (! $account) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Please select the account this voucher moves money through.'), 'errors' => ['account_id' => [__('Please select the account this voucher moves money through.')]]], 422);
            }
            if (! empty($data['customer_id']) && ! Customer::query()->whereKey((int) $data['customer_id'])->exists()) {
                return $this->notFound();
            }

            try {
                $voucher = $this->vouchers->submit([
                    'type' => Voucher::TYPE_CREDIT,
                    'transaction_type' => 'customer_payment',
                    'account_id' => (int) $account->getKey(),
                    'amount' => round((float) $data['amount'], 2),
                    'customer_id' => ! empty($data['customer_id']) ? (int) $data['customer_id'] : null,
                    'order_ids' => array_values(array_map('intval', $data['order_ids'] ?? [])),
                    'confirmation_source' => $data['confirmation_source'] ?? null,
                    'transaction_id' => filled($data['transaction_id'] ?? null) ? trim((string) $data['transaction_id']) : null,
                    'purpose' => filled($data['purpose'] ?? null) ? trim((string) $data['purpose']) : null,
                ], $user);
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->unique()->implode("\n"),
                    'errors' => $exception->errors(),
                ], 422);
            }

            $voucher->load(['account:id,name', 'submitter:id,name', 'verifier:id,name', 'customer:id,name', 'supplier:id,name', 'expenseCategory:id,name'])->loadCount('attachments');

            return response()->json([
                'ok' => true,
                'message' => __('Saved. The money is added to the account once the voucher is verified and approved.'),
                'voucher' => $this->row($voucher, $user),
            ], 201);
        });
    }

    /** Whether the web Voucher page opens for this person (VoucherResource::canViewAny()). */
    public static function canSee(User $user): bool
    {
        return $user->isSuperAdmin()
            || collect($user->rolePermissions())->contains(fn (string $permission): bool => $permission === '*' || str_starts_with($permission, 'voucher.'));
    }

    /**
     * Runs one action on one voucher of the company; the answer is the voucher as the list shows it
     * now, or 422 with the service's reasons.
     *
     * @param  callable(Voucher, User): string  $work
     */
    protected function act(Request $request, int $company, int $voucher, callable $work): Response
    {
        return $this->inCompany($request, $company, function (Company $company, User $user) use ($voucher, $work): JsonResponse {
            $record = Voucher::query()->find($voucher);

            if (! $record) {
                return $this->notFound();
            }

            try {
                $message = $work($record, $user);
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->unique()->implode("\n"),
                    'errors' => $exception->errors(),
                ], 422);
            }

            $record->refresh()->load(['account:id,name', 'submitter:id,name', 'verifier:id,name', 'customer:id,name', 'supplier:id,name', 'expenseCategory:id,name'])->loadCount('attachments');

            return response()->json(['ok' => true, 'message' => $message, 'voucher' => $this->row($record, $user)]);
        });
    }

    /** @return array<string, mixed> */
    protected function row(Voucher $voucher, User $user): array
    {
        $open = in_array($voucher->status, [Voucher::STATUS_PENDING, Voucher::STATUS_VERIFIED], true);
        $payout = $open && $this->payouts->waitingRequest($voucher) !== null;

        return [
            'id' => (int) $voucher->getKey(),
            'number' => (string) $voucher->voucher_number,
            'type' => (string) $voucher->type,
            'type_label' => __(Voucher::TYPES[$voucher->type] ?? (string) $voucher->type),
            'status' => (string) $voucher->status,
            'status_label' => __(Voucher::STATUSES[$voucher->status] ?? (string) $voucher->status),
            'transaction_type' => $voucher->transaction_type,
            'transaction_type_label' => $voucher->transaction_type ? __(Voucher::TRANSACTION_TYPES[$voucher->transaction_type] ?? $voucher->transaction_type) : null,
            'amount' => $this->decimal($voucher->amount ?? 0),
            'account' => $voucher->account?->name,
            'party' => $voucher->customer?->name ?? $voucher->supplier?->name,
            'expense_category' => $voucher->expenseCategory?->name,
            'purpose' => $voucher->purpose,
            'remarks' => $voucher->remarks,
            // As the web voucher page shows it (VoucherViewData).
            'payment_method' => $voucher->payment_method ? ucfirst((string) $voucher->payment_method) : null,
            'transaction_id' => $voucher->transaction_id,
            'submitted_by' => $voucher->submitter?->name,
            'verified_by' => $voucher->verifier?->name,
            'created_at' => $voucher->created_at?->toDateString(),
            'attachments' => (int) ($voucher->attachments_count ?? 0),
            'rejection_reason' => $voucher->rejection_reason,
            // A reseller's withdrawal: approved under Resellers → withdrawal requests, where its paying account is picked.
            'reseller_payout' => $payout,
            'can' => [
                'verify' => $voucher->isPending() && $user->canVerifyVoucher(),
                'approve' => $open && ! $payout && $user->canApproveVoucher()
                    // VoucherService::approve(): a credit voucher is verified first.
                    && (! $voucher->isCredit() || $voucher->status === Voucher::STATUS_VERIFIED),
                'reject' => $open && $user->canRejectVoucher(),
            ],
        ];
    }

    /**
     * One of the person's companies (404 otherwise), for someone the web Voucher page opens for (403 otherwise).
     *
     * @param  callable(Company, User): Response  $read
     */
    protected function inCompany(Request $request, int $companyId, callable $read): Response
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! self::canSee($user)) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return $this->notFound();
        }

        return $this->context->within($company, fn (): Response => $read($company, $user));
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
