<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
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

    protected function photo(?Product $product, ?array $variantImages = null): ?string
    {
        if (! $product) {
            return null;
        }

        return CompanyMedia::filamentPublicUrl(Arr::first($variantImages ?? []) ?: $product->image ?: Arr::first($product->gallery_images ?? []), $product);
    }

    /**
     * Runs $work once per Idempotency-Key: the same key again (a double tap, or a retry after a lost answer)
     * gets the first answer and nothing is made twice. The key is required, and belongs to one reseller. A
     * failed try keeps nothing, so the form can be corrected and sent again with the same key.
     *
     * @param  Closure(): array<string, mixed>  $work
     */
    protected function once(Request $request, string $what, Closure $work): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        if (! preg_match('/^[A-Za-z0-9-]{16,64}$/', $key)) {
            return response()->json(['ok' => false, 'error' => 'idempotency_key_required'], 422);
        }

        $name = 'reseller-api:'.$what.':'.$this->reseller($request)->getKey().':'.sha1($key);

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
