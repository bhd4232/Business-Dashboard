<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\StorefrontPayment;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Services\CheckoutOutcome;
use App\Services\CompanyContext;
use App\Services\CustomerAccountService;
use App\Services\ResellerCouponService;
use App\Services\ResellerPricing;
use App\Services\ResellerStoreCartResolver;
use App\Services\StorefrontApiCartResolver;
use App\Services\StorefrontCatalogService;
use App\Services\StorefrontCheckoutService;
use App\Services\StorefrontDeliveryAreaResolver;
use App\Services\StorefrontPaymentService;
use App\Services\StorxBuyerService;
use App\Support\ResellerOwnDomain;
use App\Support\StorefrontApi\Media;
use App\Support\StorefrontApi\Signing;
use App\Support\StorxStoreAddress;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Checkout of a reseller's store on StorX. The rules are StorefrontCheckoutService's, the same as every other
 * storefront; the reseller is always the one ResolveStorxStore found from the address, so the order and its profit
 * go to them. Answers carry no cost, company name or company links. See docs/api/store-api.md.
 */
class StoreCheckoutController extends Controller
{
    public function __construct(
        protected CompanyContext $context,
        protected ResellerPricing $pricing,
        protected StorefrontCheckoutService $checkout,
        protected StorefrontDeliveryAreaResolver $areas,
        protected StorefrontPaymentService $payments,
        protected ResellerCouponService $coupons,
        protected StorxBuyerService $buyers,
        protected CustomerAccountService $accounts,
    ) {}

    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate($this->itemRules() + ['address' => ['nullable', 'string', 'max:1000'], 'coupon_code' => ['nullable', 'string', 'max:40']]);
        $resolved = $this->resolve($data['items']);

