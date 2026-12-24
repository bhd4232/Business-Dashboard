<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StorefrontCustomerToken;
use App\Services\LoginGate;
use App\Support\CompanyMedia;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** What the reseller panel API controllers share. See docs/api/reseller-api.md. */
abstract class ResellerApiController extends Controller
{
    protected function reseller(Request $request): Customer
    {
        return $request->attributes->get('reseller');
    }

    protected function isStaff(Request $request): bool
    {
        return (bool) $request->attributes->get('reseller_is_staff');
    }

    protected function fail(string $error, int $status, array $extra = []): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $error] + $extra, $status);
    }

    /** A new login for the panel, and the token that later tells this device from a stranger's. */
    protected function signedIn(Request $request, Customer $customer, bool $remember): JsonResponse
    {
        [$row, $token] = StorefrontCustomerToken::issue(
            $customer,
            $remember,
            is_string($request->input('client_user_agent')) ? $request->input('client_user_agent') : null,
        );
        $gate = app(LoginGate::class);

        return response()->json(['data' => [
            'token' => $token,
            'expires_at' => $row->expires_at->toIso8601String(),
            'device_token' => $gate->enabled() ? $gate->issueDeviceToken(LoginGate::SURFACE_CUSTOMER, (int) $customer->company_id, $customer) : null,
        ]]);
    }

    protected function photo(?Product $product, ?array $variantImages = null): ?string
    {
        if (! $product) {
            return null;
        }

        return CompanyMedia::filamentPublicUrl(Arr::first($variantImages ?? []) ?: $product->image ?: Arr::first($product->gallery_images ?? []), $product);
    }

    /**
     * Runs $work once per Idempotency-Key: the same key again (a double tap, or a retry after a lost answer)
     * gets the first answer and nothing is made twice. The key is required, and belongs to one reseller
     * (or to $owner, before anyone is signed in). A failed try keeps nothing, so the form can be corrected and sent again with the same key.
     *
     * @param  Closure(): array<string, mixed>  $work
     */
    protected function once(Request $request, string $what, Closure $work, ?string $owner = null): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        if (! preg_match('/^[A-Za-z0-9-]{16,64}$/', $key)) {
            return response()->json(['ok' => false, 'error' => 'idempotency_key_required'], 422);
        }

        $name = 'reseller-api:'.$what.':'.($owner ?? $this->reseller($request)->getKey()).':'.sha1($key);

        return Cache::lock($name.':lock', 30)->block(15, function () use ($name, $work): JsonResponse {
            if ($done = Cache::get($name)) {
                return response()->json(['data' => $done]);
            }

            $answer = $work();
            Cache::put($name, $answer, now()->addDay());

            return response()->json(['data' => $answer], 201);
        });
    }

    /** The services key their errors to the old portal's form ("data.items.0.price"); the API drops the "data.". */
    protected function apiErrors(Closure $work): mixed
    {
        try {
            return $work();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field): array => [preg_replace('/^data\./', '', $field) => $messages])
                ->all());
        }
    }
}
