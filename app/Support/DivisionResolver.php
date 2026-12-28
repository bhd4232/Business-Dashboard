<?php

namespace App\Support;

use App\Services\StorefrontDeliveryAreaResolver;

/**
 * Which division and district a free-text address (Bangla or English) belongs to.
 *
 * Orders have no district column, so the Sales report reads the address the parcel went to.
 * A district written in the address wins; a well-known Dhaka neighbourhood or suburb comes second;
 * a delivery zone of "inside" means Dhaka. Anything else stays unknown, never a guess.
 */
final class DivisionResolver
{
    /** Words that turn a place name before them into the name of a road. */
    private const ROAD_WORDS = ['road', 'rd', 'highway', 'sarak', 'রোড', 'সড়ক', 'মহাসড়ক', 'হাইওয়ে'];

    /** Bangla endings a place name takes ("ঢাকার", "ঢাকায়", "চট্টগ্রামে"), written with the split য়. */
    private const SUFFIXES = "(?:ের|এর|র|\u{09AF}\u{09BC}ে|\u{09AF}\u{09BC}|তে|ে)?";

    /** Divisions that are also district names: written last, they usually name the division, not the district. */
    private const DIVISION_CENTRES = ['Dhaka', 'Chattogram', 'Rajshahi', 'Khulna', 'Barishal', 'Sylhet', 'Rangpur', 'Mymensingh'];

    /** Dhaka suburbs and the district each one is in. */
    private const SUBURB_DISTRICTS = [
        'Savar' => 'Dhaka',
        'Ashulia' => 'Dhaka',
        'Dhamrai' => 'Dhaka',
        'Keraniganj' => 'Dhaka',
        'Demra' => 'Dhaka',
        'Tongi' => 'Gazipur',
        'Gazipur City' => 'Gazipur',
        'Kaliakair' => 'Gazipur',
        'Sreepur' => 'Gazipur',
        'Narayanganj City' => 'Narayanganj',
        'Rupganj' => 'Narayanganj',
        'Munshiganj Sadar' => 'Munshiganj',
        'Narsingdi Sadar' => 'Narsingdi',
        'Manikganj Sadar' => 'Manikganj',
    ];

    /** @var array<string, string>|null needle (normalised) => district */
    private static ?array $districtNeedles = null;

    /** @var array<string, string>|null needle (normalised) => district */
    private static ?array $areaNeedles = null;

    /** @return array{division: ?string, district: ?string} */
    public function resolve(?string $address, ?string $shippingZone = null): array
    {
        $text = self::normalise((string) $address);
        $district = $text === '' ? null : ($this->namedDistrict($text) ?? $this->namedArea($text));

        if ($district === null && $shippingZone === 'inside') {
            $district = 'Dhaka';
        }

        return [
            'division' => $district === null ? null : self::divisionOf($district),
            'district' => $district,
        ];
    }

    public static function divisionOf(string $district): ?string
    {
        foreach (BangladeshDistricts::BY_DIVISION as $division => $districts) {
            if (in_array($district, $districts, true)) {
                return $division;
            }
        }

        return null;
    }

    private function namedDistrict(string $text): ?string
    {
        $found = $this->matches($text, self::districtNeedles());

        if ($found === []) {
            return null;
        }

        $last = array_pop($found);

        // "..., Gazipur, Dhaka": the trailing "Dhaka" names the division, the earlier word the district.
        if (in_array($last, self::DIVISION_CENTRES, true)) {
            foreach (array_reverse($found) as $earlier) {
                if ($earlier !== $last && self::divisionOf($earlier) === self::divisionOf($last)) {
                    return $earlier;
                }
            }
        }

        return $last;
    }

    private function namedArea(string $text): ?string
    {
        $found = $this->matches($text, self::areaNeedles());

        return $found === [] ? null : end($found);
    }

    /**
     * The districts whose names occur in $text as whole words, in the order they are written. A name
     * followed by "Road" / "Highway" names a road, not a place.
     *
     * @param  array<string, string>  $needles
     * @return list<string>
     */
    private function matches(string $text, array $needles): array
    {
        $hits = [];
        $roads = implode('|', array_map(fn (string $word): string => preg_quote(self::normalise($word), '/'), self::ROAD_WORDS));

        foreach ($needles as $needle => $district) {
            $pattern = '/(?<![\p{L}\p{M}\p{N}])'.preg_quote($needle, '/').self::SUFFIXES.'(?![\p{L}\p{M}\p{N}])(?!\s*(?:'.$roads.')(?![\p{L}\p{M}\p{N}]))/u';

            if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as [, $offset]) {
                    $hits[] = [$offset, $district];
                }
            }
        }

        usort($hits, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($hits, 1);
    }

    /** @return array<string, string> */
    private static function districtNeedles(): array
    {
        if (self::$districtNeedles !== null) {
            return self::$districtNeedles;
        }

        $needles = [];

        foreach (BangladeshDistricts::BY_DIVISION as $districts) {
            foreach ($districts as $district) {
                foreach ([$district, ...BangladeshDistricts::aliasesFor($district)] as $spelling) {
                    $needles[self::normalise($spelling)] = $district;
                }
            }
        }

        return self::$districtNeedles = $needles;
    }

    /** @return array<string, string> */
    private static function areaNeedles(): array
    {
        if (self::$areaNeedles !== null) {
            return self::$areaNeedles;
        }

        $needles = [];

        foreach (StorefrontDeliveryAreaResolver::DEFAULT_INSIDE_DHAKA_KEYWORDS as $keyword) {
            $needles[self::normalise($keyword)] = 'Dhaka';
        }

        foreach (self::SUBURB_DISTRICTS as $area => $district) {
            foreach ([$area, ...BangladeshDistricts::aliasesFor($area)] as $spelling) {
                $needles[self::normalise($spelling)] = $district;
            }
        }

        return self::$areaNeedles = $needles;
    }

    /**
     * Lower case, one spacing, no punctuation, one way of writing ড় ঢ় য় (precomposed letters split), and the
     * spellings people mix up read as one: ী/ি, ূ/ু, ণ/ন.
     */
    private static function normalise(string $text): string
    {
        $text = str_replace(["\u{09DC}", "\u{09DD}", "\u{09DF}"], ["\u{09A1}\u{09BC}", "\u{09A2}\u{09BC}", "\u{09AF}\u{09BC}"], $text);
        $text = str_replace(['ী', 'ূ', 'ণ'], ['ি', 'ু', 'ন'], $text);
        $text = mb_strtolower($text);
        $text = str_replace(["'", '’'], '', $text);
        $text = (string) preg_replace('/[\p{P}\p{S}।]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
