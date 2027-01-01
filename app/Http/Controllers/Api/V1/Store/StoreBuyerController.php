<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StorefrontCustomerActivity;
use App\Services\CompanyContext;
use App\Services\CustomerAccountService;
use App\Services\LoginGate;
use App\Services\StorefrontCustomerActivityService;
use App\Services\StorxBuyerService;
use App\Support\LoginClient;
use App\Support\LoginThrottled;
use App\Support\StorefrontApi\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The buyers of a reseller's store on StorX: the SMS code, their account and their orders on this store.
 * The rules are StorxBuyerService's. Nothing here tells one store about another store's buyers, except that a buyer
 * who has just proved their own number is told which store they stay with. See docs/api/store-api.md.
 */
class StoreBuyerController extends Controller
{
    public function __construct(
        protected CompanyContext $context,
        protected StorxBuyerService $buyers,
        protected CustomerAccountService $accounts,
        protected StorefrontCustomerActivityService $activities,
    ) {}

    public function sendCode(Request $request): JsonResponse
    {
        [$company, $reseller] = $this->store($request);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'purpose' => ['nullable', 'in:order,signup,reset'],
            'client_ip' => ['nullable', 'ip'],
        ]);
        $purpose = $data['purpose'] ?? 'order';

        if (! ($purpose === 'order' ? $this->buyers->required($company) : $this->buyers->accountsOn($company))) {
            return $this->fail('not_offered', 404);
        }

        $phone = $this->phoneOrFail($data['phone']);

        // Counted first, so the "is this number registered here" answer cannot be asked without end either.
        if (! $this->buyers->visitorMayAsk($company, (string) ($data['client_ip'] ?? $request->ip()))) {
            return $this->fail('too_many_codes', 429);
        }

        // Owner 2027-01-01: a forgotten password for a number that is not registered says so.
        if ($purpose === 'reset' && ! $this->buyers->registeredHere($company, $reseller, $phone)) {
            return $this->fail('not_registered', 422);
        }

        return match ($this->buyers->sendCode($company, $reseller, $phone)) {
            'sent' => response()->json(['data' => ['expires_in_minutes' => CustomerAccountService::REGISTRATION_CODE_MINUTES]], 202),
            'too_many' => $this->fail('too_many_codes', 429),
            'unavailable' => $this->fail('sms_unavailable', 422),
            default => $this->fail('sms_failed', 422),
        };
    }

    /** The code is right: a pass for the order or the password, and what only the number's owner may learn. */
    public function verifyCode(Request $request): JsonResponse
    {
        [$company, $reseller] = $this->store($request);

        if (! $this->buyers->required($company)) {
            return $this->fail('not_offered', 404);
        }

        $data = $request->validate(['phone' => ['required', 'string', 'max:40'], 'code' => ['required', 'digits:6']]);
        $phone = $this->phoneOrFail($data['phone']);
        $pass = $this->buyers->verify($company, $reseller, $phone, $data['code']);

        if ($pass === null) {
            return $this->fail('code_invalid', 422);
        }

        $home = $this->buyers->homeStore($company, $phone);
        // Only after the code: the number's owner is the one who learns the order number.
        $open = $home && ! $home->is($reseller) ? null : $this->buyers->openPanelOrder($company, $reseller, $phone);

        return response()->json(['data' => [
            'open_order' => $open ? ['number' => $open->order_number] : null,
            'verification' => $pass,
            'minutes' => StorxBuyerService::VERIFIED_MINUTES,
            'has_account' => $this->buyers->accountsOn($company) ? $this->buyers->hasAccount($phone) : null,
            'ordered_today' => $this->buyers->orderedToday($company, $phone),
            'other_store' => $home && ! $home->is($reseller) ? ['label' => $home->storx_label] : null,
        ]]);
    }

    /** A new account, or a new password, for a number that was just proved. */
    public function saveAccount(Request $request): JsonResponse
    {
        [$company, $reseller] = $this->store($request);

        if (! $this->buyers->accountsOn($company)) {
            return $this->fail('not_offered', 404);
        }

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'verification' => ['required', 'string', 'max:100'],
            // Needed for a new account only: a new password does not rename anybody.
            'name' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:200'],
            'client_user_agent' => ['nullable', 'string', 'max:500'],
        ]);
        $phone = $this->phoneOrFail($data['phone']);

        if (! $this->buyers->proved($data['verification'], $company, $reseller, $phone)) {
            return $this->fail('phone_not_verified', 422);
        }

        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '' && ! $this->buyers->hasAccount($phone)) {
            throw ValidationException::withMessages(['name' => __('Enter your name.')]);
        }

        $customer = $this->buyers->setPassword($phone, $name, $data['password']);

        if (! $customer) {
            return $this->fail('account_switched_off', 403);
        }

        $this->buyers->used($data['verification']);

        return response()->json(['data' => $this->buyers->signIn($customer, $reseller, false, $data['client_user_agent'] ?? null)], 201);
    }

    public function login(Request $request): JsonResponse
    {
        [$company, $reseller] = $this->store($request);

        if (! $this->buyers->accountsOn($company)) {
            return $this->fail('not_offered', 404);
        }

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['nullable', 'boolean'],
            'client_ip' => ['nullable', 'ip'],
            'client_user_agent' => ['nullable', 'string', 'max:500'],
        ]);
        $phone = $this->phoneOrFail($data['phone']);

        try {
            $customer = $this->accounts->attemptLogin($phone, $data['password'], LoginClient::fromApiRequest($request, LoginGate::SURFACE_CUSTOMER));
        } catch (LoginThrottled $exception) {
            return $this->fail('too_many_attempts', 429, ['retry_after' => $exception->retryAfter]);
        }

        if (! $customer) {
            return $this->fail('invalid_credentials', 422);
        }

        if (! $customer->is_active) {
            return $this->fail('account_switched_off', 403);
        }

        $this->activities->record($customer, StorefrontCustomerActivity::TYPE_LOGIN, 'Signed in to your account', 'A successful sign-in was recorded.');

        return response()->json(['data' => $this->buyers->signIn($customer, $reseller, (bool) ($data['remember'] ?? false), $data['client_user_agent'] ?? null)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('storefront_customer_token')?->delete();

        return response()->json(['ok' => true]);
    }

    public function orders(Request $request): JsonResponse
    {
        [$company, $reseller] = $this->store($request);
        $customer = $request->attributes->get('storefront_customer');
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:1000']]);
        $page = $this->buyers->ordersAt($company, $reseller, (string) $customer->phone)
            ->with(['items.product'])
            ->latest('id')
            ->paginate(StorxBuyerService::ORDERS_PER_PAGE, ['*'], 'page', $data['page'] ?? 1);

        return response()->json([
            'customer' => ['name' => $customer->name, 'phone' => $customer->phone],
            'data' => collect($page->items())->map(fn (Order $order): array => $this->summary($order))->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function order(Request $request, string $label, string $number): JsonResponse
    {
        [$company, $reseller] = $this->store($request);
        $order = $this->buyers->ordersAt($company, $reseller, (string) $request->attributes->get('storefront_customer')->phone)
            ->with(['items.product', 'items.productVariant'])
            ->where('order_number', $number)
            ->first();

        if (! $order) {
            return $this->fail('order_not_found', 404);
        }

        return response()->json(['data' => $this->summary($order) + [
            'lines' => $order->items->map(fn (OrderItem $item): array => [
                'name' => $item->product?->translated('name'),
                'option' => $item->variant_label ?: null,
                'image' => Media::url(($item->productVariant?->images[0] ?? null) ?: $item->product?->image, $company),
                'quantity' => (int) $item->quantity,
                'price' => $order->lineUnitPrice($item),
                'subtotal' => $order->lineSubtotal($item),
            ])->values()->all(),
            // On an advance order the bill is what the reseller pays the company: only the buyer's total is shown.
            'delivery' => $order->isResellerPrepaid() ? null : (float) $order->shipping_fee,
            'discount' => $order->isResellerPrepaid() ? null : (float) $order->discount,
        ]]);
    }

    /** @return array<string, mixed> */
    protected function summary(Order $order): array
    {
        return [
            'number' => $order->order_number,
            'date' => $order->created_at?->toIso8601String(),
            'stage' => $order->workflowStage(),
            'title' => $order->items->first()?->product?->translated('name'),
            'items' => $order->items->count(),
            'total' => $order->buyerTotal(),
        ];
    }

    protected function phoneOrFail(string $typed): string
    {
        return $this->buyers->phone($typed)
            ?? throw ValidationException::withMessages(['phone' => __('Enter a valid phone number.')]);
    }

    /** @return array{0: Company, 1: Customer} */
    protected function store(Request $request): array
    {
        return [$this->context->company(), $request->attributes->get('store_reseller')];
    }

    /** @param  array<string, mixed>  $extra */
    protected function fail(string $error, int $status, array $extra = []): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $error] + $extra, $status);
    }
}
