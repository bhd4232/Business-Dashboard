<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Customer;
use App\Support\StorefrontApi\Media;
use Illuminate\Support\Str;

/**
 * The pictures at the top of a reseller's StorX store (owner 2026-12-31): at most MAX, in the reseller's order, each
 * with where a tap goes: all products (null) or one category ("category:<slug>").
 *
 * Kept in customers.reseller_hero_slides as [{id, image, link}]. A reseller who has only the older single banner
 * (reseller_banner_image) sees it as the one slide "banner"; the first change to the list stores it as a real slide,
 * and removing that slide also empties the banner column, so it does not come back. Any other change to the list leaves
 * the column alone: the old portal and the Blade store still show it.
 */
class ResellerHeroSlides
{
    public const MAX = 5;

    public const BANNER_ID = 'banner';

    /** "category:" and a category slug (letters of any script, digits, dashes, underscores). */
    public const LINK = '/^category:[\p{L}\p{N}][\p{L}\p{N}_-]{0,190}$/u';

    /** @return list<array{id: string, image: string, link: ?string}> */
    public static function of(Customer $reseller): array
    {
        $saved = collect(is_array($reseller->reseller_hero_slides) ? $reseller->reseller_hero_slides : [])
            ->filter(fn (mixed $slide): bool => is_array($slide) && filled($slide['id'] ?? null) && filled($slide['image'] ?? null))
            ->map(fn (array $slide): array => ['id' => (string) $slide['id'], 'image' => (string) $slide['image'], 'link' => self::link($slide['link'] ?? null)])
            ->take(self::MAX)->values()->all();

        if ($saved === [] && filled($reseller->reseller_banner_image)) {
            return [['id' => self::BANNER_ID, 'image' => (string) $reseller->reseller_banner_image, 'link' => null]];
        }

        return $saved;
    }

    /** A link of the right shape, or null (all products). */
    public static function link(mixed $link): ?string
    {
        return is_string($link) && preg_match(self::LINK, $link) === 1 ? $link : null;
    }

    /** @param list<array{id: string, image: string, link: ?string}> $slides */
    public static function save(Customer $reseller, array $slides): void
    {
        $removed = collect(self::of($reseller))->firstWhere('id', self::BANNER_ID);
        $reseller->update(['reseller_hero_slides' => array_values($slides)]);

        // The older banner was the slide "banner": when the reseller removes that slide, it is gone. Only then, and only
        // while the column still holds that picture in the database, not in this possibly older copy: a banner saved on
        // the old portal's My Store page later, or in the same instant, stays.
        if ($removed !== null && ! collect($slides)->contains('id', self::BANNER_ID)) {
            $reseller->newQuery()->whereKey($reseller->getKey())->where('reseller_banner_image', $removed['image'])->update(['reseller_banner_image' => null]);
        }
    }

    /** @return array{id: string, image: string, link: null} */
    public static function make(string $path): array
    {
        return ['id' => Str::lower(Str::random(10)), 'image' => $path, 'link' => null];
    }

    /** For the reseller's panel: with ids, so a slide can be moved, linked or removed. @return list<array{id: string, image: ?string, link: ?string}> */
    public static function forPanel(Customer $reseller, Company $company): array
    {
        return array_map(fn (array $slide): array => ['id' => $slide['id'], 'image' => Media::url($slide['image'], $company), 'link' => $slide['link']], self::of($reseller));
    }

    /**
     * For the store's visitors: the picture and where it goes. A category the store no longer shows sends to all products.
     *
     * @param  list<string>  $categories  the slugs the store shows
     * @return list<array{image: string, link: ?string}>
     */
    public static function forStore(Customer $reseller, Company $company, array $categories): array
    {
        return collect(self::of($reseller))
            ->map(fn (array $slide): array => [
                'image' => Media::url($slide['image'], $company),
                'link' => $slide['link'] !== null && in_array(Str::after($slide['link'], 'category:'), $categories, true) ? $slide['link'] : null,
            ])
            ->filter(fn (array $slide): bool => filled($slide['image']))->values()->all();
    }
}
