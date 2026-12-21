<?php

namespace Tests\Feature;

use App\Services\ExternalCourierFraudService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Phase 1 fraud score: the order list reads the cache only — a miss
 * returns null and never calls a courier.
 */
class ResellerPhase1FraudScoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_cached_by_phone_is_cache_only(): void
    {
        $service = app(ExternalCourierFraudService::class);

        $this->assertNull($service->cachedByPhone('01712345678', 1));
        $this->assertNull($service->cachedByPhone('', 1));

        Cache::put('external-courier-fraud:1:01712345678', [
            'steadfast' => ['success' => 8, 'cancel' => 2, 'total' => 10],
            'overall_success_ratio' => 80.0,
        ], now()->addHours(24));

        // +880 form normalizes to the same cache key.
        $cached = $service->cachedByPhone('+8801712345678', 1);
        $this->assertSame(80.0, $cached['overall_success_ratio']);

        // Another company never sees this company's cached result.
        $this->assertNull($service->cachedByPhone('01712345678', 2));
    }
}
