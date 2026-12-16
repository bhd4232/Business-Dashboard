<?php

namespace App\Support\StorefrontApi;

use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Support\Locale\TranslatedText;

/**
 * The company-wide text, photos and links of the Next.js site (admin: Storefront Settings → Website Content), shaped
 * for `GET /site` → `content` and `contact`. Every text is picked in the visitor's language; a list item that has
 * no usable text or number is dropped, a photo slot with no picture is left out, and nothing is invented, so a
 * setting nobody filled in comes back empty and the website falls back to its own default.
 */
final class StorefrontWebsiteContent
{
    public const MAX_CONTACT_LINES = 8;

    public const MAX_PROCESS_STEPS = 8;

    public const MAX_OFFICES = 8;

    public const MAX_REGISTRATION_DETAILS = 20;

    public const MAX_CONTACT_EMAILS = 5;

    public function __construct(private readonly StorefrontSetting $setting, private readonly Company $company) {}

    /** @return array<string, mixed> */
    public function content(): array
    {
        $setting = $this->setting;

        return [
            'tagline' => $this->text($setting->translated('tagline')),
            'about' => [
                'headline' => $this->text($setting->translated('about_headline')),
                'body' => $this->text($setting->translated('about_body')),
            ],
            'process' => [
                'headline' => $this->text($setting->translated('process_headline')),
                'subheadline' => $this->text($setting->translated('process_subheadline')),
                'steps' => $this->processSteps(),
            ],
            'closing_cta' => [
                'headline' => $this->text($setting->translated('closing_cta_headline')),
                'subheadline' => $this->text($setting->translated('closing_cta_subheadline')),
            ],
            'photos' => $this->photos(),
            'google' => [
                'business_profile_url' => $this->text($setting->google_business_profile_url),
                'review_url' => $this->text($setting->google_review_url),
                'maps_url' => $this->text($setting->google_maps_url),
                'place_id' => $this->text($setting->google_place_id),
            ],
            // Tasneem move, step 2a: the company facts (Website Content → Company profile).
            'company' => $this->companyProfile(),
            // What the product page says about the warranty and who supports it (the same wording on every product).
            'warranty' => [
                'manufacturer' => $this->text($setting->translated('warranty_manufacturer_text')),
                'support' => $this->text($setting->translated('warranty_support_text')),
                'claim' => $this->text($setting->translated('warranty_claim_text')),
            ],
        ];
    }

    /**
     * The extra contact details: the address, the phone numbers as the site prints them and the labelled lines
     * (for example "Sales desk", "Owner"), each usable for a call and for WhatsApp.
     *
     * @return array<string, mixed>
     */
    public function contact(): array
    {
        return [
            'address' => $this->text($this->setting->translated('contact_address')),
            'phone_display' => PhoneDisplay::format($this->setting->phone_number),
            'whatsapp_display' => PhoneDisplay::format($this->setting->whatsapp_number),
            'lines' => $this->contactLines(),
        ];
    }

    /** @return list<array{label: ?string, phone: string, whatsapp: string, display: string}> */
    public function contactLines(): array
    {
        return collect($this->setting->contact_lines ?? [])
            ->filter(fn ($item): bool => is_array($item))
            ->map(function (array $item): ?array {
                $phone = PhoneDisplay::tel($item['phone'] ?? null);

                if ($phone === null) {
                    return null;
                }

                return [
                    'label' => TranslatedText::of($item, 'label'),
                    'phone' => $phone,
                    // WhatsApp falls back to the call number, as the old site's lines did.
                    'whatsapp' => PhoneDisplay::digits($item['whatsapp'] ?? null) ?? PhoneDisplay::digits($phone),
                    'display' => PhoneDisplay::format($phone),
                ];
            })
            ->filter()
            ->take(self::MAX_CONTACT_LINES)
            ->values()
            ->all();
    }

