<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierReturn;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierManager;
use App\Services\CourierService;
use App\Services\ExternalCourierFraudService;
use App\Services\MobileAppStaffAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * ERP Courier Bookings, Live Tracking Sync, Fraud Check & Returns on the mobile app
 * (docs/mobile-app/ERP-MODULES.md §7).
 */
class OfficeCourierController extends Controller
{
    public const LIST_LIMIT = 80;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected CourierManager $couriers,
        protected CourierService $courierService,
        protected ExternalCourierFraudService $fraud,
    ) {}

    public function bookings(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('sales.view')) {
            return $this->forbidden();
        }

        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));
        $canUpdate = $user->hasPermission('sales.update');
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use ($company, $status, $search, $canUpdate, &$items): void {
                $rows = CourierBooking::query()
                    ->with(['provider:id,name,driver', 'order:id,order_number'])
                    ->when($status === 'active', fn (Builder $q) => $q->whereIn('status', CourierBooking::ACTIVE_STATUSES))
                    ->when($status !== '' && $status !== 'all' && $status !== 'active', fn (Builder $q) => $q->where('status', $status))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('tracking_id', 'like', '%'.$search.'%')
                        ->orWhere('recipient_name', 'like', '%'.$search.'%')
                        ->orWhere('recipient_phone', 'like', '%'.$search.'%')
                        ->orWhereHas('order', fn (Builder $o) => $o->where('order_number', 'like', '%'.$search.'%'))))
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $b) {
                    $st = (string) $b->status;
                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $b->getKey(),
                        'order_id' => $b->order_id ? (int) $b->order_id : null,
                        'order_number' => (string) ($b->order?->order_number ?? ''),
                        'provider' => (string) ($b->provider?->name ?? 'Courier'),
                        'tracking_id' => $b->tracking_id,
                        'recipient_name' => (string) ($b->recipient_name ?? ''),
                        'recipient_phone' => $b->recipient_phone,
                        'cod_amount' => $this->decimal($b->cod_amount ?? 0),
                        'status' => $st,
                        'status_label' => __(CourierBooking::STATUSES[$st] ?? ucfirst($st)),
                        'booked_at' => $b->booked_at?->toDateString() ?? $b->created_at?->toDateString(),
                        'can_sync' => $canUpdate && in_array($st, CourierBooking::ACTIVE_STATUSES, true),
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => $b['id'] <=> $a['id']);

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function syncBooking(Request $request, int $company, int $booking): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.update', function () use ($booking): JsonResponse {
            $record = CourierBooking::query()->with('provider')->findOrFail($booking);

            try {
                $updated = $this->couriers->sync($record);
            } catch (ValidationException $exception) {
                return response()->json([
                    'ok' => false,
                    'error' => 'refused',
                    'message' => collect($exception->errors())->flatten()->first() ?? __('Could not sync courier status.'),
                ], 422);
            } catch (RuntimeException $exception) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => $exception->getMessage()], 422);
            }

            $st = (string) $updated->status;

            return response()->json([
                'ok' => true,
                'status' => $st,
                'status_label' => __(CourierBooking::STATUSES[$st] ?? ucfirst($st)),
                'message' => __('Courier status synced.'),
            ]);
        });
    }

    public function fraudCheck(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('sales.view')) {
            return $this->forbidden();
        }

        $phone = trim((string) $request->query('phone', ''));
        $normalized = $this->fraud->normalizePhone($phone);

        if ($normalized === '') {
            return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Enter a valid phone number.')], 422);
        }

        $companies = $this->staffAccess->companiesFor($user);
        $companyId = (int) $request->query('company_id', 0);
        $company = $companies->first(fn (Company $c): bool => (int) $c->getKey() === $companyId) ?? $companies->first();

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        $external = $this->fraud->checkByPhone($normalized, (int) $company->getKey(), bypassCache: true);

        $local = $this->context->within($company, function () use ($normalized): array {
            $orders = Order::query()
                ->whereHas('customer', fn (Builder $q) => $q->where('phone', 'like', '%'.substr($normalized, -10)))
                ->get(['status']);

            return [
                'total' => $orders->count(),
                'completed' => $orders->where('status', Order::STATUS_COMPLETED)->count(),
                'cancelled' => $orders->where('status', Order::STATUS_CANCELLED)->count(),
                'returned' => $orders->where('status', Order::STATUS_RETURNED)->count(),
            ];
        });

        $couriers = [];
        foreach (['steadfast', 'pathao', 'redx'] as $driver) {
            if (isset($external[$driver]) && is_array($external[$driver])) {
                $row = $external[$driver];
                $couriers[] = [
                    'name' => ucfirst($driver),
                    'total' => (int) ($row['total'] ?? 0),
                    'delivered' => (int) ($row['delivered'] ?? 0),
                    'cancelled' => (int) ($row['cancelled'] ?? 0),
                    'ratio' => isset($row['ratio']) ? (float) $row['ratio'] : null,
                ];
            }
        }

        return response()->json([
            'ok' => true,
            'phone' => $normalized,
            'overall_ratio' => isset($external['overall_success_ratio']) ? (float) $external['overall_success_ratio'] : null,
            'couriers' => $couriers,
            'local_orders' => $local,
        ]);
    }

    public function returns(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('sales.view')) {
            return $this->forbidden();
        }

        $canUpdate = $user->hasPermission('sales.update');
        $items = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use ($company, $canUpdate, &$items): void {
                $rows = CourierReturn::query()
                    ->with(['provider:id,name', 'booking.order:id,order_number'])
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $ret) {
                    $st = (string) $ret->status;
                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $ret->getKey(),
                        'order_number' => (string) ($ret->booking?->order?->order_number ?? ''),
                        'tracking_id' => $ret->booking?->tracking_id,
                        'provider' => (string) ($ret->provider?->name ?? 'Courier'),
                        'reason' => $ret->reason,
                        'status' => $st,
                        'status_label' => __(CourierReturn::STATUSES[$st] ?? ucfirst($st)),
                        'requested_at' => $ret->requested_at?->toDateString(),
                        'can_complete' => $canUpdate && in_array($st, [CourierReturn::STATUS_REQUESTED, CourierReturn::STATUS_APPROVED], true),
                    ];
                }
            });
        }

        return response()->json(['ok' => true, 'items' => array_slice($items, 0, self::LIST_LIMIT)]);
    }

    public function completeReturn(Request $request, int $company, int $courierReturn): JsonResponse
    {
        return $this->inCompany($request, $company, 'sales.update', function () use ($courierReturn): JsonResponse {
            $record = CourierReturn::query()->with('booking')->findOrFail($courierReturn);

            if (! in_array($record->status, [CourierReturn::STATUS_REQUESTED, CourierReturn::STATUS_APPROVED], true)) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('This return is already closed.')], 422);
            }

            $record->forceFill([
                'status' => CourierReturn::STATUS_COMPLETED,
                'resolved_at' => now(),
            ])->save();

            if ($record->booking && $record->booking->status !== CourierBooking::STATUS_RETURNED) {
                $this->courierService->updateStatus($record->booking, CourierBooking::STATUS_RETURNED, 'Return parcel received via mobile app');
            }

            return response()->json(['ok' => true, 'message' => __('Return marked received.')]);
        });
    }

    /** @param  callable(Company, User): JsonResponse  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission($permission)) {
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
