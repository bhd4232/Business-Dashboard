<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupplierImportToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Exchanges the short pairing code shown in the ERP for the extension's long token. */
class SupplierImportPairController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);

        $key = 'supplier-import-pair:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['message' => 'Too many pairing attempts. Wait a minute and try again.'], 429);
        }

        RateLimiter::hit($key, 60);

        $pair = SupplierImportToken::exchangeCode($data['code'], $data['label'] ?? $request->userAgent());

        if (! $pair) {
            return response()->json(['message' => 'This pairing code is wrong, used or expired.'], 422);
        }

        return response()->json([
            'data' => [
                'token' => $pair['plain'],
                'company' => $pair['token']->company?->name,
                'paired_at' => $pair['token']->paired_at?->toIso8601String(),
            ],
        ]);
    }
}
