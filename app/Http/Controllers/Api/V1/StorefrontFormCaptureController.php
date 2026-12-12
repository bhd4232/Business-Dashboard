<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FormLead;
use App\Services\CompanyContext;
use App\Services\Crm\FormLeadService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * `POST /api/v1/storefront/form-captures` (Noor Solar move, step 1b): the phone or e-mail a visitor typed into a form of
 * the website before sending it, forwarded by the Next.js server (the browser sends it with `navigator.sendBeacon`).
 *
 * The same rules as the website's own `/api/lead-capture`: only contact fields and the page context are taken (never a
 * password or the message text); a filled honeypot field `website`, a bad `capture_key`, an unknown `form_id` or neither
 * phone nor e-mail is ignored; one row per `capture_key` + `form_id` is kept up to date. The answer is always
 * 204 No Content (except for the key check and the rate limit), so the website never shows an error for it.
 * Rules: FormLeadService.
 */
class StorefrontFormCaptureController extends Controller
{
    public function __construct(
        protected CompanyContext $context,
        protected FormLeadService $formLeads,
    ) {}

    public function store(Request $request): Response
    {
        try {
            $this->capture($request);
        } catch (\Throwable $exception) {
            Log::warning('An unfinished website form could not be stored.', ['error' => $exception->getMessage()]);
        }

        return response()->noContent();
    }

    protected function capture(Request $request): void
    {
        // Honeypot: a real visitor's browser leaves it empty.
        if ($this->clip($request->input('website'), 10) !== null) {
            return;
        }

        $captureKey = $this->clip($request->input('capture_key'), 64);
        $formId = $this->clip($request->input('form_id'), 40);

        if ($captureKey === null || ! preg_match('/^[a-z0-9-]{8,64}$/i', $captureKey)) {
            return;
        }

        if ($formId === null || ! array_key_exists($formId, FormLead::FORMS)) {
            return;
        }

        $ip = $this->clip($request->input('client_ip'), 64) ?? (string) $request->ip();

        $this->formLeads->capture([
            'capture_key' => $captureKey,
            'form_id' => $formId,
            'phone' => $this->clip($request->input('phone'), 30),
            'email' => $this->clip($request->input('email'), 190),
            'name' => $this->clip($request->input('name'), 120),
            'location' => $this->clip($request->input('location'), 150),
            'product_slug' => $this->clip($request->input('product_slug'), 255),
            'product_name' => $this->clip($request->input('product_name'), 150),
            'page_path' => $this->clip($request->input('page_path'), 300),
            'locale' => $this->clip($request->input('locale'), 5),
            'utm_source' => $this->clip($request->input('utm_source'), 120),
            'utm_medium' => $this->clip($request->input('utm_medium'), 120),
            'utm_campaign' => $this->clip($request->input('utm_campaign'), 120),
            'user_agent' => $this->clip($request->input('user_agent'), 190),
            // The visitor's address is never kept, only a hash that tells repeat visits apart.
            'ip_hash' => substr(hash('sha256', $ip.'|form-capture|'.$this->context->id()), 0, 32),
        ]);
    }

    /** A trimmed string cut to $max characters; null for anything else or an empty string. */
    protected function clip(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