    /**
     * The registered name, offices, registration numbers, more e-mail addresses and the map (Tasneem move, step 2a).
     * A list item without its required text is dropped; empty lists come back as [].
     *
     * @return array<string, mixed>
     */
    public function companyProfile(): array
    {
        $setting = $this->setting;

        return [
            'legal_name' => $this->text($setting->legal_name),
            'offices' => $this->items($setting->offices, self::MAX_OFFICES, fn (array $item): ?array => ($name = TranslatedText::of($item, 'name')) === null ? null : [
                'key' => $this->key($item['key'] ?? null),
                'name' => $name,
                'title' => TranslatedText::of($item, 'title'),
                'address' => TranslatedText::of($item, 'address'),
                'short_address' => TranslatedText::of($item, 'short_address'),
                'map_url' => $this->link($item['map_url'] ?? null),
            ]),
            'registrations' => $this->items($setting->registration_details, self::MAX_REGISTRATION_DETAILS, fn (array $item): ?array => ($label = TranslatedText::of($item, 'label')) === null || ($value = $this->text(is_string($item['value'] ?? null) ? $item['value'] : null)) === null ? null : [
                'key' => $this->key($item['key'] ?? null),
                'label' => $label,
                'value' => $value,
                'valid_until' => TranslatedText::of($item, 'valid_until'),
                'document_url' => $this->link($item['document_url'] ?? null, allowPath: true),
            ]),
            'emails' => $this->items($setting->contact_emails, self::MAX_CONTACT_EMAILS, fn (array $item): ?array => ! filter_var(trim((string) ($item['email'] ?? '')), FILTER_VALIDATE_EMAIL) ? null : [
                'label' => TranslatedText::of($item, 'label'),
                'email' => trim((string) $item['email']),
            ]),
            'map' => [
                'embed_url' => $this->link($setting->google_maps_embed_url),
                'latitude' => $setting->geo_latitude !== null ? (float) $setting->geo_latitude : null,
                'longitude' => $setting->geo_longitude !== null ? (float) $setting->geo_longitude : null,
            ],
        ];
    }

    /**
     * @param  callable(array<string, mixed>): ?array<string, mixed>  $map
     * @return list<array<string, mixed>>
     */
    private function items(mixed $items, int $max, callable $map): array
    {
        return collect(is_array($items) ? $items : [])
            ->filter(fn ($item): bool => is_array($item))
            ->map($map)
            ->filter()
            ->take($max)
            ->values()
            ->all();
    }

    private function key(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^[a-z0-9_]{1,40}$/', $value) === 1 ? $value : null;
    }

    /** An http(s) link, or with $allowPath also a path on the website ("/images/x.jpg"); anything else is dropped. */
    private function link(mixed $value, bool $allowPath = false): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        if ($allowPath && str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return $value;
        }

        return preg_match('#^https?://\S+$#i', $value) === 1 ? $value : null;
    }

    /** @return list<array{title: string, description: ?string}> */
    public function processSteps(): array
    {
        return collect($this->setting->process_steps ?? [])
            ->filter(fn ($item): bool => is_array($item))
            ->map(fn (array $item): ?array => ($title = TranslatedText::of($item, 'title')) === null ? null : [
                'title' => $title,
                'description' => TranslatedText::of($item, 'description'),
            ])
            ->filter()
            ->take(self::MAX_PROCESS_STEPS)
            ->values()
            ->all();
    }

    /**
     * The business photos that have a picture, as absolute links. Only the slots in
     * StorefrontSetting::BUSINESS_PHOTO_SLOTS are read, and a path becomes a link only when it belongs to this company.
     *
     * @return array<string, string>
     */
    public function photos(): array
    {
        $stored = is_array($this->setting->business_photos) ? $this->setting->business_photos : [];
        $photos = [];

        foreach (array_keys(StorefrontSetting::BUSINESS_PHOTO_SLOTS) as $slot) {
            $path = $stored[$slot] ?? null;
            $url = is_string($path) ? Media::url($path, $this->company) : null;

            if ($url !== null) {
                $photos[$slot] = $url;
            }
        }

        return $photos;
    }

    private function text(?string $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
