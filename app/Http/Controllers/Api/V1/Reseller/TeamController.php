<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Filament\Reseller\Pages\FraudChecker;
use App\Models\ResellerStaff;
use App\Services\ResellerStaffService;
use App\Support\StorefrontApi\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The reseller's staff logins, as on the portal's My team page. Owner only. */
class TeamController extends ResellerApiController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => ResellerStaff::query()->with('staff')
            ->where('reseller_customer_id', $this->reseller($request)->getKey())->latest()->latest('id')->get()
            ->map(fn (ResellerStaff $member): array => [
                'id' => (int) $member->getKey(),
                'name' => $member->staff?->name,
                'phone' => $member->staff?->phone,
                'email' => $member->staff?->email,
                'is_active' => $member->is_active,
            ])->all()]);
    }

    public function store(Request $request, ResellerStaffService $team): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:'.FraudChecker::PHONE_PATTERN],
            'email' => ['nullable', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'max:200'],
        ], [
            'phone.regex' => __('Enter a valid Bangladeshi mobile number, e.g. 01712345678.'),
            'email.email' => __('Enter a valid email address.'),
        ]);
        $data['phone'] = Phone::normalize($data['phone']);
        $owner = $this->reseller($request);

        return $this->once($request, 'staff', fn (): array => ['id' => (int) $team->add($owner, $data)->getKey()]);
    }

    /** Off ends the login at once: every request asks again whether the staff member is still on. */
    public function update(Request $request, int $member): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $this->member($request, $member)->update(['is_active' => (bool) $data['is_active']]);

        return response()->json(['ok' => true]);
    }

    public function password(Request $request, int $member, ResellerStaffService $team): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'min:8', 'max:200']]);

        if (! $team->setPassword($this->member($request, $member), $data['password'])) {
            throw ValidationException::withMessages(['password' => __('This person now has a reseller account of their own, so you cannot change their password.')]);
        }

        return response()->json(['ok' => true]);
    }

    protected function member(Request $request, int $id): ResellerStaff
    {
        return ResellerStaff::query()->where('reseller_customer_id', $this->reseller($request)->getKey())->whereKey($id)->firstOrFail();
    }
}