        return response()->json(['data' => $this->quotePayload($request, $resolved, trim((string) ($data['address'] ?? '')), $data['coupon_code'] ?? null)]);
    }

    public function place(Request $request): JsonResponse
    {
        [$company, $reseller, $setting] = $this->store($request);
        $data = $request->validate($this->itemRules()
            + $this->checkout->contactRules($this->checkout->activePaymentMethods($setting), (string) $request->input('payment_method'))
            + [
                'expected_total' => ['required', 'numeric', 'min:0'],
                'return_url' => ['required', 'url', 'max:500'],
                'cancel_url' => ['required', 'url', 'max:500'],
                'client_ip' => ['nullable', 'ip'],
                // Only while the company asks buyers to prove their number (StorxBuyerService).
                'verification' => ['nullable', 'string', 'max:100'],
                'password' => ['nullable', 'string', 'min:8', 'max:200'],
                'client_user_agent' => ['nullable', 'string', 'max:500'],
            ]);
        $return = $this->storeUrl($data['return_url'], $reseller, 'return_url');
        $cancel = $this->storeUrl($data['cancel_url'], $reseller, 'cancel_url');
        $login = null;

        $response = $this->once($request, function () use ($request, $company, $reseller, $setting, $data, $return, $cancel, &$login): CheckoutOutcome|JsonResponse {
            $resolved = $this->resolve($data['items']);
            $address = trim($data['address']);
            $code = $data['coupon_code'] ?? null;

            // The customer agrees to a cart and a total; if either is different now, they see the new one first.
            if ($resolved['lines']->isEmpty() || $resolved['issues'] !== []) {
                return $this->error('cart_changed', 409, ['quote' => $this->quotePayload($request, $resolved, $address, $code)]);
            }

            // A code that does not work here is a field error; the customer takes it off or corrects it.
            $discount = $this->coupons->quote($company, (int) $reseller->getKey(), $code, $resolved['lines'])['amount'] ?? 0.0;

            if (abs($this->checkout->totals($resolved['lines'], $address, $setting, $discount)['total'] - (float) $data['expected_total']) > 0.009) {
                return $this->error('price_changed', 409, ['quote' => $this->quotePayload($request, $resolved, $address, $code)]);
            }

            $place = function () use ($request, $company, $reseller, $setting, $data, $resolved, $return, $cancel): CheckoutOutcome|JsonResponse {
                try {
                    return $this->checkout->process(
                        $company,
                        $setting,
                        $request,
                        $resolved['lines'],
                        $this->checkout->normalizeContact(Arr::only($data, ['name', 'phone', 'email', 'address', 'note', 'payment_method', 'sender_number', 'trx_id', 'coupon_code'])),
                        fn (StorefrontPayment $payment): array => [
                            $return.(str_contains($return, '?') ? '&' : '?').http_build_query(['payment' => $payment->getKey(), 'ref' => Signing::paymentRef($payment)]),
                            $cancel,
                        ],
                        // Never this API caller's own address: with no visitor address, address rules are skipped.
                        clientIp: (string) ($data['client_ip'] ?? ''),
                        resellerId: (int) $reseller->getKey(),
                    );
                } catch (ValidationException $exception) {
                    // This refusal names the company's phone number, which a reseller's customer must not see.
                    if (array_key_exists('checkout', $exception->errors())) {
                        return $this->error('order_refused', 422);
                    }

                    throw $exception;
                }
            };

            return $this->buyers->required($company) ? $this->placeForProvedBuyer($company, $reseller, $data, $place, $login) : $place();
        });

        // The buyer's login is not kept with the answer in the cache: a replay of it carries none.
        if ($login !== null && $response->isSuccessful()) {
            $payload = $response->getData(true);
            $payload['data']['login'] = $login;
            $response->setData($payload);
        }

        return $response;
    }

    /**
     * The rules for a buyer who must prove their number (owner 2027-01-01): the code was entered, they stay with the
     * store they first bought from, one order per number per day across the reseller stores, and a new number gets an
     * account with the password they chose.
     *
     * @param  array<string, mixed>  $data
     * @param  Closure(): (CheckoutOutcome|JsonResponse)  $place
     * @param  array<string, mixed>|null  $login
     */
    protected function placeForProvedBuyer(Company $company, Customer $reseller, array $data, Closure $place, ?array &$login): CheckoutOutcome|JsonResponse
    {
        $phone = $this->buyers->phone($data['phone'])
            ?? throw ValidationException::withMessages(['phone' => __('Enter a valid phone number.')]);

        if (! $this->buyers->proved($data['verification'] ?? null, $company, $reseller, $phone)) {
            return $this->error('phone_not_verified', 422);
        }

        // Asked only now: before the code, nothing says whether a number has an account.
        if ($this->buyers->accountsOn($company) && ! $this->buyers->hasAccount($phone) && blank($data['password'] ?? null)) {
            throw ValidationException::withMessages(['password' => __('Choose a password of at least 8 characters to see your order later.')]);
        }

        return $this->buyers->holdNumber($company, $phone, function () use ($company, $reseller, $data, $place, $phone, &$login): CheckoutOutcome|JsonResponse {
            $home = $this->buyers->homeStore($company, $phone);

            if ($home && ! $home->is($reseller)) {
                return $this->error('other_store', 409, ['label' => $home->storx_label]);
            }

            // The reseller already placed an order for this number that has not arrived yet: they hear about that one.
            if ($open = $this->buyers->openPanelOrder($company, $reseller, $phone)) {
                return $this->error('open_order', 409, ['number' => $open->order_number]);
            }

            if ($this->buyers->orderedToday($company, $phone)) {
                return $this->error('ordered_today', 422);
            }

            $outcome = $place();

            if ($outcome instanceof CheckoutOutcome) {
                $login = $this->buyerLogin($company, $reseller, $phone, $data);

                // A payment still has to be made: they may come back and try again with the same code.
                if ($outcome->placed()) {
                    $this->buyers->used((string) $data['verification']);
                }
            }

            return $outcome;
        });
    }

    /**
     * The proved buyer's login on this store, making their account first when the number has none. The order stands
     * whatever happens here.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    protected function buyerLogin(Company $company, Customer $reseller, string $phone, array $data): ?array
    {
        if (! $this->buyers->accountsOn($company)) {
            return null;
        }

        try {
            $customer = $this->accounts->findRegisteredByPhone($phone)
                ?? $this->buyers->setPassword($phone, $data['name'], $data['password'], $data['address']);

            return $customer?->is_active ? $this->buyers->signIn($customer, $reseller, false, $data['client_user_agent'] ?? null) : null;
        } catch (\Throwable $exception) {
            Log::warning('The buyer of a StorX order could not be given an account', ['reseller' => $reseller->getKey(), 'error' => $exception->getMessage()]);

            return null;
        }
    }

    /** The customer is back from the payment page: ask the gateway, then place the order. */
    public function finalizePayment(Request $request, string $label, string $payment): JsonResponse
    {
        $data = $request->validate(['ref' => ['required', 'string', 'max:128'], 'trx_id' => ['nullable', 'string', 'max:100']]);
        [$company, $reseller, $setting] = $this->store($request);
        $model = ctype_digit($payment) ? StorefrontPayment::query()->find((int) $payment) : null;

        if (! $model || ! Signing::matches(Signing::paymentRef($model), $data['ref'])
            || $this->resellerOf($model) !== (int) $reseller->getKey()) {
            return $this->error('payment_not_found', 404);
        }

        try {
            $order = $this->payments->verifyAndFinalize($model, $setting, transactionId: $data['trx_id'] ?? null);
        } catch (\Throwable $exception) {
            Log::warning('Store API payment return could not be finalized', ['payment' => $model->getKey(), 'error' => $exception->getMessage()]);
            $order = null;
        }

        return $order
            ? response()->json(['data' => ['status' => 'placed'] + $this->reference($order)])
            : $this->error('payment_not_completed', 422);
    }

    /** One order for the "thank you" page; needs the token given when it was placed. */
    public function order(Request $request, string $label, string $number): JsonResponse
    {
        [$company, $reseller] = $this->store($request);
        $order = Order::query()
            ->with(['items.product', 'items.productVariant'])
            ->where('order_number', $number)
            ->where('source', Order::SOURCE_STOREFRONT)
            ->where('reseller_customer_id', $reseller->getKey())
            ->first();

        if (! $order || ! Signing::matches(Signing::orderToken($order), $request->query('token'))) {
            return $this->error('order_not_found', 404);
        }

        return response()->json(['data' => [
            'number' => $order->order_number,
            'date' => $order->created_at?->toIso8601String(),
            'items' => $order->items->map(fn ($item): array => [
                'name' => $item->product?->translated('name'),
                'option' => $item->variant_label ?: null,
                'image' => Media::url(($item->productVariant?->images[0] ?? null) ?: $item->product?->image, $company),
                'quantity' => (int) $item->quantity,
                'subtotal' => round((float) $item->unit_price * (int) $item->quantity, 2),
            ])->values()->all(),
            'delivery' => (float) $order->shipping_fee,
            'vat' => (float) $order->vat,
            'discount' => (float) $order->discount,
            'total' => (float) $order->total_amount,
            'paid' => (float) $order->paid_amount,
            'due' => (float) $order->due_amount,
        ]]);
    }

    // ------------------------------------------------------------------ internals

    /**
     * One Idempotency-Key places one order: a double tap, or a retry after a lost answer, gets the first result.
     *
     * @param  Closure(): (CheckoutOutcome|JsonResponse)  $work
     */
    protected function once(Request $request, Closure $work): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        if (! preg_match('/^[A-Za-z0-9-]{16,64}$/', $key)) {
            return $this->error('idempotency_key_required', 422);
        }

        $name = 'store-checkout:'.$request->attributes->get('store_reseller')->getKey().':'.sha1($key);

        return Cache::lock($name.':lock', 60)->block(20, function () use ($name, $work): JsonResponse {
            if ($done = Cache::get($name)) {
                return response()->json(['data' => $done]);
            }

            $outcome = $work();

            if ($outcome instanceof JsonResponse) {
                return $outcome;
            }

            $answer = $outcome->placed()
                // `repeated`: the customer had already placed this same order today, so this is that one and nothing new was made.
                ? ['status' => 'placed', 'repeated' => $outcome->repeated] + $this->reference($outcome->order)
                : ['status' => 'payment_required', 'payment_url' => $outcome->paymentUrl, 'amount' => (float) $outcome->payment->amount];
            // A payment page does not stay open for long; a placed order stays placed.
            Cache::put($name, $answer, $outcome->placed() ? now()->addDay() : now()->addMinutes(10));

            return response()->json(['data' => $answer], $outcome->placed() && ! $outcome->repeated ? 201 : 200);
        });
    }

    /** Whose store a payment was started in: noted on the payment until it is paid, then on the order it made. */
    protected function resellerOf(StorefrontPayment $payment): int
    {
        return (int) (data_get($payment->checkout_data, 'reseller_customer_id') ?? $payment->order?->reseller_customer_id);
    }

    /** @return array{number: string, token: string} */
    protected function reference(Order $order): array
    {
        return ['number' => $order->order_number, 'token' => Signing::orderToken($order)];
    }

    /** @return array{lines: Collection<int, array<string, mixed>>, issues: list<array<string, mixed>>} */
    protected function resolve(array $items): array
    {
        return (new ResellerStoreCartResolver(new StorefrontCatalogService($this->context->company()), $this->pricing))->resolve($items);
    }

    /**
     * @param  array{lines: Collection<int, array<string, mixed>>, issues: list<array<string, mixed>>}  $resolved
     * @return array<string, mixed>
     */
    protected function quotePayload(Request $request, array $resolved, string $address, ?string $code = null): array
    {
        [$company, $reseller, $setting] = $this->store($request);
        $lines = $resolved['lines'];
        $coupon = $problem = null;

        try {
            $coupon = $lines->isEmpty() ? null : $this->coupons->quote($company, (int) $reseller->getKey(), $code, $lines);
        } catch (ValidationException $exception) {
            $problem = $exception->validator->errors()->first();
        }

        $area = $address === '' ? null : $this->areas->resolve($address, $setting);
        $totals = $area && $lines->isNotEmpty() ? $this->checkout->totals($lines, $address, $setting, $coupon['amount'] ?? 0.0) : null;
        $advance = $setting->new_customer_delivery_advance_enabled && $this->checkout->onlinePaymentAvailable($setting)
            && $this->checkout->advanceApplies($setting, (int) $reseller->getKey());

        return [
            'lines' => $lines->map(fn (array $line): array => [
                'slug' => $line['product']->slug,
                'variant_id' => $line['variant']?->getKey(),
                'quantity' => (int) $line['quantity'],
                'price' => (float) $line['unit_price'],
                'subtotal' => round((float) $line['subtotal'], 2),
            ])->values()->all(),
            'issues' => $resolved['issues'],
            'area' => $area,
            'subtotal' => round((float) $lines->sum('subtotal'), 2),
            'coupon' => $coupon ? ['code' => $coupon['coupon']->code, 'discount' => $coupon['amount']] : null,
            'coupon_problem' => $problem,
            'vat' => round($lines->isEmpty() ? 0.0 : $setting->vatAmountForItems($lines), 2),
            'delivery' => $totals ? (float) $totals['quote']['fee'] : null,
            'total' => $totals ? round($totals['total'], 2) : null,
            // The company's own words to a customer who may have to pay something first; left out if they name it.
            'advance_note' => $advance && ! str_contains(mb_strtolower($setting->customerAdvanceMessage()), mb_strtolower($company->name))
                ? $setting->customerAdvanceMessage() : null,
            'methods' => $this->checkout->activePaymentMethods($setting)->map(fn (StorefrontPaymentMethod $method): array => [
                'value' => $method->paymentValue(),
                'type' => $method->type,
                'name' => $method->name,
                'number' => $method->type === StorefrontPaymentMethod::TYPE_MANUAL ? $method->account_number : null,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.StorefrontApiCartResolver::MAX_LINES],
            'items.*.slug' => ['required', 'string', 'max:191'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.variant_id' => ['nullable', 'integer'],
        ];
    }

    /** The gateway may send the customer back to this store only, never to an address of the caller's choosing. */
    protected function storeUrl(string $url, Customer $reseller, string $field): string
    {
        $parts = parse_url($url) ?: [];
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $local = app()->environment(['local', 'testing']) && $scheme === 'http' && $host === $reseller->storx_label.'.localhost';

        // The store's StorX address, or its own verified domain while the company allows those.
        $ours = in_array($host, array_filter([StorxStoreAddress::host($reseller->storx_label), ResellerOwnDomain::liveFor($reseller)]), true);

        if (! $local && ! ($scheme === 'https' && $ours && ! isset($parts['port']) && ! isset($parts['user']))) {
            throw ValidationException::withMessages([$field => __('The URL must be https and on this store\'s own StorX address.')]);
        }

        return $url;
    }

    /** @return array{0: Company, 1: Customer, 2: StorefrontSetting} */
    protected function store(Request $request): array
    {
        $company = $this->context->company();

        return [$company, $request->attributes->get('store_reseller'), $company->storefrontSetting];
    }

    /** @param  array<string, mixed>  $extra */
    protected function error(string $code, int $status, array $extra = []): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $code] + $extra, $status);
    }
}
