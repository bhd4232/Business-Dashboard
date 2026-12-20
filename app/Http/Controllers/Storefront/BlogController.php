<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\StorefrontBlogPost;
use App\Support\CompanyMedia;
use App\Support\StorefrontSeo;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One blog article on the Market Hub company site (owner decisions 2026-12-20: the home page's blog panel opens the
 * article in the same site). The articles are the company's blog posts (Site → Website content → Blog), the same ones
 * the Next.js site lists; only published ones open. Never inside a reseller's store (the company's blog is not theirs).
 */
class BlogController extends Controller
{
    public function show(Request $request, string $slug): View
    {
        $company = $request->attributes->get('storefront_company');

        abort_unless($company instanceof Company && $company->storefrontSetting?->is_published, 404);
        abort_if($request->attributes->has('storefront_reseller'), 404);
        abort_unless($company->storefrontSetting->storefrontTheme() === StorefrontThemeRegistry::MARKET_HUB, 404);

        $post = StorefrontBlogPost::query()->where('is_published', true)->where('slug', $slug)->firstOrFail();

        StorefrontSeo::current()->page(
            $post->translated('meta_title') ?: $post->translated('title'),
            $post->translated('meta_description') ?: $post->translated('excerpt'),
            CompanyMedia::publicUrl($post->cover_image, $company),
        )->type('article');

        return StorefrontThemeRegistry::page('blog.show', [
            'company' => $company,
            'setting' => $company->storefrontSetting,
            'post' => $post,
        ]);
    }
}
