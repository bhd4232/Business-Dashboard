<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Crm\FormCaptureService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What a visitor typed into a website form that they have not sent (Noor Solar move: the website's "form capture").
 * The website's server sends it while the form is open; see FormCaptureService for what is kept and for how long.
 *
 * It answers 204 whether the row was kept or ignored (a bot's trap field, a form the site does not have, nothing to
 * ring back, a row already handled): the visitor's browser never sees a reason, and a bot learns nothing.
 */
class StorefrontFormCaptureController extends Controller
{
    public function store(Request $request, FormCaptureService $captures): Response
    {
        $request->validate([
            'capture_key' => ['nullable', 'string', 'max:64'],
            'form_id' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'string', 'max:250'],
            'name' => ['nullable', 'string', 'max:200'],
            'location' => ['nullable', 'string', 'max:250'],
            'product_slug' => ['nullable', 'string', 'max:255'],
            'product_name' => ['nullable', 'string', 'max:250'],
            'page_path' => ['nullable', 'string', 'max:250'],
            'locale' => ['nullable', 'string', 'max:10'],
            'utm_source' => ['nullable', 'string', 'max:200'],
            'utm_medium' => ['nullable', 'string', 'max:200'],
            'utm_campaign' => ['nullable', 'string', 'max:200'],
            'client_ip' => ['nullable', 'string', 'max:64'],
            'client_user_agent' => ['nullable', 'string', 'max:500'],
        ]);

        $captures->capture(
            $request->all(),
            $request->input('client_user_agent') ?: $request->userAgent(),
            $request->input('client_ip') ?: $request->ip(),
        );

        return response()->noContent();
    }
}
