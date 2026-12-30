<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Filament\Reseller\Pages\FraudChecker;
use App\Services\ExternalCourierFraudService;
use App\Support\FraudCheckReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A phone number's delivery history at the store's couriers, as on the portal's Fraud Checker: only what the couriers
 * say, never the store's own customer records or blacklist, and no way around the 24 hour cache.
 */
class FraudCheckController extends ResellerApiController
{
    /** Every new number is a look-up on the store's courier accounts. */
    private const PER_MINUTE = 20;

    public function __invoke(Request $request, ExternalCourierFraudService $couriers): JsonResponse
    {
        $data = $request->validate(
            ['phone' => ['required', 'string', 'regex:'.FraudChecker::PHONE_PATTERN]],
            ['phone.regex' => __('Enter a valid Bangladeshi mobile number, e.g. 01712345678.')],
        );
        $reseller = $this->reseller($request);
        $companyId = (int) $reseller->company_id;
        $phone = $couriers->normalizePhone($data['phone']);
        $result = $couriers->cachedByPhone($phone, $companyId);

        if ($result === null) {
            $limit = 'reseller-api:fraud:'.$reseller->getKey();

            if (RateLimiter::tooManyAttempts($limit, self::PER_MINUTE)) {
                return $this->fail('too_many_attempts', 429, ['retry_after' => RateLimiter::availableIn($limit)]);
            }

            RateLimiter::hit($limit);
            $result = $couriers->checkByPhone($phone, $companyId);
        }

        $report = new FraudCheckReport($result, $phone, $companyId);
        $summary = $report->summary();
        $threshold = $report->threshold();

        return response()->json(['data' => [
            'phone' => $phone,
            'verdict' => $report->verdict()['key'],
            'threshold' => $threshold,
            'ratio' => $summary['ratio'],
            'total' => $summary['total'],
            'delivered' => $summary['success'],
            'cancelled' => $summary['cancel'],
            'reports' => $summary['reports'],
            'couriers' => array_values(array_map(fn (array $card): array => [
                'name' => $card['label'],
                'answered' => $card['stats'] !== null,
                'total' => (int) ($card['stats']['total'] ?? 0),
                'delivered' => (int) ($card['stats']['success'] ?? 0),
                'cancelled' => (int) ($card['stats']['cancel'] ?? 0),
                'ratio' => $card['ratio'],
                'risky' => $card['ratio'] !== null && $card['ratio'] < $threshold,
            ], $report->courierCards(onlyConfigured: true))),
        ]]);
    }
}
