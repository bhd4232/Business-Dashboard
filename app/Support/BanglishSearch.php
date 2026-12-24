<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 2: Banglish / Bengali smart search for product names.
 *
 * Customers type the way they speak — "pakha", "পাখা", "ghori", "bati" —
 * while product names are in English ("Mini Fan", "Wall Clock"). This
 * expands a search term into its synonym group (Banglish, Bengali script
 * and English spellings of the same everyday word) so a name/SKU LIKE
 * search matches any of them. It only widens the term list; the caller's
 * own scoping (company, reseller picks) is untouched.
 */
class BanglishSearch
{
    /** Synonym groups: every word in a group searches for the whole group. */
    protected const GROUPS = [
        ['fan', 'pakha', 'পাখা'],
        ['light', 'bati', 'বাতি', 'lamp', 'bulb'],
        ['charger', 'চার্জার'],
        ['cable', 'ক্যাবল', 'cord', 'tar', 'তার'],
        ['earphone', 'headphone', 'headset', 'airbuds', 'earbuds', 'কানে'],
        ['watch', 'ghori', 'ঘড়ি', 'ঘড়ি'],
        ['bag', 'ব্যাগ'],
        ['bottle', 'botol', 'বোতল'],
        ['toy', 'khelna', 'খেলনা'],
        ['kitchen', 'ranna', 'রান্না', 'rannaghor'],
        ['solar', 'সোলার', 'sour', 'সৌর'],
        ['battery', 'ব্যাটারি'],
        ['speaker', 'স্পিকার'],
        ['mobile', 'phone', 'মোবাইল', 'ফোন'],
        ['cover', 'কভার', 'case'],
        ['glass', 'কাচ', 'কাঁচ'],
        ['gift', 'upohar', 'উপহার'],
        ['winter', 'shit', 'শীত', 'sheet'],
        ['earmuff', 'kan', 'কান'],
        ['quran', 'কোরআন', 'কুরআন'],
        ['necklace', 'mala', 'মালা', 'har', 'হার'],
        ['rose', 'golap', 'গোলাপ'],
        ['lipstick', 'লিপস্টিক'],
        ['cream', 'ক্রিম'],
        ['oil', 'tel', 'তেল'],
        ['soap', 'saban', 'সাবান'],
        ['shampoo', 'শ্যাম্পু'],
        ['perfume', 'ator', 'আতর', 'sugondhi'],
        ['knife', 'churi', 'ছুরি', 'chaku', 'চাকু'],
        ['plate', 'thala', 'থালা'],
        ['cup', 'kap', 'কাপ', 'mug'],
        ['chair', 'cheyar', 'চেয়ার', 'চেয়ার'],
        ['table', 'tebil', 'টেবিল'],
        ['bed', 'bichana', 'বিছানা', 'khat', 'খাট'],
        ['pillow', 'balish', 'বালিশ'],
        ['blanket', 'kombol', 'কম্বল', 'lep', 'লেপ'],
        ['umbrella', 'chata', 'ছাতা'],
        ['shoe', 'juta', 'জুতা', 'sandal', 'sendel'],
        ['shirt', 'jama', 'জামা'],
        ['pant', 'প্যান্ট', 'trouser'],
        ['saree', 'shari', 'শাড়ি', 'শাড়ি'],
        ['baby', 'babu', 'বাবু', 'baccha', 'বাচ্চা', 'shishu', 'শিশু'],
        ['water', 'pani', 'পানি'],
        ['hot', 'gorom', 'গরম'],
        ['cold', 'thanda', 'ঠান্ডা'],
        ['mini', 'choto', 'ছোট'],
        ['big', 'boro', 'বড়', 'বড়'],
        ['electric', 'boidyutik', 'বৈদ্যুতিক'],
        ['rechargeable', 'charge'],
        ['portable', 'bohonjoggo'],
        ['bluetooth', 'ব্লুটুথ'],
        ['wireless', 'তারছাড়া'],
        ['camera', 'ক্যামেরা'],
        ['mirror', 'ayna', 'আয়না', 'আয়না'],
        ['comb', 'chiruni', 'চিরুনি'],
        ['towel', 'gamcha', 'গামছা', 'toale'],
        ['box', 'baksho', 'বাক্স'],
        ['stand', 'holder'],
        ['scale', 'ojon', 'ওজন', 'map'],
        ['trimmer', 'চুল'],
        ['hair', 'chul', 'চুল'],
        ['skin', 'tok', 'ত্বক'],
        ['face', 'mukh', 'মুখ'],
        ['hand', 'hat', 'হাত'],
        ['foot', 'pa', 'পা'],
        ['neck', 'gola', 'গলা'],
        ['massager', 'ম্যাসাজার'],
        ['heater', 'hitir'],
        ['cooker', 'kukar'],
        ['blender', 'ব্লেন্ডার'],
        ['iron', 'istri', 'ইস্ত্রি'],
        ['vacuum', 'ভ্যাকুয়াম'],
        ['mop', 'মপ'],
        ['broom', 'jharu', 'ঝাড়ু', 'ঝাড়ু'],
        ['dustbin', 'moyla', 'ময়লা'],
        ['lock', 'tala', 'তালা'],
        ['key', 'chabi', 'চাবি'],
        ['cycle', 'সাইকেল'],
        ['helmet', 'হেলমেট'],
        ['gloves', 'dastana', 'দস্তানা'],
        ['socks', 'moja', 'মোজা'],
        ['cap', 'tupi', 'টুপি'],
        ['sunglass', 'choshma', 'চশমা'],
        ['wallet', 'manibag', 'মানিব্যাগ'],
        ['belt', 'বেল্ট'],
        ['ring', 'angti', 'আংটি'],
        ['earring', 'dul', 'দুল'],
        ['bangle', 'churi', 'চুড়ি'],
        ['flower', 'ful', 'ফুল'],
        ['heart', 'hridoy', 'হৃদয়'],
        ['love', 'bhalobasha', 'ভালোবাসা'],
        ['pearl', 'mukta', 'মুক্তা'],
        ['gold', 'shona', 'সোনা', 'স্বর্ণ'],
        ['silver', 'rupa', 'রূপা'],
        ['wood', 'kath', 'কাঠ'],
        ['plastic', 'প্লাস্টিক'],
        ['steel', 'স্টিল'],
        ['leather', 'chamra', 'চামড়া'],
    ];

    /**
     * The search terms to match: the typed term itself, each typed word,
     * and every synonym of any typed word that is in a group.
     *
     * @return list<string>
     */
    public static function terms(string $search): array
    {
        $search = trim(mb_strtolower($search));

        if ($search === '') {
            return [];
        }

        $words = array_values(array_filter(preg_split('/\s+/u', $search) ?: []));
        $terms = [$search, ...$words];

        foreach (self::GROUPS as $group) {
            if (array_intersect($words, $group) !== []) {
                $terms = [...$terms, ...$group];
            }
        }

        return array_values(array_unique($terms));
    }

    /**
     * Add a name/SKU LIKE match for every expanded term, inside one
     * grouped where so the caller's other filters still apply.
     */
    public static function apply(Builder $query, string $search, array $columns = ['name', 'sku']): Builder
    {
        $terms = self::terms($search);

        if ($terms === []) {
            return $query;
        }

        return $query->where(function (Builder $group) use ($terms, $columns): void {
            foreach ($terms as $term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

                foreach ($columns as $column) {
                    $group->orWhere($column, 'like', $like);
                }
            }
        });
    }
}
