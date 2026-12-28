<?php

namespace Tests\Unit;

use App\Support\ResellerBuyingRate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The team price, worked out by hand: rounded half up once per piece, and always company + leader = member, to the paisa. */
class ResellerBuyingRateTest extends TestCase
{
    #[DataProvider('prices')]
    public function test_the_team_price_and_the_leaders_share(float $company, float $percent, float $member, float $share): void
    {
        $rate = new ResellerBuyingRate(0, $percent);

        $this->assertSame($member, $rate->price($company));
        $this->assertSame($share, $rate->share($company));
    }

    public static function prices(): array
    {
        return [
            'the owner\'s example' => [200.0, 10, 220.0, 20.0],
            'rounds down' => [333.33, 10, 366.66, 33.33],
            'rounds half up' => [0.05, 10, 0.06, 0.01],
            'too small to share' => [0.01, 10, 0.01, 0.0],
            'seven and a half percent' => [1234.55, 7.5, 1327.14, 92.59],
            'twelve and a half percent' => [99.99, 12.5, 112.49, 12.5],
            'a large price' => [99999.99, 10, 109999.99, 10000.0],
            'no share' => [450.0, 0, 450.0, 0.0],
        ];
    }

    public function test_member_pays_exactly_company_plus_leader_for_every_price_rate_and_quantity(): void
    {
        foreach ([0, 2.5, 7.5, 10, 12.5, 33.33, 100] as $percent) {
            $rate = new ResellerBuyingRate(0, $percent);

            for ($paisa = 1; $paisa < 400_000; $paisa += 97) {
                $company = $paisa / 100;

                foreach ([1, 7, 100] as $quantity) {
                    $this->assertSame(
                        (int) round($rate->price($company) * 100) * $quantity,
                        $paisa * $quantity + (int) round($rate->share($company) * 100) * $quantity,
                        "{$company} at {$percent}% x {$quantity}",
                    );
                }
            }
        }
    }
}
