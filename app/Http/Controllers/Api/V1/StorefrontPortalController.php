<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontSetting;
use App\Services\PortalRequestEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * The website's guest-post / backlink portal (Tasneem move, step 2a; the Tasneem Knit website's `/guest-post`):
 *
 * - `GET /portal`: whether it takes requests, the site's own domain rating (the least a backlink-exchange partner
 *   needs), the niches it accepts and the contacts, all from the Next.js site row (Storefront Settings → Website
 *   Content → Guest-post portal);
 * - `POST /portal/requests`: a visitor's request. A filled spam-trap field (`website` or `website2`) answers as if
 *   saved and saves nothing; a closed portal answers `422 portal_closed`; a backlink exchange needs the sender's domain
 *   rating at least the site's own (`422 domain_rating_too_low`). Counted per visitor (`client_ip`), 5 in 15 minutes.
 *   Staff are mailed at the portal's contact e-mail.
 */
class StorefrontPortalController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var StorefrontSetting $setting */
        $setting = $request->attributes->get('storefront_setting');

        return response()->json(['data' => [
            'open' => (bool) $setting->portal_is_open,
            'domain_rating' => $setting->portal_domain_rating,
            'domain_rating_checked_at' => $setting->portal_dr_checked_at?->toDateString(),
            // A backlink exchange needs the partner's domain rating at least this (null = no minimum).
            'min_partner_domain_rating' => $setting->portal_domain_rating,
            'services' => array_keys(StorefrontPortalRequest::SERVICES),
            'niches' => $this->niches($setting),
            'contact' => [
                'phone' => $this->text($setting->portal_contact_phone),
                'whatsapp' => $this->text($setting->portal_contact_whatsapp),
                'email' => $this->text($setting->portal_contact_email),
            ],
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var StorefrontSetting $setting */
        $setting = $request->attributes->get('storefront_setting');

        // The spam trap: a person never fills these hidden fields. Answer as if it worked so a bot does not retry.
        if (filled($request->input('website')) || filled($request->input('website2'))) {
            return response()->json(['data' => ['received' => true, 'status' => StorefrontPortalRequest::STATUS_NEW]], 201);
        }

        if (! $setting->portal_is_open) {
            return response()->json(['ok' => false, 'error' => 'portal_closed'], 422);
        }

        // A site address typed without http(s):// is read as https.
        foreach (['site_url', 'target_url'] as $field) {
            $value = trim((string) $request->input($field));

            if ($value !== '' && preg_match('#^https?://#i', $value) !== 1) {
                $request->merge([$field => 'https://'.$value]);
            }
        }

        $data = $request->validate([
            'service' => ['required', 'string', Rule::in(array_keys(StorefrontPortalRequest::SERVICES))],
            'name' => ['required', 'string', 'max:100', 'not_regex:/[<>]/'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'max:40'],
            'site_url' => ['required', 'url:http,https', 'max:500'],
            'site_dr' => ['nullable', 'integer', 'min:0', 'max:100', Rule::requiredIf(fn (): bool => $request->input('service') === StorefrontPortalRequest::SERVICE_BACKLINK_EXCHANGE)],
            'niche' => ['nullable', 'string', 'max:120'],
            'target_url' => ['nullable', 'url:http,https', 'max:500'],
            'anchor_text' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $minimum = $setting->portal_domain_rating;

        if ($data['service'] === StorefrontPortalRequest::SERVICE_BACKLINK_EXCHANGE && $minimum !== null && (int) $data['site_dr'] < (int) $minimum) {
            return response()->json(['ok' => false, 'error' => 'domain_rating_too_low', 'min_domain_rating' => (int) $minimum], 422);
        }

        $portalRequest = StorefrontPortalRequest::query()->create([
            'service' => $data['service'],
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'phone' => trim($data['phone']),
            'site_url' => $data['site_url'],
            'site_dr' => $data['site_dr'] ?? null,
            'niche' => $this->text($data['niche'] ?? null),
            'target_url' => $this->text($data['target_url'] ?? null),
            'anchor_text' => $this->text($data['anchor_text'] ?? null),
            'message' => trim($data['message']),
            'ip_hash' => hash('sha256', (string) ($request->input('client_ip') ?: $request->ip())),
        ]);

        // A mail problem never loses the request.
        try {
            app(PortalRequestEmailService::class)->dispatchFor($portalRequest);
        } catch (\Throwable $exception) {
            Log::warning('Guest-post portal e-mail could not be queued.', ['request_id' => $portalRequest->getKey(), 'error' => $exception->getMessage()]);
        }

        return response()->json(['data' => [
            'received' => true,
            'id' => $portalRequest->getKey(),
            'status' => $portalRequest->status,
        ]], 201);
    }

    /** @return list<string> */
    protected function niches(StorefrontSetting $setting): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string) $setting->portal_niches)),
            fn (string $niche): bool => $niche !== '',
        ));
    }

    protected function text(?string $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
