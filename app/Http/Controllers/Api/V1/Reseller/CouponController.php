<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\ResellerCoupon;
use App\Support\LocalTime;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** The reseller's discount codes, as on the portal's My coupons page; ResellerCouponService applies them. Owner only. */
class CouponController extends ResellerApiController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => ResellerCoupon::query()
            ->where('reseller_customer_id', $this->reseller($request)->getKey())->latest()->latest('id')->get()
            ->map(function (ResellerCoupon $coupon): array {
                $used = $coupon->usedCount();

                return [
                    'id' => (int) $coupon->getKey(),
                    'code' => $coupon->code,
                    'type' => $coupon->type,
                    'value' => $coupon->value,
                    'is_active' => $coupon->is_active,
                    'state' => match (true) {
                        ! $coupon->is_active => 'off',
                        (bool) $coupon->expires_at?->isPast() => 'expired',
                        $coupon->usage_limit !== null && $used >= $coupon->usage_limit => 'used_up',
                        (bool) $coupon->starts_at?->isFuture() => 'waiting',
                        default => 'on',
                    },
                    'used' => $used,
                    'usage_limit' => $coupon->usage_limit,
                    'starts_at' => $coupon->starts_at?->toIso8601String(),
                    'expires_at' => $coupon->expires_at?->toIso8601String(),
                ];
            })->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'type' => ['required', Rule::in([ResellerCoupon::TYPE_PERCENT, ResellerCoupon::TYPE_FIXED])],
            // More than 100% off means nothing, and it is a likely slip for a discount in taka.
            'value' => ['required', 'numeric', 'min:0.01', $request->input('type') === ResellerCoupon::TYPE_PERCENT ? 'max:100' : 'max:999999999'],
            // Whole days: from the start of the first to the end of the last.
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'before:2037-01-01'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'before:2037-01-01', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ], [
            'value.max' => $request->input('type') === ResellerCoupon::TYPE_PERCENT ? __('A discount can be at most 100%.') : __('This amount is too large.'),
            'expires_on.after_or_equal' => __('The last day cannot be before the first day.'),
        ]);

        return $this->once($request, 'coupon', function () use ($request, $reseller, $data): array {
            $code = ResellerCoupon::normalizeCode($data['code']);
            // Asked here, not above: a repeat of the same request must get its first answer.
            $request->validate(['code' => [function (string $attribute, mixed $value, Closure $fail) use ($reseller, $code): void {
                if (ResellerCoupon::query()->where('reseller_customer_id', $reseller->getKey())->where('code', $code)->exists()) {
                    $fail(__('You already have a coupon with this code.'));
                }
            }]]);

            return ['id' => (int) ResellerCoupon::query()->create([
                'company_id' => $reseller->company_id,
                'reseller_customer_id' => $reseller->getKey(),
                'code' => $code,
                'type' => $data['type'],
                'value' => round((float) $data['value'], 2),
                'is_active' => true,
                'starts_at' => filled($data['starts_on'] ?? null) ? Carbon::parse($data['starts_on'], LocalTime::zone())->startOfDay() : null,
                'expires_at' => filled($data['expires_on'] ?? null) ? Carbon::parse($data['expires_on'], LocalTime::zone())->endOfDay() : null,
                'usage_limit' => isset($data['usage_limit']) ? (int) $data['usage_limit'] : null,
            ])->getKey()];
        });
    }

    public function update(Request $request, int $coupon): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $this->coupon($request, $coupon)->update(['is_active' => (bool) $data['is_active']]);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, int $coupon): JsonResponse
    {
        $this->coupon($request, $coupon)->delete();

        return response()->json(['ok' => true]);
    }

    protected function coupon(Request $request, int $id): ResellerCoupon
    {
        return ResellerCoupon::query()->where('reseller_customer_id', $this->reseller($request)->getKey())->whereKey($id)->firstOrFail();
    }
}
