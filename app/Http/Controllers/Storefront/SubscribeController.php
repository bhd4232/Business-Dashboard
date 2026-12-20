<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\StorefrontBlogSubscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Market Hub subscribe band above the footer (owner decisions 2026-12-20, docs/storefront-redesign/DESIGN.md §0):
 * the address joins the company's subscriber list (Site → Website content → Blog subscribers), the same list the
 * Next.js site's subscribe form fills. Company site only: a reseller's store never collects addresses for the company.
 */
class SubscribeController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        abort_if($request->attributes->has('storefront_reseller'), 404);

        $data = $request->validateWithBag('subscribe', [
            'email' => ['required', 'email', 'max:190'],
        ]);

        $already = StorefrontBlogSubscriber::subscribe($data['email'], app()->getLocale() === 'bn' ? 'bn' : 'en');

        return back()->with('storefront_status', $already
            ? __('This e-mail address is already subscribed.')
            : __('Thank you. You are subscribed.'));
    }
}
